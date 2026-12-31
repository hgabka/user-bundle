<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;

readonly class TwoFactorEnabledEvent
{
    public function __construct(public TwoFactorUserInterface $user)
    {
    }
}
