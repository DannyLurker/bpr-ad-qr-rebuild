<?php

use App\Services\Qr\BulkQrLineParser;

// covers: AC-3, AC-4
test('bulk line parser handles BOM, mixed line breaks, blank lines, invisible spaces, duplicates, and invalid rows', function () {
    $parser = new BulkQrLineParser;

    $content = "\xEF\xBB\xBF"
        ."\r\n"                              // line 1: blank
        ."000001\r\n"                        // line 2: valid
        ."\u{00A0}000002\u{200B}\n"          // line 3: valid after invisible trim
        ."12345\r"                           // line 4: invalid
        ."000001\n"                          // line 5: duplicate
        ."000003,000004\n"                   // line 6: invalid, commas are not separators
        ."  abcdefghijklmnopqrstuvwxyz0123456789  \n"; // line 7: invalid, truncated

    $result = $parser->parse($content);

    expect($result->totalLines)->toBe(6)
        ->and($result->validCount)->toBe(2)
        ->and($result->invalidCount)->toBe(3)
        ->and($result->duplicateCount)->toBe(1)
        ->and($result->validCifs)->toBe(['000001', '000002'])
        ->and($result->results)->toBe([
            ['line_number' => 4, 'value' => '12345', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 6, 'value' => '000003,000004', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 7, 'value' => 'abcdefghijklmnopqrstuvwxyz012...', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 2, 'value' => '000001', 'status' => 'valid', 'reason' => null],
            ['line_number' => 3, 'value' => '000002', 'status' => 'valid', 'reason' => null],
        ]);
});

// covers: AC-3
test('bulk line parser accepts exactly 1000 non blank lines and exactly 200 unique valid CIFs', function () {
    $parser = new BulkQrLineParser;

    $unique = [];
    for ($i = 0; $i < 200; $i++) {
        $unique[] = sprintf('%06d', $i);
    }

    $exactlyUnique = $parser->parse(implode("\n", $unique));

    expect($exactlyUnique->validCount)->toBe(200)
        ->and($exactlyUnique->duplicateCount)->toBe(0);

    $lines = array_merge($unique, array_fill(0, 800, '000000'));
    $exactlyThousand = $parser->parse(implode("\n", $lines));

    expect($exactlyThousand->totalLines)->toBe(1000)
        ->and($exactlyThousand->validCount)->toBe(200)
        ->and($exactlyThousand->duplicateCount)->toBe(800);
});

// covers: AC-3
test('bulk line parser preserves leading zeros and counts zero valid CIFs without throwing', function () {
    $parser = new BulkQrLineParser;

    $result = $parser->parse("001285\nabc\n001285");

    expect($result->validCifs)->toBe(['001285'])
        ->and($result->validCount)->toBe(1)
        ->and($result->duplicateCount)->toBe(1);

    $noneValid = $parser->parse("abc\n123");

    expect($noneValid->validCount)->toBe(0)
        ->and($noneValid->validCifs)->toBe([])
        ->and($noneValid->results)->toHaveCount(2);
});

// covers: AC-3
test('bulk line parser trims FEFF and invisible spaces around valid CIFs and keeps repeated invalid rows', function () {
    $parser = new BulkQrLineParser;

    $content = "000009\n"
        ."\u{FEFF}000010\u{00A0}\n"
        ."\u{200B}000011\t\n"
        ."abc\n"
        ."abc\n"
        .str_repeat('é', 40);

    $result = $parser->parse($content);

    expect($result->validCifs)->toBe(['000009', '000010', '000011'])
        ->and($result->invalidCount)->toBe(3)
        ->and($result->duplicateCount)->toBe(0)
        ->and($result->totalLines)->toBe(6)
        ->and($result->results)->toBe([
            ['line_number' => 4, 'value' => 'abc', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 5, 'value' => 'abc', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 6, 'value' => str_repeat('é', 29).'...', 'status' => 'invalid', 'reason' => 'Harus tepat 6 digit angka.'],
            ['line_number' => 1, 'value' => '000009', 'status' => 'valid', 'reason' => null],
            ['line_number' => 2, 'value' => '000010', 'status' => 'valid', 'reason' => null],
            ['line_number' => 3, 'value' => '000011', 'status' => 'valid', 'reason' => null],
        ]);
});
