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
 * Formats the list of scheduled tasks as aligned plain text columns for the command line.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scheduled_task_list {
    /** @var string Dates are ISO style so they are the same fixed width in every language. */
    private const DATE_FORMAT = '%Y-%m-%d %H:%M';

    /**
     * Get the scheduled tasks as a table, one line for the headings and one per task.
     *
     * Every column is as wide as its widest value, so dates and headings in any language stay aligned.
     *
     * @param scheduled_task[] $tasks
     * @param int $now The current time, used to decide whether a task is due.
     * @return string The table, ready to echo.
     */
    public static function get_table(array $tasks, int $now): string {
        $table = new cli_table();
        $table->head = [
            get_string('scheduledtasks', 'tool_task'),
            get_string('cronminuteshort', 'admin'),
            get_string('cronhourshort', 'admin'),
            get_string('crondayshort', 'admin'),
            get_string('cronmonthshort', 'admin'),
            get_string('crondayofweekshort', 'admin'),
            get_string('lastruntime', 'tool_task'),
            get_string('nextruntime', 'tool_task'),
        ];
        // The cron spec parts sit closer together than the other columns.
        $table->gaps = [1 => 1, 2 => 1, 3 => 1, 4 => 1];
        foreach ($tasks as $task) {
            $table->data[] = [
                '\\' . get_class($task),
                $task->get_minute(),
                $task->get_hour(),
                $task->get_day(),
                $task->get_month(),
                $task->get_day_of_week(),
                self::get_last_run($task),
                self::get_next_run($task, $now),
            ];
        }
        return $table->render();
    }

    /**
     * Get when a task last ran, in the language and date format of the user.
     *
     * @param scheduled_task $task
     * @return string
     */
    private static function get_last_run(scheduled_task $task): string {
        $lastrun = $task->get_last_run_time();
        return $lastrun ? userdate($lastrun, self::DATE_FORMAT, fixday: false) : get_string('never');
    }

    /**
     * Get when a task runs next, or why it will not.
     *
     * @param scheduled_task $task
     * @param int $now
     * @return string
     */
    private static function get_next_run(scheduled_task $task, int $now): string {
        $plugininfo = \core_plugin_manager::instance()->get_plugin_info($task->get_component());
        $plugindisabled = $plugininfo && $plugininfo->is_enabled() === false && !$task->get_run_if_component_disabled();

        if ($plugindisabled) {
            return get_string('plugindisabled', 'tool_task');
        }
        if ($task->get_disabled()) {
            return get_string('taskdisabled', 'tool_task');
        }
        $nextrun = $task->get_next_run_time();
        if ($nextrun > $now) {
            return userdate($nextrun, self::DATE_FORMAT, fixday: false);
        }
        // The 'asap' string contains an <abbr> tag meant for HTML output; strip it for CLI display.
        return html_to_text(get_string('asap', 'tool_task'), 0, false);
    }
}
