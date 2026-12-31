<?php

namespace Hgabka\UserBundle\EventListener;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\UserBundle\Entity\LastLoginUserInterface;
use Psr\Clock\ClockInterface;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

readonly class LastLoginListener
{
    public function __construct(private EntityManagerInterface $entityManager, private ClockInterface $clock)
    {
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws ORMException
     */
    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        // the password alone is not a login yet when a code is asked for too
        if ($event->getAuthenticatedToken() instanceof TwoFactorTokenInterface) {
            return;
        }

        $user = $event->getUser();
        if ($user instanceof LastLoginUserInterface) {
            $user->setLastLogin($this->clock->now());
            $this->entityManager->flush();
        }
    }
}
