<?php

namespace App\Http\Controllers\Bff;

use App\Enums\MasterDataProjection;
use App\Enums\RoleCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\LookupCifRequest;
use App\Services\MasterData\MasterDataLookupService;
use Illuminate\Http\JsonResponse;

class LookupCustomerByCifController extends Controller
{
    public function __construct(
        private readonly MasterDataLookupService $lookupService,
    ) {}

    public function __invoke(LookupCifRequest $request): JsonResponse
    {
        /** @var string $cif */
        $cif = $request->validated('cif');

        if ($request->user()?->role?->code === RoleCode::Admin) {
            $data = $this->lookupService->lookupCustomerNameByCif(
                actor: $request->user(),
                cif: $cif,
                request: $request,
            );

            return $this->apiSuccess(
                data: $data,
                message: 'Nama nasabah ditemukan. Data rekening dan saldo hanya dapat dilihat oleh Super Admin.',
            );
        }

        $data = $this->lookupService->lookupByCif(
            actor: $request->user(),
            cif: $cif,
            requestedProjection: $request->enum('projection', MasterDataProjection::class),
            request: $request,
        );

        return $this->apiSuccess(
            data: $data,
            message: 'Data nasabah ditemukan.',
        );
    }
}
