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
 * Unit tests for select report filter
 *
 * @package     core_reportbuilder
 * @copyright   2021 David Matamoros <davidmc@moodle.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_reportbuilder\local\filters\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\core_reportbuilder\local\filters\select::class)]
final class select_test extends advanced_testcase {

    /**
     * Data provider for {@see test_get_sql_filter_simple}
     *
     * @return array
     */
    public static function get_sql_filter_simple_provider(): array {
        return [
            [select::ANY_VALUE, null, true],
            [select::EQUAL_TO, 'starwars', true],
            [select::EQUAL_TO, 'mandalorian', false],
            [select::EQUAL_TO, '', false],
            [select::EQUAL_TO, 'invalid', true],
            [select::NOT_EQUAL_TO, 'starwars', false],
            [select::NOT_EQUAL_TO, 'mandalorian', true],
            [select::NOT_EQUAL_TO, '', true],
            [select::NOT_EQUAL_TO, 'invalid', true],
        ];
    }

    /**
     * Test getting filter SQL
     *
     * @param int $operator
     * @param string|null $value
     * @param bool $expectmatch
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_sql_filter_simple_provider')]
    public function test_get_sql_filter_simple(int $operator, ?string $value, bool $expectmatch): void {
        global $DB;

        $this->resetAfterTest();

        $course1 = $this->getDataGenerator()->create_course([
            'fullname' => "May the course be with you",
            'idnumber' => 'starwars',
        ]);
        $course2 = $this->getDataGenerator()->create_course([
            'fullname' => "This is the course",
            'idnumber' => '',
        ]);

        $filter = (new filter(
            select::class,
            'test',
            new lang_string('course'),
            'testentity',
            'idnumber'
        ))->set_options([
            $course1->idnumber => $course1->fullname,
            $course2->idnumber => $course2->fullname,
            'mandalorian' => 'This is not the course you are looking for',
        ]);

        // Create instance of our filter, passing given operator.
        [$select, $params] = select::create($filter)->get_sql_filter([
            $filter->get_unique_identifier() . '_operator' => $operator,
            $filter->get_unique_identifier() . '_value' => $value,
        ]);

        $fullnames = $DB->get_fieldset_select('course', 'fullname', $select, $params);
        if ($expectmatch) {
            $this->assertContains($course1->fullname, $fullnames);
        } else {
            $this->assertNotContains($course1->fullname, $fullnames);
        }
    }

    /**
     * Data provider for {@see test_url_expressions}
     *
     * @return array[]
     */
    public static function url_expressions_provider(): array {
        return [
            'Equal to' => [['operator' => select::EQUAL_TO, 'value' => '3'], [['=', '3']]],
            'Not equal to' => [['operator' => select::NOT_EQUAL_TO, 'value' => 'a b'], [['!=', 'a+b']]],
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
        $instance = select::create(new filter(select::class, 'test', new lang_string('course'), 'testentity', 'f'));
        $values = array_combine(
            array_map(static fn($key) => "testentity:test_{$key}", array_keys($values)),
            $values,
        );

        $this->assertEquals($expressions, $instance->to_url_expressions($values));

        // Query string values are decoded before being passed back to the filter.
        $decoded = array_map(static fn($expression) => [$expression[0], urldecode($expression[1])], $expressions);
        $this->assertEquals($values, $instance->from_url_expressions($decoded));
    }

    /**
     * Test values and expressions that have no friendly URL form
     */
    public function test_url_expressions_unsupported(): void {
        $instance = select::create(new filter(select::class, 'test', new lang_string('course'), 'testentity', 'f'));

        $this->assertNull($instance->to_url_expressions(['testentity:test_operator' => select::ANY_VALUE]));
        $this->assertNull($instance->from_url_expressions([['=', '']]));
    }

    /**
     * Test URL aliases for option values
     */
    public function test_url_expressions_aliases(): void {
        $filter = (new filter(select::class, 'test', new lang_string('course'), 'testentity', 'f'))
            ->set_url_values([1 => 'adhoc', 2 => 'scheduled']);
        $instance = select::create($filter);
        $values = ['testentity:test_operator' => select::EQUAL_TO, 'testentity:test_value' => 2];

        $this->assertEquals([['=', 'scheduled']], $instance->to_url_expressions($values));
        $this->assertEquals($values, $instance->from_url_expressions([['=', 'scheduled']]));
        $this->assertEquals(
            ['testentity:test_operator' => select::EQUAL_TO, 'testentity:test_value' => '7'],
            $instance->from_url_expressions([['=', '7']]),
        );
    }
}
