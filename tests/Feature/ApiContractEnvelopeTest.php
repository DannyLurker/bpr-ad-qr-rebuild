<?php

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AssignRequestId;
use App\Http\Responses\ApiExceptionRenderer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withHeader;
use function Pest\Laravel\withHeaders;

// covers: AC-1
test('openapi specification defines OpenAPI 3.1.0 envelopes and matches ApiErrorCode enum cases', function () {
    /** @var array<string, mixed> $spec */
    $spec = Yaml::parseFile(base_path('openapi/openapi.yaml'));

    expect($spec['openapi'] ?? null)->toBe('3.1.0');

    /** @var array<string, array<string, mixed>> $schemas */
    $schemas = $spec['components']['schemas'] ?? [];

    expect($schemas)->toHaveKeys([
        'ApiSuccessEnvelope',
        'ApiErrorEnvelope',
        'PaginationMeta',
        'ApiErrorObject',
        'ApiErrorCode',
        'ContractPingData',
    ]);

    expect($schemas['ApiSuccessEnvelope']['properties']['message']['type'] ?? null)
        ->toBe(['string', 'null']);
    expect($schemas['ApiErrorObject']['properties']['details']['type'] ?? null)
        ->toBe(['object', 'null']);
    expect($schemas['PaginationMeta']['required'] ?? null)
        ->toBe(['current_page', 'per_page', 'total', 'last_page']);

    $yamlErrorCodes = $schemas['ApiErrorCode']['enum'] ?? [];
    $phpErrorCodes = array_map(static fn (ApiErrorCode $code): string => $code->value, ApiErrorCode::cases());

    expect($yamlErrorCodes)->toBe($phpErrorCodes);
    expect($spec['paths']['/bff/contract-ping']['get']['responses'] ?? [])
        ->toHaveKeys(['200', '401', '403', '405', '429']);
});

// covers: AC-2, AC-5
test('apiSuccess, apiCreated, and apiPaginated emit uniform envelopes without caller meta override', function () {
    Route::middleware('web')->get('/bff/_test/success', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function __invoke(): JsonResponse
            {
                return $this->apiSuccess(
                    data: ['ping' => 'pong'],
                    meta: ['request_id' => 'should-not-override'],
                );
            }
        };

        return $controller();
    });

    Route::middleware('web')->post('/bff/_test/created', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function __invoke(): JsonResponse
            {
                return $this->apiCreated(
                    data: ['id' => 99],
                    message: 'Data berhasil dibuat.',
                );
            }
        };

        return $controller();
    });

    Route::middleware('web')->get('/bff/_test/paginated', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function __invoke(): JsonResponse
            {
                $paginator = new LengthAwarePaginator(
                    items: [['id' => 1, 'name' => 'Alpha'], ['id' => 2, 'name' => 'Beta']],
                    total: 15,
                    perPage: 2,
                    currentPage: 3,
                );

                return $this->apiPaginated(
                    paginator: $paginator,
                    transformer: static fn (array $item): array => ['code' => $item['id']],
                    message: 'Daftar berhasil dimuat.',
                    meta: [
                        'request_id' => 'forged-id',
                        'pagination' => ['total' => 999],
                        'filter' => 'active',
                    ],
                );
            }
        };

        return $controller();
    });

    $successResponse = withHeader('X-Request-Id', 'req-success-001')
        ->getJson('/bff/_test/success');

    $successResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'req-success-001')
        ->assertExactJson([
            'success' => true,
            'message' => null,
            'data' => ['ping' => 'pong'],
            'meta' => [
                'request_id' => 'req-success-001',
            ],
        ]);

    $createdResponse = withHeader('X-Request-Id', 'req-created-001')
        ->postJson('/bff/_test/created');

    $createdResponse
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson([
            'success' => true,
            'message' => 'Data berhasil dibuat.',
            'data' => ['id' => 99],
            'meta' => [
                'request_id' => 'req-created-001',
            ],
        ]);

    $paginatedResponse = withHeader('X-Request-Id', 'req-page-0001')
        ->getJson('/bff/_test/paginated');

    $paginatedResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson([
            'success' => true,
            'message' => 'Daftar berhasil dimuat.',
            'data' => [
                ['code' => 1],
                ['code' => 2],
            ],
            'meta' => [
                'filter' => 'active',
                'pagination' => [
                    'current_page' => 3,
                    'per_page' => 2,
                    'total' => 15,
                    'last_page' => 8,
                ],
                'request_id' => 'req-page-0001',
            ],
        ]);
});

