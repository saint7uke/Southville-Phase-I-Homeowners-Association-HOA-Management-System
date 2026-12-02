<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\AuditLog;
use App\Models\BillingSmsDispatch;
use App\Models\BillingSmsNotice;
use App\Models\BulkBillingRun;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\SmsBatch;
use App\Models\SmsDelivery;
use App\Models\User;
use App\Services\PropertyAddressAvailability;
use App\Services\PropertyDuesAccounts;
use App\Support\Money;
use App\Support\OperationalAccess;
use App\Support\PhilippineMobile;
use App\Support\PropertySnapshot;
use App\Support\SmsText;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class BillingSms
{
    public function authorize(?User $actor): void
    {
        OperationalAccess::authorize($actor, 'manage_dues', true);
        OperationalAccess::authorize($actor, 'manage_payments', true);
        OperationalAccess::authorize($actor, 'manage_settings', true);
    }

    private function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    /** Read-only eligibility; never contacts the gateway or writes a bill. */
    private function evaluate(BulkBillingRun $run, string $key, ?int $ownNotice = null, bool $lock = false): array
    {
        $items = $run->items()->where('property_key', $key)->orderBy('billing_month')->get();
        $display = ['label' => $items->first()?->property_label ?? __('Property unavailable')];
        if (! in_array($run->status, ['Completed', 'Paused'], true)) {
            return [$display, 'Finish or pause billing before reviewing SMS.'];
        }
        $created = $items->where('status', 'Created');
        if ($created->isEmpty()) {
            return [$display, 'No successfully created bills for this property.'];
        }
        if ($lock) {
            DuesSetting::lockForUpdate()->findOrFail($run->dues_setting_id);
            app(PropertyAddressAvailability::class)->lockProperty($created->first()->property_snapshot);
        }
        $liable = app(PropertyDuesAccounts::class)->primaryForAddress($key, $lock);
        if (! $liable || $created->contains(fn ($item) => (int) $item->homeowner_id !== (int) $liable->id
            || PropertySnapshot::from($liable) != $item->property_snapshot)) {
            return [$display, 'Property or liable account changed; HOA review required.'];
        }
        $user = $liable->user()->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $phone = $user ? app(SmsEligibility::class)->recipient($user, 'billing', $lock) : null;
        if (! $phone) {
            return [$display, 'Liable account needs a verified number, transactional consent, and no suppression.'];
        }
        $bills = DuesObligation::whereIn('id', $created->pluck('dues_obligation_id'))
            ->when($ownNotice !== null, fn ($query) => $query->whereIn('id', DB::table('billing_sms_obligations')->where('billing_sms_notice_id', $ownNotice)->select('dues_obligation_id')))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $bills = $bills->filter(fn ($bill) => ! in_array($bill->status, ['Paid', 'Cancelled'], true)
            && Money::toMinor($bill->amount_due) + Money::toMinor($bill->penalty_amount) > Money::toMinor($bill->amount_paid));
        if ($bills->isEmpty()) {
            return [$display, 'Bills are paid, cancelled, or unavailable.'];
        }
        if ($bills->contains(fn ($bill) => $bill->property_snapshot_needs_review || ($bill->property_snapshot['property_key'] ?? null) !== $key
            || (int) $bill->homeowner_id !== (int) $liable->id || (int) $bill->dues_setting_id !== (int) $run->dues_setting_id)) {
            return [$display, 'Bill identity needs HOA review.'];
        }
        $covered = DB::table('billing_sms_obligations')->whereIn('dues_obligation_id', $bills->pluck('id'))
            ->when($ownNotice !== null, fn ($query) => $query->where('billing_sms_notice_id', '!=', $ownNotice))
            ->orderBy('dues_obligation_id')->when($lock, fn ($query) => $query->lockForUpdate())->pluck('dues_obligation_id')->all();
        $bills = $bills->reject(fn ($bill) => in_array((int) $bill->id, array_map('intval', $covered), true));
        if ($bills->isEmpty()) {
            return [$display, 'An initial billing notice already covers these bills.'];
        }
        $locale = $user->preferredLocale();
        $periods = $bills->sortBy('billing_month')->map(fn ($bill) => CarbonImmutable::create($bill->billing_year, $bill->billing_month, 1)
            ->locale($locale)->translatedFormat('M Y'))->unique()->join(', ');
        $total = Money::fromMinor($bills->sum(fn ($bill) => Money::toMinor($bill->amount_due)));
        $body = __('Southville Phase I HOA: Monthly dues charges for :period: PHP :total. Check your homeowner portal for due dates and updated balances.', ['period' => $periods, 'total' => $total], $locale);

        return [[...$display, 'user_id' => $user->id, 'name' => $user->full_name, 'phone' => $phone,
            'phone_hash' => PhilippineMobile::fingerprint($phone), 'locale' => $locale, 'body' => $body,
            'segments' => SmsText::segments($body), 'total' => $total,
            'bills' => $bills->map(fn ($bill) => $bill->only(['id', 'billing_year', 'billing_month', 'amount_due', 'amount_paid', 'penalty_amount', 'status'])
                + ['due_date' => $bill->due_date->toDateString()])->values()->all()], null];
    }

    public function preview(BulkBillingRun $run, User $actor): BillingSmsDispatch
    {
        $this->authorize($actor);
        if (! in_array($run->fresh()->status, ['Completed', 'Paused'], true)) {
            throw ValidationException::withMessages(['billingSms' => __('Finish or pause billing before reviewing SMS.')]);
        }

        return DB::transaction(function () use ($run, $actor): BillingSmsDispatch {
            $dispatch = BillingSmsDispatch::create(['bulk_billing_run_id' => $run->id, 'created_by' => $actor->id, 'expires_at' => now()->addDay()]);
            foreach ($run->items()->distinct()->pluck('property_key')->sort() as $key) {
                [$snapshot, $reason] = $this->evaluate($run->fresh(), $key);
                $dispatch->notices()->create(['property_key' => $key, 'status' => $reason ? 'Excluded' : 'Eligible',
                    'reason' => $reason, 'snapshot' => $snapshot, 'fingerprint' => $this->fingerprint($snapshot)]);
            }

            return $dispatch;
        });
    }

    public function confirm(BillingSmsDispatch $dispatch, array $ids, User $actor): void
    {
        $this->authorize($actor);
        if (! app(SmsEligibility::class)->enabled('billing') || ! app(SmsDeviceStatus::class)->check(true)['ready']) {
            throw ValidationException::withMessages(['billingSms' => __('Enable billing SMS and obtain a fresh healthy device check before confirming.')]);
        }
        DB::transaction(function () use ($dispatch, $ids, $actor): void {
            $dispatch = BillingSmsDispatch::lockForUpdate()->findOrFail($dispatch->id);
            if ($dispatch->status !== 'Preview') {
                return;
            }
            if ($dispatch->expires_at->isPast()) {
                throw ValidationException::withMessages(['billingSms' => __('This SMS preview expired. Create a new preview.')]);
            }
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $notices = $dispatch->notices()->whereIn('id', $ids)->where('status', 'Eligible')->orderBy('property_key')->lockForUpdate()->get();
            if ($ids === [] || count($ids) !== $notices->count()) {
                throw ValidationException::withMessages(['billingSms' => __('Select eligible properties from this preview.')]);
            }
            $run = BulkBillingRun::lockForUpdate()->findOrFail($dispatch->bulk_billing_run_id);
            foreach ($notices as $notice) {
                [$snapshot, $reason] = $this->evaluate($run, $notice->property_key, null, true);
                if ($reason || ! hash_equals($notice->fingerprint, $this->fingerprint($snapshot))) {
                    throw ValidationException::withMessages(['billingSms' => __('Recipients or bills changed. Review a new SMS preview.')]);
                }
            }
            $this->authorize($actor);
            $dispatch->notices()->whereIn('id', $ids)->update(['selected' => true, 'status' => 'Pending']);
            $dispatch->update(['status' => 'Queuing', 'confirmed_by' => $actor->id, 'confirmed_at' => now(), 'expires_at' => now()->addDay()]);
            $this->audit($dispatch, $actor, 'confirmed');
        }, 3);
    }

    public function process(BillingSmsDispatch $dispatch, User $actor): void
    {
        $this->authorize($actor);
        for ($index = 0; $index < 20; $index++) {
            $continue = DB::transaction(function () use ($dispatch, $actor): bool {
                $dispatch = BillingSmsDispatch::lockForUpdate()->findOrFail($dispatch->id);
                if ($dispatch->status !== 'Queuing') {
                    return false;
                }
                $notice = $dispatch->notices()->where('status', 'Pending')->orderBy('id')->lockForUpdate()->first();
                if (! $notice) {
                    $dispatch->update(['status' => 'Queued']);
                    $this->audit($dispatch, $actor, 'queued');

                    return false;
                }
                $run = BulkBillingRun::lockForUpdate()->findOrFail($dispatch->bulk_billing_run_id);
                [$snapshot, $reason] = $this->evaluate($run, $notice->property_key, null, true);
                $this->authorize($actor);
                if ($dispatch->expires_at->isPast() || ! app(SmsEligibility::class)->enabled('billing') || $reason
                    || ! hash_equals($notice->fingerprint, $this->fingerprint($snapshot))) {
                    $notice->update(['status' => 'Skipped', 'reason' => 'SMS scope changed, expired, disabled, or already covered.']);

                    return true;
                }
                // Schedule/property locks serialize coverage with competing previews.
                foreach ($snapshot['bills'] as $bill) {
                    DB::table('billing_sms_obligations')->insert(['billing_sms_notice_id' => $notice->id, 'dues_obligation_id' => $bill['id']]);
                }
                $batch = SmsBatch::create(['type' => 'billing', 'expires_at' => $dispatch->expires_at]);
                $delivery = SmsDelivery::create(['batch_id' => $batch->id, 'type' => 'billing', 'event_key' => hash('sha256', 'billing-notice:'.$notice->id),
                    'phone_hash' => $snapshot['phone_hash'], 'phone' => $snapshot['phone'], 'user_ids' => [$snapshot['user_id']],
                    'body' => $snapshot['body'], 'segments' => $snapshot['segments'], 'context' => ['billing_notice_id' => $notice->id]]);
                $notice->update(['status' => 'Queued', 'sms_delivery_id' => $delivery->id]);
                DB::afterCommit(fn () => app(WorkflowSms::class)->dispatch($batch->id));

                return true;
            }, 3);
            if (! $continue) {
                break;
            }
        }
    }

    public function current(SmsDelivery $delivery): bool
    {
        $notice = BillingSmsNotice::find($delivery->context['billing_notice_id'] ?? null);
        $dispatch = $notice ? BillingSmsDispatch::find($notice->billing_sms_dispatch_id) : null;
        if (! $notice || ! $dispatch?->confirmed_at || ! $notice->snapshot || $notice->status !== 'Queued'
            || (int) $notice->sms_delivery_id !== (int) $delivery->id || $dispatch->expires_at->isPast()) {
            return false;
        }
        $actor = User::find($dispatch->confirmed_by);
        try {
            $this->authorize($actor);
        } catch (\Throwable) {
            return false;
        }
        [$snapshot, $reason] = $this->evaluate(BulkBillingRun::findOrFail($dispatch->bulk_billing_run_id), $notice->property_key, $notice->id);

        return ! $reason && hash_equals($notice->fingerprint, $this->fingerprint($snapshot))
            && $delivery->phone === $snapshot['phone'] && $delivery->body === $snapshot['body'];
    }

    public function resume(): void
    {
        // One bounded continuation per tick, without consuming default/email queues.
        $dispatch = BillingSmsDispatch::where('status', 'Queuing')->orderBy('id')->first();
        if ($dispatch) {
            $actor = User::find($dispatch->confirmed_by);
            if (! $actor) {
                $dispatch->update(['status' => 'Paused']);

                return;
            }
            try {
                $this->process($dispatch, $actor);
            } catch (AuthorizationException) {
                $dispatch->update(['status' => 'Paused']);
            } catch (\Throwable) {
                // Preserve pending scope and isolate producer failures from reminders.
                Log::warning('Billing SMS continuation needs review.', ['dispatch_id' => $dispatch->id]);
            }
        }
    }

    private function audit(BillingSmsDispatch $dispatch, User $actor, string $event): void
    {
        AuditLog::create(['user_id' => $actor->id, 'panel' => 'admin', 'action' => 'Sms.billing_'.$event,
            'auditable_type' => BillingSmsDispatch::class, 'auditable_id' => $dispatch->id,
            'new_values' => ['dispatch_id' => $dispatch->id, 'selected' => $dispatch->notices()->where('selected', true)->count()]]);
    }
}
