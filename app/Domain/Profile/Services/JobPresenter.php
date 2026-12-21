<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;

/** Job JSON for POST /cv (short) and GET /jobs/{id} (full). */
class JobPresenter
{
    private const PROGRESS = ['queued' => 0, 'extracting' => 25, 'analyzing' => 60, 'running' => 50, 'done' => 100, 'failed' => 100, 'canceled' => 100];
    private const MESSAGES = [
        'file_unreadable' => 'Faylni o\'qib bo\'lmadi.', 'pdf_encrypted' => 'PDF parol bilan himoyalangan.', 'too_many_pages' => 'PDF 10 betdan oshmasligi kerak.',
        'no_text_found' => 'Fayldan matn topilmadi. Matnni qo\'lda kiriting.', 'ai_bad_output' => 'AI javobi yaroqsiz.', 'ai_timeout' => 'AI javob bermadi.',
        'provider_unavailable' => 'AI xizmati hozir mavjud emas.', 'stale' => 'Jarayon to\'xtab qoldi.', 'internal' => 'Ichki xatolik.',
    ];

    public function __construct(private readonly ChatPresenter $chat)
    {
    }

    public function short(AiJob $j): array
    {
        return ['id' => $j->id, 'status' => $j->status, 'stage' => $j->stage ?? $j->status];
    }

    public function full(AiJob $j, Profile $profile): array
    {
        $result = null;
        if ($j->status === 'done' && $j->result_message_id) {
            $m = ProfileMessage::find($j->result_message_id);
            if ($m) {
                $result = ['assistant_message' => $this->chat->message($m, $profile), 'profile' => $this->chat->profile($profile), 'changes' => $m->changes_json ?? []];
            }
        }

        return $this->short($j) + [
            'progress' => self::PROGRESS[$j->status] ?? 0,
            'error' => $j->status === 'failed' || $j->status === 'canceled'
                ? ['code' => $j->error_code ?? 'internal', 'message' => self::MESSAGES[$j->error_code] ?? 'Xatolik.'] : null,
            'result' => $result,
        ];
    }
}
