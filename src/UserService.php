<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

/** @noinspection PhpUnused */

namespace Bayfront\BonesService\User;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Abstracts\Service;
use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\Bones\Exceptions\ServiceException;
use Bayfront\BonesService\User\Events\UserServiceEvents;
use Bayfront\BonesService\User\Exceptions\UserServiceException;
use Bayfront\BonesService\User\Filters\UserServiceFilters;
use Bayfront\Cookies\Cookie;
use Bayfront\Encryptor\DecryptException;
use Bayfront\Encryptor\EncryptException;
use Bayfront\Encryptor\Encryptor;
use Bayfront\SessionManager\Session;

class UserService extends Service
{

    public EventService $events;
    public FilterService $filters;
    public Encryptor $encryptor;
    public Session $session;

    /**
     * @var array<string, mixed>
     */
    public array $config;

    /**
     * Has a refresh been attempted since the last login/logout?
     *
     * @var bool
     */
    private bool $refresh_attempted = false;

    /**
     * @param EventService $events
     * @param FilterService $filters
     * @param Encryptor $encryptor
     * @param Session $session
     * @param array<string, mixed> $config
     * @throws UserServiceException
     */
    public function __construct(EventService $events, FilterService $filters, Encryptor $encryptor, Session $session, array $config)
    {

        $this->events = $events;
        $this->filters = $filters;
        $this->encryptor = $encryptor;
        $this->session = $session;
        $this->config = $config;
        parent::__construct($events);

        // Enqueue events

        try {
            $events->addSubscriptions(new UserServiceEvents($this));
        } catch (ServiceException $e) {
            throw new UserServiceException('Unable to start UserService: ' . $e->getMessage(), $e->getCode(), $e);
        }

        // Enqueue filters

        try {
            $this->filters->addSubscriptions(new UserServiceFilters($this));
        } catch (ServiceException $e) {
            throw new UserServiceException('Unable to start UserService: ' . $e->getMessage(), $e->getCode(), $e);
        }

    }

    /**
     * Get user configuration value in dot notation.
     *
     * @param string $key (Key to return in dot notation)
     * @param mixed $default (Default value to return if not existing)
     * @return mixed
     */
    public function getConfig(string $key = '', mixed $default = null): mixed
    {
        return Arr::get($this->config, $key, $default);
    }

    /**
     * Get user configuration value in dot notation as a string.
     *
     * getConfig() returns mixed, which PHPStan level 9 does not allow to be cast
     * or passed to a string parameter without first checking its type.
     * This also ensures an invalid config value (e.g. an array) falls back to the default
     * rather than causing a warning or TypeError.
     *
     * @param string $key (Key to return in dot notation)
     * @param string $default (Default value to return if not existing or not a string)
     * @return string
     */
    private function getConfigString(string $key, string $default): string
    {
        $value = $this->getConfig($key, $default);
        return is_string($value) ? $value : $default;
    }

    /**
     * Get user configuration value in dot notation as an integer.
     *
     * getConfig() returns mixed, which PHPStan level 9 does not allow to be cast
     * or passed to an int parameter without first checking its type.
     * This also ensures an invalid config value (e.g. a non-numeric string) falls back to the default
     * rather than causing a TypeError or being silently cast to 0.
     *
     * @param string $key (Key to return in dot notation)
     * @param int $default (Default value to return if not existing or not numeric)
     * @return int
     * @noinspection PhpSameParameterValueInspection
     */
    private function getConfigInt(string $key, int $default): int
    {
        $value = $this->getConfig($key, $default);
        return is_numeric($value) ? (int)$value : $default;
    }

    /**
     * Login user.
     *
     * - Regenerate session ID
     * - Set user data to session
     * - Create refresh cookie if refresh token exists
     * - Do user.login event
     *
     * @param string $user_id
     * @param string $access_token
     * @param int $expiration (Expiration timestamp. 0 to not expire)
     * @param string $refresh_token
     * @param bool $remember (If true, refresh cookie will be saved)
     * @return void
     * @throws UserServiceException
     */
    public function login(string $user_id, string $access_token = '', int $expiration = 0, string $refresh_token = '', bool $remember = false): void
    {

        $cookie_value = $refresh_token;

        if ($refresh_token !== '' && $remember === true
            && $this->getConfig('refresh_cookie.encrypt', true) === true) {

            // Encrypt before the session is set so a failure does not leave a partial login

            try {
                $cookie_value = $this->encryptor->encryptString($refresh_token);
            } catch (EncryptException $e) {
                throw new UserServiceException('Unable to encrypt refresh token: ' . $e->getMessage(), 0, $e);
            }

        }

        // Prevent session fixation

        $this->session->regenerate(true);

        $this->session->set('user', [
            'id' => $user_id,
            'access_token' => [
                'value' => $access_token,
                'expiration' => $expiration
            ],
            'refresh_token' => $refresh_token
        ]);

        $this->refresh_attempted = false;

        if ($refresh_token !== '' && $remember === true) {
            Cookie::set($this->getConfigString('refresh_cookie.name', 'user_refresh'), $cookie_value, $this->getConfigInt('refresh_cookie.duration', 10080), $this->getConfigString('refresh_cookie.path', '/'), $this->getConfigString('refresh_cookie.domain', ''));
        }

        $this->events->doEvent('user.login', $user_id, $expiration);

    }

