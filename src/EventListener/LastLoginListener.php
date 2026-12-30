<?php

namespace Hgabka\UserBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\UserBundle\Entity\LastLoginUserInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

readonly class LastLoginListener
{
    public function __construct(private EntityManagerInterface $entityManager, private ClockInterface $clock)
    {
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof LastLoginUserInterface) {
            $user->setLastLogin($this->clock->now());
            $this->entityManager->flush();
        }
    }
}
