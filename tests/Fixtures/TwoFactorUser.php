<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\Entity\TwoFactorTrait;
use Hgabka\UserBundle\Entity\TwoFactorUserInterface;

class TwoFactorUser extends LifecycleUser implements TwoFactorUserInterface
{
    use TwoFactorTrait;
}
