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
 * Search the visible Support Desk queue.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk\local;

defined('MOODLE_INTERNAL') || die();

/** The same authorised ticket set drives the department list, statistics and search. */
final class ticket_search {
    /** Tickets shown on one page. */
    public const PAGE_SIZE = 20;
    /** Values stored in the URL and in the default view setting. */
    private const VIEWS = ['active', 'archive', 'all'];

    /** Labels used by both the admin setting and the navigation links. */
    public static function views(): array {
        $views = [];
        foreach (self::VIEWS as $view) {
            $views[$view] = get_string('ticketview' . $view, 'local_supportdesk');
        }
        return $views;
    }

    /** Normalise the view independently of any filters. */
    public static function view(string $requested): string {
        if (in_array($requested, self::VIEWS, true)) {
            return $requested;
        }
        $default = get_config('local_supportdesk', 'defaultview');
        return in_array($default, self::VIEWS, true) ? $default : 'active';
    }

    /** Count tickets before any search criteria. Empty departments remain limited to authorised support staff. */
    public static function departments(): array {
        global $DB, $USER;
        [$where, $params] = access::visibility_sql('t');
        $counts = $DB->get_records_sql("SELECT t.category_id,
                                               SUM(CASE WHEN t.status = 'closed' THEN 1 ELSE 0 END) AS closed,
                                               SUM(CASE WHEN t.status <> 'closed' THEN 1 ELSE 0 END) AS active
                                          FROM {local_supportdesk_tickets} t
                                         WHERE $where
                                      GROUP BY t.category_id", $params);
        $ids = array_keys($counts);
        if (access::can_manage()) {
            $ids = array_unique(array_merge($ids, department_team::category_ids((int)$USER->id)));
        }
        $table = 'local_supportdesk_categories';
        $categories = access::can_manage_all() ? $DB->get_records($table, null, 'title, id', 'id, title, color')
            : $DB->get_records_list($table, 'id', $ids, 'title, id', 'id, title, color');
        foreach (array_diff(array_keys($counts), array_keys($categories)) as $id) {
            $categories[$id] = (object)['id' => $id, 'title' => get_string('general', 'local_supportdesk'),
                'color' => '#64748b'];
        }
        foreach ($categories as $id => $category) {
            $category->active = (int)($counts[$id]->active ?? 0);
            $category->closed = (int)($counts[$id]->closed ?? 0);
        }
        return $categories;
    }

    /** Build the field definitions and validate the submitted selections against the visible choices. */
    public static function fields(string $view, array $categories): array {
        $string = static fn(string $id) => get_string($id, 'local_supportdesk');
        $any = ['' => $string('filterany')];
        $fields = [
            'q' => ['label' => $string('ticketquery'), 'value' => optional_param('q', '', PARAM_RAW_TRIMMED)],
            'searchin' => ['label' => $string('searchin'), 'group' => 'search',
                'options' => ['' => $string('searchtext'), 'subject' => $string('title'),
                    'issue' => $string('ticket_description_label'), 'replies' => $string('searchreplies'),
                    'id' => $string('id')]],
        ];
        if ($view !== 'archive') {
            $statuses = $any;
            foreach (access::STATUSES as $status) {
                if ($status !== 'closed' || $view === 'all') {
                    $statuses[$status] = badges::status($status)['label'];
                }
            }
            $fields['status'] = ['label' => $string('status'), 'options' => $statuses];
        }
        $priorities = $any;
        foreach (access::PRIORITIES as $priority) {
            $priorities[$priority] = badges::priority($priority)['label'];
        }
        $fields['priority'] = ['label' => $string('priority'), 'options' => $priorities];
        $departments = $any;
        $colours = [];
        foreach ($categories as $category) {
            $key = 'd' . $category->id;
            $departments[$key] = $category->title;
            $colours[$key] = badges::department_colours($category->color ?? '#64748b');
        }
        $fields['department'] = ['label' => $string('department_column'), 'options' => $departments, 'colours' => $colours];
        if (access::can_manage()) {
            $fields['assignment'] = ['label' => $string('assigned_to'), 'options' => $any + [
                'mine' => $string('assigned_to_me'), 'unassigned' => $string('unassigned')]];
        }
        foreach ($fields as $name => $field) {
            if (isset($field['options'])) {
                $value = optional_param($name, '', PARAM_RAW_TRIMMED);
                $fields[$name]['value'] = isset($field['options'][$value]) ? $value : '';
            }
        }
        return $fields;
    }

    /** Match literal text in the selected public fields, with exact numeric ticket IDs. */
    private static function text_sql(string $term, string $field): array {
        global $DB;
        $id = preg_match('/^#?([0-9]+)$/D', $term, $matches);
        if ($field === 'id' || ($field === '' && $id && $term[0] === '#')) {
            return $id ? ['t.id = :ticketnumber', ['ticketnumber' => (int)$matches[1]]] : ['1 = 0', []];
        }
        $like = '%' . $DB->sql_like_escape($term) . '%';
        $clauses = [];
        $params = [];
        if ($field === '' && $id) {
            $clauses[] = 't.id = :ticketnumber';
            $params['ticketnumber'] = (int)$matches[1];
        }
        foreach (['subject' => 't.title', 'issue' => 't.description', 'replies' => 'r.message'] as $name => $column) {
            if ($field !== '' && $field !== $name) {
                continue;
            }
            $match = $DB->sql_like($column, ':text' . $name, false);
            $params['text' . $name] = $like;
            $clauses[] = $name === 'replies'
                ? "EXISTS (SELECT 1 FROM {local_supportdesk_replies} r WHERE r.ticket_id = t.id AND $match)"
                : $match;
        }
        return [$clauses ? '(' . implode(' OR ', $clauses) . ')' : '1 = 0', $params];
    }

    /** Apply all criteria before counting and paging. No internal comments or staff logs participate. */
    public static function results(string $view, array $filters, int $page): array {
        global $DB, $USER;
        [$where, $params] = access::visibility_sql('t');
        $conditions = ["($where)"];
        if ($view !== 'all') {
            $conditions[] = $view === 'archive' ? "t.status = 'closed'" : "t.status <> 'closed'";
        }
        foreach (['status', 'priority'] as $column) {
            if (($filters[$column] ?? '') !== '') {
                $conditions[] = 't.' . $column . ' = :' . $column;
                $params[$column] = $filters[$column];
            }
        }
        if (!empty($filters['department'])) {
            $conditions[] = 't.category_id = :department';
            $params['department'] = (int)substr($filters['department'], 1);
        }
        if (access::can_manage()) {
            if (($filters['assignment'] ?? '') === 'mine') {
                $conditions[] = 't.assigned_to = :mine';
                $params['mine'] = $USER->id;
            } else if (($filters['assignment'] ?? '') === 'unassigned') {
                $conditions[] = '(t.assigned_to IS NULL OR t.assigned_to = 0)';
            }
        }
        if (($filters['q'] ?? '') !== '') {
            [$text, $values] = self::text_sql($filters['q'], $filters['searchin'] ?? '');
            $conditions[] = $text;
            $params += $values;
        }
        $where = implode(' AND ', $conditions);
        $total = $DB->count_records_sql("SELECT COUNT(*) FROM {local_supportdesk_tickets} t WHERE $where", $params);
        $page = max(0, min($page, (int)ceil($total / self::PAGE_SIZE) - 1));
        $sql = "SELECT t.id, t.title, t.status, t.priority, t.assigned_to, t.created_at, t.category_id, t.userid,
                       c.title AS category_title, c.color AS category_color
                  FROM {local_supportdesk_tickets} t
             LEFT JOIN {local_supportdesk_categories} c ON c.id = t.category_id
                 WHERE $where
              ORDER BY t.created_at DESC, t.id DESC";
        $tickets = $total ? $DB->get_records_sql($sql, $params, $page * self::PAGE_SIZE, self::PAGE_SIZE) : [];
        return [$tickets, $total, $page];
    }
}
