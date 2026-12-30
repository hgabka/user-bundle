<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The user of an admin with everything the bundle offers: a name, the last login, temporary passwords and password
 * reset. The entity of the project extends it and adds its own fields.
 */
abstract class AbstractAdminUser extends AbstractUser implements PasswordLifecycleUserInterface, PasswordResetUserInterface, LastLoginUserInterface, LoginLockUserInterface
{
    use LoginLockTrait;

    use PasswordLifecycleTrait;

    use PasswordResetTrait;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $name = null;

    #[ORM\Column(name: 'last_login', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?DateTimeImmutable $lastLogin = null;

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getLastLogin(): ?DateTimeImmutable
    {
        return $this->lastLogin;
    }

    public function setLastLogin(?DateTimeImmutable $lastLogin): static
    {
        $this->lastLogin = $lastLogin;

        return $this;
    }
}
