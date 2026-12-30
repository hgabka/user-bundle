<?php

namespace Hgabka\UserBundle\Tests\EventListener;

use Hgabka\UserBundle\EventListener\PasswordChangeRequiredListener;
use Hgabka\UserBundle\Tests\Fixtures\LifecycleUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @coversNothing
 */
class PasswordChangeRequiredListenerTest extends TestCase
{
    #[DataProvider('requests')]
    public function testOnlyThePasswordCanBeChanged(string $firewall, string $route, bool $required, ?int $status, bool $xhr = false): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getFirewallConfig')->willReturn(new FirewallConfig($firewall, 'checker'));
        $security->method('getUser')->willReturn(new LifecycleUser()->setPasswordChangeRequired($required));
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/admin/password/change');

        $request = new Request(attributes: ['_route' => $route]);
        if ($xhr) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        new PasswordChangeRequiredListener($security, $urls, 'admin', 'admin_logout')($event);

        $this->assertSame($status, $event->getResponse()?->getStatusCode());
    }

    public static function requests(): array
    {
        return [
            'redirected' => ['admin', 'sonata_admin_dashboard', true, 302],
            'ajax' => ['admin', 'sonata_admin_dashboard', true, 403, true],
            'the change page' => ['admin', 'hg_user_password_change', true, null],
            'logout' => ['admin', 'admin_logout', true, null],
            'other firewall' => ['main', 'homepage', true, null],
            'nothing to change' => ['admin', 'sonata_admin_dashboard', false, null],
        ];
    }
}
