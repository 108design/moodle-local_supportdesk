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
 * @package local_supportdesk
 * @copyright 2026 Andreas Giesen, 108design
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Replace only guidance already formatted and access-filtered by the server. */
export const init = areas => {
    const select = document.querySelector('select[name="category_id"]');
    const region = document.querySelector('[data-supportdesk-department-intro]');
    if (!select || !region || region.dataset.initialised) {return;}
    region.dataset.initialised = '1';
    const intros = new Map(areas.map(area => [String(area.id), area.intro || '']));
    const update = () => {
        const html = intros.get(select.value) || '';
        region.innerHTML = html;
        region.hidden = !html;
    };
    select.addEventListener('change', update);
    update();
};
