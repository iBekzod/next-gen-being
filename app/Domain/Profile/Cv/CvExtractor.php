<?php

namespace App\Domain\Profile\Cv;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * File -> plain text. File type comes from magic bytes only (extension and Content-Type are never trusted).
 * PDF: pdfinfo (pages, encryption) + `pdftotext -layout`; DOCX: ZipArchive + DOMDocument without entities/network;
 * TXT: UTF-8 or CP1251; images: tesseract ONLY if the binary exists (a scanned PDF needs pdftoppm+tesseract too and is
 * reported as no_text_found when the text layer is empty). No tool is run through a shell.
 */
class CvExtractor
{
    public const MAX_CHARS = 30000;
    public const MAX_PAGES = 10;
    private const MAX_DOCX_UNCOMPRESSED = 20 * 1024 * 1024;
    private const MAX_DOCX_ENTRIES = 200;
    private const MIN_TEXT = 10;

    /** @param array{pdftotext?:string,pdfinfo?:string,tesseract?:string} $cfg @param null|callable(list<string>,float):array{0:int,1:string,2:string} $run test seam */
    public function __construct(private readonly array $cfg = [], private $run = null)
    {
    }

    /** @return 'pdf'|'docx'|'txt'|'jpg'|'png'|null */
    public static function sniff(string $path): ?string
    {
        $h = @file_get_contents($path, false, null, 0, 4096);
        if ($h === false || $h === '') {
            return null;
        }
        if (str_starts_with($h, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($h, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($h, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($h, "PK\x03\x04")) {
            $z = new \ZipArchive();
            if ($z->open($path) === true) {
                $ok = $z->locateName('word/document.xml') !== false;
                $z->close();

                return $ok ? 'docx' : null;
            }

            return null;
        }
        if (str_contains($h, "\0")) {
            return null;
        }
        $ctrl = preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $h);
        if ($ctrl > 0) {
            return null;
        }
        // text: valid UTF-8, or a single-byte (CP1251) text without control bytes
        return 'txt';
    }

    /** @return array{0:string,1:bool} [text, truncated] @throws CvExtractionException */
    public function extract(string $path, string $type): array
    {
        $text = match ($type) {
            'pdf' => $this->pdf($path),
            'docx' => $this->docx($path),
            'txt' => $this->txt($path),
            'jpg', 'png' => $this->ocr($path),
            default => throw new CvExtractionException('file_unreadable'),
        };
        $text = trim(preg_replace("/[ \t]+\n/", "\n", str_replace(["\r\n", "\r", "\f"], "\n", $text)) ?? '');
        if (mb_strlen($text) < self::MIN_TEXT && $type !== 'txt') {
            throw new CvExtractionException('no_text_found');
        }
        if ($text === '') {
            throw new CvExtractionException('no_text_found');
        }
        $trunc = mb_strlen($text) > self::MAX_CHARS;

        return [$trunc ? mb_substr($text, 0, self::MAX_CHARS) : $text, $trunc];
    }

    private function pdf(string $path): string
    {
        [$exit, $info] = $this->exec([$this->bin('pdfinfo'), $path], 20);
        if ($exit !== 0) {
            throw new CvExtractionException(stripos($info, 'password') !== false || stripos($info, 'encrypt') !== false ? 'pdf_encrypted' : 'file_unreadable');
        }
        if (preg_match('/^Encrypted:\s+yes/mi', $info)) {
            throw new CvExtractionException('pdf_encrypted');
        }
        if (preg_match('/^Pages:\s+(\d+)/mi', $info, $m) && (int) $m[1] > self::MAX_PAGES) {
            throw new CvExtractionException('too_many_pages');
        }
        [$exit, $out] = $this->exec([$this->bin('pdftotext'), '-layout', '-nopgbrk', '-enc', 'UTF-8', $path, '-'], 60);
        if ($exit !== 0) {
            throw new CvExtractionException('file_unreadable');
        }

        return $out;
    }

    private function docx(string $path): string
    {
        $z = new \ZipArchive();
        if ($z->open($path) !== true) {
            throw new CvExtractionException('file_unreadable');
        }
        try {
            if ($z->numFiles > self::MAX_DOCX_ENTRIES) {
                throw new CvExtractionException('file_unreadable');
            }
            $total = 0;
            for ($i = 0; $i < $z->numFiles; $i++) {
                $total += (int) ($z->statIndex($i)['size'] ?? 0);
                if ($total > self::MAX_DOCX_UNCOMPRESSED) {
                    throw new CvExtractionException('file_unreadable'); // declared size, checked BEFORE anything is inflated
                }
            }
            $xml = $z->getFromName('word/document.xml');
        } finally {
            $z->close();
        }
        if ($xml === false || $xml === '') {
            throw new CvExtractionException('file_unreadable');
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument();
            // no LIBXML_NOENT: entities stay unexpanded; NONET: no network; DTD loading is off by default
            if (! $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT)) {
                throw new CvExtractionException('file_unreadable');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        $out = '';
        $walk = function (\DOMNode $n) use (&$walk, &$out) {
            foreach ($n->childNodes as $c) {
                if ($c->nodeType === XML_ELEMENT_NODE) {
                    $name = $c->localName;
                    if ($name === 't') {
                        $out .= $c->textContent;
                    } elseif ($name === 'tab') {
                        $out .= "\t";
                    } elseif ($name === 'br') {
                        $out .= "\n";
                    } else {
                        $walk($c);
                        if ($name === 'p') {
                            $out .= "\n";
                        }
                    }
                }
            }
        };
        $walk($doc);

        return $out;
    }

    private function txt(string $path): string
    {
        $raw = (string) file_get_contents($path);
        if (mb_check_encoding($raw, 'UTF-8')) {
            return $raw;
        }

        return mb_convert_encoding($raw, 'UTF-8', 'Windows-1251');
    }

    private function ocr(string $path): string
    {
        $bin = $this->cfg['tesseract'] ?? null;
        $bin = $bin !== null && is_executable($bin) ? $bin : (new ExecutableFinder())->find($bin ?? 'tesseract');
        if (! $bin) {
            throw new CvExtractionException('no_text_found'); // OCR tool not installed on this server
        }
        [$exit, $out] = $this->exec([$bin, $path, 'stdout', '-l', 'uzb+uzb_cyrl+rus+eng'], 90);

        return $exit === 0 ? $out : throw new CvExtractionException('no_text_found');
    }

    private function bin(string $name): string
    {
        $c = $this->cfg[$name] ?? null;

        return $c !== null && is_executable($c) ? $c : ((new ExecutableFinder())->find($c ?? $name) ?: ($c ?? $name));
    }

    /** @return array{0:int,1:string} */
    private function exec(array $cmd, float $timeout): array
    {
        if ($this->run) {
            [$exit, $out, $err] = ($this->run)($cmd, $timeout);

            return [$exit, $out.$err];
        }
        $p = new Process($cmd, sys_get_temp_dir(), null, null, $timeout);
        try {
            $p->run();
        } catch (\Throwable) {
            throw new CvExtractionException('file_unreadable');
        }

        return [(int) $p->getExitCode(), $p->getOutput().$p->getErrorOutput()];
    }
}
