<?php

declare(strict_types=1);

namespace App\Actions\Dues;

use App\Models\AuditLog;
use App\Models\BulkBillingItem;
use App\Models\BulkBillingRun;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\Homeowner;
use App\Models\User;
use App\Services\PropertyAddressAvailability;
use App\Services\PropertyDuesAccounts;
use App\Support\AuthenticatedActor;
use App\Support\OperationalAccess;
use App\Support\PropertyIdentity;
use App\Support\PropertySnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BulkMonthlyBilling
{
    public function authorize(User $actor, ?BulkBillingRun $run = null): void
    {
        OperationalAccess::authorize($actor, 'manage_dues');
        abort_unless($run === null || (int) $run->created_by === (int) $actor->id || $actor->hasRole('hoa_admin'), 404);
    }

    public function scheduleSnapshot(DuesSetting $setting): array
    {
        return $setting->only(['name', 'amount', 'frequency', 'due_day', 'starts_on', 'ends_on', 'is_active', 'updated_at']);
    }

    public function preview(array $input, User $actor): BulkBillingRun
    {
        $this->authorize($actor);
        $data = Validator::make($input, [
            'dues_setting_id' => ['required', 'integer', 'exists:dues_settings,id'],
            'billing_year' => ['required', 'integer', 'in:'.now('Asia/Manila')->year],
            'start_month' => ['required', 'integer', 'between:1,12'],
            'end_month' => ['required', 'integer', 'between:1,12', 'gte:start_month'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor): BulkBillingRun {
            $setting = DuesSetting::lockForUpdate()->findOrFail($data['dues_setting_id']);
            if (! $setting->is_active || $setting->frequency !== 'Monthly') {
                throw ValidationException::withMessages(['dues_setting_id' => __('Select an active monthly dues schedule.')]);
            }
            $run = BulkBillingRun::create([...$data, 'created_by' => $actor->id, 'status' => 'Preview',
                'schedule_snapshot' => $this->scheduleSnapshot($setting)]);
            // Include excluded/archived records for disclosure, not as billing candidates.
            $groups = Homeowner::withTrashed()->with(['user' => fn ($q) => $q->withTrashed()])->orderBy('id')->get()
                ->groupBy(fn (Homeowner $owner) => PropertyIdentity::key($owner));
            $accounts = app(PropertyDuesAccounts::class);
            foreach ($groups as $key => $members) {
                $sample = $members->first();
                $liable = $accounts->primaryForAddress($key);
                $reason = PropertyIdentity::confirmedKey($sample) === null ? 'Property identity needs review.'
                    : ($liable === null ? 'No eligible liable owner; inactive, archived, or tenant-only property.' : null);
                foreach (range($data['start_month'], $data['end_month']) as $month) {
                    $period = CarbonImmutable::create($data['billing_year'], $month, 1, 0, 0, 0, 'Asia/Manila');
                    $itemReason = $reason;
                    $existing = $liable ? $accounts->existingAssessment($liable, $setting->id, $period) : null;
                    if ($itemReason === null && ! app(GenerateSettingObligations::class)->appliesToPeriod($setting, $period)) {
                        $itemReason = 'Schedule does not apply to this month.';
                    }
                    if ($itemReason === null && $existing === null) {
                        try {
                            $accounts->assertAssessmentIdentity($liable->getAttributes(), $period, $setting->id);
                        } catch (ValidationException) {
                            $itemReason = 'An ambiguous legacy assessment needs review.';
                        }
                    }
                    $run->items()->create([
                        'homeowner_id' => $liable?->id, 'property_key' => $key,
                        'property_label' => PropertySnapshot::from($liable ?? $sample)['display_address'],
                        'property_snapshot' => PropertySnapshot::from($liable ?? $sample), 'billing_month' => $month,
                        'due_date' => $period->day(min((int) ($setting->due_day ?: 10), $period->daysInMonth)),
                        'amount' => $setting->amount, 'status' => $itemReason ? 'Skipped' : ($existing ? 'Existing' : 'Ready'),
                        'reason' => $itemReason ?? ($existing ? 'Existing bill retained, including paid or cancelled history.' : null),
                        'dues_obligation_id' => $existing?->id,
                    ]);
                }
            }

            return $run;
        });
    }

    public function confirm(BulkBillingRun $run, User $actor): void
    {
        $this->authorize($actor, $run);
        DB::transaction(function () use ($run, $actor): void {
            $locked = BulkBillingRun::lockForUpdate()->findOrFail($run->id);
            if ($locked->status !== 'Preview') {
                return;
            }
            $setting = DuesSetting::lockForUpdate()->findOrFail($locked->dues_setting_id);
            if (! $this->unchanged($locked, $setting)) {
                throw ValidationException::withMessages(['billing' => __('Schedule changed. Create and confirm a new preview.')]);
            }
            $this->authorize($actor, $locked);
            $locked->update(['status' => 'Running', 'confirmed_at' => now()]);
            $this->audit($locked, $actor, 'started');
        });
    }

    private function unchanged(BulkBillingRun $run, DuesSetting $setting): bool
    {
        return (int) $run->billing_year === now('Asia/Manila')->year
            && $run->schedule_snapshot == json_decode(json_encode($this->scheduleSnapshot($setting), JSON_THROW_ON_ERROR), true);
    }

    /** At most 20 item transactions per HTTP request; no queue or external delivery. */
    public function process(BulkBillingRun $run, User $actor): void
    {
        $this->authorize($actor, $run);
        for ($index = 0; $index < 20; $index++) {
            $continue = DB::transaction(function () use ($run, $actor): bool {
                $locked = BulkBillingRun::lockForUpdate()->findOrFail($run->id);
                if ($locked->status !== 'Running') {
                    return false;
                }
                $item = $locked->items()->where('status', 'Ready')->orderBy('id')->lockForUpdate()->first();
                if ($item === null) {
                    $locked->update(['status' => 'Completed', 'completed_at' => now()]);
                    $this->audit($locked, $actor, 'completed');

                    return false;
                }
                $setting = DuesSetting::lockForUpdate()->findOrFail($locked->dues_setting_id);
                if (! $this->unchanged($locked, $setting)) {
                    $locked->update(['status' => 'Paused']);
                    $this->audit($locked, $actor, 'paused');

                    return false;
                }
                try {
                    // Savepoint rolls back obligation and audit creation on an item failure.
                    DB::transaction(fn () => $this->issue($locked, $item, $setting, $actor));
                } catch (AuthorizationException $exception) {
                    throw $exception;
                } catch (ValidationException) {
                    $item->refresh()->update(['status' => 'Skipped', 'reason' => 'Property or legacy assessment changed; review required.']);
                } catch (\Throwable $exception) {
                    report($exception);
                    $item->refresh()->update(['status' => 'Failed', 'reason' => 'Billing failed. Review before creating another preview.']);
                }

                return true;
            }, 3);
            if (! $continue) {
                break;
            }
            $this->authorize($actor, $run);
        }
    }

    private function issue(BulkBillingRun $run, BulkBillingItem $item, DuesSetting $setting, User $actor): void
    {
        $accounts = app(PropertyDuesAccounts::class);
        app(PropertyAddressAvailability::class)->lockProperty($item->property_snapshot);
        $liable = $accounts->primaryForAddress($item->property_key, true);
        if ($liable === null || (int) $liable->id !== (int) $item->homeowner_id
            || PropertySnapshot::from($liable) != $item->property_snapshot) {
            throw ValidationException::withMessages(['billing' => 'Property changed.']);
        }
        $period = CarbonImmutable::create($run->billing_year, $item->billing_month, 1, 0, 0, 0, 'Asia/Manila');
        $existing = $accounts->existingAssessment($liable, $setting->id, $period);
        if ($existing !== null) {
            $item->update(['status' => 'Existing', 'reason' => 'Existing bill retained, including paid or cancelled history.', 'dues_obligation_id' => $existing->id]);

            return;
        }
        if (! app(GenerateSettingObligations::class)->appliesToPeriod($setting, $period)) {
            throw ValidationException::withMessages(['billing' => 'Schedule does not apply.']);
        }
        $accounts->assertAssessmentIdentity($liable->getAttributes(), $period, $setting->id);
        // Recheck after waiting for schedule/property/liability locks, before
        // writing a charge. Revocation aborts the transaction, not a failed item.
        $this->authorize($actor, $run);
        $bill = DuesObligation::create([
            'homeowner_id' => $liable->id, 'dues_setting_id' => $setting->id, 'billing_year' => $run->billing_year,
            'billing_month' => $item->billing_month, 'due_date' => $item->due_date, 'amount_due' => $item->amount,
            'penalty_amount' => '0.00', 'amount_paid' => '0.00', 'status' => 'Pending',
            'property_snapshot' => $item->property_snapshot, 'property_snapshot_needs_review' => false,
        ]);
        $item->update(['status' => 'Created', 'reason' => null, 'dues_obligation_id' => $bill->id]);
    }

    private function audit(BulkBillingRun $run, User $actor, string $event): void
    {
        AuditLog::create(['user_id' => $actor->id, 'panel' => app(AuthenticatedActor::class)->panel(), 'action' => 'Dues.bulk_billing_'.$event,
            'auditable_type' => BulkBillingRun::class, 'auditable_id' => $run->id,
            'new_values' => ['status' => $run->status, 'counts' => $run->items()->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status')->all()]]);
    }
}
