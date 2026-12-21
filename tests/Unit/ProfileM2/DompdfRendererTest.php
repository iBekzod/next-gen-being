<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Export\DompdfRenderer;
use App\Domain\Profile\Export\ExportHtml;
use PHPUnit\Framework\TestCase;

class DompdfRendererTest extends TestCase
{
    private function doc(string $name = 'Ali Valiyev', string $role = 'Backend Developer'): array
    {
        $d = ProfileDoc::empty();
        $d['name'] = $name;
        $d['role'] = $role;
        $d['bio'] = 'Builds reliable APIs.';
        $d['location'] = 'Tashkent';
        $d['skills'] = ['PHP', 'PostgreSQL'];
        $d['experience'] = [['id' => 'a', 'company' => 'Acme', 'title' => 'Dev', 'from' => '2019-03', 'to' => 'present', 'text' => 'Built APIs']];
        $d['contacts'] = ['email' => 'secret.person@example.test', 'phone' => null, 'telegram' => null];

        return $d;
    }

    private function text(string $pdf): ?string
    {
        $bin = trim((string) shell_exec('command -v pdftotext'));
        if ($bin === '') {
            return null;
        }
        $f = tempnam(sys_get_temp_dir(), 'dp');
        file_put_contents($f, $pdf);
        $t = (string) shell_exec(escapeshellarg($bin).' -layout '.escapeshellarg($f).' - 2>/dev/null');
        unlink($f);

        return $t;
    }

    public function test_renders_a_real_pdf_with_the_text_inside(): void
    {
        $pdf = (new DompdfRenderer())->render(ExportHtml::render($this->doc(), [], 'en', 'pdf', 'a4'));
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertGreaterThan(1500, strlen($pdf));
        if (($t = $this->text($pdf)) === null) {
            $this->markTestSkipped('pdftotext missing');
        }
        $this->assertStringContainsString('Ali Valiyev', $t);
        $this->assertStringContainsString('Backend Developer', $t);
        $this->assertStringContainsStringIgnoringCase('Experience', $t);
        $this->assertStringContainsString('PostgreSQL', $t);
    }

    public function test_hidden_contacts_are_not_in_the_pdf_shown_ones_are(): void
    {
        $r = new DompdfRenderer();
        if ($this->text('%PDF') === null) {
            $this->markTestSkipped('pdftotext missing');
        }
        $this->assertStringNotContainsString('secret.person', $this->text($r->render(ExportHtml::render($this->doc(), [], 'en', 'pdf', 'a4', false))));
        $this->assertStringContainsString('secret.person@example.test', $this->text($r->render(ExportHtml::render($this->doc(), [], 'en', 'pdf', 'a4', true))));
    }

    public function test_cyrillic_and_uzbek_latin_letters_survive(): void
    {
        $r = new DompdfRenderer();
        if ($this->text('%PDF') === null) {
            $this->markTestSkipped('pdftotext missing');
        }
        $cyr = $this->text($r->render(ExportHtml::render($this->doc('Ўзбекистон Қўшиқов Ҳамид Ғуломов', 'Дастурчи'), [], 'uz-Cyrl', 'pdf', 'a4')));
        $this->assertStringContainsString('Қўшиқов', $cyr);
        $this->assertStringContainsString('Ғуломов', $cyr);
        $this->assertStringContainsStringIgnoringCase('Тажриба', $cyr);
        $lat = $this->text($r->render(ExportHtml::render($this->doc('Oʻktam Gʻulomov', 'Dasturchi'), [], 'uz', 'pdf', 'a4')));
        $this->assertStringContainsString('Oʻktam', $lat);
        $this->assertStringContainsString('Gʻulomov', $lat);
        $ru = $this->text($r->render(ExportHtml::render($this->doc('Иван Петров', 'Разработчик'), [], 'ru', 'pdf-ats', 'letter')));
        $this->assertStringContainsString('Разработчик', $ru);
    }

    public function test_remote_resources_and_php_are_off_and_hostile_input_is_inert(): void
    {
        $html = '<!doctype html><html><body><img src="http://127.0.0.1:9/x.png"><link rel="stylesheet" href="http://127.0.0.1:9/a.css">'
            .'<p>safe</p><?php touch("/tmp/ngb-dompdf-pwned"); ?><script language="php">touch("/tmp/ngb-dompdf-pwned");</script>'
            .'<img src="file:///etc/passwd"></body></html>';
        @unlink('/tmp/ngb-dompdf-pwned');
        $pdf = (new DompdfRenderer())->render($html);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertFileDoesNotExist('/tmp/ngb-dompdf-pwned');
        $this->assertStringNotContainsString('root:', $pdf);
    }

    public function test_paper_sizes_and_empty_profile(): void
    {
        $r = new DompdfRenderer();
        $a4 = $r->render(ExportHtml::render($this->doc(), [], 'en', 'pdf', 'a4'));
        $us = $r->render(ExportHtml::render($this->doc(), [], 'en', 'pdf', 'letter'));
        $this->assertMatchesRegularExpression('/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+595\.\d+\s+841\.\d+\s*\]/', $a4);
        $this->assertMatchesRegularExpression('/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+612(\.0+)?\s+792(\.0+)?\s*\]/', $us);
        $this->assertStringStartsWith('%PDF', $r->render(ExportHtml::render(ProfileDoc::empty(), [], 'en', 'pdf-ats', 'a4')));
    }
}
