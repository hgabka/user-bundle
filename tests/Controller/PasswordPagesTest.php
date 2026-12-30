<?php

namespace Hgabka\UserBundle\Tests\Controller;

use Hgabka\UserBundle\Tests\Fixtures\InMemoryUserManager;
use Hgabka\UserBundle\Tests\Fixtures\LifecycleUser;
use Hgabka\UserBundle\Tests\Fixtures\RecordingNotifier;
use Hgabka\UserBundle\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

use const PHP_URL_PATH;

/**
 * @coversNothing
 */
class PasswordPagesTest extends WebTestCase
{
    public static function setUpBeforeClass(): void
    {
        new Filesystem()->remove(sys_get_temp_dir() . '/hgabka-user-bundle');
    }

    protected function setUp(): void
    {
        InMemoryUserManager::$users = [
            'anna' => new LifecycleUser()->setUsername('anna')->setEmail('anna@example.com')->setEnabled(true)->setPassword('old-password-1'),
        ];
        RecordingNotifier::$urls = [];
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testATemporaryPasswordLeadsOnlyToTheChangePage(): void
    {
        $client = $this->loggedIn(true);

        $client->request('GET', '/admin/home');
        $this->assertResponseRedirects('/admin/password/change');

        $client->request('GET', '/admin/password/change');
        $this->assertSelectorTextContains('main', 'You have to change your password');
        $this->assertSelectorTextContains('main', 'at least 8 characters long and contain at least one digit');
    }

    public function testThereIsAWayBackOnlyWhenTheChangeIsNotRequired(): void
    {
        $client = $this->loggedIn(true);
        $client->request('GET', '/admin/password/change');
        $this->assertSelectorNotExists('a[href="/admin/home"]');

        InMemoryUserManager::$users['anna']->setPasswordChangeRequired(false);
        $client->request('GET', '/admin/password/change');
        $this->assertSelectorExists('a[href="/admin/home"]');
    }

    public function testTheChangeChecksBothPasswords(): void
    {
        $client = $this->loggedIn(true);
        $client->request('GET', '/admin/password/change');

        $this->change($client, ['current' => 'wrong', 'first' => 'new-password-2', 'second' => 'new-password-2']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.alert-danger', 'The current password is wrong.');

        $this->change($client, ['current' => 'old-password-1', 'first' => 'short', 'second' => 'short']);
        $this->assertSelectorTextContains('.alert-danger', 'at least 8');
        $this->assertSelectorTextContains('.alert-danger', 'needs a digit');

        $this->change($client, ['current' => 'old-password-1', 'first' => 'new-password-2', 'second' => 'other-password-2']);
        $this->assertSelectorTextContains('.alert-danger', 'do not match');

        $this->change($client, ['current' => 'old-password-1', 'first' => 'new-password-2', 'second' => 'new-password-2']);
        $this->assertResponseRedirects('/admin/home');
        $this->assertSame('new-password-2', InMemoryUserManager::$users['anna']->getPassword());
        $this->assertFalse(InMemoryUserManager::$users['anna']->isPasswordChangeRequired());
    }

    public function testTheForgottenPasswordFromRequestToNewPassword(): void
    {
        $client = self::createClient();

        $client->request('GET', '/resetting');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        $client->submitForm('Send link', ['reset_request[identifier]' => 'anna']);
        $this->assertSelectorTextContains('.alert-success', 'If there is such an account');
        $this->assertCount(1, RecordingNotifier::$urls);
        $this->assertStringStartsWith('https://example.com/resetting/', RecordingNotifier::$urls[0]);

        $path = parse_url(RecordingNotifier::$urls[0], PHP_URL_PATH);
        $client->request('GET', $path);
        $client->submitForm('Save', ['new_password[plain][first]' => 'new-password-2', 'new_password[plain][second]' => 'new-password-2']);
        $this->assertResponseRedirects('/admin/home');
        $this->assertSame('new-password-2', InMemoryUserManager::$users['anna']->getPassword());

        $client->request('GET', $path);
        $this->assertSelectorTextContains('.alert-danger', 'invalid or has expired');
    }

    public function testUnknownAccountsGetTheSameAnswerAndTheRequestsAreLimited(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->getContainer()->get('cache.app')->clear();

        foreach (['nobody', 'nobody', 'nobody', 'anna'] as $identifier) {
            $client->request('GET', '/resetting');
            $client->submitForm('Send link', ['reset_request[identifier]' => $identifier]);
            $this->assertSelectorTextContains('.alert-success', 'If there is such an account');
        }

        // the fourth request of the address within the hour does nothing
        $this->assertSame([], RecordingNotifier::$urls);
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    private function loggedIn(bool $mustChange): KernelBrowser
    {
        InMemoryUserManager::$users['anna']->setPasswordChangeRequired($mustChange);
        $client = self::createClient();
        $client->setServerParameters(['PHP_AUTH_USER' => 'anna', 'PHP_AUTH_PW' => 'old-password-1']);

        return $client;
    }

    /**
     * @param array{current: string, first: string, second: string} $values
     */
    private function change(KernelBrowser $client, array $values): void
    {
        $client->submitForm('Save', [
            'new_password[current]' => $values['current'],
            'new_password[plain][first]' => $values['first'],
            'new_password[plain][second]' => $values['second'],
        ]);
    }
}
