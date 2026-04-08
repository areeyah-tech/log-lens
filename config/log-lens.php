<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Storage Driver
    |--------------------------------------------------------------------------
    | Supported: "database", "elasticsearch", "file"
    */
    'driver' => env('LOG_LENS_DRIVER', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Database Connection
    |--------------------------------------------------------------------------
    */
    'database' => [
        'connection' => env('LOG_LENS_DB_CONNECTION', null),
        'table_prefix' => env('LOG_LENS_TABLE_PREFIX', 'log_'),
        'chunk_size' => 1000,
        'retention_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Web Interface
    |--------------------------------------------------------------------------
    */
    'web' => [
        'enabled' => true,
        'route_prefix' => 'admin/log-lens',
        'middleware' => ['web', 'auth'],
    ],

    /*
    |--------------------------------------------------------------------------
    | API Configuration
    |--------------------------------------------------------------------------
    */
    'api' => [
        'enabled' => true,
        'route_prefix' => 'api/log-lens',
        'middleware' => ['api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    | Requests per minute per user/IP
    */
    'rate_limits' => [
        'default' => 60,
        'search' => 30,
        'export' => 10,
        'bulk' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */
    'pagination' => [
        'default_per_page' => 50,
        'max_per_page' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => true,
        'store' => env('LOG_LENS_CACHE_STORE', config('cache.default')),
        'ttl' => 300, // 5 minutes default
        'stats_ttl' => 60, // 1 minute for stats
        'tags_enabled' => true, // Requires cache driver that supports tags
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Retention & Archival
    |--------------------------------------------------------------------------
    */
    'retention' => [
        'enabled' => true,
        'archive_after_days' => 30,
        'purge_after_days' => 90,
        'archive_disk' => env('LOG_LENS_ARCHIVE_DISK', 's3'),
        'archive_path' => 'log-lens/archives',
    ],

    /*
    |--------------------------------------------------------------------------
    | Export Configuration
    |--------------------------------------------------------------------------
    */
    'export' => [
        'max_rows' => 100000,
        'chunk_size' => 1000,
        'formats' => ['json', 'csv', 'ndjson'],
        'temp_disk' => 'local',
        'temp_path' => 'temp/log-lens-exports',
    ],

    /*
    |--------------------------------------------------------------------------
    | Search Configuration
    |--------------------------------------------------------------------------
    */
    'search' => [
        'default_operator' => 'AND',
        'max_results' => 1000,
        'max_terms' => 10,
        'min_term_length' => 2,
        'fulltext_enabled' => false, // Enable for PostgreSQL/MySQL fulltext
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    | For bulk operations and background tasks
    */
    'queue' => [
        'enabled' => true,
        'connection' => env('LOG_LENS_QUEUE_CONNECTION', config('queue.default')),
        'queue' => env('LOG_LENS_QUEUE_NAME', 'default'),
    ],
];
