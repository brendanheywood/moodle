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
 * Mark a password compromised user
 *
 * @package    core
 * @subpackage cli
 * @author     Dustin Huynh <dustin@catalyst-au.net>
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2025 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/clilib.php');

$usage = <<<EOL
Marks (or clears) a user as compromised.

Usage:
  php admin/cli/mark_compromised.php --userid=ID [--clear] [--reason="..."]
  php admin/cli/mark_compromised.php --username=USERNAME [--clear] [--reason="..."]
  php admin/cli/mark_compromised.php --email=EMAIL [--clear] [--reason="..."]
  php admin/cli/mark_compromised.php --help

Options:
  --userid         Moodle user id
  --username       Username
  --email          Email address
  --clear          Clear the compromised flag (default is to set it)
  --reason         Optional reason/audit note

Examples:
  php admin/cli/mark_compromised.php --username=jdoe
  php admin/cli/mark_compromised.php --userid=123 --clear

EOL;

[$options, $unrecognized] = cli_get_params(
    [
        'help' => false,
        'userid' => null,
        'username' => null,
        'email' => null,
        'clear' => false,
        'reason'   => null,
    ],
    [
        'h' => 'help',
    ]
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized), 2);
}

if ($options['help']) {
    echo $usage;
    exit(0);
}
if (!$options['userid'] && !$options['username'] && !$options['email']) {
    echo $usage;
    exit(1);
}

// Resolve user.
if (!empty($options['userid'])) {
    $conditions = ['id' => (int) $options['userid']];
} else if (!empty($options['username'])) {
    $conditions = ['username' => $options['username']];
} else {
    $conditions = ['email' => $options['email']];
}
$matches = $DB->get_records('user', $conditions + ['deleted' => 0], 'id', 'id, username, email, auth, mnethostid');
if (!$matches) {
    cli_error(get_string('usernotfound', 'user'));
}
if (count($matches) > 1) {
    $lines = array_map(
        fn($match) => "  --userid={$match->id}  username={$match->username}  email={$match->email}  auth={$match->auth}",
        $matches,
    );
    cli_error("More than one user matches. Run again with one of these ids:\n" . implode("\n", $lines));
}
$user = $DB->get_record('user', ['id' => reset($matches)->id], '*', MUST_EXIST);
$flag = empty($options['clear']);
$reason = $options['reason'] ?? get_string("eventusercompromisereasonfromcli");
\core\di::get(\core\authentication\password::class)->mark_compromised($user, $flag, $reason);
echo "OK: user={$user->username} (id={$user->id}) is_compromised=" . (int) $flag . PHP_EOL;
echo "Reason: {$reason}" . PHP_EOL;
exit(0);
