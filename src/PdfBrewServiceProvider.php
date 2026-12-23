<?php

namespace Funbrew\LaravelPdf;

use Illuminate\Support\ServiceProvider;
use Spatie\LaravelPdf\Drivers\PdfDriver;

class PdfBrewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/pdfbrew.php', 'laravel-pdf.pdfbrew');

        $this->app->bind('laravel-pdf.driver.pdfbrew', fn () => new PdfBrewDriver(config('laravel-pdf.pdfbrew')));
    }

    /**
     * laravel-pdf only accepts its own names in the "driver" setting, so replace its default binding.
     * This runs in boot() because it must come after laravel-pdf has registered that binding.
     */
    public function boot(): void
    {
        if (config('laravel-pdf.driver') === 'pdfbrew') {
            $this->app->bind(PdfDriver::class, 'laravel-pdf.driver.pdfbrew');
        }
    }
}
