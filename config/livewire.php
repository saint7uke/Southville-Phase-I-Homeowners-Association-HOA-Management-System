<?php

return [
    'temporary_file_upload' => [
        // Proofs and identity documents must stay private even when a hosting
        // environment uses the public disk as its application default.
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:15360'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => ['png', 'gif', 'bmp', 'svg', 'wav', 'mp4', 'mov', 'avi', 'wmv', 'mp3', 'm4a', 'jpg', 'jpeg', 'mpga', 'webp', 'wma'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
