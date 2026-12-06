<?php

namespace App\Services\I18n;

/**
 * Deterministic checks of a translation against its English source (task #837).
 * Nothing here judges language quality; it proves the facts a reader (and our
 * affiliate revenue) depend on did not change: code, URLs and /go/ links,
 * every number/price, and the document structure.
 *
 * validate() returns ['ok' => bool, 'problems' => string[], 'warnings' => string[]].
 */
class TranslationValidator
{
    private const FENCE = '/^(```|~~~)[^\n]*\n.*?^\1[ \t]*$/ms';

    public function validate(array $src, array $out, string $locale): array
    {
        $problems = [];
        $warnings = [];

        foreach (['title', 'content'] as $k) {
            if (trim((string) ($out[$k] ?? '')) === '') {
                $problems[] = "empty $k";
            }
        }
        foreach (['excerpt', 'meta_title', 'meta_description'] as $k) {
            if (trim((string) ($src[$k] ?? '')) !== '' && trim((string) ($out[$k] ?? '')) === '') {
                $problems[] = "empty $k";
            }
        }
        if ($problems) {
            return ['ok' => false, 'problems' => $problems, 'warnings' => $warnings];
        }

        $sb = (string) $src['content'];
        $tb = (string) $out['content'];

        [$sFences, $sInline, $sProse] = $this->strip($sb);
        [$tFences, $tInline, $tProse] = $this->strip($tb);

        if ($sFences !== $tFences) {
            $problems[] = sprintf('code blocks differ (%d vs %d)', count($sFences), count($tFences));
        }
        if ($this->multiset($sInline) !== $this->multiset($tInline)) {
            $problems[] = 'inline code differs';
        }

        $su = $this->urls($sb);
        $tu = $this->urls($tb);
        if ($su != $tu) {
            $problems[] = 'URLs differ: missing ' . json_encode(array_keys(array_diff_key($su, $tu))) . ' extra ' . json_encode(array_keys(array_diff_key($tu, $su)));
        }
        if (substr_count($sb, '/go/') !== substr_count($tb, '/go/')) {
            $problems[] = '/go/ link count differs';
        }

        $headers = fn (array $a) => implode(' ', [$a['title'] ?? '', $a['excerpt'] ?? '', $a['meta_title'] ?? '', $a['meta_description'] ?? '']);
        $sn = $this->numbers($sProse . ' ' . $headers($src));
        $tn = $this->numbers($tProse . ' ' . $headers($out));
        if ($sn != $tn) {
            $problems[] = 'numbers differ: missing ' . json_encode($this->diff($sn, $tn)) . ' extra ' . json_encode($this->diff($tn, $sn));
        }

        foreach ([
            'headings' => '/^#{1,6} /m',
            'table rows' => '/^\s*\|/m',
            'bullets' => '/^\s*[-*+] /m',
            'numbered items' => '/^\s*\d+\. /m',
            'blockquote lines' => '/^\s*>/m',
        ] as $name => $re) {
            $a = preg_match_all($re, $sb);
            $b = preg_match_all($re, $tb);
            if ($a !== $b) {
                $problems[] = "$name $a vs $b";
            }
        }

        $cyr = preg_match_all('/[\x{0400}-\x{04FF}]/u', $tProse);
        if ($locale === 'uz' && $cyr > 0) {
            $problems[] = "$cyr Cyrillic characters in uz (must be Latin script)";
        }
        if ($locale === 'ru' && $cyr < 100) {
            $problems[] = 'ru text has too little Cyrillic';
        }
        $ratio = mb_strlen($tb) / max(1, mb_strlen($sb));
        if ($ratio < 0.65 || $ratio > 1.9) {
            $problems[] = sprintf('length ratio %.2f is implausible (truncated or padded)', $ratio);
        }

        return ['ok' => $problems === [], 'problems' => $problems, 'warnings' => $warnings];
    }

    /** @return array{0: string[], 1: string[], 2: string} fences, inline code, prose */
    private function strip(string $body): array
    {
        preg_match_all(self::FENCE, $body, $m);
        $rest = preg_replace(self::FENCE, "\n", $body);
        preg_match_all('/`[^`\n]+`/', $rest, $in);
        $rest = preg_replace('/`[^`\n]+`/', ' ', $rest);

        return [$m[0], $in[0], $rest];
    }

    private function urls(string $body): array
    {
        preg_match_all('/\]\(([^)\s]+)/', $body, $a);
        preg_match_all('#(?<![\(\w])(https?://[^\s)>\]`]+)#', $body, $b);
        $out = [];
        foreach (array_merge($a[1], array_map(fn ($u) => rtrim($u, '.,;:!?'), $b[1])) as $u) {
            $out[$u] = ($out[$u] ?? 0) + 1;
        }
        ksort($out);

        return $out;
    }

    /** Multiset of digit groups with thousands/decimal separators removed (10,000 == 10.000 == 10000). */
    private function numbers(string $text): array
    {
        $text = preg_replace('/\]\([^)\n]*\)/', ']', $text);
        $text = preg_replace('#https?://\S+#', ' ', $text);
        $text = str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
        // "10 000" (space as thousands separator, common in ru/uz) == "10,000"
        $text = preg_replace_callback('/(?<![\d.,])(\d{1,3})((?: \d{3})+)(?!\d)/', fn ($m) => $m[1] . str_replace(' ', '', $m[2]), $text);
        preg_match_all('/\d[\d.,]*\d|\d/', $text, $m);
        $out = [];
        foreach ($m[0] as $n) {
            $k = $this->canon($n);
            $out[$k] = ($out[$k] ?? 0) + 1;
        }
        ksort($out);

        return $out;
    }

    /**
     * "1,299" / "1.299" / "1 299" are thousands groups (-> 1299); "12.99" / "1,5" keep
     * their decimal part, so moving a decimal point is detected ("12.99" != "1299").
     */
    private function canon(string $n): string
    {
        if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $n)) {
            return str_replace(['.', ','], '', $n);
        }

        return str_replace(',', '.', $n);
    }

    private function multiset(array $items): array
    {
        $out = array_count_values($items);
        ksort($out);

        return $out;
    }

    private function diff(array $a, array $b): array
    {
        $d = [];
        foreach ($a as $k => $n) {
            if ($n > ($b[$k] ?? 0)) {
                $d[(string) $k] = $n - ($b[$k] ?? 0);
            }
        }

        return array_slice($d, 0, 12, true);
    }
}
