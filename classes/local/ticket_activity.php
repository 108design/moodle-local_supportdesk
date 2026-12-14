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
 * Activity timestamps for the Support Desk overview.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk\local;

defined('MOODLE_INTERNAL') || die();

/** Public conversation activity, independent of private support actions. */
final class ticket_activity {
    /**
     * Resolve existing and new tickets in two grouped reads, limited to the visible page.
     *
     * @param \stdClass[] $tickets already authorised and indexed by ticket ID
     * @return int[] latest timestamp per ticket ID
     */
    public static function latest(array $tickets): array {
        global $DB;
        if (!$tickets) {
            return [];
        }

        [$ids, $params] = $DB->get_in_or_equal(array_keys($tickets));
        $replies = $DB->get_records_sql_menu(
            "SELECT ticket_id, MAX(created_at)
               FROM {local_supportdesk_replies}
              WHERE ticket_id $ids
           GROUP BY ticket_id", $params);

        // Only actual status transitions count. Never expose the time of a private note or reassignment.
        [$statuses, $values] = $DB->get_in_or_equal(access::STATUSES);
        $changes = $DB->get_records_sql_menu(
            "SELECT ticketid, MAX(timemodified)
               FROM {local_supportdesk_logs}
              WHERE ticketid $ids AND newvalue $statuses AND oldvalue <> newvalue
           GROUP BY ticketid", array_merge($params, $values));

        $latest = [];
        foreach ($tickets as $id => $ticket) {
            $latest[$id] = max((int)$ticket->created_at, (int)($replies[$id] ?? 0), (int)($changes[$id] ?? 0));
        }
        return $latest;
    }
}
