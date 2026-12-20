<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\SlugReservation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * profile.<domain>/{slug}. M1 only decides visibility (published + owner active + not pending deletion,
 * else 404; renamed slugs 301 for 30 days). HTML rendering lands with the templates (later milestone).
 */
class PublicProfileController
{
    public function show(Request $request, string $slug): Response
    {
        $slug = mb_strtolower($slug);
        $profile = Profile::with('user')->where('slug', $slug)->where('status', Profile::PUBLISHED)->first();

        if ($profile && $profile->user?->is_active && ! ProfileAccount::where('user_id', $profile->user_id)->whereNotNull('deletion_requested_at')->exists()) {
            return response()->json(['slug' => $profile->slug, 'status' => 'published'])->header('X-Robots-Tag', 'noindex');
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
