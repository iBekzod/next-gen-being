<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Support\ProfileApiException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Idempotency-Key` header on mutating calls: a retry with the same key and the same request replays the
 * stored response (header Idempotent-Replayed: true); the same key with a different request is rejected (422).
 * Keys are scoped per user. Responses >= 500 are not stored so the client can retry.
 */
class Idempotent
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '' || ! $request->user()) {
            return $next($request);
        }
        if (strlen($key) > 100 || ! preg_match('/^[A-Za-z0-9._:\-]+$/', $key)) {
            throw ProfileApiException::make('invalid_idempotency_key', 'Idempotency-Key noto\'g\'ri.', 422);
        }
        $uid = $request->user()->id;
        $fingerprint = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        IdempotencyKey::where('user_id', $uid)->where('expires_at', '<', now())->delete();
        // a claim whose process died never got a response: free it after a minute so retries are not stuck
        IdempotencyKey::where('user_id', $uid)->where('key', $key)->whereNull('response_status')->where('created_at', '<', now()->subMinute())->delete();

        // INSERT ... ON CONFLICT DO NOTHING: atomic claim of the key without raising (and poisoning) a transaction.
        $claimed = IdempotencyKey::query()->insertOrIgnore([
            'user_id' => $uid, 'key' => $key, 'fingerprint' => $fingerprint,
            'expires_at' => now()->addHours((int) config('profile.idempotency_ttl_hours')), 'created_at' => now(),
        ]);
        $row = IdempotencyKey::where('user_id', $uid)->where('key', $key)->first();
        if (! $claimed) {
            if (! $row) {
                return $next($request);
            }
            if (! hash_equals($row->fingerprint, $fingerprint)) {
                throw ProfileApiException::make('idempotency_key_reuse', 'Bu kalit boshqa so\'rov uchun ishlatilgan.', 422);
            }
            if ($row->response_status === null) {
                throw new ProfileApiException('request_in_progress', 'So\'rov hali bajarilmoqda.', 409, null, ['Retry-After' => 2]);
            }

            return (new JsonResponse($row->response_body, $row->response_status))->header('Idempotent-Replayed', 'true');
        }

        try {
            $response = $next($request);
        } catch (ProfileApiException $e) {
            // Business errors are deterministic: store them too so a retry gets the same answer.
            $row->update(['response_status' => $e->status, 'response_body' => $this->errorBody($e)]);
            throw $e;
        } catch (\Throwable $e) {
            $row->delete();
            throw $e;
        }

        if ($response->getStatusCode() >= 500 || ! $response instanceof JsonResponse) {
            $row->delete();
        } else {
            $row->update(['response_status' => $response->getStatusCode(), 'response_body' => $response->getData(true)]);
        }

        return $response;
    }

    private function errorBody(ProfileApiException $e): array
    {
        return ['code' => $e->errorCode, 'message' => $e->getMessage(), 'field' => $e->field] + $e->extra;
    }
}
