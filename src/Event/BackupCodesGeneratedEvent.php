<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;

readonly class BackupCodesGeneratedEvent
{
    public function __construct(public TwoFactorUserInterface $user)
    {
    }
}
