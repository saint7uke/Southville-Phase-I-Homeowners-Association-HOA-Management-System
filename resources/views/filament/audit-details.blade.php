<dl class="hoa-audit-details">
    @foreach (['auditable_type' => 'Record type', 'auditable_id' => 'Record ID', 'panel' => 'Panel', 'ip_address' => 'IP address', 'created_at' => 'Date and time'] as $key => $label)
        <dt>{{ __($label) }}</dt><dd>{{ $record->{$key} }}</dd>
    @endforeach
    @php($oldValues = collect($record->old_values ?? [])->except(['panel', 'created_at', 'updated_at', 'deleted_at', 'ip_address', 'user_agent', 'remember_token', 'password']))
    @if($oldValues->isNotEmpty())
        <dt>{{ __('Previous values') }}</dt>
        <dd><dl class="hoa-audit-details__values">@foreach($oldValues as $key => $value)<dt>{{ __(str($key)->replace('_', ' ')->ucfirst()) }}</dt><dd>{{ is_scalar($value) || $value === null ? ($value ?? '—') : __('Updated') }}</dd>@endforeach</dl></dd>
    @endif
</dl>
