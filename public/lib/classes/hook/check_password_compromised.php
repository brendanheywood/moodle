<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace core\hook;

/**
 * Class check_password_compromised
 *
 * Callbacks receive the plaintext password, so they must never log it or send it to another service. A lookup
 * against an external service should send only what it needs, such as a short prefix of the password's hash.
 *
 * @package    core
 * @author     Dustin Huynh <dustinhuynh@catalyst-au.net>
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2025 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\tags('core')]
#[\core\attribute\label('Validate if a password has been compromised')]
class check_password_compromised {
    /** @var string[] List of errors. */
    private array $errors = [];

    /**
     * Constructor for the hook.
     *
     * @param string $password The password to validate.
     * @param ?\stdClass $user The user the password belongs to, if known.
     */
    public function __construct(
        /** @var string The password to validate */
        public readonly string $password,
        /** @var ?\stdClass The user the password belongs to, if known */
        public readonly ?\stdClass $user = null,
    ) {
    }

    /**
     * Add an error message.
     *
     * Callbacks that depend on an external service should fail open: do not add an error if the service is unavailable.
     * The message is displayed to the user as HTML, so it must already be safe to output.
     *
     * @param string $error The error message.
     */
    public function add_error(string $error): void {
        $error = trim($error);
        if ($error !== '') {
            $this->errors[] = $error;
        }
    }

    /**
     * Get the error messages combined into one string.
     *
     * @return string An empty string if the password is not compromised.
     */
    public function get_error(): string {
        return implode(' ', $this->errors);
    }
}
