<?php

namespace Hgabka\UserBundle\Security;

/**
 * What a password chosen by a user has to contain.
 */
readonly class PasswordPolicy
{
    public const int MAX_LENGTH = 128;

    public function __construct(
        private int $minLength = 12,
        private bool $lowercase = false,
        private bool $uppercase = false,
        private bool $digit = false,
        private bool $special = false,
    ) {
    }

    public function getMinLength(): int
    {
        return $this->minLength;
    }

    /**
     * @return list<string> the rules in force: length, lowercase, uppercase, digit, special
     */
    public function getRules(): array
    {
        return array_values(array_filter([
            'length',
            $this->lowercase ? 'lowercase' : null,
            $this->uppercase ? 'uppercase' : null,
            $this->digit ? 'digit' : null,
            $this->special ? 'special' : null,
        ]));
    }

    /**
     * @return list<string> the rules the password does not meet
     */
    public function getViolations(string $password): array
    {
        return array_values(array_filter($this->getRules(), fn (string $rule): bool => !match ($rule) {
            'length' => mb_strlen($password) >= $this->minLength && mb_strlen($password) <= self::MAX_LENGTH,
            'lowercase' => 1 === preg_match('/\p{Ll}/u', $password),
            'uppercase' => 1 === preg_match('/\p{Lu}/u', $password),
            'digit' => 1 === preg_match('/\d/u', $password),
            default => 1 === preg_match('/[^\p{L}\d\s]/u', $password),
        }));
    }
}
