<?php

namespace App\Services\Kiosk;

use App\Models\Setting;
use App\Services\Kiosk\Data\KioskCustomerState;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Owns the `kiosk.customer` session entry and its idle window.
 *
 * Entry and reset operate from any stage and never call `readActive`, so they
 * skip the expiry check by design. Every other kiosk action reads through
 * `readActive`.
 */
final class KioskCustomerSession
{
    public const SESSION_KEY = 'kiosk.customer';

    /**
     * Read the raw state without checking the idle window.
     */
    public function read(Request $request): ?KioskCustomerState
    {
        $payload = $request->session()->get(self::SESSION_KEY);

        if (! is_array($payload)) {
            return null;
        }

        return KioskCustomerState::fromArray($payload);
    }

    /**
     * Write the exact eight key state to the session.
     */
    public function write(Request $request, KioskCustomerState $state): void
    {
        $request->session()->put(self::SESSION_KEY, $state->toArray());
    }

    /**
     * Touch `last_activity_at` without changing any other state field.
     */
    public function touch(Request $request): ?KioskCustomerState
    {
        $state = $this->read($request);

        if (! $state instanceof KioskCustomerState) {
            return null;
        }

        $touched = $state->touch(CarbonImmutable::now()->getTimestamp());
        $this->write($request, $touched);

        return $touched;
    }

    /**
     * Remove the customer state.
     */
    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * Read the state and clear it once the idle window has passed.
     */
    public function readActive(Request $request): ?KioskCustomerState
    {
        $state = $this->read($request);

        if (! $state instanceof KioskCustomerState) {
            return null;
        }

        if ($this->hasExpired($state)) {
            $this->clear($request);

            return null;
        }

        return $state;
    }

    /**
     * Determine whether the idle window has passed for the state.
     */
    public function hasExpired(KioskCustomerState $state, ?CarbonImmutable $now = null): bool
    {
        $idleSeconds = ($now ?? CarbonImmutable::now())->getTimestamp() - $state->lastActivityAt;

        return $idleSeconds >= $this->idleTimeoutSeconds();
    }

    /**
     * Read the current `kiosk_idle_timeout_seconds` setting.
     */
    public function idleTimeoutSeconds(): int
    {
        return Setting::current()->kiosk_idle_timeout_seconds;
    }
}
