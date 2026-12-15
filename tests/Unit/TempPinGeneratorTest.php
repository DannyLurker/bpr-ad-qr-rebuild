<?php

use App\Services\Kiosk\TempPinGenerator;

// covers: AC-3
test('temp pin generation is the six digit cif itself', function (string $cif, ?string $expectedPin): void {
    expect((new TempPinGenerator)->generate($cif))->toBe($expectedPin);
})->with([
    'six digit cif keeps leading zeros' => ['000101', '000101'],
    'longer cif produces no pin' => ['1234567890', null],
    'shorter cif produces no pin' => ['12345', null],
    'non digits produce no pin' => ['AB12-CD34', null],
    'prefixed cif produces no pin' => ['CIF 000101', null],
    'no digits produces no pin' => ['ABCDEF', null],
    'empty cif produces no pin' => ['', null],
]);
