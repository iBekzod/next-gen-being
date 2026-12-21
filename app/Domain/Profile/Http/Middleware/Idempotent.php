<?php

namespace App\Domain\Profile\Http\Middleware;

use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\ReplayResolver;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Idempotency-Key` header on mutating calls: a retry with the same key and the same request replays the
 * stored response (header Idempotent-Replayed: true); the same key with a different request is rejected (422).
 * Keys are scoped per user.
 *
 * Usage: `Idempotent::class` (M1: key optional) or `Idempotent::class.':required[,claimSeconds]'` (M2).
 *
 * Rules (plan M2 section 3):
 *  - required: no key = 400 idempotency_key_required, raised BEFORE anything is claimed.
 *  - fingerprint = method|path|route params|normalised JSON body, or for multipart the text fields plus sha256+size
 *    of every file (php://input is empty for multipart, so getContent() cannot tell two files apart).
 *  - Only ProfileApiException (deterministic business errors) and 2xx responses are stored. Transient errors
 *    (ProfileApiException::isTransient(), >= 500, other Throwables incl. validation) free the key.
 *  - A 2xx answer in required mode stores only `{"replay": ref}` (the controller sets request attribute
 *    `idempotency.ref`); the body is rebuilt from the DB on replay, so no personal data lives in this table.
 *    Required mode without a ref is a programming error: 500, nothing is stored.
 */
class Idempotent
{
    public function __construct(private readonly ReplayResolver $resolver)
    {
    }

    public function handle(Request $request, Closure $next, string $mode = 'optional', ?string $claimSeconds = null): Response
    {
        $required = $mode === 'required';
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            if ($required) {
                throw ProfileApiException::make('idempotency_key_required', 'Idempotency-Key sarlavhasi majburiy.', 400);
            }

            return $next($request);
        }
        if (! $request->user()) {
            return $next($request);
        }
        if (strlen($key) > 100 || ! preg_match('/^[A-Za-z0-9._:\-]+$/', $key)) {
            throw ProfileApiException::make('invalid_idempotency_key', 'Idempotency-Key noto\'g\'ri.', 422);
        }
        $uid = $request->user()->id;
        $fingerprint = $this->fingerprint($request);
        $claimTtl = (int) ($claimSeconds ?: config('profile.idempotency.claim_seconds', 60));

        IdempotencyKey::where('user_id', $uid)->where('expires_at', '<', now())->delete();
        // a claim whose process died never got a response: free it after the endpoint's window so retries are not stuck
        IdempotencyKey::where('user_id', $uid)->where('key', $key)->whereNull('response_status')->where('created_at', '<', now()->subSeconds($claimTtl))->delete();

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

            return $this->replay($request, $row);
        }

        // NB: Illuminate\Routing\Pipeline renders exceptions at every layer, so `$next()` returns an error RESPONSE instead of
        // throwing. ProfileServiceProvider leaves the original ProfileApiException in request attribute `profile.api_exception`.
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $row->delete();
            throw $e;
        }

        $status = $response->getStatusCode();
        $apiError = $request->attributes->get('profile.api_exception');
        if ($apiError instanceof ProfileApiException) {
            if ($apiError->isTransient() || $status >= 500) {
                $row->delete();
            } else {
                // Deterministic business errors are stored too so a retry gets the same answer.
                $row->update(['response_status' => $apiError->status, 'response_body' => $this->errorBody($apiError)]);
            }

            return $response;
        }
        if ($status >= 500 || $status < 200 || $status >= 300 || ! $response instanceof JsonResponse) {
            // validation, authorisation, 404 and unexpected failures: never stored, the key is free again
            $row->delete();

            return $response;
        }
        $ref = $request->attributes->get('idempotency.ref');
        if (is_array($ref)) {
            $row->update(['response_status' => $status, 'response_body' => ['replay' => $ref]]);

            return $response;
        }
        if ($required) {
            $row->delete(); // never store a body silently (it could hold personal data)
            report(new \LogicException('Idempotent:required route did not set request attribute idempotency.ref: '.$request->path()));

            return new JsonResponse(['code' => 'server_error', 'message' => 'Ichki xatolik. Keyinroq urinib ko\'ring.', 'field' => null], 500);
        }
        $row->update(['response_status' => $status, 'response_body' => $response->getData(true)]);

        return $response;
    }

    private function replay(Request $request, IdempotencyKey $row): JsonResponse
    {
        $body = $row->response_body;
        if (is_array($body) && isset($body['replay']) && is_array($body['replay'])) {
            $response = $this->resolver->replay($request, $body['replay']);
            $response->setStatusCode($row->response_status); // replay keeps the original status
        } else {
            $response = new JsonResponse($body, $row->response_status);
        }

        return $response->header('Idempotent-Replayed', 'true');
    }

    private function fingerprint(Request $request): string
    {
        $base = $request->method().'|'.$request->path().'|'.$this->canonical(array_map(fn ($v) => is_object($v) && method_exists($v, 'getRouteKey') ? $v->getRouteKey() : $v, $request->route()?->parametersWithoutNulls() ?? []));
        if (str_starts_with(strtolower((string) $request->header('Content-Type', '')), 'multipart/') || $request->allFiles()) {
            $files = [];
            foreach ($this->flattenFiles($request->allFiles()) as $name => $file) {
                $files[$name] = ($file->getRealPath() ? hash_file('sha256', $file->getRealPath()) : '').':'.$file->getSize();
            }

            return hash('sha256', $base.'|mp|'.$this->canonical($request->except(array_keys($request->allFiles()))).'|'.$this->canonical($files));
        }
        if ($request->isJson()) {
            return hash('sha256', $base.'|json|'.$this->canonical($request->json()->all()));
        }

        return hash('sha256', $base.'|raw|'.$request->getContent());
    }

    /** @return array<string,\Illuminate\Http\UploadedFile> */
    private function flattenFiles(array $files, string $prefix = ''): array
    {
        $out = [];
        foreach ($files as $k => $v) {
            $name = $prefix === '' ? (string) $k : $prefix.'.'.$k;
            if (is_array($v)) {
                $out += $this->flattenFiles($v, $name);
            } else {
                $out[$name] = $v;
            }
        }

        return $out;
    }

    /** Key-order independent JSON. */
    private function canonical(mixed $v): string
    {
        $sort = function ($x) use (&$sort) {
            if (! is_array($x)) {
                return $x;
            }
            $x = array_map($sort, $x);
            if (! array_is_list($x)) {
                ksort($x);
            }

            return $x;
        };

        return (string) json_encode($sort($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function errorBody(ProfileApiException $e): array
    {
        return ['code' => $e->errorCode, 'message' => $e->getMessage(), 'field' => $e->field] + $e->extra;
    }
}
