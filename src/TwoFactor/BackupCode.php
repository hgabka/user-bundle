<?php

namespace Hgabka\UserBundle\TwoFactor;

use Random\RandomException;
use SensitiveParameter;

/**
 * A code used instead of the app, once. Random enough (50 bits) to be stored with a fast hash.
 */
final readonly class BackupCode
{
    /** no 0/o, 1/l/i: they are typed from paper */
    private const string ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    private const int LENGTH = 10;

    /**
     * @throws RandomException
     *
     * @return string as shown to the user: xxxxx-xxxxx
     */
    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($code, self::LENGTH / 2));
    }

    public static function hash(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', strtolower((string) preg_replace('/[\s-]+/', '', $code)));
    }
}
