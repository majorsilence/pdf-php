<?php

declare(strict_types=1);

namespace MajorsilencePdf\Tests;

use MajorsilencePdf\PdfDocument;
use MajorsilencePdf\PdfLibrary;
use MajorsilencePdf\PdfMerger;
use MajorsilencePdf\PdfStyle;
use MajorsilencePdf\PdfTable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests against the real pdfnative library. Nothing here is skipped:
 * a missing library, font or qpdf is a failure.
 *
 * Needs PDFNATIVE_LIB=/path/to/pdfnative.so, qpdf on PATH and DejaVuSans.ttf
 * (or TEST_FONT_PATH).
 */
final class PdfNativeTest extends TestCase
{
    /** 8 x 4 pixel RGB JPEG. */
    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABALDA4MChAODQ4SERATGCgaGBYWGDEjJR0oOjM9PDkzODdASFxOQERXRTc4UG1RV19iZ2hnPk1xeXBkeFxlZ2P/2wBDARESEhgVGC8aGi9jQjhCY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2P/wAARCAAEAAgDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAABAb/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCOACqH/9k=';

    private static \FFI $ffi;
    private static string $libPath;
    private static string $tmp;

    public static function setUpBeforeClass(): void
    {
        $lib = getenv('PDFNATIVE_LIB');
        if (!$lib || !is_file($lib)) {
            self::fail('PDFNATIVE_LIB must point to the pdfnative shared library.');
        }
        self::$libPath = (string) realpath($lib);
        self::$ffi = PdfLibrary::load(self::$libPath);
        self::$tmp = sys_get_temp_dir() . '/pdfnative-test-' . bin2hex(random_bytes(6));
        mkdir(self::$tmp);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** @return array{int, string} exit code and combined output */
    private static function exec(array $cmd, array $env = []): array
    {
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env + getenv());
        self::assertIsResource($proc);
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        return [proc_close($proc), $out];
    }

    private static function file(string $pdf): string
    {
        $path = self::$tmp . '/' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($path, $pdf);
        return $path;
    }

    private static function assertValidPdf(string $pdf, ?string $password = null): void
    {
        self::assertStringStartsWith('%PDF-', $pdf);
        $cmd = ['qpdf', '--check'];
        if ($password !== null) {
            $cmd[] = "--password={$password}";
        }
        $cmd[] = self::file($pdf);
        [$code, $out] = self::exec($cmd);
        self::assertSame(0, $code, "qpdf --check failed:\n{$out}");
    }

    private static function pageCount(string $pdf): int
    {
        [$code, $out] = self::exec(['qpdf', '--show-npages', self::file($pdf)]);
        self::assertSame(0, $code, $out);
        return (int) trim($out);
    }

    /** The PDF with its FlateDecode streams expanded. */
    private static function inflate(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
        foreach ($m[1] as $stream) {
            $plain = @gzuncompress($stream);
            if ($plain !== false) {
                $pdf .= "\n" . $plain;
            }
        }
        return $pdf;
    }

    /** Render one page with $draw and return the PDF bytes. */
    private static function render(callable $draw): string
    {
        $doc = new PdfDocument(self::$ffi);
        $canvas = $doc->addPage(300, 400);
        $draw($canvas, $doc);
        $canvas->close();
        $pdf = $doc->saveToMemory();
        $doc->close();
        return $pdf;
    }

    private static function font(): string
    {
        $font = getenv('TEST_FONT_PATH') ?: '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        self::assertFileExists($font, 'Install fonts-dejavu-core or set TEST_FONT_PATH.');
        return $font;
    }

    /** PDF metadata strings are written as UTF-16BE hex with a byte order mark. */
    private static function hex(string $text): string
    {
        return '<FEFF' . strtoupper(bin2hex((string) iconv('UTF-8', 'UTF-16BE', $text))) . '>';
    }

    // ── Document ──────────────────────────────────────────────────────────────

