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
 * Optional full-content mail for a support area's existing staff recipients.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk\local;

defined('MOODLE_INTERNAL') || die();

/** Add content only to the native email processor; popup notifications remain summaries. */
final class department_mail {
    /** Build from authoritative records, never from request parameters or internal notes. */
    public static function apply(\core\message\message $message, int $ticketid, string $event,
            ?\stdClass $reply = null): void {
        global $DB, $CFG;
        if (!in_array($event, ['new', 'reply', 'moved'], true)) {return;}
        $ticket = $DB->get_record('local_supportdesk_tickets', ['id' => $ticketid]);
        $category = $ticket ? $DB->get_record('local_supportdesk_categories', ['id' => $ticket->category_id]) : false;
        $recipientid = (int)$message->userto->id;
        if (!$category || empty($category->emailfullcontent) || !access::can_view($ticket, $recipientid)
                || !isset(notifications::staff_members($ticket)[$recipientid])) {
            return;
        }
        $currentreply = null;
        if ($event === 'reply') {
            $currentreply = $reply && !empty($reply->id) ? $DB->get_record('local_supportdesk_replies', [
                'id' => $reply->id, 'ticket_id' => $ticket->id, 'userid' => $ticket->userid,
            ]) : false;
            if (!$currentreply) {return;}
        }
        if ($ticket->userid) {
            $author = $DB->get_record('user', ['id' => $ticket->userid, 'deleted' => 0]);
            $name = $author ? fullname($author) : get_string('unknown_user', 'local_supportdesk');
            $email = $author->email ?? '';
        } else {
            $author = $DB->get_record('local_supportdesk_contacts', ['ticketid' => $ticket->id, 'userid' => 0]);
            $name = $author->name ?? get_string('unknown_user', 'local_supportdesk');
            $email = $author->email ?? '';
        }
        $text = "\n\n" . get_string('department_mail_author', 'local_supportdesk', (object)[
            'name' => $name, 'email' => $email,
        ]) . "\n\n" . get_string('description', 'local_supportdesk') . ":\n" . html_to_text($ticket->description, 0, false);
        if ($currentreply) {
            $text .= "\n\n" . get_string('department_mail_reply', 'local_supportdesk') . ":\n"
                . html_to_text($currentreply->message, 0, false);
        }
        $files = self::files((int)$ticket->id, $currentreply ? (int)$currentreply->id : 0);
        if ($files) {
            $text .= "\n\n" . get_string('department_mail_files', 'local_supportdesk') . ":\n" . implode("\n", array_keys($files));
            if (empty($CFG->allowattachments)) {
                $text .= "\n" . get_string('department_mail_files_disabled', 'local_supportdesk');
            } else {
                $attachment = self::attachment($ticket, $files);
                $message->attachment = $attachment;
                $message->attachname = $attachment->get_filename();
            }
        }
        $message->set_additional_content('email', [
            'fullmessage' => ['footer' => $text],
            'fullmessagehtml' => ['footer' => text_to_html(s($text), false, false, true)],
        ]);
    }

    /** Only the ticket and exact incoming reply file areas are eligible. */
    private static function files(int $ticketid, int $replyid): array {
        $files = [];
        $areas = ['attachment' => $ticketid];
        if ($replyid) {$areas['reply_attachment'] = $replyid;}
        foreach ($areas as $area => $id) {
            foreach (get_file_storage()->get_area_files(\context_system::instance()->id, 'local_supportdesk',
                    $area, $id, 'filepath, filename, id', false) as $file) {
                $prefix = $area === 'attachment' ? 'ticket/' : 'reply/';
                $files[$prefix . $file->get_id() . '-' . clean_filename($file->get_filename())] = $file;
            }
        }
        return $files;
    }

    /** Retain immutable derived bundles with the ticket so buffered native delivery can read them. */
    private static function attachment(\stdClass $ticket, array $files): \stored_file {
        if (count($files) === 1) {return reset($files);}
        $identities = [];
        foreach ($files as $name => $file) {$identities[$name] = $file->get_contenthash();}
        $name = 'ticket-' . $ticket->id . '-' . substr(hash('sha256', json_encode($identities)), 0, 20) . '.zip';
        $contextid = \context_system::instance()->id;
        $lock = \core\lock\lock_config::get_lock_factory('local_supportdesk')->get_lock('mail:' . $name, 5);
        if (!$lock) {throw new \moodle_exception('department_mail_archive_failed', 'local_supportdesk');}
        try {
            $existing = get_file_storage()->get_file($contextid, 'local_supportdesk', 'mail_attachment',
                $ticket->id, '/', $name);
            if ($existing) {return $existing;}
            $file = get_file_packer('application/zip')->archive_to_storage($files, $contextid,
                'local_supportdesk', 'mail_attachment', $ticket->id, '/', $name, $ticket->userid, false);
            if (!$file) {throw new \moodle_exception('department_mail_archive_failed', 'local_supportdesk');}
            return $file;
        } finally {$lock->release();}
    }
}