// covers: AC-3, AC-5
test('all mapped ApiErrorCode HTTP exceptions normalize cleanly into ApiErrorEnvelope', function (ApiErrorCode $errorCode) {
    Route::middleware('web')->get('/bff/_test/http-error/{status}', static function (int $status): never {
        throw new HttpException($status, 'Internal upstream detail');
    });

    config()->set('app.debug', false);

    $response = withHeader('X-Request-Id', 'err-matrix-0001')
        ->get('/bff/_test/http-error/'.$errorCode->defaultStatus());

    $response
        ->assertStatus($errorCode->defaultStatus())
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'err-matrix-0001');

    /** @var array{success: bool, message: string, error: array{code: string, details: mixed}, meta: array{request_id: string}} $payload */
    $payload = $response->json();

    expect($payload['success'])->toBeFalse();
    expect($payload['error']['code'])->toBe($errorCode->value);
    expect($payload['error']['details'])->toBeNull();
    expect($payload['meta']['request_id'])->toBe('err-matrix-0001');

    if (in_array($errorCode->defaultStatus(), [409, 423, 502, 503], true)) {
        expect($payload['message'])->toBe('Internal upstream detail');
    } else {
        expect($payload['message'])->toBe($errorCode->defaultMessage());
    }
})->with(
    // Two codes can share a default status (409 Conflict and KIOSK_SESSION_EXPIRED),
    // so the HTTP status matrix keeps the first enum case per status.
    collect(ApiErrorCode::cases())
        ->unique(static fn (ApiErrorCode $code): int => $code->defaultStatus())
        ->values()
        ->all(),
);

// covers: AC-3
test('Laravel prepared exceptions preserve validation statuses, merge headers, and redact production debug details', function () {
    Route::middleware('web')->get('/bff/_test/model-not-found', static function (): never {
        throw (new ModelNotFoundException)->setModel(User::class, [1]);
    });

    Route::middleware('web')->get('/bff/_test/unauthorized', static function (): never {
        throw new AuthorizationException('Raw policy reason');
    });

    Route::middleware('web')->post('/bff/_test/validate-422', static function (): never {
        throw ValidationException::withMessages(['email' => ['Email wajib diisi.']]);
    });

    Route::middleware('web')->post('/bff/_test/validate-429', static function (): never {
        throw ValidationException::withMessages(['email' => ['Terlalu banyak percobaan masuk.']])->status(429);
    });

    Route::middleware('web')->get('/bff/_test/throttled-header', static function (): never {
        throw new HttpException(429, 'Slow down', null, [
            'Retry-After' => '45',
            'X-RateLimit-Remaining' => '0',
        ]);
    });

    Route::middleware('web')->get('/bff/_test/unhandled', static function (): never {
        throw new RuntimeException('Sensitive database secret');
    });

    config()->set('app.debug', false);

    get('/bff/_test/model-not-found')
        ->assertNotFound()
        ->assertJsonPath('error.code', ApiErrorCode::NotFound->value)
        ->assertJsonPath('message', ApiErrorCode::NotFound->defaultMessage())
        ->assertJsonPath('error.details', null);

    get('/bff/_test/unauthorized')
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value)
        ->assertJsonPath('message', ApiErrorCode::Forbidden->defaultMessage());

    postJson('/bff/_test/validate-422')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
        ->assertJsonPath('message', ApiErrorCode::ValidationError->defaultMessage())
        ->assertJsonPath('error.details.email.0', 'Email wajib diisi.');

    postJson('/bff/_test/validate-429')
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', ApiErrorCode::RateLimited->value)
        ->assertJsonPath('message', ApiErrorCode::RateLimited->defaultMessage())
        ->assertJsonPath('error.details.email.0', 'Terlalu banyak percobaan masuk.');

    get('/bff/_test/throttled-header')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '45')
        ->assertHeader('X-RateLimit-Remaining', '0');

    $prod500 = get('/bff/_test/unhandled');
    $prod500
        ->assertInternalServerError()
        ->assertJsonPath('error.code', ApiErrorCode::InternalError->value)
        ->assertJsonPath('message', ApiErrorCode::InternalError->defaultMessage())
        ->assertJsonPath('error.details', null);

    config()->set('app.debug', true);

    $debug500 = get('/bff/_test/unhandled');
    $debug500->assertInternalServerError();

    /** @var array{error: array{details: array{exception: string, message: string, file: string, line: int, trace: array<int, array<string, mixed>>}}} $debugPayload */
    $debugPayload = $debug500->json();

    expect($debugPayload['error']['details']['exception'])->toBe(RuntimeException::class);
    expect($debugPayload['error']['details']['message'])->toBe('Sensitive database secret');
    expect($debugPayload['error']['details']['trace'])->not->toBeEmpty();
    expect($debugPayload['error']['details']['trace'][0])->not->toHaveKey('args');

    $httpResponseException = new HttpResponseException(response('plain', 200));
    expect(ApiExceptionRenderer::render($httpResponseException, Request::create('/bff/_test/pass', 'GET')))
        ->toBeNull();
});

