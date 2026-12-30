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
 * AI-assisted feedback: assignment feedback plugin class.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use assignfeedback_aidraft\local\audit_log;
use assignfeedback_aidraft\local\drafter;
use assignfeedback_aidraft\local\prompt_builder;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

/**
 * Feedback plugin that lets a tutor start from an AI draft, and never shows unreviewed AI text to students.
 *
 * Release rule (the human-in-the-loop guarantee):
 *  - Feedback typed by hand (no AI draft involved) is shown to the student like normal comments.
 *  - Feedback that started from an AI draft is hidden from the student, the gradebook and exports
 *    until a tutor ticks "I have reviewed this feedback" and saves. That release is audited.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_feedback_aidraft extends assign_feedback_plugin {
    /** @var string Feedback table. */
    public const TABLE = 'assignfeedback_aidraft';
    /** @var string Editor element base name. */
    public const EDITOR = 'assignfeedbackaidraft';
    /** @var string Hidden element carrying the audit id of the inserted draft. */
    public const LOGID = 'assignfeedbackaidraft_logid';
    /** @var string Review/release checkbox. */
    public const RELEASE = 'assignfeedbackaidraft_release';

    /**
     * Plugin name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', 'assignfeedback_aidraft');
    }

    /**
     * Feedback record for a grade.
     *
     * @param int $gradeid
     * @return stdClass|false
     */
    public function get_feedback_record(int $gradeid) {
        global $DB;
        return $DB->get_record(self::TABLE, ['grade' => $gradeid]);
    }

    /**
     * Editor options (no embedded files: keeps privacy/export simple).
     *
     * @return array
     */
    protected function get_editor_options(): array {
        return [
            'maxfiles' => 0,
            'context' => $this->assignment->get_context(),
            'autosave' => false,
        ];
    }

    /**
     * Grading form elements: the draft panel, the editor, the review checkbox.
     *
     * @param stdClass|null $grade
     * @param MoodleQuickForm $mform
     * @param stdClass $data
     * @param int $userid Student.
     * @return bool
     */
    public function get_form_elements_for_user($grade, MoodleQuickForm $mform, stdClass $data, $userid) {
        global $OUTPUT, $PAGE, $USER;

        $record = $grade ? $this->get_feedback_record((int) $grade->id) : false;

        // Re-display posted values when validation failed, otherwise the stored ones.
        if (!empty($data->{self::EDITOR . '_editor'}['text'])) {
            $text = $data->{self::EDITOR . '_editor'}['text'];
            $format = $data->{self::EDITOR . '_editor'}['format'];
        } else {
            $text = $record ? (string) $record->feedbacktext : '';
            $format = $record ? (int) $record->feedbackformat : FORMAT_HTML;
        }
        $data->{self::EDITOR . '_editor'} = ['text' => $text, 'format' => $format];

        $drafter = new drafter($this->assignment);
        $reason = $drafter->get_unavailable_reason((int) $USER->id);
        $pending = $record && $record->aiassisted && !$record->released;
        $config = prompt_builder::from_config();
        $context = $this->assignment->get_context();

        $trail = [];
        if (has_capability('assignfeedback/aidraft:viewlog', $context)) {
            foreach (audit_log::get_trail((int) $this->assignment->get_instance()->id, (int) $userid, 5) as $row) {
                $trail[] = [
                    'label' => get_string('trail:' . $row->action, 'assignfeedback_aidraft', (object) [
                        'name' => fullname($row),
                        'ratio' => $row->editratio ?? 0,
                    ]),
                    'time' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                    'icon' => match ($row->action) {
                        audit_log::GENERATED => 'fa-wand-magic-sparkles',
                        audit_log::ACCEPTED => 'fa-circle-check',
                        default => 'fa-triangle-exclamation',
                    },
                    'isfailed' => $row->action === audit_log::FAILED,
                    'isaccepted' => $row->action === audit_log::ACCEPTED,
                ];
            }
        }

        $panel = [
            'uniqid' => html_writer::random_id('aidraft'),
            'cmid' => (int) $this->assignment->get_course_module()->id,
            'userid' => (int) $userid,
            'tutorid' => (int) $USER->id,
            'available' => $reason === null,
            'reason' => $reason !== null ? get_string($reason . ':short', 'assignfeedback_aidraft') : '',
            'policyaccepted' => $reason === null && $drafter->has_accepted_policy((int) $USER->id),
            'pending' => $pending,
            'released' => $record && $record->aiassisted && $record->released,
            'wordlimit' => $config->get_wordlimit(),
            'tone' => get_string('tone:' . $config->get_tone(), 'assignfeedback_aidraft'),
            'trail' => $trail,
            'hastrail' => !empty($trail),
        ];
        $mform->addElement('html', $OUTPUT->render_from_template('assignfeedback_aidraft/panel', $panel));

        $mform->addElement(
            'editor',
            self::EDITOR . '_editor',
            $this->get_name(),
            ['rows' => 12],
            $this->get_editor_options()
        );
        $mform->setType(self::EDITOR . '_editor', PARAM_RAW);

        $mform->addElement('hidden', self::LOGID, 0);
        $mform->setType(self::LOGID, PARAM_INT);

        $mform->addElement(
            'advcheckbox',
            self::RELEASE,
            '',
            get_string('release:label', 'assignfeedback_aidraft'),
            ['class' => 'assignfeedback_aidraft-release']
        );
        $mform->addHelpButton(self::RELEASE, 'release:label', 'assignfeedback_aidraft');
        $mform->setType(self::RELEASE, PARAM_BOOL);
        $mform->setDefault(self::RELEASE, $record ? (int) $record->released : 0);

        $PAGE->requires->js_call_amd('assignfeedback_aidraft/draft', 'init');
        return true;
    }

    /**
     * Has the feedback changed?
     *
     * @param stdClass $grade
     * @param stdClass $data
     * @return bool
     */
    public function is_feedback_modified(stdClass $grade, stdClass $data) {
        $record = $this->get_feedback_record((int) $grade->id);
        $old = $record ? (string) $record->feedbacktext : '';
        $new = (string) ($data->{self::EDITOR . '_editor'}['text'] ?? '');
        $oldrelease = $record ? (int) $record->released : 0;
        $newrelease = (int) !empty($data->{self::RELEASE});
        return trim($old) !== trim($new) || $oldrelease !== $newrelease || !empty($data->{self::LOGID});
    }

    /**
     * Save the feedback and apply the release rule.
     *
     * @param stdClass $grade
     * @param stdClass $data
     * @return bool
     */
    public function save(stdClass $grade, stdClass $data) {
        global $DB, $USER;

        $assignid = (int) $this->assignment->get_instance()->id;
        $studentid = (int) $grade->userid;
        $editor = $data->{self::EDITOR . '_editor'} ?? ['text' => '', 'format' => FORMAT_HTML];
        $text = trim((string) ($editor['text'] ?? ''));
        $format = (int) ($editor['format'] ?? FORMAT_HTML);
        $logid = (int) ($data->{self::LOGID} ?? 0);
        $wantrelease = !empty($data->{self::RELEASE});
        $now = \core\di::get(\core\clock::class)->time();

        $transaction = $DB->start_delegated_transaction();
        $record = $this->get_feedback_record((int) $grade->id);
        $wasreleased = $record && $record->released;

        // Only trust a log id that belongs to this assignment and student.
        $generated = $logid ? audit_log::get_generated($logid, $assignid, $studentid) : null;
        $aiassisted = ($record && $record->aiassisted) || $generated !== null;
        if ($text === '' || html_is_blank($text)) {
            // Clearing the box resets the draft state.
            $aiassisted = false;
            $text = '';
        }
        $released = $aiassisted ? $wantrelease : $text !== '';

        $new = (object) [
            'assignment' => $assignid,
            'grade' => (int) $grade->id,
            'feedbacktext' => $text,
            'feedbackformat' => $format,
            'aiassisted' => (int) $aiassisted,
            'released' => (int) $released,
            'reviewedby' => $record->reviewedby ?? null,
            'timereviewed' => $record->timereviewed ?? null,
            'timemodified' => $now,
        ];
        $newlyaccepted = $aiassisted && $released && (!$wasreleased || $generated !== null);
        if ($newlyaccepted) {
            $new->reviewedby = (int) $USER->id;
            $new->timereviewed = $now;
        }
        if ($record) {
            $new->id = $record->id;
            $DB->update_record(self::TABLE, $new);
        } else {
            $new->id = $DB->insert_record(self::TABLE, $new);
        }

        if ($newlyaccepted) {
            $source = $generated ?? audit_log::get_latest_generated($assignid, $studentid);
            $ratio = $source ? audit_log::edit_ratio((string) $source->generatedtext, html_to_text($text, 0, false)) : null;
            $acceptid = audit_log::record_accepted(
                $assignid,
                $studentid,
                (int) $USER->id,
                $source ? (int) $source->id : null,
                $ratio
            );
            \assignfeedback_aidraft\event\draft_accepted::create([
                'context' => $this->assignment->get_context(),
                'objectid' => $acceptid,
                'relateduserid' => $studentid,
                'other' => ['editratio' => $ratio],
            ])->trigger();
        }
        $transaction->allow_commit();
        return true;
    }

    /**
     * Text visible to the student, or '' if nothing has been released.
     *
     * @param stdClass $grade
     * @return string
     */
    protected function get_released_text(stdClass $grade): string {
        $record = $this->get_feedback_record((int) $grade->id);
        if (!$record || !$record->released || trim((string) $record->feedbacktext) === '') {
            return '';
        }
        return format_text($record->feedbacktext, $record->feedbackformat, ['context' => $this->assignment->get_context()]);
    }

    /**
     * Summary for the grading table / student view.
     *
     * Graders also see unreleased AI drafts, clearly badged; students never do.
     *
     * @param stdClass $grade
     * @param bool $showviewlink
     * @return string
     */
    public function view_summary(stdClass $grade, &$showviewlink) {
        $text = $this->get_released_text($grade);
        if ($text === '' && has_capability('mod/assign:grade', $this->assignment->get_context())) {
            $record = $this->get_feedback_record((int) $grade->id);
            if ($record && $record->aiassisted && !$record->released) {
                $showviewlink = false;
                return html_writer::span(
                    get_string('status:pending', 'assignfeedback_aidraft'),
                    'badge bg-warning text-dark'
                );
            }
        }
        $short = shorten_text($text, 140);
        $showviewlink = $short !== $text;
        return $short;
    }

    /**
     * Full feedback for the student.
     *
     * @param stdClass $grade
     * @return string
     */
    public function view(stdClass $grade) {
        return $this->get_released_text($grade);
    }

    /**
     * Empty unless released, so unreviewed AI text is never shown, pushed or exported.
     *
     * @param stdClass $grade
     * @return bool
     */
    public function is_empty(stdClass $grade) {
        return $this->get_released_text($grade) === '';
    }

    /**
     * Gradebook feedback text (only when this plugin is the gradebook feedback source).
     *
     * @param stdClass $grade
     * @return string
     */
    public function text_for_gradebook(stdClass $grade) {
        $record = $this->get_feedback_record((int) $grade->id);
        return ($record && $record->released) ? (string) $record->feedbacktext : '';
    }

    /**
     * Gradebook feedback format.
     *
     * @param stdClass $grade
     * @return int
     */
    public function format_for_gradebook(stdClass $grade) {
        $record = $this->get_feedback_record((int) $grade->id);
        return $record ? (int) $record->feedbackformat : FORMAT_HTML;
    }

    /**
     * Editor fields for web services / batch tools.
     *
     * @return array
     */
    public function get_editor_fields() {
        return ['aidraft' => get_string('pluginname', 'assignfeedback_aidraft')];
    }

    /**
     * Editor text for a grade.
     *
     * @param string $name
     * @param int $gradeid
     * @return string
     */
    public function get_editor_text($name, $gradeid) {
        if ($name !== 'aidraft') {
            return '';
        }
        $record = $this->get_feedback_record((int) $gradeid);
        return $record ? (string) $record->feedbacktext : '';
    }

    /**
     * Grading-form web service parameters.
     *
     * @return array
     */
    public function get_external_parameters() {
        return [
            self::EDITOR . '_editor' => new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'The text for this feedback.'),
                'format' => new external_value(PARAM_INT, 'The format for this feedback'),
            ], 'Editor structure', VALUE_OPTIONAL),
            self::LOGID => new external_value(PARAM_INT, 'Audit id of the AI draft inserted', VALUE_OPTIONAL),
            self::RELEASE => new external_value(PARAM_BOOL, 'Tutor reviewed and releases the feedback', VALUE_OPTIONAL),
        ];
    }

    /**
     * Remove all data for this assignment.
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;
        $assignid = (int) $this->assignment->get_instance()->id;
        $DB->delete_records(self::TABLE, ['assignment' => $assignid]);
        audit_log::delete_for_assignment($assignid);
        return true;
    }

    /**
     * Plugin config for web services.
     *
     * @return array
     */
    public function get_config_for_external() {
        return (array) $this->get_config();
    }
}
