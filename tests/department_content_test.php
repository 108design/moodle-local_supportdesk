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
 * Area guidance follows access; receipts cannot disclose another requester's content.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk;

use local_supportdesk\local\department_content;
use local_supportdesk\local\department_selection;
use local_supportdesk\local\public_intake;

defined('MOODLE_INTERNAL') || die();

/** Scope-specific content, formatting and receipt regressions. */
final class department_content_test extends \advanced_testcase {
    private function fixture(): array {
        global $DB;
        $this->resetAfterTest();
        $this->redirectMessages();
        set_config('enabled', 1, 'local_supportdesk');
        set_config('support_email', '', 'local_supportdesk');
        $owner = $this->getDataGenerator()->create_user();
        $this->setUser($owner);
        $area = $DB->insert_record('local_supportdesk_categories', (object)[
            'title' => 'Content area', 'intro' => '<p><strong>Before writing</strong></p>',
            'confirmation' => '<p>Next steps <a href="https://example.invalid/next">Read more</a></p>',
        ]);
        $ticket = $DB->insert_record('local_supportdesk_tickets', (object)[
            'title' => 'Content test', 'description' => 'Only the submitted issue', 'category_id' => $area,
            'userid' => $owner->id, 'created_by' => $owner->id, 'ip_address' => '192.0.2.1',
        ]);
        return [$owner, (int)$area, (int)$ticket];
    }

    public function test_empty_editor_and_untrusted_html(): void {
        $this->resetAfterTest();
        $this->assertSame('', department_content::normalise('<p><br></p>'));
        $this->assertSame('', department_content::render(null));
        $html = department_content::render('<p onclick="alert(1)"><strong>Useful</strong><script>alert(2)</script></p>');
        $this->assertStringContainsString('<strong>Useful</strong>', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_intro_is_selected_and_protected_content_is_excluded_from_anonymous_choices(): void {
        global $DB;
        [$owner, $area] = $this->fixture();
        $private = $DB->insert_record('local_supportdesk_categories', (object)[
            'title' => 'Private', 'intro' => '<p>PRIVATE-INTRO</p>', 'loginrequired' => 1,
            'confirmation' => '<p>PRIVATE-CONFIRMATION</p>',
        ]);
        $context = (new department_selection($area))->context(0, true);
        $this->assertStringContainsString('Before writing', $context['department_intro']);
        $encoded = json_encode($context['categories']);
        $this->assertStringNotContainsString('PRIVATE', $encoded);
        $this->assertStringNotContainsString('Next steps', $encoded);
        $context = (new department_selection((int)$private, true))->context();
        $this->assertStringContainsString('PRIVATE-INTRO', $context['department_intro']);
    }

    public function test_signed_in_confirmation_is_own_ticket_only_and_consumed_once(): void {
        global $DB;
        [$owner, $area, $ticket] = $this->fixture();
        department_content::remember_created($ticket);
        $html = department_content::take_confirmation();
        $this->assertStringContainsString('Next steps', $html);
        $this->assertStringContainsString('href="https://example.invalid/next"', $html);
        $this->assertSame('', department_content::take_confirmation());
        $this->assertSame('Only the submitted issue', $DB->get_field('local_supportdesk_tickets', 'description', ['id' => $ticket]));
    }

    public function test_foreign_ticket_and_different_user_cannot_receive_confirmation(): void {
        global $SESSION;
        [$owner, $area, $ticket] = $this->fixture();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        department_content::remember_created($ticket);
        $this->assertSame('', department_content::take_confirmation());
        $SESSION->supportdesk_created = ['ticketid' => $ticket, 'userid' => (int)$owner->id, 'time' => time()];
        $this->assertSame('', department_content::take_confirmation());
    }

    public function test_old_pending_confirmation_and_empty_area_add_nothing(): void {
        global $SESSION, $DB;
        [$owner, $area, $ticket] = $this->fixture();
        $SESSION->supportdesk_created = ['ticketid' => $ticket, 'userid' => (int)$owner->id, 'time' => time() - 301];
        $this->assertSame('', department_content::take_confirmation());
        $DB->set_field('local_supportdesk_categories', 'confirmation', '', ['id' => $area]);
        department_content::remember_created($ticket);
        $this->assertSame('', department_content::take_confirmation());
    }

    private function anonymous_ticket(): array {
        global $DB;
        [$owner, $area] = $this->fixture();
        $this->setGuestUser();
        foreach (['visitormode' => 'anonymous', 'turnstilesitekey' => 'dummy', 'turnstilesecret' => 'dummy'] as $key => $value) {
            set_config($key, $value, 'local_supportdesk');
        }
        $intake = new class extends public_intake {
            protected static function verify(string $token): void {}
        };
        $id = $intake::submit(['name' => 'Synthetic visitor', 'email' => 'visitor@example.invalid',
            'title' => 'Anonymous content', 'description' => 'Original issue', 'category_id' => $area], [], 'dummy');
        return [$area, $id];
    }

    public function test_anonymous_confirmation_requires_the_matching_session_proof(): void {
        global $SESSION;
        [$area, $ticket] = $this->anonymous_ticket();
        $this->assertStringContainsString('Next steps', department_content::anonymous_confirmation($ticket));
        $SESSION->supportdesk_publicclaims[$ticket] = 'wrong-proof';
        $this->assertSame('', department_content::anonymous_confirmation($ticket));
    }

    public function test_changed_private_area_and_expired_receipt_hide_anonymous_confirmation(): void {
        global $DB;
        [$area, $ticket] = $this->anonymous_ticket();
        $DB->set_field('local_supportdesk_categories', 'loginrequired', 1, ['id' => $area]);
        $this->assertSame('', department_content::anonymous_confirmation($ticket));
        $DB->set_field('local_supportdesk_categories', 'loginrequired', 0, ['id' => $area]);
        $DB->set_field('local_supportdesk_contacts', 'timecreated', time() - DAYSECS - 1, ['ticketid' => $ticket]);
        $this->assertSame('', department_content::anonymous_confirmation($ticket));
    }
}
