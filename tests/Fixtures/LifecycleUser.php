<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\Entity\PasswordLifecycleTrait;
use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use Hgabka\UserBundle\Entity\PasswordResetTrait;
use Hgabka\UserBundle\Entity\PasswordResetUserInterface;

class LifecycleUser extends User implements PasswordLifecycleUserInterface, PasswordResetUserInterface
{
    use PasswordLifecycleTrait;

    use PasswordResetTrait;
}
