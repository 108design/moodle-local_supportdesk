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
 * Optional full-content mail and attachment boundary regression.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk;

use local_supportdesk\local\department_mail;
use local_supportdesk\local\department_team;
use local_supportdesk\local\installer;
use local_supportdesk\local\notifications;

defined('MOODLE_INTERNAL') || die();

/** Real native message/email output intercepted locally, without SMTP. */
final class department_mail_test extends \advanced_testcase {
    public function test_default_off_and_other_area_keep_summary(): void {
        global $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $DB->set_field('local_supportdesk_categories', 'emailfullcontent', 0, ['id' => $ticket->category_id]);
        $other = $DB->insert_record('local_supportdesk_categories', (object)['title' => 'Other enabled area', 'emailfullcontent' => 1]);
        notifications::send($ticket, $owner->id, 'new');
        $this->assertCount(1, $sink->get_messages());
        $this->assertStringNotContainsString('Private original request', $sink->get_messages()[0]->body);
        $this->assertSame(0, $DB->count_records('files', ['component' => 'local_supportdesk', 'filearea' => 'mail_attachment']));
        $sink->close();
    }

    public function test_full_email_single_file_and_popup_summary_keep_global_copy_short(): void {
        global $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $this->file('attachment', $ticket->id, 'proof.txt', 'Evidence payload', $owner->id);
        set_config('copyallsupportemail', 1, 'local_supportdesk');
        set_config('support_email', 'central@example.com', 'local_supportdesk');
        notifications::send($ticket, $owner->id, 'new');
        $this->assertCount(2, $sink->get_messages());
        $body = quoted_printable_decode($sink->get_messages()[0]->body);
        $this->assertStringContainsString('Private original request', $body);
        $this->assertStringContainsString($owner->email, $body);
        $this->assertStringContainsString('proof.txt', $body);
        $this->assertStringContainsString(base64_encode('Evidence payload'), $sink->get_messages()[0]->body);
        $this->assertStringNotContainsString('Private original request', $sink->get_messages()[1]->body);
        $notification = $DB->get_record('notifications', ['component' => 'local_supportdesk', 'useridto' => $agent->id], '*', MUST_EXIST);
        $this->assertStringNotContainsString('Private original request', $notification->fullmessage);
        $this->assertStringNotContainsString('Private original request', $notification->fullmessagehtml);
        $sink->close();
    }

    public function test_zip_contains_only_ticket_and_exact_requester_reply_and_is_reused(): void {
        global $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $this->file('attachment', $ticket->id, 'same.txt', 'Original evidence', $owner->id);
        $reply = (object)['ticket_id' => $ticket->id, 'userid' => $owner->id, 'message' => '<p>Current follow-up</p>', 'created_at' => time()];
        $reply->id = $DB->insert_record('local_supportdesk_replies', $reply);
        $this->file('reply_attachment', $reply->id, 'same.txt', 'Reply evidence', $owner->id);
        $foreign = clone $reply;unset($foreign->id);$foreign->id = $DB->insert_record('local_supportdesk_replies', $foreign);
        $this->file('reply_attachment', $foreign->id, 'excluded.txt', 'Other reply excluded', $owner->id);
        $DB->insert_record('local_supportdesk_comments', (object)['ticketid' => $ticket->id, 'userid' => $agent->id,
            'content' => 'Private staff note', 'created_at' => time()]);
        $message = $this->message($agent);
        department_mail::apply($message, $ticket->id, 'reply', $reply);
        $email = $message->get_eventobject_for_processor('email');
        $this->assertStringContainsString('Current follow-up', $email->fullmessage);
        $this->assertStringNotContainsString('Private staff note', $email->fullmessage);
        $this->assertStringNotContainsString('Current follow-up', $message->get_eventobject_for_processor('popup')->fullmessage);
        $bundle = $message->attachment;
        $this->assertSame('mail_attachment', $bundle->get_filearea());
        $directory = make_request_directory();
        $this->assertNotFalse(get_file_packer('application/zip')->extract_to_pathname($bundle, $directory));
        $entries = array_values(array_filter(get_directory_list($directory, '', true, true, true), fn($p) => is_file($directory . '/' . $p)));
        $this->assertCount(2, $entries);
        $contents = array_map(fn($p) => file_get_contents($directory . '/' . $p), $entries);sort($contents);
        $this->assertSame(['Original evidence', 'Reply evidence'], $contents);
        $again = $this->message($agent);department_mail::apply($again, $ticket->id, 'reply', $reply);
        $this->assertSame((int)$bundle->get_id(), (int)$again->attachment->get_id());
        $reply->ticket_id = -1; // Caller objects cannot change the authoritative stored relation.
        $again = $this->message($agent);department_mail::apply($again, $ticket->id, 'reply', $reply);
        $this->assertSame((int)$bundle->get_id(), (int)$again->attachment->get_id());
        $sink->close();
    }

