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
 * The default IP lookup provider.
 *
 * Uses {@see geoip2_provider} if $CFG->geoip2file is set to an existing file, otherwise {@see geoplugin_provider} if
 * $CFG->geopluginapikey is set. Unlike the offline checks in {@see ip_utils}, a lookup depends on the site
 * configuration and may make an external request.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class default_provider implements provider {
    #[\Override]
    public function find(string $ip, string $lang): location {
        global $CFG;

        if (!ip_utils::is_ip_address($ip)) {
            return location::failed(get_string('invalidipformat', 'error'));
        }
        if (!ip_is_public($ip)) {
            return location::failed(get_string('iplookupprivate', 'error'));
        }

        if (!empty($CFG->geoip2file) && file_exists($CFG->geoip2file)) {
            return (new geoip2_provider())->find($ip, $lang);
        }
        if (!empty($CFG->geopluginapikey)) {
            return (new geoplugin_provider())->find($ip, $lang);
        }

        return location::failed(get_string('iplookupfailed', 'error', $ip));
    }
}
