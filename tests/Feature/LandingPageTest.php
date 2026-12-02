<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Household;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_community_has_exact_zero_totals(): void
    {
        $this->get('/')->assertOk()->assertViewHas('communityStatistics', ['residents' => 0, 'households' => 0]);
    }

    public function test_public_counts_include_only_active_resident_accounts_and_count_households_once(): void
    {
        Notification::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        foreach (['Owner', 'Co-owner', 'Tenant'] as $type) {
            $this->statisticsResident(['ownership_type' => $type]);
        }
        $this->get('/')->assertOk()->assertViewHas('communityStatistics', ['residents' => 3, 'households' => 1]);

        foreach (['Inactive', 'Pending', 'Rejected'] as $status) {
            $this->statisticsResident([], ['account_status' => $status]);
        }
        $archived = $this->statisticsResident();
        $archived->delete();
        $archivedProfile = $this->statisticsResident();
        $archivedProfile->homeowner->delete();
        foreach (['hoa_admin', 'hoa_staff'] as $role) {
            $this->statisticsResident()->assignRole($role);
        }
        $withoutProfile = User::factory()->create(['account_status' => 'Active']);
        $withoutProfile->assignRole('homeowner');
        $delinquent = $this->statisticsResident(['status' => 'Delinquent']);

        $this->get('/')->assertOk()
            ->assertViewHas('communityStatistics', fn (array $counts): bool => array_keys($counts) === ['residents', 'households'] && $counts['residents'] === 4)
            ->assertDontSee($delinquent->email)->assertDontSee($withoutProfile->email);
    }

    public function test_counts_refresh_after_account_status_and_household_archive_changes(): void
    {
        Notification::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $resident = $this->statisticsResident();
        $household = Household::query()->sole();
        $this->get('/')->assertViewHas('communityStatistics', ['residents' => 1, 'households' => 1]);
        $resident->forceFill(['account_status' => 'Inactive'])->save();
        $this->get('/')->assertViewHas('communityStatistics', ['residents' => 0, 'households' => 1]);
        $resident->forceFill(['account_status' => 'Active'])->save();
        $household->delete();
        $this->get('/')->assertViewHas('communityStatistics', ['residents' => 1, 'households' => 0]);
    }

    public function test_landing_email_is_explicit_and_does_not_change_stored_settings(): void
    {
        $settings = SystemSetting::current();
        $settings->update(['contact_email' => 'private-config@example.test']);
        $before = $settings->fresh()->getAttributes();
        foreach (['en', 'fil'] as $locale) {
            $this->withSession(['locale' => $locale])->get('/')->assertOk()
                ->assertViewHas('branding', fn (array $branding): bool => $branding['contactEmail'] === 'hoasouthville@gmail.com')
                ->assertSee('hoasouthville@gmail.com')->assertDontSee('private-config@example.test');
        }
        $this->assertSame($before, $settings->fresh()->getAttributes());
    }

    private function statisticsResident(array $profile = [], array $account = []): User
    {
        $user = User::factory()->create(['account_status' => 'Active', ...$account]);
        $user->assignRole('homeowner');
        $user->homeowner()->create([
            'phase' => 'Southville Phase I', 'phase_suffix' => 'A', 'block' => '1', 'lot' => '1',
            'street' => 'Synthetic Statistics Street', 'ownership_type' => 'Co-owner',
            'status' => 'Active', 'residency_date' => '2020-01-01', ...$profile,
        ]);

        return $user;
    }

    public function test_landing_page_mounts_react_app_with_latest_published_announcement(): void
    {
        $admin = User::factory()->create();
        Announcement::query()->create([
            'title' => 'Community clean-up schedule',
            'content' => 'Residents are invited to join this Saturday.',
            'category' => 'Community',
            'status' => 'Published',
            'published_at' => now(),
            'created_by' => $admin->id,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('id="landing-root"', false)
            ->assertSee('Community clean-up schedule');
    }

    public function test_draft_announcement_is_not_exposed_on_landing_page(): void
    {
        $admin = User::factory()->create();
        Announcement::query()->create([
            'title' => 'Private draft notice',
            'content' => 'Not ready for publication.',
            'category' => 'Notice',
            'status' => 'Draft',
            'created_by' => $admin->id,
        ]);

        $this->get('/')->assertOk()->assertDontSee('Private draft notice');
    }

    public function test_resident_only_expired_and_scheduled_announcements_are_not_exposed_publicly(): void
    {
        $admin = User::factory()->create();
        foreach ([
            ['title' => 'Resident only', 'audience' => 'Residents', 'published_at' => now()],
            ['title' => 'Expired notice', 'audience' => 'Public', 'published_at' => now()->subDay(), 'expires_at' => now()->subMinute()],
            ['title' => 'Scheduled notice', 'audience' => 'Public', 'published_at' => now()->addMinute()],
        ] as $attributes) {
            Announcement::query()->create([
                'content' => 'Not for public display yet.',
                'category' => 'Notice',
                'status' => 'Published',
                'created_by' => $admin->id,
                ...$attributes,
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Resident only')
            ->assertDontSee('Expired notice')
            ->assertDontSee('Scheduled notice');
    }

    public function test_contact_form_requires_a_resident_and_rejects_honeypot_submission(): void
    {
        Notification::fake();
        $this->post('/contact', [])->assertRedirect('/login');
        $this->seed(RolesAndPermissionsSeeder::class);
        $resident = User::factory()->create(['email' => 'maria@example.test', 'account_status' => 'Active']);
        $resident->assignRole('homeowner');
        $resident->homeowner()->create(['phase' => 'Southville Phase I', 'phase_suffix' => 'A', 'block' => '1', 'lot' => '1',
            'ownership_type' => 'Owner', 'status' => 'Active', 'residency_date' => '2020-01-01']);
        $this->actingAs($resident);
        $this->post('/contact', [
            'name' => 'Maria Santos',
            'email' => 'maria@example.test',
            'phone' => '09171234567',
            'subject' => 'Office hours',
            'message' => 'May I confirm the office hours this Friday?',
        ])->assertRedirect('/homeowner/my-concerns');

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'maria@example.test',
            'status' => 'New',
        ]);

        $this->post('/contact', [
            'name' => 'Bot',
            'email' => 'bot@example.test',
            'subject' => 'Spam',
            'message' => 'Spam message',
            'website' => 'https://spam.example',
        ])->assertSessionHasErrors('website');
        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_retired_public_contact_api_cannot_accept_messages(): void
    {
        $this->postJson('/api/contact', [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.test',
            'subject' => 'Document inquiry',
            'message' => 'How can I request a certificate of residency?',
        ])->assertForbidden();

        $this->postJson('/api/contact', [
            'name' => 'Bot',
            'email' => 'bot@example.test',
            'subject' => 'Spam',
            'message' => 'Spam',
            'website' => 'https://spam.example',
        ])->assertForbidden();
        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_public_branding_uses_settings_without_exposing_the_private_storage_path(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('branding/hoa-logo.png', 'fake-png');
        SystemSetting::current()->update([
            'hoa_name' => 'Southville Community Association',
            'contact_email' => 'office@southville.test',
            'address' => 'Community Center, Brgy. Inocencio',
            'logo_path' => 'branding/hoa-logo.png',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Southville Community Association')
            ->assertSee('branding\\/logo', false)
            ->assertDontSee('branding/hoa-logo.png');

        $this->get(route('branding.logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
