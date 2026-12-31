<?php

namespace Hgabka\UserBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\UserBundle\TwoFactor\BackupCode;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use SensitiveParameter;

trait TwoFactorTrait
{
    #[ORM\Column(name: 'totp_secret', type: Types::STRING, length: 128, nullable: true)]
    protected ?string $totpSecret = null;

    /**
     * @var null|list<string>
     */
    #[ORM\Column(name: 'backup_codes', type: Types::JSON, nullable: true)]
    protected ?array $backupCodes = null;

    public function isTwoFactorEnabled(): bool
    {
        return null !== $this->totpSecret && '' !== $this->totpSecret;
    }

    public function getTotpSecret(): ?string
    {
        return $this->totpSecret;
    }

    public function setTotpSecret(#[SensitiveParameter] ?string $secret): static
    {
        $this->totpSecret = $secret;

        return $this;
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return $this->isTwoFactorEnabled();
    }

    public function getTotpAuthenticationUsername(): ?string
    {
        return $this->getUserIdentifier();
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        // what the authenticator apps know: 6 digits, every 30 seconds
        return $this->isTwoFactorEnabled() ? new TotpConfiguration((string) $this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6) : null;
    }

    public function getBackupCodeHashes(): array
    {
        return $this->backupCodes ?? [];
    }

    public function setBackupCodeHashes(array $hashes): static
    {
        $this->backupCodes = [] === $hashes ? null : $hashes;

        return $this;
    }

    public function isBackupCode(#[SensitiveParameter] string $code): bool
    {
        return in_array(BackupCode::hash($code), $this->getBackupCodeHashes(), true);
    }

    public function invalidateBackupCode(#[SensitiveParameter] string $code): void
    {
        $this->setBackupCodeHashes(array_values(array_diff($this->getBackupCodeHashes(), [BackupCode::hash($code)])));
    }
}
