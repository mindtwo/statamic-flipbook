<?php

declare(strict_types=1);

return [
    'title' => 'Flipbooks',
    'description' => 'Status of all PDF flipbooks, restart a conversion.',
    'intro' => 'PDFs are converted into a flipbook automatically when they are uploaded or replaced. This page shows the status and lets you restart a conversion.',
    'tools_missing' => 'poppler-utils (pdftoppm) are missing on the server, so no flipbooks can be created. Please ask your developers to run: sudo apt install poppler-utils',
    'empty' => 'No PDFs yet.',
    'file' => 'File',
    'status' => 'Status',
    'pages' => 'Pages',
    'accessibility' => 'Accessibility',
    'action' => 'Action',
    'container' => 'Container: :name',
    'ready' => 'Ready',
    'processing' => 'Processing … page :progress of :total',
    'queued' => 'Queued',
    'outdated' => 'File changed',
    'interrupted' => 'Interrupted',
    'update_on_view' => 'Converted again the next time a page shows this PDF, or use Regenerate.',
    'update_manually' => 'Use Regenerate to convert it again.',
    'failed' => 'Failed',
    'none' => 'Not created yet',
    'tagged' => 'Tagged PDF',
    'untagged' => 'Not tagged',
    'untagged_hint' => 'Export as PDF/UA for full accessibility.',
    'regenerate' => 'Regenerate',
    'started' => 'Conversion started: :file',
];
