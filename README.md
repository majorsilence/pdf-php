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

### Get the pdfnative shared library

Download the native library from a [Majorsilence Reporting release](https://github.com/majorsilence/Reporting/releases) (`majorsilence-pdf-pdfnative-linux.zip`, `-osx.zip`, or `-windows.zip`) and extract it. The directory contains the shared library and all its sibling libraries.

| Platform | Library filename |
|---|---|
| Linux | `libpdfnative.so` |
| macOS | `libpdfnative.dylib` |
| Windows | `pdfnative.dll` |

---

## Quick start

```php
require_once __DIR__ . '/vendor/autoload.php';

use MajorsilencePdf\PdfLibrary;
use MajorsilencePdf\PdfDocument;
use MajorsilencePdf\PdfStyle;

$lib = PdfLibrary::load('/path/to/libpdfnative.so');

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

$lib = PdfLibrary::load('/path/to/libpdfnative.so');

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

On Linux, pre-load the library directory before starting PHP so that the .NET runtime's sibling libraries are on `LD_LIBRARY_PATH`:

```bash
export LD_LIBRARY_PATH=/path/to/pdfnative-dir:$LD_LIBRARY_PATH
```

---

## More examples

See the [`Examples/`](Examples) directory for 18 ready-to-run scripts covering text styles, shapes, images, custom fonts, Unicode/RTL text, invoices, dashboards, password protection, table layout, and PDF merging. Each expects `PDFNATIVE_LIB` set to the path of the shared library:

```bash
PDFNATIVE_LIB=/path/to/libpdfnative.so php Examples/example_01_hello_world.php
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

Triple-licensed under [MIT](LICENSE-MIT), [Apache-2.0](LICENSE-APACHE), and [BSD-2-Clause](LICENSE-BSD). Choose whichever suits your project.
