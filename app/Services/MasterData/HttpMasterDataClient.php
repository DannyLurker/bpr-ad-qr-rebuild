<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Data\MasterDataProbeResult;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use App\Services\MasterData\Support\MasterDataPayloadNormalizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Live HTTP master data client calling the bank's private master API over JSON POST.
 */
final class HttpMasterDataClient implements MasterDataClientInterface
{
    private const PROBE_CONNECT_TIMEOUT_SECONDS = 2;

    private const PROBE_TIMEOUT_SECONDS = 3;

    public function __construct(
        private readonly MasterDataPayloadNormalizer $normalizer = new MasterDataPayloadNormalizer,
    ) {}

    public function probe(): MasterDataProbeResult
    {
        $rawConfig = config('bpr.master_data.http');
        $baseUrl = is_array($rawConfig)
            ? $this->optionalTrimmedString($rawConfig['base_url'] ?? null)
            : '';

        if (! $this->isValidBaseUrl($baseUrl)) {
            return new MasterDataProbeResult(
                mode: 'http',
                state: 'not_configured',
                httpStatus: null,
                latencyMs: null,
            );
        }

        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        if (app()->isProduction() && strtolower((string) $scheme) !== 'https') {
            return new MasterDataProbeResult(
                mode: 'http',
                state: 'not_configured',
                httpStatus: null,
                latencyMs: null,
            );
        }

        $startedAt = hrtime(true);

        try {
            $response = Http::connectTimeout(self::PROBE_CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::PROBE_TIMEOUT_SECONDS)
                ->withOptions(['verify' => (bool) ($rawConfig['verify_tls'] ?? true)])
                ->get($baseUrl);

            return new MasterDataProbeResult(
                mode: 'http',
                state: 'reachable',
                httpStatus: $response->status(),
                latencyMs: $this->elapsedMilliseconds($startedAt),
            );
        } catch (ConnectionException) {
            return new MasterDataProbeResult(
                mode: 'http',
                state: 'unreachable',
                httpStatus: null,
                latencyMs: $this->elapsedMilliseconds($startedAt),
            );
        }
    }

    public function findByCif(string $cif): MasterDataCustomer
    {
        return $this->sendLookup('cif', trim($cif), 'http.findByCif');
    }

    public function findByAccountNumber(string $accountNumber): MasterDataCustomer
    {
        return $this->sendLookup('account', trim($accountNumber), 'http.findByAccountNumber');
    }

