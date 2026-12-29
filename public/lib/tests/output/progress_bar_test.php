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

namespace core\output;

/**
 * Unit tests for \core\output\progress_bar
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(progress_bar::class)]
final class progress_bar_test extends \advanced_testcase {
    /**
     * Stopping a bar leaves it at its current percentage with the final message, and ignores later updates.
     */
    public function test_stop(): void {
        ob_start();
        $bar = new progress_bar('testbar', 500, true);
        $bar->update_full(40, 'Working');
        $bar->stop('Stopped early');
        // These should do nothing as the bar has stopped.
        $bar->update_full(80, 'Ignored');
        $bar->stop('Ignored too');
        $output = ob_get_clean();

        $this->assertStringContainsString('Stopped early', $output);
        $this->assertStringNotContainsString('Ignored', $output);
        $this->assertStringNotContainsString('100.0%', $output);
        // The CLI renderer closes the bar when not on a terminal.
        $this->assertMatchesRegularExpression('/\[#{22} {33}\] 40\.0%\nStopped early\n/', $output);
    }

    /**
     * An error leaves the bar where it is with the error message, and ignores later updates.
     */
    public function test_error(): void {
        ob_start();
        $bar = new progress_bar('testbar', 500, true);
        $bar->update_full(30, 'Working');
        $bar->error('Something broke');
        $bar->update_full(60, 'Ignored');
        $output = ob_get_clean();

        $this->assertTrue($bar->get_haserrored());
        $this->assertMatchesRegularExpression('/\] 30\.0%\nSomething broke\n/', $output);
        $this->assertStringNotContainsString('Ignored', $output);
    }

    /**
     * A bar that has been stopped can be used again after a restart.
     */
    public function test_restart_after_stop(): void {
        ob_start();
        $bar = new progress_bar('testbar', 500, true);
        $bar->stop('Stopped early');
        $bar->restart();
        $bar->create();
        $bar->update_full(100, 'Done');
        $output = ob_get_clean();

        $this->assertStringContainsString('Done', $output);
    }

    /**
     * A bar can't be stopped before it has been created.
     */
    public function test_stop_before_create(): void {
        $bar = new progress_bar('testbar');
        $this->expectException(\core\exception\coding_exception::class);
        $bar->stop('Too soon');
    }
}
