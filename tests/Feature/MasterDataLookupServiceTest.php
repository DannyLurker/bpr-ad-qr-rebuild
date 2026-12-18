<?php

use App\Enums\MasterDataProjection;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Data\MasterDataProbeResult;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\MasterDataLookupService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

// covers: AC-5, AC-6
test('lobby_device is locked to pre_pin on lookupByCif and deposit_only on lookupByAccountNumber and fails closed with 403 on bypass attempts', function () {
    $kioskUser = User::factory()->lobbyDevice()->create();
    $service = app(MasterDataLookupService::class);

    $prePin = $service->lookupByCif($kioskUser, '000655');
    expect($prePin)->toBe([
        'cif' => '000655',
        'exists' => true,
        'masked_name' => 'g*',
        'account_count' => 3,
        'allowed_transactions' => [],
    ])->and($prePin)->not->toHaveKeys(['saldo', 'accounts', 'nama_cif', 'norek']);

    $depositOnly = $service->lookupByAccountNumber($kioskUser, '1000655002');
    expect($depositOnly)->toBe([
        'matched_norek' => '1000655002',
        'kdunit' => '100',
        'produk' => 'D',
        'produk_label' => 'Deposito',
        'masked_name' => 'g*',
        'allowed_transactions' => ['deposit'],
    ])->and($depositOnly)->not->toHaveKeys(['saldo', 'cif', 'tanggal_buka', 'nama_cif', 'nama_rek', 'nama_rekening', 'accounts']);

    // Bypass attempts fail with 403 BEFORE querying the bank master client
    app()->instance(MasterDataClientInterface::class, new class implements MasterDataClientInterface
    {
        public function probe(): MasterDataProbeResult
        {
            return new MasterDataProbeResult('mock', 'simulation', null, null);
        }

        public function findByCif(string $cif): MasterDataCustomer
        {
            throw new RuntimeException('Should not query client on forbidden CIF projection.');
        }

        public function findByAccountNumber(string $accountNumber): MasterDataCustomer
        {
            throw new RuntimeException('Should not query client on forbidden account projection.');
        }
    });

    $guardedService = app(MasterDataLookupService::class);

    foreach ([MasterDataProjection::Kiosk, MasterDataProjection::DepositOnly, MasterDataProjection::DepositSlip, MasterDataProjection::Staff] as $forbiddenForCif) {
        expect(fn () => $guardedService->lookupByCif($kioskUser, '000655', $forbiddenForCif))
            ->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403 && $e->getMessage() === '');
    }

    foreach ([MasterDataProjection::Kiosk, MasterDataProjection::PrePin, MasterDataProjection::DepositSlip, MasterDataProjection::Staff] as $forbiddenForAccount) {
        expect(fn () => $guardedService->lookupByAccountNumber($kioskUser, '1000655002', $forbiddenForAccount))
            ->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403 && $e->getMessage() === '');
    }
});

// covers: AC-5, AC-6
test('admin lookup calls are denied while super_admin projections are audited without leaking balances or PII', function () {
    $admin = User::factory()->admin()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $service = app(MasterDataLookupService::class);

    $longUserAgent = str_repeat('Mozilla/5.0 ', 60);
    $request = Request::create(
        '/bff/master-data/lookup-account',
        'POST',
        server: [
            'REMOTE_ADDR' => '10.10.20.5',
            'HTTP_USER_AGENT' => $longUserAgent,
            'HTTP_X_REQUEST_ID' => 'req-master-001',
        ],
    );

    expect(fn () => $service->lookupByAccountNumber($admin, '1000655002', null, $request))
        ->toThrow(fn (HttpException $exception): bool => $exception->getStatusCode() === 403);
    expect(fn () => $service->lookupByCif($admin, '000655', MasterDataProjection::PrePin))
        ->toThrow(fn (HttpException $exception): bool => $exception->getStatusCode() === 403);
    expect(ActivityLog::query()->count())->toBe(0);

    $staffAccountResult = $service->lookupByAccountNumber($superAdmin, '1000655002', null, $request);

    expect($staffAccountResult['cif'])->toBe('000655')
        ->and($staffAccountResult['nama_cif'])->toBe('gab')
        ->and($staffAccountResult['matched_norek'])->toBe('1000655002')
        ->and($staffAccountResult['accounts'])->toHaveCount(3)
        ->and($staffAccountResult['accounts'][0]['saldo'])->toBe('123123.00');

    $log = ActivityLog::query()->first();

    expect($log)->not->toBeNull()
        ->and($log?->actor_user_id)->toBe($superAdmin->id)
        ->and($log?->actor_role_id)->toBe($superAdmin->role_id)
        ->and($log?->lobby_device_id)->toBeNull()
        ->and($log?->action)->toBe('master_data.balance_viewed')
        ->and($log?->target_type)->toBe('customer')
        ->and($log?->target_id)->toBe('000655')
        ->and($log?->ip_address)->toBe('10.10.20.5')
        ->and(strlen((string) $log?->user_agent))->toBe(512)
        ->and($log?->metadata)->toBe([
            'lookup_type' => 'account_number',
            'projection' => 'staff',
            'account_count' => 3,
            'request_id' => 'req-master-001',
            'description' => 'Melihat data saldo nasabah untuk CIF 000655.',
            'matched_norek' => '1000655002',
        ]);

    // Super admin CIF lookup defaults to staff without matched_norek and logs audit
    $staffCifResult = $service->lookupByCif($superAdmin, '000101');
    expect($staffCifResult['cif'])->toBe('000101')
        ->and($staffCifResult)->not->toHaveKey('matched_norek')
        ->and(ActivityLog::query()->count())->toBe(2);

    // Explicitly requesting pre_pin by Super Admin does not record a balance_viewed audit row.
    $prePin = $service->lookupByCif($superAdmin, '000101', MasterDataProjection::PrePin);
    expect($prePin['exists'])->toBeTrue()
        ->and(ActivityLog::query()->count())->toBe(2);

    // Kiosk also exposes balances, so a Super Admin kiosk lookup must be audited too.
    $kiosk = $service->lookupByCif($superAdmin, '000101', MasterDataProjection::Kiosk);
    expect($kiosk['allowed_transactions'])->toBe(['deposit', 'withdrawal'])
        ->and($kiosk['accounts'][0]['saldo'])->toBe('5000000.00')
        ->and(ActivityLog::query()->count())->toBe(3)
        ->and(ActivityLog::query()->latest('id')->first()?->metadata['projection'] ?? null)->toBe('kiosk');
});

