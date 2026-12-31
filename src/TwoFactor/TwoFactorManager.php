<?php

namespace Hgabka\UserBundle\TwoFactor;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Hgabka\UserBundle\Entity\TwoFactorUserInterface;
use Hgabka\UserBundle\Event\BackupCodesGeneratedEvent;
use Hgabka\UserBundle\Event\TwoFactorDisabledEvent;
use Hgabka\UserBundle\Event\TwoFactorEnabledEvent;
use InvalidArgumentException;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Random\RandomException;
use Scheb\TwoFactorBundle\Model\PersisterInterface;
use SensitiveParameter;

/**
 * Turns the second factor of a user on and off.
 */
readonly class TwoFactorManager
{
    public function __construct(
        private PersisterInterface $persister,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
        private int $backupCodeCount,
    ) {
    }

    /**
     * @throws RandomException
     */
    public function generateSecret(): string
    {
        return Base32::encodeUpperUnpadded(random_bytes(20));
    }

    /**
     * @param string $issuer the name of the application in the app
     *
     * @throws InvalidArgumentException
     *
     * @return string the QR code of the secret as a data: URI
     */
    public function getQrCode(TwoFactorUserInterface $user, #[SensitiveParameter] string $secret, string $issuer): string
    {
        // a colon separates the issuer from the account in the URI of the apps
        $label = str_replace(':', '', (string) $user->getTotpAuthenticationUsername());
        $issuer = str_replace(':', '', $issuer);
        $totp = $this->totp($secret);
        if ('' !== $label) {
            $totp->setLabel($label);
        }
        if ('' !== $issuer) {
            $totp->setIssuer($issuer);
        }

        return new Builder(writer: new SvgWriter(), data: $totp->getProvisioningUri(), size: 220, margin: 0)->build()->getDataUri();
    }

    /**
     * Whether the code of the app belongs to the secret.
     *
     * @throws InvalidArgumentException
     */
    public function isValidCode(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code): bool
    {
        $code = (string) preg_replace('/\s+/', '', $code);

        return '' !== $code && $this->totp($secret)->verify($code, null, 15);
    }

    /**
     * @throws RandomException
     *
     * @return list<string> the backup codes: they can be read now only
     */
    public function enable(TwoFactorUserInterface $user, #[SensitiveParameter] string $secret): array
    {
        $user->setTotpSecret($secret);
        $codes = $this->newBackupCodes($user);
        $this->eventDispatcher->dispatch(new TwoFactorEnabledEvent($user));

        return $codes;
    }

    /**
     * @throws RandomException
     *
     * @return list<string>
     */
    public function regenerateBackupCodes(TwoFactorUserInterface $user): array
    {
        $codes = $this->newBackupCodes($user);
        $this->eventDispatcher->dispatch(new BackupCodesGeneratedEvent($user));

        return $codes;
    }

    /**
     * @param bool $byAdministrator not by the user themselves, e.g. after a lost phone
     */
    public function disable(TwoFactorUserInterface $user, bool $byAdministrator = false): void
    {
        $user->setTotpSecret(null);
        $user->setBackupCodeHashes([]);
        $this->persister->persist($user);
        $this->eventDispatcher->dispatch(new TwoFactorDisabledEvent($user, $byAdministrator));
    }

    /**
     * @throws InvalidArgumentException
     */
    private function totp(#[SensitiveParameter] string $secret): TOTP
    {
        if ('' === $secret) {
            throw new InvalidArgumentException('The secret is empty.');
        }

        return TOTP::create($secret, clock: $this->clock);
    }

    /**
     * @throws RandomException
     *
     * @return list<string>
     */
    private function newBackupCodes(TwoFactorUserInterface $user): array
    {
        $codes = [];
        for ($i = 0; $i < $this->backupCodeCount; ++$i) {
            $codes[] = BackupCode::generate();
        }
        $user->setBackupCodeHashes(array_map(BackupCode::hash(...), $codes));
        $this->persister->persist($user);

        return $codes;
    }
}
