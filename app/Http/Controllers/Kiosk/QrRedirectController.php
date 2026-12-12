<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

final class QrRedirectController extends Controller
{
    public function __invoke(string $code): RedirectResponse
    {
        abort_unless(preg_match('/\A[0-9A-HJKMNP-TV-Z]{12}\z/', $code) === 1, 404);

        return redirect()->route('kiosk.receipt-generator', ['qr' => $code]);
    }
}
