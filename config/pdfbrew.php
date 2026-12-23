<?php

/*
 * Merged into config('laravel-pdf.pdfbrew'). To change these values without environment variables,
 * add a 'pdfbrew' array to your published config/laravel-pdf.php.
 */
return [
    // Create a key at https://pdfbrew.dev/signup
    'api_key' => env('PDFBREW_API_KEY'),

    // "fast" (WeasyPrint) works on every plan. "quality" (Chromium) needs the Pro plan or higher.
    'engine' => env('PDFBREW_ENGINE', 'fast'),

    // Seconds to wait for each request.
    'timeout' => (int) env('PDFBREW_TIMEOUT', 60),

    'base_url' => env('PDFBREW_BASE_URL', 'https://pdfbrew.dev'),
];
