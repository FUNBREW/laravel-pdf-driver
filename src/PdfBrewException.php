<?php

namespace Funbrew\LaravelPdf;

use RuntimeException;

class PdfBrewException extends RuntimeException
{
    public static function missingApiKey(): self
    {
        return new self('PDFBrew needs an API key. Create one at https://pdfbrew.dev/signup and set PDFBREW_API_KEY.');
    }

    public static function unsupported(string $feature, string $hint = ''): self
    {
        return new self(rtrim("The pdfbrew driver does not support {$feature}. {$hint}"));
    }

    public static function requestFailed(string $reason, int $status): self
    {
        return new self("PDFBrew could not create the PDF (HTTP {$status}): {$reason}", $status);
    }
}
