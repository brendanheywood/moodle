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
 * Tests for the geoPlugin IP lookup provider.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(geoplugin_provider::class)]
final class geoplugin_provider_test extends \advanced_testcase {
    /**
     * Skip a test which needs the real geoPlugin service.
     *
     * To run these tests:
     * - PHPUNIT_LONGTEST should be defined as true in phpunit.xml or directly in config.php
     * - GeoPlugin API key should be defined in config.php as TEST_GEOIP_APIKEY
     */
    private function require_live_api(): void {
        global $CFG;
        if (!PHPUNIT_LONGTEST) {
            $this->markTestSkipped('PHPUNIT_LONGTEST is not defined');
        }

        if (!defined('TEST_GEOIP_APIKEY') || empty(TEST_GEOIP_APIKEY)) {
            $this->markTestSkipped('External geo tests are disabled.');
        }
        $CFG->geopluginapikey = TEST_GEOIP_APIKEY;
    }

    /**
     * Test IPv4 address
     */
    public function test_ipv4(): void {
        $this->require_live_api();
        $location = (new geoplugin_provider())->find('50.0.184.0', 'en');

        $this->assertIsFloat($location->latitude);
        $this->assertIsFloat($location->longitude);
        $this->assertIsString($location->city);
        $this->assertIsString($location->country);
        $this->assertFalse($location->has_error());
    }

    /**
     * Test IPv6 address
     */
    public function test_ipv6(): void {
        $this->require_live_api();
        $location = (new geoplugin_provider())->find('2403:300:a0e:f000::147', 'en');

        $this->assertFalse($location->has_error());
        $this->assertEquals('JP', $location->countrycode);
    }

    /**
     * Test an IPv6 address against a recorded geoPlugin response, which has no accuracy radius.
     */
    public function test_mocked_ipv6_response(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geopluginapikey = 'testkey';

        \curl::mock_response(json_encode([
            'geoplugin_request' => '2403:300:a0e:f000::147',
            'geoplugin_status' => '200',
            'geoplugin_region' => 'Shinjuku-ku',
            'geoplugin_areaCode' => null,
            'geoplugin_dmaCode' => null,
            'geoplugin_countryName' => 'Japan',
            'geoplugin_countryCode' => 'JP',
            'geoplugin_continentName' => 'Asia',
            'geoplugin_continentCode' => 'AS',
            'geoplugin_city' => 'Tokyo',
            'geoplugin_regionName' => 'Tokyo',
            'geoplugin_postal_code' => '102-0082',
            'geoplugin_longitude' => 139.6899,
            'geoplugin_latitude' => 35.6893,
            'geoplugin_timezone' => 'Asia/Tokyo',
            'geoplugin_currencyCode' => 'JPY',
            'languages' => ['ja'],
        ]));

        $location = (new geoplugin_provider())->find('2403:300:a0e:f000::147', 'en');

        $this->assertFalse($location->has_error());
        $this->assertEquals('Tokyo', $location->city);
        $this->assertEquals('Tokyo', $location->region);
        $this->assertEquals('JP', $location->countrycode);
        $this->assertEqualsWithDelta(35.6893, $location->latitude, 0.0001);
        $this->assertEqualsWithDelta(139.6899, $location->longitude, 0.0001);
        $this->assertSame('Asia/Tokyo', $location->timezone);
        $this->assertNull($location->accuracyradius);
        $this->assertEquals('Tokyo, Japan', $location->get_display_name());
    }

    /**
     * Test that place names are cleaned of markup but not HTML escaped.
     */
    public function test_mocked_names_are_cleaned_not_escaped(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geopluginapikey = 'testkey';

        \curl::mock_response(json_encode([
            'geoplugin_status' => 200,
            'geoplugin_countryCode' => 'FR',
            'geoplugin_city' => "Cap d'Agde & <b>Co</b>",
            'geoplugin_regionName' => 'Occitanie',
        ]));
        $location = (new geoplugin_provider())->find('2403:300:a0e:f000::147', 'en');

        $this->assertEquals("Cap d'Agde & Co", $location->city);
    }

    /**
     * Test that an unusable response is reported as an error.
     */
    public function test_mocked_invalid_response(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geopluginapikey = 'testkey';

        \curl::mock_response('not json');
        $location = (new geoplugin_provider())->find('2403:300:a0e:f000::147', 'en');

        $this->assertTrue($location->has_error());
    }

    /**
     * Test that missing coordinates are not mistaken for 0, 0.
     */
    public function test_mocked_missing_coordinates(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geopluginapikey = 'testkey';

        \curl::mock_response(json_encode([
            'geoplugin_status' => 200,
            'geoplugin_countryCode' => 'FR',
            'geoplugin_latitude' => '',
            'geoplugin_longitude' => null,
        ]));
        $location = (new geoplugin_provider())->find('1.1.1.1', 'en');

        $this->assertFalse($location->has_error());
        $this->assertNull($location->latitude);
        $this->assertNull($location->longitude);
        $this->assertFalse($location->has_coordinates());
    }

    /**
     * Test that an address geoPlugin cannot place is a failure, with nothing to cache.
     */
    public function test_mocked_unknown_address(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geopluginapikey = 'testkey';

        \curl::mock_response(json_encode([
            'geoplugin_request' => '1.1.1.1',
            'geoplugin_status' => '200',
            'geoplugin_countryCode' => null,
            'geoplugin_city' => null,
        ]));
        $location = (new geoplugin_provider())->find('1.1.1.1', 'en');

        $this->assertTrue($location->has_error());
    }

    /**
     * Test that successful lookups are cached, and failures are not.
     */
    public function test_lookups_are_cached(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geopluginapikey = 'testkey';
        $cache = \cache::make('core', 'iplookup');
        $key = 'geoplugin_en_81_2_69_142';

        \curl::mock_response(json_encode([
            'geoplugin_countryName' => 'United Kingdom',
            'geoplugin_countryCode' => 'GB',
            'geoplugin_city' => 'London',
            'geoplugin_longitude' => -0.0931,
            'geoplugin_latitude' => 51.5142,
        ]));
        $this->assertFalse($cache->get($key));
        $location = (new geoplugin_provider())->find('81.2.69.142', 'en');
        $this->assertFalse($location->has_error());
        $this->assertEquals($location, $cache->get($key));

        // A second lookup is served from the cache, so the next mocked response is not used.
        \curl::mock_response('{}');
        $this->assertEquals($location, (new geoplugin_provider())->find('81.2.69.142', 'en'));

        // A failure is not cached.
        $this->assertTrue((new geoplugin_provider())->find('8.8.8.8', 'en')->has_error());
        $this->assertFalse($cache->get('geoplugin_en_8_8_8_8'));
    }
}
