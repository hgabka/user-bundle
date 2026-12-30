<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Reset\ResetNotifierInterface;

class RecordingNotifier implements ResetNotifierInterface
{
    /** @var list<string> */
    public static array $urls = [];

    public function notify(AbstractUser $user, string $url, string $locale): void
    {
        self::$urls[] = $url;
    }
}
