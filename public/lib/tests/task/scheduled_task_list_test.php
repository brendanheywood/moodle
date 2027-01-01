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

/**
 * Tests for the command line list of scheduled tasks.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(scheduled_task_list::class)]
final class scheduled_task_list_test extends \advanced_testcase {
    /**
     * The headings are translated and every line lines up under them.
     */
    public function test_columns_are_aligned(): void {
        $this->resetAfterTest();
        $tasks = manager::get_all_scheduled_tasks();
        $this->assertNotEmpty($tasks);

        $lines = explode("\n", trim(scheduled_task_list::get_table($tasks, time())));

        $this->assertCount(count($tasks) + 1, $lines);
        $heading = $lines[0];
        $this->assertStringStartsWith(get_string('scheduledtasks', 'tool_task'), $heading);
        foreach (['cronminuteshort', 'cronhourshort', 'crondayshort', 'cronmonthshort', 'crondayofweekshort'] as $string) {
            $this->assertStringContainsString(get_string($string, 'admin'), $heading);
        }

        // Every column starts at the same position on every line.
        $lastrun = \core_text::strpos($heading, get_string('lastruntime', 'tool_task'));
        $nextrun = \core_text::strpos($heading, get_string('nextruntime', 'tool_task'));
        $minute = \core_text::strpos($heading, get_string('cronminuteshort', 'admin'));
        foreach (array_slice($lines, 1) as $line) {
            $this->assertStringStartsWith('\\', $line);
            foreach ([$minute, $lastrun, $nextrun] as $position) {
                $this->assertSame(' ', \core_text::substr($line, $position - 1, 1));
                $this->assertNotSame(' ', \core_text::substr($line, $position, 1));
            }
        }
    }

    /**
     * Dates are ISO style, so they do not change with the language.
     */
    public function test_dates_are_a_fixed_width_in_any_language(): void {
        $this->resetAfterTest();
        $task = new session_cleanup_task();
        $task->set_last_run_time(1700000000);
        $task->set_next_run_time(time() + DAYSECS);

        foreach (['en', 'fr'] as $lang) {
            force_current_language($lang);
            $lines = explode("\n", trim(scheduled_task_list::get_table([$task], time())));
            $this->assertMatchesRegularExpression('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}  \d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $lines[1]);
            $this->assertStringContainsString(userdate(1700000000, '%Y-%m-%d %H:%M', fixday: false), $lines[1]);
        }
    }

    /**
     * Tasks that will not run say why, and tasks that are due say ASAP.
     */
    public function test_next_run_states(): void {
        $this->resetAfterTest();
        $task = new session_cleanup_task();

        $task->set_disabled(true);
        $lines = explode("\n", trim(scheduled_task_list::get_table([$task], time())));
        $this->assertStringEndsWith(get_string('taskdisabled', 'tool_task'), $lines[1]);

        $task->set_disabled(false);
        $task->set_next_run_time(1);
        $lines = explode("\n", trim(scheduled_task_list::get_table([$task], time())));
        $this->assertStringEndsWith('ASAP', $lines[1]);
    }
}
