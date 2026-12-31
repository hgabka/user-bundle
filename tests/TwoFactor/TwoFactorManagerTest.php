<?php

namespace Hgabka\UserBundle\Tests\TwoFactor;

use Hgabka\UserBundle\Tests\Fixtures\NullPersister;
use Hgabka\UserBundle\Tests\Fixtures\TwoFactorUser;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * @coversNothing
 */
class TwoFactorManagerTest extends TestCase
{
    public function testTheEntitySaysUnderWhatNameTheAppShowsTheAccount(): void
    {
        $manager = new TwoFactorManager(new NullPersister(), new EventDispatcher(), new NativeClock(), 10);
        $user = new class extends TwoFactorUser {
            public function getTotpAuthenticationUsername(): ?string
            {
                return $this->getEmail();
            }
        };
        $user->setUsername('anna')->setEmail('anna@example.com');
        $secret = $manager->generateSecret();

        $other = new TwoFactorUser()->setUsername('anna');

        // the picture of the code differs with the name in it
        $this->assertNotSame($manager->getQrCode($other, $secret, 'host'), $manager->getQrCode($user, $secret, 'host'));
        $this->assertSame($manager->getQrCode($other->setUsername('anna@example.com'), $secret, 'host'), $manager->getQrCode($user, $secret, 'host'));
    }
}
