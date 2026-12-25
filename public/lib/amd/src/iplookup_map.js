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
 * Shows the location of an IP address on a Google Map.
 *
 * The Google Maps API script must already be loaded on the page.
 *
 * @module     core/iplookup_map
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @copyright  2008 Petr Skoda (http://skodak.org)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Draw a map with a marker at the given location.
 *
 * @param {Number} latitude
 * @param {Number} longitude
 * @param {String} ip The IP address, used as the marker title
 */
export const init = (latitude, longitude, ip) => {
    const google = window.google;
    const position = new google.maps.LatLng(latitude, longitude);

    const map = new google.maps.Map(document.getElementById('map'), {
        center: position,
        zoom: 6,
        mapTypeId: google.maps.MapTypeId.ROADMAP,
    });

    new google.maps.Marker({
        position: position,
        map: map,
        title: ip,
    });
};
