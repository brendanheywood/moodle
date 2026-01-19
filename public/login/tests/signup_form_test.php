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

/**
 * Tests for the location defaults of the sign up form.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\login_signup_form::class)]
final class signup_form_test extends \advanced_testcase {
    /**
     * Get the default city and country of the sign up form for a visitor in London.
     *
     * @return array the city and country
     */
    private function get_form_defaults(): array {
        global $CFG;
        require_once($CFG->dirroot . '/login/signup_form.php');

        $_SERVER['REMOTE_ADDR'] = '81.2.69.142';
        $form = new \login_signup_form();
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        return [$mform->exportValue('city'), $mform->exportValue('country')];
    }

    /**
     * Test the location defaults with the IP address lookup setting on, off and unset.
     */
    public function test_location_lookup_setting(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";
        $CFG->registerauth = 'email';
        $CFG->auth = 'email';
        $CFG->country = 'AU';
        $CFG->defaultcity = 'Sydney';

        $CFG->signuplocationlookup = 1;
        $this->assertSame(['London', 'GB'], $this->get_form_defaults());

        // Unset, as before the setting default is applied by an upgrade, counts as on.
        unset($CFG->signuplocationlookup);
        $this->assertSame(['London', 'GB'], $this->get_form_defaults());

        $CFG->signuplocationlookup = 0;
        $this->assertSame(['Sydney', 'AU'], $this->get_form_defaults());
    }
}
