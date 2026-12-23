<?php

namespace Funbrew\LaravelPdf\Tests;

use Funbrew\LaravelPdf\PdfBrewServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelPdf\PdfServiceProvider;

abstract class TestCase extends Orchestra
{
    /** The driver is registered first on purpose: package discovery does not guarantee the order. */
    protected function getPackageProviders($app): array
    {
        return [PdfBrewServiceProvider::class, PdfServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('laravel-pdf.driver', 'pdfbrew');
        $app['config']->set('laravel-pdf.pdfbrew.api_key', 'sk-test');
    }
}