    /**
     * Logout user.
     *
     * - Destroy user session
     * - Remove refresh cookie, if existing
     * - Do user.logout event, if required
     *
     * @param bool $do_event (Do user.logout event?)
     * @return void
     */
    public function logout(bool $do_event = true): void
    {

        $id = $this->getId();
        Cookie::forget($this->getConfigString('refresh_cookie.name', 'user_refresh'), $this->getConfigString('refresh_cookie.path', '/'), $this->getConfigString('refresh_cookie.domain', ''));
        $this->session->startNew();
        $this->refresh_attempted = false;

        if ($do_event === true) {
            $this->events->doEvent('user.logout', $id);
        }

    }

    /**
     * Is user session valid?
     *
     * Checks for user ID and expiration.
     *
     * @return bool
     */
    private function sessionIsValid(): bool
    {

        $expiration = $this->getAccessTokenExpiration();

        if (($expiration > 0 && $expiration <= time())
            || $this->getId() === null) {
            return false;
        }

        return true;

    }

    /**
     * Is user logged in?
     *
     * Checks for user ID and expiration.
     *
     * If not, will trigger the user.refresh event once and reattempt.
     * The user.refresh event is not triggered again until the user is logged in or out.
     *
     * @return bool
     */
    public function isLoggedIn(): bool
    {

        if ($this->sessionIsValid()) {
            return true;
        }

        // Refresh once if needed

        if ($this->refresh_attempted === true) {
            return false;
        }

        $this->refresh_attempted = true; // Set before refreshing to prevent recursion from user.refresh subscribers
        $this->refresh();

        return $this->sessionIsValid();

    }

    /**
     * Trigger the user.refresh event if a refresh token is found
     * in the current session or in a refresh cookie.
     *
     * @return void
     */
    public function refresh(): void
    {

        // Get refresh token from session, if existing

        $refresh_token = $this->session->get('user.refresh_token', '');

        if ($refresh_token !== '') {
            $this->events->doEvent('user.refresh', $refresh_token, false);
            return;
        }

        // Get refresh token from cookie, if existing

        $refresh_token = Cookie::get($this->getConfigString('refresh_cookie.name', 'user_refresh'));

        if (!is_string($refresh_token) || $refresh_token === '') {
            return;
        }

        // Decrypt refresh token, if needed

        if ($this->getConfig('refresh_cookie.encrypt', true) === true) {

            try {
                $refresh_token = $this->encryptor->decryptString($refresh_token);
            } catch (DecryptException) {

                /*
                 * May wish to throw UserServiceException, as is done in the login method.
                 * This fails silently so as not to throw an exception when checking if logged in.
                 */

                return;

            }

        }

        $this->events->doEvent('user.refresh', $refresh_token, true);

    }

    /**
     * Get user ID, if defined.
     *
     * @return string|null
     */
    public function getId(): ?string
    {
        $id = $this->session->get('user.id');
        return is_string($id) ? $id : null;
    }

    /**
     * Get access token value.
     *
     * @return string
     */
    public function getAccessTokenValue(): string
    {
        $value = $this->session->get('user.access_token.value', '');
        return is_string($value) ? $value : '';
    }

    /**
     * Get access token expiration.
     *
     * @return int
     */
    public function getAccessTokenExpiration(): int
    {
        $expiration = $this->session->get('user.access_token.expiration', 0);
        return is_int($expiration) ? $expiration : 0;
    }

    /**
     * Set user permissions.
     *
     * @param array<string> $permissions
     * @return void
     */
    public function setPermissions(array $permissions): void
    {
        if ($this->isLoggedIn()) {
            $this->session->set('user.permissions', $permissions);
        }
    }

    /**
     * Get user permissions.
     *
     * @return array<mixed>
     */
    public function getPermissions(): array
    {
        $permissions = $this->session->get('user.permissions', []);
        return is_array($permissions) ? $permissions : [];
    }

    /**
     * Does user have permission?
     *
     * @param string $permission
     * @return bool
     */
    public function hasPermission(string $permission): bool
    {

        // Compared as strings, consistent with hasAnyPermissions and hasAllPermissions

        foreach ($this->getPermissions() as $user_permission) {
            if (is_scalar($user_permission) && (string)$user_permission === $permission) {
                return true;
            }
        }

        return false;

    }

    /**
     * Does user have any permissions?
     *
     * @param array<string> $permissions
     * @return bool
     */
    public function hasAnyPermissions(array $permissions): bool
    {
        return Arr::hasAnyValues($this->getPermissions(), $permissions);
    }

    /**
     * Does user have all permissions?
     *
     * @param array<string> $permissions
     * @return bool
     */
    public function hasAllPermissions(array $permissions): bool
    {
        return Arr::hasAllValues($this->getPermissions(), $permissions);
    }

    /**
     * Set a value for user session key in dot notation if logged in.
     *
     * @param string $key (Key to set in dot notation)
     * @param mixed $value
     * @return void
     */
    public function set(string $key, mixed $value): void
    {
        if ($this->isLoggedIn()) {
            $this->session->set('user.set.' . $key, $value);
        }
    }

    /**
     * Does user session key exist?
     *
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        return $this->session->has('user.set.' . $key);
    }

    /**
     * Get value of user session key in dot notation, or default value if not existing.
     *
     * @param string $key (Key to return in dot notation)
     * @param mixed $default (Default value to return if not existing)
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->session->get('user.set.' . $key, $default);
    }

    /**
     * Forget user session key in dot notation.
     *
     * @param string $key (Key to forget in dot notation)
     * @return void
     */
    public function forget(string $key): void
    {
        $this->session->forget('user.set.' . $key);
    }

}