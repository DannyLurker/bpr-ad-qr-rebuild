<?php

final class QrTokenCodeGenerator
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const REGEX = '/^[0-9A-HJKMNP-TV-Z]{12}/';

    public static function generateCode()
    {
        $randomCode = self::random();

        return self::normalize($randomCode);
    }

    private static function random()
    {
        $maxIndex = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < 12; $i++) {
            $code .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $code;
    }

    private static function normalize(string $input)
    {
        $cleaned = strtoupper(str_replace(['-', ' '], '', trim($input)));

        return strtr($cleaned, [
            "I" => '1',
            "L" => '1',
            "O" => '0'
        ]);
    }
}
