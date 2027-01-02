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
 * Tests for the IP lookup.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(lookup::class)]
final class lookup_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once("{$CFG->libdir}/filelib.php");
    }

    /**
     * Test that the default provider is used when nothing else is configured.
     */
    public function test_default_provider(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";

        $location = lookup::find('81.2.69.142', 'en');
        $this->assertSame('London, England, United Kingdom', $location->get_display_name());
    }

    /**
     * Test the details HTML has the IP, location and optional device.
     */
    public function test_get_details_html(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";

        $html = lookup::get_details_html('81.2.69.142');
        $this->assertStringContainsString('81.2.69.142', $html);
        $this->assertStringContainsString('Estimated location', $html);
        $this->assertStringContainsString('London, England, United Kingdom', $html);
        $this->assertStringNotContainsString('Device', $html);
        $this->assertStringContainsString('<a href="' . $CFG->wwwroot . '/">', $html);

        $html = lookup::get_details_html('81.2.69.142', ['Device' => 'My <b>Browser</b>', 'Empty' => ' ']);
        $this->assertStringContainsString('Device', $html);
        $this->assertStringContainsString('My &lt;b&gt;Browser&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('Empty', $html);

        $html = lookup::get_details_html('81.2.69.142', ['Site' => new \moodle_url('/')]);
        $this->assertStringContainsString('<a href="' . $CFG->wwwroot . '/">', $html);

        // A failed lookup still shows the IP address, with an unknown location.
        $html = lookup::get_details_html('127.0.0.1');
        $this->assertStringContainsString('127.0.0.1', $html);
        $this->assertMatchesRegularExpression('/Estimated location.*?<td>Unknown<\/td>/s', $html);
    }

    /**
     * Test the request details can be given the IP address, device and time of an earlier request.
     */
    public function test_get_request_details_html(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $html = lookup::get_request_details_html($user, '81.2.69.142', 'Some Browser', 86400 * 365);
        $this->assertStringContainsString($user->username, $html);
        $this->assertStringContainsString($user->email, $html);
        $this->assertStringContainsString('81.2.69.142', $html);
        $this->assertStringContainsString('Some Browser', $html);
        $this->assertStringContainsString(userdate(86400 * 365), $html);
    }

    /**
     * Test that the language defaults to the current language.
     */
    public function test_default_language(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->geoip2file = "$CFG->dirroot/lib/tests/fixtures/iplookup/GeoIP2-City-Test.mmdb";

        $this->assertEquals(lookup::find('81.2.69.142', current_language()), lookup::find('81.2.69.142'));
    }

    /**
     * Test that the provider can be replaced in config.php.
     */
    public function test_configured_provider(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once("{$CFG->dirroot}/lib/tests/fixtures/iplookup/test_provider.php");

        $CFG->iplookupprovider = test_provider::class;
        $location = lookup::find('8.8.8.8', 'fr');
        $this->assertSame('Testville, Testland (fr)', $location->get_display_name());
    }

    /**
     * Test that a provider class that does not exist is reported clearly.
     */
    public function test_configured_provider_missing_class(): void {
        global $CFG;
        $this->resetAfterTest();

        $CFG->iplookupprovider = '\\not\\a\\class';
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('not an existing class');
        lookup::find('8.8.8.8');
    }

    /**
     * Test that a class that is not a provider is reported clearly.
     */
    public function test_configured_provider_wrong_class(): void {
        global $CFG;
        $this->resetAfterTest();

        $CFG->iplookupprovider = \stdClass::class;
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('does not implement ' . provider::class);
        lookup::find('8.8.8.8');
    }

    /**
     * Test that a plugin can provide the location using the hook, before the default provider.
     */
    public function test_hook_provides_location(): void {
        $this->resetAfterTest();
        $this->redirectHook(hook\find_location::class, function (hook\find_location $hook): void {
            $hook->set_location(new location(city: 'Hooked', country: "Hookland ({$hook->lang})"));
        });

        $this->assertSame('Hooked, Hookland (fr)', lookup::find('8.8.8.8', 'fr')->get_display_name());
        // A private address is passed to the hook too, which the default provider refuses.
        $this->assertSame('Hooked, Hookland (en)', lookup::find('10.0.0.1', 'en')->get_display_name());
    }

    /**
     * Test that the default provider is used when the hook provides nothing, or only a failed lookup.
     */
    public function test_hook_without_location_falls_back(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once("{$CFG->dirroot}/lib/tests/fixtures/iplookup/test_provider.php");
        $CFG->iplookupprovider = test_provider::class;

        $this->redirectHook(hook\find_location::class, function (hook\find_location $hook): void {
            $hook->set_location(location::failed('Not known here'));
        });
        $location = lookup::find('8.8.8.8', 'fr');
        $this->assertSame('Testville, Testland (fr)', $location->get_display_name());
    }

    /**
     * Test that the hook is not called for an invalid IP address.
     */
    public function test_hook_not_called_for_invalid_ip(): void {
        $this->resetAfterTest();
        $called = false;
        $this->redirectHook(hook\find_location::class, function () use (&$called): void {
            $called = true;
        });

        $this->assertTrue(lookup::find('not an ip')->has_error());
        $this->assertFalse($called);
    }
}
