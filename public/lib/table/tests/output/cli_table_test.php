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
 * Tests for the command line table.
 *
 * @package    core_table
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cli_table::class)]
final class cli_table_test extends \advanced_testcase {
    /**
     * Layout cases, as the table properties, the rows of data and the expected lines.
     *
     * @return array[]
     */
    public static function layout_provider(): array {
        return [
            'Columns are as wide as their widest value, with no trailing spaces' => [
                ['head' => ['Name', 'Note']],
                [
                    ['apples', ''],
                    ['kiwi', 'green'],
                ],
                [
                    'Name    Note',
                    'apples',
                    'kiwi    green',
                ],
            ],
            'Right aligned columns, and a column with its own gap' => [
                [
                    'head' => ['Name', 'Count', 'Total'],
                    'align' => [1 => 'right', 2 => 'right'],
                    'gaps' => [1 => 1],
                ],
                [
                    ['apples', 3, 40],
                    ['pears', 12, 5],
                ],
                [
                    'Name    Count Total',
                    'apples      3    40',
                    'pears      12     5',
                ],
            ],
            'Long values are cut short to the maximum width of their column' => [
                [
                    'head' => ['Note', 'End'],
                    'maxwidth' => [0 => 10],
                ],
                [
                    ['short', 'a'],
                    ['a much longer note', 'b'],
                ],
                [
                    'Note        End',
                    'short       a',
                    'a much lo…  b',
                ],
            ],
            'Full width characters take two cells, so the next column still lines up' => [
                [],
                [
                    ['日本語', 'x'],
                    ['abcdef', 'y'],
                ],
                [
                    '日本語  x',
                    'abcdef  y',
                ],
            ],
            'A table with no headings' => [
                [],
                [
                    ['a', 'b'],
                ],
                [
                    'a  b',
                ],
            ],
            'An empty table has no lines' => [
                [],
                [],
                [],
            ],
            'A table that fits is not narrowed' => [
                ['width' => 22],
                [
                    ['abcdefghij', 'klmnopqrst'],
                ],
                [
                    'abcdefghij  klmnopqrst',
                ],
            ],
            'Gaps close up before anything is cut' => [
                ['width' => 21],
                [
                    ['aaaaaaaaaa', 'bbbbbbbbbb'],
                    ['aaaaaaaaaa', 'bbbbbbbbbb'],
                ],
                [
                    'aaaaaaaaaa bbbbbbbbbb',
                    'aaaaaaaaaa bbbbbbbbbb',
                ],
            ],
            'The widest of several columns is narrowed' => [
                [
                    'head' => ['ID', 'Name', 'Note'],
                    'width' => 25,
                ],
                [
                    ['1', 'a very long name indeed', 'ok'],
                    ['22', 'short', 'fine'],
                ],
                [
                    'ID Name              Note',
                    '1  a very long name… ok',
                    '22 short             fine',
                ],
            ],
            'The long column is narrowed before the short one' => [
                ['width' => 19],
                [
                    ['aaaaa', 'bbbbbbbbbbbbbbbbbbbb'],
                    ['aaaaa', 'bbbbbbbbbbbbbbbbbbbb'],
                ],
                [
                    'aaaaa bbbbbbbbbbbb…',
                    'aaaaa bbbbbbbbbbbb…',
                ],
            ],
            'Narrowing goes on to the next widest column' => [
                ['width' => 25],
                [
                    ['aaaaaaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbb'],
                    ['aaaaaaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbb'],
                ],
                [
                    'aaaaaaaaaaa… bbbbbbbbbbb…',
                    'aaaaaaaaaaa… bbbbbbbbbbb…',
                ],
            ],
            'An outlier is cut before anything else' => [
                ['width' => 22],
                [
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'b'],
                    ['aaaaaaaaaa', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'],
                ],
                [
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa b',
                    'aaaaaaaaaa bbbbbbbbbb…',
                ],
            ],
            'The outlier column is cut, not the consistently wide one' => [
                ['width' => 22],
                [
                    ['aaaaaaaaaa', 'x'],
                    ['bbbbbbbbbb', 'y'],
                    ['cccccccccc', 'z'],
                    ['dddddddddd', 'a long outlier'],
                ],
                [
                    'aaaaaaaaaa x',
                    'bbbbbbbbbb y',
                    'cccccccccc z',
                    'dddddddddd a long out…',
                ],
            ],
            'A column is not narrowed below a few cells' => [
                ['width' => 5],
                [
                    ['abcdefghij', 'klmnopqrst'],
                ],
                [
                    'abcd… klmn…',
                ],
            ],
            'Headings are not cut' => [
                [
                    'head' => ['Identifier', 'Name'],
                    'width' => 20,
                ],
                [
                    ['1', 'a long long name'],
                    ['2', 'another long name'],
                ],
                [
                    'Identifier Name',
                    '1          a long l…',
                    '2          another …',
                ],
            ],
            'Numbers are not cut while text can be' => [
                ['width' => 24],
                [
                    ['1234567890.12', 'bbbbbbbbbbbbbbbbbbbb'],
                    ['1234567890.12', 'bbbbbbbbbbbbbbbbbbbb'],
                ],
                [
                    '1234567890.12 bbbbbbbbb…',
                    '1234567890.12 bbbbbbbbb…',
                ],
            ],
            'Numbers are cut as a last resort' => [
                ['width' => 8],
                [
                    ['123456789012', '9'],
                ],
                [
                    '12345… 9',
                ],
            ],
        ];
    }

