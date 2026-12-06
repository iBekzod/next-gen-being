<?php

/**
 * Permanent (301) redirects for retired URLs, registered in routes/web.php
 * before posts.show. Keys and values are post slugs (no /posts/ prefix).
 */
return [
    'posts' => [
        // 2026-10-07: the four Uzbek posts were unpublished (site is English-only).
        'ai-bilan-haftasiga-10-soat-tejash-2026-yil-uchun-6-ta-vosita-va-aniq-ish-tartibi' => 'claude-code-headless-automate-dev-chores-with-claude-p',
        'ozbekistondan-turib-ai-vositalar-orqali-hamkorlik-daromadi-2026-yilda-nima-haqiqatan-ishlaydi' => 'text-to-speech-api-for-developers-piper-vs-elevenlabs',
        'elevenlabs-bilan-ozbekcha-ovoz-va-dublyaj-2026-yil-uchun-toliq-qollanma' => 'text-to-speech-api-for-developers-piper-vs-elevenlabs',
        'freelancerlar-uchun-ai-vositalar-2026-ovoz-video-matn-va-tolov' => 'text-to-speech-api-for-developers-piper-vs-elevenlabs',
        // 2026-10-07 (task #83): two near-identical cloud comparisons; 515 merged into 504 (rewritten).
        'aws-vs-google-cloud-vs-azure-what-3-years-of-multi-cloud-production-taught-me' => 'aws-vs-azure-vs-google-cloud-what-3-years-of-multi-cloud-architecture-taught-me-about-choosing-the-right-provider',
        // 2026-12-06: ElevenLabs voice-agent posts were near-duplicates (keyword cannibalisation).
        // Merged into the strongest by views (604, older and most viewed) and the
        // "vs DIY" comparison (613). Rows kept in DB as drafts (ids 610,615,599,602,609,607,614,617,616).
        'building-real-time-voice-ai-agents-in-react-with-elevenlabs' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'build-real-time-voice-agents-with-the-elevenlabs-conversational-ai-sdk' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'build-a-real-time-voice-agent-in-react-with-elevenlabs' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'build-a-real-time-voice-agent-with-elevenlabs-in-react' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'building-real-time-voice-agents-in-react-with-elevenlabs' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'building-voice-agents-with-elevenlabs-conversational-ai' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'building-voice-agents-with-elevenlabs-conversational-ai-1' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'real-time-voice-agents-with-elevenlabs-a-developer-guide' => 'real-time-voice-ai-agents-with-elevenlabs-conversational-ai',
        'real-time-voice-ai-agents-managed-websockets-vs-diy-stacks' => 'architecting-real-time-voice-agents-elevenlabs-vs-diy',
    ],
];
