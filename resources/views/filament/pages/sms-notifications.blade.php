<x-filament-panels::page>
<div class="hoa-workspace">
    @php($stats = $this->statistics())
    @php($device = $this->deviceStatus())
    @php($settings = \App\Models\SystemSetting::current())
    <div class="hoa-summary-grid">
        <div><span>{{ __('SMS service') }}</span><strong>{{ __(app(\App\Services\Sms\SmsEligibility::class)->enabled() ? 'Enabled' : 'Disabled') }}</strong></div>
        <div><span>{{ __('Device condition') }}</span><strong>{{ __($device['state']) }}</strong></div>
        <div><span>{{ __('Segments reserved today') }}</span><strong>{{ $stats['segments'] }} / {{ $settings->sms_daily_segments }}</strong></div>
        <div><span>{{ __('Queued messages') }}</span><strong>{{ $stats['statuses']['Queued'] ?? 0 }}</strong></div>
        <div><span>{{ __('Needs attention') }}</span><strong>{{ collect($stats['statuses'])->only(['Failed', 'Uncertain', 'Unknown'])->sum() }}</strong></div>
    </div>
    <p>{{ __('Gateway acceptance does not confirm handset delivery.') }} {{ __('Segment usage is a local safety limit, not the SIM load balance.') }}</p>
    <div role="tablist" aria-label="{{ __('SMS workspace') }}" class="hoa-workspace-tabs">
        @foreach (['history' => 'Delivery History', 'device' => 'Device & Limits'] as $tab => $label)
            <button type="button" role="tab" id="sms-tab-{{ $tab }}" aria-controls="sms-panel-{{ $tab }}" aria-selected="{{ $workspaceTab === $tab ? 'true' : 'false' }}" wire:click="setWorkspaceTab('{{ $tab }}')">{{ __($label) }}</button>
        @endforeach
    </div>
    @if ($workspaceTab === 'device')
        <div id="sms-panel-device" role="tabpanel" aria-labelledby="sms-tab-device" class="hoa-workspace-stack">
            <x-filament-actions::modals />
            <x-filament::section>
                <x-slot name="heading">{{ __('SMS Device Status') }}</x-slot>
                <p>{{ __('Enabled is a setting, not proof that the phone is online. Refresh the device check to obtain a current reading.') }}</p>
                <dl class="hoa-device-details">
                    <div><dt>{{ __('Device condition') }}</dt><dd>{{ __($device['state']) }}</dd></div>
                    <div><dt>{{ __('Gateway enabled') }}</dt><dd>{{ isset($device['enabled']) ? __($device['enabled'] ? 'Yes' : 'No') : __('Not checked') }}</dd></div>
                    <div><dt>{{ __('Last heartbeat') }}</dt><dd>{{ $device['heartbeat_label'] ?? __('Not available') }}</dd></div>
                    <div><dt>{{ __('Last checked') }}</dt><dd>{{ $device['checked_label'] ?? __('Not checked') }}</dd></div>
                    <div><dt>{{ __('Heartbeat interval (minutes)') }}</dt><dd>{{ $device['heartbeatIntervalMinutes'] ?? '—' }}</dd></div>
                    <div><dt>{{ __('Delay between messages (seconds)') }}</dt><dd>{{ $device['smsSendDelaySeconds'] ?? '—' }}</dd></div>
                    <div><dt>{{ __('Forward incoming SMS') }}</dt><dd>{{ isset($device['receiveSMSEnabled']) ? __($device['receiveSMSEnabled'] ? 'Yes' : 'No') : __('Not checked') }}</dd></div>
                </dl>
                @if (! $device['ready'])<p role="status">{{ __('Open TextBee on the SMS phone, check its internet connection and gateway setting, then send a heartbeat and check again. No SMS is sent by this check.') }}</p>@endif
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">{{ __('Sending safeguards') }}</x-slot>
                <p>{{ __('Notifications use the existing 9 AM–6 PM Philippine sending window, daily segment cap, per-phone limits, verified consent, and opt-out checks.') }}</p>
                <p>{{ __('Billing notice SMS') }}: {{ __($settings->sms_billing_enabled ? 'Enabled' : 'Disabled') }}</p>
                <p>{{ __('Test messages require their own confirmation and may consume SIM credits. Device checks do not send messages.') }}</p>
                <p>{{ __('The environment kill switch and test-number allowlist apply independently of these settings.') }}</p>
            </x-filament::section>
        </div>
    @else
        <div id="sms-panel-history" role="tabpanel" aria-labelledby="sms-tab-history" class="hoa-workspace-stack">
            <h2>{{ __('Delivery History') }}</h2>
            <p>{{ __('Search recipients and filter by notification type, status, or date. Failed and uncertain messages need review, not blind resending.') }}</p>
            {{ $this->table }}
        </div>
    @endif
</div>
</x-filament-panels::page>
