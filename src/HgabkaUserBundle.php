<?php

namespace Hgabka\UserBundle;

use Hgabka\UserBundle\Controller\PasswordChangeController;
use Hgabka\UserBundle\Controller\ResettingController;
use Hgabka\UserBundle\Email\UserPasswordResetEmailTemplateType;
use Hgabka\UserBundle\EventListener\AuditLogListener;
use Hgabka\UserBundle\EventListener\PasswordChangeRequiredListener;
use Hgabka\UserBundle\Reset\EmailBundleResetNotifier;
use Hgabka\UserBundle\Reset\MailerResetNotifier;
use Hgabka\UserBundle\Reset\PasswordResetter;
use Hgabka\UserBundle\Reset\ResetNotifierInterface;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\Security\PasswordPolicy;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class HgabkaUserBundle extends AbstractBundle
{
    public const string DEFAULT_USER_CLASS = 'App\Entity\User';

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

        if (isset($bundles['HgabkaEmailBundle'])) {
            $services->set(UserPasswordResetEmailTemplateType::class)->autowire()->autoconfigure();
            $services->set(EmailBundleResetNotifier::class)->autowire();
            $services->alias(ResetNotifierInterface::class, EmailBundleResetNotifier::class);
        } else {
            $services->set(MailerResetNotifier::class)->autowire()->arg('$sender', $config['reset']['sender']);
            $services->alias(ResetNotifierInterface::class, MailerResetNotifier::class);
        }

        if (isset($bundles['HgabkaLoggerBundle'])) {
            $services->set(AuditLogListener::class)->autowire()->autoconfigure();
        }
    }

    /**
     * The other bundles (ACL changesets, node tree) learn the user class from hgabka_utils:
     * it is enough to set it here. An explicit hgabka_utils.backend_user_class still wins.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $class = self::DEFAULT_USER_CLASS;
        foreach ($builder->getExtensionConfig('hgabka_user') as $config) {
            $class = $config['user_class'] ?? $class;
        }

        $builder->prependExtensionConfig('hgabka_utils', ['backend_user_class' => $class]);
    }
}
