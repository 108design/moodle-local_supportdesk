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
 * Ticket search and archive tests.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk;

use local_supportdesk\local\department_team;
use local_supportdesk\local\ticket_editor;
use local_supportdesk\local\installer;
use local_supportdesk\local\ticket_search;
use local_supportdesk\local\presentation;

defined('MOODLE_INTERNAL') || die();

/** Query boundaries and filter combinations for both ticket audiences. */
final class ticket_search_test extends \advanced_testcase {
    /** Build a ticket without triggering external notifications. */
    private function ticket(int $owner, int $category, string $title, string $priority = 'medium',
            string $status = 'open', int $assigned = 0): int {
        global $DB;
        return $DB->insert_record('local_supportdesk_tickets', [
            'userid' => $owner, 'created_by' => $owner, 'category_id' => $category, 'assigned_to' => $assigned,
            'title' => $title, 'description' => 'Course access', 'status' => $status, 'priority' => $priority,
            'created_at' => 100, 'updated_at' => 100, 'ip_address' => '192.0.2.1',
        ]);
    }

    /** Literal text, filters, exact IDs and duplicate replies are evaluated before the page limit. */
    public function test_content_and_archive(): void {
        global $DB;
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($owner);
        $first = $this->ticket($owner->id, 0, 'High tide 100%_');
        $this->ticket($other->id, 0, 'High tide 100%_');
        $closed = $this->ticket($owner->id, 0, 'Closed question', 'high', 'closed');
        for ($i = 0; $i < 21; $i++) {
            $this->ticket($owner->id, 0, 'Workshop 100xx', 'high');
        }
        foreach ([100, 200] as $at) {
            $DB->insert_record('local_supportdesk_replies', ['ticket_id' => $first, 'userid' => $owner->id,
                'message' => 'Unique reply', 'created_at' => $at]);
        }
        $DB->insert_record('local_supportdesk_comments', ['ticketid' => $first, 'userid' => $other->id,
            'content' => 'Private note', 'created_at' => 300]);
        [$rows, $total] = ticket_search::results('active', [], 0);
        $this->assertCount(20, $rows);
        $this->assertSame(22, $total);
        $this->assertArrayNotHasKey($first, $rows);
        $this->assertArrayHasKey($first, ticket_search::results('active', [], 1)[0]);
        foreach (['HIGH', '100%_', 'Unique reply', '#' . $first, (string)$first] as $term) {
            [$rows, $count, $page] = ticket_search::results('active', ['q' => $term], 9);
            $this->assertSame([$first], array_keys($rows));
            $this->assertSame(1, $count);
            $this->assertSame(0, $page);
        }
        foreach (['Private note', 'urgent', 'open', 'no match'] as $term) {
            $this->assertSame(0, ticket_search::results('all', ['q' => $term], 0)[1]);
        }
        $this->assertSame(0, ticket_search::results('all', ['q' => 'high', 'priority' => 'high'], 0)[1]);
        $this->assertSame(0, ticket_search::results('all', ['q' => 'reply', 'searchin' => 'subject'], 0)[1]);
        $this->assertSame(1, ticket_search::results('all', ['q' => 'reply', 'searchin' => 'replies'], 0)[1]);
        $this->assertSame(23, ticket_search::results('all', ['q' => 'access', 'searchin' => 'issue'], 0)[1]);
        $this->assertSame(0, ticket_search::results('all', ['q' => 'access', 'searchin' => 'id'], 0)[1]);
        $this->assertSame(21, ticket_search::results('active', ['priority' => 'high'], 0)[1]);
        $this->assertSame([$closed], array_keys(ticket_search::results('archive', ['priority' => 'high'], 0)[0]));
        $this->assertSame(1, ticket_search::departments()[0]->closed);
        $this->assertArrayNotHasKey('assignment', ticket_search::fields('all', ticket_search::departments()));
        $DB->set_field('local_supportdesk_tickets', 'status', 'in progress', ['id' => $closed]);
        $this->assertSame(0, ticket_search::results('archive', [], 0)[1]);
        $this->assertSame([$closed], array_keys(ticket_search::results('active', ['status' => 'in progress'], 0)[0]));
        $this->assertSame('active', ticket_search::view(''));
        set_config('defaultview', 'archive', 'local_supportdesk');
        $this->assertSame('archive', ticket_search::view('unknown'));
        $this->assertSame('all', ticket_search::view('all'));
    }

