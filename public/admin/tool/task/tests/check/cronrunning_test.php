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
 * Tests for the cron running check.
 *
 * @package    tool_task
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cronrunning::class)]
final class cronrunning_test extends \advanced_testcase {
    /**
     * Test the check result for various cron and maintenance mode timings.
     *
     * @param string|null $outage 'maintenance' for maintenance mode having been turned off, or null for none.
     * @param int $outageago Seconds ago maintenance mode ended.
     * @param int $cronago Seconds ago cron last started.
     * @param int $interval Seconds between the last two cron starts.
     * @param string $expected Expected result status.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('timing_provider')]
    public function test_get_result(?string $outage, int $outageago, int $cronago, int $interval, string $expected): void {
        global $DB;
        $this->resetAfterTest();
        $DB->delete_records('config_log');
        set_config('expectedcronfrequency', 2 * MINSECS);
        set_config('lastcronstart', time() - $cronago, 'tool_task');
        set_config('lastcroninterval', $interval, 'tool_task');

        $time = time() - $outageago;
        if ($outage === 'maintenance') {
            $DB->insert_record('config_log', [
                'userid' => 0,
                'timemodified' => $time,
                'plugin' => null,
                'name' => 'maintenance_enabled',
                'value' => '0',
                'oldvalue' => '1',
            ]);
        }

        $this->assertEquals($expected, (new cronrunning())->get_result()->get_status());
    }

    /**
     * Test cron is still reported as overdue while in maintenance mode, but the details explain why.
     */
    public function test_get_result_in_maintenance_mode(): void {
        $this->resetAfterTest();
        set_config('lastcronstart', time() - DAYSECS * 2, 'tool_task');
        set_config('lastcroninterval', 120, 'tool_task');
        set_config('maintenance_enabled', 1);

        $result = (new cronrunning())->get_result();
        $this->assertEquals(result::CRITICAL, $result->get_status());
        $this->assertStringContainsString(get_string('cronmaintenancemode', 'tool_task'), $result->get_details());
    }

    /**
     * Test the last maintenance mode is only looked up, and shown, when the details are requested.
     */
    public function test_last_outage_in_details(): void {
        global $DB;
        $this->resetAfterTest();
        $DB->delete_records('config_log');
        set_config('expectedcronfrequency', 2 * MINSECS);
        set_config('lastcronstart', time() - 30, 'tool_task');
        set_config('lastcroninterval', 120, 'tool_task');
        $DB->insert_record('config_log', [
            'userid' => 0,
            'timemodified' => time() - 30 * MINSECS,
            'plugin' => null,
            'name' => 'maintenance_enabled',
            'value' => '0',
            'oldvalue' => '1',
        ]);

        // Warm the config caches so only the maintenance mode lookup could add reads.
        (new cronrunning())->get_result();
        $reads = $DB->perf_get_reads();
        $result = (new cronrunning())->get_result();
        $this->assertEquals(result::OK, $result->get_status());
        $this->assertEquals($reads, $DB->perf_get_reads());

        $this->assertStringContainsString('The site was in maintenance mode 30 mins', $result->get_details());

        // Maintenance mode more than an hour ago is not mentioned.
        $DB->set_field('config_log', 'timemodified', time() - 2 * HOURSECS);
        $this->assertStringNotContainsString('maintenance mode', (new cronrunning())->get_result()->get_details());
    }

    /**
     * Data provider for test_get_result.
     *
     * @return array
     */
    public static function timing_provider(): array {
        return [
            'Healthy' => [null, 0, 30, 120, result::OK],
            'Overdue, no maintenance mode' => [null, 0, 600, 120, result::WARNING],
            'Overdue, maintenance just ended' => ['maintenance', 30, 600, 120, result::INFO],
            'Overdue, maintenance ended long ago' => ['maintenance', 900, 1200, 120, result::WARNING],
            'Cron restarted after maintenance, long interval' => ['maintenance', 150, 20, 271, result::OK],
            'Long interval, no maintenance mode' => [null, 0, 20, 271, result::WARNING],
        ];
    }
}
