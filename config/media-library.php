<?php

declare(strict_types=1);

/*
 * Only the settings we change from spatie/laravel-medialibrary's defaults (merged with them).
 * Decision O8: conversions are queued on `low` (ADR-008); 5 MB uploads.
 */

return [
    'disk_name' => env('MEDIA_PRIVATE_DISK', 'media_originals'),
    'max_file_size' => 1024 * 1024 * 5,
    'queue_connection_name' => env('QUEUE_CONNECTION', 'sync'),
    'queue_name' => 'low',
    'queue_conversions_by_default' => true,
    'queue_conversions_after_database_commit' => true,
];
