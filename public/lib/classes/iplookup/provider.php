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
 * A source of location information for IP addresses.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface provider {
    /**
     * Find the location of an IP address.
     *
     * Failures are returned in the location rather than thrown.
     *
     * The place names in the location must be plain text: clean any markup from the source's names with
     * clean_param() using PARAM_TEXT, but do not HTML escape them. They are escaped when they are output.
     * Only the note may contain HTML.
     *
     * @param string $ip The IP address.
     * @param string $lang The language for place names where available.
     * @return location
     */
    public function find(string $ip, string $lang): location;
}
