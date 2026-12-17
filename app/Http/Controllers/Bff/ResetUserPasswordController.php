<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\ResetUserPasswordRequest;
use App\Models\User;
use App\Services\Settings\UserManagementService;
use Illuminate\Http\JsonResponse;

final class ResetUserPasswordController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function __invoke(ResetUserPasswordRequest $request, User $user): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(code: ApiErrorCode::Unauthenticated);
        }

        /** @var array{password: string} $values */
        $values = $request->validated();
        $updatedUser = $this->userService->resetPassword($request, $actor, $user, $values['password']);

        return $this->apiSuccess(
            data: $updatedUser->toArray(),
            message: 'Kata sandi sementara berhasil ditetapkan.',
        );
    }
}
