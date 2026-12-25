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
 * Tests for the GeoIP2 database IP lookup provider.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(geoip2_provider::class)]
final class geoip2_provider_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once("{$CFG->libdir}/filelib.php");
    }

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";
    }

    /**
     * Test that a lookup doesn't throw up GeoIp2 exceptions.
     *
     * Also checks that repeated lookups in the same request work.
     */
    public function test_not_found_ip(): void {
        foreach ([1, 2] as $attempt) {
            $location = (new geoip2_provider())->find('8.8.8.8', 'en');

            $this->assertTrue($location->has_error());
            $this->assertEquals('Cannot find geo information about this IP address 8.8.8.8', $location->error);
            $this->assertNull($location->latitude);
            $this->assertNull($location->longitude);
            $this->assertNull($location->city);
            $this->assertNull($location->region);
            $this->assertNull($location->country);
        }
    }

    /**
     * Test that a missing or corrupt database file is a failed lookup rather than an exception.
     */
    public function test_unreadable_database(): void {
        global $CFG;

        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/README.txt";
        $this->assertTrue((new geoip2_provider())->find('81.2.69.142', 'en')->has_error());

        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/missing.mmdb";
        $this->assertTrue((new geoip2_provider())->find('81.2.69.142', 'en')->has_error());
    }

    /**
     * Test that an invalid IP address is a failed lookup rather than an exception.
     */
    public function test_invalid_ip(): void {
        $location = (new geoip2_provider())->find('not an ip', 'en');
        $this->assertTrue($location->has_error());
    }

    /**
     * Test that the region and translated place names are returned.
     */
    public function test_region_and_translated_names(): void {
        $location = (new geoip2_provider())->find('81.2.69.142', 'en');
        $this->assertFalse($location->has_error());
        $this->assertEquals('London', $location->city);
        $this->assertEquals('England', $location->region);
        $this->assertEquals('GB', $location->countrycode);
        $this->assertEquals('London, England, United Kingdom', $location->get_display_name());
        $this->assertTrue($location->has_coordinates());

        $location = (new geoip2_provider())->find('81.2.69.142', 'ru');
        $this->assertEquals('Лондон', $location->city);
    }

    /**
     * Test that Moodle language codes are matched to GeoIP2 locales, and fall back to the English name.
     *
     * @param string $lang Moodle language code
     * @param string $expected expected city name
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('moodle_language_code_provider')]
    public function test_translated_names_match_moodle_language_codes(string $lang, string $expected): void {
        $location = (new geoip2_provider())->find('81.2.69.142', $lang);
        $this->assertEquals($expected, $location->city);
    }

    /**
     * Test that the timezone of the location is returned.
     */
    public function test_timezone(): void {
        $this->assertSame('Europe/London', (new geoip2_provider())->find('81.2.69.142', 'en')->timezone);
    }

    /**
     * Data provider for test_translated_names_match_moodle_language_codes().
     *
     * @return array
     */
    public static function moodle_language_code_provider(): array {
        return [
            'Region falls back to the base language' => ['en_au', 'London'],
            'Underscore code matches a hyphenated locale' => ['pt_br', 'Londres'],
            'Language without a locale falls back to English' => ['zh_tw', 'London'],
        ];
    }

    /**
     * Test the format of data returned for IPv4 and IPv6 addresses.
     *
     * @param string $ip The IP to test
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ip_provider')]
    public function test_ip(string $ip): void {
        $location = (new geoip2_provider())->find($ip, 'en');

        $this->assertIsFloat($location->latitude);
        $this->assertIsFloat($location->longitude);
        $this->assertIsString($location->city);
        $this->assertIsString($location->country);
        $this->assertFalse($location->has_error());
    }

    /**
     * Data provider for test_ip().
     *
     * @return array
     */
    public static function ip_provider(): array {
        return [
            'IPv4: IPV4 test' => ['81.2.69.142'],
            'IPv6: IPV6 test' => ['2001:252:1::1:1:1'],
        ];
    }
}
