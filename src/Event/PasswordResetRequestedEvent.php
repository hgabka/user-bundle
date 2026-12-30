<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\Entity\AbstractUser;

readonly class PasswordResetRequestedEvent
{
    public function __construct(public AbstractUser $user)
    {
    }
}
