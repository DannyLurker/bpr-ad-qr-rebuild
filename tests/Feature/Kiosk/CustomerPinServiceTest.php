<?php

use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\PinChangeOutcome;
use App\Enums\PinVerificationOutcome;
use App\Exceptions\CustomerPinUnavailableException;
use App\Models\ActivityLog;
use App\Models\CustomerPin;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\CustomerPinService;
use App\Services\Kiosk\KioskActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\travelBack;
use function Pest\Laravel\travelTo;

/**
 * Build the actor, device, request, and service used by the PIN domain tests.
 *
 * @return array{service: CustomerPinService, request: Request, actor: User, device: LobbyDevice}
 */
function kioskPinContext(): array
{
    $actor = User::factory()->lobbyDevice()->create();
    $device = LobbyDevice::factory()->for($actor)->create();

    $request = Request::create(
        uri: '/bff/kiosk/pin',
        method: 'POST',
        server: [
            'REMOTE_ADDR' => '10.20.30.40',
            'HTTP_USER_AGENT' => 'Kiosk Test Agent',
            'HTTP_X_REQUEST_ID' => 'req-pin-001',
        ],
    );

    return [
        'service' => app(CustomerPinService::class),
        'request' => $request,
        'actor' => $actor,
        'device' => $device,
    ];
}

// covers: AC-3
test('provisioning creates one temporary PIN row derived from the six digit CIF', function () {
    $context = kioskPinContext();

    $pin = $context['service']->provision('000077');

    expect($pin->cif)->toBe('000077')
        ->and($pin->pin_hash)->toBeNull()
        ->and($pin->temp_pin_hash)->toBeString()
        ->and(Hash::check('000077', (string) $pin->temp_pin_hash))->toBeTrue()
        ->and($pin->must_change_pin)->toBeTrue()
        ->and($pin->failed_attempts)->toBe(0)
        ->and($pin->locked_until)->toBeNull()
        ->and($pin->pin_changed_at)->toBeNull()
        ->and($pin->last_reset_by)->toBeNull()
        ->and($pin->last_reset_at)->toBeNull()
        ->and(CustomerPin::query()->count())->toBe(1);

    $again = $context['service']->provision('000077');

    expect($again->is($pin))->toBeTrue()
        ->and(CustomerPin::query()->count())->toBe(1);
});

// covers: AC-3
test('provisioning never overwrites an existing usable PIN row', function () {
    $context = kioskPinContext();

    $pin = CustomerPin::factory()->active()->create([
        'cif' => '000888',
        'pin_hash' => Hash::make('654321'),
        'failed_attempts' => 2,
        'locked_until' => CarbonImmutable::now()->addMinutes(5),
    ]);

    $provisioned = $context['service']->provision('000888');

    expect($provisioned->is($pin))->toBeTrue()
        ->and($provisioned->failed_attempts)->toBe(2)
        ->and($provisioned->locked_until)->not->toBeNull()
        ->and(Hash::check('654321', (string) $provisioned->pin_hash))->toBeTrue()
        ->and($provisioned->temp_pin_hash)->toBeNull()
        ->and(CustomerPin::query()->count())->toBe(1);
});

// covers: AC-3
test('provisioning fails closed for every malformed PIN row shape', function () {
    $context = kioskPinContext();

    $rows = [
        'forced change with a permanent hash' => [
            'cif' => 'CASE-1',
            'pin_hash' => Hash::make('123456'),
            'temp_pin_hash' => Hash::make('123456'),
            'must_change_pin' => true,
        ],
        'forced change without a temp hash' => [
            'cif' => 'CASE-2',
            'pin_hash' => null,
            'temp_pin_hash' => null,
            'must_change_pin' => true,
        ],
        'permanent state with a temp hash' => [
            'cif' => 'CASE-3',
            'pin_hash' => null,
            'temp_pin_hash' => Hash::make('123456'),
            'must_change_pin' => false,
        ],
        'permanent state without a pin hash' => [
            'cif' => 'CASE-4',
            'pin_hash' => null,
            'temp_pin_hash' => null,
            'must_change_pin' => false,
        ],
    ];

    foreach ($rows as $attributes) {
        CustomerPin::create($attributes);

        expect(fn () => $context['service']->provision($attributes['cif']))
            ->toThrow(CustomerPinUnavailableException::class, CustomerPinUnavailableException::MESSAGE);
    }

    expect(CustomerPin::query()->count())->toBe(count($rows));
});

