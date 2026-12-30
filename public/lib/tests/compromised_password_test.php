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

namespace core;

use core\hook\check_password_compromised;

/**
 * Tests for compromised password handling.
 *
 * @package    core
 * @category   test
 * @covers     \core\authentication\password
 * @covers     ::authenticate_user_login
 * @covers     \core\hook\check_password_compromised
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class compromised_password_test extends \advanced_testcase {
    /** @var string A password the fake breach service reports as compromised. */
    private const BADPASSWORD = 'Compromised-pass1!';

    /**
     * The password service under test.
     *
     * @return \core\authentication\password
     */
    private function password_service(): \core\authentication\password {
        return \core\di::get(\core\authentication\password::class);
    }

    /**
     * Report BADPASSWORD as compromised.
     */
    private function enable_breach_check(): void {
        $this->redirectHook(
            check_password_compromised::class,
            static function (check_password_compromised $hook): void {
                if ($hook->password === self::BADPASSWORD) {
                    $hook->add_error('Password found in a data breach');
                }
            },
        );
    }

    public function test_hook_keeps_every_error(): void {
        $hook = new check_password_compromised('abc');
        $this->assertSame('', $hook->get_error());

        $hook->add_error('First');
        $hook->add_error('  ');
        $hook->add_error('Second');
        $this->assertSame('First Second', $hook->get_error());
    }

    public function test_get_compromised_error_passes_the_user_to_callbacks(): void {
        $this->resetAfterTest();

        $seen = null;
        $this->redirectHook(
            check_password_compromised::class,
            static function (check_password_compromised $hook) use (&$seen): void {
                $seen = $hook->user;
            },
        );

        $user = $this->getDataGenerator()->create_user();
        $this->password_service()->get_compromised_error('abc', $user);
        $this->assertSame($user->id, $seen->id);
    }

    public function test_password_policy_rejects_a_compromised_password(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->passwordpolicy = 1;
        $CFG->minpasswordlength = 1;
        $CFG->minpassworddigits = 0;
        $CFG->minpasswordlower = 0;
        $CFG->minpasswordupper = 0;
        $CFG->minpasswordnonalphanum = 0;
        $CFG->maxconsecutiveidentchars = 0;

        $this->redirectHook(
            check_password_compromised::class,
            static function (check_password_compromised $hook): void {
                if ($hook->password === 'bad') {
                    $hook->add_error('Found in a data breach');
                }
            },
        );

        $errmsg = '';
        $this->assertFalse(check_password_policy('bad', $errmsg));
        $this->assertStringContainsString('Found in a data breach', $errmsg);
        $this->assertContains('Found in a data breach', get_password_policy_errors('bad'));

        $errmsg = '';
        $this->assertTrue(check_password_policy('good', $errmsg));

        // Rejected even when the password policy is off.
        $CFG->passwordpolicy = 0;
        $errmsg = '';
        $this->assertFalse(check_password_policy('bad', $errmsg));
        $this->assertStringContainsString('Found in a data breach', $errmsg);
    }

    public function test_plugins_are_asked_once_per_password_and_user(): void {
        $this->resetAfterTest();

        $calls = 0;
        $this->redirectHook(
            check_password_compromised::class,
            static function () use (&$calls): void {
                $calls++;
            },
        );

        $user = $this->getDataGenerator()->create_user();
        $this->password_service()->get_compromised_error('abc', $user);
        $this->password_service()->get_compromised_error('abc', $user);
        $this->assertSame(1, $calls);

        $this->password_service()->get_compromised_error('abc');
        $this->password_service()->get_compromised_error('different', $user);
        $this->assertSame(3, $calls);
    }

    public function test_mark_compromised_only_acts_on_a_change(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $sink = $this->redirectEvents();
        $this->password_service()->mark_compromised($user, false, 'nothing to do');
        $this->assertCount(0, $sink->get_events());

        $this->password_service()->mark_compromised($user, true, 'first');
        $this->password_service()->mark_compromised($user, true, 'again');
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\user_compromised::class, $events[0]);
        $this->assertEquals(1, $DB->get_field('user', 'iscompromised', ['id' => $user->id]));

        $sink->clear();
        $this->password_service()->mark_compromised($user, false, 'cleared');
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\core\event\user_compromise_cleared::class, $events[0]);
        $this->assertEquals(0, $DB->get_field('user', 'iscompromised', ['id' => $user->id]));
        $sink->close();
    }

    /**
     * Log in and expect to be sent to reset the password.
     *
     * @param string $username
     * @param string $password
     */
    private function assert_login_redirects_to_reset(string $username, string $password): void {
        try {
            authenticate_user_login($username, $password);
            $this->fail('Expected a redirect to the forgot password page');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    public function test_flagged_user_must_reset_password_after_correct_login(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['password' => 'Fine-pass1!']);
        $this->password_service()->mark_compromised($user, true, 'test');
        $hash = $DB->get_field('user', 'password', ['id' => $user->id]);

        $this->assert_login_redirects_to_reset($user->username, 'Fine-pass1!');

        // They are not asked to change it, as an attacker holding the password could do that.
        $this->assertEmpty(get_user_preferences('auth_forcepasswordchange', null, $user));
        $this->assertEquals(1, $DB->get_field('user', 'iscompromised', ['id' => $user->id]));
        $this->assertSame($hash, $DB->get_field('user', 'password', ['id' => $user->id]));
    }

    public function test_flag_is_not_revealed_by_a_wrong_password(): void {
        $this->resetAfterTest();
        $_SERVER['HTTP_USER_AGENT'] = 'phpunit';
        $user = $this->getDataGenerator()->create_user(['password' => 'Fine-pass1!']);
        $this->password_service()->mark_compromised($user, true, 'test');

        // Same outcome as for an unflagged user: a plain failure, and no redirect.
        $this->assertFalse(authenticate_user_login($user->username, 'Wrong-pass1!'));
    }

    public function test_compromised_password_found_at_login_flags_the_user_and_sends_them_to_reset(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->enable_breach_check();
        $CFG->passwordpolicycheckonlogin = 1;

        $user = $this->getDataGenerator()->create_user(['password' => self::BADPASSWORD]);
        $hash = $DB->get_field('user', 'password', ['id' => $user->id]);

        $sink = $this->redirectEvents();
        $this->assert_login_redirects_to_reset($user->username, self::BADPASSWORD);
        $events = $sink->get_events();
        $sink->close();

        $this->assertEquals(1, $DB->get_field('user', 'iscompromised', ['id' => $user->id]));
        $this->assertSame($hash, $DB->get_field('user', 'password', ['id' => $user->id]));

        $compromised = array_filter($events, static fn($e) => $e instanceof \core\event\user_compromised);
        $this->assertCount(1, $compromised);
        $this->assertSame(
            get_string('eventusercompromisereasonwhenloggingin'),
            reset($compromised)->other['reason'],
        );
    }
}