    /**
     * The table is laid out in aligned columns, narrowed to fit where needed.
     *
     * @param array $properties The properties of the table to set.
     * @param array[] $data
     * @param string[] $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('layout_provider')]
    public function test_layout(array $properties, array $data, array $expected): void {
        $table = new cli_table();
        foreach ($properties as $name => $value) {
            $table->$name = $value;
        }
        $table->data = $data;

        $this->assertSame($expected, $table->get_lines());
    }

    /**
     * Cell cases, as the space a single value has, the value and what is shown.
     *
     * @return array[]
     */
    public static function cell_provider(): array {
        return [
            'A path at 16' => [16, '\aaa\bbb\ccc\ddd', '\aaa\bbb\ccc\ddd'],
            'A path at 15' => [15, '\aaa\bbb\ccc\ddd', '\aaa\bbb\c…\ddd'],
            'A path at 14' => [14, '\aaa\bbb\ccc\ddd', '\aaa\bbb\…\ddd'],
            'A path at 13' => [13, '\aaa\bbb\ccc\ddd', '\aaa\bbb…\ddd'],
            'A path at 12' => [12, '\aaa\bbb\ccc\ddd', '\aaa\bb…\ddd'],
            'A path at 11' => [11, '\aaa\bbb\ccc\ddd', '\aaa\b…\ddd'],
            'A path at 10' => [10, '\aaa\bbb\ccc\ddd', '\aaa\…\ddd'],
            'A path at 9'  => [ 9, '\aaa\bbb\ccc\ddd', '\aaa…\ddd'],
            'A path at 8'  => [ 8, '\aaa\bbb\ccc\ddd', '\aa…\ddd'],
            'A path at 7'  => [ 7, '\aaa\bbb\ccc\ddd', '\a…\ddd'],
            'A path at 6'  => [ 6, '\aaa\bbb\ccc\ddd', '\…\ddd'],
            'A path at 5'  => [ 5, '\aaa\bbb\ccc\ddd', '…\ddd'],

            'A path with slashes at 24' => [24, '/var/www/main/config.php', '/var/www/main/config.php'],
            'A path with slashes at 23' => [23, '/var/www/main/config.php', '/var/www/ma…/config.php'],
            'A path with slashes at 22' => [22, '/var/www/main/config.php', '/var/www/m…/config.php'],
            'A path with slashes at 21' => [21, '/var/www/main/config.php', '/var/www/…/config.php'],
            'A path with slashes at 20' => [20, '/var/www/main/config.php', '/var/www…/config.php'],
            'A path with slashes at 19' => [19, '/var/www/main/config.php', '/var/ww…/config.php'],
            'A path with slashes at 18' => [18, '/var/www/main/config.php', '/var/w…/config.php'],
            'A path with slashes at 17' => [17, '/var/www/main/config.php', '/var/…/config.php'],
            'A path with slashes at 16' => [16, '/var/www/main/config.php', '/var…/config.php'],
            'A path with slashes at 15' => [15, '/var/www/main/config.php', '/va…/config.php'],
            'A path with slashes at 14' => [14, '/var/www/main/config.php', '/v…/config.php'],
            'A path with slashes at 13' => [13, '/var/www/main/config.php', '/…/config.php'],
            'A path with slashes at 12' => [12, '/var/www/main/config.php', '…/config.php'],
            'A path with slashes at 11' => [11, '/var/www/main/config.php', '…/config.p…'],
            'A path with slashes at 10' => [10, '/var/www/main/config.php', '…/config.…'],
            'A path with slashes at 9'  => [ 9, '/var/www/main/config.php', '…/config…'],
            'A path with slashes at 8'  => [ 8, '/var/www/main/config.php', '…/confi…'],
            'A path with slashes at 7'  => [ 7, '/var/www/main/config.php', '…/conf…'],
            'A path with slashes at 6'  => [ 6, '/var/www/main/config.php', '…/con…'],
            'A path with slashes at 5'  => [ 5, '/var/www/main/config.php', '…/co…'],

            'A class name at 35' => [35, '\core\task\send_login_notifications', '\core\task\send_login_notifications'],
            'A class name at 34' => [34, '\core\task\send_login_notifications', '\core\ta…\send_login_notifications'],
            'A class name at 33' => [33, '\core\task\send_login_notifications', '\core\t…\send_login_notifications'],
            'A class name at 32' => [32, '\core\task\send_login_notifications', '\core\…\send_login_notifications'],
            'A class name at 31' => [31, '\core\task\send_login_notifications', '\core…\send_login_notifications'],
            'A class name at 30' => [30, '\core\task\send_login_notifications', '\cor…\send_login_notifications'],
            'A class name at 29' => [29, '\core\task\send_login_notifications', '\co…\send_login_notifications'],
            'A class name at 28' => [28, '\core\task\send_login_notifications', '\c…\send_login_notifications'],
            'A class name at 27' => [27, '\core\task\send_login_notifications', '\…\send_login_notifications'],
            'A class name at 26' => [26, '\core\task\send_login_notifications', '…\send_login_notifications'],
            'A class name at 25' => [25, '\core\task\send_login_notifications', '…\send_login_notificatio…'],
            'A class name at 24' => [24, '\core\task\send_login_notifications', '…\send_login_notificati…'],
            'A class name at 23' => [23, '\core\task\send_login_notifications', '…\send_login_notificat…'],
            'A class name at 22' => [22, '\core\task\send_login_notifications', '…\send_login_notifica…'],
            'A class name at 21' => [21, '\core\task\send_login_notifications', '…\send_login_notific…'],
            'A class name at 20' => [20, '\core\task\send_login_notifications', '…\send_login_notifi…'],
            'A class name at 19' => [19, '\core\task\send_login_notifications', '…\send_login_notif…'],
            'A class name at 18' => [18, '\core\task\send_login_notifications', '…\send_login_noti…'],
            'A class name at 17' => [17, '\core\task\send_login_notifications', '…\send_login_not…'],
            'A class name at 16' => [16, '\core\task\send_login_notifications', '…\send_login_no…'],
            'A class name at 15' => [15, '\core\task\send_login_notifications', '…\send_login_n…'],
            'A class name at 14' => [14, '\core\task\send_login_notifications', '…\send_login_…'],
            'A class name at 13' => [13, '\core\task\send_login_notifications', '…\send_login…'],
            'A class name at 12' => [12, '\core\task\send_login_notifications', '…\send_logi…'],
            'A class name at 11' => [11, '\core\task\send_login_notifications', '…\send_log…'],
            'A class name at 10' => [10, '\core\task\send_login_notifications', '…\send_lo…'],
            'A class name at 9'  => [ 9, '\core\task\send_login_notifications', '…\send_l…'],
            'A class name at 8'  => [ 8, '\core\task\send_login_notifications', '…\send_…'],
            'A class name at 7'  => [ 7, '\core\task\send_login_notifications', '…\send…'],
            'A class name at 6'  => [ 6, '\core\task\send_login_notifications', '…\sen…'],
            'A class name at 5'  => [ 5, '\core\task\send_login_notifications', '…\se…'],

            'Text with a space is not treated as a path'              => [8, '\aaa\bbb ccc', '\aaa\bb…'],
            'Plain text is cut at the end'                            => [6, 'abcdefghij', 'abcde…'],
        ];
    }