// covers: AC-3
test('provisioning a CIF without digits fails closed and creates no row', function () {
    $context = kioskPinContext();

    expect(fn () => $context['service']->provision('ABCDEF'))
        ->toThrow(CustomerPinUnavailableException::class, CustomerPinUnavailableException::MESSAGE)
        ->and(CustomerPin::query()->count())->toBe(0);
});

// covers: AC-4, AC-13
test('a correct temporary PIN advances to the change stage and audits the verification', function () {
    $context = kioskPinContext();

    $pin = CustomerPin::factory()->temporary()->create(['cif' => '000101']);

    $result = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000101',
        pin: '123456',
    );

    expect($result->outcome)->toBe(PinVerificationOutcome::Verified)
        ->and($result->stage)->toBe(KioskCustomerStage::PinChangeRequired)
        ->and($result->via)->toBe(CustomerPinService::TEMP_PIN_VIA)
        ->and($pin->fresh()->failed_attempts)->toBe(0)
        ->and($pin->fresh()->locked_until)->toBeNull();

    $log = ActivityLog::query()->where('action', 'kiosk.pin_verified')->sole();

    expect($log->target_type)->toBe('customer')
        ->and($log->target_id)->toBe('000101')
        ->and($log->actor_user_id)->toBe($context['actor']->id)
        ->and($log->actor_role_id)->toBe($context['actor']->role_id)
        ->and($log->lobby_device_id)->toBe($context['device']->id)
        ->and($log->ip_address)->toBe('10.20.30.40')
        ->and($log->user_agent)->toBe('Kiosk Test Agent')
        ->and($log->metadata)->toMatchArray([
            'via' => CustomerPinService::TEMP_PIN_VIA,
            'request_id' => 'req-pin-001',
            'role' => 'lobby_device',
            'device_code' => $context['device']->device_code,
            'description' => 'PIN nasabah berhasil diverifikasi.',
        ]);
});

// covers: AC-4, AC-13
test('a correct permanent PIN verifies the customer without a change step', function () {
    $context = kioskPinContext();

    $pin = CustomerPin::factory()->active()->create([
        'cif' => '000202',
        'failed_attempts' => 2,
        'locked_until' => CarbonImmutable::now()->subMinute(),
    ]);

    $result = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000202',
        pin: '123456',
    );

    expect($result->outcome)->toBe(PinVerificationOutcome::Verified)
        ->and($result->stage)->toBe(KioskCustomerStage::Verified)
        ->and($result->via)->toBe(CustomerPinService::PERMANENT_PIN_VIA)
        ->and($pin->fresh()->failed_attempts)->toBe(0)
        ->and($pin->fresh()->locked_until)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'kiosk.pin_verified')->sole()->metadata['via'])
        ->toBe(CustomerPinService::PERMANENT_PIN_VIA);
});

// covers: AC-4, AC-13
test('wrong PINs count down from the settings baseline and the fifth attempt locks for fifteen minutes', function () {
    travelTo('2026-12-12 09:00:00');

    $context = kioskPinContext();
    $pin = CustomerPin::factory()->temporary()->create(['cif' => '000101']);

    foreach ([4, 3, 2, 1] as $remainingAttempts) {
        $result = $context['service']->verify(
            request: $context['request'],
            actor: $context['actor'],
            device: $context['device'],
            cif: '000101',
            pin: '000000',
        );

        expect($result->outcome)->toBe(PinVerificationOutcome::WrongPin)
            ->and($result->remainingAttempts)->toBe($remainingAttempts);
    }

    expect($pin->fresh()->failed_attempts)->toBe(4)
        ->and($pin->fresh()->locked_until)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'kiosk.pin_failed')->count())->toBe(4);

    $locked = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000101',
        pin: '000000',
    );

    $expectedLock = CarbonImmutable::parse('2026-12-12 09:15:00');

    expect($locked->outcome)->toBe(PinVerificationOutcome::Locked)
        ->and($locked->lockMinutes)->toBe(15)
        ->and($locked->lockedUntil?->equalTo($expectedLock))->toBeTrue();

    $pin->refresh();

    expect($pin->failed_attempts)->toBe(5)
        ->and($pin->locked_until?->equalTo($expectedLock))->toBeTrue();

    $failedLogs = ActivityLog::query()->where('action', 'kiosk.pin_failed')->get();

    expect($failedLogs)->toHaveCount(5)
        ->and($failedLogs->last()?->metadata['remaining_attempts'])->toBe(0);

    $lockLog = ActivityLog::query()->where('action', 'kiosk.pin_locked')->sole();

    expect($lockLog->metadata)->toMatchArray([
        'lock_minutes' => 15,
        'request_id' => 'req-pin-001',
    ])->and(CarbonImmutable::parse((string) $lockLog->metadata['locked_until'])->equalTo($expectedLock))->toBeTrue();

    travelBack();
});

