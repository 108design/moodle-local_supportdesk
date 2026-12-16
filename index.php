<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Index page for the Ticket System with Pagination.
 *
 * @package    local_supportdesk
 * @copyright  2026 learn-ix support@learn-ix.com
 * Modified 2026-10-03 by 108design: Supportdesk consolidation.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_supportdesk\local\access;
use local_supportdesk\local\ticket_editor;
use local_supportdesk\local\presentation;
use local_supportdesk\local\ticket_search;
use local_supportdesk\output\search_bar;

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');
defined('MOODLE_INTERNAL') || die();
global $DB, $USER, $PAGE, $OUTPUT;
\local_supportdesk\local\visitor_access::require_user(new moodle_url('/local/supportdesk/index.php'));
$context = context_system::instance();
$PAGE->set_context($context);
$outcome = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quickedit'])) {
    require_sesskey();
    try {
        ticket_editor::change(required_param('quickedit', PARAM_INT), required_param('editfield', PARAM_ALPHANUMEXT),
            required_param('editvalue', PARAM_RAW), required_param('revision', PARAM_ALPHANUM));
        $outcome = 'saved';
    } catch (\moodle_exception $e) {
        if ($e->errorcode !== 'editconflict') {
            throw $e;
        }
        $outcome = 'conflict';
    }
}
$view = ticket_search::view(optional_param('view', '', PARAM_ALPHA));
$base = new moodle_url('/local/supportdesk/index.php', ['view' => $view]);
$canmanage = access::can_manage();
$teamview = $canmanage && !access::can_manage_all();
$categories = ticket_search::departments();
$fields = ticket_search::fields($view, $categories);
$filters = array_filter(array_map(static fn(array $field) => $field['value'], $fields), 'strlen');
[$tickets, $totalcount, $page] = ticket_search::results($view, $filters, optional_param('page', 0, PARAM_INT));
$url = new moodle_url($base, $filters);
$PAGE->set_url($url, ['page' => $page]);
$PAGE->set_title(get_string('pluginname', 'local_supportdesk'));
$PAGE->set_heading(get_string('pluginname', 'local_supportdesk'));
presentation::setup();
$PAGE->requires->css(new moodle_url('/local/supportdesk/styles/search_bar.css',
    ['v' => (int)get_config('local_supportdesk', 'version')]));

$hasmyassignment = false;
$assignedusersids = [];
foreach ($tickets as $ticket) {
    if (!empty($ticket->assigned_to)) {
        $assignedusersids[$ticket->assigned_to] = $ticket->assigned_to;
    }
    if ($ticket->assigned_to == $USER->id) {
        $hasmyassignment = true;
    }
}

$assignedusers = [];
if (!empty($assignedusersids)) {
    list($inorsql, $inparams) = $DB->get_in_or_equal($assignedusersids);
    $userfields = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename';
    $assignedusers = $DB->get_records_select('user', "id $inorsql", $inparams, '', $userfields);
}

$ticketsdata = [];
$lastactivity = \local_supportdesk\local\ticket_activity::latest($tickets);

foreach ($tickets as $ticket) {
    $editable = access::can_manage_ticket($ticket);
    $isactionneeded = $ticket->status === 'student reply' && $editable;

    $assignedname = '-';
    if (!empty($ticket->assigned_to) && isset($assignedusers[$ticket->assigned_to])) {
        $assignedname = fullname($assignedusers[$ticket->assigned_to]);
    }

    $statusstr = str_replace(' ', '_', $ticket->status);
    $statustranslated = get_string('status_' . $statusstr, 'local_supportdesk');
    $viewurl = new moodle_url('/local/supportdesk/view.php', ['id' => $ticket->id]);

    $ticketsdata[] = [
        'id'               => $ticket->id,
        'editable'         => $editable,
        'revision'         => $editable ? ticket_editor::revision($ticket) : '',
        'rawstatus'        => $ticket->status,
        'rawpriority'      => $ticket->priority,
        'departmentid'     => $ticket->category_id,
        'assigneeid'       => (int)$ticket->assigned_to,
        'assignmentkey'    => 'people' . (ticket_editor::can_move() ? 0 : $ticket->category_id),
        'title'            => $ticket->title,
        'priority'         => get_string('priority_' . $ticket->priority, 'local_supportdesk'),
        'status'           => $statustranslated,
        'category_title'   => $ticket->category_title ?: get_string('general', 'local_supportdesk'),
        'created_at'       => \local_supportdesk\local\presentation::date($ticket->created_at),
        'lastactivity'     => \local_supportdesk\local\presentation::date($lastactivity[$ticket->id]),
        'status_badge'     => \local_supportdesk\local\badges::status($ticket->status),
        'priority_badge'   => \local_supportdesk\local\badges::priority($ticket->priority),
        'category_badge'   => \local_supportdesk\local\badges::department($ticket->category_title ?: get_string('general', 'local_supportdesk'), $ticket->category_color ?? '#64748b'),
        'assigned_to'      => $assignedname,
        'view_url'         => $viewurl->out(false),
        'is_action_needed' => $isactionneeded,
        'is_assigned_to_me' => ($ticket->assigned_to == $USER->id)
    ];
}

$categoriesdata = [];
$sidebars = [];
$statistics = [];
if ($canmanage) {
    $active = array_sum(array_column($categories, 'active'));
    $closed = array_sum(array_column($categories, 'closed'));
    $statistics = presentation::statistics(['total' => $active + $closed, 'open' => $active, 'closed' => $closed]);
    foreach ($categories as $cat) {
        $categoriesdata[] = [
            'badge' => \local_supportdesk\local\badges::department($cat->title, $cat->color ?? '#64748b'),
            'statistics' => presentation::statistics(['open' => $cat->active, 'closed' => $cat->closed], (int)$cat->id),
        ];
    }
    $sidebars = ['statistics' => 'all_tickets_stats', 'department_statistics' => 'support_departments'];
}

$views = [];
foreach (ticket_search::views() as $key => $label) {
    $criteria = $filters;
    if ($key === 'archive' || ($key === 'active' && ($criteria['status'] ?? '') === 'closed')) {
        unset($criteria['status']);
    }
    $views[] = [
        'label' => $label,
        'selected' => $key === $view,
        'url' => (new moodle_url($base, ['view' => $key] + $criteria))->out(false),
    ];
}

$menus = ticket_editor::menus($ticketsdata);
$templatedata = [
    'editmenus' => $menus,
    'editoutcome' => $outcome,
    'department_confirmation' => \local_supportdesk\local\department_content::take_confirmation(),
    'ticket_list_heading' => get_string($teamview ? 'team_tickets' : ($canmanage ? 'all_tickets' : 'my_tickets'),
        'local_supportdesk'),
    'searchbar' => search_bar::controls($base, $fields, 'supportdesk'),
    'searchhelp' => \local_supportdesk\local\admin_help::icon('search'),
    'views' => $views,
    'resultcount' => get_string($totalcount === 1 ? 'resultone' : 'resultmany', 'local_supportdesk', $totalcount),
    'filtered' => (bool)$filters,
    'statistics' => $statistics,
    'categories' => $categoriesdata,
    'tickets' => $ticketsdata,
    'paging' => $OUTPUT->paging_bar($totalcount, $page, ticket_search::PAGE_SIZE, $url),
    'show_assignment_column' => ($canmanage || $hasmyassignment),
];
presentation::page('index', $templatedata, $sidebars);
