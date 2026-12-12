<?php

namespace App\Services\Kiosk;

use App\Enums\KioskCustomerStage;
use App\Exceptions\CustomerPinUnavailableException;
use App\Models\CustomerPin;
use App\Models\LobbyDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\Kiosk\Data\PinChangeResult;
use App\Services\Kiosk\Data\PinVerificationResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Owns the customer PIN row lifecycle for the lobby kiosk.
 *
 * Provisioning never overwrites an existing row, verification and change run
 * inside one transaction with a row lock, and every PIN outcome writes an
 * append only audit row through the kiosk activity logger.
 */
final class CustomerPinService
{
    public const MISMATCH_MESSAGE = 'Konfirmasi PIN tidak sama.';

    public const OBVIOUS_MESSAGE = 'PIN terlalu mudah ditebak. Gunakan kombinasi angka yang berbeda.';

    public const TEMP_REUSE_MESSAGE = 'PIN baru tidak boleh sama dengan PIN sementara.';

    public const TEMP_PIN_VIA = 'temp_pin';

    public const PERMANENT_PIN_VIA = 'permanent_pin';

    public const LOCKED_REASON = 'locked';

    /**
     * Exact PIN values that are rejected as too easy to guess.
     *
     * @var list<string>
     */
    public const OBVIOUS_PINS = [
        '012345',
        '123456',
        '234567',
        '345678',
        '456789',
        '987654',
        '876543',
        '765432',
        '654321',
        '543210',
    ];

    public function __construct(
        private readonly TempPinGenerator $tempPinGenerator,
        private readonly KioskActivityLogger $activityLogger,
    ) {}

    /**
     * Return the one PIN row for the CIF, creating the CIF derived temporary PIN
     * on first use. An existing row is never overwritten.
     *
     * @throws CustomerPinUnavailableException
     */
    public function provision(string $cif): CustomerPin
    {
        $existing = CustomerPin::query()->where('cif', $cif)->first();

        if ($existing instanceof CustomerPin) {
            $this->assertUsable($existing);

            return $existing;
        }

        $tempPin = $this->tempPinGenerator->generate($cif);

        if ($tempPin === null) {
            throw new CustomerPinUnavailableException;
        }

        try {
            // firstOrCreate guards the unique CIF race by re-reading after a
            // concurrent insert; the explicit catch keeps that guarantee even if
            // the framework changes that behaviour.
            $customerPin = CustomerPin::query()->firstOrCreate(
                ['cif' => $cif],
                [
                    'pin_hash' => null,
                    'temp_pin_hash' => Hash::make($tempPin),
                    'must_change_pin' => true,
                    'failed_attempts' => 0,
                    'locked_until' => null,
                ],
            );
        } catch (UniqueConstraintViolationException) {
            $customerPin = CustomerPin::query()->where('cif', $cif)->firstOrFail();
        }

        $this->assertUsable($customerPin);

        return $customerPin;
    }

    /**
     * Verify one PIN attempt under a row lock and write the matching audit rows.
     *
     * @throws CustomerPinUnavailableException
     */
    public function verify(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        string $pin,
    ): PinVerificationResult {
        return DB::transaction(function () use ($request, $actor, $device, $cif, $pin): PinVerificationResult {
            $customerPin = CustomerPin::query()
                ->where('cif', $cif)
                ->lockForUpdate()
                ->first();

            if (! $customerPin instanceof CustomerPin || ! $this->isUsable($customerPin)) {
                throw new CustomerPinUnavailableException;
            }

            $setting = Setting::current();
            $maxAttempts = $setting->pin_max_failed_attempts;
            $lockoutMinutes = $setting->pin_lockout_minutes;
            $now = CarbonImmutable::now();

            if ($customerPin->locked_until instanceof CarbonImmutable) {
                if ($customerPin->locked_until->isFuture()) {
                    $lockMinutes = $this->remainingLockMinutes($customerPin->locked_until, $now);

                    $this->activityLogger->pinFailed(
                        request: $request,
                        actor: $actor,
                        device: $device,
                        cif: $cif,
                        remainingAttempts: 0,
                        reason: self::LOCKED_REASON,
                    );

                    return PinVerificationResult::locked($lockMinutes, $customerPin->locked_until);
                }

                // The lock window passed: clear it inside the same row lock so a
                // wrong attempt after expiry counts as the first failure.
                $customerPin->forceFill([
                    'failed_attempts' => 0,
                    'locked_until' => null,
                ]);
            }

            $via = $customerPin->must_change_pin ? self::TEMP_PIN_VIA : self::PERMANENT_PIN_VIA;
            $hash = $customerPin->must_change_pin ? $customerPin->temp_pin_hash : $customerPin->pin_hash;

            if (is_string($hash) && Hash::check($pin, $hash)) {
                $customerPin->forceFill([
                    'failed_attempts' => 0,
                    'locked_until' => null,
                ])->save();

                $stage = $customerPin->must_change_pin
                    ? KioskCustomerStage::PinChangeRequired
                    : KioskCustomerStage::Verified;

                $this->activityLogger->pinVerified(
                    request: $request,
                    actor: $actor,
                    device: $device,
                    cif: $cif,
                    via: $via,
                );

                return PinVerificationResult::verified($stage, $via);
            }

            $failedAttempts = $customerPin->failed_attempts + 1;

            if ($failedAttempts >= $maxAttempts) {
                $lockedUntil = $now->addMinutes($lockoutMinutes);
                $lockMinutes = $this->remainingLockMinutes($lockedUntil, $now);

                $customerPin->forceFill([
                    'failed_attempts' => $failedAttempts,
                    'locked_until' => $lockedUntil,
                ])->save();

                $this->activityLogger->pinFailed(
                    request: $request,
                    actor: $actor,
                    device: $device,
                    cif: $cif,
                    remainingAttempts: 0,
                );

                $this->activityLogger->pinLocked(
                    request: $request,
                    actor: $actor,
                    device: $device,
                    cif: $cif,
                    lockMinutes: $lockMinutes,
                    lockedUntil: $lockedUntil,
                );

                return PinVerificationResult::locked($lockMinutes, $lockedUntil);
            }

            $customerPin->forceFill(['failed_attempts' => $failedAttempts])->save();

            $remainingAttempts = max(0, $maxAttempts - $failedAttempts);

            $this->activityLogger->pinFailed(
                request: $request,
                actor: $actor,
                device: $device,
                cif: $cif,
                remainingAttempts: $remainingAttempts,
            );

            return PinVerificationResult::wrongPin($remainingAttempts);
        });
    }

