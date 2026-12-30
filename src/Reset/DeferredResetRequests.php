<?php

namespace Hgabka\UserBundle\Reset;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Throwable;

/**
 * The requests are handled after the response was sent, so its duration does not tell
 * whether the account exists.
 */
class DeferredResetRequests
{
    /** @var list<array{string, string}> */
    private array $requests = [];

    public function __construct(private readonly PasswordResetter $resetter, private readonly LoggerInterface $logger)
    {
    }

    public function add(string $usernameOrEmail, string $locale): void
    {
        $this->requests[] = [$usernameOrEmail, $locale];
    }

    #[AsEventListener(event: 'kernel.terminate')]
    public function handle(): void
    {
        $requests = $this->requests;
        $this->requests = [];

        foreach ($requests as [$usernameOrEmail, $locale]) {
            try {
                $this->resetter->request($usernameOrEmail, $locale);
            } catch (Throwable $e) {
                $this->logger->error('The password reset e-mail could not be sent: ' . $e->getMessage(), ['exception' => $e]);
            }
        }
    }
}
