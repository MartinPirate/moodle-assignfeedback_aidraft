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

namespace assignfeedback_aidraft\external;

use assignfeedback_aidraft\local\drafter;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * AJAX: generate an AI feedback draft for one student.
 *
 * Returns the draft to the browser only; nothing is saved to the student's feedback.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_draft extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Assignment course module id'),
            'userid' => new external_value(PARAM_INT, 'Student user id'),
        ]);
    }

    /**
     * Generate the draft.
     *
     * @param int $cmid
     * @param int $userid
     * @return array
     */
    public static function execute(int $cmid, int $userid): array {
        global $USER, $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        ['cmid' => $cmid, 'userid' => $userid] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'userid' => $userid]
        );

        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/assign:grade', $context);
        require_capability('assignfeedback/aidraft:generate', $context);

        $assign = new \assign($context, $cm, $course);
        $result = (new drafter($assign))->generate($userid, (int) $USER->id);
        $draft = $result['draft'];

        return [
            'html' => $draft->to_html(),
            'logid' => $result['logid'],
            'truncated' => $result['truncated'],
            'wordcount' => $draft->word_count(),
            'sources' => $result['sources'],
            'model' => (string) ($result['model'] ?? ''),
            'structured' => $draft->structured,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'html' => new external_value(PARAM_RAW, 'Draft as HTML for the feedback editor (escaped)'),
            'logid' => new external_value(PARAM_INT, 'Audit log id of this generation'),
            'truncated' => new external_value(PARAM_BOOL, 'Whether the submission was truncated before sending'),
            'wordcount' => new external_value(PARAM_INT, 'Words in the draft'),
            'sources' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Source description')),
            'model' => new external_value(PARAM_TEXT, 'Model reported by the provider'),
            'structured' => new external_value(PARAM_BOOL, 'Whether the reply followed the requested structure'),
        ]);
    }
}
