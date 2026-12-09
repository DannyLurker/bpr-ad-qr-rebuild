<?php

use App\Http\Requests\Qr\QrCreateRequest;
use App\Models\TokenCif;

final class QrTokenService
{
    public function generateQr(QrCreateRequest $request, QrTokenCodeGenerator $qrTokenCodeGenerator, QrPayloadBuilder $qrPayloadBuilder, QrPngRender $qrPngRender)
    {
        $cifToken = TokenCif::query()->where("customer_cif", $request['cif'])->first();

        if ($cifToken) {
            $cifToken = $cifToken['code'];
            $qrPayload = $qrPayloadBuilder->build($cifToken['code']);
            $qrPng = $qrPngRender->renderDataUrl($qrPayload);

            return $qrPng;
        }

        $unvalidatedTokenCode = $qrTokenCodeGenerator->generateCode();

        $validatedTokenCode = $this->ensureUniqueCode($unvalidatedTokenCode, $qrTokenCodeGenerator);

        $createdCifToken = TokenCif::create([
            'code' => $validatedTokenCode,
            'customer_cif' => $request['cif'],
            'created_by' => $request->user()->id
        ]);

        $qrPayload = $qrPayloadBuilder->build($createdCifToken['code']);
        $qrPng = $qrPngRender->renderDataUrl($qrPayload);

        return $qrPng;
    }


    private function ensureUniqueCode(string $code, QrTokenCodeGenerator $qrTokenCodeGenerator): string
    {
        while (TokenCif::query()->where('code', $code)->exists()) {
            $code = $qrTokenCodeGenerator->generateCode();
        }

        return $code;
    }
}
