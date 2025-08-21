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
 * @covers     \core\hook\check_password_compromised
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class compromised_password_test extends \advanced_testcase {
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
}
