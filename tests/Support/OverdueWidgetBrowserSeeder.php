<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;

final class OverdueWidgetBrowserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || ! str_contains((string) config('database.connections.sqlite.database'), 'hoa-alert-browser-interface-')) {
            throw new \RuntimeException('Overdue fixtures require the disposable interface database.');
        }
        Notification::fake();
        $owner = User::where('email', 'resident@alerts.example.test')->sole()->homeowner;
        $setting = DuesSetting::query()->create(['name' => 'Synthetic overdue regression', 'amount' => '100.00',
            'frequency' => 'Monthly', 'starts_on' => '2024-01-01', 'is_active' => true]);
        foreach ([1, 15, 31] as $index => $days) {
            DuesObligation::query()->create([
                'homeowner_id' => $owner->id, 'dues_setting_id' => $setting->id,
                'billing_year' => now()->year, 'billing_month' => $index + 1,
                'due_date' => today()->subDays($days)->toDateString(),
                'amount_due' => '100.00', 'amount_paid' => '0.00', 'penalty_amount' => '0.00', 'status' => 'Overdue',
            ]);
        }
    }
}
