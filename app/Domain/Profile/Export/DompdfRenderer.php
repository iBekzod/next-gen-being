<?php

namespace App\Domain\Profile\Export;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Pure-PHP PDF (dompdf): no browser or system package needed. Remote resources, embedded PHP and JavaScript are off and the
 * chroot is an empty temp directory, so no local file can be read through the HTML either. Font: bundled DejaVu Sans
 * (Latin, Cyrillic incl. Uzbek letters, modifier letters used in o' g' in Uzbek Latin).
 */
class DompdfRenderer implements PdfRenderer
{
    public function render(string $html): string
    {
        $work = sys_get_temp_dir().'/ngb-dompdf-'.bin2hex(random_bytes(6));
        mkdir($work, 0700, true);
        try {
            $o = new Options();
            $o->set('isRemoteEnabled', false);
            $o->set('isPhpEnabled', false);
            $o->set('isJavascriptEnabled', false);
            $o->set('chroot', $work);
            $o->set('tempDir', $work);
            $o->set('defaultFont', 'DejaVu Sans');
            $o->set('defaultMediaType', 'print');
            $o->set('isFontSubsettingEnabled', true);
            $d = new Dompdf($o);
            $d->loadHtml($html, 'UTF-8');
            $d->render();
            $pdf = (string) $d->output();
        } catch (\Throwable $e) {
            throw new ExportRenderException('render_failed', mb_substr($e->getMessage(), 0, 200));
        } finally {
            foreach (glob($work.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($work);
        }
        if (! str_starts_with($pdf, '%PDF')) {
            throw new ExportRenderException('render_failed', 'dompdf produced no pdf');
        }

        return $pdf;
    }
}
