<?php

namespace Hgabka\UserBundle\Reset;

use Hgabka\UserBundle\Entity\AbstractUser;
use InvalidArgumentException;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plain e-mail for the applications without hgabka/email-bundle.
 */
readonly class MailerResetNotifier implements ResetNotifierInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private ?string $sender,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws TransportExceptionInterface
     */
    public function notify(AbstractUser $user, string $url, string $locale): void
    {
        $email = new TemplatedEmail()
            ->to((string) $user->getEmail())
            ->subject($this->translator->trans('hg_user.email.subject', locale: $locale))
            ->htmlTemplate('@HgabkaUser/email/reset.html.twig')
            ->context(['url' => $url, 'username' => $user->getUsername()])
            ->locale($locale);

        if (null !== $this->sender) {
            $email->from($this->sender);
        }

        $this->mailer->send($email);
    }
}
