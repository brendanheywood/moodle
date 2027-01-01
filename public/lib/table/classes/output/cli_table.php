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

namespace core_table\output;

/**
 * Holds all the information required to show a table as aligned plain text on the command line.
 *
 * It is the command line counterpart of {@see html_table}, and uses the same property names where they apply.
 *
 * Example of usage:
 * $t = new cli_table();
 * $t->head = ['Name', 'Count'];
 * $t->align = [1 => 'right'];
 * $t->data = [['apples', 3], ['pears', 12]];
 * echo $t->render();
 *
 * @package    core_table
 * @category   output
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cli_table {
    /** @var int Spaces between columns when no other gap is given in {@see self::$gaps}. */
    public const DEFAULT_GAP = 2;

    /** @var string[] The headings. The n-th item is the heading of the n-th column. */
    public array $head = [];

    /** @var array[] The rows. Each row is an array of cell values, one per column. */
    public array $data = [];

    /** @var string[] The column alignments, as 'left' or 'right', keyed by column. Columns not listed are left aligned. */
    public array $align = [];

    /** @var int[] The most terminal cells a column can use, keyed by column. Longer values are cut short with an ellipsis. */
    public array $maxwidth = [];

    /**
     * @var bool Whether {@see self::$maxwidth} only applies when the output is going to a terminal. When false it always
     *      applies. Set it so piped or redirected output, which is never narrowed, keeps its full values too.
     */
    public bool $maxwidthonterminal = false;

    /** @var int[] The spaces after a column, keyed by column. Columns not listed use {@see self::DEFAULT_GAP}. */
    public array $gaps = [];

    /**
     * @var int|null The most terminal cells a line can use. When null, the table fits the width of the terminal if
     *      the output is going to one, and is never narrowed if the output is piped or redirected.
     */
    public ?int $width = null;

    /**
     * @var bool|null Whether to show the headings in bold. When null, they are bold if the output is going to a
     *      terminal, so piped or redirected output stays plain text.
     */
    public ?bool $boldhead = null;

    /** @var string Marks where a value was cut short. */
    private const ELLIPSIS = '…';

    /** @var int The narrowest a column is made when the table is too wide, unless its heading is wider or its values are already narrower. */
    private const MIN_COLUMN_WIDTH = 5;

    /** @var float The share of a column's values that should still fit when its outliers are cut. */
    private const PERCENTILE = 0.8;

    /**
     * Get the table as text ready to echo, with a line ending after every line.
     *
     * @return string The lines joined together, or an empty string if there is nothing to show.
     */
    public function render(): string {
        $lines = $this->get_lines();
        return $lines ? implode("\n", $lines) . "\n" : '';
    }

    /**
     * Get the table as text, one line for the headings and one per row.
     *
     * Every column is as wide as its widest value, measured in terminal cells so full width characters such as
     * Japanese count as two. This keeps the columns lined up in any language. If the table is wider than the space
     * available, the columns where narrowing costs the least are narrowed first, and their values are cut short with an ellipsis.
     *
     * @return string[] The lines, without line endings or trailing spaces.
     */
    public function get_lines(): array {
        $maxwidth = !$this->maxwidthonterminal || $this->is_terminal() ? $this->maxwidth : [];
        $rows = [];
        foreach (array_merge($this->head ? [$this->head] : [], $this->data) as $row) {
            $rows[] = array_map(
                fn($column, $value) => $this->fit((string) $value, $maxwidth[$column] ?? null),
                array_keys($row),
                $row
            );
        }
        if (!$rows) {
            return [];
        }

        $columns = max(array_map('count', $rows));
        $widths = [];
        for ($column = 0; $column < $columns; $column++) {
            $widths[$column] = max(array_map(fn($row) => mb_strwidth($row[$column] ?? '', 'UTF-8'), $rows));
        }
        $gaps = [];
        for ($column = 0; $column < $columns - 1; $column++) {
            $gaps[$column] = $this->gaps[$column] ?? self::DEFAULT_GAP;
        }
        $widths = $this->shrink_to_fit($rows, $widths, $gaps);

        $lines = [];
        foreach ($rows as $row) {
            $line = '';
            foreach ($widths as $column => $width) {
                $value = $this->fit($row[$column] ?? '', $width);
                $padding = str_repeat(' ', $width - mb_strwidth($value, 'UTF-8'));
                $line .= ($this->align[$column] ?? 'left') === 'right' ? $padding . $value : $value . $padding;
                if ($column < $columns - 1) {
                    $line .= str_repeat(' ', $gaps[$column]);
                }
            }
            $lines[] = rtrim($line);
        }
        if ($this->head && ($this->boldhead ?? $this->is_terminal())) {
            // The codes are added after the padding so they do not count towards the widths.
            global $CFG;
            require_once($CFG->libdir . '/clilib.php');
            $lines[0] = cli_ansi_format('<bold>') . $lines[0] . cli_ansi_format('<bold:off>');
        }
        return $lines;
    }

    /**
     * Narrow the columns until the table fits the space available.
     *
     * Gaps wider than a space are closed up first, as that loses no data. Then the outliers are cut. A column is
     * narrowed to the width that most of its values (PERCENTILE) already fit in, starting with the column that has
     * the most to give up, so a long value in an otherwise short column goes before dense columns are touched.
     * If the table still does not fit, the widest column is narrowed a cell at a time, so a long column goes from
     * 40 to 30 or 20 before a 10 wide column is narrowed at all.
     *
     * Columns are never narrowed below their floor, which is their heading or a few cells. Columns of only numbers
     * are kept whole, as a cut number is misleading, until nothing else can be narrowed. If everything is at its
     * floor the table is left too wide.
     *
     * @param array[] $rows The values of every row, heading first.
     * @param int[] $widths The width of each column.
     * @param int[] $gaps The spaces after each column but the last. They are reduced to one if the table does not fit.
     * @return int[] The new widths. They are unchanged if the table already fits.
     */
    private function shrink_to_fit(array $rows, array $widths, array &$gaps): array {
        $available = $this->width ?? $this->get_terminal_width();
        if ($available === null) {
            return $widths;
        }

        $excess = array_sum($widths) + array_sum($gaps) - $available;
        if ($excess > 0) {
            $gaps = array_map(fn($gap) => min($gap, 1), $gaps);
            $excess = array_sum($widths) + array_sum($gaps) - $available;
        }

        $floors = [];
        $lowest = [];
        $caps = [];
        foreach ($widths as $column => $width) {
            $values = array_column($this->head ? array_slice($rows, 1) : $rows, $column);
            $heading = $this->head ? mb_strwidth((string) ($this->head[$column] ?? ''), 'UTF-8') : 0;
            $lowest[$column] = min($width, max($heading, self::MIN_COLUMN_WIDTH));
            if ($this->is_numeric_column($values)) {
                $floors[$column] = $width;
                continue;
            }
            $floors[$column] = $lowest[$column];

            $cellwidths = array_map(fn($value) => mb_strwidth($value, 'UTF-8'), array_column($rows, $column));
            sort($cellwidths);
            $percentile = $cellwidths[(int) ceil(self::PERCENTILE * count($cellwidths)) - 1];
            $caps[$column] = max($floors[$column], $percentile);
        }

        // Cut the outliers, the column with the most to give up first.
        $slack = [];
        foreach ($caps as $column => $cap) {
            $slack[$column] = $widths[$column] - $cap;
        }
        arsort($slack);
        foreach ($slack as $column => $give) {
            if ($excess <= 0 || $give <= 0) {
                break;
            }
            $cut = min($give, $excess);
            $widths[$column] -= $cut;
            $excess -= $cut;
        }

        // Then narrow the widest column, a cell at a time. Numbers are only cut when nothing else is left to narrow.
        foreach ([$floors, $lowest] as $limits) {
            while ($excess > 0) {
                $widest = null;
                foreach ($widths as $column => $width) {
                    if ($width > $limits[$column] && ($widest === null || $width > $widths[$widest])) {
                        $widest = $column;
                    }
                }
                if ($widest === null) {
                    break;
                }
                $widths[$widest]--;
                $excess--;
            }
        }
        return $widths;
    }

    /**
     * Whether a column holds only numbers, so it should never be cut short.
     *
     * @param string[] $values The values of the column, without its heading.
     * @return bool
     */
    private function is_numeric_column(array $values): bool {
        $values = array_filter($values, fn($value) => $value !== '');
        return $values && !array_filter($values, fn($value) => !preg_match('/^[-+]?[\d.,]+%?$/', $value));
    }

    /**
     * Whether the output is going to a terminal, which is where the table is fitted and styled.
     *
     * This is never so when running tests, so they do not change with how they are run.
     *
     * @return bool
     */
    private function is_terminal(): bool {
        global $CFG;
        if (!defined('STDOUT') || !stream_isatty(STDOUT) || (defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            return false;
        }
        require_once($CFG->libdir . '/clilib.php');
        return true;
    }

    /**
     * Get the width of the terminal, or null when the output is not going to a terminal.
     *
     * @return int|null
     */
    private function get_terminal_width(): ?int {
        return $this->is_terminal() ? cli_get_terminal_width() : null;
    }

    /**
     * Cut a value short with an ellipsis if it is wider than the space it is allowed.
     *
     * @param string $value
     * @param int|null $width The most terminal cells the value can use, or null for no limit.
     * @return string
     */
    private function fit(string $value, ?int $width): string {
        if ($width === null || mb_strwidth($value, 'UTF-8') <= $width) {
            return $value;
        }
        if (preg_match('~^[\\\\/]\S*[\\\\/]\S+$~u', $value)) {
            return $this->fit_path($value, $width);
        }
        return mb_strimwidth($value, 0, $width, self::ELLIPSIS, 'UTF-8');
    }

    /**
     * Shorten a path or class name, keeping its start and its end, which tell the most about it.
     *
     * The segments in the middle are collapsed into one ellipsis, from the end backwards, and the segment just before
     * the ellipsis is kept as far as it fits, so \aaa\bbb\ccc\ddd becomes \aaa\bbb\c…\ddd, \aaa\bbb\…\ddd,
     * \aaa\bb…\ddd and \aaa\…\ddd. When that is not enough the first segment is squeezed, as in \a…\ddd, and
     * only then is the last segment cut short, as in …\dd….
     *
     * @param string $value Starts with a separator, has at least two, and has no spaces.
     * @param int $width The most terminal cells the value can use.
     * @return string
     */
    private function fit_path(string $value, int $width): string {
        $separator = $value[0];
        $segments = explode($separator, $value);
        $last = array_pop($segments);
        $firstname = $segments[1];
        $middle = array_slice($segments, 2);
        $w = fn(string $text): int => mb_strwidth($text, 'UTF-8');
        $cut = fn(string $text, int $room): string => $w($text) <= $room ? $text :
            mb_strimwidth($text, 0, $room, self::ELLIPSIS, 'UTF-8');
        $tail = $separator . $last;

        // Keep as many whole leading segments as fit, and part of the next one, so as much as possible is shown.
        $first = $separator . $firstname . $separator;
        for ($kept = count($middle) - 1; $kept >= 0; $kept--) {
            $prefix = $first . implode('', array_map(fn($segment) => $segment . $separator, array_slice($middle, 0, $kept)));
            $room = $width - $w($prefix) - $w($tail);
            if ($room >= 1) {
                $partial = $room > 1 ? mb_strimwidth($middle[$kept], 0, $room - 1, '', 'UTF-8') : '';
                return $prefix . $partial . self::ELLIPSIS . $tail;
            }
        }

        // Out of room: the last segment matters more than the first, so squeeze the first one.
        $room = $width - 2 * $w($separator) - $w($last);
        if ($room >= 1) {
            if ($middle) {
                $firstname = mb_strimwidth($firstname, 0, $room - 1, '', 'UTF-8') . self::ELLIPSIS;
            }
            return $separator . $cut($firstname, $room) . $tail;
        }
        $room = $width - $w(self::ELLIPSIS . $separator);
        if ($room >= 2) {
            return self::ELLIPSIS . $separator . $cut($last, $room);
        }
        return $cut($last, $width);
    }
}
