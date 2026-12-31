<?php

namespace Hgabka\UserBundle;

use Hgabka\UserBundle\Admin\UserAdmin;
use Hgabka\UserBundle\Admin\UserAdminController;
use Hgabka\UserBundle\Admin\UserAdminGuard;
use Hgabka\UserBundle\Admin\UserAdminSecurityHandler;
use Hgabka\UserBundle\Controller\PasswordChangeController;
use Hgabka\UserBundle\Controller\ResettingController;
use Hgabka\UserBundle\DependencyInjection\CheckTwoFactorFirewallsPass;
use Hgabka\UserBundle\Email\UserPasswordResetEmailTemplateType;
use Hgabka\UserBundle\EventListener\AuditLogListener;
use Hgabka\UserBundle\EventListener\LastLoginListener;
use Hgabka\UserBundle\EventListener\PasswordChangeRequiredListener;
use Hgabka\UserBundle\Lock\LoginLock;
use Hgabka\UserBundle\Lock\LoginLockListener;
use Hgabka\UserBundle\Reset\EmailBundleResetNotifier;
use Hgabka\UserBundle\Reset\MailerResetNotifier;
use Hgabka\UserBundle\Reset\PasswordResetter;
use Hgabka\UserBundle\Reset\ResetNotifierInterface;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\Security\PasswordPolicy;
use Hgabka\UserBundle\Twig\ProfileMenuExtension;
use Hgabka\UserBundle\Twig\TwoFactorExtension;
use Hgabka\UserBundle\TwoFactor\TwoFactorArea;
use Hgabka\UserBundle\TwoFactor\TwoFactorAreas;
use Hgabka\UserBundle\TwoFactor\TwoFactorCondition;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

class HgabkaUserBundle extends AbstractBundle
{
    public const string DEFAULT_USER_CLASS = 'App\Entity\User';

