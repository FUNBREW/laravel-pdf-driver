<?php

namespace Funbrew\LaravelPdf;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelPdf\Drivers\PdfDriver;
use Spatie\LaravelPdf\PdfOptions;

class PdfBrewDriver implements PdfDriver
{
    /** Formats the API knows by name. */
    private const NAMED_FORMATS = ['a3' => 'A3', 'a4' => 'A4', 'a5' => 'A5', 'letter' => 'Letter', 'legal' => 'Legal'];

    /** Other formats, sent as width and height in mm. */
    private const FORMAT_SIZES = [
        'a0' => [841, 1189], 'a1' => [594, 841], 'a2' => [420, 594], 'a6' => [105, 148],
        'tabloid' => [279.4, 431.8], 'ledger' => [431.8, 279.4],
    ];

    private const MM_PER_UNIT = ['mm' => 1, 'cm' => 10, 'in' => 25.4, 'px' => 25.4 / 96];

    /** Top or bottom margin in mm that leaves room for a header or footer when no margins are set. */
    private const HEADER_MARGIN = 15;

    /** The PDF is deleted right after the download. This is the limit if that fails. */
    private const EXPIRATION_HOURS = 1;

    /** @param  array{api_key?: ?string, engine?: string, timeout?: int, base_url?: string}  $config */
    public function __construct(private array $config = []) {}

    public function generatePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): string
    {
        $this->ensureSupported($html, $headerHtml, $footerHtml, $options);

        try {
            $created = $this->ensureSuccessful($this->client()->acceptJson()->post('/api/pdf/generate-from-html', [
                'html' => $this->withHeaderAndFooter($html, $headerHtml, $footerHtml),
                'options' => $this->apiOptions($headerHtml, $footerHtml, $options),
                'expiration_hours' => self::EXPIRATION_HOURS,
            ]));
            $filename = rawurlencode((string) $created->json('data.filename'));

            $download = $this->ensureSuccessful($this->client()->get("/api/pdf/download/{$filename}"));
        } catch (ConnectionException $e) {
            throw new PdfBrewException("Could not reach PDFBrew: {$e->getMessage()}", 0, $e);
        }

        if (! str_starts_with($download->body(), '%PDF-')) {
            throw PdfBrewException::requestFailed('the response is not a PDF', $download->status());
        }

        $this->delete($filename);

        return $download->body();
    }

    public function savePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options, string $path): void
    {
        file_put_contents($path, $this->generatePdf($html, $headerHtml, $footerHtml, $options));
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->config['base_url'], '/'))
            ->withToken($this->config['api_key'])
            ->timeout($this->config['timeout']);
    }

    private function ensureSuccessful(Response $response): Response
    {
        if ($response->failed()) {
            throw PdfBrewException::requestFailed($response->json('message') ?? $response->reason(), $response->status());
        }

        return $response;
    }

    /** The PDF is already here, so a failed cleanup is not an error. It expires on its own. */
    private function delete(string $filename): void
    {
        rescue(fn () => $this->client()->delete("/api/pdf/delete/{$filename}"), report: false);
    }

    private function ensureSupported(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): void
    {
        if (blank($this->config['api_key'] ?? null)) {
            throw PdfBrewException::missingApiKey();
        }

        // Older versions of laravel-pdf do not have all of these options.
        $unsupported = array_keys(array_filter([
            'scale()' => ($options->scale ?? null) !== null,
            'pageRanges()' => ($options->pageRanges ?? null) !== null,
            'tagged()' => $options->tagged ?? false,
            'documentOutline()' => $options->documentOutline ?? false,
        ]));
        if ($unsupported !== []) {
            throw PdfBrewException::unsupported(implode(', ', $unsupported));
        }

        if (! $headerHtml && ! $footerHtml) {
            return;
        }
        if ($this->config['engine'] !== 'fast') {
            throw PdfBrewException::unsupported('headers and footers with the "quality" engine', 'Set PDFBREW_ENGINE=fast.');
        }
        if (stripos($html.$headerHtml.$footerHtml, '<script') !== false) {
            throw PdfBrewException::unsupported('headers and footers on a page that contains <script>', 'Remove the script, or the header and footer.');
        }
    }

    /** @return array<string, string|int|float> */
    private function apiOptions(?string $headerHtml, ?string $footerHtml, PdfOptions $options): array
    {
        return [
            'engine' => $this->config['engine'],
            ...$this->paper($options),
            ...$this->margins($headerHtml, $footerHtml, $options),
        ];
    }

    /** @return array<string, string|float> */
    private function paper(PdfOptions $options): array
    {
        $landscape = strtolower((string) $options->orientation) === 'landscape';
        $format = strtolower((string) $options->format);

        $size = match (true) {
            $options->paperSize !== null => [
                $this->toMillimeters($options->paperSize['width'], $options->paperSize['unit'] ?? 'mm'),
                $this->toMillimeters($options->paperSize['height'], $options->paperSize['unit'] ?? 'mm'),
            ],
            default => self::FORMAT_SIZES[$format] ?? null,
        };

        // The API takes either a named size with an orientation, or an exact width and height.
        if ($size !== null) {
            [$width, $height] = $landscape ? array_reverse($size) : $size;

            return ['page-width' => $width, 'page-height' => $height];
        }

        if ($format !== '' && ! isset(self::NAMED_FORMATS[$format])) {
            throw PdfBrewException::unsupported("the paper format \"{$options->format}\"");
        }

        return array_filter([
            'page-size' => self::NAMED_FORMATS[$format] ?? null,
            'orientation' => $landscape ? 'Landscape' : null,
        ]);
    }

    /** @return array<string, int|float> */
    private function margins(?string $headerHtml, ?string $footerHtml, PdfOptions $options): array
    {
        if ($options->margins === null) {
            return array_filter([
                'margin-top' => $headerHtml ? self::HEADER_MARGIN : null,
                'margin-bottom' => $footerHtml ? self::HEADER_MARGIN : null,
            ]);
        }

        $margins = [];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $margins["margin-{$side}"] = $this->toMillimeters($options->margins[$side], $options->margins['unit'] ?? 'mm');
        }

        return $margins;
    }

    private function toMillimeters(int|float $value, string $unit): float
    {
        return round($value * (self::MM_PER_UNIT[$unit] ?? throw PdfBrewException::unsupported("the unit \"{$unit}\"")), 2);
    }

    /** Repeats the header and footer on every page with CSS running elements, which the "fast" engine supports. */
    private function withHeaderAndFooter(string $html, ?string $headerHtml, ?string $footerHtml): string
    {
        if (! $headerHtml && ! $footerHtml) {
            return $html;
        }

        $style = '.pageNumber::before { content: counter(page); } .totalPages::before { content: counter(pages); }';
        $blocks = '';
        foreach (array_filter(['header' => $headerHtml, 'footer' => $footerHtml]) as $name => $content) {
            [$running, $box] = $name === 'header' ? ['pdfbrewHeader', 'top'] : ['pdfbrewFooter', 'bottom'];
            $style .= " .pdfbrew-{$name} { position: running({$running}); } @page { @{$box}-center { content: element({$running}); width: 100%; } }";
            $blocks .= "<div class=\"pdfbrew-{$name}\">{$content}</div>";
        }

        // A callback, because "$1" in the content must stay as it is.
        $merged = preg_replace_callback('/<body\b[^>]*>/i', fn (array $match): string => $match[0].$blocks, $html, 1, $count);

        return ($count > 0 ? $merged : $blocks.$html)."<style>{$style}</style>";
    }
}
