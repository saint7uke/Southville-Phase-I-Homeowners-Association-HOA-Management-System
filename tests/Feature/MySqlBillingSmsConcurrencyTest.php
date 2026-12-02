<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Dues\BulkMonthlyBilling;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\SmsContactPreference;
use App\Models\SmsDelivery;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Sms\BillingSms;
use App\Support\PhilippineMobile;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MySqlBillingSmsConcurrencyTest extends TestCase
{
    use DatabaseTruncation {
        truncateDatabaseTables as private truncateDisposableTables;
    }

    protected function truncateDatabaseTables(): void
    {
        if (config('database.default') !== 'mysql'
            || ! str_starts_with((string) config('database.connections.mysql.database'), 'hoa_sms_tests_certificate_dues_tests_')) {
            $this->markTestSkipped('Requires guarded disposable native MySQL acceptance.');
        }
        $this->truncateDisposableTables();
        $this->beforeApplicationDestroyed(static function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public static function scopes(): array
    {
        return ['same preview' => [false], 'overlapping previews' => [true]];
    }

    #[DataProvider('scopes')]
    public function test_concurrent_confirmations_cover_each_bill_once(bool $overlap): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        SystemSetting::unguarded(fn () => SystemSetting::current()->update(['sms_enabled' => true, 'sms_billing_enabled' => true]));
        $admin = User::factory()->create(['account_status' => 'Active']);
        $admin->assignRole('hoa_admin');
        $user = User::factory()->create(['account_status' => 'Active', 'contact_number' => '09171234567']);
        $user->assignRole('homeowner');
        $user->homeowner()->create(['block' => '1', 'lot' => '1', 'phase' => 'Southville Phase I', 'phase_suffix' => 'A',
            'ownership_type' => 'Owner', 'status' => 'Active', 'residency_date' => '2020-01-01']);
        SmsContactPreference::create(['user_id' => $user->id, 'transactional_opt_in' => true, 'verified_at' => now(),
            'verified_phone_hash' => PhilippineMobile::fingerprint('+639171234567')]);
        $setting = DuesSetting::create(['name' => 'Synthetic concurrent SMS', 'amount' => '100.00', 'frequency' => 'Monthly', 'starts_on' => now()->startOfYear(), 'is_active' => true]);
        $billing = app(BulkMonthlyBilling::class);
        $run = $billing->preview(['dues_setting_id' => $setting->id, 'billing_year' => now('Asia/Manila')->year, 'start_month' => 11, 'end_month' => 12], $admin);
        $billing->confirm($run, $admin);
        $billing->process($run, $admin);
        $before = DuesObligation::orderBy('id')->get()->toJson();
        $one = app(BillingSms::class)->preview($run->fresh(), $admin);
        $two = $overlap ? app(BillingSms::class)->preview($run->fresh(), $admin) : $one;
        $processes = [];
        try {
            foreach ([$one->id, $two->id] as $id) {
                $boot = 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
                    .'Illuminate\\Support\\Facades\\Queue::fake(); Illuminate\\Support\\Facades\\Http::preventStrayRequests(); '
                    .'config(["textbee.enabled"=>true,"textbee.api_key"=>"synthetic","textbee.device_id"=>"synthetic-device"]); '
                    .'Illuminate\\Support\\Facades\\Http::fake(["*/devices/synthetic-device"=>Illuminate\\Support\\Facades\\Http::response(["data"=>["enabled"=>true,"heartbeatIntervalMinutes"=>30,"lastHeartbeat"=>now()->toIso8601String()]])]); '
                    .'$actor=App\\Models\\User::findOrFail('.$admin->id.'); $dispatch=App\\Models\\BillingSmsDispatch::findOrFail('.$id.'); '
                    .'$service=app(App\\Services\\Sms\\BillingSms::class); usleep(200000); '
                    .'try {$service->confirm($dispatch,$dispatch->notices()->pluck("id")->all(),$actor); $service->process($dispatch,$actor);} '
                    .'catch(Illuminate\\Validation\\ValidationException $e) { if($dispatch->fresh()->status!=="Preview") throw $e; } echo "done";';
                $process = new Process([PHP_BINARY, '-r', $boot], base_path(), timeout: 120);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            }
            $this->assertSame(1, SmsDelivery::count());
            $this->assertSame(2, DB::table('billing_sms_obligations')->count());
            $this->assertSame($before, DuesObligation::orderBy('id')->get()->toJson());
            $this->assertSame(0, DB::table('jobs')->count());
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }
}
