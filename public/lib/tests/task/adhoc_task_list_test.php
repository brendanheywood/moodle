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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/task_fixtures.php');

/**
 * Tests for the command line lists of queued ad hoc tasks.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(adhoc_task_list::class)]
final class adhoc_task_list_test extends \advanced_testcase {
    /**
     * The summary has one row per task class, with numbers lined up under translated headings.
     */
    public function test_summary_lines(): void {
        $this->resetAfterTest();
        foreach ([1, 2, 3] as $unused) {
            manager::queue_adhoc_task(new adhoc_test_task());
        }
        $future = new adhoc_test2_task();
        $future->set_next_run_time(time() + DAYSECS);
        manager::queue_adhoc_task($future);

        $lines = explode("\n", trim(adhoc_task_list::get_summary(manager::get_adhoc_tasks_summary())));

        $this->assertCount(3, $lines);
        $heading = $lines[0];
        foreach (['adhoctasks', 'running', 'due', 'failed', 'nextruntime'] as $string) {
            $this->assertStringContainsString(get_string($string, 'tool_task'), $heading);
        }
        $this->assertStringContainsString(get_string('total'), $heading);

        // The counts end at the same position as their headings.
        $totalend = \core_text::strpos($heading, get_string('total')) + \core_text::strlen(get_string('total'));
        $lines = array_combine(
            array_map(fn($line) => strtok($line, ' '), array_slice($lines, 1)),
            array_slice($lines, 1)
        );
        $this->assertMatchesRegularExpression('/^\S+\s+3\s+0\s+3\s+0\s+ASAP$/', $lines['\\' . adhoc_test_task::class]);
        $this->assertSame(' ', \core_text::substr($lines['\\' . adhoc_test_task::class], $totalend, 1));
        $this->assertSame('3', \core_text::substr($lines['\\' . adhoc_test_task::class], $totalend - 1, 1));
        $this->assertMatchesRegularExpression(
            '/^\S+\s+1\s+0\s+0\s+0\s+\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/',
            $lines['\\' . adhoc_test2_task::class]
        );
    }

    /**
     * Every queued task is listed with its id, when it runs next and whether it is running or failing.
     */
    public function test_instance_lines(): void {
        $this->resetAfterTest();
        $now = time();
        $due = new adhoc_test_task();
        $dueid = manager::queue_adhoc_task($due);
        $failing = new adhoc_test2_task();
        $failing->set_fail_delay(120);
        $failing->set_next_run_time($now + 120);
        $failingid = manager::queue_adhoc_task($failing);

        $lines = explode("\n", trim(adhoc_task_list::get_instances(manager::get_all_adhoc_tasks(), $now)));

        $this->assertCount(3, $lines);
        $this->assertStringStartsWith(get_string('taskid', 'tool_task'), $lines[0]);
        $this->assertMatchesRegularExpression(
            '/' . get_string('status') . '\s+' . get_string('customdata', 'tool_task') . '$/',
            $lines[0]
        );
        $rows = array_slice($lines, 1);
        $this->assertMatchesRegularExpression("/^$dueid\\s+\\\\\\S+\\s+ASAP$/", $rows[0]);
        $failed = get_string('failed', 'tool_task');
        $this->assertMatchesRegularExpression(
            "/^$failingid\\s+\\\\\\S+\\s+\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}\\s+$failed \\(\\d+s\\)$/",
            $rows[1]
        );
    }

    /**
     * Custom data is shown on one line, and cut short when it is long.
     */
    public function test_instance_lines_show_custom_data(): void {
        $this->resetAfterTest();
        $short = new adhoc_test_task();
        $short->set_custom_data(['id' => 5]);
        manager::queue_adhoc_task($short);
        $long = new adhoc_test2_task();
        $long->set_custom_data(['note' => str_repeat('a long note ', 20)]);
        manager::queue_adhoc_task($long);
        manager::queue_adhoc_task(new adhoc_test3_task());

        $lines = explode("\n", trim(adhoc_task_list::get_instances(manager::get_all_adhoc_tasks(), time())));

        // The order of tasks due at the same time depends on the database, so find each line by its class.
        $byclass = [];
        foreach (array_slice($lines, 1) as $line) {
            $byclass[preg_replace('/^\d+\s+\\\\(\S+).*$/', '$1', $line)] = $line;
        }

        $this->assertMatchesRegularExpression('/ASAP\s+\{"id":5\}$/', $byclass[adhoc_test_task::class]);
        // Custom data is only cut short on a terminal, and tests never run on one.
        $this->assertStringEndsWith(str_repeat('a long note ', 20) . '"}', $byclass[adhoc_test2_task::class]);
        $this->assertStringEndsWith('ASAP', $byclass[adhoc_test3_task::class]);
    }
}
