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
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <https://www.gnu.org/licenses/>.

/**
 * Optional formatted guidance for support areas and successful submissions.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk\local;

defined('MOODLE_INTERNAL') || die();

/** Area configuration, not part of a requester's submitted ticket content. */
final class department_content {
    /** Keep editor HTML; treat its empty paragraph as no optional content. */
    public static function normalise(string $html): string {
        $html = clean_text($html, FORMAT_HTML);
        return html_is_blank($html) ? '' : $html;
    }

    /** Use Moodle HTML cleaning and the current user's filters. */
    public static function render(?string $html): string {
        $html = self::normalise($html ?? '');
        return $html === '' ? '' : format_text($html, FORMAT_HTML, [
            'context' => \context_system::instance(), 'trusted' => false, 'noclean' => false,
            'para' => false, 'overflowdiv' => true,
        ]);
    }

    /** Remember only a successful request, never text supplied by the requester. */
    public static function remember_created(int $ticketid): void {
        global $SESSION, $USER;
        $SESSION->supportdesk_created = ['ticketid' => $ticketid, 'userid' => (int)$USER->id, 'time' => time()];
    }

    /** Show the signed-in requester's confirmation once below the native success notification. */
    public static function take_confirmation(): string {
        global $SESSION, $USER, $DB;
        $pending = $SESSION->supportdesk_created ?? [];
        unset($SESSION->supportdesk_created);
        if (!isloggedin() || isguestuser() || ($pending['userid'] ?? 0) !== (int)$USER->id
                || ($pending['time'] ?? 0) < time() - 300) {
            return '';
        }
        $ticket = $DB->get_record('local_supportdesk_tickets', [
            'id' => (int)($pending['ticketid'] ?? 0), 'userid' => (int)$USER->id,
        ]);
        if (!$ticket || !access::can_view($ticket)) {return '';}
        $category = $DB->get_record('local_supportdesk_categories', ['id' => $ticket->category_id]);
        return $category ? self::render($category->confirmation ?? '') : '';
    }

    /** Anonymous receipt content requires session-bound claim proof and a public area. */
    public static function anonymous_confirmation(int $ticketid): string {
        global $SESSION, $DB;
        if (!public_intake::enabled()) {return '';}
        $proof = $SESSION->supportdesk_publicclaims[$ticketid] ?? '';
        $contact = $DB->get_record('local_supportdesk_contacts', ['ticketid' => $ticketid, 'userid' => 0]);
        if ($proof === '' || !$contact || $contact->timecreated < time() - DAYSECS
                || !hash_equals($contact->claimhash, hash('sha256', $proof))) {
            return '';
        }
        $ticket = $DB->get_record('local_supportdesk_tickets', ['id' => $ticketid, 'userid' => 0]);
        $category = $ticket ? $DB->get_record('local_supportdesk_categories',
            ['id' => $ticket->category_id, 'loginrequired' => 0]) : false;
        return $category ? self::render($category->confirmation ?? '') : '';
    }
}
