<?php

namespace App\Domain\Profile\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Registry `ref.type => Replayable` (wired in ProfileServiceProvider; singleton). */
class ReplayResolver
{
    /** @var array<string,Replayable|class-string<Replayable>> */
    private array $handlers = [];

    public function register(string $type, Replayable|string $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    public function has(string $type): bool
    {
        return isset($this->handlers[$type]);
    }

    public function replay(Request $request, array $ref): JsonResponse
    {
        $h = $this->handlers[$ref['type'] ?? ''] ?? null;
        if ($h === null) {
            throw ProfileApiException::make('server_error', 'Replay turi noma\'lum.', 500);
        }
        $h = is_string($h) ? app($h) : $h;

        return $h->replay($request, $ref);
    }
}
