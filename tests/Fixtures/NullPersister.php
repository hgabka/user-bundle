<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Scheb\TwoFactorBundle\Model\PersisterInterface;

/** the users of the tests live in memory */
readonly class NullPersister implements PersisterInterface
{
    public function persist(object $user): void
    {
    }
}
