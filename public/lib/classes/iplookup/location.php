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
 * The estimated location of an IP address, or the reason it could not be found.
 *
 * The city, region, country and display name are plain text, not HTML. They come from an external source and are
 * cleaned of markup by the provider, but they must still be escaped by whatever outputs them as HTML, for example
 * with s() or {{ }} in a template. Do not escape them when creating a location, or they will be escaped twice.
 * The note is the exception, it is HTML.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class location {
    /**
     * Create a location.
     *
     * @param string|null $city The city as plain text, in the requested language where possible.
     * @param string|null $region The region or state as plain text, in the requested language where possible.
     * @param string|null $country The country as plain text, in the requested language where possible.
     * @param string|null $countrycode The ISO 3166-1 alpha-2 country code.
     * @param float|null $latitude The latitude.
     * @param float|null $longitude The longitude.
     * @param string|null $timezone The IANA timezone name, such as Australia/Perth.
     * @param int|null $accuracyradius The accuracy of the coordinates, in miles, if the provider gives it.
     * @param string $note Attribution or other information about the provider, as HTML.
     * @param string|null $error Why the lookup failed, if it did.
     */
    public function __construct(
        /**
         * The city.
         *
         * @var string|null
         */
        public readonly ?string $city = null,
        /**
         * The region or state.
         *
         * @var string|null
         */
        public readonly ?string $region = null,
        /**
         * The country.
         *
         * @var string|null
         */
        public readonly ?string $country = null,
        /**
         * The ISO 3166-1 alpha-2 country code.
         *
         * @var string|null
         */
        public readonly ?string $countrycode = null,
        /**
         * The latitude.
         *
         * @var float|null
         */
        public readonly ?float $latitude = null,
        /**
         * The longitude.
         *
         * @var float|null
         */
        public readonly ?float $longitude = null,
        /**
         * The IANA timezone name, such as Australia/Perth, if it is valid.
         *
         * @var string|null
         */
        public readonly ?string $timezone = null,
        /**
         * The accuracy of the coordinates, in miles.
         *
         * @var int|null
         */
        public readonly ?int $accuracyradius = null,
        /**
         * Attribution about the provider, as HTML.
         *
         * @var string
         */
        public readonly string $note = '',
        /**
         * Why the lookup failed, if it did.
         *
         * @var string|null
         */
        public readonly ?string $error = null,
    ) {
    }

    /**
     * Only accept a timezone from a provider if PHP knows it.
     *
     * @param mixed $timezone The timezone name from the provider.
     * @return string|null The IANA timezone name, or null if it is empty or not recognised.
     */
    public static function clean_timezone(mixed $timezone): ?string {
        return is_string($timezone) && in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : null;
    }

    /**
     * A location for a lookup which failed.
     *
     * @param string $error Why the lookup failed.
     * @return self
     */
    public static function failed(string $error): self {
        return new self(error: $error);
    }

    /**
     * Whether the lookup failed.
     *
     * @return bool
     */
    public function has_error(): bool {
        return $this->error !== null && $this->error !== '';
    }

    /**
     * Whether there are coordinates which can be shown on a map.
     *
     * @return bool
     */
    public function has_coordinates(): bool {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * A readable place name made of whichever of the city, region and country are known.
     *
     * @return string plain text, not escaped for HTML, for example 'Sydney, New South Wales, Australia', or an empty string.
     */
    public function get_display_name(): string {
        $parts = [];
        foreach ([$this->city, $this->region, $this->country] as $part) {
            // Skip empty parts and names repeated by the previous part, such as "Hong Kong, Hong Kong".
            if ($part !== null && $part !== '' && \core_text::strtolower($part) !== \core_text::strtolower(end($parts) ?: '')) {
                $parts[] = $part;
            }
        }
        return implode(get_string('listsep', 'langconfig') . ' ', $parts);
    }

    /**
     * Export the location for use in a template.
     *
     * The place names are plain text, so the template must escape them. The note is HTML.
     *
     * @return array
     */
    public function export_for_template(): array {
        return [
            'city' => $this->city,
            'region' => $this->region,
            'country' => $this->country,
            'countrycode' => $this->countrycode,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => $this->timezone,
            'accuracyradius' => $this->accuracyradius,
            'note' => $this->note,
            'error' => $this->error,
            'displayname' => $this->get_display_name(),
            'hascoordinates' => $this->has_coordinates(),
        ];
    }
}
