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
 * Tests for the deprecated IP lookup functions.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('iplookup_find_location')]
final class iplookup_lib_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once("{$CFG->libdir}/filelib.php");
        require_once("{$CFG->dirroot}/iplookup/lib.php");
    }

    /**
     * Test that the deprecated function still returns the previous array format.
     */
    public function test_iplookup_find_location(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";

        $info = iplookup_find_location('81.2.69.142');
        $this->assertDebuggingCalled();

        $this->assertNull($info['error']);
        $this->assertEquals('London', $info['city']);
        $this->assertEquals('United Kingdom', $info['country']);
        $this->assertEquals(['London', 'United Kingdom'], $info['title']);
        $this->assertIsFloat($info['latitude']);
        $this->assertIsFloat($info['longitude']);

        $info = iplookup_find_location('8.8.8.8');
        $this->assertDebuggingCalled();
        $this->assertNotEmpty($info['error']);
        $this->assertSame([], $info['title']);
    }
}
