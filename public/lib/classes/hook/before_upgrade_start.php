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

namespace core\hook;

/**
 * Dispatched when an upgrade run starts, before any core or plugin upgrade step is executed.
 *
 * It is not dispatched during the initial site install.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\tags('upgrade')]
#[\core\attribute\label('Dispatched when an upgrade run starts, before any upgrade step is executed.')]
final class before_upgrade_start {
    /**
     * Constructor.
     *
     * @param float $starttime Unix time, with microseconds, at which the upgrade started.
     */
    public function __construct(
        /** @var float Unix time, with microseconds, at which the upgrade started. */
        public readonly float $starttime,
    ) {
    }
}
