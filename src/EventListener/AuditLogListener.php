<?php

namespace Hgabka\UserBundle\EventListener;

use Hgabka\LoggerBundle\Event\LogActionEvent;
use Hgabka\UserBundle\Event\AccountLockedEvent;
use Hgabka\UserBundle\Event\AccountUnlockedEvent;
use Hgabka\UserBundle\Event\BackupCodesGeneratedEvent;
use Hgabka\UserBundle\Event\PasswordChangedEvent;
use Hgabka\UserBundle\Event\PasswordResetRequestedEvent;
use Hgabka\UserBundle\Event\TwoFactorDisabledEvent;
use Hgabka\UserBundle\Event\TwoFactorEnabledEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Writes the password changes into the action log of hgabka/logger-bundle. Never a password or a token.
 */
readonly class AuditLogListener
{
    public function __construct(private EventDispatcherInterface $eventDispatcher)
    {
    }

    #[AsEventListener]
    public function onPasswordChanged(PasswordChangedEvent $event): void
    {
        $this->log($event->temporary ? 'temporary password set' : 'password changed', $event->user);
    }

    #[AsEventListener]
    public function onAccountLocked(AccountLockedEvent $event): void
    {
        $this->log('account locked', $event->user);
    }

    #[AsEventListener]
    public function onAccountUnlocked(AccountUnlockedEvent $event): void
    {
        $this->log('account unlocked', $event->user);
    }

    #[AsEventListener]
    public function onPasswordResetRequested(PasswordResetRequestedEvent $event): void
    {
        $this->log('password reset requested', $event->user);
    }

    #[AsEventListener]
    public function onTwoFactorEnabled(TwoFactorEnabledEvent $event): void
    {
        $this->log('two factor enabled', $event->user);
    }

    #[AsEventListener]
    public function onTwoFactorDisabled(TwoFactorDisabledEvent $event): void
    {
        $this->log($event->byAdministrator ? 'two factor reset by administrator' : 'two factor disabled', $event->user);
    }

    #[AsEventListener]
    public function onBackupCodesGenerated(BackupCodesGeneratedEvent $event): void
    {
        $this->log('two factor backup codes generated', $event->user);
    }

    private function log(string $type, object $user): void
    {
        $logEvent = new LogActionEvent();
        $logEvent->setType($type)->setObject($user)->setLogRequestData(false);

        $this->eventDispatcher->dispatch($logEvent, LogActionEvent::EVENT_LOG);
    }
}
