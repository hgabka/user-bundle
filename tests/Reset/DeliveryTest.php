<?php

namespace Hgabka\UserBundle\Tests\Reset;

use Hgabka\EmailBundle\Helper\MessageSender;
use Hgabka\UserBundle\Email\UserPasswordResetEmailTemplateType;
use Hgabka\UserBundle\Reset\DeferredResetRequests;
use Hgabka\UserBundle\Reset\EmailBundleResetNotifier;
use Hgabka\UserBundle\Reset\MailerResetNotifier;
use Hgabka\UserBundle\Reset\PasswordResetter;
use Hgabka\UserBundle\Tests\Fixtures\User;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\Translator;

/**
 * @coversNothing
 */
class DeliveryTest extends TestCase
{
    public function testThePlainEmailGoesToTheUser(): void
    {
        $sent = null;
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            $sent = $message;
        });

        new MailerResetNotifier($mailer, new Translator('en'), 'admin@example.com')->notify($this->user(), 'https://example.com/x', 'en');

        $this->assertSame('anna@example.com', $sent->getTo()[0]->getAddress());
        $this->assertSame('admin@example.com', $sent->getFrom()[0]->getAddress());
        $this->assertSame('https://example.com/x', $sent->getContext()['url']);
    }

    public function testTheTemplateOfTheEmailBundleGoesToTheUser(): void
    {
        $sender = $this->createMock(MessageSender::class);
        $sender->expects($this->once())->method('sendTemplateMail')->with(
            UserPasswordResetEmailTemplateType::class,
            ['url' => 'https://example.com/x', 'username' => 'anna'],
            ['to' => 'anna@example.com'],
            'hu'
        );

        new EmailBundleResetNotifier($sender)->notify($this->user(), 'https://example.com/x', 'hu');
    }

    public function testTheRecipientOfTheTemplateCannotBeChanged(): void
    {
        $type = new UserPasswordResetEmailTemplateType();
        $type->setUrl('https://example.com/?a=1&b="2"');

        $this->assertFalse($type->isToEditable() || $type->isCcEditable() || $type->isBccEditable());
        $this->assertStringContainsString('href="https://example.com/?a=1&amp;b=&quot;2&quot;"', $type->getLink());
    }

    public function testRequestsAreHandledLaterAndOnce(): void
    {
        $resetter = $this->createMock(PasswordResetter::class);
        $resetter->expects($this->once())->method('request')->with('anna', 'hu')->willThrowException(new RuntimeException('no mail server'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $requests = new DeferredResetRequests($resetter, $logger);
        $requests->add('anna', 'hu');
        $requests->handle();
        $requests->handle();
    }

    private function user(): User
    {
        return new User()->setUsername('anna')->setEmail('anna@example.com');
    }
}
