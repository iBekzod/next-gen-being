<?php

namespace Tests\Feature\ProfileM2;

use App\Domain\Profile\Http\Middleware\BlockPendingDeletion;
use App\Domain\Profile\Http\Middleware\EnsureProfileToken;
use App\Domain\Profile\Http\Middleware\Idempotent;
use App\Domain\Profile\Http\Middleware\ProfileApiGate;
use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\Replayable;
use App\Domain\Profile\Support\ReplayResolver;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

/** M2 extension of the Idempotent middleware (plan 3.0): required mode, multipart fingerprint, transient errors, ref replay. */
class IdempotentM2Test extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    public static int $hits = 0;
    public static ?\Closure $action = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
        self::$hits = 0;
        self::$action = null;

        app(ReplayResolver::class)->register('test_echo', new class implements Replayable {
            public function replay(Request $request, array $ref): JsonResponse
            {
                return response()->json(['data' => ['echo' => $ref['n'], 'fresh' => true]], 201);
            }
        });

        Route::domain(config('profile.domain'))->prefix('api/v1')
            ->middleware([ProfileApiGate::class, 'auth:sanctum', EnsureProfileToken::class, BlockPendingDeletion::class, Idempotent::class.':required,90'])
            ->group(function () {
                Route::post('/_t/req', function (Request $r) {
                    self::$hits++;
                    $f = self::$action;

                    if (! $f) {
                        $r->attributes->set('idempotency.ref', ['type' => 'test_echo', 'n' => 0]);
                    }

                    return $f ? $f($r) : response()->json(['data' => ['ok' => true]]);
                });
            });
    }

    private function mp(array $h, array $fields, $file)
    {
        $this->app['auth']->forgetGuards();
        $server = ['CONTENT_TYPE' => 'multipart/form-data; boundary=x', 'HTTP_ACCEPT' => 'application/json', 'HTTP_HOST' => $this->host];
        foreach ($h as $k => $v) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return $this->call('POST', 'https://'.$this->host.'/api/v1/_t/req', $fields, [], ['file' => $file], $server);
    }

    private function h(User $u, string $key = 'k-1'): array
    {
        return $this->bearer($u) + ['Idempotency-Key' => $key];
    }

    public function test_required_mode_rejects_a_missing_key_with_400_before_claiming_anything(): void
    {
        $u = User::factory()->create();
        $this->api('POST', '/_t/req', [], $this->bearer($u))->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
        $this->assertSame(0, self::$hits);
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_optional_mode_on_m1_routes_still_works_without_a_key(): void
    {
        $u = User::factory()->create();
        $this->api('POST', '/profiles', ['slug' => 'opt-mode-ok'], $this->bearer($u))->assertStatus(201);
    }

    public function test_malformed_key_is_422_invalid_idempotency_key(): void
    {
        $u = User::factory()->create();
        $this->api('POST', '/_t/req', [], $this->bearer($u) + ['Idempotency-Key' => 'bad key!'])->assertStatus(422)->assertJsonPath('code', 'invalid_idempotency_key');
    }

    public function test_json_fingerprint_ignores_key_order_but_includes_base_version(): void
    {
        self::$action = function (Request $r) {
            $r->attributes->set('idempotency.ref', ['type' => 'test_echo', 'n' => 1]);

            return response()->json(['data' => ['secret' => 'x']], 201);
        };
        $u = User::factory()->create();
        $h = $this->h($u);
        $this->api('POST', '/_t/req', ['text' => 'hi', 'base_version' => 3], $h)->assertStatus(201);
        $this->api('POST', '/_t/req', ['base_version' => 3, 'text' => 'hi'], $h)->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, self::$hits);
        $this->api('POST', '/_t/req', ['text' => 'hi', 'base_version' => 4], $h)->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reuse');
    }

    public function test_multipart_two_different_files_do_not_share_a_fingerprint(): void
    {
        self::$action = function (Request $r) {
            $r->attributes->set('idempotency.ref', ['type' => 'test_echo', 'n' => 2]);

            return response()->json(['data' => []], 202);
        };
        $u = User::factory()->create();
        $h = $this->h($u);
        $fileA = \Illuminate\Http\UploadedFile::fake()->createWithContent('cv.txt', 'AAAA');
        $fileB = \Illuminate\Http\UploadedFile::fake()->createWithContent('cv.txt', 'BBBB');
        $this->mp($h, ['consent' => '1'], $fileA)->assertStatus(202);
        $this->mp($h, ['consent' => '1'], $fileB)
            ->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reuse');
        // the very same file is a replay
        $same = \Illuminate\Http\UploadedFile::fake()->createWithContent('cv.txt', 'AAAA');
        $this->mp($h, ['consent' => '1'], $same)
            ->assertStatus(202)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, self::$hits);
    }

    public function test_transient_errors_free_the_key_so_the_client_can_retry_with_it(): void
    {
        $u = User::factory()->create();
        $h = $this->h($u);
        foreach ([['chat_busy', 409], ['version_conflict', 409], ['quota_exceeded', 429], ['daily_limit', 429], ['ai_bad_output', 502], ['ai_budget', 503], ['ai_timeout', 504], ['rate_limited', 429]] as [$code, $status]) {
            $before = self::$hits;
            self::$action = fn () => throw ProfileApiException::make($code, 'x', $status);
            $this->api('POST', '/_t/req', [], $h)->assertStatus($status)->assertJsonPath('code', $code);
            $this->assertSame(0, IdempotencyKey::count(), "$code must not stay stored");
            self::$action = null;
            $this->api('POST', '/_t/req', [], $h)->assertOk();
            $this->assertNull(self::$hits === $before + 2 ? null : 'reran');
            IdempotencyKey::query()->delete();
        }
    }

    public function test_deterministic_business_errors_are_stored_and_replayed(): void
    {
        $u = User::factory()->create();
        $h = $this->h($u);
        self::$action = fn () => throw ProfileApiException::make('consent_required', 'Rozilik kerak', 422);
        $this->api('POST', '/_t/req', [], $h)->assertStatus(422)->assertJsonPath('code', 'consent_required');
        self::$action = null; // would succeed now, but the stored answer wins
        $this->api('POST', '/_t/req', [], $h)->assertStatus(422)->assertJsonPath('code', 'consent_required')->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, self::$hits);
    }

    public function test_validation_and_other_throwables_are_not_stored(): void
    {
        $u = User::factory()->create();
        $h = $this->h($u);
        self::$action = fn () => throw ValidationException::withMessages(['text' => 'bad']);
        $this->api('POST', '/_t/req', [], $h)->assertStatus(422);
        $this->assertSame(0, IdempotencyKey::count());
        self::$action = fn () => throw new \RuntimeException('boom');
        $this->api('POST', '/_t/req', [], $h)->assertStatus(500);
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_success_stores_only_the_replay_ref_never_the_body(): void
    {
        self::$action = function (Request $r) {
            $r->attributes->set('idempotency.ref', ['type' => 'test_echo', 'n' => 7]);

            return response()->json(['data' => ['profile' => ['name' => 'PRIVATE PERSON']]], 201);
        };
        $u = User::factory()->create();
        $h = $this->h($u);
        $this->api('POST', '/_t/req', [], $h)->assertStatus(201)->assertJsonPath('data.profile.name', 'PRIVATE PERSON');
        $row = IdempotencyKey::firstOrFail();
        $this->assertEquals(['replay' => ['type' => 'test_echo', 'n' => 7]], $row->response_body);
        $this->assertStringNotContainsString('PRIVATE PERSON', json_encode($row->response_body));

        $r = $this->api('POST', '/_t/req', [], $h)->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');
        $r->assertJsonPath('data.echo', 7)->assertJsonPath('data.fresh', true);
        $this->assertSame(1, self::$hits);
    }

    public function test_required_route_without_a_ref_is_a_500_and_the_body_is_not_stored(): void
    {
        self::$action = fn () => response()->json(['data' => ['profile' => ['name' => 'LEAK']]], 200);
        $u = User::factory()->create();
        $this->api('POST', '/_t/req', [], $this->h($u))->assertStatus(500);
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_claim_timeout_is_per_endpoint_90_seconds(): void
    {
        $u = User::factory()->create();
        $h = $this->h($u);
        $fp = null;
        self::$action = function () use (&$fp) {
            $fp = IdempotencyKey::firstOrFail()->fingerprint;
            throw new \RuntimeException('die mid-flight');
        };
        $this->api('POST', '/_t/req', [], $h)->assertStatus(500);
        IdempotencyKey::insert(['user_id' => $u->id, 'key' => 'k-1', 'fingerprint' => $fp, 'expires_at' => now()->addDay(), 'created_at' => now()->subSeconds(80)]);
        $this->api('POST', '/_t/req', [], $h)->assertStatus(409)->assertJsonPath('code', 'request_in_progress')->assertHeader('Retry-After', '2');
        IdempotencyKey::query()->update(['created_at' => now()->subSeconds(100)]);
        self::$action = function (Request $r) {
            $r->attributes->set('idempotency.ref', ['type' => 'test_echo', 'n' => 1]);

            return response()->json(['data' => []]);
        };
        $this->api('POST', '/_t/req', [], $h)->assertOk();
    }
}
