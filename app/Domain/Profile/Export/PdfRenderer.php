<?php

namespace App\Domain\Profile\Export;

interface PdfRenderer
{
    /** @throws ExportRenderException renderer_unavailable | render_failed | render_timeout */
    public function render(string $html): string;
}
