<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Data\MasterDataProbeResult;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use App\Services\MasterData\Support\MasterDataPayloadNormalizer;
use Illuminate\Support\Facades\Log;

/**
 * Deterministic in-memory master data client backed by `master-api-output-example.json` fixtures.
 */
final class MockMasterDataClient implements MasterDataClientInterface
{
    public function __construct(
        private readonly MasterDataPayloadNormalizer $normalizer = new MasterDataPayloadNormalizer,
    ) {}

    public function probe(): MasterDataProbeResult
    {
        return new MasterDataProbeResult(
            mode: 'mock',
            state: 'simulation',
            httpStatus: null,
            latencyMs: null,
        );
    }

    public function findByCif(string $cif): MasterDataCustomer
    {
        $normalizedCif = trim($cif);

        $this->guardFailureTriggers($normalizedCif, 'mock.findByCif');

        $payload = $this->fixturesByCif()[$normalizedCif] ?? $this->notFoundPayload();

        return $this->normalizer->normalizePayload($payload, 'mock.findByCif');
    }

    public function findByAccountNumber(string $accountNumber): MasterDataCustomer
    {
        $normalizedAccount = trim($accountNumber);

        $this->guardFailureTriggers($normalizedAccount, 'mock.findByAccountNumber');

        $payload = $this->findPayloadByAccountNumber($normalizedAccount) ?? $this->notFoundPayload();

        return $this->normalizer->normalizePayload($payload, 'mock.findByAccountNumber');
    }

    /**
     * @throws MasterDataTimeoutException
     * @throws MasterDataUpstreamException
     */
    private function guardFailureTriggers(string $identifier, string $operation): void
    {
        if (app()->isProduction() || ! (bool) config('bpr.master_data.mock_fail_triggers', false)) {
            return;
        }

        if ($identifier === '999504') {
            Log::warning('Mock master data simulated timeout trigger invoked.', [
                'operation' => $operation,
            ]);

            throw new MasterDataTimeoutException;
        }

        if ($identifier === '999502') {
            Log::warning('Mock master data simulated upstream failure trigger invoked.', [
                'operation' => $operation,
            ]);

            throw new MasterDataUpstreamException;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findPayloadByAccountNumber(string $accountNumber): ?array
    {
        foreach ($this->fixturesByCif() as $payload) {
            foreach ($payload['balasan'] as $account) {
                if ($account['norek'] === $accountNumber) {
                    return $payload;
                }
            }
        }

        return null;
    }

    /**
     * @return array{
     *     status: array{code: string, message: string},
     *     balasan: list<array<string, string>>,
     * }
     */
    private function notFoundPayload(): array
    {
        return [
            'status' => [
                'code' => '001',
                'message' => 'Data nasabah tidak ditemukan',
            ],
            'balasan' => [],
        ];
    }

    /**
     * Deterministic fixtures matching `master-api-output-example.json`.
     *
     * @return array<string, array{
     *     status: array{code: string, message: string},
     *     balasan: non-empty-list<array{
     *         kdunit: string,
     *         produk: string,
     *         norek: string,
     *         cif: string,
     *         nama_cif: string,
     *         nama_rek: string,
     *         nama_rekening: string,
     *         tanggal_buka: string,
     *         saldo: string,
     *     }>,
     * }>
     */
    private function fixturesByCif(): array
    {
        return [
            '000101' => [
                'status' => [
                    'code' => '000',
                    'message' => 'Success',
                ],
                'balasan' => [
                    [
                        'kdunit' => '100',
                        'produk' => 'T',
                        'norek' => '1001000101',
                        'cif' => '000101',
                        'nama_cif' => 'Budi Santoso',
                        'nama_rek' => 'Budi Santoso',
                        'nama_rekening' => 'Budi Santoso',
                        'tanggal_buka' => '2020-03-15',
                        'saldo' => '5000000.00',
                    ],
                ],
            ],
            '000655' => [
                'status' => [
                    'code' => '000',
                    'message' => 'Success',
                ],
                'balasan' => [
                    [
                        'kdunit' => '100',
                        'produk' => 'T',
                        'norek' => '1000655001',
                        'cif' => '000655',
                        'nama_cif' => 'gab',
                        'nama_rek' => '',
                        'nama_rekening' => 'gab',
                        'tanggal_buka' => '2014-06-05',
                        'saldo' => '123123.00',
                    ],
                    [
                        'kdunit' => '100',
                        'produk' => 'D',
                        'norek' => '1000655002',
                        'cif' => '000655',
                        'nama_cif' => 'gab',
                        'nama_rek' => '',
                        'nama_rekening' => 'gab',
                        'tanggal_buka' => '2026-11-09',
                        'saldo' => '123123.00',
                    ],
                    [
                        'kdunit' => '100',
                        'produk' => 'D',
                        'norek' => '1000655003',
                        'cif' => '000655',
                        'nama_cif' => 'gab',
                        'nama_rek' => '',
                        'nama_rekening' => 'gab',
                        'tanggal_buka' => '2026-11-11',
                        'saldo' => '123123.00',
                    ],
                ],
            ],
        ];
    }
}
