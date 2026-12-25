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

namespace core\iplookup;

/**
 * Tests for the default IP lookup provider.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(default_provider::class)]
final class default_provider_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once("{$CFG->libdir}/filelib.php");
    }

    /**
     * Setup the GeoIP2File system.
     */
    private function setup_geoip2file(): void {
        global $CFG;
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";
    }

    /**
     * Test that private and invalid IP addresses return an error without a lookup.
     */
    public function test_private_and_invalid_ip(): void {
        $this->resetAfterTest();
        $this->setup_geoip2file();

        $location = (new default_provider())->find('10.0.0.1', 'en');
        $this->assertEquals(get_string('iplookupprivate', 'error'), $location->error);
        $this->assertNull($location->city);

        $location = (new default_provider())->find('not an ip', 'en');
        $this->assertEquals(get_string('invalidipformat', 'error'), $location->error);
        $this->assertNull($location->city);
    }

    /**
     * Test that a lookup fails when there is no source of locations.
     */
    public function test_no_source(): void {
        $this->resetAfterTest();
        $location = (new default_provider())->find('8.8.8.8', 'en');
        $this->assertEquals(get_string('iplookupfailed', 'error', '8.8.8.8'), $location->error);
    }

    /**
     * Test that GeoIP2 lookups are not cached, as reading the local file is cheap.
     */
    public function test_geoip2_lookups_are_not_cached(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setup_geoip2file();
        $cache = \cache::make('core', 'iplookup');

        $location = (new default_provider())->find('81.2.69.142', 'en');
        $this->assertFalse($location->has_error());
        $this->assertFalse($cache->get('geoip2_en_81_2_69_142'));
        $this->assertFalse($cache->get('geoplugin_en_81_2_69_142'));
    }
}
