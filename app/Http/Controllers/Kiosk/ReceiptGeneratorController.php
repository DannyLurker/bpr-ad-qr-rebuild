<?php

namespace App\Http\Controllers\Kiosk;

use App\Enums\KioskCustomerStage;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Kiosk\KioskCustomerSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReceiptGeneratorController extends Controller
{
    public function __construct(private readonly KioskCustomerSession $customerSession) {}

    public function __invoke(Request $request): Response
    {
        $state = $this->customerSession->read($request);
        $expiredNotice = false;

        if ($state !== null && $this->customerSession->hasExpired($state)) {
            $this->customerSession->clear($request);
            $state = null;
            $expiredNotice = true;
        }

        $qrCode = $request->query('qr');
        $qrCode = is_string($qrCode) && preg_match('/\A[0-9A-HJKMNP-TV-Z]{12}\z/i', $qrCode) === 1
            ? strtoupper($qrCode)
            : null;

        return Inertia::render('kiosk/ReceiptGenerator', [
            'kiosk_state' => [
                'step' => $state?->step() ?? 'idle',
                'masked_name' => $state?->maskedName,
                'account_count' => $state?->accountCount,
                'transaction_type' => $state?->transactionType?->value,
            ],
            'customer' => null,
            'availability' => $state?->stage === KioskCustomerStage::Verified ? 'unavailable' : null,
            'qr_code' => $qrCode,
            'pin_max_failed_attempts' => Setting::current()->pin_max_failed_attempts,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
            'last_activity_at' => $state?->lastActivityAt,
            'expired_notice' => $expiredNotice,
        ]);
    }
}
