<?php

use App\Enums\ApiErrorCode;
use App\Models\TokenCif;
use App\Models\User;
use App\Services\Qr\QrTokenCodeGenerator;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

// covers: AC-1
test('token_cifs schema, model casts, factory, and constraints match the QR token contract', function () {
    expect(Schema::hasTable('token_cifs'))->toBeTrue()
        ->and(Schema::hasColumns('token_cifs', ['id', 'code', 'customer_cif', 'created_by', 'created_at']))->toBeTrue()
        ->and(Schema::hasColumn('token_cifs', 'updated_at'))->toBeFalse();

    $indexes = collect(Schema::getIndexes('token_cifs'));
    $uniqueIndexes = $indexes->where('unique', true)->pluck('columns')->flatten()->all();

    expect($uniqueIndexes)->toContain('code')
        ->and($uniqueIndexes)->toContain('customer_cif');

    $foreignKey = collect(Schema::getForeignKeys('token_cifs'))
        ->first(fn (array $key): bool => in_array('created_by', $key['columns'], true));

    expect($foreignKey)->not->toBeNull()
        ->and($foreignKey['foreign_table'])->toBe('users')
        ->and(strtolower((string) $foreignKey['on_delete']))->toBe('set null');

    $token = new TokenCif;
    expect($token->getFillable())->toBe(['code', 'customer_cif', 'created_by'])
        ->and(TokenCif::UPDATED_AT)->toBeNull()
        ->and($token->getCasts()['created_at'] ?? null)->toBe('datetime');

    $factoryToken = TokenCif::factory()->create();

    expect($factoryToken->code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{10}$/')
        ->and($factoryToken->customer_cif)->toMatch('/^\d+$/')
        ->and($factoryToken->created_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($factoryToken->createdBy)->toBeInstanceOf(User::class)
        ->and($factoryToken->createdBy?->id)->toBe($factoryToken->created_by);

    expect(fn () => TokenCif::factory()->create(['code' => $factoryToken->code]))
        ->toThrow(QueryException::class);
    expect(fn () => TokenCif::factory()->create(['customer_cif' => $factoryToken->customer_cif]))
        ->toThrow(QueryException::class);

    $creator = User::factory()->superAdmin()->create();
    $linkedToken = TokenCif::factory()->create(['created_by' => $creator->id]);

    $creator->forceDelete();

    expect($linkedToken->fresh()?->created_by)->toBeNull();
});

// covers: AC-2
test('QR generator page and BFF store route carry staff guards and render the Inertia page', function () {
    $pageRoute = Route::getRoutes()->getByName('qr-generator');
    $storeRoute = Route::getRoutes()->getByName('bff.qr-tokens.store');

    expect($pageRoute?->gatherMiddleware())
        ->toContain('auth', 'active', 'password.changed', 'role:super_admin,admin')
        ->and($storeRoute?->gatherMiddleware())
        ->toContain(
            'auth',
            'active',
            'password.changed',
            'role:super_admin,admin,lobby_device',
            'throttle:60,1',
            'role:super_admin,admin',
        );

    get(route('qr-generator'))->assertRedirect(route('login'));

    $admin = User::factory()->admin()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $kiosk = User::factory()->lobbyDevice()->create();

    actingAs($admin)
        ->get(route('qr-generator'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('qr/QrGenerator'));

    actingAs($superAdmin)
        ->get(route('qr-generator'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('qr/QrGenerator'));

    actingAs($kiosk)
        ->get(route('qr-generator'))
        ->assertForbidden();

    $sidebar = File::get(resource_path('js/components/AppSidebar.vue'));
    $berandaPosition = strpos($sidebar, "'Beranda'");
    $qrPosition = strpos($sidebar, "'QR Nasabah'");
    $pengaturanPosition = strpos($sidebar, "'Pengaturan'");

    expect($berandaPosition)->not->toBeFalse()
        ->and($qrPosition)->not->toBeFalse()
        ->and($pengaturanPosition)->not->toBeFalse()
        ->and($berandaPosition)->toBeLessThan($qrPosition)
        ->and($qrPosition)->toBeLessThan($pengaturanPosition);
});

// covers: AC-3, AC-4, AC-5
test('creating a QR token returns 201 with a 10 character code, payload, and 512 pixel PNG without the CIF', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $response = withHeader('X-Request-Id', 'qr-create-0001')
        ->postJson(route('bff.qr-tokens.store'), ['cif' => '000655']);

    $response
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'qr-create-0001')
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Kode QR berhasil dibuat.')
        ->assertJsonPath('data.cif', '000655')
        ->assertJsonPath('meta.request_id', 'qr-create-0001')
        ->assertJsonStructure([
            'data' => ['code', 'cif', 'qr_payload', 'qr_png_data_url', 'created_at'],
        ]);

    $code = $response->json('data.code');
    $payload = $response->json('data.qr_payload');
    $dataUrl = $response->json('data.qr_png_data_url');

    expect($code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{10}$/')
        ->and($payload)->toBe("https://bpr-ad.local/q/{$code}")
        ->and($payload)->not->toContain('000655')
        ->and($dataUrl)->toStartWith('data:image/png;base64,');

    $timestamp = $response->json('data.created_at');
    expect($timestamp)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/');

    $png = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
    expect($png)->toBeString();

    $size = getimagesizefromstring($png);
    expect($size)->not->toBeFalse()
        ->and($size[0])->toBe(512)
        ->and($size[1])->toBe(512);

    $image = imagecreatefromstring($png);
    expect($image)->toBeInstanceOf(GdImage::class);

    $minimumX = 512;
    $minimumY = 512;
    $maximumX = -1;
    $maximumY = -1;

    for ($y = 0; $y < 512; $y++) {
        for ($x = 0; $x < 512; $x++) {
            if ((imagecolorat($image, $x, $y) & 0xFFFFFF) !== 0) {
                continue;
            }

            $minimumX = min($minimumX, $x);
            $minimumY = min($minimumY, $y);
            $maximumX = max($maximumX, $x);
            $maximumY = max($maximumY, $y);
        }
    }

    $quietZone = min($minimumX, $minimumY, 511 - $maximumX, 511 - $maximumY);
    $matrix = (new PngWriter)->getMatrix(new QrCode(
        data: $payload,
        encoding: new Encoding('UTF-8'),
        errorCorrectionLevel: ErrorCorrectionLevel::Medium,
    ));
    $blockSize = intdiv(512, $matrix->getBlockCount() + 8);

    expect($quietZone)->toBeGreaterThanOrEqual(4 * $blockSize);

    imagedestroy($image);

    $token = TokenCif::query()->sole();

    expect($token->code)->toBe($code)
        ->and($token->customer_cif)->toBe('000655')
        ->and($token->created_by)->toBe($admin->id)
        ->and($token->created_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'))->toBe($timestamp);
});

// covers: AC-5
test('a repeated create reuses the token with a byte identical timestamp and inserts no row', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $this->travelTo(Carbon::parse('2026-12-09 10:42:00'));

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $first = postJson(route('bff.qr-tokens.store'), ['cif' => '000655']);
    $first->assertCreated()->assertJsonPath('message', 'Kode QR berhasil dibuat.');

    $second = postJson(route('bff.qr-tokens.store'), ['cif' => '000655']);
    $second->assertOk()->assertJsonPath('message', 'Kode QR sudah tersedia.');

    expect($second->json('data.code'))->toBe($first->json('data.code'))
        ->and($second->json('data.qr_payload'))->toBe($first->json('data.qr_payload'))
        ->and($second->json('data.created_at'))->toBe($first->json('data.created_at'))
        ->and($first->json('data.created_at'))->toBe('2026-12-09T10:42:00+07:00')
        ->and(TokenCif::query()->count())->toBe(1);

    $this->travelBack();
});

// covers: AC-5
test('code collisions retry up to five attempts and exhaustion returns 500 without a partial row', function () {
    config([
        'app.debug' => false,
        'app.url' => 'https://bpr-ad.local',
    ]);

    TokenCif::factory()->create([
        'code' => 'AAAAAAAAAA',
        'customer_cif' => '111111',
    ]);

    $generator = new class(['AAAAAAAAAA', 'BBBBBBBBBB']) extends QrTokenCodeGenerator
    {
        /** @param list<string> $codes */
        public function __construct(private array $codes) {}

        public function generate(): string
        {
            return array_shift($this->codes) ?? 'CCCCCCCCCC';
        }
    };

    app()->instance(QrTokenCodeGenerator::class, $generator);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('bff.qr-tokens.store'), ['cif' => '222222'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'BBBBBBBBBB');

    expect(TokenCif::query()->where('customer_cif', '222222')->exists())->toBeTrue()
        ->and(TokenCif::query()->count())->toBe(2);

    $exhaustedGenerator = new class extends QrTokenCodeGenerator
    {
        public function generate(): string
        {
            return 'AAAAAAAAAA';
        }
    };

    app()->instance(QrTokenCodeGenerator::class, $exhaustedGenerator);

    postJson(route('bff.qr-tokens.store'), ['cif' => '333333'])
        ->assertStatus(500)
        ->assertJsonPath('error.code', ApiErrorCode::InternalError->value)
        ->assertJsonPath('message', ApiErrorCode::InternalError->defaultMessage());

    expect(TokenCif::query()->where('customer_cif', '333333')->exists())->toBeFalse()
        ->and(TokenCif::query()->count())->toBe(2);
});

// covers: AC-3, AC-7
test('CIF validation trims strings and rejects non string, empty, non numeric, and oversized values', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('bff.qr-tokens.store'), ['cif' => '  000655  '])
        ->assertCreated()
        ->assertJsonPath('data.cif', '000655');

    expect(TokenCif::query()->where('customer_cif', '000655')->exists())->toBeTrue();

    foreach ([
        ['cif' => 12345],
        ['cif' => ['000655']],
        ['cif' => true],
        ['cif' => '   '],
        ['cif' => '000655!'],
        ['cif' => str_repeat('1', 33)],
        [],
    ] as $invalidPayload) {
        postJson(route('bff.qr-tokens.store'), $invalidPayload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
            ->assertJsonStructure(['error' => ['details' => ['cif']]]);
    }

    expect(TokenCif::query()->count())->toBe(1);
});

// covers: AC-3, AC-7
test('a broken APP_URL returns a logged 500 envelope and mints no token', function () {
    config(['app.debug' => false]);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    foreach (['', 'ftp://bpr-ad.local', 'bpr-ad.local', 'https://'] as $brokenUrl) {
        config(['app.url' => $brokenUrl]);

        $response = postJson(route('bff.qr-tokens.store'), ['cif' => '000655']);

        $response
            ->assertStatus(500)
            ->assertJsonPath('error.code', ApiErrorCode::InternalError->value)
            ->assertJsonPath('message', ApiErrorCode::InternalError->defaultMessage());

        expect($response->getContent())
            ->not->toContain('APP_URL')
            ->not->toContain('InvalidArgumentException');
    }

    expect(TokenCif::query()->count())->toBe(0);
});

// covers: AC-2, AC-7
test('guests and lobby devices cannot mint QR tokens while staff can', function () {
    config(['app.url' => 'https://bpr-ad.local']);

    postJson(route('bff.qr-tokens.store'), ['cif' => '000655'])
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    $kiosk = User::factory()->lobbyDevice()->create();
    actingAs($kiosk);

    postJson(route('bff.qr-tokens.store'), ['cif' => '000655'])
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    expect(TokenCif::query()->count())->toBe(0);

    $superAdmin = User::factory()->superAdmin()->create();
    actingAs($superAdmin);

    postJson(route('bff.qr-tokens.store'), ['cif' => '000655'])
        ->assertCreated()
        ->assertJsonPath('data.cif', '000655');
});

// covers: AC-9
test('the QR generator page source carries the pinned Indonesian copy and responsive two column shell', function () {
    $page = (string) preg_replace('/\s+/', ' ', File::get(resource_path('js/pages/qr/QrGenerator.vue')));

    expect($page)
        ->toContain('Operasional')
        ->toContain('Buat QR Nasabah')
        ->toContain('Masukkan CIF, periksa kode QR, lalu unduh lembar PDF.')
        ->toContain('Data nasabah')
        ->toContain('Pratinjau QR')
        ->toContain('NOMOR CIF')
        ->toContain('Kode QR tidak memuat CIF dalam bentuk teks terbuka.')
        ->toContain('Buat QR')
        ->toContain('Token acak · tanpa data pribadi')
        ->toContain('Siap diunduh')
        ->toContain('Unduh PDF')
        ->toContain('Pratinjau QR muncul setelah kode dibuat.')
        ->toContain('Pembuatan dan unduhan QR dicatat di log aktivitas. Berkas PDF')
        ->toContain('lg:grid-cols-2')
        ->not->toContain('dark:');
});

// covers: AC-10
test('openapi, generated types, and Wayfinder helpers document both QR token paths', function () {
    /** @var array<string, mixed> $spec */
    $spec = Yaml::parseFile(base_path('openapi/openapi.yaml'));

    /** @var array<string, array<string, mixed>> $paths */
    $paths = $spec['paths'] ?? [];
    expect($paths)->toHaveKeys(['/bff/qr-tokens', '/bff/qr-tokens/{code}/pdf']);

    $storeResponses = $paths['/bff/qr-tokens']['post']['responses'] ?? [];
    expect($storeResponses)->toHaveKeys(['201', '200', '401', '403', '422', '429', '500'])
        ->and($storeResponses['201']['content']['application/json']['example']['message'] ?? null)->toBe('Kode QR berhasil dibuat.')
        ->and($storeResponses['200']['content']['application/json']['example']['message'] ?? null)->toBe('Kode QR sudah tersedia.');

    $pdfResponses = $paths['/bff/qr-tokens/{code}/pdf']['get']['responses'] ?? [];
    expect($pdfResponses)->toHaveKeys(['200', '401', '403', '404', '429', '500']);

    /** @var array<string, array<string, mixed>> $schemas */
    $schemas = $spec['components']['schemas'] ?? [];
    $codeSchema = $schemas['QrTokenData']['properties']['code'] ?? [];
    $cifSchema = $schemas['QrTokenRequest']['properties']['cif'] ?? [];
    $pathSchema = $spec['components']['parameters']['QrTokenCodePath']['schema'] ?? [];

    expect($codeSchema['minLength'] ?? null)->toBe(10)
        ->and($codeSchema['maxLength'] ?? null)->toBe(10)
        ->and($codeSchema['pattern'] ?? null)->toBe('^[0-9A-HJKMNP-TV-Z]{10}$')
        ->and($cifSchema['pattern'] ?? null)->toBe('^\d{1,32}$')
        ->and($pathSchema['pattern'] ?? null)->toBe('^[0-9A-HJKMNP-TV-Z]{10}$')
        ->and($schemas['QrTokenData']['required'] ?? [])->toBe([
            'code',
            'cif',
            'qr_payload',
            'qr_png_data_url',
            'created_at',
        ]);

    $types = File::get(resource_path('js/types/api.ts'));
    expect($types)->toContain('QrTokenRequest')->toContain('QrTokenData');

    expect(File::exists(resource_path('js/types/open-api.d.ts')))->toBeTrue()
        ->and(File::exists(resource_path('js/routes/bff/qr-tokens/index.ts')))->toBeTrue();

    $frontendRoutes = File::get(resource_path('js/routes/bff/qr-tokens/index.ts'));
    expect($frontendRoutes)->toContain('/bff/qr-tokens');
});
