<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\StoreUserRequest;
use App\Models\User;
use App\Services\Settings\UserManagementService;
use Illuminate\Http\JsonResponse;

final class StoreUserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function __invoke(StoreUserRequest $request): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(code: ApiErrorCode::Unauthenticated);
        }

        /** @var array{name: string, email: string, password: string, is_active?: bool|string|int, role?: string} $values */
        $values = $request->validated();
        $user = $this->userService->create($request, $actor, $values);

        return $this->apiCreated(
            data: $user->toArray(),
            message: 'Pengguna berhasil dibuat.',
        );
    }
}
