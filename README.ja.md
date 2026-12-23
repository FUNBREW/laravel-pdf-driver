# laravel-pdf 用の PDFBrew ドライバ

[spatie/laravel-pdf](https://github.com/spatie/laravel-pdf) の PDF 作成を [PDFBrew](https://pdfbrew.dev) で行うためのパッケージです。API で PDF を作るので、サーバーに Chrome も Node.js も要りません。日本語フォントも用意済みです。

[English](README.md)

## 入れ方

```bash
composer require spatie/laravel-pdf funbrew/laravel-pdf-driver
```

[API キーを作り](https://pdfbrew.dev/signup)、`.env` に 2 行足します。

```dotenv
LARAVEL_PDF_DRIVER=pdfbrew
PDFBREW_API_KEY=sk-...
```

無料プランでは月 30 件まで作れ、「PDFBrew」の透かしが入ります。[有料プラン](https://pdfbrew.dev/#pricing)では透かしは入りません。

今のコードはそのまま使えます。

```php
use Spatie\LaravelPdf\Facades\Pdf;

Pdf::view('pdfs.invoice', ['invoice' => $invoice])
    ->format('a4')
    ->save('invoice.pdf');
```

一部の PDF だけ PDFBrew で作るときは、`LARAVEL_PDF_DRIVER` を変えずに `->driver('pdfbrew')` を付けます。

設定をキャッシュ・公開している場合は、`php artisan config:clear` を実行し、`config/laravel-pdf.php` の `driver` が `env('LARAVEL_PDF_DRIVER')` を読んでいるか確認してください。

## 設定

| 環境変数 | 既定 | |
|---|---|---|
| `PDFBREW_API_KEY` | | 必須 |
| `PDFBREW_ENGINE` | `fast` | `fast`（WeasyPrint）か `quality`（Chromium。Pro プラン以上） |
| `PDFBREW_TIMEOUT` | `60` | 1 回の通信を待つ秒数 |

`<script>` を含む HTML は、どのプランでも Chromium で描きます。JavaScript で描くグラフは `fast` のままで出せます。

## 対応している機能

| laravel-pdf の機能 | |
|---|---|
| `format()`・`paperSize()`・`landscape()` | 対応 |
| `margins()` | 対応（50mm まで）。省くと 10mm、ヘッダー・フッターを入れる側は 15mm |
| `headerView()`・`footerView()`・`@pageNumber`・`@totalPages` | `fast` で、`<script>` を含まないページのときに対応 |
| `save()`・`download()`・`disk()`・`saveQueued()` | 対応 |
| `scale()`・`pageRanges()`・`tagged()`・`documentOutline()`・`waitUntilReady()` | 非対応。指定を無視した PDF は作らず、例外で知らせます |

画像と CSS は、インターネットから見える URL にするか、HTML に埋め込んでください。画像は laravel-pdf の `@inlinedImage` で埋め込めます。

## データの扱い

HTML は PDFBrew に送られます。できた PDF は、受け取った直後に PDFBrew から削除します。削除に失敗しても 1 時間で期限が切れます。詳しくは[セキュリティガイド](https://pdfbrew.dev/blog/pdf-api-security-guide)をご覧ください。

## エラー

失敗すると `Funbrew\LaravelPdf\PdfBrewException` を投げます。メッセージに API が返した理由、コードに HTTP のステータスが入ります。

## アプリのテスト

laravel-pdf の `Pdf::fake()` を使えば、通信は起きません。

## ライセンス

MIT
