<?php

namespace Hgabka\UserBundle\Reset;

use Hgabka\UserBundle\Entity\AbstractUser;

/**
 * Delivers the reset link to the user.
 */
interface ResetNotifierInterface
{
    public function notify(AbstractUser $user, string $url, string $locale): void;
}
