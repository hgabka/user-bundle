<?php

namespace Hgabka\UserBundle\Event;

readonly class AccountUnlockedEvent
{
    public function __construct(public object $user)
    {
    }
}