// covers: AC-5, AC-6
test('projectCustomer renders post-PIN kiosk projection server-side and lookupByAccountNumber enforces strict norek matching', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $customer = app(MasterDataClientInterface::class)->findByCif('000655');
    $service = app(MasterDataLookupService::class);

    $kioskPayload = $service->projectCustomer($customer, MasterDataProjection::Kiosk);

    expect($kioskPayload['cif'])->toBe('000655')
        ->and($kioskPayload['nama_cif'])->toBe('gab')
        ->and($kioskPayload['allowed_transactions'])->toBe(['deposit', 'withdrawal'])
        ->and($kioskPayload['accounts'])->toHaveCount(3)
        ->and($kioskPayload['accounts'][0]['saldo'])->toBe('123123.00')
        ->and($kioskPayload)->not->toHaveKey('matched_norek');

    // Upstream returns a customer whose norek does not strictly match requested account number
    app()->instance(MasterDataClientInterface::class, new class implements MasterDataClientInterface
    {
        public function probe(): MasterDataProbeResult
        {
            return new MasterDataProbeResult('mock', 'simulation', null, null);
        }

        public function findByCif(string $cif): MasterDataCustomer
        {
            throw new MasterDataNotFoundException;
        }

        public function findByAccountNumber(string $accountNumber): MasterDataCustomer
        {
            return new MasterDataCustomer(
                cif: '000101',
                namaCif: 'Budi',
                accounts: [
                    new MasterDataAccount(
                        kdunit: '100',
                        produk: 'T',
                        produkLabel: 'Tabungan',
                        norek: '1001000101',
                        cif: '000101',
                        namaCif: 'Budi',
                        namaRek: 'Budi',
                        namaRekening: 'Budi',
                        tanggalBuka: '2020-03-15',
                        saldo: '5000000.00',
                    ),
                ],
            );
        }
    });

    $strictService = app(MasterDataLookupService::class);

    expect(fn () => $strictService->lookupByAccountNumber($superAdmin, '01001000101'))
        ->toThrow(MasterDataNotFoundException::class);
    expect(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-4
test('the deposit_slip projection exposes only the matched owner and account details', function () {
    $actor = User::factory()->lobbyDevice()->create();
    $service = app(MasterDataLookupService::class);

    $slip = $service->resolveKioskSlipDepositByAccountNumber($actor, '1001000101');

    expect(array_keys($slip))->toBe(['owner_name', 'norek', 'produk', 'produk_label'])
        ->and($slip['owner_name'])->toBe('Budi Santoso')
        ->and($slip['norek'])->toBe('1001000101')
        ->and($slip['produk_label'])->toBe('Tabungan')
        ->and($slip)->not->toHaveKey('cif')
        ->and($slip)->not->toHaveKey('nama_cif')
        ->and($slip)->not->toHaveKey('saldo')
        ->and($slip)->not->toHaveKey('accounts');

    $selected = $service->resolveKioskSlipAccountByCif($actor, '000101', '1001000101');

    expect($selected)->toBe($slip);

    expect(fn () => $service->resolveKioskSlipAccountByCif($actor, '000101', '1000655001'))
        ->toThrow(MasterDataNotFoundException::class);

    expect(fn () => $service->lookupByCif($actor, '000101', MasterDataProjection::DepositSlip))
        ->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403);

    expect(fn () => $service->lookupByAccountNumber($actor, '1001000101', MasterDataProjection::DepositSlip))
        ->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403);
});

// covers: AC-6
test('MasterDataLookupService rejects null or roleless actors with 403', function () {
    $service = app(MasterDataLookupService::class);

    expect(fn () => $service->lookupByCif(null, '000101'))
        ->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403);

    $role = Role::factory()->admin()->create();
    $user = User::factory()->create(['role_id' => $role->id]);
    $user->setRelation('role', null);

    expect(fn () => $service->lookupByAccountNumber($user, '1001000101'))
        ->toThrow(fn (HttpException $e): bool => $e->getStatusCode() === 403);
});