// covers: AC-4
test('Inertia requests bypass BFF exception wrapping', function () {
    $inertiaBffResponse = withHeaders([
        'X-Inertia' => 'true',
        'Accept' => 'application/json',
    ])->get(route('bff.contract-ping'));

    $inertiaBffResponse->assertRedirect(route('login'));

    $user = User::factory()->create();

    $inertiaLoginFail = withHeader('X-Inertia', 'true')
        ->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

    $inertiaLoginFail->assertRedirect();
    $inertiaLoginFail->assertSessionHasErrors('email');
});

// covers: AC-5
test('AssignRequestId validates incoming X-Request-Id headers and correlates 500 error logs', function (string $incomingHeader, bool $shouldReuse) {
    $user = User::factory()->create();
    actingAs($user);

    $response = withHeader('X-Request-Id', $incomingHeader)
        ->getJson(route('bff.contract-ping'));

    $response->assertOk();
    $responseRequestId = (string) $response->headers->get(AssignRequestId::HEADER_NAME);

    if ($shouldReuse) {
        expect($responseRequestId)->toBe($incomingHeader);
        expect($response->json('meta.request_id'))->toBe($incomingHeader);
    } else {
        expect($responseRequestId)->not->toBe($incomingHeader);
        expect(Str::isUuid($responseRequestId))->toBeTrue();
        expect($response->json('meta.request_id'))->toBe($responseRequestId);
    }
})->with([
    'valid identifier is reused' => ['kiosk_client-01.ping', true],
    'short identifier is rejected' => ['short1', false],
    'whitespace and special characters are rejected' => ['bad header value!', false],
    'newline header injection is rejected' => ["valid_req1\nX-Injected: 1", false],
    'seven character boundary is rejected' => ['1234567', false],
    'eight character minimum boundary is reused' => ['12345678', true],
    'sixty four character maximum boundary is reused' => [str_repeat('a', 64), true],
    'overlong identifier is rejected' => [str_repeat('a', 65), false],
]);

// covers: AC-5
test('logged exceptions share the correlated request_id context with the HTTP error response', function () {
    Route::middleware('web')->get('/bff/_test/logged-boom', static function (): never {
        throw new RuntimeException('Correlated log failure');
    });

    /** @var array<int, array<string, mixed>> $capturedContexts */
    $capturedContexts = [];

    Log::listen(static function (MessageLogged $event) use (&$capturedContexts): void {
        if (str_contains($event->message, 'Correlated log failure')) {
            $capturedContexts[] = $event->context;
        }
    });

    $response = withHeader('X-Request-Id', 'corr-log-98765432')
        ->get('/bff/_test/logged-boom');

    $response
        ->assertInternalServerError()
        ->assertHeader('X-Request-Id', 'corr-log-98765432')
        ->assertJsonPath('meta.request_id', 'corr-log-98765432');

    expect($capturedContexts)->not->toBeEmpty();
    expect($capturedContexts[0]['request_id'] ?? null)->toBe('corr-log-98765432');
});

