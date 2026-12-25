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

/**
 * Displays IP address on map.
 *
 * This script is compatible with IPv4 and IPv6.
 *
 * @package    core_iplookup
 * @copyright  2008 Petr Skoda (http://skodak.org)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../config.php');

require_login(0, false);
if (isguestuser()) {
    // Guest users cannot perform lookups.
    throw new require_login_exception('Guests are not allowed here.');
}

$ip = optional_param('ip', getremoteaddr(), PARAM_RAW);
$user = optional_param('user', 0, PARAM_INT);
$width = optional_param('width', 0, PARAM_INT);
$height = optional_param('height', 0, PARAM_INT);
$ispopup = optional_param('popup', 0, PARAM_INT);

$urlparams = [];
if (!empty($ip)) {
    $urlparams['ip'] = $ip;
}
if (!empty($user)) {
    $urlparams['user'] = $user;
}

// Params width and height are set, we assume to have a popup.
if ($width > 0 && $height > 0) {
    $urlparams['width'] = $width;
    $urlparams['height'] = $height;
    $ispopup = 1;
} else if ($ispopup === 1) {  // Param popup was set, then we know that we want a popup.
    $urlparams['popup'] = 1;
}
// Set the page layout accordingly.
if ($ispopup) {
    $PAGE->set_pagelayout('popup');
} else {
    $PAGE->set_pagelayout('standard');
}

$PAGE->set_url('/iplookup/index.php', $urlparams);

if (!\core\ip_utils::is_ip_address($ip)) {
    throw new \moodle_exception('invalidipformat', 'error');
}

$location = \core\iplookup\lookup::find($ip);

$title = $ip;
$PAGE->set_context(context_system::instance());
if ($user) {
    $user = $DB->get_record('user', ['id' => $user, 'deleted' => 0]);
    // Better not show full names to everybody.
    if ($user && has_capability('moodle/user:viewdetails', context_user::instance($user->id))) {
        $title .= ' - ' . fullname($user);
    }
}
foreach ([$location->city, $location->country] as $component) {
    if (!empty(trim($component))) {
        $title .= ' - ' . $component;
    }
}
$PAGE->set_title(get_string('iplookup', 'admin') . ': ' . $title);
$PAGE->set_heading($title);
echo $OUTPUT->header();

if ($location->has_error()) {
    echo $OUTPUT->notification($location->error);
}

$showmap = $location->has_coordinates();
$map = '';

// The map dimension is here as big as the popup/page is, so max width and at least 400px height.
if ($ispopup) {
    $mapdim = 'width: ' . (($width > 0) ? $width . 'px' : '100%')
        . '; height: ' . (($height > 0) ? $height . 'px; ' : '100%; min-height: 400px;');
} else {
    $mapdim = 'width: 100%; height: 100%; min-height: 400px';
}

// Without coordinates there is nothing to show on a map.
if ($showmap && empty($CFG->googlemapkey3)) {
    // If no Google API key is set then we use OpenStreetMap.
    // Have a fixed zoom factor to calculate corners of the map.
    $fkt = 10;
    $bboxl = $location->longitude - $fkt;
    $bboxr = $location->longitude + $fkt;
    $bboxb = $location->latitude - $fkt;
    $bboxt = $location->latitude + $fkt;

    $url = (new moodle_url('https://www.openstreetmap.org/export/embed.html', [
        'bbox' => "$bboxl,$bboxb,$bboxr,$bboxt",
        'layer' => "mapnik",
        'marker' => "{$location->latitude},{$location->longitude}",
    ]))->out();
    $map = "<div id='map' style='$mapdim'><object data='$url' style='$mapdim'></object></div>";
} else if ($showmap) {
    // Google API key is set, then use Google Maps.
    $PAGE->requires->js(new moodle_url(
        'https://maps.googleapis.com/maps/api/js',
        [
            'key' => $CFG->googlemapkey3,
            'sensor' => 'false',
        ]
    ));
    $module = ['name' => 'core_iplookup', 'fullpath' => '/iplookup/module.js'];
    $PAGE->requires->js_init_call('M.core_iplookup.init3', [$location->latitude, $location->longitude, $ip], true, $module);
    $map = "<div id='map' style='$mapdim'></div>";
}

echo $OUTPUT->render_from_template('core/iplookup', [
    'ip' => $ip,
    'info' => $location->export_for_template(),
    'showmap' => $showmap,
    'map' => $map,
]);

echo $OUTPUT->footer();
