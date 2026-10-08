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
 * Unit tests for the CLI renderer progress bar.
 *
 * @package    core
 * @category   test
 * @copyright  2026 Moodle
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_renderer_cli::class)]
final class core_renderer_cli_test extends \advanced_testcase {
    /**
     * Get a CLI renderer which behaves as though output is piped, regardless of how PHPUnit is run.
     *
     * @return \core_renderer_cli
     */
    private function get_renderer(): \core_renderer_cli {
        $page = new \moodle_page();
        return new class ($page, RENDERER_TARGET_CLI) extends \core_renderer_cli {
            #[\Override]
            protected function is_tty(): bool {
                return false;
            }
        };
    }

    /**
     * The non-tty bar must be closed with the percentage and message even when the visible bar
     * is already full before the final 100% update.
     */
    public function test_non_tty_progress_bar_is_closed_when_bar_fills_before_100_percent(): void {
        $renderer = $this->get_renderer();
        $bar = new progress_bar('testbar', 55, false);

        $output = $renderer->render_progress_bar($bar);
        // 99.1% rounds up to a full 55 character bar, so the final update has nothing to add.
        $output .= $renderer->render_progress_bar_update('testbar', 50.0, 'half', '');
        $output .= $renderer->render_progress_bar_update('testbar', 99.1, 'nearly', '');
        $output .= $renderer->render_progress_bar_update('testbar', 100.0, 'finished', '');

        $this->assertStringEndsWith(str_repeat('#', 55) . "] 100.0%\nfinished\n", $output);
    }

    /**
     * The non-tty bar is closed exactly once.
     */
    public function test_non_tty_progress_bar_is_closed_once(): void {
        $renderer = $this->get_renderer();
        $bar = new progress_bar('testbar', 55, false);

        $output = $renderer->render_progress_bar($bar);
        $output .= $renderer->render_progress_bar_update('testbar', 100.0, 'finished', '');
        $output .= $renderer->render_progress_bar_update('testbar', 100.0, 'finished', '');

        $this->assertSame(1, substr_count($output, '] 100.0%'));
    }
}
