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
 * Landing page for a user whose password was found to be compromised at login.
 *
 * The user has already correctly identified themselves by supplying their password at login,
 * so unlike the general forgot-password form, this page skips straight to sending the reset
 * email, using the single-use token set in the session by {@see authenticate_user_login()}.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../config.php');
require_once($CFG->dirroot . '/login/lib.php');

$systemcontext = context_system::instance();
$PAGE->set_url('/login/compromised_password.php');
$PAGE->set_context($systemcontext);
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('usercompromisedpassword', 'user'));
$PAGE->set_heading($COURSE->fullname);

// Single-use token set by authenticate_user_login(), consumed immediately to prevent a bookmarked
// or repeated request from re-sending the reset email.
$userid = $SESSION->passwordcompromiseduserid ?? null;
$reason = $SESSION->passwordcompromisedreason ?? '';
unset($SESSION->passwordcompromiseduserid);
unset($SESSION->passwordcompromisedreason);

if (empty($userid)) {
    // Direct access without having just failed a login due to a compromised password.
    redirect(get_login_url());
}

$user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
if (!$user) {
    redirect(get_login_url());
}

// Reuse the normal forgot-password flow to actually send the reset email; the user has already
// proven who they are, so there is no need to make them type their username or email in again.
// The returned notice text is ignored: it is written for the anonymous "forgot password" form and
// is either ambiguous (with $CFG->protectusernames on) or re-asks for details we already have.
core_login_process_password_reset($user->username, '');

echo $OUTPUT->header();
echo $OUTPUT->notification(
    get_string('passwordcompromisedresetnotice', '', $reason),
    \core\output\notification::NOTIFY_ERROR,
    false
);
notice(get_string('passwordcompromisedresetemailsent'), get_login_url());
