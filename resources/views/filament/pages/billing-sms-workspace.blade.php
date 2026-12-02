@if ($billingRun && in_array($billingRun->status, ['Completed', 'Paused'], true))
    <x-filament::section>
        <x-slot name="heading">{{ __('Send Billing SMS') }}</x-slot>
        @if (! $this->canManageBillingSms())
            <p>{{ __('Billing SMS requires Admin review and confirmation. Staff billing access is unchanged.') }}</p>
        @else
            <p>{{ __('Billing and SMS are separate. Reviewing recipients sends nothing and does not change bills.') }}</p>
            @if ($billingRun->status === 'Paused')<p role="alert">{{ __('Billing is paused. Only successfully created bills can be included; unprocessed properties are excluded.') }}</p>@endif
            <div class="hoa-workspace-actions"><x-filament::button color="gray" wire:click="previewBillingSms" wire:loading.attr="disabled" :disabled="! $billingRun->items()->where('status', 'Created')->exists()">{{ __('Review SMS recipients') }}</x-filament::button></div>
            @if (! $billingSmsEnabled)<p role="alert">{{ __('Billing notice SMS is disabled. Enable it in SMS Settings before confirmation.') }}</p>@endif
            @error('billingSms')<p role="alert">{{ $message }}</p>@enderror
            @if ($smsDispatch)
                <div @if ($smsDispatch->status === 'Queuing') wire:poll.2s="processBillingSms" @endif>
                    <h3>{{ __('SMS review') }} #{{ $smsDispatch->id }} · {{ __($smsDispatch->status) }}</h3>
                    <div class="hoa-summary-grid">
                        <div><span>{{ __('Selected properties') }}</span><strong>{{ $smsSelectedCount }}</strong></div>
                        <div><span>{{ __('Estimated SMS segments') }}</span><strong>{{ $smsEstimatedSegments }}</strong></div>
                        <div><span>{{ __('Device condition') }}</span><strong>{{ __($billingSmsDevice['state']) }}</strong></div>
                    </div>
                    <p>{{ __('Estimates are not SIM load balance, a price quote, or a delivery guarantee. Daily limits and sending hours still apply.') }}</p>
                    <x-filament::button color="gray" wire:click="refreshBillingSmsDevice" wire:loading.attr="disabled">{{ __('Check SMS Device') }}</x-filament::button>
                    <p>@foreach ($smsNoticeCounts as $status => $count)<span>{{ __($status) }}: {{ $count }} </span>@endforeach</p>
                    @foreach ($smsDeliveryCounts as $status => $count)<span>{{ __($status) }}: {{ $count }} </span>@endforeach
                    @if ($smsDispatch->status === 'Preview')
                        <p>{{ __('No recipients are selected automatically. Select properties, review each message, then confirm separately.') }}</p>
                        <div class="hoa-workspace-actions">
                            <x-filament::button color="gray" wire:click="selectAllBillingSms">{{ __('Select all eligible') }}</x-filament::button>
                            <x-filament::button color="gray" wire:click="clearBillingSmsSelection">{{ __('Clear selection') }}</x-filament::button>
                            <x-filament::button color="gray" wire:click="cancelBillingSms">{{ __('Cancel SMS review') }}</x-filament::button>
                            <x-filament::button wire:click="mountAction('confirmBillingSms')" :disabled="! $billingSmsEnabled || ! $smsSelectedCount || ! $billingSmsDevice['ready']">{{ __('Confirm Billing SMS') }}</x-filament::button>
                        </div>
                    @elseif ($smsDispatch->status === 'Queuing')
                        <p role="status">{{ __('Queuing in small batches. You may return to this review to resume.') }}</p>
                        <x-filament::button color="gray" wire:click="processBillingSms">{{ __('Continue processing') }}</x-filament::button>
                    @else
                        <p role="status">{{ __('Review delivery results below. Queued or Accepted does not mean Delivered; failed or uncertain notices are not automatically resent.') }}</p>
                    @endif
                </div>
                <label for="billing-sms-search">{{ __('Search SMS recipients or properties') }}</label>
                <x-filament::input.wrapper><x-filament::input id="billing-sms-search" wire:model.live.debounce.350ms="smsSearch" maxlength="100" /></x-filament::input.wrapper>
                <div class="hoa-annual-scroll" tabindex="0" role="region" aria-label="{{ __('Billing SMS recipients and messages') }}">
                    <table class="hoa-annual-table"><thead><tr>@foreach (['Select', 'Property address', 'Recipient', 'Phone number', 'Message preview', 'Segments', 'Status', 'Reason'] as $heading)<th>{{ __($heading) }}</th>@endforeach</tr></thead><tbody>
                    @forelse ($smsRows as $notice)
                        @php($snapshot = $notice->snapshot ?? [])
                        <tr wire:key="billing-sms-{{ $notice->id }}">
                            <td>@if ($smsDispatch->status === 'Preview' && $notice->status === 'Eligible')<input type="checkbox" wire:model.live="smsSelected" value="{{ $notice->id }}" aria-label="{{ __('Select property') }} {{ $snapshot['label'] ?? '' }}">@endif</td>
                            <td>{{ $snapshot['label'] ?? __('Content expired') }}</td><td>{{ $snapshot['name'] ?? '—' }}</td>
                            <td>{{ isset($snapshot['phone']) ? \App\Support\PhilippineMobile::mask($snapshot['phone']) : '—' }}</td>
                            <td style="min-width:16rem;white-space:normal">{{ $snapshot['body'] ?? '—' }}</td><td>{{ $snapshot['segments'] ?? '—' }}</td>
                            <td>{{ $notice->sms_delivery_id ? __(\App\Models\SmsDelivery::find($notice->sms_delivery_id)?->status ?? $notice->status) : __($notice->status) }}</td><td style="min-width:12rem;white-space:normal">{{ __($notice->reason ?? '') }}</td>
                        </tr>
                    @empty<tr><td colspan="8">{{ __('No matching SMS recipients.') }}</td></tr>@endforelse
                    </tbody></table>
                </div>
                <div class="hoa-workspace-actions">
                    <x-filament::button color="gray" wire:click="smsPageTo({{ max(1, $smsRows->currentPage() - 1) }})" :disabled="$smsRows->onFirstPage()">{{ __('Previous') }}</x-filament::button>
                    <span>{{ $smsRows->currentPage() }} / {{ $smsRows->lastPage() }}</span>
                    <x-filament::button color="gray" wire:click="smsPageTo({{ $smsRows->currentPage() + 1 }})" :disabled="! $smsRows->hasMorePages()">{{ __('Next') }}</x-filament::button>
                </div>
            @endif
        @endif
    </x-filament::section>
@endif
