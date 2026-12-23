# PDFBrew driver for laravel-pdf

Use [PDFBrew](https://pdfbrew.dev) with [spatie/laravel-pdf](https://github.com/spatie/laravel-pdf). Your PDFs are created through an API, so your server needs neither Chrome nor Node.js. Japanese fonts are included.

[日本語](README.ja.md)

## Install

```bash
composer require spatie/laravel-pdf funbrew/laravel-pdf-driver
```

[Create an API key](https://pdfbrew.dev/signup), then add two lines to `.env`:

```dotenv
LARAVEL_PDF_DRIVER=pdfbrew
PDFBREW_API_KEY=sk-...
```

The free plan covers 30 PDFs a month, with a "PDFBrew" watermark. [Paid plans](https://pdfbrew.dev/#pricing) have no watermark.

Your existing code stays the same:

```php
use Spatie\LaravelPdf\Facades\Pdf;

Pdf::view('pdfs.invoice', ['invoice' => $invoice])
    ->format('a4')
    ->save('invoice.pdf');
```

To use PDFBrew for one PDF only, leave `LARAVEL_PDF_DRIVER` as it is and call `->driver('pdfbrew')`.

If you cached or published your configuration, run `php artisan config:clear` and check that `driver` in `config/laravel-pdf.php` still reads `env('LARAVEL_PDF_DRIVER')`.

## Settings

| Variable | Default | |
|---|---|---|
| `PDFBREW_API_KEY` | | Required |
| `PDFBREW_ENGINE` | `fast` | `fast` (WeasyPrint) or `quality` (Chromium, Pro plan or higher) |
| `PDFBREW_TIMEOUT` | `60` | Seconds to wait for each request |

HTML that contains `<script>` is rendered with Chromium on every plan, so charts drawn with JavaScript work with `fast` too.

## What is supported

| laravel-pdf | |
|---|---|
| `format()`, `paperSize()`, `landscape()` | Yes |
| `margins()` | Yes, up to 50 mm. Without it, margins are 10 mm (15 mm on the side of a header or footer) |
| `headerView()`, `footerView()`, `@pageNumber`, `@totalPages` | Yes with `fast`, on pages without `<script>` |
| `save()`, `download()`, `disk()`, `saveQueued()` | Yes |
| `scale()`, `pageRanges()`, `tagged()`, `documentOutline()`, `waitUntilReady()` | No. You get an exception instead of a PDF that ignores the option |

Images and stylesheets must be reachable from the internet or embedded in the HTML. `@inlinedImage` from laravel-pdf does this for images.

## Your data

The HTML is sent to PDFBrew. The driver deletes the PDF from PDFBrew right after it downloads it. If that request fails, the PDF expires after one hour. See the [security guide](https://pdfbrew.dev/en/blog/pdf-api-security-guide).

## Errors

Failures throw `Funbrew\LaravelPdf\PdfBrewException`. The message contains the reason from the API, and the code is the HTTP status.

## Testing your app

Use `Pdf::fake()` from laravel-pdf. No request is sent.

## License

MIT
