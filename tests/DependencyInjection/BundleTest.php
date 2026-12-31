<?php

namespace Hgabka\UserBundle\Tests\DependencyInjection;

use Hgabka\UserBundle\DependencyInjection\CheckTwoFactorFirewallsPass;
use Hgabka\UserBundle\Email\UserPasswordResetEmailTemplateType;
use Hgabka\UserBundle\HgabkaUserBundle;
use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Security\PasswordPolicy;
use Hgabka\UserBundle\TwoFactor\TwoFactorAreas;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * @coversNothing
 */
class BundleTest extends TestCase
{
    public function testDefaultUserClass(): void
    {
        $container = $this->load([]);

        $this->assertSame('App\Entity\User', $container->getParameter('hgabka_user.user_class'));
        $this->assertSame('%hgabka_user.user_class%', $container->getDefinition(UserManager::class)->getArgument('$userClass'));
    }

    public function testTheUserClassIsPassedToUtils(): void
    {
        $container = $this->container();
        $container->prependExtensionConfig('hgabka_user', ['user_class' => 'App\Entity\BackendUser']);

        new HgabkaUserBundle()->getContainerExtension()->prepend($container);

        $this->assertSame([['backend_user_class' => 'App\Entity\BackendUser']], $container->getExtensionConfig('hgabka_utils'));
    }

    public function testTheRulesComeFromTheConfiguration(): void
    {
        $container = $this->load(['password' => ['min_length' => 9, 'require_uppercase' => true, 'require_special' => true, 'special_characters' => '!?']]);

        $this->assertSame([9, false, true, false, true, '!?'], $container->getDefinition(PasswordPolicy::class)->getArguments());
    }

    public function testTheResetEmailIsOfferedOnlyWithThePasswordReset(): void
    {
        foreach ([[[], true], [['reset' => ['enabled' => false]], false]] as [$config, $expected]) {
            $container = $this->container();
            $container->setParameter('kernel.bundles', ['HgabkaEmailBundle' => 'x']);
            new HgabkaUserBundle()->getContainerExtension()->load([$config], $container);

            $this->assertSame($expected, $container->hasDefinition(UserPasswordResetEmailTemplateType::class));
        }
    }

    public function testEveryCommandIsRegistered(): void
    {
        $container = $this->container();
        $container->setParameter('kernel.bundles', ['SchebTwoFactorBundle' => 'x']);
        new HgabkaUserBundle()->getContainerExtension()->load([[]], $container);

        foreach (glob(__DIR__ . '/../../src/Command/*Command.php') as $file) {
            $class = 'Hgabka\\UserBundle\\Command\\' . basename($file, '.php');
            if (!new ReflectionClass($class)->isAbstract()) {
                $this->assertTrue($container->hasDefinition($class), $class);
            }
        }
    }

    public function testTheSecondFactorIsOffByDefaultAndNeedsSchebWhenOn(): void
    {
        $container = $this->load([]);

        $this->assertSame([], $container->getParameter('hgabka_user.two_factor.firewalls'));
        $this->assertFalse($container->hasDefinition(TwoFactorManager::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('scheb/2fa-bundle');
        $this->load(['two_factor' => ['enabled' => true]]);
    }

    public function testTheFrontendCanHaveANameOfItsOwnInTheApp(): void
    {
        foreach ([[[], 'Admin', 'Admin'], [['issuer' => 'Site'], 'Admin', 'Site']] as [$frontend, $admin, $expected]) {
            $areas = $this->load(['two_factor' => ['issuer' => 'Admin', 'frontend' => $frontend]])->getDefinition(TwoFactorAreas::class)->getArgument(0);

            $this->assertSame([$admin, $expected], array_column($areas, 'issuer'));
        }
    }

    public function testAnEnabledSecondFactorNeedsTheKeyOfTheFirewall(): void
    {
        $container = $this->container();
        $container->setParameter('hgabka_user.two_factor.firewalls', ['admin']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('security.firewalls.admin.two_factor');
        new CheckTwoFactorFirewallsPass()->process($container);
    }

    private function load(array $config): ContainerBuilder
    {
        $container = $this->container();
        new HgabkaUserBundle()->getContainerExtension()->load([$config], $container);

        return $container;
    }

    private function container(): ContainerBuilder
    {
        $dir = sys_get_temp_dir();

        return new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.debug' => true,
            'kernel.build_dir' => $dir,
            'kernel.cache_dir' => $dir,
            'kernel.project_dir' => $dir,
        ]));
    }
}
