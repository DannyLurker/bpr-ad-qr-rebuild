<?php

namespace App\Services\MasterData\Support;

use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * Validates and normalizes bank master API responses into immutable DTOs.
 *
 * Validation order: upstream HTTP -> JSON/structure -> `status.code` -> non-empty `balasan`.
 */
final class MasterDataPayloadNormalizer
{
    /**
     * Normalize an HTTP client response from the bank master API.
     *
     * @throws MasterDataNotFoundException
     * @throws MasterDataUpstreamException
     */
    public function normalizeResponse(Response $response, string $operation = 'lookup'): MasterDataCustomer
    {
        $httpStatus = $response->status();

        if ($httpStatus === 404) {
            Log::warning('Master data upstream returned HTTP 404.', [
                'operation' => $operation,
                'http_status' => $httpStatus,
            ]);

            throw new MasterDataNotFoundException;
        }

        if ($httpStatus !== 200) {
            Log::error('Master data upstream returned non-200 HTTP status.', [
                'operation' => $operation,
                'http_status' => $httpStatus,
            ]);

            throw new MasterDataUpstreamException;
        }

        $decoded = json_decode($response->body(), true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            Log::error('Master data upstream returned malformed JSON.', [
                'operation' => $operation,
                'json_error' => json_last_error_msg(),
            ]);

            throw new MasterDataUpstreamException;
        }

        return $this->normalizePayload($decoded, $operation);
    }

    /**
     * Normalize a decoded master API payload array (used by both HTTP and mock clients).
     *
     * @throws MasterDataNotFoundException
     * @throws MasterDataUpstreamException
     */
    public function normalizePayload(mixed $payload, string $operation = 'lookup'): MasterDataCustomer
    {
        if (! is_array($payload) || ! isset($payload['status']) || ! is_array($payload['status'])) {
            Log::error('Master data payload missing status object.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        $rawStatusCode = $payload['status']['code'] ?? null;

        if (! is_scalar($rawStatusCode) || is_bool($rawStatusCode)) {
            Log::error('Master data payload missing scalar status.code.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        $statusCode = trim((string) $rawStatusCode);

        if ($statusCode === '') {
            Log::error('Master data payload has blank status.code.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        if (in_array($statusCode, ['001', '004'], true)) {
            Log::warning('Master data upstream indicated record not found.', [
                'operation' => $operation,
                'status_code' => $statusCode,
            ]);

            throw new MasterDataNotFoundException;
        }

        if ($statusCode !== '000') {
            Log::error('Master data upstream returned unexpected status.code.', [
                'operation' => $operation,
                'status_code' => $statusCode,
            ]);

            throw new MasterDataUpstreamException;
        }

        if (! array_key_exists('balasan', $payload) || ! is_array($payload['balasan']) || ! array_is_list($payload['balasan'])) {
            Log::error('Master data payload missing valid balasan list.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        $accounts = [];

        foreach ($payload['balasan'] as $row) {
            if (! is_array($row)) {
                Log::error('Master data balasan item is not an object.', [
                    'operation' => $operation,
                ]);

                throw new MasterDataUpstreamException;
            }

            $accounts[] = $this->normalizeAccount($row, $operation);
        }

        if ($accounts === []) {
            Log::warning('Master data upstream returned empty balasan list.', [
                'operation' => $operation,
            ]);

            throw new MasterDataNotFoundException;
        }

        return new MasterDataCustomer(
            cif: $accounts[0]->cif,
            namaCif: $accounts[0]->namaCif,
            accounts: $accounts,
        );
    }

    /**
     * @param  array<mixed, mixed>  $row
     *
     * @throws MasterDataUpstreamException
     */
    private function normalizeAccount(array $row, string $operation): MasterDataAccount
    {
        $produk = $this->requiredTrimmedString($row, 'produk', $operation);

        return new MasterDataAccount(
            kdunit: $this->requiredTrimmedString($row, 'kdunit', $operation),
            produk: $produk,
            produkLabel: MasterDataAccount::resolveProdukLabel($produk),
            norek: $this->requiredTrimmedString($row, 'norek', $operation),
            cif: $this->requiredCif($row, $operation),
            namaCif: $this->rawNullableString($row, 'nama_cif', $operation),
            namaRek: $this->rawNullableString($row, 'nama_rek', $operation),
            namaRekening: $this->rawNullableString($row, 'nama_rekening', $operation),
            tanggalBuka: trim($this->rawNullableString($row, 'tanggal_buka', $operation)),
            saldo: $this->numericSaldo($row, $operation),
        );
    }

    /**
     * A CIF is exactly six digits; anything else is an invalid upstream payload.
     *
     * @param  array<mixed, mixed>  $row
     *
     * @throws MasterDataUpstreamException
     */
    private function requiredCif(array $row, string $operation): string
    {
        $cif = $this->requiredTrimmedString($row, 'cif', $operation);

        if (preg_match('/^\d{6}$/', $cif) !== 1) {
            Log::error('Master data balasan item has invalid cif.', [
                'operation' => $operation,
                'field' => 'cif',
            ]);

            throw new MasterDataUpstreamException;
        }

        return $cif;
    }

    /**
     * @param  array<mixed, mixed>  $row
     *
     * @throws MasterDataUpstreamException
     */
    private function requiredTrimmedString(array $row, string $key, string $operation): string
    {
        $value = $row[$key] ?? null;

        if (! is_scalar($value) || is_bool($value)) {
            Log::error('Master data balasan item missing required scalar field.', [
                'operation' => $operation,
                'field' => $key,
            ]);

            throw new MasterDataUpstreamException;
        }

        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            Log::error('Master data balasan item has blank required field.', [
                'operation' => $operation,
                'field' => $key,
            ]);

            throw new MasterDataUpstreamException;
        }

        return $trimmed;
    }

    /**
     * Preserve exact string content (no trimming) while coercing null/absent to ''.
     *
     * @param  array<mixed, mixed>  $row
     *
     * @throws MasterDataUpstreamException
     */
    private function rawNullableString(array $row, string $key, string $operation): string
    {
        $value = $row[$key] ?? null;

        if ($value === null) {
            return '';
        }

        if (! is_scalar($value) || is_bool($value)) {
            Log::error('Master data balasan item has non-scalar string field.', [
                'operation' => $operation,
                'field' => $key,
            ]);

            throw new MasterDataUpstreamException;
        }

        return (string) $value;
    }

    /**
     * @param  array<mixed, mixed>  $row
     *
     * @throws MasterDataUpstreamException
     */
    private function numericSaldo(array $row, string $operation): string
    {
        $value = $row['saldo'] ?? null;

        if (is_bool($value) || (! is_string($value) && ! is_int($value) && ! is_float($value))) {
            Log::error('Master data balasan item has invalid saldo type.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        if (is_float($value) && ! is_finite($value)) {
            Log::error('Master data balasan item has non-finite saldo.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        $saldo = trim((string) $value);

        if (preg_match('/^[+-]?\d+(?:\.\d+)?$/', $saldo) !== 1) {
            Log::error('Master data balasan item has non-numeric saldo.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        return $saldo;
    }
}
