<?php

declare(strict_types=1);

namespace App\Services\Sms;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

final class SmsDeviceStatus
{
    private function key(): string
    {
        return 'sms-device-status:'.hash('sha256', (string) config('textbee.device_id'));
    }

    public function stored(): array
    {
        return $this->classify(Cache::get($this->key(), []));
    }

    public function check(bool $refresh = false): array
    {
        $data = Cache::get($this->key());
        $fresh = false;
        try {
            $fresh = is_array($data) && is_string($data['checked_at'] ?? null)
                && CarbonImmutable::parse($data['checked_at'])->betweenIncluded(now()->subSeconds(60), now());
        } catch (\Throwable) {
            // Invalid cache data must trigger a new read, not bypass readiness.
        }
        if ($refresh || ! $fresh) {
            try {
                $data = array_intersect_key(app(TextBeeClient::class)->device(), array_flip(['enabled', 'lastHeartbeat', 'heartbeatIntervalMinutes', 'receiveSMSEnabled', 'smsSendDelaySeconds']));
                $data['checked_at'] = now()->toIso8601String();
            } catch (SmsGatewayException) {
                $data = ['checked_at' => now()->toIso8601String(), 'unavailable' => true];
            }
            Cache::put($this->key(), $data, 86400);
        }

        return $this->classify($data);
    }

    public function classify(array $data): array
    {
        $state = 'Unavailable';
        if ($data === []) {
            $state = 'Not checked';
        } elseif (($data['enabled'] ?? null) === false) {
            $state = 'Disabled';
        } elseif (($data['enabled'] ?? null) === true && is_numeric($data['heartbeatIntervalMinutes'] ?? null)
            && (int) $data['heartbeatIntervalMinutes'] >= 1 && (int) $data['heartbeatIntervalMinutes'] <= 1440
            && is_string($data['lastHeartbeat'] ?? null) && is_string($data['checked_at'] ?? null)) {
            try {
                $beat = CarbonImmutable::parse($data['lastHeartbeat']);
                $checked = CarbonImmutable::parse($data['checked_at']);
                if (! $beat->isFuture() && ! $checked->isFuture()) {
                    $state = $beat->gte(now()->subMinutes(2 * (int) $data['heartbeatIntervalMinutes'])) ? 'Recently seen' : 'Stale';
                    if ($checked->lt(now()->subSeconds(60))) {
                        $state = 'Stale';
                    }
                }
            } catch (\Throwable) {
                $state = 'Unavailable';
            }
        }

        $labels = [];
        foreach (['lastHeartbeat' => 'heartbeat_label', 'checked_at' => 'checked_label'] as $key => $label) {
            try {
                if (! empty($data[$key]) && is_string($data[$key])) {
                    $time = CarbonImmutable::parse($data[$key])->timezone('Asia/Manila');
                    $labels[$label] = $time->format('M d, Y g:i A').' · '.$time->diffForHumans();
                }
            } catch (\Throwable) {
                // Malformed timestamps remain unavailable, never a healthy reading.
            }
        }

        return [...$data, ...$labels, 'state' => $state, 'ready' => $state === 'Recently seen'];
    }
}
