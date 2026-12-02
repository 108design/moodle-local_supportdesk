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
 * File documentation for classes/local/visitor_access.php.
 *
 * @package   local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
// SPDX-License-Identifier: GPL-3.0-or-later; Copyright 2026 Andreas Giesen, 108design.
namespace local_supportdesk\local;
defined('MOODLE_INTERNAL') || die();

/** Optional verified-email entry; authentication and accounts remain owned by auth_magiclink. */
class visitor_access {
    public static function availability(): array {
        global $CFG;
        $installed = (bool)get_config('auth_magiclink', 'version')
            && class_exists('\\auth_magiclink\\local\\magic_link_service');
        $activated = false;
        $reason = 'visitor_missing';
        if ($installed) {
            $reason = 'visitor_authdisabled';
            if (is_enabled_auth('magiclink')) {
                $reason = 'visitor_activationrequired';
                try {
                    if (!class_exists('\\auth_magiclink\\local\\licensing\\gate')
                            || \auth_magiclink\local\licensing\gate::allows()) {
                        $activated = true;
                        $newaccounts = get_config('auth_magiclink', 'allownewaccounts');
                        $reason = empty($CFG->authpreventaccountcreation) && ($newaccounts === false || !empty($newaccounts))
                            ? '' : 'visitor_newaccountsdisabled';
                    }
                } catch (\Throwable $e) {
                    $reason = 'visitor_unavailable';
                }
            }
        }
        return ['installed' => $installed, 'activated' => $activated, 'ready' => $reason === '', 'reason' => $reason];
    }

    /** Whether the installed provider is enabled and permits login, including legacy activation rules. */
    public static function is_activated(): bool {
        return static::availability()['activated'];
    }

    public static function enabled(): bool {
        return get_config('local_supportdesk', 'enabled') !== '0'
            && visitor_mode::selected() === 'magiclink'
            && static::availability()['ready'];
    }

    /** Allow only read-only Supportdesk destinations; discard action/query payloads. */
    public static function target(string $raw): \moodle_url {
        $parts = parse_url($raw);
        if (!$parts || isset($parts['host']) || isset($parts['scheme']) || str_contains($raw, '\\')) {
            return new \moodle_url('/local/supportdesk/add.php');
        }
        $base = '/local/supportdesk/';
        $path = $parts['path'] ?? '';
        if ($path === $base . 'index.php') {return new \moodle_url($path);}
        if ($path === $base . 'add.php') {
            parse_str($parts['query'] ?? '', $query);
            $params = [];
            if (isset($query['department']) && is_string($query['department'])
                    && ctype_digit($query['department']) && (int)$query['department'] > 0) {
                $params['department'] = (int)$query['department'];
                if (($query['locked'] ?? '') === '1') {$params['locked'] = 1;}
            }
            return new \moodle_url($path, $params);
        }
        if ($path === $base . 'view.php') {
            parse_str($parts['query'] ?? '', $query);
            if (isset($query['id']) && is_string($query['id']) && ctype_digit($query['id']) && (int)$query['id'] > 0) {
                return new \moodle_url($path, ['id' => (int)$query['id']]);
            }
        }
        return new \moodle_url('/local/supportdesk/add.php');
    }

    public static function require_user(\moodle_url $target): void {
        access::require_enabled();
        if ((!isloggedin() || isguestuser()) && basename($target->get_path()) === 'add.php') {
            $params = $target->params();
            $selection = new department_selection((int)($params['department'] ?? 0), !empty($params['locked']));
            if ($selection->requires_login()) {
                global $SESSION;
                $SESSION->wantsurl = $target->out(false);
                redirect(get_login_url());
            }
        }
        if ((!isloggedin() || isguestuser()) && public_intake::enabled()) {
            if (basename($target->get_path()) === 'add.php') {
                redirect(new \moodle_url('/local/supportdesk/public.php', $target->params()));
            }
            redirect(new \moodle_url('/local/supportdesk/entry.php', ['next' => $target->out_as_local_url(false)]));
        }
        if ((!isloggedin() || isguestuser()) && static::enabled()) {
            redirect(new \moodle_url('/local/supportdesk/entry.php', ['next' => $target->out_as_local_url(false)]));
        }
        require_login(null, false);
    }
}
