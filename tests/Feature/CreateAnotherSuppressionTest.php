<?php

namespace Tests\Feature;

use App\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Resources\AuditLogs\Pages\CreateAuditLog;
use App\Filament\Resources\Certificates\Pages\CreateCertificate;
use App\Filament\Resources\Complaints\Pages\CreateComplaint;
use App\Filament\Resources\DuesSettings\Pages\CreateDuesSetting;
use App\Filament\Resources\Homeowners\Pages\CreateHomeowner;
use App\Filament\Resources\Payments\Pages\CreatePayment;
use App\Filament\Resources\ServiceRequests\Pages\CreateServiceRequest;
use App\Filament\Resources\Users\Pages\CreateUser;
use Filament\Actions\CreateAction;
use Tests\TestCase;

class CreateAnotherSuppressionTest extends TestCase
{
    public function test_create_record_pages_do_not_offer_create_and_create_another(): void
    {
        $pages = [
            CreateAnnouncement::class,
            CreateAuditLog::class,
            CreateCertificate::class,
            CreateComplaint::class,
            CreateDuesSetting::class,
            CreateHomeowner::class,
            CreatePayment::class,
            CreateServiceRequest::class,
            CreateUser::class,
            \App\Filament\Homeowner\Resources\Complaints\Pages\CreateComplaint::class,
            \App\Filament\Homeowner\Resources\ServiceRequests\Pages\CreateServiceRequest::class,
        ];

        foreach ($pages as $page) {
            $this->assertFalse(app($page)->canCreateAnother(), $page.' should not offer a second-create action.');
        }
    }

    public function test_inline_create_actions_do_not_offer_create_and_create_another(): void
    {
        $this->assertFalse(CreateAction::make()->canCreateAnother());
    }
}
