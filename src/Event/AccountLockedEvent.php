<?php

namespace Hgabka\UserBundle\Event;

readonly class AccountLockedEvent
{
    public function __construct(public object $user)
    {
    }
}
