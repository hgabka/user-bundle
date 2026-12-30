<?php

namespace Hgabka\UserBundle\Event;

use Hgabka\UserBundle\Entity\AbstractUser;

readonly class PasswordChangedEvent
{
    public function __construct(public AbstractUser $user, public bool $temporary = false)
    {
    }
}
