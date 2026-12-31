<?php

namespace Hgabka\UserBundle\TwoFactor;

use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A user who can log in with a second factor: an authenticator app and backup codes. Needs scheb/2fa-totp and
 * scheb/2fa-backup-code.
 */
interface TwoFactorUserInterface extends UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface, BackupCodeInterface
{
    public function isTwoFactorEnabled(): bool;

    public function getTotpSecret(): ?string;

    public function setTotpSecret(?string $secret): static;

    /**
     * @return list<string> the hashes of the backup codes not used yet
     */
    public function getBackupCodeHashes(): array;

    /**
     * @param list<string> $hashes
     */
    public function setBackupCodeHashes(array $hashes): static;
}
