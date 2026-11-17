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
use lang_string;
use core_reportbuilder\local\report\filter;

/**
 * Unit tests for number report filter
 *
 * @package     core_reportbuilder
 * @copyright   2021 David Matamoros <davidmc@moodle.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_reportbuilder\local\filters\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\core_reportbuilder\local\filters\number::class)]
final class number_test extends advanced_testcase {

    /**
     * Data provider for {@see test_get_sql_filter_simple}
     *
     * @return array[]
     */
    public static function get_sql_filter_simple_provider(): array {
        return [
            [number::ANY_VALUE, null, null, true],
            [number::IS_NOT_EMPTY, null, null, true],
            [number::IS_EMPTY, null, null, false],
            [number::LESS_THAN, 122.5, null, false],
            [number::LESS_THAN, 123, null, false],
            [number::LESS_THAN, 123.5, null, true],
            [number::GREATER_THAN, 122.5, null, true],
            [number::GREATER_THAN, 123, null, false],
            [number::GREATER_THAN, 123.5, null, false],
            [number::EQUAL_TO, 122, null, false],
            [number::EQUAL_TO, 123, null, true],
            [number::EQUAL_TO, 124, null, false],
            [number::EQUAL_OR_LESS_THAN, 122, null, false],
            [number::EQUAL_OR_LESS_THAN, 123, null, true],
            [number::EQUAL_OR_LESS_THAN, 124, null, true],
            [number::EQUAL_OR_GREATER_THAN, 122, null, true],
            [number::EQUAL_OR_GREATER_THAN, 123, null, true],
            [number::EQUAL_OR_GREATER_THAN, 124, null, false],
            [number::RANGE, 121, 122, false],
            [number::RANGE, 122, 124, true],
            [number::RANGE, 122, 123, true],
            [number::RANGE, 122.5, 123.5, true],
            [number::RANGE, 123, 124, true],
            [number::RANGE, 124, 125, false],
        ];
    }

    /**
     * Test getting filter SQL
     *
     * @param int $operator
     * @param float|null $value1
     * @param float|null $value2
     * @param bool $expectmatch
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_sql_filter_simple_provider')]
    public function test_get_sql_filter_simple(int $operator, ?float $value1, ?float $value2, bool $expectmatch): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course([
            'timecreated' => 123,
        ]);

        $filter = new filter(
            number::class,
            'test',
            new lang_string('course'),
            'testentity',
            'timecreated'
        );

        // Create instance of our filter, passing given operator.
        [$select, $params] = number::create($filter)->get_sql_filter([
            $filter->get_unique_identifier() . '_value1' => $value1,
            $filter->get_unique_identifier() . '_value2' => $value2,
            $filter->get_unique_identifier() . '_operator' => $operator,
        ]);

        $fullnames = $DB->get_fieldset_select('course', 'fullname', $select, $params);
        if ($expectmatch) {
            $this->assertContains($course->fullname, $fullnames);
        } else {
            $this->assertNotContains($course->fullname, $fullnames);
        }
    }

    /**
     * Data provider for {@see test_get_sql_filter_invalid}
     *
     * @return array[]
     */
    public static function get_sql_filter_invalid_provider(): array {
        return [
            [number::LESS_THAN],
            [number::GREATER_THAN],
            [number::EQUAL_TO],
            [number::EQUAL_OR_LESS_THAN],
            [number::EQUAL_OR_GREATER_THAN],
            [number::RANGE],
        ];
    }

    /**
     * Test getting filter SQL for operators that require values
     *
     * @param int $operator
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_sql_filter_invalid_provider')]
    public function test_get_sql_filter_invalid(int $operator): void {
        $filter = new filter(
            number::class,
            'test',
            new lang_string('course'),
            'testentity',
            'timecreated'
        );

        [$select, $params] = number::create($filter)->get_sql_filter([
            $filter->get_unique_identifier() . '_operator' => $operator,
        ]);

        $this->assertEquals('', $select);
        $this->assertEquals([], $params);
    }

    /**
     * Data provider for {@see test_url_expressions}
     *
     * @return array[]
     */
    public static function url_expressions_provider(): array {
        return [
            'Range' => [['operator' => number::RANGE, 'value1' => '10', 'value2' => '20'], [['>=', '10'], ['<=', '20']]],
            'Less than' => [['operator' => number::LESS_THAN, 'value1' => '5'], [['<', '5']]],
            'Greater than' => [['operator' => number::GREATER_THAN, 'value1' => '5'], [['>', '5']]],
            'Equal to' => [['operator' => number::EQUAL_TO, 'value1' => '5'], [['=', '5']]],
            'Equal or less than' => [['operator' => number::EQUAL_OR_LESS_THAN, 'value1' => '5'], [['<=', '5']]],
            'Equal or greater than' => [['operator' => number::EQUAL_OR_GREATER_THAN, 'value1' => '5'], [['>=', '5']]],
            'Empty' => [['operator' => number::IS_EMPTY], [['=', '']]],
            'Not empty' => [['operator' => number::IS_NOT_EMPTY], [['!=', '']]],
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
        $instance = number::create(new filter(number::class, 'test', new lang_string('course'), 'testentity', 'f'));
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
        $instance = number::create(new filter(number::class, 'test', new lang_string('course'), 'testentity', 'f'));

        $this->assertNull($instance->from_url_expressions([['>', 'abc']]));
        $this->assertNull($instance->to_url_expressions([]));
    }
}