    public function testMetadataPageSizeAndFileOutput(): void
    {
        $doc = new PdfDocument(self::$ffi);
        $doc->setTitle('Titlé')->setAuthor('Author')->setSubject('Subject')->setCreator('Creator');
        $doc->addPage(300, 400)->drawText('Héllo wrapper', 10, 20)->close();
        $path = self::$tmp . '/saved.pdf';
        $doc->save($path);
        $doc->close();
        $doc->close();

        $pdf = (string) file_get_contents($path);
        self::assertValidPdf($pdf);
        self::assertStringContainsString('/MediaBox [0 0 300 400]', $pdf);
        foreach (['Title' => 'Titlé', 'Author' => 'Author', 'Subject' => 'Subject', 'Creator' => 'Creator'] as $key => $value) {
            self::assertStringContainsString("/{$key} " . self::hex($value), $pdf);
        }
        self::assertStringContainsString("H\xE9llo wrapper", self::inflate($pdf));
    }

    public function testMultiplePages(): void
    {
        $doc = new PdfDocument(self::$ffi);
        $doc->addPage()->close();
        $doc->addPage()->close();
        $doc->addPage()->close();
        self::assertSame(3, self::pageCount($doc->saveToMemory()));
        $doc->close();
    }

    /** @return iterable<string, array{bool, string}> */
    public static function encryptionProvider(): iterable
    {
        yield 'AES-256' => [true, '/AESV3'];
        yield 'AES-128' => [false, '/AESV2'];
    }

    #[DataProvider('encryptionProvider')]
    public function testSecurity(bool $aes256, string $method): void
    {
        $doc = new PdfDocument(self::$ffi);
        $doc->setSecurity('user-pw', 'owner-pw', \MajorsilencePdf\PERM_PRINT, $aes256);
        $doc->addPage()->close();
        $pdf = $doc->saveToMemory();
        $doc->close();

        self::assertStringContainsString($method, $pdf);
        self::assertValidPdf($pdf, 'user-pw');
        self::assertValidPdf($pdf, 'owner-pw');
        [$code] = self::exec(['qpdf', '--check', '--password=wrong', self::file($pdf)]);
        self::assertNotSame(0, $code, 'A wrong password must not open the document.');
    }

    public function testSecurityWithoutOwnerPassword(): void
    {
        $doc = new PdfDocument(self::$ffi);
        $doc->setSecurity('only-pw');
        $doc->addPage()->close();
        self::assertValidPdf($doc->saveToMemory(), 'only-pw');
        $doc->close();
    }

    // ── Native errors ─────────────────────────────────────────────────────────

    public function testSaveErrorCarriesNativeMessage(): void
    {
        $doc = new PdfDocument(self::$ffi);
        $doc->addPage()->close();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/^pdf_doc_save_file failed: \w*Exception: /');
        $doc->save(self::$tmp . '/no/such/dir/out.pdf');
    }

    public function testUnsupportedCharacterInStandardFontThrows(): void
    {
        $doc = new PdfDocument(self::$ffi);
        $canvas = $doc->addPage();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cannot be rendered with the standard font');
        $canvas->drawText('Ελληνικά', 10, 20);
    }

    public function testClosedHandleThrows(): void
    {
        $doc = new PdfDocument(self::$ffi);
        $canvas = $doc->addPage();
        $canvas->close();
        $canvas->close();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid canvas handle.');
        $canvas->drawText('x', 1, 1);
    }

    // ── Text ──────────────────────────────────────────────────────────────────

    public function testStyleSetters(): void
    {
        $pdf = self::render(function ($canvas): void {
            $style = (new PdfStyle(self::$ffi))
                ->setFontFamily('Courier')->setSize(21)->setColor(255, 0, 0)
                ->setBold()->setItalic()
                ->setAlignment(\MajorsilencePdf\ALIGN_CENTER)
                ->setDecoration(\MajorsilencePdf\DECOR_UNDERLINE);
            $canvas->drawText('styled', 100, 50, $style);
            $style->close();
            $style->close();
        });
        self::assertValidPdf($pdf);
        $text = self::inflate($pdf);
        self::assertStringContainsString('/BaseFont /Courier-BoldOblique', $text);
        self::assertStringContainsString('21 Tf', $text);
        self::assertStringContainsString('1 0 0 rg', $text);
    }

