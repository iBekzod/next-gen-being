<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * profiles.contact_visibility / index_allowed / template had no writers; they move into theme_json
 * (theme.privacy.{contact_visibility,index_allowed}, theme.template) so that they are snapshotted with the version.
 * Only values that are exactly allowed survive ('public' / true); everything else becomes the safe default.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('profiles')->orderBy('id')->chunk(200, function ($rows) {
            foreach ($rows as $r) {
                $theme = json_decode((string) $r->theme_json, true);
                $theme = is_array($theme) ? $theme : [];
                $theme['privacy'] = [
                    'contact_visibility' => ($r->contact_visibility ?? 'hidden') === 'public' ? 'public' : 'hidden',
                    'index_allowed' => (bool) $r->index_allowed,
                ];
                if ($r->template !== null && $r->template !== '') {
                    $theme['template'] = (string) $r->template;
                }
                DB::table('profiles')->where('id', $r->id)->update(['theme_json' => json_encode($theme)]);
            }
        });
        Schema::table('profiles', function (Blueprint $t) {
            $t->dropColumn(['template', 'index_allowed', 'contact_visibility']);
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $t) {
            $t->string('template', 40)->nullable();
            $t->boolean('index_allowed')->default(false);
            $t->string('contact_visibility', 12)->default('hidden');
        });
        DB::table('profiles')->orderBy('id')->chunk(200, function ($rows) {
            foreach ($rows as $r) {
                $theme = json_decode((string) $r->theme_json, true) ?: [];
                DB::table('profiles')->where('id', $r->id)->update([
                    'template' => $theme['template'] ?? null,
                    'index_allowed' => (bool) ($theme['privacy']['index_allowed'] ?? false),
                    'contact_visibility' => ($theme['privacy']['contact_visibility'] ?? 'hidden') === 'public' ? 'public' : 'hidden',
                ]);
            }
        });
    }
};
