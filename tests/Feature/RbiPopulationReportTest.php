<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Households\ManageHousehold;
use App\Filament\Pages\HouseholdMembers;
use App\Filament\Pages\Households;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\HouseholdDirectory;
use App\Services\RbiPopulationReport;
use App\Services\RbiTemplatePdfRenderer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tcpdf\Fpdi;
use Tests\TestCase;

final class RbiPopulationReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('hoa_admin');
    }

    private function household(array $data = []): Household
    {
        return Household::query()->create(['identifier' => (string) Str::uuid(), 'address_key' => hash('sha256', (string) Str::uuid()),
            'street' => null, 'block' => '7', 'lot' => (string) (Household::count() + 1), 'phase' => 'Southville Phase I', 'phase_suffix' => 'A', ...$data]);
    }

    private function reviewRoster(Household $household, ?int $familyCount = null): void
    {
        $household->forceFill([
            'family_count' => $familyCount ?? $household->family_count,
            'family_count_reviewed_by' => $this->admin->id,
            'family_count_reviewed_at' => now(),
            'roster_reviewed_by' => $this->admin->id,
            'roster_reviewed_at' => now(),
        ])->save();
    }

    private function reviewMember(HouseholdMember $member): void
    {
        $profile = $member->currentHomeowner?->user;
        $linked = $member->current_homeowner_id !== null;
        $values = [
            'name' => $linked ? $profile?->full_name : $member->full_name,
            'date_of_birth' => $linked ? $profile?->date_of_birth?->toDateString() : $member->date_of_birth?->toDateString(),
            'sex' => $linked ? $profile?->sex : $member->sex,
            'birthplace' => $member->birthplace, 'contact' => $linked ? $profile?->contact_number : $member->rbi_contact_number,
            'email' => $linked ? $profile?->email : $member->rbi_email,
            'occupation_category' => $member->occupation_category, 'occupation' => $member->occupation, 'citizenship' => $member->citizenship,
            'civil_status' => $member->civil_status, 'education_level' => $member->education_level, 'education_status' => $member->education_status,
            'employment_status' => $member->employment_status, 'school_status' => $member->school_status, 'is_pwd' => $member->is_pwd,
            'is_ofw' => $member->is_ofw, 'is_solo_parent' => $member->is_solo_parent, 'is_indigenous' => $member->is_indigenous,
        ];
        $review = [];
        foreach ($values as $field => $value) {
            $review[$field] = $value === null || $value === '' ? 'unknown' : 'confirmed';
        }
        if (blank($member->occupation)) {
            $review['occupation'] = 'not_applicable';
        }
        $reviewedValues = array_combine(array_keys($values), array_map(fn ($field) => $review[$field] === 'confirmed' ? $values[$field] : null, array_keys($values)));
        $member->forceFill(['rbi_field_review' => $review, 'rbi_reviewed_values' => $reviewedValues,
            'rbi_reviewed_by' => $this->admin->id, 'rbi_reviewed_at' => now()])->save();
    }

    public function test_household_workspace_defaults_to_form_a_and_restores_the_form_c_tab_from_the_url(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'admin');

        Livewire::test(Households::class)
            ->assertSet('activeTab', 'households')
            ->assertSee(__('Form A — Households'))
            ->assertSee(__('Form A manages household records. Use a household’s member actions to review individual Form B details.'));

        Livewire::withQueryParams(['tab' => 'report'])->test(Households::class)
            ->assertSet('activeTab', 'report')
            ->assertSee(__('Form C — Monitoring report'))
            ->assertSee(__('Saved Form C snapshots'));
    }

    public function test_form_b_tab_lists_current_members_and_opens_the_existing_member_review_workflow(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'admin');
        $household = $this->household();
        $member = $household->members()->create(['full_name' => 'Current RBI Resident', 'relationship' => 'Head', 'residency_status' => 'Resident', 'sex' => 'Female', 'date_of_birth' => '1995-03-12']);
        $former = $household->members()->create(['full_name' => 'Former RBI Resident', 'relationship' => 'Other', 'residency_status' => 'Moved', 'ended_at' => now()]);

        Livewire::test(Households::class)
            ->set('activeTab', 'residents')
            ->searchTable('Current RBI Resident')
            ->assertCanSeeTableRecords([$member])
            ->assertCanNotSeeTableRecords([$former])
            ->assertSee('Current RBI Resident')
            ->assertDontSee('Former RBI Resident')
            ->assertSee(HouseholdMembers::getUrl(['household' => $household->id, 'member' => $member->id]));

        Livewire::withQueryParams(['household' => $household->id, 'member' => $member->id])->test(HouseholdMembers::class)
            ->assertSet('focusMemberId', $member->id)
            ->assertSee('Current RBI Resident');
    }

    public function test_form_b_property_search_uses_related_household_columns_and_excludes_other_properties(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'admin');
        $matching = $this->household(['block' => 'RBI42', 'lot' => 'LOT84']);
        $other = $this->household(['block' => 'OTHER', 'lot' => 'OTHER']);
        $member = $matching->members()->create(['full_name' => 'Property search resident', 'relationship' => 'Head', 'residency_status' => 'Resident']);
        $unrelated = $other->members()->create(['full_name' => 'Unrelated resident', 'relationship' => 'Head', 'residency_status' => 'Resident']);

        foreach (['RBI42', 'LOT84'] as $search) {
            Livewire::test(Households::class)->set('activeTab', 'residents')->searchTable($search)
                ->assertCanSeeTableRecords([$member])->assertCanNotSeeTableRecords([$unrelated])->assertCountTableRecords(1);
        }
    }

    public function test_preview_computes_population_brackets_and_preserves_unknown_categories(): void
    {
        $household = $this->household(['family_count' => 1]);
        $household->members()->create(['full_name' => 'Ana Resident', 'relationship' => 'Head', 'residency_status' => 'Resident',
            'date_of_birth' => '2021-11-18', 'sex' => 'Female', 'occupation' => 'Teacher', 'occupation_category' => 'professional', 'civil_status' => 'Single', 'citizenship' => 'Filipino',
            'employment_status' => 'Employed', 'is_pwd' => false, 'is_ofw' => false, 'is_solo_parent' => false, 'is_indigenous' => false]);
        $household->members()->create(['full_name' => 'Unknown Resident', 'relationship' => 'Child', 'residency_status' => 'Resident', 'ended_at' => null]);
        $household->members()->create(['full_name' => 'Former Resident', 'relationship' => 'Other', 'residency_status' => 'Moved', 'ended_at' => now()]);
        $this->reviewRoster($household, 1);
        $this->reviewMember($household->members()->where('full_name', 'Ana Resident')->firstOrFail());
        $this->reviewMember($household->members()->where('full_name', 'Unknown Resident')->firstOrFail());

        $report = app(RbiPopulationReport::class)->preview(2026, 2, Carbon::parse('2026-11-18'));

        $this->assertSame(2, $report['total_population']);
        $this->assertSame(1, $report['total_households']);
        $this->assertSame(1, $report['total_families']);
        $this->assertSame(1, $report['age_brackets']['5-9']['female']);
        $this->assertSame(1, $report['age_brackets']['unknown']['unknown']);
        $this->assertSame(['professional' => 1], $report['occupations']);
        $this->assertSame(1, $report['sectors']['labor_force']);
        $this->assertSame(1, $report['missing']['date_of_birth']);
        $this->assertSame(1, $report['missing']['sex']);
        $this->assertTrue($report['can_snapshot']);
    }

    public function test_future_birth_dates_require_review_and_never_create_negative_age_brackets(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));
        $household = $this->household(['family_count' => 1]);
        $this->reviewRoster($household, 1);
        foreach (['2026-11-21', '2036-01-01'] as $birthDate) {
            $member = $household->members()->create(['full_name' => 'Legacy future birth '.$birthDate,
                'relationship' => 'Other', 'residency_status' => 'Resident', 'date_of_birth' => $birthDate, 'sex' => 'Female']);
            $this->reviewMember($member);
        }

        $report = app(RbiPopulationReport::class)->preview(2026, 2, now());
        $this->assertSame(2, $report['total_population']);
        $this->assertSame(2, $report['age_brackets']['unknown']['female']);
        $this->assertSame(0, $report['age_brackets']['0-4']['female']);
        $this->assertSame(2, $report['missing']['date_of_birth']);
        $this->assertSame(2, $report['unreviewed_fields']['date_of_birth']);
        $this->assertSame(2, $report['review_outcomes']['date_of_birth']['not_reviewed']);
        $this->assertFalse($report['can_snapshot']);
    }

    public function test_snapshot_requires_reviewed_family_counts_and_freezes_report_data(): void
    {
        $household = $this->household();
        $household->members()->create(['full_name' => 'Resident One', 'relationship' => 'Head', 'residency_status' => 'Resident', 'date_of_birth' => '1990-01-01', 'sex' => 'Male']);

        try {
            app(RbiPopulationReport::class)->snapshot(2026, 1, $this->admin);
            $this->fail('Expected missing family count to prevent snapshot.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rbi_review', $exception->errors());
        }

        $this->assertFalse(app(RbiPopulationReport::class)->preview(2026, 1, now())['can_snapshot']);
        $this->reviewRoster($household, 2);
        $this->assertFalse(app(RbiPopulationReport::class)->preview(2026, 1, now())['can_snapshot']);
        $this->reviewMember($household->members()->firstOrFail());
        $this->assertTrue(app(RbiPopulationReport::class)->preview(2026, 1, now())['can_snapshot']);
        $snapshot = app(RbiPopulationReport::class)->snapshot(2026, 1, $this->admin);
        $household->members()->first()->update(['occupation' => 'Changed later']);

        $this->assertSame(2, $snapshot->fresh()->report_data['total_families']);
        $this->assertSame([], $snapshot->fresh()->report_data['occupations']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'RbiReport.snapshot_created', 'auditable_id' => $snapshot->id]);
    }

    public function test_year_and_semester_are_validated(): void
    {
        $this->expectException(ValidationException::class);
        app(RbiPopulationReport::class)->preview(now()->year + 1, 3, now());
    }

    public function test_form_a_keeps_large_rosters_and_long_household_fields_on_continuation_pages(): void
    {
        $household = $this->household(['street' => str_repeat('Long street detail ', 5)]);
        foreach (range(1, 13) as $number) {
            $household->members()->create([
                'full_name' => 'Resident '.$number.' '.str_repeat('Extended Name ', 12),
                'relationship' => $number === 1 ? 'Head' : 'Other',
                'residency_status' => 'Resident',
            ]);
        }

        $content = app(RbiTemplatePdfRenderer::class)->formA(
            $household,
            $household->members()->with(['currentHomeowner.user'])->whereNull('ended_at')->orderBy('id')->get(),
        );
        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString($content));

        $this->assertGreaterThan(2, $pages);
        $size = $reader->getTemplateSize($reader->importPage(1));
        $this->assertEqualsWithDelta(355.6, $size['width'], 0.2);
        $this->assertEqualsWithDelta(215.9, $size['height'], 0.2);
    }

    public function test_form_c_counts_active_households_without_current_members_after_family_review(): void
    {
        $household = $this->household(['family_count' => 0]);
        $this->reviewRoster($household, 0);

        $report = app(RbiPopulationReport::class)->preview(2026, 1, Carbon::parse('2026-06-30'));

        $this->assertSame(0, $report['total_population']);
        $this->assertSame(1, $report['total_households']);
        $this->assertSame(0, $report['total_families']);
        $this->assertTrue($report['can_snapshot']);
    }

    public function test_form_b_and_form_c_pdfs_are_admin_only_and_private(): void
    {
        $household = $this->household(['family_count' => 1]);
        $member = $household->members()->create(['full_name' => 'Resident One', 'relationship' => 'Head', 'residency_status' => 'Resident']);
        $this->reviewRoster($household, 1);
        $this->reviewMember($member);
        $snapshot = app(RbiPopulationReport::class)->snapshot(now()->year, 1, $this->admin);

        $formB = $this->actingAs($this->admin, 'admin')->get(route('admin.rbi.form-b.pdf', $member))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertPrivatePdf($formB);
        $this->assertPdfTemplate($formB->getContent(), 2, 210.01, 297.0);
        $formC = $this->actingAs($this->admin, 'admin')->get(route('admin.rbi.form-c.pdf', $snapshot))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertPrivatePdf($formC);
        $this->assertPdfTemplate($formC->getContent(), 3, 215.9, 279.4);

        $staff = User::factory()->create();
        $staff->assignRole('hoa_staff');
        Auth::guard('admin')->logout();
        $formA = $this->actingAs($staff, 'staff')->get(route('rbi.form-a.pdf', $household))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertPdfTemplate($formA->getContent(), 2, 355.6, 215.9);
        $this->get(route('admin.rbi.form-b.pdf', $member))->assertRedirect();
    }

    public function test_form_b_pdf_renders_linked_profiles_with_nullable_name_parts(): void
    {
        $resident = User::factory()->create([
            'first_name' => 'Maria', 'middle_name' => null, 'last_name' => 'Santos', 'suffix' => null,
        ]);
        $resident->assignRole('homeowner');
        $homeowner = $resident->homeowner()->create([
            'house_number' => '12', 'street' => 'RBI Street', 'block' => '4', 'lot' => '12',
            'phase' => 'Southville Phase I', 'ownership_type' => 'Owner', 'residency_date' => '2020-01-01', 'status' => 'Active',
        ]);
        $member = HouseholdMember::query()->where('current_homeowner_id', $homeowner->id)->firstOrFail();

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.rbi.form-b.pdf', $member));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertPrivatePdf($response);
        $this->assertPdfTemplate($response->getContent(), 2, 210.01, 297.0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'RbiFormB.exported', 'auditable_id' => $member->id, 'user_id' => $this->admin->id]);
        $member->forceFill(['full_name' => 'Legacy roster name'])->save();
        Filament::setCurrentPanel('admin');
        Livewire::test(Households::class)->set('activeTab', 'residents')->searchTable('Maria Santos')
            ->assertCanSeeTableRecords([$member])
            ->assertTableActionHasUrl('exportFormB', route('admin.rbi.form-b.pdf', $member), $member);
    }

    private function assertPrivatePdf(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    private function assertPdfTemplate(string $content, int $pages, float $width, float $height): void
    {
        $reader = new Fpdi;
        $this->assertSame($pages, $reader->setSourceFile(StreamReader::createByString($content)));
        $size = $reader->getTemplateSize($reader->importPage(1));
        $this->assertEqualsWithDelta($width, $size['width'], 0.2);
        $this->assertEqualsWithDelta($height, $size['height'], 0.2);
    }

    public function test_workspace_previews_snapshots_and_saves_form_b_details_without_changing_identity(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'admin');
        $household = $this->household(['family_count' => 1]);
        $member = $household->members()->create(['full_name' => 'Resident One', 'relationship' => 'Head', 'residency_status' => 'Resident']);

        $this->reviewRoster($household, 1);

        $review = array_fill_keys(RbiPopulationReport::REVIEW_FIELDS, 'unknown');
        foreach (['name', 'birthplace', 'contact', 'email', 'occupation_category', 'occupation', 'citizenship', 'civil_status', 'education_level', 'education_status', 'employment_status', 'school_status', 'is_pwd', 'is_solo_parent', 'is_indigenous'] as $field) {
            $review[$field] = 'confirmed';
        }

        Livewire::withQueryParams(['household' => $household->id])->test(HouseholdMembers::class)
            ->callTableAction('editRbiDetails', $member, data: [
                'birthplace' => 'Quezon City', 'rbi_contact_number' => '09171234567', 'rbi_email' => 'resident@example.test',
                'occupation' => 'Teacher', 'occupation_category' => 'professional', 'citizenship' => 'Filipino', 'civil_status' => 'Single',
                'education_level' => 'College', 'education_status' => 'Graduate', 'employment_status' => 'Employed',
                'school_status' => 'Not applicable', 'is_pwd' => '0', 'is_ofw' => 'unknown', 'is_solo_parent' => '0', 'is_indigenous' => '0',
                'rbi_field_review' => $review,
            ])->assertHasNoErrors();

        Livewire::test(Households::class)
            ->set('rbiYear', now()->year)
            ->set('rbiSemester', 2)
            ->call('previewRbiReport')
            ->assertSet('activeTab', 'report')
            ->assertSet('rbiPreview.total_population', 1)
            ->assertSee(__('RBI Form C — Semestral Monitoring Report'))
            ->call('saveRbiReport')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('rbi_report_snapshots', ['year' => now()->year, 'semester' => 2]);

        $this->assertDatabaseHas('household_members', ['id' => $member->id, 'full_name' => 'Resident One', 'occupation' => 'Teacher', 'is_ofw' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'RbiResident.updated', 'auditable_id' => $member->id]);
    }

    public function test_linked_verified_profile_is_the_source_for_shared_identity_and_directory_sync_keeps_rbi_fields(): void
    {
        $resident = User::factory()->create(['first_name' => 'Rbi', 'last_name' => 'Resident', 'date_of_birth' => '2000-01-02', 'sex' => 'Female']);
        $resident->assignRole('homeowner');
        $homeowner = $resident->homeowner()->create([
            'house_number' => '1', 'street' => 'Sample Street', 'block' => '1', 'lot' => '2', 'phase' => 'Southville Phase I',
            'ownership_type' => 'Co-owner', 'residency_date' => '2020-01-01', 'status' => 'Active',
        ]);
        $member = HouseholdMember::query()->where('current_homeowner_id', $homeowner->id)->firstOrFail();
        $household = $member->household;
        $household->update(['family_count' => 1]);
        $member->update(['date_of_birth' => '1980-01-01', 'sex' => 'Male', 'occupation' => 'Teacher', 'citizenship' => 'Filipino', 'civil_status' => 'Single']);
        $this->reviewRoster($household, 1);
        $this->reviewMember($member->fresh());

        app(HouseholdDirectory::class)->synchronize($homeowner);
        $report = app(RbiPopulationReport::class)->preview(2026, 1, Carbon::parse('2026-01-01'));

        $this->assertSame(1, $report['age_brackets']['25-29']['female']);
        $this->assertSame(0, $report['age_brackets']['45-49']['male']);
        $this->assertDatabaseHas('household_members', ['id' => $member->id, 'occupation' => 'Teacher', 'civil_status' => 'Single']);
        $this->assertSame('2000-01-02', $resident->fresh()->date_of_birth->toDateString());
        $this->assertSame('Female', $resident->fresh()->sex);
    }

    public function test_rbi_workspace_labels_have_filipino_translations(): void
    {
        app()->setLocale('fil');

        $this->assertSame('RBI Form A — Sambahayan at mga miyembro nito', __('RBI Form A — Household and household members'));
        $this->assertSame('RBI Form C — Semestral na Ulat sa Pagsubaybay', __('RBI Form C — Semestral Monitoring Report'));
        $this->assertSame('Form A — Mga sambahayan', __('Form A — Households'));
        $this->assertSame('Form B — Mga indibidwal na residente', __('Form B — Individual residents'));
        $this->assertSame('Form C — Ulat sa pagsubaybay', __('Form C — Monitoring report'));
        $this->assertSame('Buod ng populasyon', __('Population summary'));
        $this->assertSame('Oo', __('Yes'));
        $this->assertSame('Bilang ng pamilya', __('Number of families'));
    }

    public function test_changed_confirmed_profile_value_requires_fresh_form_b_review(): void
    {
        $resident = User::factory()->create(['date_of_birth' => '1990-01-01', 'sex' => 'Female']);
        $resident->assignRole('homeowner');
        $homeowner = $resident->homeowner()->create([
            'house_number' => '1', 'street' => 'Sample Street', 'block' => '1', 'lot' => '2', 'phase' => 'Southville Phase I',
            'ownership_type' => 'Owner', 'residency_date' => '2020-01-01', 'status' => 'Active',
        ]);
        $member = HouseholdMember::query()->where('current_homeowner_id', $homeowner->id)->firstOrFail();
        $this->reviewRoster($member->household, 1);
        $this->reviewMember($member);
        $resident->update(['date_of_birth' => '1991-01-01']);

        $report = app(RbiPopulationReport::class)->preview(now()->year, 1, now());

        $this->assertFalse($report['can_snapshot']);
        $this->assertSame(1, $report['unreviewed_fields']['date_of_birth']);
        $this->assertSame(1, $report['age_brackets']['unknown']['female']);
    }

    public function test_confirmed_no_sector_values_are_not_counted_as_yes_and_review_outcomes_are_disclosed(): void
    {
        $household = $this->household(['family_count' => 1]);
        $member = $household->members()->create(['full_name' => 'Resident One', 'relationship' => 'Head', 'residency_status' => 'Resident',
            'is_pwd' => false, 'is_ofw' => null]);
        $this->reviewRoster($household, 1);
        $this->reviewMember($member);

        $report = app(RbiPopulationReport::class)->preview(now()->year, 1, now());

        $this->assertSame(0, $report['sectors']['pwd']);
        $this->assertGreaterThan(0, $report['review_dispositions']['unknown']);
        $this->assertTrue($report['can_snapshot']);
    }

    public function test_form_a_member_edit_invalidates_roster_and_form_b_review(): void
    {
        $household = $this->household(['family_count' => 1]);
        $member = $household->members()->create(['full_name' => 'Resident One', 'relationship' => 'Other', 'residency_status' => 'Resident']);
        $this->reviewRoster($household, 1);
        $this->reviewMember($member);

        app(ManageHousehold::class)->saveMember($household->id, $member->id, [
            'full_name' => 'Resident Updated', 'relationship' => 'Other', 'residency_status' => 'Resident',
        ], $this->admin);

        $this->assertNull($household->fresh()->roster_reviewed_at);
        $this->assertNull($member->fresh()->rbi_reviewed_at);
        $this->assertFalse(app(RbiPopulationReport::class)->preview(now()->year, 1, now())['can_snapshot']);
    }
}
