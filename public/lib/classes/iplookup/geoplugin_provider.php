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
 * Finds locations using geoPlugin, with the API key set in $CFG->geopluginapikey.
 *
 * As each lookup is an external request, successful lookups are cached.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class geoplugin_provider implements provider {
    #[\Override]
    public function find(string $ip, string $lang): location {
        $cache = \cache::make('core', 'iplookup');
        // Simple cache keys only allow letters, numbers and underscores, so replace the dots and colons of the IP.
        $key = preg_replace('/\W/', '_', "geoplugin_{$lang}_{$ip}");
        $location = $cache->get($key);
        if ($location instanceof location) {
            return $location;
        }

        $location = $this->request($ip);

        // Failures are not cached, so a temporary problem with the service is retried.
        if (!$location->has_error()) {
            $cache->set($key, $location);
        }
        return $location;
    }

    /**
     * Requests the location of an IP address from geoPlugin.
     *
     * @param string $ip
     * @return location
     */
    private function request(string $ip): location {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $requesturl = new \moodle_url('https://api.geoplugin.com', ['ip' => $ip, 'auth' => $CFG->geopluginapikey]);
        $response = download_file_content($requesturl->out(false), null, null, true);
        if ($response->status != 200) {
            return location::failed(get_string('cannotgeoplugin', 'error'));
        }
        $ipdata = json_decode($response->results, true);
        if (!is_array($ipdata)) {
            return location::failed(get_string('cannotgeoplugin', 'error'));
        }

        // An address geoPlugin cannot place is still a 200 response, but with empty fields.
        $countrycode = clean_param($ipdata['geoplugin_countryCode'] ?? '', PARAM_ALPHA);
        if (empty($countrycode)) {
            return location::failed(get_string('iplookupfailed', 'error', $ip));
        }
        $countries = get_string_manager()->get_list_of_countries(true);

        return new location(
            city: clean_param($ipdata['geoplugin_city'] ?? '', PARAM_TEXT),
            // The geoplugin_region field is a sub-area of the region, eg a ward of Tokyo.
            region: clean_param($ipdata['geoplugin_regionName'] ?? '', PARAM_TEXT),
            // The names are cleaned of any markup but not HTML escaped, see {@see location}.
            // Prefer our localized country names.
            country: $countries[$countrycode] ?? clean_param($ipdata['geoplugin_countryName'] ?? '', PARAM_TEXT),
            countrycode: $countrycode,
            // Missing coordinates must stay null, as 0 is a valid coordinate.
            latitude: is_numeric($ipdata['geoplugin_latitude'] ?? null) ? (float) $ipdata['geoplugin_latitude'] : null,
            longitude: is_numeric($ipdata['geoplugin_longitude'] ?? null) ? (float) $ipdata['geoplugin_longitude'] : null,
            timezone: location::clean_timezone($ipdata['geoplugin_timezone'] ?? null),
            accuracyradius: isset($ipdata['geoplugin_locationAccuracyRadius'])
                ? (int) $ipdata['geoplugin_locationAccuracyRadius']
                : null,
            note: get_string('iplookupgeoplugin', 'admin'),
        );
    }
}
