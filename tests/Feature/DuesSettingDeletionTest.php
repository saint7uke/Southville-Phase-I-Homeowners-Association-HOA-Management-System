<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Dues\DeleteDuesSetting;
use App\Filament\Resources\DuesSettings\Pages\ListDuesSettings;
use App\Models\AuditLog;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\Homeowner;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class DuesSettingDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('hoa_admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin, 'admin');
    }

    public function test_actual_bulk_action_deletes_unused_and_reports_protected_without_false_success(): void
    {
        $unused = $this->setting('Unused');
        $protected = $this->setting('Protected');
        $owner = $this->owner();
        $obligation = DuesObligation::create(['homeowner_id' => $owner->id, 'dues_setting_id' => $protected->id,
            'billing_year' => 2026, 'billing_month' => 11, 'amount_due' => '100.00', 'due_date' => '2026-11-30', 'status' => 'Pending']);
        $before = $obligation->fresh()->getAttributes();
        Livewire::test(ListDuesSettings::class)->callTableBulkAction('delete', collect([$unused, $protected]))
            ->assertNotified(Notification::make()->warning()->title('Dues settings deletion results')
                ->body("Deleted: 1. Protected: 1. Already unavailable: 0. Unauthorized: 0. Failed: 0.\nSettings with payments or billing obligations cannot be deleted. Use Close schedule to stop future billing and preserve history."));
        $this->assertModelMissing($unused);
        $this->assertModelExists($protected);
        $this->assertSame($before, $obligation->fresh()->getAttributes());
        $this->assertTrue(AuditLog::where('action', 'DuesSetting.deleted')->where('auditable_id', $unused->id)->exists());
        $this->assertFalse(AuditLog::where('action', 'DuesSetting.deleted')->where('auditable_id', $protected->id)->exists());
    }

    public function test_actual_single_and_bulk_unused_deletion_emit_one_success_each(): void
    {
        $single = $this->setting('Single');
        Livewire::test(ListDuesSettings::class)->callTableAction('delete', $single)
            ->assertNotified(Notification::make()->success()->title('Dues settings deletion results')
                ->body('Deleted: 1. Protected: 0. Already unavailable: 0. Unauthorized: 0. Failed: 0.'));
        $this->assertModelMissing($single);
        $bulk = $this->setting('Bulk');
        Livewire::test(ListDuesSettings::class)->callTableBulkAction('delete', collect([$bulk]))
            ->assertNotified(Notification::make()->success()->title('Dues settings deletion results')
                ->body('Deleted: 1. Protected: 0. Already unavailable: 0. Unauthorized: 0. Failed: 0.'));
        $this->assertModelMissing($bulk);
    }

    public function test_stale_and_unauthorized_requests_cannot_delete(): void
    {
        $setting = $this->setting('Stale');
        $service = app(DeleteDuesSetting::class);
        $this->assertSame('deleted', $service->handle($setting, $this->admin));
        $this->assertSame('missing', $service->handle($setting, $this->admin));
        $staff = User::factory()->create();
        $staff->assignRole('hoa_staff');
        $unused = $this->setting('Staff protected');
        try {
            $service->handle($unused, $staff);
            $this->fail('Staff deletion must be denied.');
        } catch (AuthorizationException) {
            $this->assertModelExists($unused);
        }
        Filament::setCurrentPanel(Filament::getPanel('staff'));
        $this->actingAs($staff, 'staff');
        Livewire::test(ListDuesSettings::class)->assertTableBulkActionHidden('delete')->assertTableActionHidden('delete', $unused);
    }

    public function test_failed_delete_rolls_back_and_reports_no_success(): void
    {
        $setting = $this->setting('Failure');
        DuesSetting::deleting(function (DuesSetting $record): void {
            if ($record->name === 'Failure') {
                throw new \RuntimeException('Synthetic deletion failure');
            }
        });
        Livewire::test(ListDuesSettings::class)->callTableBulkAction('delete', collect([$setting]))
            ->assertNotified(Notification::make()->danger()->title('Dues settings deletion results')
                ->body("Deleted: 0. Protected: 0. Already unavailable: 0. Unauthorized: 0. Failed: 1.\nSome settings could not be deleted. Reload the list and try again. Contact the administrator if the problem continues."));
        $this->assertModelExists($setting);
        $this->assertFalse(AuditLog::where('action', 'DuesSetting.deleted')->where('auditable_id', $setting->id)->exists());
    }

    private function setting(string $name): DuesSetting
    {
        return DuesSetting::create(['name' => $name, 'amount' => '100.00', 'frequency' => 'Monthly', 'starts_on' => '2026-01-01', 'is_active' => true]);
    }

    public function test_payment_history_including_archived_payments_is_protected(): void
    {
        $setting = $this->setting('Paid');
        $owner = $this->owner();
        $payment = Payment::create(['homeowner_id' => $owner->id, 'dues_setting_id' => $setting->id,
            'amount_paid' => '100.00', 'balance' => '0.00', 'penalty' => '0.00', 'payment_date' => '2026-11-01',
            'covered_period' => 'November 2026', 'payment_method' => 'Cash', 'status' => 'Paid', 'recorded_by' => $this->admin->id]);
        $this->assertSame('protected', app(DeleteDuesSetting::class)->handle($setting, $this->admin));
        $payment->delete();
        $this->assertSame('protected', app(DeleteDuesSetting::class)->handle($setting, $this->admin));
        $this->assertFalse($this->admin->can('delete', $setting));
        Livewire::test(ListDuesSettings::class)->callTableAction('delete', $setting)
            ->assertNotified(Notification::make()->danger()->title('Dues settings deletion results')
                ->body("Deleted: 0. Protected: 1. Already unavailable: 0. Unauthorized: 0. Failed: 0.\nSettings with payments or billing obligations cannot be deleted. Use Close schedule to stop future billing and preserve history."));
        $this->assertModelExists($setting);
        $this->assertSoftDeleted($payment);
    }

    private function owner(): Homeowner
    {
        return Homeowner::create(['user_id' => User::factory()->create()->id, 'house_number' => '1', 'street' => 'Synthetic Street',
            'residency_date' => '2020-01-01', 'ownership_type' => 'Owner', 'status' => 'Active']);
    }
}
