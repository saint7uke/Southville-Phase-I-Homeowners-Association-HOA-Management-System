<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmailDelivery;
use Illuminate\Database\Eloquent\Builder;

final class CertificatePickupMailQueue
{
    public const QUEUE = 'certificate-mail';

    public function afterId(): ?int
    {
        $value = config('certificate-mail.after_id');
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }
        if (! preg_match('/\A(?:0|[1-9][0-9]*)\z/', (string) $value)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $id === false ? null : $id;
    }

    /** @return Builder<EmailDelivery> */
    public function deliveries(): Builder
    {
        $afterId = $this->afterId();

        return EmailDelivery::query()
            ->where('type', 'CertificateReadyForPickup')
            ->where('channel', 'mail')
            ->when($afterId === null,
                fn (Builder $query): Builder => $query->whereRaw('1 = 0'),
                fn (Builder $query): Builder => $query->where('id', '>', $afterId));
    }
}