    /**
     * @throws InvalidArgumentException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')
                    ->info('The user entity of the application, a child of Hgabka\UserBundle\Entity\AbstractUser')
                    ->cannotBeEmpty()
                    ->defaultValue(self::DEFAULT_USER_CLASS)
                ->end()
                ->arrayNode('admin')
                    ->addDefaultsIfNotSet()
                    ->info('Where the users of this bundle log in')
                    ->children()
                        ->scalarNode('firewall')->defaultValue('admin')->end()
                        ->scalarNode('login_route')->defaultValue('admin_login')->end()
                        ->scalarNode('logout_route')->defaultValue('admin_logout')->end()
                        ->scalarNode('home_route')->defaultValue('sonata_admin_dashboard')->end()
                    ->end()
                ->end()
                ->arrayNode('two_factor')
                    ->addDefaultsIfNotSet()
                    ->info('Second factor with an authenticator app; needs scheb/2fa-bundle. The keys here are those of the admin')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->booleanNode('required')->defaultFalse()->info('true: without it nothing is reachable after the login')->end()
                        ->scalarNode('issuer')->defaultNull()->info('The name shown in the app; empty: the host name')->end()
                        ->integerNode('backup_codes')->min(1)->max(20)->defaultValue(10)->end()
                        ->arrayNode('frontend')
                            ->addDefaultsIfNotSet()
                            ->info('The same for the users of the site, set apart from the admin')
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->booleanNode('required')->defaultFalse()->end()
                                ->scalarNode('firewall')->defaultValue('main')->end()
                                ->scalarNode('issuer')->defaultNull()->info('Empty: that of the admin')->end()
                                ->scalarNode('setup_route')->defaultValue('hg_user_frontend_two_factor')->end()
                                ->scalarNode('home_route')->defaultNull()->info('Empty: the root of the site')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('user_admin')
                    ->addDefaultsIfNotSet()
                    ->info('The user admin in Sonata')
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->info('false: the project has a user admin of its own')->end()
                        ->scalarNode('class')->defaultValue(UserAdmin::class)->info('A child of the admin of the bundle')->end()
                        ->scalarNode('group')->defaultValue('hg_user.admin.group')->info('The group of the sidebar menu')->end()
                        ->booleanNode('hide_super_admins')->defaultTrue()->info('Only super admins see the super admins in the list')->end()
                        ->arrayNode('role_assignment')
                            ->info('Who may give what: role of the current user => roles. Set: it wins over assignable_roles; with one role only there is no choice')
                            ->useAttributeAsKey('role')
                            ->normalizeKeys(false)
                            ->arrayPrototype()->scalarPrototype()->end()->end()
                            ->defaultValue([])
                        ->end()
                        ->arrayNode('assignable_roles')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                            ->info('The roles that can be given to a user; empty: those of the role hierarchy')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('password')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('min_length')->min(8)->max(128)->defaultValue(12)->end()
                        ->booleanNode('require_lowercase')->defaultFalse()->end()
                        ->booleanNode('require_uppercase')->defaultFalse()->end()
                        ->booleanNode('require_digit')->defaultFalse()->end()
                        ->booleanNode('require_special')->defaultFalse()->end()
                        ->scalarNode('special_characters')
                            ->defaultNull()
                            ->info('The accepted special characters; empty: anything but letters, digits and spaces. Write "%" as "%%"')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('login_lock')
                    ->addDefaultsIfNotSet()
                    ->info('Locks an account after wrong passwords; for users with LoginLockUserInterface')
                    ->children()
                        ->integerNode('max_attempts')->min(0)->defaultValue(5)->info('0: no lock')->end()
                        ->integerNode('lock_minutes')->min(1)->defaultValue(15)->end()
                        ->arrayNode('classes')
                            ->info('Other numbers for a class or an interface of users, e.g. those of the frontend; what is left out is the same as above')
                            ->useAttributeAsKey('class')
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->children()
                                    ->integerNode('max_attempts')->min(0)->defaultNull()->end()
                                    ->integerNode('lock_minutes')->min(1)->defaultNull()->end()
                                ->end()
                            ->end()
                            ->defaultValue([])
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('temporary_password')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('lifetime_days')->min(0)->defaultValue(7)->info('0: does not expire')->end()
                    ->end()
                ->end()
                ->arrayNode('reset')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->integerNode('lifetime_minutes')->min(5)->defaultValue(60)->end()
                        ->scalarNode('base_url')
                            ->defaultValue('%env(default::DEFAULT_URI)%')
                            ->info('Scheme and host of the links in the e-mails')
                        ->end()
                        ->scalarNode('sender')->defaultNull()->info('Only without hgabka/email-bundle')->end()
                        ->integerNode('requests_per_hour')->min(1)->defaultValue(10)->info('From one IP address')->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws LogicException
     * @throws \Symfony\Component\DependencyInjection\Exception\InvalidArgumentException
     * @throws ParameterNotFoundException
     * @throws ServiceNotFoundException
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()->set('hgabka_user.user_class', $config['user_class']);
        $container->import('../config/services.php');

        $services = $container->services();
        $services->get(PasswordPolicy::class)->args([
            $config['password']['min_length'],
            $config['password']['require_lowercase'],
            $config['password']['require_uppercase'],
            $config['password']['require_digit'],
            $config['password']['require_special'],
            $config['password']['special_characters'],
        ]);
        $services->get(LoginLock::class)
            ->arg('$maxAttempts', $config['login_lock']['max_attempts'])
            ->arg('$lockMinutes', $config['login_lock']['lock_minutes'])
            ->arg('$overrides', $config['login_lock']['classes']);
        $services->get(PasswordManager::class)
            ->arg('$temporaryLifetimeDays', $config['temporary_password']['lifetime_days']);
        $services->get(PasswordChangeRequiredListener::class)
            ->arg('$firewall', $config['admin']['firewall'])
            ->arg('$logoutRoute', $config['admin']['logout_route']);
        $services->get(PasswordChangeController::class)
            ->arg('$homeRoute', $config['admin']['home_route'])
            ->arg('$logoutRoute', $config['admin']['logout_route']);
        $services->get(ResettingController::class)
            ->arg('$enabled', $config['reset']['enabled'])
            ->arg('$loginRoute', $config['admin']['login_route']);
        $services->get(PasswordResetter::class)
            ->arg('$baseUrl', $config['reset']['base_url'])
            ->arg('$lifetimeMinutes', $config['reset']['lifetime_minutes']);
        $services->get('hgabka_user.reset_limiter')
            ->arg(0, ['id' => 'hg_user_reset', 'policy' => 'sliding_window', 'limit' => $config['reset']['requests_per_hour'], 'interval' => '1 hour']);

        $bundles = $builder->hasParameter('kernel.bundles') ? (array) $builder->getParameter('kernel.bundles') : [];

        $this->loadTwoFactor($config, $container, $builder, isset($bundles['SchebTwoFactorBundle']));

        // without the password reset there is no e-mail to offer in the template admin
        if (isset($bundles['HgabkaEmailBundle']) && $config['reset']['enabled']) {
            $services->set(UserPasswordResetEmailTemplateType::class)->autowire()->autoconfigure();
            $services->set(EmailBundleResetNotifier::class)->autowire();
            $services->alias(ResetNotifierInterface::class, EmailBundleResetNotifier::class);
        } else {
            $services->set(MailerResetNotifier::class)->autowire()->arg('$sender', $config['reset']['sender']);
            $services->alias(ResetNotifierInterface::class, MailerResetNotifier::class);
        }

        if (isset($bundles['SonataAdminBundle']) && $config['user_admin']['enabled']) {
            $this->loadAdmin($config, $container);
        }

        if (isset($bundles['TwigBundle']) && isset($bundles['SonataAdminBundle'])) {
            // the route of the profile is imported by the project: the menu item shows only then
            $services->set(ProfileMenuExtension::class)->autowire()->autoconfigure();
        }

        if (isset($bundles['TwigBundle'])) {
            $services->set(TwoFactorExtension::class)->autowire()->autoconfigure();
        }

        if (isset($bundles['DoctrineBundle'])) {
            $services->set(LoginLockListener::class)->autowire()->autoconfigure();
            $services->set(LastLoginListener::class)->autowire()->autoconfigure();
        }

        if (isset($bundles['HgabkaLoggerBundle'])) {
            $services->set(AuditLogListener::class)->autowire()->autoconfigure();
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new CheckTwoFactorFirewallsPass());
    }

    /**
     * The other bundles (ACL changesets, node tree) learn the user class from hgabka_utils:
     * it is enough to set it here. An explicit hgabka_utils.backend_user_class still wins.
     *
     * @throws ParameterNotFoundException
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $class = self::DEFAULT_USER_CLASS;
        foreach ($builder->getExtensionConfig('hgabka_user') as $config) {
            $class = $config['user_class'] ?? $class;
        }

        $builder->prependExtensionConfig('hgabka_utils', ['backend_user_class' => $class]);

        $bundles = $builder->hasParameter('kernel.bundles') ? (array) $builder->getParameter('kernel.bundles') : [];
        if (isset($bundles['SchebTwoFactorBundle'])) {
            // prepended: what the project writes into scheb_two_factor wins
            $builder->prependExtensionConfig('scheb_two_factor', [
                'two_factor_condition' => TwoFactorCondition::class,
                'totp' => ['enabled' => true, 'template' => '@HgabkaUser/Security/two_factor_code.html.twig', 'leeway' => 15],
                'backup_codes' => ['enabled' => true],
                'code_reuse_cache' => 'cache.app',
            ]);
        }

        if (isset($bundles['SonataAdminBundle'])) {
            // the user menu with the profile; prepended, so a user block of the project wins
            $builder->prependExtensionConfig('sonata_admin', ['templates' => ['user_block' => '@HgabkaUser/Admin/user_block.html.twig']]);
        }
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws LogicException
     */
    private function loadTwoFactor(array $config, ContainerConfigurator $container, ContainerBuilder $builder, bool $installed): void
    {
        $twoFactor = $config['two_factor'];
        $areas = [
            [
                'name' => TwoFactorArea::ADMIN,
                'enabled' => $twoFactor['enabled'],
                'required' => $twoFactor['required'],
                'firewall' => $config['admin']['firewall'],
                'setup_route' => 'hg_user_two_factor',
                'home_route' => $config['admin']['home_route'],
                'issuer' => $twoFactor['issuer'],
            ],
            ['name' => TwoFactorArea::FRONTEND, 'issuer' => $twoFactor['frontend']['issuer'] ?? $twoFactor['issuer']] + $twoFactor['frontend'],
        ];
        $enabled = array_values(array_filter($areas, static fn (array $area): bool => $area['enabled']));

        if ([] !== $enabled && !$installed) {
            throw new LogicException('hgabka_user.two_factor is enabled: install scheb/2fa-bundle, scheb/2fa-totp, scheb/2fa-backup-code and endroid/qr-code, and register the SchebTwoFactorBundle.');
        }

        $container->services()->set(TwoFactorAreas::class)->args([$areas]);
        $builder->setParameter(CheckTwoFactorFirewallsPass::PARAMETER, array_column($enabled, 'firewall'));

        if ($installed) {
            $container->import('../config/two_factor.php');
            $container->services()->get(TwoFactorManager::class)
                ->arg('$backupCodeCount', $twoFactor['backup_codes']);
        }
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws \Symfony\Component\DependencyInjection\Exception\InvalidArgumentException
     */
    private function loadAdmin(array $config, ContainerConfigurator $container): void
    {
        $services = $container->services();

        $services->set(UserAdminGuard::class)->autowire()
            ->arg('$roleHierarchy', service('security.role_hierarchy'))
            ->arg('$hierarchy', '%security.role_hierarchy.roles%')
            ->arg('$assignableRoles', $config['user_admin']['assignable_roles'])
            ->arg('$roleAssignment', $config['user_admin']['role_assignment'])
            ->arg('$hideSuperAdmins', $config['user_admin']['hide_super_admins']);
        $services->set('hgabka_user.admin.security_handler', UserAdminSecurityHandler::class)
            ->args([service('sonata.admin.security.handler'), service(UserAdminGuard::class)]);
        $services->set(UserAdminController::class)->autowire()->autoconfigure()->tag('controller.service_arguments');
        $services->set('hgabka_user.admin.user', $config['user_admin']['class'])
            ->autowire()
            ->autoconfigure()
            ->tag('sonata.admin', [
                'model_class' => $config['user_class'],
                'controller' => UserAdminController::class,
                'manager_type' => 'orm',
                'group' => $config['user_admin']['group'],
                'label' => 'hg_user.admin.label',
                'icon' => '<i class="fa fa-users"></i>',
                'label_translator_strategy' => 'sonata.admin.label.strategy.underscore',
                'translation_domain' => 'messages',
                'security_handler' => 'hgabka_user.admin.security_handler',
            ]);
    }
}
