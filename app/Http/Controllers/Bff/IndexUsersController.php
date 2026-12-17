<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\IndexUsersRequest;
use App\Models\User;
use App\Services\Settings\Data\UserSummaryData;
use App\Services\Settings\UserManagementService;
use Illuminate\Http\JsonResponse;

final class IndexUsersController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function __invoke(IndexUsersRequest $request): JsonResponse
    {
        $result = $this->userService->list($request->validated());

        return $this->apiPaginated(
            paginator: $result['users'],
            transformer: fn (User $user): array => UserSummaryData::fromModel($user)->toArray(),
            message: 'Pengguna berhasil dimuat.',
            meta: ['super_admin_count' => $result['super_admin_count']],
        );
    }
}
