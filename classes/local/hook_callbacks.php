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

namespace assignfeedback_aidraft\local;

use core_course\hook\after_form_definition;
use core_course\hook\after_form_definition_after_data;
use core_course\hook\after_form_submission;

/**
 * Adds the per-course "AI feedback drafts" switch to the standard course settings form.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** @var string Form element name. */
    public const FIELD = 'assignfeedback_aidraft_enabled';

    /**
     * Add the switch to the course form (only for users who may change it).
     *
     * @param after_form_definition $hook
     */
    public static function course_form_definition(after_form_definition $hook): void {
        if (!has_capability('assignfeedback/aidraft:managecourse', $hook->formwrapper->get_context())) {
            return;
        }
        $mform = $hook->mform;
        $mform->addElement(
            'header',
            'assignfeedback_aidraft_header',
            get_string('coursesetting:header', 'assignfeedback_aidraft')
        );
        $mform->addElement(
            'advcheckbox',
            self::FIELD,
            get_string('coursesetting:enabled', 'assignfeedback_aidraft'),
            get_string('coursesetting:enabled_label', 'assignfeedback_aidraft')
        );
        $mform->addHelpButton(self::FIELD, 'coursesetting:enabled', 'assignfeedback_aidraft');
        $mform->setType(self::FIELD, PARAM_BOOL);
        $mform->setDefault(self::FIELD, (int) get_config('assignfeedback_aidraft', 'coursedefault'));
    }

    /**
     * Load the current value for an existing course.
     *
     * @param after_form_definition_after_data $hook
     */
    public static function course_form_definition_after_data(after_form_definition_after_data $hook): void {
        $mform = $hook->mform;
        if (!$mform->elementExists(self::FIELD)) {
            return;
        }
        $course = $hook->formwrapper->get_course();
        if (!empty($course->id) && $course->id != SITEID) {
            $mform->setDefault(self::FIELD, (int) course_settings::is_enabled((int) $course->id));
        }
    }

    /**
     * Save the switch. The field is only present when the form defined it (capability checked there).
     *
     * @param after_form_submission $hook
     */
    public static function course_form_submission(after_form_submission $hook): void {
        global $USER;
        $data = $hook->get_data();
        if (!property_exists($data, self::FIELD) || empty($data->id)) {
            return;
        }
        course_settings::set_enabled((int) $data->id, (bool) $data->{self::FIELD}, (int) $USER->id);
    }
}
