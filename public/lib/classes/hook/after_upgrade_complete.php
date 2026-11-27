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
 * Dispatched once an upgrade run has finished successfully.
 *
 * It is dispatched after every core and plugin upgrade has finished and, for CLI upgrades, after the default settings
 * have been applied and the theme built, so the duration covers the whole run. For web upgrades it is dispatched after
 * the plugins are upgraded, but before an admin confirms any new settings on the upgrade settings page.
 *
 * It is dispatched on every upgrade run that reaches the end, including retries of a previously failed
 * upgrade where no further schema changes were needed, so listeners should be idempotent. It is not dispatched
 * if the upgrade fails or is interrupted.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\tags('upgrade')]
#[\core\attribute\label('Dispatched once all core and plugin upgrades have completed successfully.')]
final class after_upgrade_complete {
    /**
     * Constructor.
     *
     * @param float $starttime Unix time, with microseconds, at which the upgrade started.
     * @param float $duration Duration of the whole upgrade run in seconds.
     */
    public function __construct(
        /** @var float Unix time, with microseconds, at which the upgrade started. */
        public readonly float $starttime,
        /** @var float Duration of the whole upgrade run in seconds. */
        public readonly float $duration,
    ) {
    }
}
