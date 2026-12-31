<?php

namespace Hgabka\UserBundle\Tests\Controller;

use Hgabka\UserBundle\Tests\Fixtures\InMemoryUserManager;
use Hgabka\UserBundle\Tests\Fixtures\TwoFactorKernel;
use Hgabka\UserBundle\Tests\Fixtures\TwoFactorUser;
use Hgabka\UserBundle\TwoFactor\BackupCode;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @coversNothing
 */
class TwoFactorTest extends WebTestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public static function setUpBeforeClass(): void
    {
        new Filesystem()->remove(sys_get_temp_dir() . '/hgabka-user-bundle');
    }

    protected function setUp(): void
    {
        InMemoryUserManager::$users = [
            'anna' => new TwoFactorUser()->setUsername('anna')->setEmail('anna@example.com')->setEnabled(true)->setPassword('password-1'),
        ];
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    /**
     * @return iterable<string, array{string, string, string}> prefix of the pages, the login page, the home page
     */
    public static function areas(): iterable
    {
        yield 'admin' => ['/admin', '/admin/login', '/admin/home'];
        yield 'frontend' => ['', '/login', '/home'];
    }

    #[DataProvider('areas')]
    public function testRequiredLeadsOnlyToTheSetUpUntilItIsDone(string $prefix, string $login, string $home): void
    {
        $client = $this->loggedIn('required', $login);

        $client->request('GET', $home);
        $this->assertResponseRedirects($prefix . '/two-factor');

        $page = $client->request('GET', $prefix . '/two-factor');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        $secret = str_replace(' ', '', $page->filter('code')->text());

        // right after the login the password is not asked for again
        $this->assertSelectorNotExists('input[name="two_factor_enable[current]"]');
        $client->submitForm('Turn on', ['two_factor_enable[code]' => '000000x']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertFalse($this->user()->isTwoFactorEnabled());

        $client->submitForm('Turn on', ['two_factor_enable[code]' => TOTP::create($secret)->now()]);
        $this->assertResponseRedirects($prefix . '/two-factor');
        $this->assertSame($secret, $this->user()->getTotpSecret());

        $page = $client->followRedirect();
        $codes = preg_split('/\s+/', trim($page->filter('pre')->text()));
        $this->assertCount(10, $codes);
        $this->assertTrue($this->user()->isBackupCode($codes[0]));

        // shown once only
        $client->request('GET', $prefix . '/two-factor');
        if ('' === $prefix) {
            $this->assertSelectorNotExists('pre');
        }
        $client->request('GET', $home);
        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('areas')]
    public function testTheLoginAsksForTheCode(string $prefix, string $login, string $home): void
    {
        $this->user()->setTotpSecret(self::SECRET);
        $client = $this->loggedIn('required', $login);

        // nothing but the page of the code until it is given
        $client->request('GET', $prefix . '/2fa');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="_auth_code"]');

        $client->request('POST', $prefix . '/2fa_check', ['_auth_code' => 'wrong']);
        $client->followRedirect();
        $this->assertSelectorExists('.alert-danger');

        $client->request('POST', $prefix . '/2fa_check', ['_auth_code' => TOTP::create(self::SECRET)->now()]);
        $this->assertResponseRedirects();
        $client->request('GET', $home);
        $this->assertResponseIsSuccessful();
    }

    public function testABackupCodeWorksOnce(): void
    {
        $code = BackupCode::generate();
        $this->user()->setTotpSecret(self::SECRET)->setBackupCodeHashes([BackupCode::hash($code)]);
        $client = $this->loggedIn('optional', '/login');

        $client->request('POST', '/2fa_check', ['_auth_code' => strtoupper(str_replace('-', ' ', $code))]);

        $client->request('GET', '/two-factor');
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->user()->getBackupCodeHashes());
    }

    public function testAnAcceptedCodeCannotBeUsedAgain(): void
    {
        $this->user()->setTotpSecret(self::SECRET);
        $client = $this->loggedIn('optional', '/login');
        $code = TOTP::create(self::SECRET)->now();
        $client->request('POST', '/2fa_check', ['_auth_code' => $code]);

        // someone who has seen the password and the code
        $client->request('GET', '/logout');
        $client->getCookieJar()->clear();
        $client->request('POST', '/login', ['_username' => 'anna', '_password' => 'password-1']);
        $client->request('POST', '/2fa_check', ['_auth_code' => $code]);
        $client->followRedirect();

        $this->assertSelectorExists('.alert-danger');
    }

    public function testAfterFiveWrongCodesEvenTheRightOneIsRefused(): void
    {
        $this->user()->setTotpSecret(self::SECRET);
        $client = $this->loggedIn('optional', '/login');
        $client->getContainer()->get('cache.app')->clear();

        for ($i = 0; $i < 5; ++$i) {
            $client->request('POST', '/2fa_check', ['_auth_code' => 'wrong']);
        }
        $client->request('POST', '/2fa_check', ['_auth_code' => TOTP::create(self::SECRET)->now()]);
        $client->followRedirect();

        $this->assertSelectorTextContains('.alert-danger', 'Too many attempts');
    }

    public function testSettingItUpFromTheMenuNeedsThePassword(): void
    {
        $client = $this->loggedIn('optional', '/login');
        $page = $client->request('GET', '/two-factor');
        $secret = str_replace(' ', '', $page->filter('code')->text());

        $client->submitForm('Turn on', ['two_factor_enable[code]' => TOTP::create($secret)->now(), 'two_factor_enable[current]' => 'wrong']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertFalse($this->user()->isTwoFactorEnabled());

        $client->submitForm('Turn on', ['two_factor_enable[code]' => TOTP::create($secret)->now(), 'two_factor_enable[current]' => 'password-1']);
        $this->assertTrue($this->user()->isTwoFactorEnabled());
    }

    public function testRemovingItNeedsThePassword(): void
    {
        $code = BackupCode::generate();
        $this->user()->setTotpSecret(self::SECRET)->setBackupCodeHashes([BackupCode::hash($code)]);
        $client = $this->loggedIn('optional', '/login');
        $client->request('POST', '/2fa_check', ['_auth_code' => TOTP::create(self::SECRET)->now()]);

        $client->request('GET', '/two-factor');
        $client->submitForm('Remove two-factor authentication', ['disable_two_factor[current]' => 'wrong']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertTrue($this->user()->isTwoFactorEnabled());

        $client->submitForm('Remove two-factor authentication', ['disable_two_factor[current]' => 'password-1']);
        $this->assertResponseRedirects('/two-factor');
        $this->assertFalse($this->user()->isTwoFactorEnabled());
        $this->assertSame([], $this->user()->getBackupCodeHashes());
    }

    #[DataProvider('locales')]
    public function testEveryLanguageKeepsItsAddresses(string $prefix): void
    {
        $admin = $prefix . '/admin';
        $client = $this->loggedIn('localized', $admin . '/login');

        $client->request('GET', $admin . '/home');
        $this->assertResponseRedirects($admin . '/two-factor');
        $page = $client->request('GET', $admin . '/two-factor');
        $secret = str_replace(' ', '', $page->filter('code')->text());
        $client->submitForm($page->filter('form button')->text(), ['two_factor_enable[code]' => TOTP::create($secret)->now()]);
        $this->assertResponseRedirects($admin . '/two-factor');

        $client->request('GET', $admin . '/logout');
        $client->getCookieJar()->clear();
        $client->request('POST', $admin . '/login', ['_username' => 'anna', '_password' => 'password-1']);
        $client->request('GET', $admin . '/home');
        $this->assertStringEndsWith($admin . '/2fa', (string) $client->getResponse()->headers->get('Location'));

        $client->request('GET', $admin . '/2fa');
        $this->assertSelectorExists('form[action$="' . $admin . '/2fa_check"]');
        $client->request('POST', $admin . '/2fa_check', ['_auth_code' => TOTP::create($secret)->now()]);
        $client->request('GET', $admin . '/home');
        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}> also languages the bundle has no translation for
     */
    public static function locales(): iterable
    {
        yield 'the default language, without a prefix' => [''];
        yield 'Slovak' => ['/sk'];
        yield 'with a region' => ['/pt_BR'];
    }

    public function testOptionalDoesNotForceTheSetUp(): void
    {
        $client = $this->loggedIn('optional', '/admin/login');

        $client->request('GET', '/admin/home');

        $this->assertResponseIsSuccessful();
    }

    public function testDisabledAsksForNothingEvenFromThoseWhoSetItUp(): void
    {
        $this->user()->setTotpSecret(self::SECRET);
        $client = $this->loggedIn('disabled', '/admin/login');

        $client->request('GET', '/admin/home');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/admin/two-factor');
        $this->assertResponseStatusCodeSame(404);
    }

    protected static function getKernelClass(): string
    {
        return TwoFactorKernel::class;
    }

    private function user(): TwoFactorUser
    {
        return InMemoryUserManager::$users['anna'];
    }

    private function loggedIn(string $environment, string $loginPath): KernelBrowser
    {
        $client = self::createClient(['environment' => $environment]);
        $client->disableReboot();
        $client->getContainer()->get('cache.app')->clear();
        $client->request('POST', $loginPath, ['_username' => 'anna', '_password' => 'password-1']);
        $this->assertResponseRedirects();

        return $client;
    }
}
