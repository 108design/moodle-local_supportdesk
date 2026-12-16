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
 * File documentation for amd/src/ticket_filter.js.
 *
 * @package   local_supportdesk
 * @copyright 2025 learn-ix support@learn-ix.com
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
// SPDX-License-Identifier: GPL-3.0-or-later; 108design, 2026-10-03.
export const attachTicketRows = () => {
    document.querySelectorAll('[data-ticket-row]').forEach(row => {
        if (row.dataset.linkInitialised) { return; } row.dataset.linkInitialised = '1';
        row.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey
                    || event.altKey || window.getSelection()?.toString()) { return; }
            if (event.target.closest('.supportdesk-actions, [data-no-row-link], a, button, input, select, textarea, label, [role="button"], [contenteditable]')) { return; }
            const link = row.querySelector('[data-ticket-link]');
            if (link) { window.location.assign(link.href); }
        });
    });
};
// Progressive enhancement: uneditable rows and pages without JS retain the original badge markup.
const initEditor = form => {
    const scope = form.closest('[data-search-bar-scope]');
    const results = scope.querySelector('[data-search-bar-results]');
    const notice = scope.querySelector('[data-edit-notice]');
    let popup;
    let trigger;
    let saving = false;
    const close = (restore = false) => {
        if (!popup) {
            return;
        }
        popup.remove();
        trigger.setAttribute('aria-expanded', 'false');
        if (restore) {
            trigger.focus({preventScroll: true});
        }
        popup = trigger = null;
    };
    const position = () => {
        if (!popup) {
            return;
        }
        const rect = trigger.getBoundingClientRect();
        const above = rect.top - 12;
        const below = window.innerHeight - rect.bottom - 12;
        popup.style.maxHeight = Math.max(above, below) + 'px';
        const {height, width} = popup.getBoundingClientRect();
        const left = getComputedStyle(trigger).direction === 'rtl' ? rect.right - width : rect.left;
        popup.style.left = Math.max(8, Math.min(left, window.innerWidth - width - 8)) + 'px';
        popup.style.top = (height <= below ? rect.bottom + 4 : rect.top - 4 - height) + 'px';
    };
    const enhance = () => {
        close();
        results.querySelectorAll('span[data-edit-field]').forEach(span => {
            const template = results.querySelector('template[data-edit-options="' + span.dataset.menu + '"]');
            if (!template || !Array.from(template.content.querySelectorAll('button'))
                    .some(option => option.value !== span.dataset.current)) {
                return;
            }
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'supportdesk-edit';
            Object.assign(button.dataset, span.dataset);
            const cell = span.closest('td');
            const heading = cell.closest('table').tHead.rows[0].cells[cell.cellIndex].textContent.trim();
            const label = [heading, span.textContent.trim(), span.closest('tr').dataset.reference].join(' · ');
            button.setAttribute('aria-label', label);
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-haspopup', 'dialog');
            button.append(...span.childNodes);
            span.replaceWith(button);
        });
    };
    const save = async(button, value, destination) => {
        const row = button.closest('[data-ticket-row]');
        const field = button.dataset.editField;
        const id = row.dataset.editId;
        if (saving || !row.isConnected || value === button.dataset.current) {
            return;
        }
        if (field === 'category_id' && !window.confirm(row.dataset.reference + ' · ' +
                button.textContent.trim() + ' → ' + destination + '\n\n' + results.dataset.confirm)) {
            return;
        }
        saving = true;
        const url = window.location.href;
        const table = results.querySelector('.table-responsive');
        const scroll = table.scrollLeft;
        const body = new URLSearchParams({quickedit: id, editfield: field, editvalue: value,
            revision: row.dataset.revision, sesskey: M.cfg.sesskey});
        notice.textContent = '';
        notice.className = '';
        results.setAttribute('aria-busy', 'true');
        results.inert = true;
        form.inert = true;
        let focus = button;
        try {
            const response = await fetch(url, {method: 'POST', credentials: 'same-origin', body, redirect: 'error'});
            if (!response.ok) {
                throw new Error();
            }
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.querySelector('[data-search-bar-scope="supportdesk"] [data-search-bar-results]');
            const outcome = fresh?.dataset.editOutcome;
            if (!['saved', 'conflict'].includes(outcome) || url !== window.location.href) {
                throw new Error();
            }
            document.querySelectorAll('[data-edit-stats]').forEach(block => {
                const replacement = page.querySelector('[data-edit-stats="' + block.dataset.editStats + '"]');
                block.replaceChildren(...(replacement?.childNodes || []));
            });
            results.replaceChildren(...fresh.childNodes);
            form.dispatchEvent(new CustomEvent('search-bar-updated'));
            results.querySelector('.table-responsive').scrollLeft = scroll;
            const updated = results.querySelector('[data-edit-id="' + id + '"]');
            focus = updated?.querySelector('button[data-edit-field="' + field + '"]') ||
                updated?.querySelector('[data-ticket-link]') || notice;
            if (outcome === 'conflict') {
                notice.className = 'alert alert-warning';
                notice.textContent = results.dataset.conflict;
            } else {
                notice.className = 'sr-only visually-hidden position-absolute';
                notice.textContent = results.dataset.saved;
                if (focus === notice) {
                    focus = results.querySelector('[data-ticket-view][aria-current]');
                }
            }
        } catch {
            notice.className = 'alert alert-danger';
            notice.textContent = results.dataset.failed;
        } finally {
            results.inert = false;
            form.inert = false;
            results.removeAttribute('aria-busy');
            saving = false;
            focus?.focus({preventScroll: true});
        }
    };
    const open = button => {
        if (trigger === button) {
            close(true);
            return;
        }
        close();
        trigger = button;
        const template = results.querySelector('template[data-edit-options="' + button.dataset.menu + '"]');
        popup = document.createElement('div');
        popup.className = 'supportdesk supportdesk-popup';
        popup.setAttribute('role', 'dialog');
        popup.setAttribute('aria-label', trigger.getAttribute('aria-label'));
        popup.append(template.content.cloneNode(true));
        const input = popup.querySelector('input');
        const options = Array.from(popup.querySelectorAll('button'));
        options.forEach(option => {
            const selected = option.value === button.dataset.current;
            if (option.hasAttribute('data-shortcut')) {
                option.hidden = selected;
            } else {
                if (selected && option.value === '0' && button.dataset.editField === 'assigned_to') {
                    option.firstChild.textContent = results.dataset.unassigned;
                }
                option.setAttribute('aria-pressed', String(selected));
            }
            option.addEventListener('click', () => {
                close(true);
                save(button, option.value, option.textContent.trim());
            });
        });
        input?.addEventListener('input', () => {
            const query = input.value.trim().toLocaleLowerCase();
            options.forEach(option => {
                option.hidden = (option.hasAttribute('data-shortcut') && option.value === button.dataset.current) ||
                    !option.textContent.toLocaleLowerCase().includes(query);
            });
            popup.querySelector('[data-empty]').hidden = options.some(option => !option.hidden);
            position();
        });
        popup.addEventListener('keydown', event => {
            const {key} = event;
            if (['Escape', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(key)) {
                event.stopPropagation();
            }
            if (key === 'Escape' || key === 'Tab') {
                if (key === 'Escape') {
                    event.preventDefault();
                }
                close(true);
                return;
            }
            const visible = options.filter(option => !option.hidden);
            if (!visible.length || (event.target === input && !['ArrowUp', 'ArrowDown', 'Enter'].includes(key))) {
                return;
            }
            const index = visible.indexOf(event.target);
            const last = visible.length - 1;
            const next = {ArrowDown: index === last ? 0 : index + 1, ArrowUp: index <= 0 ? last : index - 1,
                Home: 0, End: last};
            if (event.target === input && key === 'Enter') {
                event.preventDefault();
                visible[0].focus();
            } else if (Object.hasOwn(next, key)) {
                event.preventDefault();
                if (input && key === 'ArrowUp' && index === 0) {
                    input.focus();
                } else {
                    visible[next[key]].focus();
                }
            }
        });
        document.body.append(popup);
        trigger.setAttribute('aria-expanded', 'true');
        position();
        (input || popup.querySelector('[aria-pressed="true"]') || options[0]).focus();
    };
    results.addEventListener('click', event => {
        const button = event.target.closest('button[data-edit-field]');
        if (button && !saving && !results.hasAttribute('aria-busy')) {
            open(button);
        }
    });
    const outside = event => {
        if (popup && !popup.contains(event.target) && !trigger.contains(event.target)) {
            close();
        }
    };
    document.addEventListener('pointerdown', outside);
    document.addEventListener('focusin', outside);
    document.addEventListener('scroll', event => {
        if (popup && !popup.contains(event.target)) {
            position();
        }
    }, true);
    window.addEventListener('resize', position);
    form.addEventListener('search-bar-updated', enhance);
    enhance();
};


export const init = () => {
    attachTicketRows();
    const form = document.querySelector('[data-search-bar-scope="supportdesk"] form[data-search-bar]');
    if (!form || form.dataset.ticketSearchReady) {
        return;
    }
    form.dataset.ticketSearchReady = '1';
    initEditor(form);
    form.addEventListener('search-bar-updated', attachTicketRows);
    // Keep edits made during the search delay when switching views immediately.
    form.closest('[data-search-bar-scope]').addEventListener('click', event => {
        const link = event.target.closest('a[data-ticket-view]');
        if (!link) {
            return;
        }
        const target = new URL(link.href);
        const view = target.searchParams.get('view');
        for (const [name, value] of new FormData(form)) {
            if (name === 'view') {
                continue;
            }
            if (!value || (name === 'status' && (view === 'archive' || (view === 'active' && value === 'closed')))) {
                target.searchParams.delete(name);
            } else {
                target.searchParams.set(name, value);
            }
        }
        link.href = target.href;
    });
    require(['local_supportdesk/search_bar'], search => search.init(form));
};
