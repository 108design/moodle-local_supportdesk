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
 * File documentation for classes/local/ticket_editor.php.
 *
 * @package   local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
// SPDX-License-Identifier: GPL-3.0-or-later
// Copyright 2026 Andreas Giesen, 108design.

namespace local_supportdesk\local;

defined('MOODLE_INTERNAL') || die();

/** Shared, permission-checked changes from the queue and the ticket management panel. */
final class ticket_editor {
    /** Reject edits based on an outdated status, priority, department or assignment. */
    public static function revision(\stdClass $ticket): string {
        return hash('sha256', implode(':', [
            $ticket->id, $ticket->status, $ticket->priority, $ticket->category_id, (int)$ticket->assigned_to,
        ]));
    }

    /** Moving a ticket can change which team has access to it. */
    public static function can_move(): bool {
        return !access::team_visibility_enabled() || access::can_manage_all();
    }

    /** Apply one validated change. The caller must enforce POST and check the session key. */
    public static function change(int $id, string $field, string $value, string $revision): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/local/supportdesk/lib.php');
        access::require_enabled();
        $factory = \core\lock\lock_config::get_lock_factory('local_supportdesk');
        $lock = $factory->get_lock('edit:' . $id, 5);
        if (!$lock) {
            throw new \moodle_exception('editconflict', 'local_supportdesk');
        }
        try {
            $ticket = $DB->get_record('local_supportdesk_tickets', ['id' => $id]);
            if (!$ticket || !access::can_manage_ticket($ticket) || ($field === 'category_id' && !self::can_move())) {
                throw new \moodle_exception('nopermission', 'local_supportdesk');
            }
            if (!hash_equals(self::revision($ticket), $revision)) {
                throw new \moodle_exception('editconflict', 'local_supportdesk');
            }
            switch ($field) {
                case 'status':
                    access::validate_status($value);
                    $args = (object)['user' => fullname($USER), 'old' => badges::status($ticket->status)['label'],
                        'new' => badges::status($value)['label']];
                    $message = get_string('log_status_changed_from_to', 'local_supportdesk', $args);
                    break;
                case 'priority':
                    access::validate_priority($value);
                    $args = (object)['old' => badges::priority($ticket->priority)['label'],
                        'new' => badges::priority($value)['label']];
                    $message = get_string('logpriority', 'local_supportdesk', $args);
                    break;
                case 'assigned_to':
                    $users = access::ticket_assignees($ticket);
                    if ($value !== '0' && (!ctype_digit($value) || !isset($users[$value]))) {
                        throw new \moodle_exception('invalidassignee', 'local_supportdesk');
                    }
                    $person = $value === '0' ? get_string('unassigned', 'local_supportdesk') : fullname($users[$value]);
                    $message = get_string('log_assigned', 'local_supportdesk', $person);
                    break;
                case 'category_id':
                    if (!ctype_digit($value) || (int)$value < 1 || (string)(int)$value !== $value) {
                        throw new \moodle_exception('invalidparameter');
                    }
                    $department = $DB->get_record('local_supportdesk_categories', ['id' => (int)$value], 'id,title', MUST_EXIST);
                    $message = get_string('log_category_changed', 'local_supportdesk', $department->title);
                    break;
                default:
                    throw new \moodle_exception('invalidparameter');
            }
            $old = $ticket->$field;
            if ((string)($old ?? 0) === $value) {
                return;
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $conditions = ['id' => $id, 'category_id' => $ticket->category_id, 'assigned_to' => $ticket->assigned_to,
                    'status' => $ticket->status, 'priority' => $ticket->priority];
                $DB->set_field('local_supportdesk_tickets', $field, $value, $conditions);
                $ticket->$field = $value;
                if (!$DB->record_exists('local_supportdesk_tickets', [$field => $value] + $conditions)) {
                    throw new \moodle_exception('editconflict', 'local_supportdesk');
                }
                local_supportdesk_log_action($id, $USER->id, $message, $old, $value);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        } finally {
            $lock->release();
        }
        if ($field === 'category_id') {
            notifications::send($ticket, (int)$USER->id, 'moved');
        } else if ($field === 'assigned_to' && (int)$value > 0 && (int)$value !== (int)$USER->id) {
            notifications::assignment($id, (int)$value, $USER);
        }
    }

    /** Render each list of choices once, even when many rows belong to the same team. */
    public static function menus(array $tickets): array {
        global $DB, $USER;
        $menus = [];
        foreach ($tickets as $ticket) {
            if (!$ticket['editable']) {
                continue;
            }
            if (!$menus) {
                $menus['status'] = ['key' => 'status', 'options' => []];
                foreach (access::STATUSES as $value) {
                    $menus['status']['options'][] = ['value' => $value, 'badge' => badges::status($value)];
                }
                $menus['priority'] = ['key' => 'priority', 'options' => []];
                foreach (access::PRIORITIES as $value) {
                    $menus['priority']['options'][] = ['value' => $value, 'badge' => badges::priority($value)];
                }
                if (self::can_move()) {
                    $menus['category_id'] = ['key' => 'category_id', 'options' => []];
                    foreach ($DB->get_records('local_supportdesk_categories', null, 'title, id', 'id,title,color') as $dept) {
                        $menus['category_id']['options'][] = ['value' => $dept->id,
                            'badge' => badges::department($dept->title, $dept->color ?? '#64748b')];
                    }
                }
            }
            $key = $ticket['assignmentkey'];
            if (isset($menus[$key])) {
                continue;
            }
            // Fetch the assignable pool only once. Membership is checked afresh on every write.
            $pool ??= access::assignable_users();
            $users = $pool;
            if (!self::can_move()) {
                $eligible ??= department_team::eligible_users();
                $members = $DB->get_records('local_supportdesk_members', ['categoryid' => $ticket['departmentid']],
                    '', 'userid, id');
                $users = array_intersect_key($pool, $eligible, $members);
            }
            $options = [];
            foreach ($users as $user) {
                $options[] = ['value' => $user->id, 'label' => fullname($user)];
            }
            \core_collator::asort_array_of_arrays_by_key($options, 'label');
            array_unshift($options, ['value' => 0, 'label' => get_string('removeassignment', 'local_supportdesk')]);
            if (isset($users[$USER->id])) {
                array_unshift($options, ['value' => $USER->id, 'shortcut' => true,
                    'label' => get_string('assigntome', 'local_supportdesk')]);
            }
            $menus[$key] = ['key' => $key, 'options' => array_values($options), 'search' => count($users) > 6];
        }
        return array_values($menus);
    }
}