// covers: AC-7
test('GET /bff/contract-ping requires authentication, enforces 405 and 429, and returns WIB payload when authenticated', function () {
    getJson(route('bff.contract-ping'))
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value)
        ->assertJsonPath('message', ApiErrorCode::Unauthenticated->defaultMessage());

    $user = User::factory()->create();
    actingAs($user);

    travelTo(now('Asia/Jakarta')->setDate(2026, 12, 4)->setTime(9, 30, 0));

    $okResponse = withHeader('X-Request-Id', 'contract-ping-001')
        ->getJson(route('bff.contract-ping'));

    $okResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'contract-ping-001')
        ->assertExactJson([
            'success' => true,
            'message' => 'Layanan BFF aktif.',
            'data' => [
                'status' => 'ok',
                'timezone' => 'Asia/Jakarta',
                'request_id' => 'contract-ping-001',
                'timestamp' => '2026-12-04T09:30:00+07:00',
            ],
            'meta' => [
                'request_id' => 'contract-ping-001',
            ],
        ]);

    $methodNotAllowed = postJson(route('bff.contract-ping'));
    $methodNotAllowed
        ->assertMethodNotAllowed()
        ->assertJsonPath('error.code', ApiErrorCode::MethodNotAllowed->value);
    expect((string) $methodNotAllowed->headers->get('Allow'))->toContain('GET');

    for ($attempt = 1; $attempt < 60; $attempt++) {
        getJson(route('bff.contract-ping'))->assertOk();
    }

    $rateLimited = getJson(route('bff.contract-ping'));
    $rateLimited
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonPath('error.code', ApiErrorCode::RateLimited->value)
        ->assertJsonPath('message', ApiErrorCode::RateLimited->defaultMessage());
});

// covers: AC-2, AC-5
test('apiError and empty apiPaginated emit uniform envelopes and protect meta.request_id', function () {
    Route::middleware('web')->get('/bff/_test/api-error', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function respond(): JsonResponse
            {
                return $this->apiError(
                    code: ApiErrorCode::Conflict,
                    message: 'Transaksi sedang diproses.',
                    status: 409,
                    details: ['field' => ['Konflik']],
                    meta: ['request_id' => 'forged-id', 'trace_code' => 'C01'],
                    headers: ['X-Custom-Error' => 'yes'],
                );
            }
        };

        return $controller->respond();
    });

    Route::middleware('web')->get('/bff/_test/api-error-empty-details', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function respond(): JsonResponse
            {
                return $this->apiError(
                    code: ApiErrorCode::BadRequest,
                    details: [],
                );
            }
        };

        return $controller->respond();
    });

    Route::middleware('web')->get('/bff/_test/api-error-list-details', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function respond(): JsonResponse
            {
                return $this->apiError(
                    code: ApiErrorCode::BadRequest,
                    details: ['first issue', 'second issue'],
                );
            }
        };

        return $controller->respond();
    });

    Route::middleware('web')->get('/bff/_test/empty-page', static function (): JsonResponse {
        $controller = new class extends Controller
        {
            public function respond(): JsonResponse
            {
                return $this->apiPaginated(
                    paginator: new LengthAwarePaginator([], 0, 15, 1),
                );
            }
        };

        return $controller->respond();
    });

    withHeader('X-Request-Id', 'err-helper-0001')
        ->getJson('/bff/_test/api-error')
        ->assertConflict()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'err-helper-0001')
        ->assertHeader('X-Custom-Error', 'yes')
        ->assertExactJson([
            'success' => false,
            'message' => 'Transaksi sedang diproses.',
            'error' => [
                'code' => ApiErrorCode::Conflict->value,
                'details' => ['field' => ['Konflik']],
            ],
            'meta' => [
                'trace_code' => 'C01',
                'request_id' => 'err-helper-0001',
            ],
        ]);

    withHeader('X-Request-Id', 'empty-page-0001')
        ->getJson('/bff/_test/empty-page')
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'message' => null,
            'data' => [],
            'meta' => [
                'pagination' => [
                    'current_page' => 1,
                    'per_page' => 15,
                    'total' => 0,
                    'last_page' => 1,
                ],
                'request_id' => 'empty-page-0001',
            ],
        ]);

    getJson('/bff/_test/api-error-empty-details')
        ->assertBadRequest()
        ->assertJsonPath('error.details', null);

    getJson('/bff/_test/api-error-list-details')
        ->assertBadRequest()
        ->assertJsonPath('error.details', ['errors' => ['first issue', 'second issue']]);
});

