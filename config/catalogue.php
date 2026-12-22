<?php

return [

    'disk' => env('CATALOGUE_DISK', 'public'),

    'media_prefix' => 'catalogue',

    'derivative_widths' => [480, 960],

    'max_upload_kb' => 5120,

    'max_download_bytes' => 8 * 1024 * 1024,

    'products_per_category_limit' => 200,

    'import_chunk_size' => 25,

];
