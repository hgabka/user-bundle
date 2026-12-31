<?php

namespace Hgabka\UserBundle\Reset;

use Exception;
use Hgabka\EmailBundle\Helper\MessageSender;
use Hgabka\UserBundle\Email\UserPasswordResetEmailTemplateType;
use Hgabka\UserBundle\Entity\AbstractUser;

/**
 * Sends the e-mail template that can be edited in the admin of hgabka/email-bundle.
 */
readonly class EmailBundleResetNotifier implements ResetNotifierInterface
{
    public function __construct(private MessageSender $messageSender)
    {
    }

    /**
     * @throws Exception
     */
    public function notify(AbstractUser $user, string $url, string $locale): void
    {
        $this->messageSender->sendTemplateMail(
            UserPasswordResetEmailTemplateType::class,
            ['url' => $url, 'username' => (string) $user->getUsername()],
            ['to' => (string) $user->getEmail()],
            $locale
        );
    }
}
