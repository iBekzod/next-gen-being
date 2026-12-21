<?php

namespace App\Domain\Profile\Ai;

use Carbon\CarbonInterface;

/** Everything the provider may see. All text is ALREADY PII-masked; only THIS profile's data is ever included. */
final class ChatInput
{
    /** @param array $profileData current data_json (full shape) @param list<array{role:string,text:string}> $history oldest first */
    public function __construct(
        public readonly array $profileData,
        public readonly array $theme,
        public readonly ?string $profileLang,
        public readonly array $history,
        public readonly string $userText,
        public readonly string $locale,
        public readonly string $model,
        public readonly CarbonInterface $deadline,
        public readonly ?string $fix = null, // validation error of the previous attempt (repair retry)
    ) {
    }

    public function withFix(string $fix): self
    {
        return new self($this->profileData, $this->theme, $this->profileLang, $this->history, $this->userText, $this->locale, $this->model, $this->deadline, $fix);
    }
}