    public function testEmbeddedFontDrawsNonLatinText(): void
    {
        $pdf = self::render(function ($canvas): void {
            $style = (new PdfStyle(self::$ffi))->setFontFile(self::font());
            $canvas->drawText('Ελληνικά Привет', 10, 20, $style);
            $style->close();
        });
        self::assertValidPdf($pdf);
        self::assertStringContainsString('/FontFile2', self::inflate($pdf));
    }

    public function testTextboxReturnsCharacterOffset(): void
    {
        $pdf = self::render(function ($canvas): void {
            // All of it fits: the offset is the length in characters, not bytes.
            self::assertSame(11, $canvas->drawTextbox('Héllo wörld', 10, 100, 200, 50));
            $long = str_repeat('word ', 500);
            $offset = $canvas->drawTextbox($long, 10, 200, 50, 30, null, 1.5);
            self::assertGreaterThan(0, $offset);
            self::assertLessThan(strlen($long), $offset);
        });
        self::assertValidPdf($pdf);
    }

    // ── Shapes, links, images ─────────────────────────────────────────────────

    public function testShapesAndLink(): void
    {
        $pdf = self::render(function ($canvas): void {
            $canvas->drawLine(1, 2, 30, 40, 0, 0, 255, 2.5)
                ->drawRect(10, 10, 50, 20, [255, 0, 0], [0, 255, 0], 3.5)
                ->drawEllipse(10, 50, 40, 30, null, [0, 0, 0])
                ->addLink(1, 2, 3, 4, 'https://example.com/x');
        });
        self::assertValidPdf($pdf);
        $text = self::inflate($pdf);
        foreach (['0 0 1 RG', '2.5 w', '1 0 0 rg', '0 1 0 RG', '3.5 w', '/URI (https://example.com/x)'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    public function testRawImage(): void
    {
        $pdf = self::render(function ($canvas): void {
            $canvas->drawImage(str_repeat("\x10\x20\x30", 6), 3, 2, 10, 10, 30, 20);
        });
        self::assertValidPdf($pdf);
        self::assertStringContainsString('/Width 3 /Height 2', $pdf);
    }

    /** @return iterable<string, array{int, int}> */
    public static function jpegSizeProvider(): iterable
    {
        yield 'explicit' => [8, 4];
        yield 'read from header' => [0, 0];
    }

    #[DataProvider('jpegSizeProvider')]
    public function testJpegImage(int $width, int $height): void
    {
        $jpeg = (string) base64_decode(self::JPEG);
        $pdf = self::render(function ($canvas) use ($jpeg, $width, $height): void {
            $canvas->drawImage($jpeg, $width, $height, 10, 10, 80, 40, true);
        });
        self::assertValidPdf($pdf);
        self::assertStringContainsString('/Width 8 /Height 4', $pdf);
        self::assertStringContainsString('/DCTDecode', $pdf);
        self::assertStringContainsString($jpeg, $pdf);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function badImageProvider(): iterable
    {
        yield 'empty' => ['', false];
        yield 'short raw data' => ['abc', false];
        yield 'not a JPEG' => ['abc', true];
    }

    #[DataProvider('badImageProvider')]
    public function testBadImageThrows(string $data, bool $isJpeg): void
    {
        $doc = new PdfDocument(self::$ffi);
        $canvas = $doc->addPage();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('pdf_canvas_draw_image failed');
        $canvas->drawImage($data, $isJpeg ? 0 : 10, $isJpeg ? 0 : 10, 0, 0, 10, 10, $isJpeg);
    }

    // ── Tables ────────────────────────────────────────────────────────────────

    public function testTable(): void
    {
        $pdf = self::render(function ($canvas): void {
            $table = new PdfTable(self::$ffi, [100, 60]);
            $table->setHeaderBg(255, 0, 0)->setAlternateBg(0, 255, 0)->setBorder(0, 0, 255, 1.5)
                ->setCellPadding(5)
                ->addRow('Product', 'Qty')->addRow('Widget', '3')->addRow('Gadget', '4');
            $canvas->drawTable($table, 10, 10);
            $table->close();
            $table->close();
        });
        self::assertValidPdf($pdf);
        $text = self::inflate($pdf);
        foreach (['Product', 'Widget', 'Gadget', '1 0 0 rg', '0 1 0 rg', '0 0 1 RG'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    public function testTableWithoutColumnsThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        new PdfTable(self::$ffi, []);
    }

    // ── Merge ─────────────────────────────────────────────────────────────────

    public function testMerge(): void
    {
        $one = self::render(fn ($canvas) => $canvas->drawText('first', 10, 20));
        $two = self::render(fn ($canvas) => $canvas->drawText('second', 10, 20));

        $merger = new PdfMerger(self::$ffi);
        $merger->addBytes($one)->addBytes($two);
        $path = self::$tmp . '/merged.pdf';
        $merger->save($path);
        $inMemory = $merger->saveToMemory();
        $merger->close();
        $merger->close();

        foreach ([(string) file_get_contents($path), $inMemory] as $pdf) {
            self::assertValidPdf($pdf);
            self::assertSame(2, self::pageCount($pdf));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function badPdfProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'not a PDF' => ['this is not a PDF'];
    }

    #[DataProvider('badPdfProvider')]
    public function testMergeBadInputThrows(string $data): void
    {
        $merger = new PdfMerger(self::$ffi);
        $this->expectException(\RuntimeException::class);
        $merger->addBytes($data);
        $merger->save(self::$tmp . '/bad.pdf');
    }

    // ── Packaging ─────────────────────────────────────────────────────────────

    /** Namespace constants are not autoloadable, so Composer must load the file eagerly. */
    public function testConstantsAreAvailableThroughComposerAutoload(): void
    {
        $code = 'require $argv[1]; echo MajorsilencePdf\PERM_ALL, " ", MajorsilencePdf\ALIGN_RIGHT;';
        [$exit, $out] = self::exec([PHP_BINARY, '-r', $code, '--', __DIR__ . '/../vendor/autoload.php']);
        self::assertSame(0, $exit, $out);
        self::assertSame('-1 2', $out);
    }

    // ── Examples ──────────────────────────────────────────────────────────────

    /** @return iterable<string, array{string}> */
    public static function exampleProvider(): iterable
    {
        foreach (glob(__DIR__ . '/../Examples/example_*.php') ?: [] as $path) {
            yield basename($path) => [basename($path)];
        }
    }

    #[DataProvider('exampleProvider')]
    public function testExample(string $name): void
    {
        // Run a copy so that only output from this run is checked.
        $root = self::$tmp . '/' . basename($name, '.php');
        mkdir("{$root}/src", 0755, true);
        mkdir("{$root}/Examples");
        copy(__DIR__ . '/../src/PdfNative.php', "{$root}/src/PdfNative.php");
        copy(__DIR__ . "/../Examples/{$name}", "{$root}/Examples/{$name}");
        $jpeg = "{$root}/photo.jpg";
        file_put_contents($jpeg, base64_decode(self::JPEG));

        // With and without the optional inputs that select different code paths.
        $font = self::font();
        $optional = [
            'CUSTOM_FONT_PATH' => $font, 'UNICODE_FONT_PATH' => $font, 'RTL_FONT_PATH' => $font,
            'FONT_DIR' => dirname($font), 'JPEG_PATH' => $jpeg, 'IMAGE_PATH' => $jpeg,
        ];
        foreach ([array_fill_keys(array_keys($optional), ''), $optional] as $env) {
            [$code, $out] = self::exec(
                [PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=1', "{$root}/Examples/{$name}"],
                ['PDFNATIVE_LIB' => self::$libPath] + $env,
            );
            self::assertSame(0, $code, $out);
            self::assertDoesNotMatchRegularExpression('/\b(Warning|Deprecated|Notice|Fatal error)\b/', $out);

            $pdfs = glob("{$root}/Examples/output/*.pdf") ?: [];
            self::assertCount(1, $pdfs, $out);
            $password = str_contains($name, 'password') ? 'userpass' : null;
            self::assertValidPdf((string) file_get_contents($pdfs[0]), $password);
            unlink($pdfs[0]);
        }
    }
}
