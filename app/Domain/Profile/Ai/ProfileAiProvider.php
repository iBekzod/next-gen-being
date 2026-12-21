<?php

namespace App\Domain\Profile\Ai;

interface ProfileAiProvider
{
    /** @throws AiProviderException */
    public function chat(ChatInput $input): ChatOutput;

    /** @throws AiProviderException */
    public function analyzeCv(CvInput $input): ChatOutput;
}
