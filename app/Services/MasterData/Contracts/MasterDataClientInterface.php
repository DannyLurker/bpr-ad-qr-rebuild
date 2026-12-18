<?php

namespace App\Services\MasterData\Contracts;

use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Data\MasterDataProbeResult;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;

/**
 * Swappable client contract for querying customer and account data from the bank master API.
 */
interface MasterDataClientInterface
{
    /**
     * Check whether the configured master data driver can answer a connectivity probe.
     */
    public function probe(): MasterDataProbeResult;

    /**
     * Fetch a customer and all owned accounts by CIF identifier.
     *
     * @throws MasterDataNotFoundException
     * @throws MasterDataTimeoutException
     * @throws MasterDataUpstreamException
     */
    public function findByCif(string $cif): MasterDataCustomer;

    /**
     * Fetch the owning customer and accounts by bank account number (norek).
     *
     * @throws MasterDataNotFoundException
     * @throws MasterDataTimeoutException
     * @throws MasterDataUpstreamException
     */
    public function findByAccountNumber(string $accountNumber): MasterDataCustomer;
}
