<?php

namespace App\Domain\Profile\Doc;

final class ProfileDoc
{
    public static function empty(): array
    {
        return [
            'name' => '', 'role' => '', 'bio' => '', 'location' => '',
            'skills' => [], 'experience' => [], 'education' => [], 'projects' => [], 'languages' => [], 'links' => [],
            'contacts' => ['email' => null, 'phone' => null, 'telegram' => null],
        ];
    }

    /** Stored data_json may be null/partial (new profile): always hand clients the full shape. */
    public static function normalize(?array $stored): array
    {
        return array_replace(self::empty(), $stored ?? []);
    }

    public static function theme(?array $stored): array
    {
        return ['tone' => $stored['tone'] ?? 'default', 'accent' => $stored['accent'] ?? null];
    }
}
