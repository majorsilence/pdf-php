# Majorsilence PDF — PHP Wrapper

PHP bindings for [Majorsilence PDF](https://github.com/majorsilence/Reporting) — generate PDF documents in-process via an AOT-compiled native shared library (`pdfnative`), accessed through PHP's FFI extension. No subprocess is spawned and no .NET runtime is required at runtime.

**PHP 8.1 or later** is required (constructor property promotion, readonly properties, and named arguments are used throughout).

## Features

- Text with font size, bold, italic, underline, strikethrough, colour, and alignment
- Shapes: rectangles, lines, circles, and custom strokes
- Images (embedded or from disk)
- Tables with header colours, alternating row colours, borders, and cell padding
- Multi-page documents
- Custom and system fonts, Unicode / RTL text
- Password-protected PDFs with fine-grained permission flags
- PDF merging
- Annotations and hyperlinks
- Page sizes: A3, A4, A5, Letter, Legal, Tabloid

---

## Installation

Install from [Packagist](https://packagist.org/packages/majorsilence/pdf):

```bash
composer require majorsilence/pdf
```

Then autoload in your script:

```php
require_once __DIR__ . '/vendor/autoload.php';
```

### Enable the FFI extension

```ini
; php.ini
extension=ffi
ffi.enable=true
```

### Install the pdfnative library

Install the `pdfnative` library for your platform after `composer install` or `composer update`:

```bash
vendor/bin/majorsilence-pdf-install
```

It downloads the library from the matching [Reporting release](https://github.com/majorsilence/Reporting/releases), checks it against the checksum in the package, and puts it in the package's `native` directory, where `load()` finds it. It does nothing when the right version is already there. It needs the PHP `zip` extension.

Composer does not run commands of the packages it installs. To have it done on every install, add this to your own `composer.json`:

```json
"scripts": {
    "post-install-cmd": "majorsilence-pdf-install",
    "post-update-cmd": "majorsilence-pdf-install"
}
```

To use your own copy, pass its path to `load()` or set `PDFNATIVE_LIB`. Keep the library next to its sibling libraries.

On Linux the library needs glibc 2.34 or later (Ubuntu 22.04, Debian 12, RHEL 9) and ICU: `apt-get install libicu-dev`. Without ICU the process is terminated on first use; if you cannot install it, set `DOTNET_SYSTEM_GLOBALIZATION_INVARIANT=1` in the environment before starting it.

---

## Quick start

```php
require_once __DIR__ . '/vendor/autoload.php';

use MajorsilencePdf\PdfLibrary;
use MajorsilencePdf\PdfDocument;
use MajorsilencePdf\PdfStyle;

$lib = PdfLibrary::load();

$doc = new PdfDocument($lib);
$doc->setTitle('Hello World');
$doc->setAuthor('My App');

$canvas = $doc->addPage(595.28, 841.89); // A4

$heading = new PdfStyle($lib);
$heading->setSize(24)->setBold();
$canvas->drawText('Hello, PDF!', 72, 80, $heading);
$heading->close();

$body = new PdfStyle($lib);
$body->setSize(12);
$canvas->drawText('Created with majorsilence/pdf -- no .NET runtime required.', 72, 120, $body);
$body->close();

$canvas->close();
$doc->save('hello.pdf');
$doc->close();
```

## Tables

```php
use MajorsilencePdf\PdfLibrary;
use MajorsilencePdf\PdfDocument;
use MajorsilencePdf\PdfTable;

$lib = PdfLibrary::load();

$doc = new PdfDocument($lib);
$canvas = $doc->addPage(595.28, 841.89);

$table = new PdfTable($lib, [180, 80, 90, 90]);
$table->setHeaderBg(26, 86, 160)
      ->setAlternateBg(240, 245, 252)
      ->setBorder(200, 200, 200, 0.5)
      ->setCellPadding(5)
      ->addRow('Product', 'Qty', 'Unit Price', 'Total')
      ->addRow('PDF Library Pro', '3', '$400.00', '$1,200.00')
      ->addRow('Report Designer', '1', '$250.00', '$250.00');

$canvas->drawTable($table, 72, 92);
$table->close();

$canvas->close();
$doc->save('report.pdf');
$doc->close();
```

Or write to memory instead of a file with `$doc->saveToMemory()`, which returns the PDF as a binary string.

## Images

`drawImage` takes JPEG bytes or raw RGB24 bytes, the source size in pixels, and the position and size on the page in points. For JPEG the pixel size may be `0, 0`, in which case it is read from the data.

```php
$canvas->drawImage(file_get_contents('photo.jpg'), 0, 0, 72, 100, 200, 150, true);
```

## Fonts and Unicode

The built-in fonts (Helvetica and friends) only cover Windows-1252; drawing any other character with them throws a `RuntimeException`. For other scripts and symbols, embed a TrueType font:

```php
$style = new PdfStyle($lib);
$style->setFontFile('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf');
$canvas->drawText('Ελληνικά — Привет', 72, 100, $style);
$style->close();
```

Table cells use the built-in font, so they are limited to Windows-1252.

---

## More examples

See the [`Examples/`](Examples) directory for 18 ready-to-run scripts covering text styles, shapes, images, custom fonts, Unicode/RTL text, invoices, dashboards, password protection, table layout, and PDF merging. Each expects `PDFNATIVE_LIB` set to the path of the shared library:

```bash
PDFNATIVE_LIB=/path/to/pdfnative.so php Examples/example_01_hello_world.php
```

The Unicode and RTL examples need a TrueType font; they use DejaVu Sans if it is installed, or set `UNICODE_FONT_PATH` / `RTL_FONT_PATH`.

---

## Tests

The tests run against the real native library. They need `qpdf` and DejaVu Sans (or `TEST_FONT_PATH`), and fail rather than skip when something is missing.

```bash
composer install
PDFNATIVE_LIB=/path/to/pdfnative.so composer test
```

---

## Releasing (maintainers)

This package is published on [Packagist](https://packagist.org/packages/majorsilence/pdf). Packagist has no build/upload step -- it reads versions directly from git tags via a GitHub webhook (configured once on the Packagist package page). To cut a release:

```bash
git tag vX.Y.Z -m "Release vX.Y.Z"
git push origin vX.Y.Z
```

Packagist picks up the new tag automatically within a few minutes via the webhook. If it doesn't, click "Update" on the package page, or check Settings -> Webhooks on GitHub.

---

## License

Triple-licensed under [MIT](LICENSE-MIT), [Apache-2.0](LICENSE-APACHE), and [BSD-3-Clause](LICENSE-BSD). Choose whichever suits your project.
