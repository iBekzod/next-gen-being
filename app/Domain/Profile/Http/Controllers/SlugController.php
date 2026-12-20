<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Services\SlugPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SlugController
{
    public function check(Request $request, SlugPolicy $policy): JsonResponse
    {
        $d = $request->validate(['slug' => 'required|string|max:80']);
        $slug = $policy->normalize($d['slug']);
        $r = $policy->check($slug, $request->user());

        return response()->json(['slug' => $slug, 'available' => $r['available'], 'reason' => $r['available'] ? null : $r['code']]);
    }
}
