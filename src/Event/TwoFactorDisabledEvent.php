<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;

readonly class TwoFactorDisabledEvent
{
    public function __construct(public TwoFactorUserInterface $user, public bool $byAdministrator = false)
    {
    }
}
