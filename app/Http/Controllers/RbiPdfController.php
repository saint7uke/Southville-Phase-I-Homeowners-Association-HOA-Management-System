<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\RbiReportSnapshot;
use App\Services\RbiTemplatePdfRenderer;
use App\Support\OperationalAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RbiPdfController extends Controller
{
    public function formA(Request $request, Household $household)
    {
        OperationalAccess::authorize($request->user(), 'manage_homeowners');
        abort_if($household->trashed(), 404);
        $members = $household->members()->with(['currentHomeowner.user'])->whereNull('ended_at')->orderBy('id')->get();
        $content = app(RbiTemplatePdfRenderer::class)->formA($household, $members);
        $this->audit($request, $household, 'RbiFormA.exported');

        return $this->pdfResponse($content, 'rbi-form-a-'.$household->identifier.'.pdf');
    }

    public function formB(Request $request, HouseholdMember $member)
    {
        $actor = $request->user('admin');
        OperationalAccess::authorize($actor, 'manage_homeowners', true);
        abort_if($member->trashed() || $member->ended_at !== null || $member->household?->trashed(), 404);
        $member->load(['household', 'currentHomeowner.user']);
        $content = app(RbiTemplatePdfRenderer::class)->formB($member);
        $this->audit($request, $member, 'RbiFormB.exported');

        return $this->pdfResponse($content, 'rbi-form-b-'.$member->id.'.pdf');
    }

    public function formC(Request $request, RbiReportSnapshot $snapshot)
    {
        $actor = $request->user('admin');
        OperationalAccess::authorize($actor, 'manage_homeowners', true);
        $content = app(RbiTemplatePdfRenderer::class)->formC($snapshot->report_data, $snapshot);
        $this->audit($request, $snapshot, 'RbiFormC.exported');

        return $this->pdfResponse($content, 'rbi-form-c-'.$snapshot->year.'-s'.$snapshot->semester.'-'.$snapshot->id.'.pdf');
    }

    private function pdfResponse(string $content, string $filename): Response
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function audit(Request $request, Household|HouseholdMember|RbiReportSnapshot $record, string $action): void
    {
        $actor = $request->user('admin') ?? $request->user('staff');
        AuditLog::query()->create([
            'user_id' => $actor?->id, 'panel' => $actor?->hasRole('hoa_admin') ? 'admin' : 'staff', 'action' => $action,
            'auditable_type' => $record::class, 'auditable_id' => $record->getKey(),
            'new_values' => ['format' => 'pdf'], 'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);
    }
}