// covers: AC-3, AC-4
test('ApiExceptionRenderer falls back on blank custom messages, maps unmapped HTTP codes, and leaves non-BFF routes untouched', function () {
    Route::middleware('web')->get('/bff/_test/blank-custom/{status}', static function (int $status): never {
        throw new HttpException($status, '   ');
    });

    Route::middleware('web')->get('/bff/_test/unmapped/{status}', static function (int $status): never {
        throw new HttpException($status, 'Custom non-mapped', null, ['X-Upstream-Info' => ['alpha', 'beta']]);
    });

    config()->set('app.debug', false);

    foreach ([409 => ApiErrorCode::Conflict, 423 => ApiErrorCode::Locked, 502 => ApiErrorCode::BadGateway, 503 => ApiErrorCode::ServiceUnavailable] as $status => $expectedCode) {
        getJson('/bff/_test/blank-custom/'.$status)
            ->assertStatus($status)
            ->assertJsonPath('error.code', $expectedCode->value)
            ->assertJsonPath('message', $expectedCode->defaultMessage());
    }

    $unmappedClient = getJson('/bff/_test/unmapped/418');
    $unmappedClient
        ->assertStatus(418)
        ->assertJsonPath('error.code', ApiErrorCode::BadRequest->value)
        ->assertJsonPath('message', ApiErrorCode::BadRequest->defaultMessage());
    expect($unmappedClient->headers->all('x-upstream-info'))->toBe(['alpha', 'beta']);

    getJson('/bff/_test/unmapped/599')
        ->assertStatus(599)
        ->assertJsonPath('error.code', ApiErrorCode::InternalError->value)
        ->assertJsonPath('message', ApiErrorCode::InternalError->defaultMessage())
        ->assertJsonPath('error.details', null);

    $nonBffNotFound = getJson('/route-outside-bff-that-does-not-exist');
    $nonBffNotFound->assertNotFound();
    expect($nonBffNotFound->json())->not->toHaveKey('error.code');
});

// covers: AC-3, AC-5
test('unrouted BFF 404, omitted X-Request-Id, HTTP HttpResponseException, and maintenance 503 behave cleanly', function () {
    config()->set('app.debug', false);

    $unrouted = get('/bff/completely-unrouted-endpoint');
    $unrouted
        ->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private');
    $unroutedRequestId = (string) $unrouted->headers->get(AssignRequestId::HEADER_NAME);
    expect(Str::isUuid($unroutedRequestId))->toBeTrue();
    expect($unrouted->json('error.code'))->toBe(ApiErrorCode::NotFound->value);
    expect($unrouted->json('meta.request_id'))->toBe($unroutedRequestId);

    Route::middleware('web')->get('/bff/_test/http-response-exception', static function (): never {
        throw new HttpResponseException(response('passthrough-ok', 202, ['X-Passthrough' => 'yes']));
    });

    get('/bff/_test/http-response-exception')
        ->assertStatus(202)
        ->assertHeader('X-Passthrough', 'yes')
        ->assertSeeText('passthrough-ok');

    $user = User::factory()->create();
    actingAs($user);

    $omittedHeaderResponse = getJson(route('bff.contract-ping'));
    $omittedHeaderResponse->assertOk();
    $generatedUuid = (string) $omittedHeaderResponse->headers->get(AssignRequestId::HEADER_NAME);
    expect(Str::isUuid($generatedUuid))->toBeTrue();
    expect($omittedHeaderResponse->json('data.request_id'))->toBe($generatedUuid);
    expect($omittedHeaderResponse->json('meta.request_id'))->toBe($generatedUuid);

    Route::middleware('web')->get('/bff/_test/framework-503', static function (): never {
        throw new HttpException(503, 'Service Unavailable');
    });

    getJson('/bff/_test/framework-503')
        ->assertServiceUnavailable()
        ->assertJsonPath('error.code', ApiErrorCode::ServiceUnavailable->value)
        ->assertJsonPath('message', ApiErrorCode::ServiceUnavailable->defaultMessage());

    artisan('down');

    try {
        getJson(route('bff.contract-ping'))
            ->assertServiceUnavailable()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('error.code', ApiErrorCode::ServiceUnavailable->value)
            ->assertJsonPath('message', ApiErrorCode::ServiceUnavailable->defaultMessage());
    } finally {
        artisan('up');
    }
});
