<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace core\authentication;

use core\authentication;
use core\event\user_login_failed;
use core_auth\exception\auth_disabled_exception;
use core_auth\exception\user_not_confirmed_exception;
use core_auth\exception\user_suspended_exception;
use core_auth\validate_user;

/**
 * Login for single sign-on (SSO) auth plugins.
 *
 * Use this instead of authenticate_user_login() in auth plugins which do not have a password for the user, because
 * the identity provider has already verified them.
 *
 * Note: This class should be fetched using DI.
 *
 * @package    core
 * @copyright  2026 Catalyst IT
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sso {
    /**
     * Constructor.
     *
     * @param authentication $authentication The authentication plugin registry
     * @param validate_user $uservalidator The user validator
     */
    public function __construct(
        /** @var authentication The authentication plugin registry */
        protected readonly authentication $authentication,
        /** @var validate_user The user validator */
        protected readonly validate_user $uservalidator,
    ) {
    }

    /**
     * Authenticates a user who has already been verified by an external identity provider.
     *
     * There is no password to check, so unlike authenticate_user_login() this does not call the plugin's user_login(),
     * does not check the password policy, does not update the stored password hash, and does not require a login
     * token or captcha. It does not check or reset the account lockout, as that only protects against password
     * guessing.
     *
     * It does find the user (creating or syncing them if allowed), rejects deleted, suspended and unconfirmed
     * accounts, checks that the vouching auth plugin is enabled and by default that the user belongs to it, and
     * fires the user_login_failed event when it refuses.
     *
     * After this returns a user you need to call complete_user_login() to set the session up.
     *
     * Note: this works only with non-mnet accounts!
     *
     * @param string $username Username (or also email if $CFG->authloginviaemail enabled) vouched for by the identity provider.
     * @param string $auth Name of the auth plugin which is vouching for the user, for example 'oidc'.
     * @param int|null $failurereason Set to one of the AUTH_LOGIN_* constants, AUTH_LOGIN_OK on success.
     * @param bool $createuser Create the user on first login, unless $CFG->authpreventaccountcreation is set.
     * @param bool $syncuser Update the user record from the external source, if the user's auth plugin supports it.
     * @param bool $anyuserauth Let users of any auth method log in, not only those of $auth. For plugins like oauth2
     *      which link a login to an existing account whatever its own auth method is.
     * @return \stdClass|false A user object or false if the login was refused.
     */
    public function authenticate_user(
        string $username,
        string $auth,
        ?int &$failurereason = null,
        bool $createuser = true,
        bool $syncuser = true,
        bool $anyuserauth = false,
    ): \stdClass|false {
        global $CFG, $DB;
        require_once("{$CFG->libdir}/authlib.php");

        $refuse = function (int $reason, int $userid = 0) use (&$failurereason, &$username): bool {
            $failurereason = $reason;
            $data = ['other' => ['username' => $username, 'reason' => $reason]];
            if ($userid) {
                $data['userid'] = $userid;
            }
            user_login_failed::create($data)->trigger();
            return false;
        };

        $authsenabled = $this->authentication->get_enabled_plugins();
        if (!in_array($auth, $authsenabled)) {
            return $refuse(AUTH_LOGIN_UNAUTHORISED);
        }
        $authplugin = $this->authentication->get_plugin($auth);

        // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
        if ($user = get_complete_user_data('username', $username, $CFG->mnet_localhost_id)) {
            // We have found the user.
        } else if (!empty($CFG->authloginviaemail)) {
            if ($email = clean_param($username, PARAM_EMAIL)) {
                $select = "mnethostid = :mnethostid AND LOWER(email) = LOWER(:email) AND deleted = 0";
                $params = ['mnethostid' => $CFG->mnet_localhost_id, 'email' => $email];
                $users = $DB->get_records_select('user', $select, $params, 'id', 'id', 0, 2);
                if (count($users) === 1) {
                    // Use email for login only if unique.
                    $user = get_complete_user_data('id', reset($users)->id);
                    $username = $user->username;
                }
            }
        }

        if ($user) {
            if (!$anyuserauth) {
                if (empty($user->auth)) {
                    // For some reason auth isn't set yet.
                    $DB->set_field('user', 'auth', $auth, ['id' => $user->id]);
                    $user->auth = $auth;
                } else if ($user->auth !== $auth) {
                    return $refuse(AUTH_LOGIN_UNAUTHORISED, $user->id);
                }
            }

            // The user's own auth plugin is used for the user specific steps, as authenticate_user_login() does.
            if (in_array($user->auth, $authsenabled)) {
                $userplugin = $this->authentication->get_plugin($user->auth);
                $userplugin->pre_user_login_hook($user);
            }

            try {
                $this->uservalidator->validate_before_web_login($user);
                $this->uservalidator->validate_is_confirmed($user);
            } catch (user_suspended_exception | auth_disabled_exception $e) {
                return $refuse(AUTH_LOGIN_SUSPENDED);
            } catch (user_not_confirmed_exception $e) {
                return $refuse(AUTH_LOGIN_UNAUTHORISED, $user->id);
            }

            if ($syncuser && $userplugin->is_synchronised_with_external()) {
                $user = update_user_record_by_id($user->id);
            }
        } else {
            // Check if there's a deleted record (cheaply), this should not happen because we mangle usernames in delete_user().
            $deleted = ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 1];
            if ($DB->get_field('user', 'id', $deleted)) {
                return $refuse(AUTH_LOGIN_NOUSER);
            }
            if (!$createuser) {
                return $refuse(AUTH_LOGIN_NOUSER);
            }
            if (!empty($CFG->authpreventaccountcreation)) {
                return $refuse(AUTH_LOGIN_UNAUTHORISED);
            }
            $user = create_user_record($username, '', $auth);
            $userplugin = $authplugin;
        }

        $userplugin->sync_roles($user);

        foreach ($authsenabled as $enabled) {
            // There is no password, so the hooks get an empty one.
            $this->authentication->get_plugin($enabled)->user_authenticated_hook($user, $username, '');
        }

        if (empty($user->id)) {
            return $refuse(AUTH_LOGIN_NOUSER);
        }

        try {
            $this->uservalidator->validate_is_not_suspended($user);
        } catch (user_suspended_exception $e) {
            return $refuse(AUTH_LOGIN_SUSPENDED);
        }

        $failurereason = AUTH_LOGIN_OK;
        return $user;
    }
}