    public function test_preferences_and_disabled_attachments_are_respected(): void {
        global $CFG, $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $this->file('attachment', $ticket->id, 'a.txt', 'First', $owner->id);
        $this->file('attachment', $ticket->id, 'b.txt', 'Second', $owner->id);
        set_user_preference('message_provider_local_supportdesk_department_ticket_enabled', 'popup', $agent);
        notifications::send($ticket, $owner->id, 'new');
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame(0, $DB->count_records('files', ['component' => 'local_supportdesk', 'filearea' => 'mail_attachment']));
        set_user_preference('message_provider_local_supportdesk_department_ticket_enabled', 'email', $agent);
        $CFG->allowattachments = 0;
        notifications::send($ticket, $owner->id, 'new');
        $this->assertCount(1, $sink->get_messages());
        $body = quoted_printable_decode($sink->get_messages()[0]->body);
        $this->assertStringContainsString('Private original request', $body);
        $this->assertStringContainsString('a.txt', $body);
        $this->assertStringContainsString('Email attachments are disabled', $body);
        $this->assertStringNotContainsString('Content-Disposition: attachment', $body);
        $sink->close();
    }

    public function test_anonymous_contact_details_exclude_claim_proof_and_ip(): void {
        global $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $ticket->userid = 0;$DB->set_field('local_supportdesk_tickets', 'userid', 0, ['id' => $ticket->id]);
        $DB->insert_record('local_supportdesk_contacts', (object)['ticketid' => $ticket->id, 'userid' => 0,
            'name' => 'Anonymous contact', 'email' => 'contact@example.com', 'claimhash' => 'NOT_A_MAIL_FIELD', 'timecreated' => time()]);
        notifications::send($ticket, 0, 'new');
        $body = quoted_printable_decode($sink->get_messages()[0]->body);
        $this->assertStringContainsString('Anonymous contact', $body);
        $this->assertStringContainsString('contact@example.com', $body);
        $this->assertStringNotContainsString('NOT_A_MAIL_FIELD', $body);
        $this->assertStringNotContainsString('198.51.100.87', $body);
        $sink->close();
    }

    public function test_buffered_native_email_retains_zip_and_privacy_erases_derived_bundle(): void {
        global $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $this->file('attachment', $ticket->id, 'a.txt', 'First', $owner->id);
        $this->file('attachment', $ticket->id, 'b.txt', 'Second', $owner->id);
        $transaction = $DB->start_delegated_transaction();
        notifications::send($ticket, $owner->id, 'new');
        $this->assertCount(0, $sink->get_messages());
        $transaction->allow_commit();
        $this->assertCount(1, $sink->get_messages());
        $body = quoted_printable_decode($sink->get_messages()[0]->body);
        $this->assertStringContainsString('Private original request', $body);
        $this->assertStringContainsString('.zip', $body);
        $this->assertNotEmpty(get_file_storage()->get_area_files(\context_system::instance()->id,
            'local_supportdesk', 'mail_attachment', $ticket->id, 'id', false));
        $contexts = new \core_privacy\local\request\approved_contextlist($owner, 'local_supportdesk', [\context_system::instance()->id]);
        \local_supportdesk\privacy\provider::delete_data_for_user($contexts);
        $this->assertEmpty(get_file_storage()->get_area_files(\context_system::instance()->id,
            'local_supportdesk', 'mail_attachment', $ticket->id, 'id', false));
        $sink->close();
    }

