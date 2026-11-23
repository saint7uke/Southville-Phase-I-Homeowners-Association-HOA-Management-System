<x-filament-panels::page>
    <p>{{ __('RBI Form A and Form B use the same linked household-member record. Ask residents to confirm their details, then select a review outcome for every field. Unreviewed or changed values block Form C snapshots.') }}</p>
    <p>{{ \App\Models\Household::withTrashed()->find($householdId)?->full_address }}</p>
    @if ($focusMemberId)
        <p role="status">{{ __('Showing the selected resident. Choose Edit RBI Form B details to review their individual record.') }}</p>
    @endif
    @php($headStatus = $this->headStatus())
    <p><strong>{{ __('Household head') }}:</strong> {{ $headStatus['head_name'] ?? __('Not assigned') }}</p>
    @if($headStatus['warning']) <p role="status">{{ $headStatus['warning'] }}</p> @endif
    {{ $this->table }}
</x-filament-panels::page>
