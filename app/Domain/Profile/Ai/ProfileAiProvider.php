<?php

namespace App\Domain\Profile\Ai;

interface ProfileAiProvider
{
    /** @throws AiProviderException */
    public function chat(ChatInput $input): ChatOutput;
}
