<?php

namespace Hgabka\UserBundle\Tests\Security;

use Hgabka\UserBundle\Security\UserChecker;
use Hgabka\UserBundle\Tests\Fixtures\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * @coversNothing
 */
class UserCheckerTest extends TestCase
{
    public function testDisabledUserGetsATranslatedMessage(): void
    {
        foreach (['hu' => 'A fiók inaktív', 'en' => 'Account is inactive', 'de' => 'Das Konto ist deaktiviert'] as $locale => $message) {
            $translator = new Translator($locale);
            $translator->addLoader('yaml', new YamlFileLoader());
            $translator->addResource('yaml', __DIR__ . '/../../translations/messages.' . $locale . '.yaml', $locale);

            try {
                new UserChecker($translator)->checkPreAuth(new User());
                $this->fail('A disabled user got in');
            } catch (CustomUserMessageAccountStatusException $e) {
                $this->assertSame($message, $e->getMessageKey());
            }
        }
    }

    public function testEnabledUserGetsIn(): void
    {
        $this->expectNotToPerformAssertions();

        new UserChecker(new Translator('en'))->checkPreAuth(new User()->setEnabled(true));
    }
}
