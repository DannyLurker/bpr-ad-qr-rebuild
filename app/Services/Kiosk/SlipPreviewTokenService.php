<?php

namespace App\Services\Kiosk;

use App\Enums\KioskEntryMode;
use App\Enums\TransactionType;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\Kiosk\Data\SlipPreviewClaims;
use Illuminate\Http\Request;
use JsonException;
use LogicException;

/**
 * Signs and verifies the short lived slip preview token.
 *
 * The token is an HMAC over a canonical payload that binds the server session,
 * the customer CIF, selected account, account type, owner name, idempotency key,
 * Jakarta date, amount, the required phone, and optional form values. Person identifying values never
 * appear in the token in clear text.
 */
final class SlipPreviewTokenService
{
    private const VERSION = 2;

    /**
     * Issue a token for the exact values a customer is about to review.
     */
    public function issue(
        Request $request,
        KioskCustomerState $state,
        TransactionType $transactionType,
        string $idempotencyKey,
        string $accountNumber,
        string $ownerName,
        string $accountType,
        string $transactionDate,
        int $amount,
        string $phoneNumber,
        ?string $sourceOfFunds,
        ?string $remarks,
        int $expiresAt,
    ): string {
        $payload = [
            'v' => self::VERSION,
            'sid' => $this->hash($this->sessionId($request)),
            'cif' => $this->hash($state->cif),
            'mode' => $state->entryMode->value,
            'type' => $transactionType->value,
            'idem' => $this->hash($idempotencyKey),
            'acct' => $this->hash($accountNumber),
            'owner' => $this->hash($ownerName),
            'acct_type' => $this->hash($accountType),
            'date' => $transactionDate,
            'amount' => $amount,
            'phone' => $this->hash($phoneNumber),
            'source' => $this->hashNullable($sourceOfFunds),
            'remarks' => $this->hashNullable($remarks),
            'exp' => $expiresAt,
        ];

        try {
            $encoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (JsonException) {
            throw new LogicException('The slip preview payload could not be encoded.');
        }

        return $encoded.'.'.$this->base64UrlEncode($this->sign($encoded));
    }

    /**
     * Verify the token signature, expiry, and session binding.
     */
    public function verify(Request $request, KioskCustomerState $state, string $token): ?SlipPreviewClaims
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2) {
            return null;
        }

        [$encoded, $signature] = $parts;

        if ($encoded === '' || $signature === '') {
            return null;
        }

        $expected = $this->sign($encoded);

        if (! hash_equals($expected, $this->base64UrlDecode($signature) ?? '')) {
            return null;
        }

        $payload = $this->decodePayload($encoded);

        if ($payload === null) {
            return null;
        }

        $now = now()->getTimestamp();

        if (($payload['exp'] ?? 0) <= $now) {
            return null;
        }

        $sessionHash = $payload['sid'] ?? null;

        if (! is_string($sessionHash) || ! hash_equals($this->hash($this->sessionId($request)), $sessionHash)) {
            return null;
        }

        $cifHash = $payload['cif'] ?? null;

        if (! is_string($cifHash) || ! hash_equals($this->hash($state->cif), $cifHash)) {
            return null;
        }

        $phoneHash = $payload['phone'] ?? null;

        if (! is_string($phoneHash) || $phoneHash === '') {
            return null;
        }

        $entryMode = KioskEntryMode::tryFrom((string) ($payload['mode'] ?? ''));
        $transactionType = TransactionType::tryFrom((string) ($payload['type'] ?? ''));

        if (! $entryMode instanceof KioskEntryMode || ! $transactionType instanceof TransactionType) {
            return null;
        }

        return new SlipPreviewClaims(
            entryMode: $entryMode,
            transactionType: $transactionType,
            idempotencyKeyHash: (string) $payload['idem'],
            accountNumberHash: (string) $payload['acct'],
            ownerNameHash: (string) $payload['owner'],
            accountTypeHash: (string) $payload['acct_type'],
            transactionDate: (string) $payload['date'],
            amount: (int) $payload['amount'],
            phoneNumberHash: $phoneHash,
            sourceOfFundsHash: $this->nullableString($payload['source'] ?? null),
            remarksHash: $this->nullableString($payload['remarks'] ?? null),
            expiresAt: (int) $payload['exp'],
        );
    }

    /**
     * Hash one value with the application key.
     */
    public function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->key());
    }

    /**
     * Hash an optional value, keeping null distinct from the empty string.
     */
    public function hashNullable(?string $value): ?string
    {
        return $value === null ? null : $this->hash($value);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodePayload(string $encoded): ?array
    {
        $json = $this->base64UrlDecode($encoded);

        if ($json === null) {
            return null;
        }

        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($payload) || ($payload['v'] ?? null) !== self::VERSION) {
            return null;
        }

        $required = ['sid', 'cif', 'mode', 'type', 'idem', 'acct', 'owner', 'acct_type', 'date', 'amount', 'phone', 'exp'];

        foreach ($required as $key) {
            if (! array_key_exists($key, $payload)) {
                return null;
            }
        }

        return $payload;
    }

    private function sign(string $encoded): string
    {
        return hash_hmac('sha256', $encoded, $this->key(), true);
    }

    private function sessionId(Request $request): string
    {
        return (string) $request->session()->getId();
    }

    private function key(): string
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new LogicException('The application key is required to sign slip previews.');
        }

        return $key;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): ?string
    {
        $padding = strlen($value) % 4;

        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
