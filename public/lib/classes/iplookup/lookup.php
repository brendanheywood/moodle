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

use core\ip_utils;

/**
 * Finds the estimated location of an IP address.
 *
 * Plugins can provide a location first, using the {@see hook\find_location} hook. Otherwise the lookup is done by the
 * default provider, {@see default_provider}, unless $CFG->iplookupprovider in config.php is set to the name of another
 * class implementing {@see provider}.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lookup {
    /**
     * Find the location of an IP address.
     *
     * Failures, including invalid and private addresses, are returned in the location rather than thrown.
     *
     * @param string $ip The IP address.
     * @param string $lang The language for place names where available, defaults to the current language.
     * @return location
     * @throws \coding_exception if the configured provider is not a class implementing the provider interface.
     */
    public static function find(string $ip, string $lang = ''): location {
        global $CFG;

        if ($lang === '') {
            $lang = current_language();
        }

        if (ip_utils::is_ip_address($ip)) {
            $hook = new hook\find_location($ip, $lang);
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            if ($hook->get_location() !== null) {
                return $hook->get_location();
            }
        }

        $class = !empty($CFG->iplookupprovider) ? $CFG->iplookupprovider : default_provider::class;
        if (!class_exists($class)) {
            throw new \coding_exception("\$CFG->iplookupprovider in config.php is set to $class, which is not an existing class");
        }
        if (!is_a($class, provider::class, true)) {
            throw new \coding_exception(
                "\$CFG->iplookupprovider in config.php is set to $class, which does not implement " . provider::class
            );
        }

        return (new $class())->find($ip, $lang);
    }

    /**
     * Get the IP address and its estimated location as HTML, the same details as on the IP lookup page.
     *
     * Suitable for HTML emails, where it can be converted to text with html_to_text() when needed.
     * A failed lookup shows only the IP address and metadata.
     *
     * @param string $ip The IP address.
     * @param array $metadata Optional extra details to show first, as plain text values, or a moodle_url
     *      to show a link, indexed by their label, for example the username, time or browser. Empty values are skipped.
     * @param bool $showsite Whether to show the site name and link after the metadata.
     * @return string HTML
     */
    public static function get_details_html(string $ip, array $metadata = [], bool $showsite = true): string {
        global $CFG, $OUTPUT;

        $metadata = array_filter($metadata, fn($value) => $value instanceof \moodle_url || trim((string) $value) !== '');
        return $OUTPUT->render_from_template('core/iplookup_details', [
            'site' => $showsite ? ['name' => format_string(get_site()->fullname), 'url' => $CFG->wwwroot . '/'] : null,
            'ip' => $ip,
            'info' => self::find($ip)->export_for_template(),
            'metadata' => array_values(array_map(
                fn($label, $value) => [
                    'label' => $label,
                    'value' => $value instanceof \moodle_url ? $value->out(false) : $value,
                    'url' => $value instanceof \moodle_url ? $value->out(false) : null,
                ],
                array_keys($metadata),
                $metadata,
            )),
        ]);
    }

    /**
     * Get the details of the current request as HTML for an email to a user.
     *
     * An optional short introduction, then the username, email, time and browser, followed by the site, IP address and
     * estimated location of the request.
     *
     * @param \stdClass $user The user the email is sent to.
     * @param string|null $ip The IP address of the request, defaults to the current request.
     * @param string|null $useragent The browser user agent of the request, defaults to the current request.
     * @param int|null $time The time of the request, defaults to now.
     * @param bool $intro Whether to start with the shared introduction, for emails without their own.
     * @return string HTML
     */
    public static function get_request_details_html(
        \stdClass $user,
        ?string $ip = null,
        ?string $useragent = null,
        ?int $time = null,
        bool $intro = true,
    ): string {
        $table = self::get_details_html($ip ?? getremoteaddr(), [
            get_string('username') => $user->username,
            get_string('email') => $user->email,
            get_string('time') => userdate($time ?? time()),
            get_string('browserandos') => $useragent ?? \core_useragent::get_user_agent_string(),
        ]);

        return $intro ? \html_writer::tag('p', get_string('requestdetails')) . $table : $table;
    }
}
