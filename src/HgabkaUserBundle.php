<?php

namespace Hgabka\UserBundle;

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
