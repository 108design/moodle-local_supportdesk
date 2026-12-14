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
 * File documentation for classes/privacy/provider.php.
 *
 * @package   local_supportdesk
 * @copyright 2025 learn-ix support@learn-ix.com
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
// SPDX-License-Identifier: GPL-3.0-or-later
// Derived from learn-ix Academic Ticket System, copyright 2026 learn-ix.
// Modified 2026-10-03 by 108design: actual schema, files, bulk requests and erasure.
namespace local_supportdesk\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
defined('MOODLE_INTERNAL') || die();

class provider implements \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider, \core_privacy\local\request\core_userlist_provider {
    private const USERFIELDS = [
        'tickets' => ['userid', 'created_by', 'assigned_to'], 'replies' => ['userid'],
        'comments' => ['userid'], 'logs' => ['userid'], 'feedback' => ['userid'],
        'categories' => ['created_by'], 'members' => ['userid'], 'contacts' => ['userid'],
    ];
    public static function get_metadata(collection $collection): collection {
        $fields = [
            'tickets' => ['userid', 'created_by', 'assigned_to', 'title', 'description', 'ip_address', 'created_at', 'updated_at'],
            'replies' => ['userid', 'ticket_id', 'message', 'created_at', 'requesternotice'],
            'comments' => ['userid', 'ticketid', 'content', 'created_at'],
            'logs' => ['userid', 'ticketid', 'actionname', 'oldvalue', 'newvalue', 'timemodified'],
            'feedback' => ['userid', 'ticketid', 'rating', 'comment', 'created_at'],
            'categories' => ['created_by', 'title', 'description', 'intro', 'confirmation', 'emailfullcontent', 'ip_address', 'created_at'],
            'members' => ['userid', 'categoryid'],
            'contacts' => ['userid', 'ticketid', 'name', 'email', 'timecreated'],
        ];
        foreach ($fields as $table => $names) {
            $collection->add_database_table('local_supportdesk_' . $table,
                array_fill_keys($names, 'privacy:metadata:field'), 'privacy:metadata:' . $table);
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:messages');
        $collection->add_external_location_link('support_mailbox', array_fill_keys(
            ['ticketid', 'title', 'category', 'url'], 'privacy:metadata:field'), 'privacy:metadata:fallback_email');
        $collection->add_external_location_link('department_email', array_fill_keys(
            ['ticketid', 'title', 'description', 'reply', 'name', 'email', 'attachments'], 'privacy:metadata:field'),
            'privacy:metadata:department_email');
        $collection->add_external_location_link('cloudflare_turnstile',
            ['verificationtoken' => 'privacy:metadata:turnstile', 'hostname' => 'privacy:metadata:turnstile'],
            'privacy:metadata:turnstile');
        return $collection;
    }
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        foreach (self::USERFIELDS as $table => $fields) {
            foreach ($fields as $field) {
                if ($DB->record_exists('local_supportdesk_' . $table, [$field => $userid])) {
                    $list->add_system_context();
                    return $list;
                }
            }
        }
        return $list;
    }
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {return;}
        foreach (self::USERFIELDS as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql($field, "SELECT $field FROM {local_supportdesk_$table} WHERE $field > 0", []);
            }
        }
    }
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $context = \context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {return;}
        $userid = (int)$contextlist->get_user()->id;
        $export = writer::with_context($context);
        foreach (self::USERFIELDS as $table => $fields) {
            $params = []; $clauses = [];
            foreach ($fields as $i => $field) {
                $params['u' . $i] = $userid;
                $clauses[] = "$field = :u$i";
            }
            $records = $DB->get_records_select('local_supportdesk_' . $table, implode(' OR ', $clauses), $params);
            foreach ($records as $record) {
                $path = [get_string('pluginname', 'local_supportdesk'), $table, (string)$record->id];
                $export->export_data($path, $record);
                if ($table === 'tickets' && (int)$record->userid === $userid) {
                    $export->export_area_files($path, 'local_supportdesk', 'attachment', $record->id);
                } else if ($table === 'replies') {
                    $export->export_area_files($path, 'local_supportdesk', 'reply_attachment', $record->id);
                }
            }
        }
    }
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_SYSTEM) {return;}
        get_file_storage()->delete_area_files($context->id, 'local_supportdesk');
        foreach (self::USERFIELDS as $table => $fields) {$DB->delete_records('local_supportdesk_' . $table);}
    }
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (in_array(\context_system::instance()->id, $contextlist->get_contextids())) {
            self::erase_user((int)$contextlist->get_user()->id);
        }
    }
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel === CONTEXT_SYSTEM) {
            foreach ($userlist->get_userids() as $userid) {self::erase_user((int)$userid);}
        }
    }
    /** Erase this user's content, retain other participants' independent records. */
    private static function erase_user(int $userid): void {
        global $DB;
        $DB->delete_records('local_supportdesk_members', ['userid' => $userid]);
        $DB->delete_records('local_supportdesk_contacts', ['userid' => $userid]);
        $context = \context_system::instance(); $fs = get_file_storage();
        foreach ($DB->get_records('local_supportdesk_tickets', ['userid' => $userid]) as $ticket) {
            $fs->delete_area_files($context->id, 'local_supportdesk', 'attachment', $ticket->id);
            $fs->delete_area_files($context->id, 'local_supportdesk', 'mail_attachment', $ticket->id);
            $DB->update_record('local_supportdesk_tickets', (object)[
                'id' => $ticket->id, 'userid' => 0, 'title' => get_string('erasedticket', 'local_supportdesk'),
                'description' => '', 'ip_address' => '', 'attachment' => null,
            ]);
            $DB->delete_records('local_supportdesk_logs', ['ticketid' => $ticket->id]);
        }
        foreach ($DB->get_records('local_supportdesk_replies', ['userid' => $userid]) as $reply) {
            $fs->delete_area_files($context->id, 'local_supportdesk', 'reply_attachment', $reply->id);
            $fs->delete_area_files($context->id, 'local_supportdesk', 'mail_attachment', $reply->ticket_id);
        }
        foreach (['replies', 'comments', 'feedback', 'logs'] as $table) {
            $DB->delete_records('local_supportdesk_' . $table, ['userid' => $userid]);
        }
        foreach (['created_by', 'assigned_to'] as $field) {
            $DB->set_field('local_supportdesk_tickets', $field, 0, [$field => $userid]);
        }
        foreach ($DB->get_records('local_supportdesk_categories', ['created_by' => $userid]) as $category) {
            $DB->update_record('local_supportdesk_categories', (object)[
                'id' => $category->id, 'created_by' => 0, 'ip_address' => null,
            ]);
        }
    }
}
