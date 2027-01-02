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

namespace core\iplookup\hook;

use Psr\EventDispatcher\StoppableEventInterface;
use core\iplookup\location;

/**
 * Allows plugins to provide the location of an IP address, before the default provider is used.
 *
 * The first callback to call {@see self::set_location()} wins and stops any further callbacks. If no callback
 * does, the location is looked up by the default provider, or the one set in $CFG->iplookupprovider.
 * Callbacks can be called for private addresses too, for example to name an office network.
 *
 * @package    core
 * @subpackage iplookup
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Allows plugins to provide the estimated location of an IP address.')]
#[\core\attribute\tags('iplookup')]
final class find_location implements StoppableEventInterface {
    use \core\hook\stoppable_trait;

    /** @var location|null The location provided by a callback. */
    private ?location $location = null;

    /**
     * Constructor for the hook.
     *
     * @param string $ip The valid IP address to find.
     * @param string $lang The language for place names where available.
     */
    public function __construct(
        /** @var string The valid IP address to find. */
        public readonly string $ip,
        /** @var string The language for place names where available. */
        public readonly string $lang,
    ) {
    }

    /**
     * Provide the location of the IP address, and stop any further callbacks.
     *
     * A location which is a failed lookup is ignored, so that other providers can still be tried.
     *
     * @param location $location
     */
    public function set_location(location $location): void {
        if ($location->has_error()) {
            return;
        }
        $this->location = $location;
        $this->stop_propagation();
    }

    /**
     * The location provided by a callback.
     *
     * @return location|null null if no callback provided one.
     */
    public function get_location(): ?location {
        return $this->location;
    }
}
