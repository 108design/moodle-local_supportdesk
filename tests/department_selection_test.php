<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
// GNU General Public License for more details.
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <https://www.gnu.org/licenses/>.

/**
 * Department links preserve their selection without granting anonymous access.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk;

use local_supportdesk\local\department_selection;
use local_supportdesk\local\visitor_access;

defined('MOODLE_INTERNAL') || die();

/** Department links preserve their selection without granting anonymous access. */
final class department_selection_test extends \advanced_testcase {
    /** Existing departments stay unrestricted until an administrator opts in. */
    private function areas(): array {
        global $DB;
        $this->resetAfterTest();
        $open = $DB->insert_record('local_supportdesk_categories', (object)['title' => 'Open area']);
        $private = $DB->insert_record('local_supportdesk_categories',
            (object)['title' => 'Copyright', 'loginrequired' => 1]);
        return [(int)$open, (int)$private];
    }

    public function test_anonymous_list_excludes_protected_area_for_guests_and_logged_out_users(): void {
        [$open, $private] = $this->areas();
        foreach ([null, 'guest'] as $user) {
            $user === 'guest' ? $this->setGuestUser() : $this->setUser(null);
            $context = (new department_selection())->context(0, true);
            $ids = array_map('intval', array_column($context['categories'], 'id'));
            $this->assertContains($open, $ids);
            $this->assertNotContains($private, $ids);
            $this->assertFalse($context['department_locked']);
        }
        $this->setUser($this->getDataGenerator()->create_user());
        $context = (new department_selection($private))->context();
        $this->assertGreaterThanOrEqual(2, count($context['categories']));
        $this->assertSame($private, (int)array_values(array_filter($context['categories'],
            fn($area) => $area['selected']))[0]['id']);
    }

    public function test_lock_is_rendered_and_enforced_on_submission(): void {
        [$open, $private] = $this->areas();
        $selection = new department_selection($open, true);
        $context = $selection->context(0, true);
        $this->assertTrue($context['department_locked']);
        $this->assertSame($open, (int)$context['locked_department']->id);
        $this->assertSame($open, $selection->submitted_category($open, true));
        $this->expectException(\moodle_exception::class);
        $selection->submitted_category($private);
    }

    public function test_unlocked_preselection_can_be_changed_to_an_available_area(): void {
        [$open, $private] = $this->areas();
        $selection = new department_selection($private);
        $this->assertTrue($selection->requires_login());
        $this->assertSame($open, $selection->submitted_category($open));
        $this->assertSame($private, $selection->submitted_category($private));
        $this->assertFalse((new department_selection($open))->requires_login());
    }

    public function test_hidden_area_cannot_be_submitted_anonymously(): void {
        [$open, $private] = $this->areas();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('department_unavailable', 'local_supportdesk'));
        (new department_selection())->submitted_category($private, true);
    }

    public function test_hidden_area_cannot_appear_in_an_anonymous_direct_link(): void {
        [$open, $private] = $this->areas();
        $this->expectException(\moodle_exception::class);
        (new department_selection($private, true))->context(0, true);
    }

    public function test_safe_return_target_preserves_only_department_routing(): void {
        foreach ([false, true] as $locked) {
            $selection = new department_selection(12, $locked);
            $url = $selection->url();
            $url->params(['action' => 'delete', 'sesskey' => 'discard', 'title' => 'discard']);
            $safe = visitor_access::target($url->out_as_local_url(false));
            $this->assertSame($selection->url()->params(), $safe->params());
            $this->assertSame($selection->url()->out(false), $safe->out(false));
        }
        foreach (['department[]=12&locked=1', 'department=-1&locked=1', 'locked=1'] as $query) {
            $this->assertSame([], visitor_access::target('/local/supportdesk/add.php?' . $query)->params());
        }
        $this->assertSame([], visitor_access::target('//example.invalid/local/supportdesk/add.php?department=12')->params());
    }

    public function test_no_available_anonymous_area_has_no_submit_choice(): void {
        global $DB;
        [$open] = $this->areas();
        $DB->set_field('local_supportdesk_categories', 'loginrequired', 1);
        $context = (new department_selection())->context(0, true);
        $this->assertFalse($context['has_departments']);
        $this->assertSame([], $context['categories']);
    }

    public function test_deleted_area_is_rejected(): void {
        global $DB;
        [$open] = $this->areas();
        $DB->delete_records('local_supportdesk_categories', ['id' => $open]);
        $this->expectException(\moodle_exception::class);
        (new department_selection($open))->context();
    }
}
