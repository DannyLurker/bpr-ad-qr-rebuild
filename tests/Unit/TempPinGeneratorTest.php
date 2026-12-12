<?php

use App\Services\Kiosk\TempPinGenerator;

// covers: AC-3
test('temp pin generation keeps the last six digits and left pads shorter cifs', function (string $cif, ?string $expectedPin): void {
    expect((new TempPinGenerator)->generate($cif))->toBe($expectedPin);
})->with([
    'six digit cif keeps leading zeros' => ['000101', '000101'],
    'longer cif uses its last six digits' => ['1234567890', '567890'],
    'shorter cif is left padded with zeros' => ['12345', '012345'],
    'non digits are stripped' => ['AB12-CD34', '001234'],
    'spaces and prefixes are stripped' => ['CIF 000101', '000101'],
    'no digits produces no pin' => ['ABCDEF', null],
    'empty cif produces no pin' => ['', null],
]);
