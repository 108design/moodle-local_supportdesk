<?php
/**
 * This file is part of Moodle - https://moodle.org/
 *
 * Moodle is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Moodle is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Moodle. If not, see <https://www.gnu.org/licenses/>.
 *
 * File documentation for db/upgrade.php.
 *
 * @package   local_supportdesk
 * @copyright 2025 learn-ix support@learn-ix.com
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
// SPDX-License-Identifier: GPL-3.0-or-later
// Derived from learn-ix Academic Ticket System, copyright 2026 learn-ix.
// Modified 2026-10-03 by 108design: independent component, no ATS data migration.
defined('MOODLE_INTERNAL') || die();
function xmldb_local_supportdesk_upgrade($oldversion) {
    if ($oldversion < 2026100300) {
        update_capabilities('local_supportdesk');
        \local_supportdesk\local\installer::install_role();
        upgrade_plugin_savepoint(true, 2026100300, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100301) {
        // Runtime dialog asset correction; no database or role changes.
        upgrade_plugin_savepoint(true, 2026100301, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100302) {
        // Native title replaces an unsupported Bootstrap module; no data changes.
        upgrade_plugin_savepoint(true, 2026100302, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100303) {
        // Native Moodle UI and assets only; existing tickets/roles/configuration retained.
        upgrade_plugin_savepoint(true, 2026100303, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100304) {
        global $DB;
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_supportdesk_categories');
        $field = new xmldb_field('color', XMLDB_TYPE_CHAR, '7', null, XMLDB_NOTNULL, null, '#64748b', 'description');
        if (!$dbman->field_exists($table, $field)) { $dbman->add_field($table, $field); }
        // Live Viewing held only transient viewer information; the feature is retired.
        $presence = new xmldb_table('local_supportdesk_presence');
        if ($dbman->table_exists($presence)) { $dbman->drop_table($presence); }
        upgrade_plugin_savepoint(true, 2026100304, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100305) {
        global $DB;
        $table = new xmldb_table('local_supportdesk_members');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('categoryid', XMLDB_KEY_FOREIGN, ['categoryid'], 'local_supportdesk_categories', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('categoryuser', XMLDB_INDEX_UNIQUE, ['categoryid', 'userid']);
        if (!$DB->get_manager()->table_exists($table)) {$DB->get_manager()->create_table($table);}
        // No inferred team assignments and no automatic opt-in to visitor entry.
        if (get_config('local_supportdesk', 'visitoraccess') === false) {set_config('visitoraccess', 0, 'local_supportdesk');}
        upgrade_plugin_savepoint(true, 2026100305, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100306) {
        // Replace only the former fictitious default; retain deliberately configured addresses and blanks.
        if (get_config('local_supportdesk', 'support_email') === 'noreply@example.com') {
            unset_config('support_email', 'local_supportdesk');
        }
        upgrade_plugin_savepoint(true, 2026100306, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100501) {
        global $DB;
        $table = new xmldb_table('local_supportdesk_contacts');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('ticketid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_field('name', XMLDB_TYPE_CHAR, '120', null, XMLDB_NOTNULL);
        $table->add_field('email', XMLDB_TYPE_CHAR, '254', null, XMLDB_NOTNULL);
        $table->add_field('claimhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('ticketid', XMLDB_KEY_FOREIGN_UNIQUE, ['ticketid'], 'local_supportdesk_tickets', ['id']);
        if (!$DB->get_manager()->table_exists($table)) {$DB->get_manager()->create_table($table);}
        if (get_config('local_supportdesk', 'publiccreate') === false) {set_config('publiccreate', 0, 'local_supportdesk');}
        upgrade_plugin_savepoint(true, 2026100501, 'local', 'supportdesk');
    }
    if ($oldversion < 2026100505) {
        // Preserve existing opt-in while replacing competing switches with one explicit visitor mode.
        // An installation which enabled both keeps verified Magic Link access, never both routes.
        if (get_config('local_supportdesk', 'visitormode') === false) {
            set_config('visitormode', \local_supportdesk\local\visitor_mode::selected(), 'local_supportdesk');
        }
        upgrade_plugin_savepoint(true, 2026100505, 'local', 'supportdesk');
    }
    if ($oldversion < 2026120200) {
        global $DB;
        $table = new xmldb_table('local_supportdesk_categories');
        $field = new xmldb_field('loginrequired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0, 'color');
        if (!$DB->get_manager()->field_exists($table, $field)) {
            $DB->get_manager()->add_field($table, $field);
        }
        // Existing departments keep the site's visitor policy until explicitly restricted.
        upgrade_plugin_savepoint(true, 2026120200, 'local', 'supportdesk');
    }
    if ($oldversion < 2026120201) {
        global $DB;
        $table = new xmldb_table('local_supportdesk_categories');
        foreach (['intro', 'confirmation'] as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_TEXT, null, null, null);
            if (!$DB->get_manager()->field_exists($table, $field)) {
                $DB->get_manager()->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026120201, 'local', 'supportdesk');
    }
    if ($oldversion < 2026120202) {
        global $DB;
        $table = new xmldb_table('local_supportdesk_categories');
        $field = new xmldb_field('emailfullcontent', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);
        if (!$DB->get_manager()->field_exists($table, $field)) {$DB->get_manager()->add_field($table, $field);}
        upgrade_plugin_savepoint(true, 2026120202, 'local', 'supportdesk');
    }
    if ($oldversion < 2026121400) {
        global $DB;
        $table = new xmldb_table('local_supportdesk_replies');
        // A later account claim cannot tell us how an older reply was sent.
        $field = new xmldb_field('requesternotice', XMLDB_TYPE_CHAR, '16', null, null, null, null, 'created_at');
        if (!$DB->get_manager()->field_exists($table, $field)) {
            $DB->get_manager()->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121400, 'local', 'supportdesk');
    }
    return true;
}