// covers: AC-4, AC-13
test('an attempt while locked is audited without incrementing the counter and rounds minutes up', function () {
    travelTo('2026-12-12 10:00:00');

    $context = kioskPinContext();
    $pin = CustomerPin::factory()->temporary()->locked(5, 15)->create(['cif' => '000303']);

    $lockedUntil = CarbonImmutable::now()->addSeconds(90);
    $pin->forceFill(['locked_until' => $lockedUntil])->save();

    $result = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000303',
        pin: '123456',
    );

    expect($result->outcome)->toBe(PinVerificationOutcome::Locked)
        ->and($result->lockMinutes)->toBe(2)
        ->and($result->lockedUntil?->equalTo($lockedUntil))->toBeTrue()
        ->and($pin->fresh()->failed_attempts)->toBe(5)
        ->and($pin->fresh()->locked_until?->equalTo($lockedUntil))->toBeTrue();

    $failedLog = ActivityLog::query()->where('action', 'kiosk.pin_failed')->sole();

    expect($failedLog->metadata)->toMatchArray([
        'reason' => CustomerPinService::LOCKED_REASON,
        'remaining_attempts' => 0,
    ])->and(ActivityLog::query()->where('action', 'kiosk.pin_locked')->count())->toBe(0);

    travelBack();
});

// covers: AC-4
test('a passed lock clears the counter and the next outcome starts fresh', function () {
    travelTo('2026-12-12 10:00:00');

    $context = kioskPinContext();
    $pin = CustomerPin::factory()->temporary()->create([
        'cif' => '000404',
        'failed_attempts' => 5,
        'locked_until' => CarbonImmutable::now()->subSecond(),
    ]);

    $wrong = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000404',
        pin: '000000',
    );

    expect($wrong->outcome)->toBe(PinVerificationOutcome::WrongPin)
        ->and($wrong->remainingAttempts)->toBe(4)
        ->and($pin->fresh()->failed_attempts)->toBe(1)
        ->and($pin->fresh()->locked_until)->toBeNull();

    $pin->forceFill([
        'failed_attempts' => 5,
        'locked_until' => CarbonImmutable::now()->subSecond(),
    ])->save();

    $correct = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000404',
        pin: '123456',
    );

    expect($correct->outcome)->toBe(PinVerificationOutcome::Verified)
        ->and($correct->stage)->toBe(KioskCustomerStage::PinChangeRequired)
        ->and($pin->fresh()->failed_attempts)->toBe(0)
        ->and($pin->fresh()->locked_until)->toBeNull();

    travelBack();
});

