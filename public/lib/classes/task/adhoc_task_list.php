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

namespace core\task;

use core_table\output\cli_table;

/**
 * Formats the queued ad hoc tasks as aligned plain text columns for the command line.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class adhoc_task_list {
    /** @var string Dates are ISO style so they are the same fixed width in every language. */
    private const DATE_FORMAT = '%Y-%m-%d %H:%M';

    /** @var int The most terminal cells of custom data to show on a terminal, so one task does not make the list too wide. */
    private const CUSTOM_DATA_WIDTH = 100;

    /**
     * Get a summary of the queued tasks as a table, one line for the headings and one per task class.
     *
     * @param array $summary The result of {@see manager::get_adhoc_tasks_summary()}.
     * @return string The table, ready to echo.
     */
    public static function get_summary(array $summary): string {
        $table = new cli_table();
        $table->head = [
            get_string('adhoctasks', 'tool_task'),
            get_string('total'),
            get_string('running', 'tool_task'),
            get_string('due', 'tool_task'),
            get_string('failed', 'tool_task'),
            get_string('nextruntime', 'tool_task'),
        ];
        $table->align = [1 => 'right', 2 => 'right', 3 => 'right', 4 => 'right'];
        foreach ($summary as $classes) {
            foreach ($classes as $classname => $stats) {
                if ($stats['stop']) {
                    $nextrun = get_string('never', 'admin');
                } else if ($stats['due'] > 0) {
                    $nextrun = self::get_asap();
                } else if ($stats['nextruntime']) {
                    $nextrun = self::get_date($stats['nextruntime']);
                } else {
                    $nextrun = '';
                }
                $table->data[] = [$classname, $stats['count'], $stats['running'], $stats['due'], $stats['failed'], $nextrun];
            }
        }
        return $table->render();
    }

    /**
     * Get every queued task as a table, one line for the headings and one per task instance.
     *
     * @param adhoc_task[] $tasks
     * @param int $now The current time, used to decide whether a task is due.
     * @return string The table, ready to echo.
     */
    public static function get_instances(array $tasks, int $now): string {
        $table = new cli_table();
        $table->head = [
            get_string('taskid', 'tool_task'),
            get_string('adhoctasks', 'tool_task'),
            get_string('nextruntime', 'tool_task'),
            get_string('status'),
            get_string('customdata', 'tool_task'),
        ];
        $table->maxwidth = [4 => self::CUSTOM_DATA_WIDTH];
        $table->maxwidthonterminal = true;
        foreach ($tasks as $task) {
            if ($task->get_timestarted()) {
                $status = get_string('running', 'tool_task');
            } else if ($task->get_fail_delay()) {
                $status = get_string('failed', 'tool_task') . " ({$task->get_fail_delay()}s)";
            } else {
                $status = '';
            }
            $nextrun = $task->get_next_run_time();
            $table->data[] = [
                $task->get_id(),
                '\\' . get_class($task),
                $nextrun > $now ? self::get_date($nextrun) : self::get_asap(),
                $status,
                self::get_custom_data($task),
            ];
        }
        return $table->render();
    }

    /**
     * Get the custom data of a task on one line.
     *
     * @param adhoc_task $task
     * @return string
     */
    private static function get_custom_data(adhoc_task $task): string {
        return preg_replace('/\s+/', ' ', (string) $task->get_custom_data_as_string());
    }

    /**
     * Get a time in the timezone and ISO style of the user.
     *
     * @param int $time
     * @return string
     */
    private static function get_date(int $time): string {
        return userdate($time, self::DATE_FORMAT, fixday: false);
    }

    /**
     * Get the text for a task that is due now.
     *
     * @return string
     */
    private static function get_asap(): string {
        // The 'asap' string contains an <abbr> tag meant for HTML output; strip it for CLI display.
        return html_to_text(get_string('asap', 'tool_task'), 0, false);
    }
}
