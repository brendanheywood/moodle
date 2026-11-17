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

/**
 * Keep the page URL in sync with report filters, sorting and pagination, so that they can be bookmarked and shared
 *
 * Filters are written in the URL by the server (see \core_reportbuilder\local\helpers\filter_url), sorting and pagination
 * are derived here from the table state. The same report added several times to a page (e.g. blocks) shares its state. When
 * a page has different reports, the parameters of each are prefixed with "r{reportid}.".
 *
 * @module      core_reportbuilder/local/urlstate
 * @copyright   2025 Catalyst IT
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import * as reportSelectors from 'core_reportbuilder/local/selectors';
import {resetFilters} from 'core_reportbuilder/local/repository/filters';
import Events from 'core_table/local/dynamic/events';
import * as tableSelectors from 'core_table/local/dynamic/selectors';

const SORT_DESC = 3;
const TABLE_KEYS = ['sort', 'page', 'tsort', 'tdir'];

let initialized = false;

// Sorting of each table (by report element) when the page was loaded, or null if the URL specified one.
const defaultSorts = new Map();

/**
 * Get the managed report elements on the page, one per distinct report (the same report added several times is kept in sync)
 *
 * @returns {Element[]}
 */
const getReportElements = () => {
    const reports = [...document.querySelectorAll(reportSelectors.regions.report)]
        .filter(report => report.dataset.reportUrlKeys);

    return reports.filter((report, index) =>
        reports.findIndex(other => other.dataset.reportId === report.dataset.reportId) === index);
};

/**
 * Get the prefix of the URL parameters of a report, which is only needed when the page contains different reports
 *
 * @param {Element} reportElement
 * @returns {String}
 */
const getPrefix = reportElement => getReportElements().length > 1 ? `r${reportElement.dataset.reportId}.` : '';

/**
 * Get the name of a raw query string pair without the given prefix, or null if the pair doesn't have it
 *
 * @param {String} pair
 * @param {String} prefix
 * @returns {String|null}
 */
const getOwnKey = (pair, prefix) => {
    const key = getPairKey(pair);
    return key.startsWith(prefix) ? key.slice(prefix.length) : null;
};

/**
 * Get the (decoded) parameter name of a raw query string pair
 *
 * @param {String} pair
 * @returns {String}
 */
const getPairKey = pair => {
    let decoded = pair;
    try {
        decoded = decodeURIComponent(pair.replace(/\+/g, ' '));
    } catch (e) {
        // Malformed encoding, use as is.
    }

    return (decoded.match(/^[^=!~^$*<>]*/)[0]).replace(/\[]$/, '');
};

/**
 * Whether the given parameter name is one controlled by the report
 *
 * @param {String} key
 * @param {Object} keys
 * @returns {Boolean}
 */
const isFilterKey = (key, keys) => keys.aliases.includes(key) ||
    keys.identifiers.some(identifier => key.startsWith(`${identifier}_`));

/**
 * Get the raw pairs of the current URL query string
 *
 * @returns {String[]}
 */
const getPairs = () => window.location.search.replace(/^\?/, '').split('&').filter(pair => pair !== '');

/**
 * Serialise table sorting for the URL, using the friendly column names provided by the server
 *
 * @param {Element} reportElement
 * @param {Element} tableRoot
 * @returns {String}
 */
const getSortValue = (reportElement, tableRoot) => {
    const names = JSON.parse(reportElement.dataset.reportUrlSort || '{}');
    return JSON.parse(tableRoot.dataset.tableSortData || '[]')
        .filter(({sortby}) => names[sortby] !== undefined)
        .map(({sortby, sortorder}) => `${sortorder === SORT_DESC ? '-' : ''}${names[sortby]}`)
        .join(',');
};

/**
 * Update the URL to match the current report state
 *
 * @param {Element} reportElement
 * @param {Boolean} replace Replace current history entry rather than adding a new one
 */
const updateUrl = (reportElement, replace) => {
    const keys = JSON.parse(reportElement.dataset.reportUrlKeys);
    const tableRoot = reportElement.querySelector(tableSelectors.main.region);

    const prefix = getPrefix(reportElement);

    const pairs = getPairs().filter(pair => {
        const key = getOwnKey(pair, prefix);
        return key === null || !TABLE_KEYS.includes(key) && !isFilterKey(key, keys);
    });

    (reportElement.dataset.reportUrlQuery || '').split('&').filter(pair => pair !== '')
        .forEach(pair => pairs.push(`${prefix}${pair}`));

    if (tableRoot) {
        const sort = getSortValue(reportElement, tableRoot);
        if (sort !== '' && sort !== defaultSorts.get(reportElement)) {
            pairs.push(`${prefix}sort=${sort.split(',').map(encodeURIComponent).join(',')}`);
        }

        const page = parseInt(tableRoot.dataset.tablePageNumber, 10);
        if (page > 1) {
            pairs.push(`${prefix}page=${page}`);
        }
    }

    const search = pairs.length ? `?${pairs.join('&')}` : '';
    const url = `${window.location.pathname}${search}${window.location.hash}`;

    if (url === `${window.location.pathname}${window.location.search}${window.location.hash}`) {
        return;
    }

    if (replace) {
        window.history.replaceState(window.history.state, '', url);
    } else {
        window.history.pushState(window.history.state, '', url);
    }
};

/**
 * Set the filters (as serialised by the server) of the report, the URL is updated once the table has reloaded
 *
 * @param {Element} reportElement
 * @param {String} query
 */
export const setFilterQuery = (reportElement, query) => {
    reportElement.dataset.reportUrlQuery = query;
};

/**
 * Initialise URL handling, can safely be called multiple times
 */
export const init = () => {
    if (initialized) {
        return;
    }

    const reportElements = getReportElements();
    if (reportElements.length === 0) {
        return;
    }
    initialized = true;

    reportElements.forEach(reportElement => {
        const tableRoot = reportElement.querySelector(tableSelectors.main.region);
        const prefix = getPrefix(reportElement);
        const hasSortParam = getPairs().some(pair => ['sort', 'tsort'].includes(getOwnKey(pair, prefix)));
        defaultSorts.set(reportElement, tableRoot && !hasSortParam ? getSortValue(reportElement, tableRoot) : null);

        // Show the filters that the server applied from the user preferences, in the URL.
        updateUrl(reportElement, true);
    });

    // Table sorting and pagination changes.
    document.addEventListener(Events.tableContentRefreshed, event => {
        const element = event.target.closest(reportSelectors.regions.report);
        const reportElement = reportElements.find(report => report.dataset.reportId === element?.dataset.reportId);
        if (reportElement) {
            // Use the report that changed, so the others showing the same report share its state.
            updateUrl(element, false);
        }
    });

    // History navigation, the server applies the URL state when loading the page.
    window.addEventListener('popstate', () => {
        // No filters in the URL means no filters were applied, but those stored for the user would be loaded instead.
        const resets = reportElements.filter(reportElement => {
            const prefix = getPrefix(reportElement);
            const keys = JSON.parse(reportElement.dataset.reportUrlKeys);
            return !getPairs().some(pair => {
                const key = getOwnKey(pair, prefix);
                return key !== null && isFilterKey(key, keys);
            });
        }).map(({dataset: {reportId, reportParameters}}) => resetFilters(reportId, reportParameters));

        Promise.all(resets).then(() => window.location.reload()).catch(Notification.exception);
    });
};