// covers: AC-3, AC-4
test('verification fails closed when the PIN row is missing or malformed', function () {
    $context = kioskPinContext();

    expect(fn () => $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: 'MISSING',
        pin: '123456',
    ))->toThrow(CustomerPinUnavailableException::class, CustomerPinUnavailableException::MESSAGE);

    $malformed = CustomerPin::factory()->active()->create(['cif' => '000505']);
    $malformed->forceFill(['temp_pin_hash' => Hash::make('123456')])->save();

    expect(fn () => $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000505',
        pin: '123456',
    ))->toThrow(CustomerPinUnavailableException::class, CustomerPinUnavailableException::MESSAGE)
        ->and(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-5, AC-13
test('a valid new PIN replaces the temporary hash and records the change', function () {
    travelTo('2026-12-12 11:00:00');

    $context = kioskPinContext();
    $pin = CustomerPin::factory()->temporary()->create(['cif' => '000101']);

    $result = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000101',
        pin: '246810',
        pinConfirmation: '246810',
    );

    $pin->refresh();

    expect($result->outcome)->toBe(PinChangeOutcome::Changed)
        ->and($result->errors)->toBe([])
        ->and($pin->pin_hash)->toBeString()
        ->and(Hash::check('246810', (string) $pin->pin_hash))->toBeTrue()
        ->and($pin->temp_pin_hash)->toBeNull()
        ->and($pin->must_change_pin)->toBeFalse()
        ->and($pin->failed_attempts)->toBe(0)
        ->and($pin->locked_until)->toBeNull()
        ->and($pin->pin_changed_at?->equalTo(CarbonImmutable::now()))->toBeTrue();

    $log = ActivityLog::query()->where('action', 'kiosk.pin_changed')->sole();

    expect($log->target_type)->toBe('customer')
        ->and($log->target_id)->toBe('000101')
        ->and($log->lobby_device_id)->toBe($context['device']->id)
        ->and($log->metadata)->toMatchArray([
            'request_id' => 'req-pin-001',
            'role' => 'lobby_device',
            'device_code' => $context['device']->device_code,
            'description' => 'Nasabah mengganti PIN sementara menjadi PIN baru.',
        ]);

    travelBack();
});

// covers: AC-5
test('a confirmation mismatch keeps the temporary state usable and never counts as a failure', function () {
    $context = kioskPinContext();
    $pin = CustomerPin::factory()->temporary()->create(['cif' => '000101']);

    $result = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000101',
        pin: '246810',
        pinConfirmation: '246811',
    );

    expect($result->outcome)->toBe(PinChangeOutcome::Invalid)
        ->and($result->errors)->toBe([
            'pin_confirmation' => [CustomerPinService::MISMATCH_MESSAGE],
        ])
        ->and($pin->fresh()->must_change_pin)->toBeTrue()
        ->and($pin->fresh()->failed_attempts)->toBe(0)
        ->and($pin->fresh()->pin_hash)->toBeNull()
        ->and($pin->fresh()->pin_changed_at)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);

    $verified = $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000101',
        pin: '123456',
    );

    expect($verified->outcome)->toBe(PinVerificationOutcome::Verified)
        ->and($verified->stage)->toBe(KioskCustomerStage::PinChangeRequired);
});

// covers: AC-5
test('a mismatch and an obvious PIN report both field errors in one response', function () {
    $context = kioskPinContext();
    CustomerPin::factory()->temporary()->create(['cif' => '000101']);

    $result = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000101',
        pin: '111111',
        pinConfirmation: '111112',
    );

    expect($result->outcome)->toBe(PinChangeOutcome::Invalid)
        ->and($result->errors)->toHaveKeys(['pin', 'pin_confirmation'])
        ->and($result->errors['pin'])->toBe([CustomerPinService::OBVIOUS_MESSAGE])
        ->and($result->errors['pin_confirmation'])->toBe([CustomerPinService::MISMATCH_MESSAGE]);
});

