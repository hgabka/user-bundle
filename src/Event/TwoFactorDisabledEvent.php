<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\Entity\TwoFactorUserInterface;

readonly class TwoFactorDisabledEvent
{
    public function __construct(public TwoFactorUserInterface $user, public bool $byAdministrator = false)
    {
    }
}
