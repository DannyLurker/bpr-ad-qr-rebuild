<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\UpdateUserRequest;
use App\Models\User;
use App\Services\Settings\UserManagementService;
use Illuminate\Http\JsonResponse;

final class UpdateUserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function __invoke(UpdateUserRequest $request, User $user): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(code: ApiErrorCode::Unauthenticated);
        }

        /** @var array{name: string, email: string, is_active: bool|string|int} $values */
        $values = $request->validated();
        $updatedUser = $this->userService->update($request, $actor, $user, $values);

        return $this->apiSuccess(
            data: $updatedUser->toArray(),
            message: 'Pengguna berhasil diperbarui.',
        );
    }
}
