<?php

namespace Hgabka\UserBundle\Email;

use Hgabka\EmailBundle\Annotation\TemplateVar;
use Hgabka\EmailBundle\Model\AbstractEmailTemplateType;
use InvalidArgumentException;

/**
 * The recipient is always the owner of the account: neither it nor copies can be set in the admin.
 */
class UserPasswordResetEmailTemplateType extends AbstractEmailTemplateType
{
    private string $url = '';

    private string $username = '';

    #[TemplateVar(label: 'hg_user.email.variable.url', placeholder: 'url', sample: 'https://example.com/resetting/token')]
    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    #[TemplateVar(label: 'hg_user.email.variable.link', placeholder: 'link', sample: 'https://example.com/resetting/token')]
    public function getLink(): string
    {
        $url = htmlspecialchars($this->url);

        return sprintf('<a href="%s">%s</a>', $url, $url);
    }

    #[TemplateVar(label: 'hg_user.email.variable.username', placeholder: 'username', sample: 'kovacs.anna')]
    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getDefaultSubject(): string
    {
        return $this->trans('hg_user.email.subject');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getDefaultTextContent(): string
    {
        return $this->trans('hg_user.email.intro') . "\n\n%%url%%\n\n" . $this->trans('hg_user.email.outro');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getDefaultHtmlContent(): string
    {
        return '<p>' . $this->trans('hg_user.email.intro') . '</p><p>%%link%%</p><p>' . $this->trans('hg_user.email.outro') . '</p>';
    }

    public function isToEditable(): bool
    {
        return false;
    }

    public function isCcEditable(): bool
    {
        return false;
    }

    public function isBccEditable(): bool
    {
        return false;
    }
}
