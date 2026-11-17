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

namespace core_reportbuilder\local\helpers;

use advanced_testcase;
use core\lang_string;
use core_reportbuilder\local\filters\{base, date, text};
use core_reportbuilder\local\report\filter;
use core_reportbuilder\manager;
use core_reportbuilder_generator;
use core_user\reportbuilder\datasource\users;
use flexible_table;

/**
 * Unit tests for the filter URL helper
 *
 * @package     core_reportbuilder
 * @copyright   2025 Catalyst IT
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(filter_url::class)]
final class filter_url_test extends advanced_testcase {
    /**
     * Create a users report with the given filters
     *
     * @param string[] $filters
     * @return \core_reportbuilder\local\report\base
     */
    private function create_report(array $filters): \core_reportbuilder\local\report\base {
        $this->resetAfterTest();
        $this->setAdminUser();

        /** @var core_reportbuilder_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'My report', 'source' => users::class, 'default' => false]);
        foreach ($filters as $filter) {
            $generator->create_filter(['reportid' => $report->get('id'), 'uniqueidentifier' => $filter]);
        }

        return manager::get_report_from_persistent($report);
    }

    /**
     * Test values are converted to a query string and back, using the filters' own serialisation
     */
    public function test_round_trip(): void {
        $this->setTimezone('UTC');
        $report = $this->create_report(['user:fullname', 'user:timecreated']);

        $values = [
            'user:fullname_operator' => text::CONTAINS,
            'user:fullname_value' => 'b o&b',
            'user:timecreated_operator' => date::DATE_RANGE,
            'user:timecreated_from' => 1704067200,
            'user:timecreated_to' => 1706745599,
        ];
        $query = 'fullname~=b+o%26b&timecreated>=2024-01-01&timecreated<=2024-01-31';

        $this->assertEquals($query, filter_url::to_query($report, $values));
        $this->assertEquals($values, filter_url::from_query($report, $query));
    }

    /**
     * Test the full "entity:name" is used when a short filter name is ambiguous or reserved
     */
    public function test_aliases(): void {
        $report = $this->create_report(['user:fullname', 'user:username']);
        $aliases = filter_url::get_aliases($report);
        $this->assertEquals('user:fullname', $aliases['fullname']);

        // Names shared by more than one entity use the full name.
        $this->assertEquals('user:idnumber', $aliases['user:idnumber']);
        $this->assertEquals('cohort:idnumber', $aliases['cohort:idnumber']);
        $this->assertArrayNotHasKey('idnumber', $aliases);

        $values = [
            'user:fullname_operator' => text::IS_EQUAL_TO,
            'user:fullname_value' => 'bob',
        ];
        $this->assertEquals('fullname=bob', filter_url::to_query($report, $values));
        // The full name is accepted too.
        $this->assertEquals($values, filter_url::from_query($report, 'user:fullname=bob'));
    }

    /**
     * Test raw form values and unknown filters
     */
    public function test_raw_values_and_unknown(): void {
        $report = $this->create_report(['user:fullname']);

        $this->assertNull(filter_url::from_query($report, 'foo=bar&page=2'));

        $values = filter_url::from_query($report, 'user:fullname_operator=3&user:fullname_value=bob&other=1');
        $this->assertEquals(['user:fullname_operator' => '3', 'user:fullname_value' => 'bob'], $values);

        // Unsupported operator for the filter type is ignored with a debugging message.
        $values = filter_url::from_query($report, 'fullname<5');
        $this->assertDebuggingCalled();
        $this->assertEquals([], $values);
    }

    /**
     * Test URL filters replace those previously stored
     */
    public function test_apply_to_report(): void {
        $report = $this->create_report(['user:fullname', 'user:username']);
        $report->set_filter_values(['user:username_operator' => text::IS_EQUAL_TO, 'user:username_value' => 'old']);

        // No filters in the query leaves stored values alone.
        $this->assertFalse(filter_url::apply_to_report($report, 'page=2'));
        $this->assertEquals('old', $report->get_filter_values()['user:username_value']);

        $this->assertTrue(filter_url::apply_to_report($report, 'fullname~=bob'));
        $this->assertEquals([
            'user:fullname_operator' => text::CONTAINS,
            'user:fullname_value' => 'bob',
        ], $report->get_filter_values());
        $this->assertEquals('fullname~=bob', filter_url::to_query($report));
    }

    /**
     * Test filters not implementing URL expressions use raw values, with a debugging message
     */
    public function test_unimplemented_filter(): void {
        $filter = base::create(new filter(unimplemented_filter::class, 'test', new lang_string('yes'), 'f', 'f.x'));

        $this->assertNull($filter->to_url_expressions(['f:test_operator' => 1]));
        $this->assertDebuggingCalled();
    }

    /**
     * Sorting uses short column names, resolved to the table column aliases, unknown names are ignored
     */
    public function test_sort_aliases(): void {
        $report = $this->create_report([]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        foreach (['user:fullname', 'user:username'] as $column) {
            $generator->create_column(['reportid' => $report->get_report_persistent()->get('id'), 'uniqueidentifier' => $column]);
        }
        $report = manager::get_report_from_persistent($report->get_report_persistent());

        $aliases = filter_url::get_sort_aliases($report);
        $this->assertEquals(['fullname', 'username'], array_keys($aliases));
        $this->assertEquals(array_keys($report->get_active_columns_by_alias()), array_values($aliases));

        $table = new class('test') extends flexible_table {
            /**
             * Sort data applied to the table
             *
             * @return array
             */
            public function get_applied_sortdata(): array {
                return $this->sortdata;
            }
        };
        filter_url::apply_to_table($table, 'sort=-username,bogus,fullname', $aliases);
        $this->assertEquals([$aliases['username'] => SORT_DESC, $aliases['fullname'] => SORT_ASC], $table->get_applied_sortdata());
    }

    /**
     * Unprefixed parameters belong to the first report only, prefixed ones to their report, duplicates share state
     */
    public function test_get_report_query(): void {
        filter_url::reset_primary();
        $query = 'name=a&r5.name~=b&r5.sort=-x&r6.name=c';

        $this->assertEquals('name=a', filter_url::get_report_query($query, 4));
        $this->assertEquals('', filter_url::get_report_query($query, 6 + 1));
        $this->assertEquals('name=a', filter_url::get_report_query($query, 4));
        $this->assertEquals('name~=b&sort=-x', filter_url::get_report_query($query, 5));
        $this->assertEquals('name=c', filter_url::get_report_query($query, 6));
        filter_url::reset_primary();
    }
}

/**
 * Filter that does not implement URL expressions
 *
 * @package     core_reportbuilder
 * @copyright   2025 Catalyst IT
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class unimplemented_filter extends base {
    #[\Override]
    public function setup_form(\MoodleQuickForm $mform): void {
    }

    #[\Override]
    public function get_sql_filter(array $values): array {
        return ['', []];
    }
}
