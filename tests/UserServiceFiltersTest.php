<?php

namespace Bayfront\BonesService\User\Tests;

use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\BonesService\User\Exceptions\UserServiceException;
use Bayfront\BonesService\User\Filters\UserServiceFilters;
use Bayfront\BonesService\User\UserService;
use Bayfront\Encryptor\Encryptor;
use Bayfront\Hooks\Hooks;
use Bayfront\SessionManager\Handlers\LocalHandler;
use Bayfront\SessionManager\Session;
use PHPUnit\Framework\TestCase;

class UserServiceFiltersTest extends TestCase
{

    private UserServiceFilters $filters;

    /**
     * @throws UserServiceException
     */
    protected function setUp(): void
    {

        $_SESSION = [];
        $_COOKIE = [];

        $hooks = new Hooks();

        $userService = new UserService(
            new EventService($hooks),
            new FilterService($hooks),
            new Encryptor(str_repeat('k', 32)),
            new Session(new LocalHandler(sys_get_temp_dir()), []),
            []
        );

        $userService->login('user-1');
        $userService->setPermissions(['users:read', 'users:update']);

        $this->filters = new UserServiceFilters($userService);

    }

    /**
     * @throws UserServiceException
     */
    public function testBodyWithoutTagsIsUnchanged(): void
    {
        $body = "<p>Content</p>\n<p>email@candoany.test</p>";
        $this->assertSame($body, $this->filters->addTemplateTags($body));
    }

    /**
     * @throws UserServiceException
     */
    public function testCan(): void
    {
        $this->assertSame("A\nshown\n\nB", $this->filters->addTemplateTags("A\n@can:users:read\nshown\n@endcan\nB"));
        $this->assertSame("A\n\nB", $this->filters->addTemplateTags("A\n@can:users:delete\nhidden\n@endcan\nB"));
    }

    /**
     * @throws UserServiceException
     */
    public function testCanDoAny(): void
    {
        $this->assertSame("shown\n", $this->filters->addTemplateTags("@candoany:users:delete|users:read\nshown\n@endcandoany"));
        $this->assertSame('', $this->filters->addTemplateTags("@candoany:users:delete|users:create\nhidden\n@endcandoany"));
    }

    /**
     * @throws UserServiceException
     */
    public function testCanDoAll(): void
    {
        $this->assertSame("shown\n", $this->filters->addTemplateTags("@candoall:users:read | users:update\nshown\n@endcandoall"));
        $this->assertSame('', $this->filters->addTemplateTags("@candoall:users:read|users:delete\nhidden\n@endcandoall"));
    }

    /**
     * @throws UserServiceException
     */
    public function testWindowsLineEndings(): void
    {
        $this->assertSame("shown\r\n", $this->filters->addTemplateTags("@can:users:read\r\nshown\r\n@endcan"));
    }

    /**
     * @throws UserServiceException
     */
    public function testNestedTags(): void
    {

        $body = "@candoall:users:read|users:update\n"
            . "outer\n"
            . "@can:users:delete\n"
            . "hidden\n"
            . "@endcan\n"
            . "@candoany:users:read\n"
            . "inner\n"
            . "@endcandoany\n"
            . "@endcandoall";

        $this->assertSame("outer\n\ninner\n\n", $this->filters->addTemplateTags($body));

    }

    /**
     * @throws UserServiceException
     */
    public function testNestedSameTags(): void
    {
        $body = "@can:users:read\na\n@can:users:delete\nb\n@endcan\nc\n@endcan";
        $this->assertSame("a\n\nc\n", $this->filters->addTemplateTags($body));
    }

    /**
     * @throws UserServiceException
     */
    public function testClosingTagWithoutOpeningTagIsRemoved(): void
    {
        $this->assertSame("x\n\n\n\ny", $this->filters->addTemplateTags("x\n@endcandoall\n@endcandoany\n@endcan\ny"));
    }

    public function testUnclosedCanThrows(): void
    {
        $this->expectException(UserServiceException::class);
        $this->filters->addTemplateTags("@can:users:read\nshown");
    }

    public function testUnclosedCanDoAnyThrows(): void
    {
        $this->expectException(UserServiceException::class);
        $this->filters->addTemplateTags("@candoany:users:read\nshown");
    }

    public function testUnclosedCanDoAllThrows(): void
    {
        $this->expectException(UserServiceException::class);
        $this->filters->addTemplateTags("@candoall:users:read\nshown");
    }

}
