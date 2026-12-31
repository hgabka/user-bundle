<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\TwoFactor\TwoFactorTrait;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;

class TwoFactorUser extends LifecycleUser implements TwoFactorUserInterface
{
    use TwoFactorTrait;
}
