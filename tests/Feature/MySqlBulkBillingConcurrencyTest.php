<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Dues\BulkMonthlyBilling;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MySqlBulkBillingConcurrencyTest extends TestCase
{
    use DatabaseTruncation {
        truncateDatabaseTables as private truncateDisposableTables;
    }

    protected function truncateDatabaseTables(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the guarded disposable native MySQL instance.');
        }
        $this->truncateDisposableTables();
        $this->beforeApplicationDestroyed(static function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public static function competitors(): array
    {
        return ['another bulk run' => ['bulk'], 'manual preparation' => ['manual'], 'scheduled generation' => ['scheduled']];
    }

    #[DataProvider('competitors')]
    public function test_competing_assessment_writers_create_only_one_property_bill(string $competitor): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['account_status' => 'Active']);
        $admin->assignRole('hoa_admin');
        $user = User::factory()->create(['account_status' => 'Active']);
        $owner = $user->homeowner()->create(['block' => '1', 'lot' => '1', 'phase' => 'Southville Phase I', 'phase_suffix' => 'A',
            'ownership_type' => 'Owner', 'status' => 'Active', 'residency_date' => '2020-01-01']);
        $setting = DuesSetting::create(['name' => 'Concurrent monthly', 'amount' => '100.00', 'frequency' => 'Monthly', 'starts_on' => '2026-01-01', 'is_active' => true]);
        $input = ['dues_setting_id' => $setting->id, 'billing_year' => now('Asia/Manila')->year, 'start_month' => 11, 'end_month' => 11];
        $billing = app(BulkMonthlyBilling::class);
        $first = $billing->preview($input, $admin);
        $second = $billing->preview($input, $admin);
        $billing->confirm($first, $admin);
        $billing->confirm($second, $admin);
        $bulk = fn ($id) => 'app(App\\Actions\\Dues\\BulkMonthlyBilling::class)->process(App\\Models\\BulkBillingRun::findOrFail('.$id.'), $actor);';
        $other = match ($competitor) {
            'bulk' => $bulk($second->id),
            'manual' => 'app(App\\Actions\\Dues\\PrepareMonthlyAssessment::class)->handle('.var_export(['homeowner_id' => $owner->id, 'dues_setting_id' => $setting->id, 'billing_year' => $input['billing_year'], 'billing_month' => 11], true).', $actor);',
            default => 'app(App\\Actions\\Dues\\GenerateSettingObligations::class)->handle(App\\Models\\DuesSetting::findOrFail('.$setting->id.'), Carbon\\CarbonImmutable::create('.$input['billing_year'].',11,1));',
        };
        $processes = [];
        try {
            foreach ([$bulk($first->id), $other] as $operation) {
                $boot = 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
                    .'Illuminate\\Support\\Facades\\Notification::fake(); Illuminate\\Support\\Facades\\Http::preventStrayRequests(); '
                    .'$actor=App\\Models\\User::findOrFail('.$admin->id.'); usleep(200000); '.$operation.' echo "done";';
                $process = new Process([PHP_BINARY, '-r', $boot], base_path(), timeout: 90);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            }
            $this->assertSame(1, DuesObligation::where('dues_setting_id', $setting->id)->count());
            $this->assertSame('100.00', DuesObligation::sole()->amount_due);
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }
}
