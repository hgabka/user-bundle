<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Reset\ResetNotifierInterface;
use Psr\Log\NullLogger;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An admin and a frontend with scheb/2fa-bundle; the environment says how the second factor is configured:
 * "optional", "required", "disabled". "localized" is "required" with more languages: the default one without a prefix, the others with it.
 */
class TwoFactorKernel extends TestKernel
{
    /** what the languages put in front of an address; the default one puts nothing */
    private const array PREFIXES = ['hu' => '', 'sk' => '/sk', 'pt_BR' => '/pt_BR'];

    public function registerBundles(): iterable
    {
        return [...parent::registerBundles(), new SchebTwoFactorBundle()];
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

        $firewall = static fn (string $prefix, string $loginPath, string $home): array => [
            'provider' => 'users',
            'form_login' => ['login_path' => $loginPath, 'check_path' => $loginPath, 'default_target_path' => $home],
            'logout' => ['path' => 'hg_user' === $prefix ? 'admin_logout' : $prefix . '/logout'],
            'two_factor' => 'hg_user' === $prefix
                ? ['auth_form_path' => 'hg_user_2fa_login', 'check_path' => 'hg_user_2fa_check', 'default_target_path' => $home]
                : ['auth_form_path' => $prefix . '/2fa', 'check_path' => $prefix . '/2fa_check', 'default_target_path' => $home],
        ];
        $container->extension('security', [
            'password_hashers' => [LifecycleUser::class => ['algorithm' => 'plaintext']],
            'providers' => ['users' => ['id' => InMemoryUserProvider::class]],
            'firewalls' => [
                'admin' => ['pattern' => '^(/[^/]+)?/admin'] + ($this->isLocalized()
                    // route names: the addresses differ language by language
                    ? $firewall('hg_user', 'admin_login', 'admin_home')
                    : $firewall('/admin', '/admin/login', '/admin/home')),
                'main' => $firewall('', '/login', '/home'),
            ],
        ] + ($this->isLocalized() ? ['access_control' => [
            ['route' => 'admin_login', 'roles' => 'PUBLIC_ACCESS'],
            ['route' => 'hg_user_2fa_login', 'roles' => 'IS_AUTHENTICATED_2FA_IN_PROGRESS'],
            ['route' => 'hg_user_2fa_check', 'roles' => 'IS_AUTHENTICATED_2FA_IN_PROGRESS'],
            ['path' => '^(/[^/]+)?/admin', 'roles' => 'ROLE_USER'],
        ]] : []));
        $container->extension('scheb_two_factor', ['persister' => NullPersister::class]);
        $container->extension('twig', ['default_path' => __DIR__ . '/templates', 'strict_variables' => true]);

        $settings = ['enabled' => 'disabled' !== $this->environment, 'required' => 'required' === $this->environment || $this->isLocalized()];
        $container->extension('hgabka_user', [
            'user_class' => TwoFactorUser::class,
            'admin' => ['home_route' => 'admin_home', 'login_route' => 'admin_home', 'logout_route' => 'admin_logout'],
            'password' => ['min_length' => 8],
            'reset' => ['base_url' => 'https://example.com'],
            'two_factor' => $settings + ['issuer' => 'Test', 'frontend' => $settings + ['home_route' => 'home']],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(InMemoryUserProvider::class);
        $services->set(NullPersister::class);
        $services->set(UserManager::class, InMemoryUserManager::class)->autowire();
        $services->set(RecordingNotifier::class);
        $services->alias(ResetNotifierInterface::class, RecordingNotifier::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        if ($this->isLocalized()) {
            foreach (['password_change', 'two_factor'] as $file) {
                $routes->import(__DIR__ . '/../../config/routes/' . $file . '.php')->prefix(self::PREFIXES);
            }
            foreach (['admin_home' => '/admin/home', 'admin_login' => '/admin/login', 'admin_logout' => '/admin/logout'] as $name => $path) {
                $routes->add($name, array_map(static fn (string $prefix): string => $prefix . $path, self::PREFIXES))->controller('kernel::page');
            }

            return;
        }

        $routes->import(__DIR__ . '/../../config/routes/password_change.php');
        $routes->import(__DIR__ . '/../../config/routes/two_factor.php');
        $routes->import(__DIR__ . '/../../config/routes/two_factor_frontend.php');
        foreach (['admin_home' => '/admin/home', 'admin_login' => '/admin/login', 'admin_logout' => '/admin/logout', 'home' => '/home', 'login' => '/login', 'logout' => '/logout'] as $name => $path) {
            $routes->add($name, $path)->controller('kernel::page');
        }
    }

    private function isLocalized(): bool
    {
        return 'localized' === $this->environment;
    }
}
