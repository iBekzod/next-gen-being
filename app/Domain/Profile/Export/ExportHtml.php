<?php

namespace App\Domain\Profile\Export;

/**
 * Self-contained, script-free HTML for the PDF renderer. Every value is escaped; no remote resources; a CSP meta
 * blocks every fetch (the renderer also runs with JS disabled). Unsafe link schemes are never rendered.
 */
final class ExportHtml
{
    private const T = [
        'uz' => ['skills' => 'Ko\'nikmalar', 'experience' => 'Tajriba', 'education' => 'Ta\'lim', 'projects' => 'Loyihalar', 'languages' => 'Tillar', 'links' => 'Havolalar', 'contacts' => 'Aloqa'],
        'uz-Cyrl' => ['skills' => 'Кўникмалар', 'experience' => 'Тажриба', 'education' => 'Таълим', 'projects' => 'Лойиҳалар', 'languages' => 'Тиллар', 'links' => 'Ҳаволалар', 'contacts' => 'Алоқа'],
        'ru' => ['skills' => 'Навыки', 'experience' => 'Опыт', 'education' => 'Образование', 'projects' => 'Проекты', 'languages' => 'Языки', 'links' => 'Ссылки', 'contacts' => 'Контакты'],
        'en' => ['skills' => 'Skills', 'experience' => 'Experience', 'education' => 'Education', 'projects' => 'Projects', 'languages' => 'Languages', 'links' => 'Links', 'contacts' => 'Contact'],
    ];

    public static function render(array $doc, array $theme, string $lang, string $format, string $paper, bool $showContacts = false, bool $noindex = false): string
    {
        $lang = isset(self::T[$lang]) ? $lang : 'en';
        $t = self::T[$lang];
        $ats = $format === 'pdf-ats';
        $web = $format === 'web'; // public page: responsive, optional noindex meta
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $accent = isset($theme['accent']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $theme['accent']) ? $theme['accent'] : '#1d4ed8';
        $dark = ($theme['tone'] ?? 'default') === 'darker';
        $ink = $ats ? '#000' : ($dark ? '#111827' : '#1f2937');
        $size = $paper === 'letter' ? 'Letter' : 'A4';

        $range = fn ($i) => trim(($i['from'] ?? '').(($i['from'] ?? '') || ($i['to'] ?? '') ? ' - ' : '').($i['to'] ?? ''), ' -');
        $sec = fn (string $key, string $body) => $body === '' ? '' : '<section><h2>'.$e($t[$key]).'</h2>'.$body.'</section>';
        $href = function ($u) use ($e) {
            $u = (string) $u;

            return preg_match('~^(https?://|mailto:|tel:)~i', $u) ? $e($u) : null;
        };

        $head = '<h1>'.$e($doc['name'] ?? '').'</h1>';
        if (($doc['role'] ?? '') !== '') {
            $head .= '<p class="role">'.$e($doc['role']).'</p>';
        }
        if (($doc['location'] ?? '') !== '') {
            $head .= '<p class="meta">'.$e($doc['location']).'</p>';
        }
        if ($showContacts) {
            $c = array_filter($doc['contacts'] ?? []);
            if ($c) {
                $head .= '<p class="meta">'.implode(' · ', array_map($e, $c)).'</p>';
            }
        }
        if (($doc['bio'] ?? '') !== '') {
            $head .= '<p class="bio">'.nl2br($e($doc['bio']), false).'</p>';
        }

        $skills = $doc['skills'] ?? [] ? '<p>'.implode(', ', array_map($e, $doc['skills'])).'</p>' : '';
        $exp = '';
        foreach ($doc['experience'] ?? [] as $i) {
            $exp .= '<div class="item"><table class="row"><tr><td><b>'.$e(trim(($i['title'] ?? '').' '.(($i['company'] ?? '') !== '' ? '@ '.$i['company'] : ''))).'</b></td><td class="r">'.$e($range($i)).'</td></tr></table>'
                .(($i['text'] ?? '') !== '' ? '<p>'.nl2br($e($i['text']), false).'</p>' : '').'</div>';
        }
        $edu = '';
        foreach ($doc['education'] ?? [] as $i) {
            $edu .= '<div class="item"><table class="row"><tr><td><b>'.$e(trim(($i['degree'] ?? '').' '.(($i['school'] ?? '') !== '' ? '- '.$i['school'] : ''))).'</b></td><td class="r">'.$e($range($i)).'</td></tr></table></div>';
        }
        $prj = '';
        foreach ($doc['projects'] ?? [] as $i) {
            $u = $href($i['url'] ?? null);
            $prj .= '<div class="item"><b>'.$e($i['name'] ?? '').'</b>'.($u ? ' <a href="'.$u.'">'.$u.'</a>' : '').(($i['text'] ?? '') !== '' ? '<p>'.nl2br($e($i['text']), false).'</p>' : '').'</div>';
        }
        $lng = $doc['languages'] ?? [] ? '<p>'.implode(', ', array_map(fn ($i) => $e($i['name'].(($i['level'] ?? '') !== '' ? ' ('.$i['level'].')' : '')), $doc['languages'])).'</p>' : '';
        $lnk = '';
        foreach ($doc['links'] ?? [] as $i) {
            $u = $href($i['url'] ?? null);
            if ($u) {
                $lnk .= '<p>'.$e($i['label'] ?? '').' <a href="'.$u.'">'.$u.'</a></p>';
            }
        }

        $body = $head.$sec('skills', $skills).$sec('experience', $exp).$sec('education', $edu).$sec('projects', $prj).$sec('languages', $lng).$sec('links', $lnk);
        $layout = $ats ? '' : 'h1{border-bottom:3px solid '.$accent.';padding-bottom:4px}h2{color:'.$accent.'}';

        return '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8">'
            .($web ? '<meta name="viewport" content="width=device-width, initial-scale=1">' : '')
            .($noindex ? '<meta name="robots" content="noindex, nofollow">' : '')
            ."<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'\">"
            .'<title>'.$e($doc['name'] ?? 'CV').'</title><style>'
            .($web ? 'body{max-width:760px;margin:0 auto!important;padding:28px 18px}' : '@page { size: '.$size.'; margin: 16mm 14mm }')
            .'body{font-family:"DejaVu Sans","Noto Sans","Liberation Sans",Arial,sans-serif;font-size:10.5pt;line-height:1.45;color:'.$ink.';margin:0}'
            .'h1{font-size:22pt;margin:0 0 4px}h2{font-size:12pt;text-transform:uppercase;margin:16px 0 6px;letter-spacing:.04em}'
            .'p{margin:2px 0}.role{font-size:13pt}.meta{color:#4b5563}.item{margin-bottom:8px;page-break-inside:avoid}table.row{width:100%;border-collapse:collapse}table.row td{padding:0;vertical-align:top}td.r{text-align:right;white-space:nowrap;color:#4b5563;width:28%}'
            .'a{color:inherit}'.$layout
            .'</style></head><body><main class="'.($ats ? 'ats' : 'rich').'">'.$body.'</main></body></html>';
    }
}
