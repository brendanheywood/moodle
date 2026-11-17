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

declare(strict_types=1);

namespace core_reportbuilder\local\filters;

use advanced_testcase;
use core\context\user;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Unit tests for filesize report filter
 *
 * @package     core_reportbuilder
 * @copyright   2023 Paul Holden <paulh@moodle.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_reportbuilder\local\filters\filesize::class)]
final class filesize_test extends advanced_testcase {

    /**
     * Data provider for {@see test_get_sql_filter}
     *
     * @return array
     */
    public static function get_sql_filter_provider(): array {
        return [
            [filesize::ANY_VALUE, true],

            [filesize::LESS_THAN, false, 10, filesize::SIZE_UNIT_BYTE],
            [filesize::LESS_THAN, false, 10, filesize::SIZE_UNIT_KILOBYTE],
            [filesize::LESS_THAN, false, 1.7, filesize::SIZE_UNIT_MEGABYTE],
            [filesize::LESS_THAN, true, 2.3, filesize::SIZE_UNIT_MEGABYTE],
            [filesize::LESS_THAN, true, 10, filesize::SIZE_UNIT_GIGABYTE],

            [filesize::GREATER_THAN, true, 10, filesize::SIZE_UNIT_BYTE],
            [filesize::GREATER_THAN, true, 10, filesize::SIZE_UNIT_KILOBYTE],
            [filesize::GREATER_THAN, true, 1.7, filesize::SIZE_UNIT_MEGABYTE],
            [filesize::GREATER_THAN, false, 2.3, filesize::SIZE_UNIT_MEGABYTE],
            [filesize::GREATER_THAN, false, 10, filesize::SIZE_UNIT_GIGABYTE],
        ];
    }

    /**
     * Test getting filter SQL
     *
     * @param int $operator
     * @param bool $expected
     * @param float $value
     * @param int $unit
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_sql_filter_provider')]
    public function test_get_sql_filter(
        int $operator,
        bool $expected,
        float $value = 1,
        int $unit = filesize::SIZE_UNIT_BYTE,
    ): void {
        global $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a sample 2MB file.
        $file = get_file_storage()->create_file_from_string([
            'contextid' => user::instance($USER->id)->id,
            'userid' => $USER->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => 'Hello.txt',
        ], str_repeat('A', 2 * filesize::SIZE_UNIT_MEGABYTE));

        $filter = new filter(
            filesize::class,
            'test',
            new lang_string('yes'),
            'testentity',
            'filesize'
        );

        // Create instance of our filter, passing given values.
        [$select, $params] = filesize::create($filter)->get_sql_filter([
            $filter->get_unique_identifier() . '_operator' => $operator,
            $filter->get_unique_identifier() . '_value1' => $value,
            $filter->get_unique_identifier() . '_unit' => $unit,
        ]);

        $fileids = $DB->get_fieldset_select('files', 'id', $select, $params);
        if ($expected) {
            $this->assertContains((string) $file->get_id(), $fileids);
        } else {
            $this->assertNotContains((string) $file->get_id(), $fileids);
        }
    }

    /**
     * Data provider for {@see test_url_expressions}
     *
     * @return array[]
     */
    public static function url_expressions_provider(): array {
        return [
            'Greater than' => [['operator' => filesize::GREATER_THAN, 'value1' => '10', 'unit' => 1048576], [['>', '10MB']]],
            'Less than' => [['operator' => filesize::LESS_THAN, 'value1' => '1', 'unit' => 1024], [['<', '1KB']]],
        ];
    }

    /**
     * Test the filter converts its values to URL expressions and back
     *
     * @param array $values Filter values, without the filter name prefix
     * @param array $expressions
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('url_expressions_provider')]
    public function test_url_expressions(array $values, array $expressions): void {
        $instance = filesize::create(new filter(filesize::class, 'test', new lang_string('course'), 'testentity', 'f'));
        $values = array_combine(
            array_map(static fn($key) => "testentity:test_{$key}", array_keys($values)),
            $values,
        );

        $this->assertEquals($expressions, $instance->to_url_expressions($values));

        // Query string values are decoded before being passed back to the filter.
        $decoded = array_map(static fn($expression) => [$expression[0], rawurldecode($expression[1])], $expressions);
        $this->assertEquals($values, $instance->from_url_expressions($decoded));
    }

    /**
     * Test values and expressions that have no friendly URL form
     */
    public function test_url_expressions_unsupported(): void {
        $instance = filesize::create(new filter(filesize::class, 'test', new lang_string('course'), 'testentity', 'f'));

        $this->assertNull($instance->from_url_expressions([['>', '10XB']]));
        $this->assertNull($instance->to_url_expressions([]));
    }
}
