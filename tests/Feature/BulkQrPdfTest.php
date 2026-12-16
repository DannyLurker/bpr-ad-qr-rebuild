<?php

use App\Enums\ApiErrorCode;
use App\Models\ActivityLog;
use App\Models\TokenCif;
use App\Models\User;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\mock;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

function bulkPdfText(string $pdf): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

    $text = '';

    foreach ($streams[1] as $stream) {
        $decoded = @gzuncompress($stream);

        if ($decoded === false || ! str_contains($decoded, 'BT') || ! str_contains($decoded, 'ET')) {
            continue;
        }

        $text .= str_replace("\0", '', $decoded);
    }

    return $text;
}

function bulkPdfPageCount(string $pdf): int
{
    preg_match_all('/\/Count\s+(\d+)\b/', $pdf, $matches);

    $counts = array_map('intval', $matches[1] ?? []);

    return $counts === [] ? 0 : max($counts);
}

// covers: AC-5, AC-7
test('bulk pdf route carries staff guards and rejects guests and lobby devices', function () {
    $route = Route::getRoutes()->getByName('bff.qr-tokens.bulk.pdf');

    expect($route?->methods())->toContain('POST')
        ->and($route?->uri())->toBe('bff/qr-tokens/bulk/pdf')
        ->and($route?->gatherMiddleware())->toContain(
            'auth',
            'active',
            'password.changed',
            'role:super_admin,admin,lobby_device',
            'lobby.lock',
            'throttle:60,1',
            'role:super_admin,admin',
        );

    postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001']])
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    actingAsLobbyDevice();

    postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001']])
        ->assertForbidden()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    expect(TokenCif::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-5, AC-6, AC-8
test('bulk pdf mints missing tokens, reuses stored tokens, and writes ordered audits without leaking identifiers', function () {
    mock(MasterDataClientInterface::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('findByCif');
        $mock->shouldNotReceive('findByAccountNumber');
    });

    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    $existing = TokenCif::factory()->create(['customer_cif' => '000002']);

    $response = actingAs($admin)->postJson(
        route('bff.qr-tokens.bulk.pdf'),
        ['cifs' => ['000001', '000002']],
    );

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->headers->get('Content-Disposition'))
        ->toMatch('/^attachment; filename="?lembar-qr-nasabah-massal-\d{8}-\d{6}\.pdf"?$/');

    $pdf = $response->streamedContent();
    $text = bulkPdfText($pdf);

    expect($pdf)->toStartWith('%PDF-')
        ->and(bulkPdfPageCount($pdf))->toBe(1)
        ->and($pdf)->toContain('/MediaBox [0.000 0.000 595.280 841.890]')
        ->and($text)->toContain('000001')
        ->and($text)->toContain('000002')
        ->and($text)->not->toContain($existing->code);

    expect(TokenCif::query()->count())->toBe(2)
        ->and(TokenCif::query()->where('customer_cif', '000001')->exists())->toBeTrue();

    $createdLogs = ActivityLog::query()->where('action', 'qr_token.created')->get();

    expect($createdLogs)->toHaveCount(1)
        ->and($createdLogs->sole()->target_type)->toBe('customer')
        ->and($createdLogs->sole()->target_id)->toBe('000001');

    $downloadLog = ActivityLog::query()->where('action', 'qr_token.bulk_pdf_downloaded')->sole();

    expect($downloadLog->target_type)->toBe('qr_batch')
        ->and($downloadLog->target_id)->toBeNull()
        ->and($downloadLog->actor_user_id)->toBe($admin->id)
        ->and($downloadLog->metadata)->toHaveKeys([
            'request_id',
            'total_count',
            'created_count',
            'reused_count',
            'description',
        ])
        ->and($downloadLog->metadata)->not->toHaveKeys(['cifs', 'file_name', 'code'])
        ->and($downloadLog->metadata['total_count'])->toBe(2)
        ->and($downloadLog->metadata['created_count'])->toBe(1)
        ->and($downloadLog->metadata['reused_count'])->toBe(1)
        ->and($downloadLog->metadata['description'])->toBe('Mengunduh lembar QR nasabah massal.');

    $minted = TokenCif::query()->where('customer_cif', '000001')->sole();
    expect($downloadLog->metadata)->not->toContain($minted->code)
        ->and($createdLogs->sole()->metadata)->not->toContain($minted->code)
        ->and($text)->not->toContain($minted->code)
        ->and($pdf)->not->toContain($minted->code)
        ->and($pdf)->not->toContain($existing->code)
        ->and($createdLogs->sole()->id)->toBeLessThan($downloadLog->id);

    $downloadKeys = array_keys($downloadLog->metadata);
    sort($downloadKeys);

    expect($downloadKeys)->toBe([
        'created_count',
        'description',
        'request_id',
        'reused_count',
        'total_count',
    ]);
});

// covers: AC-6
test('bulk pdf paginates at exactly twelve cards per page for 1, 12, 13, and 200 CIFs', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $singlePdf = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000300']])
        ->assertOk()
        ->streamedContent();

    expect(bulkPdfPageCount($singlePdf))->toBe(1)
        ->and(bulkPdfText($singlePdf))->toContain('000300');

    $twelve = [];

    for ($i = 300; $i < 312; $i++) {
        $twelve[] = sprintf('%06d', $i);
    }

    $twelvePdf = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => $twelve])
        ->assertOk()
        ->streamedContent();

    expect(bulkPdfPageCount($twelvePdf))->toBe(1);

    $thirteen = [];

    for ($i = 100; $i < 113; $i++) {
        $thirteen[] = sprintf('%06d', $i);
    }

    $thirteenPdf = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => $thirteen])
        ->assertOk()
        ->streamedContent();

    expect(bulkPdfPageCount($thirteenPdf))->toBe(2)
        ->and(bulkPdfText($thirteenPdf))->toContain('000100');

    $twoHundred = [];

    for ($i = 0; $i < 200; $i++) {
        $twoHundred[] = sprintf('%06d', $i);
    }

    $twoHundredPdf = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => $twoHundred])
        ->assertOk()
        ->streamedContent();

    expect(bulkPdfPageCount($twoHundredPdf))->toBe(17);
});

