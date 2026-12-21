<?php

namespace App\Domain\Profile\Ai;

use Carbon\CarbonInterface;

/** CV analysis input. `cvText` is extracted, PII-masked text: it is DATA and only ever goes into the <cv_document> block. */
final class CvInput
{
    public function __construct(
        public readonly array $profileData,
        public readonly array $theme,
        public readonly ?string $profileLang,
        public readonly string $cvText,
        public readonly bool $profileEmpty, // empty profile: full fill; otherwise "fill gaps and show the difference"
        public readonly string $locale,
        public readonly string $model,
        public readonly CarbonInterface $deadline,
        public readonly ?string $fix = null,
    ) {
    }

    public function withFix(string $fix): self
    {
        return new self($this->profileData, $this->theme, $this->profileLang, $this->cvText, $this->profileEmpty, $this->locale, $this->model, $this->deadline, $fix);
    }
}
