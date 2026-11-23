<?php

return [
    // A fixed high-water mark, not a moving date. Null/invalid values fail closed.
    // Preserve this value on subsequent deployments; never recalculate it on cron runs.
    'after_id' => env('CERTIFICATE_PICKUP_MAIL_AFTER_ID'),
];
