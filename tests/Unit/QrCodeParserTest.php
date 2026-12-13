<?php

use App\Services\Kiosk\QrCodeParser;
use Illuminate\Validation\ValidationException;

test('QR parsing canonicalizes a code from a URL or scanned string', function () {
    $parser = new QrCodeParser;

    expect($parser->parse('7gx2m9k4pqaz'))->toBe('7GX2M9K4PQAZ')
        ->and($parser->parse('https://bpr-ad.local/q/7gx2m9k4pqaz/?source=kiosk#scan'))
        ->toBe('7GX2M9K4PQAZ')
        ->and($parser->parse('https://bpr-ad.local/q//7gx2m9k4pqaz///'))
        ->toBe('7GX2M9K4PQAZ');
});

test('QR parsing rejects malformed, typed account, and typed CIF values', function () {
    $parser = new QrCodeParser;

    foreach ([
        'not-a-code',
        '123456789012',
        '1001000101',
        '000101',
        '7GX2M9K4PQAI',
        '7GX2M9K4PQAZ-and-more',
    ] as $value) {
        expect($parser->parse($value))->toBeNull();
    }
});

test('QR parsing validates missing, non-string, and oversized values', function () {
    $parser = new QrCodeParser;

    foreach ([null, ['7GX2M9K4PQAZ'], str_repeat('x', 513)] as $value) {
        expect(fn () => $parser->parse($value))
            ->toThrow(ValidationException::class);
    }
});
