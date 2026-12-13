<?php

namespace Bayfront\BonesService\User\Tests;

use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\BonesService\User\Exceptions\UserServiceException;
use Bayfront\BonesService\User\UserService;
use Bayfront\Encryptor\Encryptor;
use Bayfront\Hooks\Hooks;
use Bayfront\SessionManager\Handlers\LocalHandler;
use Bayfront\SessionManager\Session;
use PHPUnit\Framework\TestCase;

class UserServiceTest extends TestCase
{

    private Hooks $hooks;

    private Encryptor $encryptor;

    private UserService $userService;

    /**
     * @var array<int, array<mixed>>
     */
    private array $refreshEvents = [];

    /**
     * @throws UserServiceException
     */
    protected function setUp(): void
    {

        $_SESSION = [];
        $_COOKIE = [];

        $this->hooks = new Hooks();
        $this->encryptor = new Encryptor(str_repeat('k', 32));
        $this->refreshEvents = [];

        $this->userService = new UserService(
            new EventService($this->hooks),
            new FilterService($this->hooks),
            $this->encryptor,
            new Session(new LocalHandler(sys_get_temp_dir()), []),
            []
        );

        $this->hooks->addEvent('user.refresh', function (mixed ...$args): void {
            $this->refreshEvents[] = $args;
        });

    }

    /**
     * @throws UserServiceException
     */
    public function testLoginSetsSessionData(): void
    {

        $this->userService->login('user-1', 'access', 0, 'refresh');

        $this->assertSame('user-1', $this->userService->getId());
        $this->assertSame('access', $this->userService->getAccessTokenValue());
        $this->assertSame(0, $this->userService->getAccessTokenExpiration());
        $this->assertTrue($this->userService->isLoggedIn());

    }

    public function testGettersReturnDefaultsWhenNotLoggedIn(): void
    {
        $this->assertNull($this->userService->getId());
        $this->assertSame('', $this->userService->getAccessTokenValue());
        $this->assertSame(0, $this->userService->getAccessTokenExpiration());
        $this->assertSame([], $this->userService->getPermissions());
    }

    /**
     * @throws UserServiceException
     */
    public function testExpiredSessionIsNotLoggedIn(): void
    {
        $this->userService->login('user-1', 'access', time() - 1);
        $this->assertFalse($this->userService->isLoggedIn());
    }

    /**
     * @throws UserServiceException
     */
    public function testLoginEventIsTriggered(): void
    {

        $received = [];

        $this->hooks->addEvent('user.login', function (mixed ...$args) use (&$received): void {
            $received = $args;
        });

        $this->userService->login('user-1', 'access', 123);

        $this->assertSame(['user-1', 123], $received);

    }

    /**
     * @throws UserServiceException
     */
    public function testRefreshFromSessionToken(): void
    {

        $this->userService->login('user-1', 'access', time() - 1, 'refresh-token');

        $this->assertFalse($this->userService->isLoggedIn());
        $this->assertSame([['refresh-token', false]], $this->refreshEvents);

    }

    public function testRefreshFromEncryptedCookie(): void
    {

        $_COOKIE['user_refresh'] = $this->encryptor->encryptString('cookie-token');

        $this->userService->refresh();

        $this->assertSame([['cookie-token', true]], $this->refreshEvents);

    }

    public function testRefreshIgnoresInvalidOrEmptyCookie(): void
    {

        $_COOKIE['user_refresh'] = 'not-encrypted';
        $this->userService->refresh();

        $_COOKIE['user_refresh'] = '';
        $this->userService->refresh();

        $this->assertSame([], $this->refreshEvents);

    }

    public function testRefreshIsOnlyAttemptedOnce(): void
    {

        $_COOKIE['user_refresh'] = $this->encryptor->encryptString('cookie-token');

        $this->assertFalse($this->userService->isLoggedIn());
        $this->assertFalse($this->userService->isLoggedIn());

        $this->assertCount(1, $this->refreshEvents);

    }

    public function testRefreshSubscriberCanLogin(): void
    {

        $this->hooks->addEvent('user.refresh', function (string $token): void {
            $this->userService->setPermissions(['ignored']); // Must not recurse
            $this->userService->login('user-1', $token);
        });

        $_COOKIE['user_refresh'] = $this->encryptor->encryptString('cookie-token');

        $this->assertTrue($this->userService->isLoggedIn());
        $this->assertSame('cookie-token', $this->userService->getAccessTokenValue());
        $this->assertSame([], $this->userService->getPermissions());

    }

    /**
     * @throws UserServiceException
     */
    public function testPermissions(): void
    {

        $this->userService->setPermissions(['ignored']);
        $this->assertSame([], $this->userService->getPermissions());

        $this->userService->login('user-1');
        $this->userService->setPermissions(['users:read', 'users:update']);

        $this->assertSame(['users:read', 'users:update'], $this->userService->getPermissions());
        $this->assertTrue($this->userService->hasPermission('users:read'));
        $this->assertFalse($this->userService->hasPermission('users:delete'));
        $this->assertTrue($this->userService->hasAnyPermissions(['users:delete', 'users:read']));
        $this->assertFalse($this->userService->hasAnyPermissions(['users:delete']));
        $this->assertTrue($this->userService->hasAllPermissions(['users:read', 'users:update']));
        $this->assertFalse($this->userService->hasAllPermissions(['users:read', 'users:delete']));

    }

    /**
     * @throws UserServiceException
     */
    public function testPermissionsAreComparedAsStrings(): void
    {
        $this->userService->login('user-1');
        $this->userService->setPermissions(['10']);
        $this->assertFalse($this->userService->hasPermission('1e1'));
    }

    /**
     * @throws UserServiceException
     */
    public function testUserSessionKeys(): void
    {

        $this->userService->set('ignored', true);
        $this->assertFalse($this->userService->has('ignored'));

        $this->userService->login('user-1');
        $this->userService->set('prefs.theme', 'dark');

        $this->assertTrue($this->userService->has('prefs.theme'));
        $this->assertSame('dark', $this->userService->get('prefs.theme'));
        $this->assertSame('default', $this->userService->get('prefs.missing', 'default'));

        $this->userService->forget('prefs.theme');

        $this->assertFalse($this->userService->has('prefs.theme'));

    }

    public function testGetConfig(): void
    {

        $this->userService->config = [
            'refresh_cookie' => [
                'name' => 'custom'
            ]
        ];

        $this->assertSame('custom', $this->userService->getConfig('refresh_cookie.name'));
        $this->assertSame('default', $this->userService->getConfig('refresh_cookie.missing', 'default'));

    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @throws UserServiceException
     */
    public function testLogout(): void
    {

        $received = [];

        $this->hooks->addEvent('user.logout', function (mixed ...$args) use (&$received): void {
            $received = $args;
        });

        $this->userService->login('user-1');
        $this->userService->logout();

        $this->assertNull($this->userService->getId());
        $this->assertSame(['user-1'], $received);

    }

}
