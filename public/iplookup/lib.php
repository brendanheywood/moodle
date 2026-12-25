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

/**
 * IP Lookup utility functions
 *
 * @package    core
 * @subpackage iplookup
 * @copyright  2010 Petr Skoda {@link http://skodak.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Returns location information
 *
 * @param string $ip
 * @return array
 * @deprecated since Moodle 6.0 MDL-87697 - use \core\iplookup\lookup::find() instead.
 */
#[\core\attribute\deprecated('\core\iplookup\lookup::find()', since: '6.0', mdl: 'MDL-87697')]
function iplookup_find_location($ip) {
    \core\deprecation::emit_deprecation_if_present(__FUNCTION__);

    $location = \core\iplookup\lookup::find($ip);

    $info = [
        'city' => $location->city,
        'country' => $location->country,
        'longitude' => $location->longitude,
        'latitude' => $location->latitude,
        'error' => $location->error,
        'note' => $location->note,
        'title' => $location->has_error() ? [] : [$location->city, $location->country],
    ];
    if ($location->accuracyradius !== null) {
        $info['accuracyRadius'] = $location->accuracyradius;
    }
    return $info;
}
