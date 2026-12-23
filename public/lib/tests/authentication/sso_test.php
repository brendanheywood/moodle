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

use core\di;

/**
 * Tests for \core\authentication\sso.
 *
 * @package    core
 * @category   test
 * @copyright  2026 Catalyst IT
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sso::class)]
final class sso_test extends \advanced_testcase {
    /**
     * Get the SSO service via DI.
     *
     * @return sso
     */
    private function get_service(): sso {
        return di::get(sso::class);
    }

    public function test_authenticate_user(): void {
        global $CFG, $DB;

        $this->resetAfterTest();

        // A weak password must not matter, as SSO users have no password to check.
        $CFG->passwordpolicy = 1;
        $CFG->passwordpolicycheckonlogin = 1;
        $CFG->lockoutthreshold = 3;

        $user = $this->getDataGenerator()->create_user(['username' => 'ssouser', 'password' => 'a']);

        // A locked out account is not blocked, and its lockout is left alone.
        login_attempt_failed($user);
        login_attempt_failed($user);
        login_attempt_failed($user);
        $this->assertTrue(login_is_lockedout($user));

        $sink = $this->redirectEvents();
        $result = $this->get_service()->authenticate_user('ssouser', 'manual', $reason);
        $events = $sink->get_events();
        $sink->close();

        $this->assertEquals($user->id, $result->id);
        $this->assertEquals(AUTH_LOGIN_OK, $reason);
        $this->assertEmpty($events);
        $this->assertEmpty(\core\notification::fetch());
        $this->assertFalse(get_user_preferences('auth_forcepasswordchange', false, $user));
        $this->assertTrue(login_is_lockedout($user));

        // The stored password is not touched.
        $this->assertEquals($user->password, $DB->get_field('user', 'password', ['id' => $user->id]));
    }

    public function test_authenticate_user_any_user_auth(): void {
        $this->resetAfterTest();
        set_config('auth', 'manual,oauth2');

        $manual = $this->getDataGenerator()->create_user(['username' => 'manualuser', 'auth' => 'manual']);
        $nologin = $this->getDataGenerator()->create_user(['username' => 'nologinuser', 'auth' => 'nologin']);

        // By default the user has to belong to the plugin vouching for them.
        $this->assertFalse($this->get_service()->authenticate_user('manualuser', 'oauth2', $reason));
        $this->assertEquals(AUTH_LOGIN_UNAUTHORISED, $reason);

        // With any user auth, the user keeps their own auth method.
        $result = $this->get_service()->authenticate_user('manualuser', 'oauth2', $reason, anyuserauth: true);
        $this->assertEquals($manual->id, $result->id);
        $this->assertEquals('manual', $result->auth);
        $this->assertEquals(AUTH_LOGIN_OK, $reason);

        // But their own auth method still has to allow them to log in.
        $this->assertFalse($this->get_service()->authenticate_user('nologinuser', 'oauth2', $reason, anyuserauth: true));
        $this->assertEquals(AUTH_LOGIN_SUSPENDED, $reason);

        // And the plugin vouching for them has to be enabled.
        set_config('auth', 'manual');
        $this->assertFalse($this->get_service()->authenticate_user('manualuser', 'oauth2', $reason, anyuserauth: true));
        $this->assertEquals(AUTH_LOGIN_UNAUTHORISED, $reason);
    }

    public function test_authenticate_user_creates_user(): void {
        global $CFG, $DB;

        $this->resetAfterTest();

        $reason = null;
        $this->assertFalse($this->get_service()->authenticate_user('newuser', 'manual', $reason, false));
        $this->assertEquals(AUTH_LOGIN_NOUSER, $reason);
        $this->assertFalse($DB->record_exists('user', ['username' => 'newuser']));

        $CFG->authpreventaccountcreation = 1;
        $this->assertFalse($this->get_service()->authenticate_user('newuser', 'manual', $reason));
        $this->assertEquals(AUTH_LOGIN_UNAUTHORISED, $reason);
        $this->assertFalse($DB->record_exists('user', ['username' => 'newuser']));

        $CFG->authpreventaccountcreation = 0;
        $result = $this->get_service()->authenticate_user('newuser', 'manual', $reason);
        $this->assertEquals('newuser', $result->username);
        $this->assertEquals(AUTH_LOGIN_OK, $reason);
        $this->assertTrue($DB->record_exists('user', ['username' => 'newuser', 'auth' => 'manual']));
    }

    /**
     * Logins which are refused, with the reason and the user_login_failed event.
     *
     * @param array $userdata Extra data for the user.
     * @param string $auth The auth plugin vouching for the user.
     * @param int $expectedreason The expected AUTH_LOGIN_* reason.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('authenticate_user_refused_provider')]
    public function test_authenticate_user_refused(array $userdata, string $auth, int $expectedreason): void {
        $this->resetAfterTest();

        $this->getDataGenerator()->create_user(['username' => 'ssouser'] + $userdata);

        $sink = $this->redirectEvents();
        $reason = null;
        $this->assertFalse($this->get_service()->authenticate_user('ssouser', $auth, $reason));
        $events = $sink->get_events();
        $sink->close();

        $this->assertEquals($expectedreason, $reason);
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\user_login_failed::class, $events[0]);
        $this->assertEquals($expectedreason, $events[0]->other['reason']);
    }

    /**
     * Data provider for test_authenticate_user_refused.
     *
     * @return array
     */
    public static function authenticate_user_refused_provider(): array {
        return [
            'suspended' => [['suspended' => 1], 'manual', AUTH_LOGIN_SUSPENDED],
            'unconfirmed' => [['confirmed' => 0], 'manual', AUTH_LOGIN_UNAUTHORISED],
            'user belongs to another auth plugin' => [['auth' => 'nologin'], 'manual', AUTH_LOGIN_UNAUTHORISED],
            'auth plugin not enabled' => [[], 'ldap', AUTH_LOGIN_UNAUTHORISED],
        ];
    }
}