// covers: AC-5
test('the change rejects repeated digits and every obvious PIN value', function () {
    $context = kioskPinContext();
    $pin = CustomerPin::factory()->temporary()->create(['cif' => '000101']);

    $candidates = [...CustomerPinService::OBVIOUS_PINS, '111111', '000000'];

    foreach ($candidates as $candidate) {
        $result = $context['service']->change(
            request: $context['request'],
            actor: $context['actor'],
            device: $context['device'],
            cif: '000101',
            pin: $candidate,
            pinConfirmation: $candidate,
        );

        expect($result->outcome)->toBe(PinChangeOutcome::Invalid)
            ->and($result->errors['pin'] ?? [])->toContain(CustomerPinService::OBVIOUS_MESSAGE);
    }

    expect($pin->fresh()->must_change_pin)->toBeTrue()
        ->and($pin->fresh()->failed_attempts)->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-5
test('the change rejects a reuse of the temporary PIN with its own message', function () {
    $context = kioskPinContext();

    CustomerPin::factory()->temporary()->create([
        'cif' => '000777',
        'temp_pin_hash' => Hash::make('000777'),
    ]);

    $result = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000777',
        pin: '000777',
        pinConfirmation: '000777',
    );

    expect($result->outcome)->toBe(PinChangeOutcome::Invalid)
        ->and($result->errors)->toBe([
            'pin' => [CustomerPinService::TEMP_REUSE_MESSAGE],
        ])
        ->and(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-5
test('a change on a row that is no longer temporary is stale and leaves no audit row', function () {
    $context = kioskPinContext();

    $active = CustomerPin::factory()->active()->create(['cif' => '000606']);

    $result = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000606',
        pin: '246810',
        pinConfirmation: '246810',
    );

    expect($result->outcome)->toBe(PinChangeOutcome::Stale)
        ->and($result->errors)->toBe([])
        ->and(Hash::check('123456', (string) $active->fresh()->pin_hash))->toBeTrue();

    $missing = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: 'MISSING',
        pin: '246810',
        pinConfirmation: '246810',
    );

    $emptyTemp = CustomerPin::factory()->create([
        'cif' => '000707',
        'temp_pin_hash' => null,
    ]);

    $empty = $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '000707',
        pin: '246810',
        pinConfirmation: '246810',
    );

    expect($missing->outcome)->toBe(PinChangeOutcome::Stale)
        ->and($empty->outcome)->toBe(PinChangeOutcome::Stale)
        ->and($emptyTemp->fresh()->must_change_pin)->toBeTrue()
        ->and(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-13
test('PIN audit rows never store a plaintext PIN or a hash', function () {
    $context = kioskPinContext();

    CustomerPin::factory()->temporary()->create([
        'cif' => '482916',
        'temp_pin_hash' => Hash::make('482916'),
    ]);

    $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '482916',
        pin: '999999',
    );

    $context['service']->verify(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '482916',
        pin: '482916',
    );

    $context['service']->change(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        cif: '482916',
        pin: '246810',
        pinConfirmation: '246810',
    );

    $logs = ActivityLog::query()->get();

    expect($logs)->toHaveCount(3);

    $payload = json_encode(
        $logs->map(static fn (ActivityLog $log): array => $log->only([
            'action',
            'target_type',
            'target_id',
            'metadata',
        ]))->all(),
        JSON_THROW_ON_ERROR,
    );

    // The temp PIN is the CIF itself, so it legitimately appears as target_id;
    // it must never appear in metadata.
    $metadataPayload = json_encode(
        $logs->pluck('metadata')->all(),
        JSON_THROW_ON_ERROR,
    );

    expect($payload)->not->toContain('999999')
        ->not->toContain('246810')
        ->not->toContain('$2y$')
        ->and($metadataPayload)->not->toContain('482916');

    foreach ($logs as $log) {
        expect($log->metadata)->not->toHaveKeys(['pin', 'pin_hash', 'temp_pin_hash']);
    }
});

// covers: AC-13
test('customer action audit uses null targets before a CIF is resolved', function () {
    $context = kioskPinContext();

    $log = app(KioskActivityLogger::class)->recordCustomerAction(
        request: $context['request'],
        actor: $context['actor'],
        device: $context['device'],
        action: 'kiosk.entry_rejected',
        cif: null,
        description: 'Menolak entri nasabah di kios lobi.',
        metadata: [
            'entry_mode' => KioskEntryMode::Qr->value,
            'reason' => 'unknown_code',
        ],
    );

    expect($log->target_type)->toBeNull()
        ->and($log->target_id)->toBeNull()
        ->and($log->lobby_device_id)->toBe($context['device']->id)
        ->and($log->metadata)->toMatchArray([
            'entry_mode' => 'qr',
            'reason' => 'unknown_code',
            'request_id' => 'req-pin-001',
            'role' => 'lobby_device',
            'device_code' => $context['device']->device_code,
            'description' => 'Menolak entri nasabah di kios lobi.',
        ]);
});
