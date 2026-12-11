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

    /**
     * Get a CLI renderer which behaves as though output is a terminal.
     *
     * @return \core_renderer_cli
     */
    private function get_tty_renderer(): \core_renderer_cli {
        $page = new \moodle_page();
        return new class ($page, RENDERER_TARGET_CLI) extends \core_renderer_cli {
            #[\Override]
            protected function is_tty(): bool {
                return true;
            }
        };
    }

    /**
     * Messages containing terminal escape sequences, ANSI placeholders or other control characters.
     *
     * @return array[] Of [message, expected cleaned message].
     */
    public static function untrusted_message_provider(): array {
        return [
            'ansi placeholder' => ['a<colour:red>b<cursor:up>c', 'a<colour:red>b<cursor:up>c'],
            'colour escape' => ["a\033[31mb", 'a[31mb'],
            'cursor escape' => ["a\033[3A\033[Jb", 'a[3A[Jb'],
            'window title escape' => ["a\033]0;title\007b", 'a]0;titleb'],
            'newlines and tabs' => ["a\r\nb\tc", 'a b c'],
            'c1 control' => ["a\u{009b}31mb", 'a31mb'],
            'bidirectional right-to-left override' => ["a\u{202E}b", 'ab'],
            'bidirectional left-to-right override' => ["a\u{202D}b", 'ab'],
            'bidirectional embeddings' => ["a\u{202A}b\u{202B}c", 'abc'],
            'bidirectional pop directional formatting' => ["a\u{202C}b", 'ab'],
            'bidirectional isolates' => ["a\u{2066}b\u{2067}c\u{2068}d\u{2069}e", 'abcde'],
            'bidirectional spoofed ending' => ["Done\u{202E}gnissecorp", 'Donegnissecorp'],
            'legitimate rtl text kept' => ["a \u{05D0}\u{05D1} b", "a \u{05D0}\u{05D1} b"],
            'plain text' => ['Processing 5/10', 'Processing 5/10'],
        ];
    }

    /**
     * A message must not be able to inject terminal escape sequences or ANSI placeholders.
     *
     * @param string $message The untrusted message.
     * @param string $expected The message as it should be printed.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('untrusted_message_provider')]
    public function test_tty_progress_bar_message_is_cleaned(string $message, string $expected): void {
        $output = $this->get_tty_renderer()->render_progress_bar_update('testbar', 50.0, $message, '');

        // Only the renderer's own escape sequences remain: two cursor-ups, an erase for each of two rows,
        // and the colour on and off around the bar.
        $this->assertSame(2, substr_count($output, "\033[1A"));
        $this->assertSame(2, substr_count($output, "\033[K"));
        $this->assertSame(6, substr_count($output, "\033"));
        $this->assertStringContainsString("$expected\033[K\n", $output);
    }

    /**
     * The non-tty closing message is cleaned too, and stays on one row.
     *
     * @param string $message The untrusted message.
     * @param string $expected The message as it should be printed.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('untrusted_message_provider')]
    public function test_non_tty_progress_bar_message_is_cleaned(string $message, string $expected): void {
        $renderer = $this->get_renderer();
        $renderer->render_progress_bar(new progress_bar('testbar', 55, false));

        $output = $renderer->render_progress_bar_update('testbar', 100.0, $message, '');

        $this->assertStringEndsWith("] 100.0%\n$expected\n", $output);
    }
}
