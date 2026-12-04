<?php

return [
    'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
    'redirect_uri' => env('GOOGLE_DRIVE_REDIRECT_URI', rtrim(env('APP_URL', 'http://localhost'), '/').'/backup/google/callback'),
    // Always asynchronous, independent of the application's default queue.
    'connection' => env('BACKUP_QUEUE_CONNECTION', 'database'),
    'queue' => 'backups',
];
