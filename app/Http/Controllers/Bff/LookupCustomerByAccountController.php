<?php

namespace App\Http\Controllers\Bff;

use App\Enums\MasterDataProjection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\LookupAccountRequest;
use App\Services\MasterData\MasterDataLookupService;
use Illuminate\Http\JsonResponse;

class LookupCustomerByAccountController extends Controller
{
    public function __construct(
        private readonly MasterDataLookupService $lookupService,
    ) {}

    public function __invoke(LookupAccountRequest $request): JsonResponse
    {
        /** @var string $accountNumber */
        $accountNumber = $request->validated('account_number');

        $data = $this->lookupService->lookupByAccountNumber(
            actor: $request->user(),
            accountNumber: $accountNumber,
            requestedProjection: $request->enum('projection', MasterDataProjection::class),
            request: $request,
        );

        return $this->apiSuccess(
            data: $data,
            message: 'Data nasabah ditemukan.',
        );
    }
}
