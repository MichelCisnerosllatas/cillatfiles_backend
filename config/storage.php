<?php


return [

    'api_key' => env('STORAGE_API_KEY'),

    'disks' => [
        'private' => env('STORAGE_PRIVATE_DISK', 'local'),
        'public' => env('STORAGE_PUBLIC_DISK', 'public'),
    ],

    'max_file_size' => (int)env(
        'STORAGE_MAX_FILE_SIZE',
        51200
    ),

    'max_files' => (int)env(
        'STORAGE_MAX_FILES',
        10
    ),

];