// covers: AC-5, AC-7
test('bulk pdf trims string items and rejects invalid cifs payloads without writes', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['  000007  ']])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(TokenCif::query()->where('customer_cif', '000007')->exists())->toBeTrue();

    $overMax = [];

    for ($i = 0; $i < 201; $i++) {
        $overMax[] = sprintf('%06d', $i);
    }

    foreach (
        [
            [],
            ['cifs' => []],
            ['cifs' => '000001'],
            ['cifs' => ['first' => '000001']],
            ['cifs' => [123456]],
            ['cifs' => [null]],
            ['cifs' => ['12345']],
            ['cifs' => ['1234567']],
            ['cifs' => ['00000A']],
            ['cifs' => ['000001', '000001']],
            ['cifs' => ['000001', ' 000001 ']],
            ['cifs' => $overMax],
        ] as $payload
    ) {
        postJson(route('bff.qr-tokens.bulk.pdf'), $payload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value);
    }

    expect(TokenCif::query()->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'qr_token.bulk_pdf_downloaded')->count())->toBe(1);
});

// covers: AC-5, AC-7
test('bulk pdf fails closed before any insert on a broken APP_URL or a missing logo', function () {
    config([
        'app.debug' => false,
        'app.url' => 'ftp://bpr-ad.local',
    ]);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001']])
        ->assertStatus(500)
        ->assertJsonPath('error.code', ApiErrorCode::InternalError->value);

    expect(TokenCif::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);

    config(['app.url' => 'https://bpr-ad.local']);

    File::shouldReceive('isFile')->once()->andReturnFalse();
    Log::spy();

    $response = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001']]);

    $response->assertStatus(500)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('error.code', ApiErrorCode::InternalError->value);

    expect($response->getContent())
        ->not->toContain('logo')
        ->not->toContain('RuntimeException')
        ->and(TokenCif::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => $message === 'QR sheet logo is missing or unreadable.');
});

