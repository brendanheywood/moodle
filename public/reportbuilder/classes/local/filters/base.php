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

use MoodleQuickForm;
use core_reportbuilder\local\report\filter;
use core_reportbuilder\local\models\filter as filter_model;

/**
 * Base class for all report filters
 *
 * Filters provide a form for collecting user input, and then return appropriate SQL fragments based on these values
 *
 * @package     core_reportbuilder
 * @copyright   2021 Paul Holden <paulh@moodle.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {

    /** @var filter $filter */
    protected $filter;

    /** @var string $name */
    protected $name;

    /**
     * Do not allow the constructor to be called directly or overridden
     *
     * @param filter $filter
     */
    private function __construct(filter $filter) {
        $this->filter = $filter;
        $this->name = $filter->get_unique_identifier();
    }

    /**
     * Creates an instance of a filter type, based on supplied report filter instance
     *
     * The report filter instance is used by reports/entities to define what should be filtered against, e.g. a SQL fragment
     *
     * @param filter $filter The report filter instance
     * @return static
     */
    final public static function create(filter $filter): self {
        $filterclass = $filter->get_filter_class();

        return new $filterclass($filter);
    }

    /**
     * Returns the filter header
     *
     * @return string
     */
    final public function get_header(): string {
        return $this->filter->get_header();
    }

    /**
     * Returns the filter's entity name
     *
     * @return string
     */
    final public function get_entity_name(): string {
        return $this->filter->get_entity_name();
    }

    /**
     * Returns the filter persistent
     *
     * Note that filters for system reports don't store a persistent and will return null.
     *
     * @return filter_model|null
     */
    final public function get_filter_persistent(): ?filter_model {
        return $this->filter->get_persistent();
    }

    /**
     * Adds filter-specific form elements
     *
     * @param MoodleQuickForm $mform
     */
    abstract public function setup_form(MoodleQuickForm $mform): void;

    /**
     * Returns the filter clauses to be used with SQL where
     *
     * Ideally the field SQL should be included only once in the returned expression, however if that is unavoidable then
     * use the {@see filter::get_field_sql_and_params} helper to ensure uniqueness of any parameters included within
     *
     * @param array $values
     * @return array [$sql, [...$params]]
     */
    abstract public function get_sql_filter(array $values): array;

    /**
     * Given an array of current filter values for the report, determine whether the filter would apply to the report (i.e. user
     * has configured it from it's initial "Any value" state). A filter would typically be considered applied if it returns SQL
     * filter clauses, but child classes may override this method if they use different logic
     *
     * @param array $values
     * @return bool
     */
    public function applies_to_values(array $values): bool {
        [$filtersql] = $this->get_sql_filter($values);

        return $filtersql !== '';
    }

    /**
     * Return sample filter values, that when applied to a report would activate the filter - that is, cause the filter to return
     * SQL snippet. Should be overridden in child classes, to ensure compatibility with stress tests of reports
     *
     * @return array
     */
    public function get_sample_values(): array {
        return [];
    }

    /**
     * Symbols used in report URLs for the operators of this filter that are followed by a value, mapped to the filter operator
     *
     * Symbols should be short, obvious and familiar where possible, such as =, !=, <, <=, >, >=, and ~= (contains), ^=
     * (starts with) and $= (ends with) borrowed from CSS attribute selectors. They are not required to follow any existing
     * syntax, a filter with an unusual operator may define its own. Operators should also avoid characters that need URL
     * encoding (such as &, +, #, % and spaces), so that URLs remain human readable. Symbols must be unique, with exactly one
     * symbol per operator.
     *
     * Filters not listing any operators are written to URLs as raw form values, unless they override
     * {@see to_url_expressions} and {@see from_url_expressions}
     *
     * @return int[] [symbol => operator]
     */
    public function url_operators(): array {
        return [];
    }

    /**
     * Symbols used in report URLs for the operators of this filter that don't have a value (e.g. "is empty"), mapped to the
     * filter operator. These are written with an empty value, like "name=" and "name!="
     *
     * @return int[] [symbol => operator]
     */
    public function url_empty_operators(): array {
        return [];
    }

    /**
     * Encode the value of the filter for a URL, for operators listed in {@see url_operators}
     *
     * @param array $values All filter values of the report
     * @return string|null Encoded value, or null if the values have no friendly representation
     */
    protected function to_url_value(array $values): ?string {
        return null;
    }

    /**
     * Decode a (URL decoded) value for operators listed in {@see url_operators}
     *
     * @param string $value
     * @return array|null Filter values keyed by name suffix (e.g. 'value'), or null if the value is invalid
     */
    protected function from_url_value(string $value): ?array {
        return null;
    }

    /**
     * Convert the filter values into URL expressions, for human readable bookmarkable report URLs
     *
     * @param array $values All filter values of the report
     * @return array[]|null List of [symbol, encoded value], or null if the values have no friendly representation
     */
    public function to_url_expressions(array $values): ?array {
        if ($this->url_operators() === [] && $this->url_empty_operators() === []) {
            debugging(
                static::class . ' does not implement URL expressions, raw form values will be used in report URLs',
                DEBUG_DEVELOPER,
            );
            return null;
        }

        $operator = (int) ($values["{$this->name}_operator"] ?? 0);

        $symbol = array_search($operator, $this->url_empty_operators(), true);
        if ($symbol !== false) {
            return [[$symbol, '']];
        }

        $symbol = array_search($operator, $this->url_operators(), true);
        $value = $symbol !== false ? $this->to_url_value($values) : null;

        return $value !== null ? [[$symbol, $value]] : null;
    }

    /**
     * Convert URL expressions (with decoded values) into filter values, the reverse of {@see to_url_expressions}
     *
     * @param array[] $expressions List of [symbol, value]
     * @return array|null Filter values, or null if the expressions are not supported
     */
    public function from_url_expressions(array $expressions): ?array {
        if (count($expressions) !== 1) {
            return null;
        }
        [$symbol, $value] = $expressions[0];

        if ($value === '') {
            $operator = $this->url_empty_operators()[$symbol] ?? null;
            $extra = [];
        } else {
            $operator = $this->url_operators()[$symbol] ?? null;
            $extra = $operator !== null ? $this->from_url_value($value) : null;
        }

        return $operator !== null && $extra !== null ? $this->url_values($operator, $extra) : null;
    }

    /**
     * Filter values containing the given operator, namespaced by the filter name
     *
     * @param int $operator
     * @param array $extra Other values, keyed by suffix (e.g. 'value')
     * @return array
     */
    protected function url_values(int $operator, array $extra = []): array {
        $values = ["{$this->name}_operator" => $operator];
        foreach ($extra as $suffix => $value) {
            $values["{$this->name}_{$suffix}"] = $value;
        }

        return $values;
    }

    /**
     * Convert a filter holding a list of values under a single key (and no operator) into URL expressions
     *
     * For use by filters that select a list of items, as the implementation of {@see to_url_expressions}
     *
     * @param string $key Name of the filter value holding the list
     * @param array $values All filter values of the report
     * @return array[]|null
     */
    protected function to_url_list_expressions(string $key, array $values): ?array {
        return !empty($values[$key]) ? [['=', self::url_encode_list((array) $values[$key])]] : null;
    }

    /**
     * Convert URL expressions into a filter holding a list of values under a single key, the reverse of
     * {@see to_url_list_expressions}
     *
     * @param string $key Name of the filter value holding the list
     * @param array[] $expressions
     * @return array|null
     */
    protected function from_url_list_expressions(string $key, array $expressions): ?array {
        if (count($expressions) !== 1 || $expressions[0][0] !== '=' || $expressions[0][1] === '') {
            return null;
        }

        return [$key => self::url_decode_list($expressions[0][1])];
    }

    /**
     * Encode a single value for a URL, using "+" for spaces as it reads better than "%20"
     *
     * @param string $value
     * @return string
     */
    public static function url_encode(string $value): string {
        return str_replace('%20', '+', rawurlencode($value));
    }

    /**
     * Encode a list of items for a URL
     *
     * @param array $items
     * @return string
     */
    protected static function url_encode_list(array $items): string {
        return implode(',', array_map(static fn($item) => self::url_encode((string) $item), $items));
    }

    /**
     * Decode a comma separated list from a URL
     *
     * @param string $value
     * @return string[]
     */
    protected static function url_decode_list(string $value): array {
        return array_values(array_filter(explode(',', $value), static fn($item) => $item !== ''));
    }

    /**
     * Format a total as value and unit suffix, using the largest unit that divides it evenly
     *
     * @param float|int $total
     * @param int[] $units Suffixes mapped to size, largest first (the last is the fallback)
     * @return string
     */
    protected static function url_encode_units(float|int $total, array $units): string {
        foreach ($units as $suffix => $size) {
            if ($total > 0 && fmod((float) $total, (float) $size) == 0) {
                return ((string) ($total / $size)) . $suffix;
            }
        }

        return $total . array_key_last($units);
    }

    /**
     * Parse a value and unit suffix, as produced by {@see url_encode_units}
     *
     * @param string $value
     * @param int[] $units Suffixes mapped to size
     * @return array|null [number, size of the unit]
     */
    protected static function url_decode_units(string $value, array $units): ?array {
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*([a-z]*)$/i', $value, $matches)) {
            return null;
        }
        $size = $units[strtolower($matches[2]) ?: array_key_last($units)] ?? null;

        return $size === null ? null : [$matches[1], $size];
    }
}
