<?php

namespace Hgabka\UserBundle\Tests\Entity;

use PHPUnit\Framework\TestCase;

use const PHP_BINARY;

/**
 * Doctrine loads every file of the mapped Entity directory, in applications without scheb/2fa-bundle too.
 *
 * @coversNothing
 */
class WithoutSchebTest extends TestCase
{
    public function testTheEntityDirectoryLoadsWithoutTheOptionalPackages(): void
    {
        $root = dirname(__DIR__, 2);
        $code = sprintf(<<<'PHP'
            $loader = require %s;
            $loader->unregister();
            spl_autoload_register(static function (string $class) use ($loader): void {
                if (!str_starts_with($class, 'Scheb\\')) {
                    $loader->loadClass($class);
                }
            });
            foreach (glob(%s) as $file) {
                require_once $file;
            }
            echo 'loaded';
            PHP, var_export($root . '/vendor/autoload.php', true), var_export($root . '/src/Entity/*.php', true));

        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $output, $status);

        $this->assertSame([0, 'loaded'], [$status, implode("\n", $output)]);
    }
}
