<dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div><dt class="font-medium">{{ __('Certificate no.') }}</dt><dd>{{ $record->certificate_number }}</dd></div>
    <div><dt class="font-medium">{{ __('Resident') }}</dt><dd>{{ $record->homeowner?->user?->full_name ?? __('Unavailable') }}</dd></div>
    <div><dt class="font-medium">{{ __('Certificate Type') }}</dt><dd>{{ $record->type }}</dd></div>
    <div><dt class="font-medium">{{ __('Status') }}</dt><dd>{{ __($record->status) }}</dd></div>
    <div class="sm:col-span-2"><dt class="font-medium">{{ __('Certificate Purpose') }}</dt><dd class="whitespace-pre-wrap">{{ $record->purpose ?: '—' }}</dd></div>
    <div><dt class="font-medium">{{ __('Issued') }}</dt><dd>{{ $record->issued_at?->format('M j, Y g:i A') ?? '—' }}</dd></div>
    <div><dt class="font-medium">{{ __('Expires') }}</dt><dd>{{ $record->expires_at?->format('M j, Y') ?? __('No expiry') }}</dd></div>
    <div><dt class="font-medium">{{ __('Collection') }}</dt><dd>{{ __($record->collected_at ? 'Collected' : ($record->ready_for_pickup_at ? 'Ready for pickup' : 'Awaiting preparation')) }}</dd></div>
    @if($record->collected_at)<div><dt class="font-medium">{{ __('Collected at') }}</dt><dd>{{ $record->collected_at->format('M j, Y g:i A') }}</dd></div>@endif
</dl>
