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

namespace core;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/clilib.php');

/**
 * Tests for the command line helper functions.
 *
 * @package    core
 * @category   test
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2027 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('cli_ansi_format')]
final class clilib_test extends \advanced_testcase {
    /**
     * Bold text can be turned on and off without disturbing the colour.
     */
    public function test_cli_ansi_format_bold(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->ostype = 'UNIX';

        $this->assertSame("\033[1mHeading\033[22m", cli_ansi_format('<bold>Heading<bold:off>'));
    }
}
