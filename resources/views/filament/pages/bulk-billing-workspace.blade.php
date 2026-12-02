@if ($billingHistory->isNotEmpty())
    <x-filament::section collapsible collapsed>
        <x-slot name="heading">{{ __('Billing previews and runs') }}</x-slot>
        <p>{{ __('Select a saved run to review its results or resume unfinished processing.') }}</p>
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;margin-top:1rem">
            @foreach ($billingHistory as $history)
                <x-filament::button color="gray" wire:click="openBillingRun({{ $history->id }})">#{{ $history->id }} · {{ $history->billing_year }} · {{ $history->start_month }}–{{ $history->end_month }} · {{ __($history->status) }}</x-filament::button>
            @endforeach
        </div>
    </x-filament::section>
@endif
@if ($billingRun)
    <x-filament::section style="min-width:0">
        <x-slot name="heading">{{ __('Billing run') }} #{{ $billingRun->id }} · {{ __($billingRun->status) }}</x-slot>
        <div @if ($billingRun->status === 'Running') wire:poll.2s="processBilling" @endif>
            <p><strong>{{ $billingRun->schedule_snapshot['name'] }}</strong> · PHP {{ $billingRun->schedule_snapshot['amount'] }} / {{ __('Month') }} · {{ $billingRun->billing_year }} · {{ $billingRun->start_month }}–{{ $billingRun->end_month }}</p>
            <dl style="display:flex;flex-wrap:wrap;gap:1.25rem;margin:1rem 0">
                <div><dt>{{ __('Properties') }}</dt><dd><strong>{{ $billingRun->items()->distinct()->count('property_key') }}</strong></dd></div>
                @foreach (['Ready' => 'Remaining / new bills', 'Created' => 'Created', 'Existing' => 'Existing', 'Skipped' => 'Skipped', 'Failed' => 'Failed'] as $status => $label)
                    <div><dt>{{ __($label) }}</dt><dd><strong>{{ $billingCounts[$status] ?? 0 }}</strong></dd></div>
                @endforeach
                <div><dt>{{ __('New-charge total') }}</dt><dd><strong>PHP {{ \App\Support\Money::fromMinor(($billingCounts['Ready'] ?? 0) * \App\Support\Money::toMinor($billingRun->schedule_snapshot['amount'])) }}</strong></dd></div>
                <div><dt>{{ __('Issued-charge total') }}</dt><dd><strong>PHP {{ \App\Support\Money::fromMinor(($billingCounts['Created'] ?? 0) * \App\Support\Money::toMinor($billingRun->schedule_snapshot['amount'])) }}</strong></dd></div>
            </dl>
            <p>{{ __('Past months may already be overdue under existing rules. Future charges keep their original due dates; existing balances and payments are not changed.') }}</p>
            @if ($billingRun->status === 'Preview')
                <p>{{ __('Review the property list and totals, then use Confirm and issue monthly bills above.') }}</p>
            @elseif ($billingRun->status === 'Running')
                <p role="status">{{ __('Processing in small batches. You may return to this run to resume safely.') }}</p>
                <x-filament::button color="gray" wire:click="processBilling" wire:loading.attr="disabled">{{ __('Continue processing') }}</x-filament::button>
            @elseif ($billingRun->status === 'Paused')
                <p role="alert">{{ __('Schedule changed. Create and confirm a new preview.') }}</p>
            @else
                <p role="status">{{ __('Processing completed. Review created, existing, skipped, and failed counts; completed does not mean every property was billed.') }}</p>
            @endif
        </div>
        <div style="margin-top:1rem;max-width:24rem">
            <label for="billing-property-search">{{ __('Search billing properties or status') }}</label>
            <x-filament::input.wrapper><x-filament::input id="billing-property-search" wire:model.live.debounce.350ms="billingSearch" maxlength="100" /></x-filament::input.wrapper>
        </div>
        <div class="hoa-annual-scroll" tabindex="0" role="region" aria-label="{{ __('Billing property details') }}" style="max-width:100%;overflow-x:auto;margin-top:1rem">
            <table class="hoa-annual-table"><thead><tr>
                @foreach (['Property address', 'Month', 'Due date', 'Charges', 'Status', 'Reason'] as $heading)<th>{{ __($heading) }}</th>@endforeach
            </tr></thead><tbody>
            @forelse ($billingItems as $item)
                <tr><td style="min-width:12rem;max-width:20rem;white-space:normal">{{ $item->property_label }}</td><td>{{ __(date('F', mktime(0, 0, 0, $item->billing_month, 1))) }}</td><td>{{ $item->due_date->format('M d, Y') }}</td><td>PHP {{ $item->amount }}</td><td>{{ __($item->status) }}</td><td style="min-width:14rem;max-width:28rem;white-space:normal">{{ __($item->reason ?? ($item->status === 'Created' ? 'Created' : 'Ready for confirmation.')) }}</td></tr>
            @empty<tr><td colspan="6">{{ __('No matching billing properties.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;margin-top:1rem">
            <x-filament::button color="gray" wire:click="billingPage({{ max(1, $billingItems->currentPage() - 1) }})" :disabled="$billingItems->onFirstPage()">{{ __('Previous') }}</x-filament::button>
            <span>{{ $billingItems->currentPage() }} / {{ $billingItems->lastPage() }}</span>
            <x-filament::button color="gray" wire:click="billingPage({{ $billingItems->currentPage() + 1 }})" :disabled="! $billingItems->hasMorePages()">{{ __('Next') }}</x-filament::button>
        </div>
    </x-filament::section>
@endif
