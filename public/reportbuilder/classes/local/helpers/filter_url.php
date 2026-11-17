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

use core_reportbuilder\local\filters\base;
use core_reportbuilder\local\report\base as report_base;
use core_reportbuilder\local\report\column;
use flexible_table;

/**
 * Conversion between report filter values and human readable, bookmarkable URL parameters
 *
 * Filters are expressed in the query string using short, familiar operators (some borrowed from CSS attribute selectors,
 * but each filter defines its own, see {@see \core_reportbuilder\local\filters\base::url_operators}), for example:
 *
 *  - Text: name=bob, name!=bob, name~=bob (contains), name!~=bob, name^=bob (starts), name$=bob (ends), name= (empty), name!=
 *    (not empty)
 *  - Number: age>10, age>=10, age<10, age<=10, age=10, age>=10&age<=20 (range)
 *  - Date: created>=2024-01-01&created<=2024-12-31, created<-7d (before), created>-7d (last), created<+2w (next),
 *    created=this-week (current), created<now (in the past), created>now (in the future)
 *  - Duration: time<=2h, time>=30min. Filesize: size>10MB, size<1KB
 *  - Select/category: type=3, type!=3. Boolean: enabled=1, enabled=0
 *  - Lists (cohort, course, autocomplete, user, tags): cohort=1,2,3, user=me
 *
 * The filter name used is the short name of the filter, unless that would be ambiguous within the report, in which case the
 * full "entity:name" is used. Filters without a friendly mapping fall back to raw form values (entity:name_operator=3), which
 * are always supported but not pretty.
 *
 * Page sorting and pagination use "sort=-timecreated,name" (leading minus for descending) and a 1-based "page=2".
 *
 * @package     core_reportbuilder
 * @copyright   2025 Catalyst IT
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class filter_url {

    /** @var string[] Parameter names that can't be used as a short filter name */
    private const RESERVED = [
        'id', 'sesskey', 'download', 'sort', 'page', 'perpage', 'dir', 'tsort', 'tdir', 'tifirst', 'tilast', 'action',
    ];

    /** @var int|null Id of the first report rendered on the page, the only one that uses unprefixed parameters */
    private static ?int $primary = null;

    /** @var string Parses a single "key<operator>value" query string pair */
    private const PAIR = '/^([^=!~^$<>&]+)(!~=|~=|\^=|\$=|!=|<=|>=|=|<|>)(.*)$/s';

    /**
     * Map of filter names used in URLs to filter unique identifiers, for all filters in the given report
     *
     * @param report_base $report
     * @return string[] [alias => unique identifier]
     */
    public static function get_aliases(report_base $report): array {
        $shortnames = [];
        foreach ($report->get_filters() as $filter) {
            $shortnames[$filter->get_unique_identifier()] = $filter->get_name();
        }
        $counts = array_count_values($shortnames);

        $aliases = [];
        foreach ($shortnames as $identifier => $shortname) {
            $usable = $counts[$shortname] === 1 && !in_array($shortname, self::RESERVED) &&
                preg_match('/^[^=!~^$<>&\[\]:]+$/', $shortname) && !isset($shortnames[$shortname]);
            $aliases[$usable ? $shortname : $identifier] = $identifier;
        }

        return $aliases;
    }

    /**
     * Names used to sort the report in the URL: the short column name when unique, otherwise its unique identifier
     *
     * @param report_base $report
     * @return string[] Table column alias indexed by URL name
     */
    public static function get_sort_aliases(report_base $report): array {
        $columns = $report->get_active_columns_by_alias();

        $counts = array_count_values(array_map(fn(column $column): string => $column->get_name(), $columns));

        $aliases = [];
        foreach ($columns as $alias => $column) {
            $shortname = $column->get_name();
            $usable = $counts[$shortname] === 1 && preg_match('/^\w+$/', $shortname);
            $aliases[$usable ? $shortname : $column->get_unique_identifier()] = $alias;
        }

        return $aliases;
    }

    /**
     * Convert filter values of the report into query string parameters (without leading "?")
     *
     * @param report_base $report
     * @param array|null $values Filter values, defaults to those stored for the current user
     * @return string
     */
    public static function to_query(report_base $report, ?array $values = null): string {
        $values ??= $report->get_filter_values();
        $aliases = array_flip(self::get_aliases($report));

        $pairs = [];
        foreach ($report->get_filter_instances() as $identifier => $instance) {
            if (!$instance->applies_to_values($values)) {
                continue;
            }

            $filtervalues = self::get_filter_values($identifier, $values);
            $expressions = $instance->to_url_expressions($values);

            if ($expressions === null) {
                foreach ($filtervalues as $key => $value) {
                    foreach (is_array($value) ? $value : [$value] as $item) {
                        $pairs[] = self::enc_key($key) . (is_array($value) ? '[]' : '') . '=' . base::url_encode((string) $item);
                    }
                }
                continue;
            }

            foreach ($expressions as [$operator, $value]) {
                $pairs[] = self::enc_key($aliases[$identifier] ?? $identifier) . $operator . $value;
            }
        }

        return implode('&', $pairs);
    }

    /**
     * Convert query string parameters into filter values for the report
     *
     * @param report_base $report
     * @param string $query
     * @return array|null Complete filter values, or null if the query doesn't contain any filter for this report
     */
    public static function from_query(report_base $report, string $query): ?array {
        $aliases = self::get_aliases($report);
        $identifiers = array_values($aliases);
        $instances = $report->get_filter_instances();

        $expressions = $raw = [];
        foreach (self::split_query($query) as [$key, $operator, $value]) {
            // Both the short name and the full "entity:name" are accepted.
            $identifier = $aliases[$key] ?? (in_array($key, $identifiers, true) ? $key : null);
            if ($identifier !== null) {
                $expressions[$identifier][] = [$operator, $value];
                continue;
            }

            // Raw form values for any filter.
            foreach ($identifiers as $identifier) {
                if ($operator === '=' && str_starts_with($key, "{$identifier}_")) {
                    if (str_ends_with($key, '[]')) {
                        $raw[$identifier][substr($key, 0, -2)][] = $value;
                    } else {
                        $raw[$identifier][$key] = $value;
                    }
                    break;
                }
            }
        }

        if (!$expressions && !$raw) {
            return null;
        }

        $values = [];
        foreach ($expressions as $identifier => $filterexpressions) {
            $decoded = $instances[$identifier]->from_url_expressions($filterexpressions);
            if ($decoded === null) {
                debugging("Unsupported URL operator or value for report filter '{$identifier}'", DEBUG_DEVELOPER);
                continue;
            }
            $values += $decoded;
        }

        foreach ($raw as $filtervalues) {
            $values = $filtervalues + $values;
        }

        return $values;
    }

    /**
     * Apply filters found in the given query string to the report, replacing the filter values currently stored for the user
     *
     * @param report_base $report
     * @param string $query
     * @return bool Whether any filters were found and applied
     */
    public static function apply_to_report(report_base $report, string $query): bool {
        $values = self::from_query($report, $query);
        if ($values === null) {
            return false;
        }

        return $report->set_filter_values($values);
    }

    /**
     * Apply sorting ("sort=-name,other") and pagination ("page=2", 1-based) found in the query string to a table
     *
     * @param flexible_table $table
     * @param string $query
     * @param string[] $sortaliases Table column aliases indexed by URL name, see {@see get_sort_aliases}
     */
    public static function apply_to_table(flexible_table $table, string $query, array $sortaliases): void {
        foreach (self::split_query($query) as [$key, $operator, $value]) {
            if ($operator !== '=') {
                continue;
            }

            if ($key === 'sort' && $value !== '') {
                $sortdata = [];
                foreach (explode(',', $value) as $item) {
                    $descending = str_starts_with($item, '-');
                    $sortby = $sortaliases[ltrim($item, '-')] ?? null;
                    if ($sortby !== null) {
                        $sortdata[] = ['sortby' => $sortby, 'sortorder' => $descending ? SORT_DESC : SORT_ASC];
                    }
                }
                $sortdata && $table->set_sortdata($sortdata);
            } else if ($key === 'page' && (int) $value > 0) {
                $table->set_page_number((int) $value);
            }
        }
    }

    /**
     * Whether the current request is a full page GET request, the only one that applies the page URL
     *
     * @return bool
     */
    private static function is_page_request(): bool {
        return !(defined('AJAX_SCRIPT') && AJAX_SCRIPT || defined('CLI_SCRIPT') && CLI_SCRIPT ||
            ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET');
    }

    /**
     * Apply filters present in the current page request URL to the report, this must happen before the report table is created
     *
     * @param report_base $report
     */
    public static function apply_request(report_base $report): void {
        if (self::is_page_request()) {
            self::apply_to_report($report, self::get_report_query($_SERVER['QUERY_STRING'] ?? '', self::get_report_id($report)));
        }
    }

    /**
     * Apply sorting and pagination present in the current page request URL to the report table
     *
     * @param report_base $report
     * @param flexible_table $table
     */
    public static function apply_request_to_table(report_base $report, flexible_table $table): void {
        if (self::is_page_request()) {
            self::apply_to_table(
                $table,
                self::get_report_query($_SERVER['QUERY_STRING'] ?? '', self::get_report_id($report)),
                self::get_sort_aliases($report),
            );
        }
    }

    /**
     * Get the id of the report
     *
     * @param report_base $report
     * @return int
     */
    private static function get_report_id(report_base $report): int {
        return (int) $report->get_report_persistent()->get('id');
    }

    /**
     * Get the part of the query string addressed to a report
     *
     * Pages with different reports prefix their parameters with "r{reportid}.", unprefixed parameters are for the first report
     * rendered. The same report shown several times (e.g. blocks) therefore shares the same state.
     *
     * @param string $query
     * @param int $reportid
     * @return string
     */
    public static function get_report_query(string $query, int $reportid): string {
        self::$primary ??= $reportid;
        $prefix = "r{$reportid}.";

        $pairs = [];
        foreach (explode('&', ltrim($query, '?')) as $pair) {
            if (str_starts_with($pair, $prefix)) {
                $pairs[] = substr($pair, strlen($prefix));
            } else if (self::$primary === $reportid && !preg_match('/^r\d+\./', $pair)) {
                $pairs[] = $pair;
            }
        }

        return implode('&', $pairs);
    }

    /**
     * Forget which report was rendered first on the page, for unit tests
     */
    public static function reset_primary(): void {
        self::$primary = null;
    }

    /**
     * Report element attributes used by the page JavaScript to keep the URL in sync with the filters
     *
     * @param report_base $report
     * @return array[] [['name' => ..., 'value' => ...]]
     */
    public static function get_attributes(report_base $report): array {
        $aliases = self::get_aliases($report);
        $keys = json_encode(['aliases' => array_keys($aliases), 'identifiers' => array_values($aliases)]);

        return [
            ['name' => 'data-report-url-keys', 'value' => $keys],
            ['name' => 'data-report-url-query', 'value' => self::to_query($report)],
            ['name' => 'data-report-url-sort', 'value' => json_encode(array_flip(self::get_sort_aliases($report)))],
        ];
    }

    /**
     * Split a raw query string into decoded [key, operator, value] triplets
     *
     * @param string $query
     * @return array[]
     */
    private static function split_query(string $query): array {
        $result = [];
        foreach (explode('&', ltrim($query, '?')) as $pair) {
            if (preg_match(self::PAIR, urldecode($pair), $matches)) {
                $result[] = [$matches[1], $matches[2], $matches[3]];
            }
        }

        return $result;
    }

    /**
     * Extract the values belonging to a filter
     *
     * @param string $identifier
     * @param array $values
     * @return array
     */
    private static function get_filter_values(string $identifier, array $values): array {
        return array_filter($values, static fn($key) => str_starts_with((string) $key, "{$identifier}_"), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Encode a key (keeping colons readable)
     *
     * @param string $key
     * @return string
     */
    private static function enc_key(string $key): string {
        return str_replace('%3A', ':', rawurlencode($key));
    }
}
