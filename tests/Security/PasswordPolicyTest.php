<?php

namespace Hgabka\UserBundle\Tests\Security;

use Hgabka\UserBundle\Security\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class PasswordPolicyTest extends TestCase
{
    public function testOnlyTheLengthByDefault(): void
    {
        $policy = new PasswordPolicy();

        $this->assertSame(['length'], $policy->getRules());
        $this->assertSame([], $policy->getViolations('aaaaaaaaaaaa'));
        $this->assertSame(['length'], $policy->getViolations('aaaaaaaaaaa'));
        $this->assertSame(['length'], $policy->getViolations(str_repeat('a', 129)));
    }

    #[DataProvider('passwords')]
    public function testCharacterKinds(string $password, array $violations): void
    {
        $this->assertSame($violations, new PasswordPolicy(8, true, true, true, true)->getViolations($password));
    }

    public static function passwords(): array
    {
        return [
            'all of them' => ['Abcdef1!', []],
            'accented letters count' => ['ÁRVÍZtű1?', []],
            'no capital, no digit' => ['abcdefg!', ['uppercase', 'digit']],
            'a space is not special' => ['Abcde 12', ['special']],
            'no small letter' => ['ABCDEF1!', ['lowercase']],
        ];
    }

    public function testListedSpecialCharacters(): void
    {
        $policy = new PasswordPolicy(8, special: true, specialCharacters: '!# §');

        $this->assertSame(['!', '#', '§'], $policy->getSpecialCharacters());
        $this->assertSame([], $policy->getViolations('abcdefg§'));
        $this->assertSame(['special'], $policy->getViolations('abcdefg?'));
        $this->assertSame('special_of', $policy->getTranslationName('special'));
        $this->assertSame('! # §', $policy->getTranslationParameters()['%characters%']);
    }

    #[DataProvider('emptyLists')]
    public function testWithoutAListAnySymbolIsSpecial(?string $characters): void
    {
        $policy = new PasswordPolicy(8, special: true, specialCharacters: $characters);

        $this->assertSame([], $policy->getViolations('abcdefg?'));
        $this->assertSame([], $policy->getViolations('abcdefg€'));
        $this->assertSame('special', $policy->getTranslationName('special'));
    }

    public static function emptyLists(): array
    {
        return [[null], [''], ['  ']];
    }
}
