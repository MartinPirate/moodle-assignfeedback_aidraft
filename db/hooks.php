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
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.


/**
 * Hook callbacks for assignfeedback_aidraft.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core_course\hook\after_form_definition::class,
        'callback' => [\assignfeedback_aidraft\local\hook_callbacks::class, 'course_form_definition'],
    ],
    [
        'hook' => \core_course\hook\after_form_definition_after_data::class,
        'callback' => [\assignfeedback_aidraft\local\hook_callbacks::class, 'course_form_definition_after_data'],
    ],
    [
        'hook' => \core_course\hook\after_form_submission::class,
        'callback' => [\assignfeedback_aidraft\local\hook_callbacks::class, 'course_form_submission'],
    ],
];