    /**
     * @param  'cif'|'account'  $target
     *
     * @throws MasterDataNotFoundException
     * @throws MasterDataTimeoutException
     * @throws MasterDataUpstreamException
     */
    private function sendLookup(string $target, string $identifier, string $operation): MasterDataCustomer
    {
        $config = $this->validatedConfig($operation);

        $path = $target === 'cif' ? $config['cif_path'] : $config['account_path'];
        $payloadKey = $target === 'cif' ? $config['cif_payload_key'] : $config['account_payload_key'];
        $url = rtrim($config['base_url'], '/') . '/' . ltrim($path, '/');

        $pending = Http::asJson()
            ->acceptJson()
            ->timeout($config['timeout'])
            ->connectTimeout($config['connect_timeout'])
            ->withOptions(['verify' => $config['verify_tls']]);

        if ($config['auth_token'] !== '') {
            $headerValue = $config['auth_scheme'] !== ''
                ? $config['auth_scheme'] . ' ' . $config['auth_token']
                : $config['auth_token'];

            $pending = $pending->withHeaders([
                $config['auth_header'] => $headerValue,
            ]);
        }

        if ($config['retry_times'] > 0) {
            $pending = $pending->retry(
                times: 1 + $config['retry_times'],
                sleepMilliseconds: $config['retry_sleep_ms'],
                when: static fn(Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            );
        }

        try {
            $response = $pending->post($url, [
                $payloadKey => $identifier,
            ]);
        } catch (ConnectionException $exception) {
            if ($this->isTimeoutException($exception)) {
                Log::warning('Master data upstream request timed out.', [
                    'operation' => $operation,
                ]);

                throw new MasterDataTimeoutException($exception);
            }

            Log::error('Master data upstream connection failed.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException($exception);
        } catch (RequestException $exception) {
            if ($exception->response->status() === 404) {
                Log::warning('Master data upstream returned HTTP 404.', [
                    'operation' => $operation,
                    'http_status' => 404,
                ]);

                throw new MasterDataNotFoundException($exception);
            }

            Log::error('Master data upstream request failed.', [
                'operation' => $operation,
                'http_status' => $exception->response->status(),
            ]);

            throw new MasterDataUpstreamException($exception);
        }

        return $this->normalizer->normalizeResponse($response, $operation);
    }

    /**
     * @return array{
     *     base_url: string,
     *     cif_path: string,
     *     account_path: string,
     *     cif_payload_key: string,
     *     account_payload_key: string,
     *     auth_header: string,
     *     auth_scheme: string,
     *     auth_token: string,
     *     timeout: int,
     *     connect_timeout: int,
     *     retry_times: int,
     *     retry_sleep_ms: int,
     *     verify_tls: bool,
     * }
     *
     * @throws MasterDataUpstreamException
     */
    private function validatedConfig(string $operation): array
    {
        $raw = config('bpr.master_data.http');

        if (! is_array($raw)) {
            Log::error('Master data HTTP configuration is missing.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        $baseUrl = $this->requireNonEmptyString($raw, 'base_url', $operation);

        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        if (! $this->isValidBaseUrl($baseUrl)) {
            Log::error('Master data HTTP base_url is invalid.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        if (app()->isProduction() && (! is_string($scheme) || strtolower($scheme) !== 'https')) {
            Log::error('Master data HTTP base_url must use HTTPS outside local development.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }

        return [
            'base_url' => $baseUrl,
            'cif_path' => $this->requireNonEmptyString($raw, 'cif_path', $operation),
            'account_path' => $this->requireNonEmptyString($raw, 'account_path', $operation),
            'cif_payload_key' => $this->requireNonEmptyString($raw, 'cif_payload_key', $operation),
            'account_payload_key' => $this->requireNonEmptyString($raw, 'account_payload_key', $operation),
            'auth_header' => $this->requireNonEmptyString($raw, 'auth_header', $operation),
            'auth_scheme' => $this->optionalTrimmedString($raw['auth_scheme'] ?? null),
            'auth_token' => $this->optionalTrimmedString($raw['auth_token'] ?? null),
            'timeout' => max(1, (int) ($raw['timeout'] ?? 8)),
            'connect_timeout' => max(1, (int) ($raw['connect_timeout'] ?? 3)),
            'retry_times' => max(0, (int) ($raw['retry_times'] ?? 1)),
            'retry_sleep_ms' => max(0, (int) ($raw['retry_sleep_ms'] ?? 150)),
            'verify_tls' => (bool) ($raw['verify_tls'] ?? true),
        ];
    }

    /**
     * @param  array<mixed, mixed>  $config
     *
     * @throws MasterDataUpstreamException
     */
    private function requireNonEmptyString(array $config, string $key, string $operation): string
    {
        $value = $this->optionalTrimmedString($config[$key] ?? null);

        if ($value === '') {
            Log::error('Master data HTTP required configuration key is missing or blank.', [
                'operation' => $operation,
                'key' => $key,
            ]);

            throw new MasterDataUpstreamException;
        }

        return $value;
    }

    private function optionalTrimmedString(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private function isValidBaseUrl(string $baseUrl): bool
    {
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);

        return filter_var($baseUrl, FILTER_VALIDATE_URL) !== false
            && is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    private function elapsedMilliseconds(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }

    private function isTimeoutException(ConnectionException $exception): bool
    {
        $messages = array_filter([
            $exception->getMessage(),
            $exception->getPrevious()?->getMessage(),
        ], static fn(?string $msg): bool => is_string($msg) && $msg !== '');

        foreach ($messages as $message) {
            $normalized = strtolower($message);

            if (
                str_contains($normalized, 'timed out')
                || str_contains($normalized, 'timeout')
                || str_contains($normalized, 'curl error 28')
            ) {
                return true;
            }
        }

        return false;
    }
}
