<?php

use Funbrew\LaravelPdf\PdfBrewDriver;
use Funbrew\LaravelPdf\PdfBrewException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelPdf\Drivers\PdfDriver;
use Spatie\LaravelPdf\Enums\Unit;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

const PDF_BYTES = "%PDF-1.7\nfake";

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake([
        '*/api/pdf/generate-from-html' => Http::response(['success' => true, 'data' => ['filename' => 'abc.pdf']]),
        '*/api/pdf/download/abc.pdf' => Http::response(PDF_BYTES),
        '*/api/pdf/delete/abc.pdf' => Http::response(['success' => true]),
    ]);
});

/** The content of the PDF. generatePdfContent() is newer than the oldest laravel-pdf we support. */
function pdfContent(PdfBuilder $pdf): string
{
    return base64_decode($pdf->base64());
}

/** @return array<string, mixed> the JSON body of the generate request */
function sentPayload(): array
{
    return Http::recorded(fn (Request $request) => str_ends_with($request->url(), 'generate-from-html'))->sole()[0]->data();
}

it('is the default driver when LARAVEL_PDF_DRIVER is pdfbrew', function () {
    expect(app(PdfDriver::class))->toBeInstanceOf(PdfBrewDriver::class);
});

it('leaves other default drivers alone and can still be chosen per PDF', function () {
    config(['laravel-pdf.driver' => 'gotenberg']);
    app()->forgetInstance(PdfDriver::class);
    (new Funbrew\LaravelPdf\PdfBrewServiceProvider(app()))->boot();

    expect(app('laravel-pdf.driver.pdfbrew'))->toBeInstanceOf(PdfBrewDriver::class)
        ->and(pdfContent(Pdf::html('<p>x</p>')->driver('pdfbrew')))->toBe(PDF_BYTES);
});

it('creates, downloads, and then deletes the PDF', function () {
    expect(pdfContent(Pdf::html('<h1>Hello</h1>')))->toBe(PDF_BYTES);

    $calls = Http::recorded()->map(fn (array $pair) => $pair[0]->method().' '.$pair[0]->url())->all();
    expect($calls)->toBe([
        'POST https://pdfbrew.dev/api/pdf/generate-from-html',
        'GET https://pdfbrew.dev/api/pdf/download/abc.pdf',
        'DELETE https://pdfbrew.dev/api/pdf/delete/abc.pdf',
    ]);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer sk-test'));
    expect(sentPayload())->toBe(['html' => '<h1>Hello</h1>', 'options' => ['engine' => 'fast'], 'expiration_hours' => 1]);
});

it('saves to a file', function () {
    $path = sys_get_temp_dir().'/pdfbrew-driver-test.pdf';
    Pdf::html('<p>x</p>')->save($path);

    expect(file_get_contents($path))->toBe(PDF_BYTES);
    unlink($path);
});

it('returns the PDF even when the cleanup fails', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake([
        '*/generate-from-html' => Http::response(['success' => true, 'data' => ['filename' => 'abc.pdf']]),
        '*/download/abc.pdf' => Http::response(PDF_BYTES),
        '*/delete/abc.pdf' => Http::response([], 500),
    ]);

    expect(pdfContent(Pdf::html('<p>x</p>')))->toBe(PDF_BYTES);
});

it('converts paper, orientation, and margins', function (Closure $build, array $expected) {
    pdfContent($build(Pdf::html('<p>x</p>')));

    expect(sentPayload()['options'])->toEqual(['engine' => 'fast', ...$expected]);
})->with([
    'A4 landscape' => [fn ($pdf) => $pdf->format('a4')->landscape(), ['page-size' => 'A4', 'orientation' => 'Landscape']],
    'Letter' => [fn ($pdf) => $pdf->format('letter'), ['page-size' => 'Letter']],
    'a format the API has no name for' => [fn ($pdf) => $pdf->format('a6'), ['page-width' => 105, 'page-height' => 148]],
    'the same, landscape' => [fn ($pdf) => $pdf->format('a6')->landscape(), ['page-width' => 148, 'page-height' => 105]],
    'custom size in inches' => [fn ($pdf) => $pdf->paperSize(4, 6, 'in'), ['page-width' => 101.6, 'page-height' => 152.4]],
    'margins in mm' => [fn ($pdf) => $pdf->margins(10, 20, 30, 40), ['margin-top' => 10, 'margin-right' => 20, 'margin-bottom' => 30, 'margin-left' => 40]],
    'margins in cm' => [fn ($pdf) => $pdf->margins(1, 1, 1, 1, Unit::Centimeter), ['margin-top' => 10, 'margin-right' => 10, 'margin-bottom' => 10, 'margin-left' => 10]],
    'margins in pixels' => [fn ($pdf) => $pdf->margins(96, 0, 48, 0, Unit::Pixel), ['margin-top' => 25.4, 'margin-right' => 0, 'margin-bottom' => 12.7, 'margin-left' => 0]],
]);