    /**
     * A single value is cut short to the space it has, and paths and class names lose their middle segments first.
     *
     * @param int $width The most cells the value can use.
     * @param string $value
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cell_provider')]
    public function test_cell_is_cut_to_fit(int $width, string $value, string $expected): void {
        $table = new cli_table();
        $table->maxwidth = [0 => $width];
        $table->data = [[$value]];

        $this->assertSame([$expected], $table->get_lines());
    }

    /**
     * A limit that only applies on a terminal leaves piped output whole.
     */
    public function test_maxwidth_can_apply_only_on_a_terminal(): void {
        $table = new cli_table();
        $table->maxwidth = [0 => 5];
        $table->maxwidthonterminal = true;
        $table->data = [['abcdefghij']];

        $this->assertSame(['abcdefghij'], $table->get_lines());
    }

    /**
     * The headings can be bold without changing the widths of the columns.
     */
    public function test_headings_can_be_bold(): void {
        $table = new cli_table();
        $table->head = ['Name', 'Note'];
        $table->data = [['apples', 'ok']];
        $table->boldhead = true;

        $lines = $table->get_lines();

        $this->assertSame("\033[1mName    Note\033[22m", $lines[0]);
        $this->assertSame('apples  ok', $lines[1]);

        $table->boldhead = false;
        $this->assertSame('Name    Note', $table->get_lines()[0]);
    }

    /**
     * Rendering joins the lines, ending each with a line break, and gives nothing for an empty table.
     */
    public function test_render_ends_every_line(): void {
        $table = new cli_table();
        $this->assertSame('', $table->render());

        $table->head = ['Name', 'Note'];
        $table->data = [['apples', 'green']];
        $this->assertSame("Name    Note\napples  green\n", $table->render());
    }
}