// covers: AC-7, AC-8
test('bulk pdf audit failures return 500 without a PDF body', function () {
    config([
        'app.debug' => false,
        'app.url' => 'https://bpr-ad.local',
    ]);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    DB::statement("CREATE TRIGGER fail_bulk_created_audit BEFORE INSERT ON activity_logs WHEN NEW.action = 'qr_token.created' BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");

    try {
        postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001']])
            ->assertStatus(500)
            ->assertJsonPath('error.code', ApiErrorCode::InternalError->value);
    } finally {
        DB::statement('DROP TRIGGER fail_bulk_created_audit');
    }

    expect(TokenCif::query()->count())->toBe(0);

    DB::statement("CREATE TRIGGER fail_bulk_download_audit BEFORE INSERT ON activity_logs WHEN NEW.action = 'qr_token.bulk_pdf_downloaded' BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");

    try {
        $response = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001']]);

        $response->assertStatus(500)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('error.code', ApiErrorCode::InternalError->value);

        expect($response->getContent())->not->toStartWith('%PDF-');
    } finally {
        DB::statement('DROP TRIGGER fail_bulk_download_audit');
    }

    expect(TokenCif::query()->where('customer_cif', '000001')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'qr_token.bulk_pdf_downloaded')->count())->toBe(0);
});

// covers: AC-8
test('validate then bulk pdf writes audits in the fixed order', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('urutan.txt', "000401\n000402\n", 'text/plain'),
    ])->assertOk()
        ->assertJsonPath('data.valid_cifs', ['000401', '000402']);

    $pdfResponse = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000401', '000402']])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($pdfResponse->streamedContent())->not->toContain('urutan.txt');

    $actions = ActivityLog::query()->orderBy('id')->pluck('action')->all();

    expect($actions)->toBe([
        'qr_token.bulk_validated',
        'qr_token.created',
        'qr_token.created',
        'qr_token.bulk_pdf_downloaded',
    ]);
});

// covers: AC-5, AC-7
test('bulk pdf returns pinned Indonesian messages for invalid cifs payloads', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => []])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
        ->assertJsonPath('error.details.cifs.0', 'Kolom cifs wajib diisi.');

    $malformed = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['12345']])
        ->assertUnprocessable();

    expect($malformed->json('error.details'))->toBe([
        'cifs.0' => ['Format kolom cifs.0 tidak valid.'],
    ]);

    $duplicate = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000001', ' 000001 ']])
        ->assertUnprocessable();

    expect($duplicate->json('error.details'))->toBe([
        'cifs.0' => ['Kolom cifs.0 memiliki nilai duplikat.'],
        'cifs.1' => ['Kolom cifs.1 memiliki nilai duplikat.'],
    ]);

    expect(TokenCif::query()->count())->toBe(0);
});

// covers: AC-6
test('bulk pdf filename uses Asia/Jakarta time', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    travelTo(CarbonImmutable::parse('2026-12-15 17:30:00', 'UTC'));

    $response = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000601']])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->headers->get('Content-Disposition'))
        ->toContain('lembar-qr-nasabah-massal-20261216-003000.pdf');
});

// covers: AC-5
test('bulk pdf keeps earlier mints when a later mint fails', function () {
    config([
        'app.debug' => false,
        'app.url' => 'https://bpr-ad.local',
    ]);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    DB::statement("CREATE TRIGGER fail_second_bulk_created_audit BEFORE INSERT ON activity_logs WHEN NEW.action = 'qr_token.created' AND NEW.target_id = '000502' BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");

    try {
        postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => ['000501', '000502']])
            ->assertStatus(500)
            ->assertJsonPath('error.code', ApiErrorCode::InternalError->value);
    } finally {
        DB::statement('DROP TRIGGER fail_second_bulk_created_audit');
    }

    expect(TokenCif::query()->where('customer_cif', '000501')->exists())->toBeTrue()
        ->and(TokenCif::query()->where('customer_cif', '000502')->exists())->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'qr_token.created')->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'qr_token.bulk_pdf_downloaded')->count())->toBe(0);
});

// covers: AC-6
test('bulk pdf prints the fixed bank header on every page', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $thirteen = [];
    for ($i = 700; $i < 713; $i++) {
        $thirteen[] = sprintf('%06d', $i);
    }

    $pdf = postJson(route('bff.qr-tokens.bulk.pdf'), ['cifs' => $thirteen])
        ->assertOk()
        ->streamedContent();

    expect(bulkPdfPageCount($pdf))->toBe(2)
        ->and(substr_count(bulkPdfText($pdf), 'BPR Agra Dhana'))->toBeGreaterThanOrEqual(2);
});