it('puts the header and footer into the page', function () {
    pdfContent(Pdf::html('<html><body class="a"><p>x</p></body></html>')->headerHtml('<b>$1 INVOICE</b>')->footerHtml('<span class="pageNumber"></span>'));

    ['html' => $html, 'options' => $options] = sentPayload();
    expect($html)->toContain('<body class="a"><div class="pdfbrew-header"><b>$1 INVOICE</b></div><div class="pdfbrew-footer"><span class="pageNumber"></span></div><p>x</p>')
        ->toContain('position: running(pdfbrewHeader)')
        ->toContain('counter(page)')
        ->and($options)->toEqual(['engine' => 'fast', 'margin-top' => 15, 'margin-bottom' => 15]);
});

it('keeps the margins you set when there is a header', function () {
    pdfContent(Pdf::html('<p>x</p>')->headerHtml('H')->margins(30, 5, 5, 5));

    expect(sentPayload()['options']['margin-top'])->toEqual(30);
});

it('can use the Chromium engine', function () {
    config(['laravel-pdf.pdfbrew.engine' => 'quality']);
    pdfContent(Pdf::html('<p>x</p>'));

    expect(sentPayload()['options']['engine'])->toBe('quality');
});

it('says what it cannot do instead of ignoring it', function (Closure $build, string $message) {
    if ($message === 'documentOutline()' && ! method_exists(PdfBuilder::class, 'documentOutline')) {
        $this->markTestSkipped('This version of laravel-pdf has no documentOutline().');
    }

    expect(fn () => pdfContent($build(Pdf::html('<p>x</p>'))))->toThrow(PdfBrewException::class, $message);
    Http::assertNothingSent();
})->with([
    'scale' => [fn ($pdf) => $pdf->scale(0.8), 'scale()'],
    'page ranges' => [fn ($pdf) => $pdf->pageRanges('1-2'), 'pageRanges()'],
    'tagged' => [fn ($pdf) => $pdf->tagged(), 'tagged()'],
    'outline' => [fn ($pdf) => $pdf->documentOutline(), 'documentOutline()'],
    'header with Chromium' => [function ($pdf) {
        config(['laravel-pdf.pdfbrew.engine' => 'quality']);

        return $pdf->headerHtml('H');
    }, 'PDFBREW_ENGINE=fast'],
    'header on a page with a script, which the API renders with Chromium' => [fn ($pdf) => $pdf->html('<script>1</script>')->headerHtml('H'), '<script>'],
    'no key' => [function ($pdf) {
        config(['laravel-pdf.pdfbrew.api_key' => null]);

        return $pdf;
    }, 'PDFBREW_API_KEY'],
]);

it('works with laravel-pdf versions that do not have every option', function () {
    $options = new Spatie\LaravelPdf\PdfOptions;
    unset($options->scale, $options->pageRanges, $options->tagged, $options->documentOutline);

    expect(app(PdfDriver::class)->generatePdf('<p>x</p>', null, null, $options))->toBe(PDF_BYTES);
});

it('passes on the reason from the API', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['success' => false, 'message' => 'Monthly limit reached'], 429)]);

    pdfContent(Pdf::html('<p>x</p>'));
})->throws(PdfBrewException::class, 'Monthly limit reached');

it('does not return a response that is not a PDF', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake([
        '*/generate-from-html' => Http::response(['success' => true, 'data' => ['filename' => 'abc.pdf']]),
        '*' => Http::response('<html>maintenance</html>'),
    ]);

    pdfContent(Pdf::html('<p>x</p>'));
})->throws(PdfBrewException::class);
