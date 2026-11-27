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

namespace tool_task\check;

use core\check\result;

/**
 * Cron running check result, which only looks up the last maintenance mode when the details are displayed.
 *
 * @package    tool_task
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cronrunning_result extends result {
    /**
     * Constructor
     *
     * @param string $status One of the result status constants.
     * @param string $summary A one line summary.
     * @param string $details Details as a html chunk.
     * @param int|null $lastoutage Time the last maintenance mode ended if already known, otherwise it is looked up when needed.
     */
    public function __construct(
        string $status,
        string $summary,
        string $details = '',
        /** @var int|null Time the last maintenance mode ended, if already known. */
        private ?int $lastoutage = null,
    ) {
        parent::__construct($status, $summary, $details);
    }

    /**
     * Get the check detailed info, including that the site is in maintenance mode, or when it last was if that was within the last hour.
     *
     * @return string formatted html
     */
    public function get_details(): string {
        if (cronrunning::in_maintenance_mode()) {
            return get_string('cronmaintenancemode', 'tool_task') . '<br>' . $this->details;
        }

        $lastoutage = $this->lastoutage ?? cronrunning::get_last_outage_time();
        if ($lastoutage && time() - $lastoutage <= HOURSECS) {
            $outage = get_string('cronlastoutage', 'tool_task', format_time(time() - $lastoutage));
            return $outage . '<br>' . $this->details;
        }
        return $this->details;
    }
}
