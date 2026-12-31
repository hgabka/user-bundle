<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\Entity\TwoFactorUserInterface;

readonly class BackupCodesGeneratedEvent
{
    public function __construct(public TwoFactorUserInterface $user)
    {
    }
}
