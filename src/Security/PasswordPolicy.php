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
        private ?string $specialCharacters = null,
    ) {
    }

    /**
     * @return list<string> the only characters accepted as special ones; empty: anything but letters, digits and spaces
     */
    public function getSpecialCharacters(): array
    {
        return mb_str_split(preg_replace('/\s+/u', '', (string) $this->specialCharacters) ?? '');
    }

    /**
     * The name of the rule in the translations: a list of special characters has texts of its own.
     */
    public function getTranslationName(string $rule): string
    {
        return 'special' === $rule && [] !== $this->getSpecialCharacters() ? 'special_of' : $rule;
    }

    /**
     * @return array<string, int|string> the placeholders of the translations of the rules
     */
    public function getTranslationParameters(): array
    {
        return ['%length%' => $this->minLength, '%characters%' => implode(' ', $this->getSpecialCharacters())];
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
            default => $this->hasSpecialCharacter($password),
        }));
    }

    private function hasSpecialCharacter(string $password): bool
    {
        $accepted = $this->getSpecialCharacters();

        return [] === $accepted
            ? 1 === preg_match('/[^\p{L}\d\s]/u', $password)
            : [] !== array_intersect(mb_str_split($password), $accepted);
    }
}