    public function test_inaccessible_recipient_wrong_reply_and_owner_notifications_are_not_enriched(): void {
        global $DB;
        [$ticket, $owner, $agent, $sink] = $this->fixture();
        $outsider = $this->getDataGenerator()->create_user();
        $message = $this->message($outsider);department_mail::apply($message, $ticket->id, 'new');
        $this->assertSame('Summary', $message->get_eventobject_for_processor('email')->fullmessage);
        $message = $this->message($agent);department_mail::apply($message, $ticket->id, 'reply', (object)['id' => -1]);
        $this->assertSame('Summary', $message->get_eventobject_for_processor('email')->fullmessage);
        role_assign(installer::install_role(), $outsider->id, \context_system::instance()->id);
        // Even a generally authorised supporter needs the current area's actual recipient assignment.
        $message = $this->message($outsider);department_mail::apply($message, $ticket->id, 'new');
        $this->assertSame('Summary', $message->get_eventobject_for_processor('email')->fullmessage);
        set_config('message_provider_local_supportdesk_ticket_reply_enabled', 'email', 'message');
        set_config('email_provider_local_supportdesk_ticket_reply_locked', 0, 'message');
        notifications::send($ticket, $agent->id, 'reply', true);
        $this->assertCount(1, $sink->get_messages());
        $this->assertStringNotContainsString('Private original request', $sink->get_messages()[0]->body);
        $sink->close();
    }

    private function fixture(): array {
        global $DB, $CFG;
        $this->resetAfterTest();$this->preventResetByRollback();$this->setAdminUser();
        $CFG->noemailever = false;$CFG->handlebounces = false;$CFG->allowattachments = 1;
        $CFG->noreplyaddress = 'noreply@example.com';
        set_config('enabled', 1, 'local_supportdesk');set_config('copyallsupportemail', 0, 'local_supportdesk');
        set_config('support_email', '', 'local_supportdesk');
        \core_message\api::update_processor_status($DB->get_record('message_processors', ['name' => 'email']), 1);
        get_message_processors(false, true);
        set_config('message_provider_local_supportdesk_department_ticket_enabled', 'email,popup', 'message');
        set_config('email_provider_local_supportdesk_department_ticket_locked', 0, 'message');
        $owner = $this->getDataGenerator()->create_user();$agent = $this->getDataGenerator()->create_user();
        role_assign(installer::install_role(), $agent->id, \context_system::instance()->id);
        $id = $DB->insert_record('local_supportdesk_categories', (object)['title' => 'Full mail area',
            'emailfullcontent' => 1, 'created_at' => time(), 'updated_at' => time()]);
        department_team::replace_members($id, [$agent->id]);
        $ticket = (object)['category_id' => $id, 'userid' => $owner->id, 'created_by' => $owner->id, 'assigned_to' => 0,
            'title' => 'Artificial request', 'description' => '<p>Private original request</p>',
            'status' => 'open', 'priority' => 'medium', 'created_at' => time(), 'updated_at' => time(), 'ip_address' => '198.51.100.87'];
        $ticket->id = $DB->insert_record('local_supportdesk_tickets', $ticket);
        return [$ticket, $owner, $agent, $this->redirectEmails()];
    }

    private function file(string $area, int $id, string $name, string $content, int $userid): \stored_file {
        return get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_supportdesk', 'filearea' => $area, 'itemid' => $id,
            'filepath' => '/', 'filename' => $name, 'userid' => $userid], $content);
    }

    private function message(\stdClass $recipient): \core\message\message {
        $message = new \core\message\message();$message->userto = $recipient;
        $message->fullmessage = 'Summary';$message->fullmessagehtml = '<p>Summary</p>';
        return $message;
    }
}
