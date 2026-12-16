<?php

use App\Enums\ApiErrorCode;
use App\Models\ActivityLog;
use App\Models\TokenCif;
use App\Models\User;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

// covers: AC-2, AC-7
test('bulk validate route carries the staff BFF guards and rejects guests and lobby devices', function () {
    $route = Route::getRoutes()->getByName('bff.qr-tokens.bulk.validate');

    expect($route?->methods())->toContain('POST')
        ->and($route?->uri())->toBe('bff/qr-tokens/bulk/validate')
        ->and($route?->gatherMiddleware())->toContain(
            'auth',
            'active',
            'password.changed',
            'role:super_admin,admin,lobby_device',
            'lobby.lock',
            'throttle:60,1',
            'role:super_admin,admin',
        );

    postJson(route('bff.qr-tokens.bulk.validate'))
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    actingAsLobbyDevice();

    postJson(route('bff.qr-tokens.bulk.validate'))
        ->assertForbidden()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    expect(TokenCif::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'qr_token.bulk_validated')->count())->toBe(0);
});

// covers: AC-2, AC-3, AC-4, AC-8
test('bulk validate returns deduplicated valid CIFs, ordered results, and one audit row without writes or master calls', function () {
    mock(MasterDataClientInterface::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('findByCif');
        $mock->shouldNotReceive('findByAccountNumber');
    });

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $content = "\xEF\xBB\xBF"
        ."\r\n"
        ."000001\r\n"
        ."\u{00A0}000002\u{200B}\n"
        ."12345\r"
        ."000001\n"
        ."000003,000004\n";

    $file = UploadedFile::fake()->createWithContent('daftar-cif.txt', $content, 'text/plain');

    post(route('bff.qr-tokens.bulk.validate'), ['file' => $file])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Daftar CIF berhasil divalidasi.')
        ->assertJsonPath('data.file_name', 'daftar-cif.txt')
        ->assertJsonPath('data.total_lines', 5)
        ->assertJsonPath('data.valid_count', 2)
        ->assertJsonPath('data.invalid_count', 2)
        ->assertJsonPath('data.duplicate_count', 1)
        ->assertJsonPath('data.valid_cifs', ['000001', '000002'])
        ->assertJsonPath('data.results', [
            ['line_number' => 4, 'value' => '12345', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 6, 'value' => '000003,000004', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 2, 'value' => '000001', 'status' => 'valid', 'reason' => null],
            ['line_number' => 3, 'value' => '000002', 'status' => 'valid', 'reason' => null],
        ]);

    expect(TokenCif::query()->count())->toBe(0);

    $log = ActivityLog::query()->where('action', 'qr_token.bulk_validated')->sole();

    expect($log->actor_user_id)->toBe($admin->id)
        ->and($log->actor_role_id)->toBe($admin->role_id)
        ->and($log->target_type)->toBe('qr_batch')
        ->and($log->target_id)->toBeNull()
        ->and($log->metadata)->toMatchArray([
            'total_lines' => 5,
            'valid_count' => 2,
            'invalid_count' => 2,
            'duplicate_count' => 1,
            'description' => 'Memvalidasi daftar CIF massal.',
        ])
        ->and($log->metadata)->not->toHaveKeys(['file_name', 'valid_cifs', 'cifs']);

    $metadataKeys = array_keys($log->metadata);
    sort($metadataKeys);

    expect($metadataKeys)->toBe([
        'description',
        'duplicate_count',
        'invalid_count',
        'request_id',
        'total_lines',
        'valid_count',
    ])
        ->and($log->metadata['request_id'] ?? null)->not->toBeEmpty();
});

