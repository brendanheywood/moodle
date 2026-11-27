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

namespace core\hook;

/**
 * Dispatched once a plugin has been completely uninstalled.
 *
 * The plugin's tables, settings, capabilities and files have all been removed, and caches have been purged.
 * Individual table drops are reported separately by {@see before_schema_change}.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\tags('upgrade')]
#[\core\attribute\label('Dispatched after a plugin has been uninstalled.')]
final class after_plugin_uninstalled {
    /**
     * Constructor.
     *
     * @param string $component Frankenstyle name of the uninstalled plugin.
     */
    public function __construct(
        /** @var string Frankenstyle name of the uninstalled plugin. */
        public readonly string $component,
    ) {
    }
}
