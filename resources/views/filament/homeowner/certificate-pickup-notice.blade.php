<div>
    <p data-i18n="Certificates must be collected at the HOA office with the required signature and dry seal.">{{ __('Certificates must be collected at the HOA office with the required signature and dry seal.') }}</p>
    @if ($standalone->isNotEmpty())
        <details><summary data-i18n="Previously issued certificates">{{ __('Previously issued certificates') }}</summary>
            @foreach ($standalone as $certificate)
                <p>{{ $certificate->type }} · <span class="hoa-status-chip {{ \App\Support\StatusColor::cssClass($certificate->status) }}">{{ __($certificate->status) }}</span> · <span class="hoa-status-chip {{ \App\Support\StatusColor::cssClass($certificate->collected_at ? 'Collected' : ($certificate->ready_for_pickup_at ? 'Ready for pickup' : 'Awaiting preparation')) }}">{{ __($certificate->collected_at ? 'Collected' : ($certificate->ready_for_pickup_at ? 'Ready for pickup' : 'Awaiting preparation')) }}</span></p>
            @endforeach
        </details>
    @endif
</div>
