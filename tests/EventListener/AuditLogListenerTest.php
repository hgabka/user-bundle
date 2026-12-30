<?php

namespace Hgabka\UserBundle\Tests\EventListener;

use Hgabka\LoggerBundle\Event\LogActionEvent;
use Hgabka\UserBundle\Event\PasswordChangedEvent;
use Hgabka\UserBundle\Event\PasswordResetRequestedEvent;
use Hgabka\UserBundle\EventListener\AuditLogListener;
use Hgabka\UserBundle\Tests\Fixtures\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * @coversNothing
 */
class AuditLogListenerTest extends TestCase
{
    public function testThePasswordEventsAreLoggedWithoutRequestData(): void
    {
        $logged = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(LogActionEvent::EVENT_LOG, static function (LogActionEvent $event) use (&$logged): void {
            $logged[] = [$event->getType(), $event->getLogRequestData()];
        });
        $listener = new AuditLogListener($dispatcher);

        $listener->onPasswordChanged(new PasswordChangedEvent(new User()));
        $listener->onPasswordChanged(new PasswordChangedEvent(new User(), true));
        $listener->onPasswordResetRequested(new PasswordResetRequestedEvent(new User()));

        $this->assertSame([['password changed', false], ['temporary password set', false], ['password reset requested', false]], $logged);
    }
}
