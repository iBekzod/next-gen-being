<?php

namespace App\Domain\Profile\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rebuilds the response of an idempotent request from the CURRENT database state (no personal data is stored in idempotency_keys). */
interface Replayable
{
    /** @param array<string,mixed> $ref the `idempotency.ref` the controller attached to the original request */
    public function replay(Request $request, array $ref): JsonResponse;
}
