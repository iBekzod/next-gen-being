<?php

namespace App\Domain\Profile\Export;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Headless Chrome/Chromium `--print-to-pdf`. argv only (no shell), JS and extensions off, hard timeout, temp files always removed. */
class ChromePdfRenderer implements PdfRenderer
{
    private const NAMES = ['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable', 'chrome', 'headless_shell'];

    /** @param null|callable(array,float):array{0:int,1:string} $runner test seam: returns [exitCode, stderr] */
    public function __construct(private readonly array $cfg = [], private $runner = null)
    {
    }

    public function resolveBinary(): ?string
    {
        $b = $this->cfg['binary'] ?? null;
        if ($b) {
            return is_file($b) && is_executable($b) ? $b : null;
        }
        $f = new ExecutableFinder();
        foreach (self::NAMES as $n) {
            if ($p = $f->find($n)) {
                return $p;
            }
        }

        return null;
    }

    public function render(string $html): string
    {
        $bin = $this->resolveBinary();
        if (! $bin) {
            throw new ExportRenderException('renderer_unavailable', 'chrome/chromium is not installed');
        }
        $timeout = min(30.0, (float) ($this->cfg['timeout'] ?? 30));
        $dir = sys_get_temp_dir().'/ngb-pdf-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $in = $dir.'/in.html';
        $out = $dir.'/out.pdf';
        file_put_contents($in, $html);
        $cmd = [$bin, '--headless=new', '--disable-gpu', '--no-sandbox', '--disable-extensions', '--disable-javascript', '--host-resolver-rules=MAP * ~NOTFOUND', '--no-pdf-header-footer',
            '--user-data-dir='.$dir.'/profile', '--print-to-pdf='.$out, 'file://'.$in];
        try {
            [$code, $err] = $this->runner ? ($this->runner)($cmd, $timeout) : $this->run($cmd, $timeout);
            if ($code !== 0) {
                throw new ExportRenderException('render_failed', 'chrome exit '.$code.': '.mb_substr($err, 0, 200));
            }
            $pdf = is_file($out) ? (string) file_get_contents($out) : '';
            if (! str_starts_with($pdf, '%PDF')) {
                throw new ExportRenderException('render_failed', 'chrome produced no pdf');
            }

            return $pdf;
        } catch (ProcessTimedOutException) {
            throw new ExportRenderException('render_timeout');
        } finally {
            $this->rm($dir);
        }
    }

    private function run(array $cmd, float $timeout): array
    {
        $p = new Process($cmd, null, ['HOME' => sys_get_temp_dir()], null, $timeout);
        $p->run();

        return [$p->getExitCode() ?? 1, $p->getErrorOutput()];
    }

    private function rm(string $d): void
    {
        if (! is_dir($d)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($d);
    }
}
