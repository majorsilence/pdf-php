<?php

// Makes a PDF with the library that bin/majorsilence-pdf-install installed.

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$doc = new MajorsilencePdf\PdfDocument(MajorsilencePdf\PdfLibrary::load());
$doc->addPage(595.28, 841.89)->close();
$doc->save('bundled-smoke.pdf');
if (file_get_contents('bundled-smoke.pdf', false, null, 0, 5) !== '%PDF-') {
    fwrite(STDERR, 'not a PDF' . PHP_EOL);
    exit(1);
}
echo 'ok', PHP_EOL;
