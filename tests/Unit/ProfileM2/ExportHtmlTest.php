<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Export\ExportHtml;
use PHPUnit\Framework\TestCase;

class ExportHtmlTest extends TestCase
{
    private function doc(): array
    {
        $d = ProfileDoc::empty();
        $d['name'] = 'Ali Valiyev';
        $d['role'] = 'Backend Developer';
        $d['bio'] = "Line one\nLine two";
        $d['skills'] = ['PHP', 'Docker'];
        $d['experience'] = [['id' => 'x', 'company' => 'Acme', 'title' => 'Dev', 'from' => '2019-03', 'to' => 'present', 'text' => 'Built APIs']];
        $d['links'] = [['label' => 'GitHub', 'url' => 'https://github.com/ali']];
        $d['contacts'] = ['email' => 'a@b.uz', 'phone' => null, 'telegram' => null];

        return $d;
    }

    public function test_everything_is_escaped_and_no_script_or_network_reference_exists(): void
    {
        $d = $this->doc();
        $d['name'] = '<script>alert(1)</script>"><img src=x onerror=alert(2)>';
        $d['links'][] = ['label' => 'x', 'url' => 'javascript:alert(3)'];
        $d['skills'][] = '</style><script>y</script>';
        $h = ExportHtml::render($d, ['tone' => 'default', 'accent' => null], 'en', 'pdf', 'a4');
        $this->assertStringNotContainsString('<script', $h);
        $this->assertStringNotContainsString('<img', $h);
        $this->assertStringNotContainsString('javascript:', $h, 'unsafe url schemes are not rendered as links');
        $this->assertStringContainsString('&lt;script&gt;', $h);
        $this->assertStringContainsString("default-src 'none'", $h, 'CSP meta blocks every fetch');
        $this->assertDoesNotMatchRegularExpression('/(src|href)=["\']https?:/i', str_replace('href="https://github.com/ali"', '', $h), 'no remote resources');
    }

    public function test_paper_size_headings_per_language_and_contacts(): void
    {
        $a4 = ExportHtml::render($this->doc(), [], 'ru', 'pdf', 'a4');
        $this->assertStringContainsString('size: A4', $a4);
        $this->assertStringContainsString('Опыт', $a4);
        $this->assertStringContainsString('lang="ru"', $a4);
        $us = ExportHtml::render($this->doc(), [], 'en', 'pdf', 'letter');
        $this->assertStringContainsString('size: Letter', $us);
        $this->assertStringContainsString('Experience', $us);
        $this->assertStringContainsString('Tajriba', ExportHtml::render($this->doc(), [], 'uz', 'pdf', 'a4'));
        $this->assertStringContainsString('Тажриба', ExportHtml::render($this->doc(), [], 'uz-Cyrl', 'pdf', 'a4'));
        $this->assertStringNotContainsString('a@b.uz', $us, 'contacts are hidden by default');
        $this->assertStringContainsString('a@b.uz', ExportHtml::render($this->doc(), [], 'en', 'pdf', 'a4', showContacts: true));
        $this->assertStringContainsString('2019-03', $us);
    }

    public function test_ats_variant_is_single_column_plain_and_empty_sections_are_skipped(): void
    {
        $ats = ExportHtml::render($this->doc(), [], 'en', 'pdf-ats', 'a4');
        $this->assertStringContainsString('class="ats"', $ats);
        $this->assertStringNotContainsString('display: grid', $ats);
        $this->assertStringNotContainsString('Education', $ats);
        $this->assertLessThan(strpos($ats, 'Experience'), strpos($ats, 'Skills'));
        $darker = ExportHtml::render($this->doc(), ['tone' => 'darker', 'accent' => '#12ab34'], 'en', 'pdf', 'a4');
        $this->assertStringContainsString('#12ab34', $darker);
        $this->assertStringNotContainsString('#12ab34', ExportHtml::render($this->doc(), ['accent' => 'red;}</style>'], 'en', 'pdf', 'a4'));
    }
}
