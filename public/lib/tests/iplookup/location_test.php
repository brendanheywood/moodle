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
 * Tests for the iplookup location.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(location::class)]
final class location_test extends \basic_testcase {
    /**
     * Test the readable place name.
     *
     * @param location $location The location.
     * @param string $expected The expected display name.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('display_name_provider')]
    public function test_get_display_name(location $location, string $expected): void {
        $this->assertSame($expected, $location->get_display_name());
    }

    /**
     * Data provider for test_get_display_name().
     *
     * @return array
     */
    public static function display_name_provider(): array {
        return [
            'City, region and country' => [
                new location(city: 'Sydney', region: 'New South Wales', country: 'Australia'),
                'Sydney, New South Wales, Australia',
            ],
            'No city' => [new location(region: 'New South Wales', country: 'Australia'), 'New South Wales, Australia'],
            'No region' => [new location(city: 'Sydney', country: 'Australia'), 'Sydney, Australia'],
            'Empty city and region' => [new location(city: '', region: '', country: 'Australia'), 'Australia'],
            'Country only' => [new location(country: 'Australia'), 'Australia'],
            'Region repeats the city' => [
                new location(city: 'Berlin', region: 'Berlin', country: 'Germany'),
                'Berlin, Germany',
            ],
            'City and country the same' => [
                new location(city: 'Hong Kong', country: 'Hong Kong'),
                'Hong Kong',
            ],
            'All three the same' => [
                new location(city: 'Singapore', region: 'singapore', country: 'Singapore'),
                'Singapore',
            ],
            'Different but similar names' => [
                new location(city: 'Washington', region: 'Washington, D.C.', country: 'United States'),
                'Washington, Washington, D.C., United States',
            ],
            'Nothing known' => [new location(), ''],
            'Failed' => [location::failed('Oops'), ''],
        ];
    }

    /**
     * Test the error and coordinate checks.
     */
    public function test_has_error_and_has_coordinates(): void {
        $failed = location::failed('Oops');
        $this->assertTrue($failed->has_error());
        $this->assertFalse($failed->has_coordinates());
        $this->assertSame('Oops', $failed->error);

        $found = new location(latitude: -33.8, longitude: 150.9);
        $this->assertFalse($found->has_error());
        $this->assertTrue($found->has_coordinates());

        $this->assertFalse((new location(latitude: -33.8))->has_coordinates());
        // Zero is a valid coordinate.
        $this->assertTrue((new location(latitude: 0.0, longitude: 0.0))->has_coordinates());
    }

    /**
     * Test the template export.
     */
    public function test_export_for_template(): void {
        $location = new location(
            city: 'Sydney',
            country: 'Australia',
            countrycode: 'AU',
            latitude: -33.8,
            longitude: 150.9,
            timezone: 'Australia/Sydney',
        );
        $export = $location->export_for_template();

        $this->assertSame('Sydney, Australia', $export['displayname']);
        $this->assertTrue($export['hascoordinates']);
        $this->assertSame('AU', $export['countrycode']);
        $this->assertSame('Australia/Sydney', $export['timezone']);
    }

    /**
     * Test that only known timezone names are accepted.
     */
    public function test_clean_timezone(): void {
        $this->assertSame('Australia/Perth', location::clean_timezone('Australia/Perth'));
        $this->assertNull(location::clean_timezone('Not/AZone'));
        $this->assertNull(location::clean_timezone(''));
        $this->assertNull(location::clean_timezone(null));
    }
}