    /** A requester with no visible tickets cannot discover department names via the filter. */
    public function test_empty_queue_and_filter_labels(): void {
        global $DB;
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $this->setUser($owner);
        $id = $DB->insert_record('local_supportdesk_categories', [
            'title' => 'A & B <test>', 'color' => '#abc123', 'description' => '',
        ]);
        $this->assertSame([], ticket_search::departments());
        $this->assertSame([[], 0, 0], ticket_search::results('active', [], -1));
        $this->ticket($owner->id, $id, 'Test');
        $fields = ticket_search::fields('archive', ticket_search::departments());
        $this->assertArrayNotHasKey('status', $fields);
        $fields['department']['value'] = 'd' . $id;
        $html = \local_supportdesk\output\search_bar::controls(
            new \moodle_url('/local/supportdesk/index.php', ['view' => 'archive']), $fields, 'supportdesk');
        $this->assertStringContainsString('A &amp; B &lt;test&gt;', $html);
        $this->assertStringNotContainsString('A &amp;amp; B', $html);
        $this->assertStringNotContainsString('<test>', $html);
    }

    /** Both edit entry points enforce the same revision, permissions and allowed values. */
    public function test_ticket_edits(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('teamvisibility', 1, 'local_supportdesk');
        $agent = $this->getDataGenerator()->create_user();
        $owner = $this->getDataGenerator()->create_user();
        role_assign(installer::install_role(), $agent->id, \context_system::instance()->id);
        $category = $DB->insert_record('local_supportdesk_categories', [
            'title' => 'Course access', 'color' => '#abc123', 'description' => '',
        ]);
        department_team::replace_members($category, [$agent->id]);
        $id = $this->ticket($owner->id, $category, 'Booking');
        $get = static fn() => $DB->get_record('local_supportdesk_tickets', ['id' => $id], '*', MUST_EXIST);
        $revision = ticket_editor::revision($get());
        $reject = function(string $field, string $value, string $expected) use ($id, $revision): void {
            try {
                ticket_editor::change($id, $field, $value, $revision);
                $this->fail('Unexpected edit');
            } catch (\moodle_exception $e) {
                $this->assertSame($expected, $e->errorcode);
            }
        };
        $this->setUser($owner);
        $reject('priority', 'urgent', 'nopermission');
        $this->setUser($agent);
        $reject('category_id', '123', 'nopermission');
        $reject('assigned_to', (string)$owner->id, 'invalidassignee');
        $reject('priority', 'other', 'invalidpriority');
        $reject('status', 'done', 'invalidstatus');
        ticket_editor::change($id, 'priority', 'medium', $revision);
        $this->assertFalse($DB->record_exists('local_supportdesk_logs', ['ticketid' => $id]));
        ticket_editor::change($id, 'priority', 'urgent', $revision);
        $this->assertSame('urgent', $get()->priority);
        $reject('priority', 'high', 'editconflict');
        $this->assertTrue($DB->record_exists('local_supportdesk_logs',
            ['ticketid' => $id, 'oldvalue' => 'medium', 'newvalue' => 'urgent']));
        department_team::replace_members($category, []);
        $reject('status', 'closed', 'nopermission');
        $this->assertSame('open', $get()->status);
    }

    /** Team counters, department links and direct assignments follow the ticket permission predicate. */
    public function test_team_visibility(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('teamvisibility', 1, 'local_supportdesk');
        $team = $this->getDataGenerator()->create_user();
        $owner = $this->getDataGenerator()->create_user();
        role_assign(installer::install_role(), $team->id, \context_system::instance()->id);
        $create = static function(string $title) use ($DB): int {
            return $DB->insert_record('local_supportdesk_categories', [
                'title' => $title, 'color' => '#abc123', 'description' => '',
            ]);
        };
        $inside = $create('Workshops');
        $outside = $create('Other team');
        $hidden = $create('Hidden');
        department_team::replace_members($inside, [$team->id]);
        $this->ticket($owner->id, $inside, 'Session');
        $this->ticket($owner->id, $inside, 'Ended', 'low', 'closed');
        $mine = $this->ticket($owner->id, $outside, 'Access', 'high', 'open', $team->id);
        $this->ticket($owner->id, $outside, 'Invisible', 'high', 'closed');
        $this->ticket($owner->id, $hidden, 'Invisible');
        $this->setUser($team);
        $departments = ticket_search::departments();
        $this->assertArrayNotHasKey($hidden, $departments);
        $this->assertSame(1, $departments[$inside]->closed);
        $this->assertSame(0, $departments[$outside]->closed);
        $this->assertSame(3, ticket_search::results('all', [], 0)[1]);
        $this->assertSame(0, ticket_search::results('all', ['q' => 'Invisible'], 0)[1]);
        $this->assertSame(0, ticket_search::results('all', ['department' => 'd' . $hidden], 0)[1]);
        $this->assertSame([$mine], array_keys(ticket_search::results('active', ['assignment' => 'mine'], 0)[0]));
        $this->assertSame(1, ticket_search::results('active', ['assignment' => 'unassigned'], 0)[1]);
        foreach (presentation::statistics(['open' => 1, 'closed' => 1], $inside) as $row) {
            parse_str(parse_url($row['url'], PHP_URL_QUERY), $params);
            $this->assertSame('d' . $inside, $params['department']);
            $this->assertSame($row['count'], ticket_search::results($params['view'], $params, 0)[1]);
        }
    }
}