// covers: AC-4
test('bulk validate with zero valid CIFs still returns 200 with invalid results first', function () {
    $admin = User::factory()->superAdmin()->create();
    actingAs($admin);

    $file = UploadedFile::fake()->createWithContent('daftar.txt', "abc\n123\n", 'text/plain');

    post(route('bff.qr-tokens.bulk.validate'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('data.valid_count', 0)
        ->assertJsonPath('data.valid_cifs', [])
        ->assertJsonPath('data.invalid_count', 2)
        ->assertJsonPath('data.results.0.status', 'invalid');
});

// covers: AC-2, AC-7
test('bulk validate rejects missing, wrong extension, oversized, binary, empty, and blank only files without audit rows', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    post(route('bff.qr-tokens.bulk.validate'), [])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
        ->assertJsonPath('error.details.file.0', 'Berkas daftar CIF wajib dipilih.');

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('daftar.csv', "000001\n", 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Berkas harus berformat .txt.');

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('besar.txt', str_repeat("000001\n", 800_000), 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Ukuran berkas maksimal 5 MB.');

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('biner.txt', "000001\x00\n", 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Berkas harus berupa teks UTF-8 yang valid.');

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('biner.txt', "\xFF\xFE000001\n", 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Berkas harus berupa teks UTF-8 yang valid.');

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('kosong.txt', '', 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Berkas tidak berisi data CIF.');

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('kosong.txt', "\n \n\t\n", 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Berkas tidak berisi data CIF.');

    expect(TokenCif::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'qr_token.bulk_validated')->count())->toBe(0);
});

// covers: AC-3, AC-7
test('bulk validate rejects over 1000 non blank lines and over 200 unique valid CIFs', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('banyak.txt', str_repeat("000001\n", 1001), 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Maksimal 1.000 baris data per unggahan.');

    $overUnique = [];
    for ($i = 0; $i < 201; $i++) {
        $overUnique[] = sprintf('%06d', $i);
    }

    post(route('bff.qr-tokens.bulk.validate'), [
        'file' => UploadedFile::fake()->createWithContent('unik.txt', implode("\n", $overUnique), 'text/plain'),
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.file.0', 'Maksimal 200 CIF unik valid per unggahan.');

    expect(ActivityLog::query()->where('action', 'qr_token.bulk_validated')->count())->toBe(0);
});

// covers: AC-4
test('bulk validate sanitizes the returned file name to a capped plain basename', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $longName = '..\\..\\'.str_repeat('a', 130).'.txt';
    $file = UploadedFile::fake()->createWithContent($longName, "000001\n", 'text/plain');

    post(route('bff.qr-tokens.bulk.validate'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('data.file_name', str_repeat('a', 120));

    $controlName = UploadedFile::fake()->createWithContent("daftar\x01\x07.txt", "000001\n", 'text/plain');

    post(route('bff.qr-tokens.bulk.validate'), ['file' => $controlName])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'daftar.txt');
});

// covers: AC-7, AC-8
test('bulk validate audit failure returns a 500 envelope without validation data', function () {
    config(['app.debug' => false]);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    DB::statement("CREATE TRIGGER fail_bulk_validated_audit BEFORE INSERT ON activity_logs WHEN NEW.action = 'qr_token.bulk_validated' BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");

    try {
        post(route('bff.qr-tokens.bulk.validate'), [
            'file' => UploadedFile::fake()->createWithContent('daftar.txt', "000001\n", 'text/plain'),
        ])
            ->assertStatus(500)
            ->assertJsonPath('error.code', ApiErrorCode::InternalError->value)
            ->assertJsonMissingPath('data');
    } finally {
        DB::statement('DROP TRIGGER fail_bulk_validated_audit');
    }

    expect(TokenCif::query()->count())->toBe(0);
});

// covers: AC-10
test('openapi, generated types, handwritten api.ts types, and Wayfinder document both bulk QR paths', function () {
    /** @var array<string, mixed> $spec */
    $spec = Yaml::parseFile(base_path('openapi/openapi.yaml'));

    /** @var array<string, array<string, mixed>> $paths */
    $paths = $spec['paths'] ?? [];
    expect($paths)->toHaveKeys(['/bff/qr-tokens/bulk/validate', '/bff/qr-tokens/bulk/pdf']);

    $validatePost = $paths['/bff/qr-tokens/bulk/validate']['post'] ?? [];
    $validateResponses = $validatePost['responses'] ?? [];
    expect($validateResponses)->toHaveKeys(['200', '401', '403', '422', '429', '500']);

    $multipart = $validatePost['requestBody']['content']['multipart/form-data']['schema'] ?? [];
    expect($multipart['required'] ?? [])->toBe(['file'])
        ->and($multipart['properties']['file']['format'] ?? null)->toBe('binary');

    $validateDataRef = $validateResponses['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['$ref'] ?? null;
    expect($validateDataRef)->toBe('#/components/schemas/BulkQrValidateData');

    $pdfPost = $paths['/bff/qr-tokens/bulk/pdf']['post'] ?? [];
    $pdfResponses = $pdfPost['responses'] ?? [];
    expect($pdfResponses)->toHaveKeys(['200', '401', '403', '422', '429', '500'])
        ->and($pdfResponses['200']['content']['application/pdf']['schema'] ?? [])->toBe([
            'type' => 'string',
            'format' => 'binary',
        ])
        ->and($pdfPost['requestBody']['content']['application/json']['schema']['$ref'] ?? null)
        ->toBe('#/components/schemas/BulkQrPdfRequest');

    /** @var array<string, array<string, mixed>> $schemas */
    $schemas = $spec['components']['schemas'] ?? [];

    $row = $schemas['BulkQrValidationRow'] ?? [];
    expect($row['required'] ?? [])->toBe(['line_number', 'value', 'status', 'reason'])
        ->and($row['properties']['value']['maxLength'] ?? null)->toBe(32)
        ->and($row['properties']['status']['enum'] ?? [])->toBe(['invalid', 'valid'])
        ->and($row['properties']['reason']['type'] ?? [])->toBe(['string', 'null']);

    $validateData = $schemas['BulkQrValidateData'] ?? [];
    expect($validateData['required'] ?? [])->toBe([
        'file_name',
        'total_lines',
        'valid_count',
        'invalid_count',
        'duplicate_count',
        'valid_cifs',
        'results',
    ])
        ->and($validateData['properties']['file_name']['maxLength'] ?? null)->toBe(120)
        ->and($validateData['properties']['valid_cifs']['items']['pattern'] ?? null)->toBe('^\d{6}$')
        ->and($validateData['properties']['valid_cifs']['items']['maxLength'] ?? null)->toBe(6)
        ->and($validateData['properties']['results']['items']['$ref'] ?? null)
        ->toBe('#/components/schemas/BulkQrValidationRow');

    $pdfRequest = $schemas['BulkQrPdfRequest'] ?? [];
    $cifs = $pdfRequest['properties']['cifs'] ?? [];
    expect($pdfRequest['required'] ?? [])->toBe(['cifs'])
        ->and($cifs['minItems'] ?? null)->toBe(1)
        ->and($cifs['maxItems'] ?? null)->toBe(200)
        ->and($cifs['uniqueItems'] ?? null)->toBeTrue()
        ->and($cifs['items']['pattern'] ?? null)->toBe('^\d{6}$')
        ->and($cifs['items']['maxLength'] ?? null)->toBe(6);

    $apiTypes = File::get(resource_path('js/types/api.ts'));
    expect($apiTypes)
        ->toContain('BulkQrValidateData')
        ->toContain('BulkQrValidationRow')
        ->toContain('BulkQrPdfRequest');

    $generatedTypes = File::get(resource_path('js/types/open-api.d.ts'));
    expect($generatedTypes)
        ->toContain('BulkQrValidateData')
        ->toContain('BulkQrValidationRow')
        ->toContain('BulkQrPdfRequest');

    $wayfinderBulk = resource_path('js/routes/bff/qr-tokens/bulk/index.ts');
    expect(File::exists($wayfinderBulk))->toBeTrue()
        ->and(File::get($wayfinderBulk))->toContain('/bff/qr-tokens/bulk/validate')
        ->and(File::get($wayfinderBulk))->toContain('/bff/qr-tokens/bulk/pdf');

    $wayfinderPage = resource_path('js/routes/qr-generator/index.ts');
    expect(File::exists($wayfinderPage))->toBeTrue()
        ->and(File::get($wayfinderPage))->toContain('/qr-generator/bulk');
});

// covers: AC-1, AC-9
test('bulk QR page route carries staff guards, renders the Inertia page, and both QR pages carry the mode switch', function () {
    $bulkRoute = Route::getRoutes()->getByName('qr-generator.bulk');

    expect($bulkRoute?->methods())->toContain('GET')
        ->and($bulkRoute?->uri())->toBe('qr-generator/bulk')
        ->and($bulkRoute?->gatherMiddleware())
        ->toContain('auth', 'active', 'password.changed', 'role:super_admin,admin');

    get(route('qr-generator.bulk'))->assertRedirect(route('login'));

    $admin = User::factory()->admin()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $kiosk = User::factory()->lobbyDevice()->create();

    actingAs($admin)
        ->get(route('qr-generator.bulk'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('qr/BulkQrGenerator'));

    actingAs($superAdmin)
        ->get(route('qr-generator.bulk'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('qr/BulkQrGenerator'));

    actingAs($kiosk)
        ->get(route('qr-generator.bulk'))
        ->assertForbidden();

    $singlePage = File::get(resource_path('js/pages/qr/QrGenerator.vue'));
    $bulkPage = File::get(resource_path('js/pages/qr/BulkQrGenerator.vue'));
    $switch = File::get(resource_path('js/components/QrModeSwitch.vue'));
    $navMain = File::get(resource_path('js/components/NavMain.vue'));

    expect($singlePage)
        ->toContain('<QrModeSwitch current="single"')
        ->toContain('Operasional')
        ->and($bulkPage)
        ->toContain('<QrModeSwitch current="bulk"')
        ->and($switch)
        ->toContain('Satuan')
        ->toContain('Massal')
        ->and($navMain)
        ->toContain('isCurrentOrParentUrl(item.href)');
});
