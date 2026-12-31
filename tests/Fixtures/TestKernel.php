<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\HgabkaUserBundle;
use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Reset\ResetNotifierInterface;
use InvalidArgumentException;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The smallest application around the pages of the bundle.
 */
class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new SecurityBundle(), new TwigBundle(), new HgabkaUserBundle()];
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/hgabka-user-bundle/cache/' . static::class . '/' . $this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/hgabka-user-bundle/log';
    }

    /**
     * @throws InvalidArgumentException
     */
    public function page(): Response
    {
        return new Response('page');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'router' => ['utf8' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => false,
            'form' => ['csrf_protection' => false],
            'default_locale' => 'en',
            'translator' => ['default_path' => __DIR__ . '/none'],
            'mailer' => ['dsn' => 'null://null'],
        ]);
        $container->extension('security', [
            'password_hashers' => [LifecycleUser::class => ['algorithm' => 'plaintext']],
            'providers' => ['users' => ['id' => InMemoryUserProvider::class]],
            'firewalls' => [
                'admin' => ['pattern' => '^/admin', 'provider' => 'users', 'http_basic' => true],
                'main' => ['security' => true, 'provider' => 'users'],
            ],
        ]);
        $container->extension('twig', ['default_path' => __DIR__ . '/templates', 'strict_variables' => true]);
        $container->extension('hgabka_user', [
            'user_class' => LifecycleUser::class,
            'admin' => ['home_route' => 'home', 'login_route' => 'home', 'logout_route' => 'admin_logout'],
            'password' => ['min_length' => 8, 'require_digit' => true],
            'reset' => ['base_url' => 'https://example.com', 'requests_per_hour' => 3],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(InMemoryUserProvider::class);
        $services->set(UserManager::class, InMemoryUserManager::class)->autowire();
        $services->set(RecordingNotifier::class);
        $services->alias(ResetNotifierInterface::class, RecordingNotifier::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__ . '/../../config/routes/password_change.php');
        $routes->import(__DIR__ . '/../../config/routes/resetting.php');
        $routes->add('home', '/admin/home')->controller('kernel::page');
        $routes->add('admin_logout', '/admin/logout')->controller('kernel::page');
    }
}
