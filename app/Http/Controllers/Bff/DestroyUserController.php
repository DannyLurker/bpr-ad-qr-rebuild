<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Settings\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DestroyUserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function __invoke(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(code: ApiErrorCode::Unauthenticated);
        }

        $this->userService->delete($request, $actor, $user);

        return $this->apiSuccess(
            data: ['deleted' => true],
            message: 'Pengguna berhasil dihapus.',
        );
    }
}
