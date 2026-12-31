<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\Entity\TwoFactorUserInterface;

readonly class TwoFactorEnabledEvent
{
    public function __construct(public TwoFactorUserInterface $user)
    {
    }
}
