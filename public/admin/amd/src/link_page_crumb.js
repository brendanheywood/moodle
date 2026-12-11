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
 * Keep the last breadcrumb item on the admin index page in step with the selected tab.
 *
 * @module      core_admin/link_page_crumb
 * @copyright   2026 Catalyst IT
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    TABS: '[data-bs-toggle="tab"][href^="#link"]',
    LAST_CRUMB: '#page-navbar .breadcrumb .breadcrumb-item:last-child',
};

/**
 * Set the text of the last breadcrumb item.
 *
 * @param {String} text
 */
const setCrumb = (text) => {
    const crumb = document.querySelector(SELECTORS.LAST_CRUMB);
    const label = crumb?.querySelector('a, span') ?? crumb;
    if (label && text) {
        label.textContent = text;
    }
};

/**
 * Get the label of the tab trigger pointing at a hash.
 *
 * @param {String} hash The tab pane id, including the leading #.
 * @returns {String|undefined}
 */
const getTabText = (hash) => {
    const tab = [...document.querySelectorAll(SELECTORS.TABS)].find((el) => el.getAttribute('href') === hash);
    return tab?.dataset.text ?? tab?.textContent.trim();
};

/**
 * Initialise the breadcrumb updates.
 */
export const init = () => {
    // Bootstrap fires this on the tab trigger once a tab has been shown, however it was activated.
    document.addEventListener('shown.bs.tab', (e) => {
        if (e.target.matches(SELECTORS.TABS)) {
            setCrumb(e.target.dataset.text ?? e.target.textContent.trim());
        }
    });

    const apply = () => setCrumb(getTabText(window.location.hash));
    apply();
    window.addEventListener('hashchange', apply);
};
