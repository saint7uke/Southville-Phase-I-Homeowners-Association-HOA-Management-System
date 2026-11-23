<?php

declare(strict_types=1);

namespace App\Support;

final class TextContentLimit
{
    public const MAX = 255;

    /** Keep unchanged legacy text valid while requiring changed values to fit. */
    public static function rule(mixed $submitted, ?string $existing): string
    {
        if ($existing !== null && is_string($submitted) && hash_equals($existing, $submitted)) {
            return 'max:'.max(self::MAX, mb_strlen($existing));
        }

        return 'max:'.self::MAX;
    }
}
