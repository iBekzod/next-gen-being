<?php

namespace App\Domain\Profile\Export;

/** Test double: returns a tiny but valid-looking PDF that embeds the html length; can be told to fail. */
class FakePdfRenderer implements PdfRenderer
{
    public array $htmls = [];
    public ?ExportRenderException $fail = null;

    public function render(string $html): string
    {
        $this->htmls[] = $html;
        if ($this->fail) {
            throw $this->fail;
        }

        return "%PDF-1.4\n% fake ".strlen($html)."\n%%EOF";
    }
}
