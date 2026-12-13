<?php

namespace Bayfront\BonesService\User\Filters;

use Bayfront\Bones\Abstracts\FilterSubscriber;
use Bayfront\Bones\Application\Services\Filters\FilterSubscription;
use Bayfront\Bones\Interfaces\FilterSubscriberInterface;
use Bayfront\BonesService\User\Exceptions\UserServiceException;
use Bayfront\BonesService\User\UserService;

class UserServiceFilters extends FilterSubscriber implements FilterSubscriberInterface
{

    protected UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * @inheritDoc
     * @return array<FilterSubscription>
     */
    public function getSubscriptions(): array
    {
        return [
            new FilterSubscription('webapp.response.body', [$this, 'addTemplateTags'], 10)
        ];
    }

    /**
     * Add support for template tags:
     * - @candoany
     * - @candoall
     * - @can
     *
     * @param string $body
     * @return string
     * @throws UserServiceException
     */
    public function addTemplateTags(string $body): string
    {

        /*
         * The following regex parses from the inside out to support nested tags
         */

        $body = $this->processCanDoAny($body);
        $body = $this->processCanDoall($body);
        return $this->processCan($body);

    }

    /**
     * @param string $body
     * @return string
     * @throws UserServiceException
     */
    private function processCanDoAny(string $body): string
    {

        $stack = [];
        $output = '';
        $offset = 0;

        if (preg_match_all(
            '/@candoany:[^\n]++\R|@endcandoany/',
            $body,
            $matches,
            PREG_OFFSET_CAPTURE
        ) === false) {
            throw new UserServiceException('Unable to parse @candoany template tags: ' . preg_last_error_msg());
        }

        foreach ($matches[0] as $match) {

            $token = $match[0];
            $pos = (int) $match[1];

            // Add text before this token
            $text = substr($body, $offset, $pos - $offset);

            if (!empty($stack)) {
                $stack[count($stack) - 1]['content'] .= $text;
            } else {
                $output .= $text;
            }

            if (str_starts_with($token, '@candoany:')) { // Opening tag: @candoany:perm1|perm2

                if (preg_match('/@candoany:([^\n]++)\R/', $token, $perm_match)) {
                    $permissions = array_map(
                        'trim',
                        explode('|', $perm_match[1])
                    );
                } else {
                    $permissions = [];
                }

                $stack[] = [
                    'permissions' => $permissions,
                    'content' => ''
                ];

            } else { // Closing tag: @endcandoany

                $block = array_pop($stack);

                if ($block === null) { // Closing tag without an opening tag
                    $offset = $pos + strlen($token);
                    continue;
                }

                $result = $this->userService->hasAnyPermissions($block['permissions']) ? $block['content'] : '';

                if (!empty($stack)) {
                    $stack[count($stack) - 1]['content'] .= $result;
                } else {
                    $output .= $result;
                }
            }

            $offset = $pos + strlen($token);
        }

        // Append remaining content
        $output .= substr($body, $offset);

        // Check for unclosed tags
        if (!empty($stack)) {
            throw new UserServiceException('Unclosed @candoany template tag block detected');
        }

        return $output;

    }

    /**
     * @param string $body
     * @return string
     * @throws UserServiceException
     */
    private function processCanDoAll(string $body): string
    {

        $stack = [];
        $output = '';
        $offset = 0;

        if (preg_match_all(
            '/@candoall:[^\n]++\R|@endcandoall/',
            $body,
            $matches,
            PREG_OFFSET_CAPTURE
        ) === false) {
            throw new UserServiceException('Unable to parse @candoall template tags: ' . preg_last_error_msg());
        }

        foreach ($matches[0] as $match) {

            $token = $match[0];
            $pos = (int) $match[1];

            // Add text before this token
            $text = substr($body, $offset, $pos - $offset);

            if (!empty($stack)) {
                $stack[count($stack) - 1]['content'] .= $text;
            } else {
                $output .= $text;
            }

            if (str_starts_with($token, '@candoall:')) { // Opening tag: @candoall:perm1|perm2

                if (preg_match('/@candoall:([^\n]++)\R/', $token, $perm_match)) {
                    $permissions = array_map(
                        'trim',
                        explode('|', $perm_match[1])
                    );
                } else {
                    $permissions = [];
                }

                $stack[] = [
                    'permissions' => $permissions,
                    'content' => ''
                ];

            } else { // Closing tag: @endcandoall

                $block = array_pop($stack);

                if ($block === null) { // Closing tag without an opening tag
                    $offset = $pos + strlen($token);
                    continue;
                }

                $result = $this->userService->hasAllPermissions($block['permissions']) ? $block['content'] : '';

                if (!empty($stack)) {
                    $stack[count($stack) - 1]['content'] .= $result;
                } else {
                    $output .= $result;
                }
            }

            $offset = $pos + strlen($token);
        }

        // Append remaining content
        $output .= substr($body, $offset);

        // Check for unclosed tags
        if (!empty($stack)) {
            throw new UserServiceException('Unclosed @candoall template tag block detected');
        }

        return $output;

    }

    /**
     * @param string $body
     * @return string
     * @throws UserServiceException
     */
    private function processCan(string $body): string
    {

        $stack = [];
        $output = '';
        $offset = 0;

        if (preg_match_all(
            '/@can:[^\n]++\R|@endcan/',
            $body,
            $matches,
            PREG_OFFSET_CAPTURE
        ) === false) {
            throw new UserServiceException('Unable to parse @can template tags: ' . preg_last_error_msg());
        }

        foreach ($matches[0] as $match) {

            $token = (string) $match[0];
            $pos = (int) $match[1];

            // Text before this token
            $text = substr($body, $offset, $pos - $offset);

            if (!empty($stack)) {
                $stack[count($stack) - 1]['content'] .= $text;
            } else {
                $output .= $text;
            }

            if (str_starts_with($token, '@can:')) { // Opening tag: @can:permission

                $permission = null;

                if (preg_match('/@can:([^\n]++)\R/', $token, $perm_match)) {
                    $permission = trim($perm_match[1]);
                }

                $stack[] = [
                    'permission' => $permission,
                    'content' => ''
                ];

            } else { // Closing tag: @endcan

                $block = array_pop($stack);

                if ($block === null) { // Closing tag without an opening tag
                    $offset = $pos + strlen($token);
                    continue;
                }

                $has_permission = $block['permission'] !== null && $this->userService->hasPermission($block['permission']);

                $result = $has_permission ? $block['content'] : '';

                if (!empty($stack)) {
                    $stack[count($stack) - 1]['content'] .= $result;
                } else {
                    $output .= $result;
                }
            }

            $offset = $pos + strlen($token);

        }

        // Append remaining content
        $output .= substr($body, $offset);

        // Check for unclosed tags
        if (!empty($stack)) {
            throw new UserServiceException('Unclosed @can template tag block detected');
        }

        return $output;
    }

}