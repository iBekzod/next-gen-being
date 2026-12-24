<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Export\ExportHtml;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\SlugReservation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * profile.<domain>/{slug}. M1 only decides visibility (published + owner active + not pending deletion,
 * else 404; renamed slugs 301 for 30 days). Minimal SSR slice: ExportHtml 'web' format (no JS, CSP none, escaped); template rendering comes later.
 */
class PublicProfileController
{
    public function show(Request $request, string $slug): Response
    {
        $slug = mb_strtolower($slug);
        $profile = Profile::with('user')->where('slug', $slug)->where('status', Profile::PUBLISHED)->first();

        if ($profile && $profile->user?->is_active && ! ProfileAccount::where('user_id', $profile->user_id)->whereNotNull('deletion_requested_at')->exists()) {
            $doc = ProfileDoc::normalize($profile->data_json);
            $theme = ProfileDoc::theme($profile->theme_json);
            $indexable = $theme['privacy']['index_allowed'];
            $lang = in_array($request->query('lang'), ['uz', 'uz-Cyrl', 'ru', 'en'], true) ? $request->query('lang') : 'en';
            $html = ExportHtml::render($doc, $theme, $lang, 'web', 'a4', $theme['privacy']['contact_visibility'] === 'public', ! $indexable);

            return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8'] + ($indexable ? [] : ['X-Robots-Tag' => 'noindex']))
                ->header('Cache-Control', 'public, max-age=0, s-maxage=60')
                ->header('X-Content-Type-Options', 'nosniff');
        }

        $redirect = SlugReservation::active()->where('slug', $slug)->where('reason', 'redirect')->first();
        if ($redirect && $redirect->profile_id) {
            $target = Profile::where('id', $redirect->profile_id)->where('status', Profile::PUBLISHED)->first();
            if ($target) {
                return redirect('/'.$target->slug, 301);
            }
        }

        // Plain 404: public profile pages never share the main site's layout.
        return response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }
}
