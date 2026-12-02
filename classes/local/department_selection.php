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
 * Shared department selection and anonymous intake policy.
 *
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_supportdesk\local;

defined('MOODLE_INTERNAL') || die();

/** Shared department selection and anonymous intake policy. */
final class department_selection {
    /** A link can preselect a department or keep its form fixed to that department. */
    public function __construct(public readonly int $department = 0, public readonly bool $locked = false) {
        if ($department < 0 || ($locked && !$department)) {
            throw new \moodle_exception('department_unavailable', 'local_supportdesk');
        }
    }

    /** Read routing parameters separately from the form's category_id field. */
    public static function from_request(): self {
        return new self(optional_param('department', 0, PARAM_INT), optional_param('locked', false, PARAM_BOOL));
    }

    /** Keep only supported routing parameters in links and return URLs. */
    public function params(): array {
        return $this->department ? ['department' => $this->department] + ($this->locked ? ['locked' => 1] : []) : [];
    }

    /** Destination within this plugin. */
    public function url(string $page = 'add.php'): \moodle_url {
        return new \moodle_url('/local/supportdesk/' . $page, $this->params());
    }

    /** Reject unknown and unavailable departments without disclosing their names. */
    public static function require_category(int $id, bool $anonymous = false): \stdClass {
        global $DB;
        $category = $DB->get_record('local_supportdesk_categories', ['id' => $id]);
        if (!$category || ($anonymous && !empty($category->loginrequired))) {
            throw new \moodle_exception('department_unavailable', 'local_supportdesk');
        }
        return $category;
    }

    /** A protected direct link must use Moodle sign-in even when anonymous intake is enabled. */
    public function requires_login(): bool {
        return $this->department && !empty(self::require_category($this->department)->loginrequired);
    }

    /** Validate again on submission; a hidden/disabled field alone cannot enforce the choice. */
    public function submitted_category(int $categoryid, bool $anonymous = false): int {
        if ($this->locked && $categoryid !== $this->department) {
            throw new \moodle_exception('department_unavailable', 'local_supportdesk');
        }
        self::require_category($categoryid, $anonymous);
        return $categoryid;
    }

    /** Anonymous lists always exclude protected departments, including an authenticated intake caller. */
    public function context(int $selected = 0, bool $anonymous = false): array {
        global $DB;
        if ($this->department) {
            self::require_category($this->department, $anonymous);
        }
        $categories = $DB->get_records('local_supportdesk_categories', $anonymous ? ['loginrequired' => 0] : null,
            'title ASC');
        $choices = [];
        $intro = '';
        foreach ($categories as $category) {
            $selectedarea = (int)$category->id === ($selected ?: $this->department);
            $html = department_content::render($category->intro ?? '');
            $choices[] = ['id' => $category->id, 'title' => $category->title,
                'selected' => $selectedarea, 'intro' => $html];
            if ($selectedarea) {$intro = $html;}
        }
        return ['categories' => $choices, 'department_locked' => $this->locked,
            'department_intro' => $intro,
            'locked_department' => $this->locked ? $categories[$this->department] : null,
            'has_departments' => !empty($choices)];
    }
}
