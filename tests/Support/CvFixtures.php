<?php

namespace Tests\Support;

/** Synthetic CV files built in memory (no real person's data). */
trait CvFixtures
{
    protected function pdfBytes(string $text = 'Ali Valiyev - Backend Developer. Skills: PHP, Docker, PostgreSQL. Worked at Acme 2019-2023 building APIs.'): string
    {
        $stream = "BT /F1 12 Tf 50 750 Td (".str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text).") Tj ET";
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n$stream\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $out = "%PDF-1.4\n";
        $offs = [];
        foreach ($objs as $i => $o) {
            $offs[] = strlen($out);
            $out .= ($i + 1)." 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offs as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }

        return $out."trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    protected function docxBytes(string $text = 'Madina Karimova, Designer. Skills: Figma, Photoshop.', array $extra = []): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dx');
        $z = new \ZipArchive();
        $z->open($tmp, \ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<Types/>');
        $paras = '';
        foreach (explode("\n", $text) as $p) {
            $paras .= '<w:p><w:r><w:t>'.htmlspecialchars($p).'</w:t></w:r></w:p>';
        }
        $z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$paras.'</w:body></w:document>');
        foreach ($extra as $name => $content) {
            $z->addFromString($name, $content);
        }
        $z->close();
        $b = file_get_contents($tmp);
        unlink($tmp);

        return $b;
    }

    protected function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }

    protected function jpegBytes(): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
    }
}
