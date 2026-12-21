<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Cv\CvExtractionException;
use App\Domain\Profile\Cv\CvExtractor;
use PHPUnit\Framework\TestCase;
use Tests\Support\CvFixtures;

class CvExtractorTest extends TestCase
{
    use CvFixtures;

    private function file(string $bytes): string
    {
        $p = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($p, $bytes);

        return $p;
    }

    private function code(callable $f): string
    {
        try {
            $f();
        } catch (CvExtractionException $e) {
            return $e->errorCode;
        }

        return 'none';
    }

    public function test_sniffing_uses_magic_bytes_not_names(): void
    {
        $this->assertSame('pdf', CvExtractor::sniff($this->file($this->pdfBytes())));
        $this->assertSame('docx', CvExtractor::sniff($this->file($this->docxBytes())));
        $this->assertSame('png', CvExtractor::sniff($this->file($this->pngBytes())));
        $this->assertSame('jpg', CvExtractor::sniff($this->file($this->jpegBytes())));
        $this->assertSame('txt', CvExtractor::sniff($this->file("Ali Valiyev\nPHP developer\n")));
        $this->assertSame('txt', CvExtractor::sniff($this->file(mb_convert_encoding("Ўзбек резюме", 'Windows-1251', 'UTF-8'))));
        // a PNG pretending to be a PDF stays a png; executables, plain zips and binary junk are rejected
        $this->assertSame('png', CvExtractor::sniff($this->file($this->pngBytes())));
        $this->assertNull(CvExtractor::sniff($this->file("MZ\x90\x00\x03\x00\x00\x00binary")));
        $this->assertNull(CvExtractor::sniff($this->file($this->docxBytes('x', []) === '' ? '' : (function () {
            $t = tempnam(sys_get_temp_dir(), 'z');
            $z = new \ZipArchive();
            $z->open($t, \ZipArchive::OVERWRITE);
            $z->addFromString('other.txt', 'x');
            $z->close();

            return file_get_contents($t);
        })())));
        $this->assertNull(CvExtractor::sniff($this->file("text with a null\x00byte")));
        $this->assertNull(CvExtractor::sniff($this->file('')));
    }

    public function test_txt_utf8_and_cp1251(): void
    {
        $x = new CvExtractor();
        $this->assertStringContainsString('Ўзбек', $x->extract($this->file(mb_convert_encoding('Ўзбекистон резюме', 'UTF-8')), 'txt')[0]);
        $cp = $x->extract($this->file(mb_convert_encoding('Привет резюме разработчик', 'Windows-1251', 'UTF-8')), 'txt')[0];
        $this->assertStringContainsString('разработчик', $cp);
    }

    public function test_text_is_cut_at_30k_chars_and_flagged(): void
    {
        [$t, $trunc] = (new CvExtractor())->extract($this->file(str_repeat('a', 40000)), 'txt');
        $this->assertSame([30000, true], [mb_strlen($t), $trunc]);
    }

    public function test_docx_text_paragraphs(): void
    {
        [$t] = (new CvExtractor())->extract($this->file($this->docxBytes("Line one\nLine two")), 'docx');
        $this->assertSame("Line one\nLine two", trim($t));
    }

    public function test_docx_zip_bomb_and_xxe_are_refused(): void
    {
        $x = new CvExtractor();
        $big = $this->docxBytes('x', ['word/media/huge.bin' => str_repeat("\0", 21 * 1024 * 1024)]);
        $this->assertSame('file_unreadable', $this->code(fn () => $x->extract($this->file($big), 'docx')));
        $many = [];
        for ($i = 0; $i < 210; $i++) {
            $many["word/f$i.xml"] = '<a/>';
        }
        $this->assertSame('file_unreadable', $this->code(fn () => $x->extract($this->file($this->docxBytes('x', $many)), 'docx')));
        // external entity must not be resolved
        $xxe = '<?xml version="1.0"?><!DOCTYPE d [<!ENTITY e SYSTEM "file:///etc/hosts">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&e;</w:t></w:r></w:p></w:body></w:document>';
        $t = tempnam(sys_get_temp_dir(), 'x');
        $z = new \ZipArchive();
        $z->open($t, \ZipArchive::OVERWRITE);
        $z->addFromString('word/document.xml', $xxe);
        $z->close();
        $code = $this->code(function () use ($x, $t, &$out) {
            $out = $x->extract($t, 'docx')[0];
        });
        $this->assertContains($code, ['file_unreadable', 'no_text_found']);
        $this->assertStringNotContainsString('localhost', (string) ($out ?? ''));
    }

    public function test_real_pdf_text_via_pdftotext(): void
    {
        if (! (new \Symfony\Component\Process\ExecutableFinder())->find('pdftotext')) {
            $this->markTestSkipped('poppler not installed');
        }
        [$t] = (new CvExtractor())->extract($this->file($this->pdfBytes()), 'pdf');
        $this->assertStringContainsString('Backend Developer', $t);
    }

    public function test_pdf_encrypted_too_many_pages_unreadable_and_empty_via_fake_runner(): void
    {
        $mk = fn (string $info, string $text = 'x', int $infoExit = 0) => new CvExtractor([], function (array $cmd) use ($info, $text, $infoExit) {
            return basename($cmd[0]) === 'pdfinfo' ? [$infoExit, $info, ''] : [0, $text, ''];
        });
        $f = $this->file($this->pdfBytes());
        $this->assertSame('pdf_encrypted', $this->code(fn () => $mk("Pages: 1\nEncrypted: yes (print:yes)")->extract($f, 'pdf')));
        $this->assertSame('too_many_pages', $this->code(fn () => $mk("Pages: 11\nEncrypted: no")->extract($f, 'pdf')));
        $this->assertSame('file_unreadable', $this->code(fn () => $mk('', '', 1)->extract($f, 'pdf')));
        $this->assertSame('no_text_found', $this->code(fn () => $mk("Pages: 2\nEncrypted: no", "  \n ")->extract($f, 'pdf')));
        $this->assertSame('none', $this->code(fn () => $mk("Pages: 10\nEncrypted: no", str_repeat('word ', 20))->extract($f, 'pdf')));
    }

    public function test_images_without_tesseract_are_no_text_found(): void
    {
        $x = new CvExtractor(['tesseract' => '/nonexistent/tesseract']);
        $this->assertSame('no_text_found', $this->code(fn () => $x->extract($this->file($this->pngBytes()), 'png')));
    }

    public function test_images_with_tesseract_use_it_with_argv(): void
    {
        $seen = null;
        $x = new CvExtractor(['tesseract' => '/bin/echo'], function (array $cmd) use (&$seen) {
            $seen = $cmd;

            return [0, 'Scanned CV text with enough characters to pass', ''];
        });
        [$t] = $x->extract($this->file($this->pngBytes()), 'png');
        $this->assertStringContainsString('Scanned', $t);
        $this->assertSame('stdout', $seen[2]);
        $this->assertContains('uzb+uzb_cyrl+rus+eng', $seen);
    }

    public function test_missing_poppler_binaries_end_as_file_unreadable(): void
    {
        $x = new CvExtractor(['pdfinfo' => 'definitely-not-installed-pdfinfo', 'pdftotext' => 'definitely-not-installed-pdftotext']);
        $this->assertSame('file_unreadable', $this->code(fn () => $x->extract($this->file($this->pdfBytes()), 'pdf')));
    }
}
