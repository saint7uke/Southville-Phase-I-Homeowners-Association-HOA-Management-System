<!doctype html><html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><style>
@page { margin: 18mm; } body { font: 11px DejaVu Sans; color: #17212b; } h1 { font-size: 16px; } table { width: 100%; border-collapse: collapse; } th,td { border: 1px solid #74808a; padding: 7px; text-align: left; } th { width: 33%; background: #eef2f5; }
</style></head><body><h1>{{ __('RBI Form B — Individual resident information') }}</h1><p>{{ __('HOA review copy — verify before external submission. Official signatory fields are blank.') }}</p>
<p><strong>{{ __('Region') }}:</strong> __________ &nbsp; <strong>{{ __('Province') }}:</strong> __________ &nbsp; <strong>{{ __('City / Municipality') }}:</strong> __________ &nbsp; <strong>{{ __('Barangay') }}:</strong> __________</p>
<table>
@foreach($rbiDisplay as $label => $value)
<tr><th>{{ __($label) }}</th><td>{{ $value }}</td></tr>
@endforeach
</table><p>{{ __('Generated') }} {{ now()->format('Y-m-d H:i') }}.</p><p>{{ __('Accomplished by') }}: ____________________ &nbsp; {{ __('Attested by') }}: ____________________</p><p>{{ __('Barangay Secretary signature') }}: ____________________ &nbsp; {{ __('Punong Barangay signature') }}: ____________________</p>
</body></html>
