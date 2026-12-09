<?php

namespace App\Http\Controllers\Qr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Qr\QrCreateRequest;
use Illuminate\Http\Request;
use QrPayloadBuilder;
use QrPngRender;
use QrTokenCodeGenerator;
use QrTokenService;

class GenerateQrController extends Controller
{

    public function __invoke(
        QrCreateRequest $request,
        QrTokenService $qrTokenService,
        QrTokenCodeGenerator $qrTokenCodeGenerator,
        QrPayloadBuilder $qrPayloadBuilder,
        QrPngRender $qrPngRender
    ) {
        $validated = $request->validated();

        $qrPng = $qrTokenService->generateQr($validated['cif'], $qrTokenCodeGenerator, $qrPayloadBuilder, $qrPngRender);

        return $this->apiCreated(['qrPng' => $qrPng], "QR PNG created successfully");
    }
}
