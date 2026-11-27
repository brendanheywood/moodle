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

namespace core\hook;

/**
 * Dispatched immediately before a table, field, key or index is created, added, altered, renamed or dropped.
 *
 * It is dispatched before any database level dependency checks (except during the initial site install).
 * Only changes made through \database_manager are reported.
 *
 * @package    core
 * @author     Brendan Heywood <brendan@catalyst-au.net>
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\tags('upgrade', 'database')]
#[\core\attribute\label('Dispatched before an upgrade creates, adds, alters, renames or drops a table, field, key or index.')]
final class before_schema_change {
    /** @var string A table is being created, including when a plugin is installed. */
    public const OPERATION_CREATE_TABLE = 'create_table';
    /** @var string A field is being added to an existing table. */
    public const OPERATION_ADD_FIELD = 'add_field';
    /** @var string A field type, precision, nullability or default is being changed. */
    public const OPERATION_CHANGE_FIELD = 'change_field';
    /** @var string A field is being renamed. */
    public const OPERATION_RENAME_FIELD = 'rename_field';
    /** @var string A field is being dropped. */
    public const OPERATION_DROP_FIELD = 'drop_field';
    /** @var string A table is being renamed. */
    public const OPERATION_RENAME_TABLE = 'rename_table';
    /** @var string A table is being dropped. */
    public const OPERATION_DROP_TABLE = 'drop_table';
    /** @var string A key is being added. */
    public const OPERATION_ADD_KEY = 'add_key';
    /** @var string A key is being renamed. */
    public const OPERATION_RENAME_KEY = 'rename_key';
    /** @var string A key is being dropped. */
    public const OPERATION_DROP_KEY = 'drop_key';
    /** @var string An index is being added. */
    public const OPERATION_ADD_INDEX = 'add_index';
    /** @var string An index is being renamed. */
    public const OPERATION_RENAME_INDEX = 'rename_index';
    /** @var string An index is being dropped. */
    public const OPERATION_DROP_INDEX = 'drop_index';

    /**
     * Create the hook.
     *
     * @param string $operation One of the OPERATION_* constants.
     * @param string $table Unprefixed table name.
     * @param string|null $field Field name, for field operations.
     * @param \xmldb_field|null $fielddefinition Target field definition, for field operations.
     * @param string|null $newname New table, field, key or index name, for rename operations.
     * @param string|null $key Key name, for key operations.
     * @param string|null $index Index name, for index operations.
     */
    public function __construct(
        /** @var string The operation about to be performed. */
        public readonly string $operation,
        /** @var string Unprefixed table name. */
        public readonly string $table,
        /** @var string|null Field name, for field operations. */
        public readonly ?string $field = null,
        /** @var \xmldb_field|null Target field definition, for field operations. */
        public readonly ?\xmldb_field $fielddefinition = null,
        /** @var string|null New table, field, key or index name, for rename operations. */
        public readonly ?string $newname = null,
        /** @var string|null Key name, for key operations. */
        public readonly ?string $key = null,
        /** @var string|null Index name, for index operations. */
        public readonly ?string $index = null,
    ) {
    }
}
