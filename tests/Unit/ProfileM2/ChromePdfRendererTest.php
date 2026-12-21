<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Export\ChromePdfRenderer;
use App\Domain\Profile\Export\ExportRenderException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;

class ChromePdfRendererTest extends TestCase
{
    public function test_command_is_argv_headless_without_network_and_cleans_up(): void
    {
        $seen = null;
        $r = new ChromePdfRenderer(['binary' => '/bin/echo'], function (array $cmd, float $timeout) use (&$seen) {
            $seen = ['cmd' => $cmd, 'timeout' => $timeout];
            $out = null;
            foreach ($cmd as $a) {
                if (str_starts_with($a, '--print-to-pdf=')) {
                    $out = substr($a, 15);
                }
            }
            file_put_contents($out, "%PDF-1.4 fake\n%%EOF");

            return [0, ''];
        });
        $pdf = $r->render('<html><body>x</body></html>');
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame('/bin/echo', $seen['cmd'][0]);
        $this->assertContains('--headless=new', $seen['cmd']);
        $this->assertContains('--no-pdf-header-footer', $seen['cmd']);
        $this->assertContains('--disable-extensions', $seen['cmd']);
        $this->assertContains('--disable-javascript', $seen['cmd']);
        $this->assertContains('--host-resolver-rules=MAP * ~NOTFOUND', $seen['cmd'], 'DNS is blocked');
        $this->assertLessThanOrEqual(30, $seen['timeout']);
        $file = array_values(array_filter($seen['cmd'], fn ($a) => str_starts_with($a, 'file://')));
        $this->assertCount(1, $file);
        $this->assertFileDoesNotExist(substr($file[0], 7), 'temp html removed');
    }

    public function test_missing_binary_failure_and_non_pdf_output(): void
    {
        $code = function (callable $f) {
            try {
                $f();
            } catch (ExportRenderException $e) {
                return $e->errorCode;
            }

            return 'none';
        };
        $this->assertSame('renderer_unavailable', $code(fn () => (new ChromePdfRenderer(['binary' => '/nonexistent/chrome']))->render('<p>x</p>')));
        $this->assertSame('render_failed', $code(fn () => (new ChromePdfRenderer(['binary' => '/bin/echo'], fn () => [1, 'boom']))->render('<p>x</p>')));
        $this->assertSame('render_failed', $code(fn () => (new ChromePdfRenderer(['binary' => '/bin/echo'], fn () => [0, '']))->render('<p>x</p>')), 'no output file');
        $this->assertSame('render_timeout', $code(fn () => (new ChromePdfRenderer(['binary' => '/bin/echo'], fn () => throw new \Symfony\Component\Process\Exception\ProcessTimedOutException(new \Symfony\Component\Process\Process(['true']), \Symfony\Component\Process\Exception\ProcessTimedOutException::TYPE_GENERAL)))->render('<p>x</p>')));
    }

    public function test_real_chrome_renders_cyrillic_when_installed(): void
    {
        $bin = (new ChromePdfRenderer([]))->resolveBinary();
        if (! $bin) {
            $this->markTestSkipped('no chrome/chromium on this machine');
        }
        $pdf = (new ChromePdfRenderer(['binary' => $bin]))->render('<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif"><h1>Ўзбекистон қўшиқ ҳамда ғоя</h1><p>Backend Developer</p></body>');
        $this->assertStringStartsWith('%PDF', $pdf);
        if ($t = (new ExecutableFinder())->find('pdftotext')) {
            $f = tempnam(sys_get_temp_dir(), 'p');
            file_put_contents($f, $pdf);
            $txt = shell_exec(escapeshellarg($t).' '.escapeshellarg($f).' -');
            unlink($f);
            $this->assertStringContainsString('Backend Developer', (string) $txt);
            $this->assertStringContainsString('қўшиқ', (string) $txt);
        }
    }
}
