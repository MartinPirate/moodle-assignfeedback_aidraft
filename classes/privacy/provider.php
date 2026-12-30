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

namespace assignfeedback_aidraft\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;
use mod_assign\privacy\useridlist;

/**
 * Privacy provider.
 *
 * Important: when a tutor clicks "Draft feedback", the student's submission text, the assignment
 * brief and the marking criteria are sent to the AI provider configured in Site administration >
 * AI (via core_ai). That transfer is declared here as an external location.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \mod_assign\privacy\assignfeedback_provider,
    \mod_assign\privacy\assignfeedback_user_provider {
    /** @var string Log table. */
    protected const LOG = 'assignfeedback_aidraft_log';
    /** @var string Feedback table. */
    protected const FEEDBACK = 'assignfeedback_aidraft';

    /**
     * Describe stored and transmitted data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(self::FEEDBACK, [
            'assignment' => 'privacy:metadata:assignmentid',
            'grade' => 'privacy:metadata:gradeid',
            'feedbacktext' => 'privacy:metadata:feedbacktext',
            'aiassisted' => 'privacy:metadata:aiassisted',
            'released' => 'privacy:metadata:released',
            'reviewedby' => 'privacy:metadata:reviewedby',
            'timereviewed' => 'privacy:metadata:timereviewed',
        ], 'privacy:metadata:feedback');

        $collection->add_database_table(self::LOG, [
            'assignment' => 'privacy:metadata:assignmentid',
            'studentid' => 'privacy:metadata:log:studentid',
            'userid' => 'privacy:metadata:log:userid',
            'action' => 'privacy:metadata:log:action',
            'generatedtext' => 'privacy:metadata:log:generatedtext',
            'editratio' => 'privacy:metadata:log:editratio',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');

        $collection->add_database_table('assignfeedback_aidraft_course', [
            'courseid' => 'privacy:metadata:course:courseid',
            'usermodified' => 'privacy:metadata:course:usermodified',
        ], 'privacy:metadata:course');

        $collection->add_external_location_link('aiprovider', [
            'submissiontext' => 'privacy:metadata:aiprovider:submissiontext',
            'assignmentbrief' => 'privacy:metadata:aiprovider:assignmentbrief',
            'criteria' => 'privacy:metadata:aiprovider:criteria',
        ], 'privacy:metadata:aiprovider');

        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        return $collection;
    }

    /**
     * Contexts where the user acted as the tutor (generated, released).
     *
     * @param int $userid
     * @param contextlist $contextlist
     */
    public static function get_context_for_userid_within_feedback(int $userid, contextlist $contextlist) {
        $sql = "SELECT ctx.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                  JOIN {" . self::LOG . "} l ON l.assignment = cm.instance
                 WHERE l.userid = :userid";
        $contextlist->add_from_sql($sql, ['modname' => 'assign', 'contextlevel' => CONTEXT_MODULE, 'userid' => $userid]);
    }

    /**
     * Students a tutor drafted feedback for.
     *
     * @param useridlist $useridlist
     */
    public static function get_student_user_ids(useridlist $useridlist) {
        $sql = "SELECT DISTINCT studentid AS id
                  FROM {" . self::LOG . "}
                 WHERE assignment = :assignid AND userid = :teacherid";
        $useridlist->add_from_sql($sql, ['assignid' => $useridlist->get_assignid(), 'teacherid' => $useridlist->get_teacherid()]);
    }

    /**
     * Users (tutors and students) with data in a context.
     *
     * @param \core_privacy\local\request\userlist $userlist
     */
    public static function get_userids_from_context(\core_privacy\local\request\userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $params = ['cmid' => $context->instanceid, 'modname' => 'assign'];
        $base = "FROM {" . self::LOG . "} l
                 JOIN {course_modules} cm ON cm.instance = l.assignment AND cm.id = :cmid
                 JOIN {modules} m ON m.id = cm.module AND m.name = :modname";
        $userlist->add_from_sql('userid', "SELECT l.userid $base", $params);
        $userlist->add_from_sql('studentid', "SELECT l.studentid $base", $params);
    }

    /**
     * Export feedback and audit rows for one grade.
     *
     * @param assign_plugin_request_data $exportdata
     */
    public static function export_feedback_user_data(assign_plugin_request_data $exportdata) {
        global $DB;
        $assign = $exportdata->get_assign();
        $grade = $exportdata->get_pluginobject();
        $context = $exportdata->get_context();
        $path = array_merge($exportdata->get_subcontext(), [get_string('privacy:path', 'assignfeedback_aidraft')]);

        $record = $DB->get_record(self::FEEDBACK, ['grade' => $grade->id]);
        $data = (object) [];
        if ($record && trim((string) $record->feedbacktext) !== '') {
            $data->feedbacktext = format_text($record->feedbacktext, $record->feedbackformat, ['context' => $context]);
            $data->aiassisted = transform::yesno($record->aiassisted);
            $data->released = transform::yesno($record->released);
            if ($record->timereviewed) {
                $data->timereviewed = transform::datetime($record->timereviewed);
            }
        }

        $logs = $DB->get_records(
            self::LOG,
            ['assignment' => $assign->get_instance()->id, 'studentid' => $grade->userid],
            'timecreated ASC, id ASC'
        );
        $teacher = $exportdata->get_user();
        $data->audit = [];
        foreach ($logs as $log) {
            if ($teacher && (int) $log->userid !== (int) $teacher->id) {
                continue; // Exporting for a tutor: only their own actions.
            }
            $data->audit[] = [
                'action' => $log->action,
                'generatedtext' => $log->generatedtext,
                'editratio' => $log->editratio,
                'timecreated' => transform::datetime($log->timecreated),
            ];
        }
        if (isset($data->feedbacktext) || $data->audit) {
            writer::with_context($context)->export_data($path, $data);
        }
    }

    /**
     * Delete everything in an assignment context.
     *
     * @param assign_plugin_request_data $requestdata
     */
    public static function delete_feedback_for_context(assign_plugin_request_data $requestdata) {
        global $DB;
        $assignid = $requestdata->get_assignid();
        $DB->delete_records(self::FEEDBACK, ['assignment' => $assignid]);
        $DB->delete_records(self::LOG, ['assignment' => $assignid]);
    }

    /**
     * Delete data for one grade.
     *
     * @param assign_plugin_request_data $requestdata
     */
    public static function delete_feedback_for_grade(assign_plugin_request_data $requestdata) {
        global $DB;
        $grade = $requestdata->get_pluginobject();
        $DB->delete_records(self::FEEDBACK, ['assignment' => $requestdata->get_assignid(), 'grade' => $grade->id]);
        $DB->delete_records(self::LOG, ['assignment' => $requestdata->get_assignid(), 'studentid' => $grade->userid]);
    }

    /**
     * Delete data for several grades (and the audit rows of those students).
     *
     * @param assign_plugin_request_data $deletedata
     */
    public static function delete_feedback_for_grades(assign_plugin_request_data $deletedata) {
        global $DB;
        $assignid = $deletedata->get_assignid();
        if (!empty($deletedata->get_gradeids())) {
            [$insql, $params] = $DB->get_in_or_equal($deletedata->get_gradeids(), SQL_PARAMS_NAMED);
            $params['assignment'] = $assignid;
            $DB->delete_records_select(self::FEEDBACK, "assignment = :assignment AND grade $insql", $params);
        }
        if (!empty($deletedata->get_userids())) {
            [$insql, $params] = $DB->get_in_or_equal($deletedata->get_userids(), SQL_PARAMS_NAMED);
            $params['assignment'] = $assignid;
            $DB->delete_records_select(self::LOG, "assignment = :assignment AND studentid $insql", $params);
        }
    }
}
