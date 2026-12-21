<?php

namespace App\Domain\Profile\Doc;

final class PatchResult
{
    /** @param list<array{kind:string,section:string,detail:string}> $changes @param list<array> $patch normalised ops (info only) */
    public function __construct(
        public readonly array $doc,
        public readonly array $theme,
        public readonly ?string $lang,
        public readonly array $changes,
        public readonly array $patch,
        private readonly bool $dirty,
        /** @var list<string> */
        public readonly array $warnings = [],
    ) {
    }

    public function changed(): bool
    {
        return $this->dirty;
    }
}
