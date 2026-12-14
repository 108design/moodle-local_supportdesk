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
 * Ticket overview activity tests.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk;

use local_supportdesk\local\ticket_activity;

defined('MOODLE_INTERNAL') || die();

/** The overview uses visible conversation history, not every internal log entry. */
final class ticket_activity_test extends \advanced_testcase {
    /** Two tickets created together must remain independent even after a later internal note. */
    public function test_latest_visible_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertSame([], ticket_activity::latest([]));
        $tickets = [];
        for ($i = 0; $i < 3; $i++) {
            $ticket = (object)['title' => 'Example', 'description' => 'Test', 'created_at' => 100, 'updated_at' => 900];
            $ticket->id = $DB->insert_record('local_supportdesk_tickets', $ticket);
            $tickets[$ticket->id] = $ticket;
        }
        [$first, $second, $third] = array_keys($tickets);
        foreach ([$first, $second] as $id) {
            $DB->insert_record('local_supportdesk_replies', (object)[
                'ticket_id' => $id, 'userid' => 2, 'message' => 'Reply', 'created_at' => 150,
            ]);
        }
        foreach ([[$first, 'open', 'closed', 200], [$second, 'open', 'student reply', 150],
                [$second, '', '', 400], [$second, '', '2', 500], [$second, '1', '2', 600],
                [$second, 'student reply', 'student reply', 700], [$third, '', '5 Stars', 800]] as $event) {
            [$id, $old, $new, $time] = $event;
            $DB->insert_record('local_supportdesk_logs', (object)[
                'ticketid' => $id, 'userid' => 2, 'actionname' => 'Test', 'oldvalue' => $old,
                'newvalue' => $new, 'timemodified' => $time,
            ]);
        }
        $DB->insert_record('local_supportdesk_replies', (object)[
            'ticket_id' => $second, 'userid' => 2, 'message' => 'Another reply', 'created_at' => 300,
        ]);
        $this->assertSame([$first => 200, $second => 300, $third => 100], ticket_activity::latest($tickets));
        $this->assertSame([$second => 300], ticket_activity::latest([$second => $tickets[$second]]));
    }
}
