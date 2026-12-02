<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Models\BillingSmsDispatch;
use App\Models\BulkBillingRun;
use App\Models\SmsDelivery;
use App\Services\Sms\BillingSms;
use App\Services\Sms\SmsDeviceStatus;
use App\Services\Sms\SmsEligibility;
use App\Support\AuthenticatedActor;
use App\Support\OperationalAccess;
use Filament\Actions\Action;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;

trait InteractsWithBillingSms
{
    #[Url(as: 'smsPreview')]
    public ?int $smsDispatchId = null;

    public array $smsSelected = [];

    public string $smsSearch = '';

    public int $smsPage = 1;

    public function canManageBillingSms(): bool
    {
        $actor = app(AuthenticatedActor::class)->user();

        return OperationalAccess::allows($actor, 'manage_settings', true) && OperationalAccess::allows($actor, 'manage_dues', true)
            && OperationalAccess::allows($actor, 'manage_payments', true);
    }

    private function smsContext(): BillingSmsDispatch
    {
        app(BillingSms::class)->authorize(app(AuthenticatedActor::class)->user());
        $dispatch = BillingSmsDispatch::findOrFail($this->smsDispatchId);
        abort_unless((int) $dispatch->bulk_billing_run_id === $this->billingRunId, 404);

        return $dispatch;
    }

    public function previewBillingSms(): void
    {
        $dispatch = app(BillingSms::class)->preview(BulkBillingRun::findOrFail($this->billingRunId), app(AuthenticatedActor::class)->user());
        $this->smsDispatchId = $dispatch->id;
        $this->smsSelected = [];
        $this->smsSearch = '';
        $this->smsPage = 1;
        app(SmsDeviceStatus::class)->check(true);
    }

    public function selectAllBillingSms(): void
    {
        $dispatch = $this->smsContext();
        abort_unless($dispatch->status === 'Preview', 422);
        $this->smsSelected = $dispatch->notices()->where('status', 'Eligible')->pluck('id')->all();
    }

    public function clearBillingSmsSelection(): void
    {
        $this->smsContext();
        $this->smsSelected = [];
    }

    public function cancelBillingSms(): void
    {
        $this->smsContext();
        $this->smsDispatchId = null;
        $this->smsSelected = [];
    }

    public function updatingSmsSearch(): void
    {
        $this->smsPage = 1;
    }

    public function smsPageTo(int $page): void
    {
        $this->smsContext();
        $this->smsPage = max(1, $page);
    }

    public function processBillingSms(): void
    {
        app(BillingSms::class)->process($this->smsContext(), app(AuthenticatedActor::class)->user());
    }

    public function refreshBillingSmsDevice(): void
    {
        $this->smsContext();
        app(SmsDeviceStatus::class)->check(true);
    }

    protected function billingSmsData(): array
    {
        $dispatch = null;
        $rows = null;
        $selectedCount = $segments = 0;
        $deliveryCounts = [];
        if ($this->smsDispatchId !== null) {
            $dispatch = $this->smsContext();
            $this->validate(['smsSelected' => ['array', 'max:10000'], 'smsSelected.*' => ['integer']]);
            $selected = $dispatch->notices()->when($dispatch->status === 'Preview', fn ($query) => $query->whereIn('id', $this->smsSelected)->where('status', 'Eligible'),
                fn ($query) => $query->where('selected', true))->get();
            $selectedCount = $selected->count();
            $segments = $selected->sum(fn ($notice) => $notice->snapshot['segments'] ?? 0);
            // Search in authorized decrypted snapshots; page rows never become public Livewire properties.
            $filtered = $dispatch->notices()->orderBy('id')->get()->filter(function ($notice): bool {
                $term = mb_strtolower(mb_substr(trim($this->smsSearch), 0, 100));
                $snapshot = $notice->snapshot ?? [];

                return $term === '' || str_contains(mb_strtolower(($snapshot['name'] ?? '').' '.($snapshot['label'] ?? '').' '.$notice->status.' '.$notice->reason), $term);
            })->values();
            $rows = new LengthAwarePaginator($filtered->forPage($this->smsPage, 10), $filtered->count(), 10, $this->smsPage);
            $deliveryCounts = SmsDelivery::whereIn('id', $dispatch->notices()->whereNotNull('sms_delivery_id')->select('sms_delivery_id'))
                ->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status')->all();
        }

        return ['smsDispatch' => $dispatch, 'smsRows' => $rows, 'smsSelectedCount' => $selectedCount,
            'smsEstimatedSegments' => $segments, 'smsDeliveryCounts' => $deliveryCounts,
            'smsNoticeCounts' => $dispatch?->notices()->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status')->all() ?? [],
            'billingSmsEnabled' => app(SmsEligibility::class)->enabled('billing'),
            'billingSmsDevice' => $this->canManageBillingSms() ? app(SmsDeviceStatus::class)->stored() : null];
    }

    protected function confirmBillingSmsAction(): Action
    {
        return Action::make('confirmBillingSms')->label(__('Confirm Billing SMS'))->requiresConfirmation()
            ->visible(fn (): bool => $this->canManageBillingSms() && $this->smsDispatchId !== null && $this->workspaceTab === 'billing'
                && BillingSmsDispatch::whereKey($this->smsDispatchId)->where('status', 'Preview')->exists())
            ->modalDescription(function (): string {
                $data = $this->billingSmsData();

                return __('Queue notices for :count selected properties, approximately :segments SMS segments? This does not create bills or guarantee delivery.', ['count' => $data['smsSelectedCount'], 'segments' => $data['smsEstimatedSegments']]);
            })->action(function (): void {
                app(BillingSms::class)->confirm($this->smsContext(), $this->smsSelected, app(AuthenticatedActor::class)->user());
                $this->processBillingSms();
            });
    }
}
