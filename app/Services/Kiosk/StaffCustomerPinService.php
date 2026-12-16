<?php

namespace App\Services\Kiosk;

use App\Exceptions\InvalidTemporaryPinException;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\CustomerPin;
use App\Models\Setting;
use App\Models\User;
use App\Services\Kiosk\Data\CustomerPinStatusData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class StaffCustomerPinService
{
    public function __construct(
        private readonly TempPinGenerator $tempPinGenerator
    ) {}

    public function getStatus(string $cif): CustomerPinStatusData
    {
        $maxAttempts = (int) Setting::current()->pin_max_failed_attempts;

        $customerPin = CustomerPin::query()
            ->with('lastResetBy:id,name')
            ->where('cif', $cif)
            ->first();

        if (! $customerPin instanceof CustomerPin) {
            return CustomerPinStatusData::notProvisioned($cif, $maxAttempts);
        }

        return CustomerPinStatusData::fromModel($customerPin, $maxAttempts);
    }

    /**
     * @throws ModelNotFoundException<CustomerPin>
     * @throws InvalidTemporaryPinException
     */
    public function reset(Request $request, User $actor, string $cif): CustomerPinStatusData
    {
        $maxAttempts = (int) Setting::current()->pin_max_failed_attempts;

        return DB::transaction(function () use ($request, $actor, $cif, $maxAttempts): CustomerPinStatusData {
            $customerPin = CustomerPin::query()
                ->where('cif', $cif)
                ->lockForUpdate()
                ->first();

            if (! $customerPin instanceof CustomerPin) {
                throw (new ModelNotFoundException)->setModel(CustomerPin::class, [$cif]);
            }

            $tempPin = $this->tempPinGenerator->generate($cif);

            if ($tempPin === null) {
                throw new InvalidTemporaryPinException('CIF tidak valid untuk pembuatan PIN sementara.');
            }

            $now = CarbonImmutable::now();
            $previousStatus = CustomerPinStatusData::resolveStatus($customerPin);
            $wasLocked = $customerPin->locked_until !== null && $customerPin->locked_until->isFuture();
            $previousFailedAttempts = (int) $customerPin->failed_attempts;

            $customerPin->forceFill([
                'pin_hash' => null,
                'temp_pin_hash' => Hash::make($tempPin),
                'must_change_pin' => true,
                'failed_attempts' => 0,
                'locked_until' => null,
                'last_reset_by' => $actor->id,
                'last_reset_at' => $now,
            ])->save();

            ActivityLog::query()->create([
                'actor_user_id' => $actor->id,
                'actor_role_id' => $actor->role_id,
                'lobby_device_id' => null,
                'action' => 'customer_pin.reset',
                'target_type' => 'customer',
                'target_id' => $cif,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
                'metadata' => [
                    'request_id' => AssignRequestId::resolve($request),
                    'previous_status' => $previousStatus->value,
                    'was_locked' => $wasLocked,
                    'previous_failed_attempts' => $previousFailedAttempts,
                    'description' => "Mereset PIN nasabah ke PIN sementara untuk CIF {$cif}.",
                ],
            ]);

            $customerPin->setRelation('lastResetBy', $actor);

            return CustomerPinStatusData::fromModel($customerPin, $maxAttempts);
        });
    }
}
