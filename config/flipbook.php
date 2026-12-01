<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Asset containers
    |--------------------------------------------------------------------------
    | PDFs uploaded to these containers become flipbooks. ['*'] = all containers.
    */
    'containers' => ['*'],

    /*
    |--------------------------------------------------------------------------
    | Storage of the generated pages
    |--------------------------------------------------------------------------
    | Must be a publicly reachable Laravel filesystem disk.
    */
    'disk' => env('FLIPBOOK_DISK', 'public'),
    'path' => 'flipbooks',

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    | Widths in pixels (phones, retina/full screen). Format: webp, or jpg as a
    | fallback (also used automatically when GD has no WebP support).
    */
    'widths' => [800, 1600],
    'format' => 'webp',
    'quality' => 80,

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    */
    'max_pages' => 400,
    'timeout' => 900,

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    | null = the application's default connection / queue.
    */
    'queue_connection' => env('FLIPBOOK_QUEUE_CONNECTION'),
    'queue' => env('FLIPBOOK_QUEUE'),

    /*
    |--------------------------------------------------------------------------
    | poppler-utils binaries
    |--------------------------------------------------------------------------
    | Ubuntu/Forge: sudo apt install poppler-utils · macOS: brew install poppler
    */
    'binaries' => [
        'pdfinfo' => env('FLIPBOOK_PDFINFO', 'pdfinfo'),
        'pdftoppm' => env('FLIPBOOK_PDFTOPPM', 'pdftoppm'),
        'pdftotext' => env('FLIPBOOK_PDFTOTEXT', 'pdftotext'),
    ],

];