    /**
     * Replace the temporary PIN with a customer chosen PIN after a temp verify.
     *
     * A rejected new PIN never counts as a failed login. A row that is no longer
     * in the temporary state (for example changed on another kiosk) is stale.
     */
    public function change(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        string $pin,
        string $pinConfirmation,
    ): PinChangeResult {
        return DB::transaction(function () use ($request, $actor, $device, $cif, $pin, $pinConfirmation): PinChangeResult {
            $customerPin = CustomerPin::query()
                ->where('cif', $cif)
                ->lockForUpdate()
                ->first();

            if (
                ! $customerPin instanceof CustomerPin
                || ! $customerPin->must_change_pin
                || ! is_string($customerPin->temp_pin_hash)
                || $customerPin->temp_pin_hash === ''
            ) {
                return PinChangeResult::stale();
            }

            /** @var array<string, list<string>> $errors */
            $errors = [];

            if ($pin !== $pinConfirmation) {
                $errors['pin_confirmation'][] = self::MISMATCH_MESSAGE;
            }

            if ($this->isObviousPin($pin)) {
                $errors['pin'][] = self::OBVIOUS_MESSAGE;
            }

            if (Hash::check($pin, $customerPin->temp_pin_hash)) {
                $errors['pin'][] = self::TEMP_REUSE_MESSAGE;
            }

            if ($errors !== []) {
                return PinChangeResult::invalid($errors);
            }

            $customerPin->forceFill([
                'pin_hash' => Hash::make($pin),
                'temp_pin_hash' => null,
                'must_change_pin' => false,
                'failed_attempts' => 0,
                'locked_until' => null,
                'pin_changed_at' => CarbonImmutable::now(),
            ])->save();

            $this->activityLogger->pinChanged(
                request: $request,
                actor: $actor,
                device: $device,
                cif: $cif,
            );

            return PinChangeResult::changed();
        });
    }

    /**
     * @throws CustomerPinUnavailableException
     */
    private function assertUsable(CustomerPin $customerPin): void
    {
        if (! $this->isUsable($customerPin)) {
            throw new CustomerPinUnavailableException;
        }
    }

    /**
     * Only two shapes are valid: a temp hash awaiting change, or a permanent PIN.
     */
    private function isUsable(CustomerPin $customerPin): bool
    {
        if ($customerPin->must_change_pin) {
            return is_string($customerPin->temp_pin_hash)
                && $customerPin->temp_pin_hash !== ''
                && $customerPin->pin_hash === null;
        }

        return is_string($customerPin->pin_hash)
            && $customerPin->pin_hash !== ''
            && $customerPin->temp_pin_hash === null;
    }

    private function isObviousPin(string $pin): bool
    {
        return preg_match('/^(\d)\1{5}$/', $pin) === 1
            || in_array($pin, self::OBVIOUS_PINS, true);
    }

    /**
     * Convert the remaining lock time to whole minutes, rounded up, minimum one.
     */
    private function remainingLockMinutes(CarbonImmutable $lockedUntil, CarbonImmutable $now): int
    {
        $remainingSeconds = $lockedUntil->getTimestamp() - $now->getTimestamp();

        return max(1, (int) ceil($remainingSeconds / 60));
    }
}
