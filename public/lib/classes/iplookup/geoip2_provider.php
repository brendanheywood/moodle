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
 * Finds locations using the MaxMind GeoIP2 database set in $CFG->geoip2file.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class geoip2_provider implements provider {
    #[\Override]
    public function find(string $ip, string $lang): location {
        global $CFG;

        try {
            $reader = new \GeoIp2\Database\Reader($CFG->geoip2file);
            $record = $reader->city($ip);
        } catch (\GeoIp2\Exception\GeoIp2Exception | \MaxMind\Db\Reader\InvalidDatabaseException | \InvalidArgumentException $e) {
            $record = null;
        }
        if (empty($record)) {
            return location::failed(get_string('iplookupfailed', 'error', $ip));
        }

        $countrycode = $record->country->isoCode;
        $countries = get_string_manager()->get_list_of_countries(true);

        return new location(
            city: $this->get_translated_name($record, 'city', $lang),
            region: $this->get_translated_name($record, 'mostSpecificSubdivision', $lang),
            // Prefer our localized country names.
            country: $countries[$countrycode] ?? $this->get_translated_name($record, 'country', $lang),
            countrycode: $countrycode,
            latitude: $record->location->latitude,
            longitude: $record->location->longitude,
            timezone: location::clean_timezone($record->location->timeZone),
            note: get_string('iplookupmaxmindnote', 'admin'),
        );
    }

    /**
     * Where possible use a localized place name.
     *
     * @param \stdClass $record GeoIP2 city record
     * @param string $field which part of the record to read, eg city or country
     * @param string $lang which language to extract
     * @return string local name as plain text
     */
    private function get_translated_name($record, string $field, string $lang): string {
        // The names are cleaned of any markup but not HTML escaped, see {@see location}.
        $names = $record->{$field}->names ?? [];
        $key = \core\lang::match_key_from_lang($lang, array_keys($names));
        if ($key !== null && $names[$key] !== '') {
            return clean_param($names[$key], PARAM_TEXT);
        }
        return clean_param((string) $record->{$field}->name, PARAM_TEXT);
    }
}
