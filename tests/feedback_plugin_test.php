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

namespace assignfeedback_aidraft;

use assignfeedback_aidraft\local\audit_log;
use assignfeedback_aidraft\local\drafter;
use assignfeedback_aidraft\tests\aidraft_test_trait;

#[\PHPUnit\Framework\Attributes\CoversClass(\assign_feedback_aidraft::class)]
/**
 * Tests for the human-in-the-loop release rule in the feedback plugin.
 *
 * @package    assignfeedback_aidraft
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \assign_feedback_aidraft
 */
final class feedback_plugin_test extends \advanced_testcase {
    use aidraft_test_trait;

    /**
     * Generate a draft for the student and return [plugin, grade, logid, draft html].
     *
     * @return array
     */
    protected function generated_draft(): array {
        [$assign, $course, $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'An essay about market entry.');
        $this->setUser($teacher);
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();
        $result = (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
        $grade = $assign->get_user_grade($student->id, true);
        $plugin = $assign->get_feedback_plugin_by_type('aidraft');
        return [$plugin, $grade, $result['logid'], $result['draft']->to_html(), $assign, $teacher, $student];
    }

    /**
     * Form data as the grading form would post it.
     *
     * @param string $text
     * @param int $logid
     * @param bool $release
     * @return \stdClass
     */
    protected function formdata(string $text, int $logid = 0, bool $release = false): \stdClass {
        return (object) [
            'assignfeedbackaidraft_editor' => ['text' => $text, 'format' => FORMAT_HTML],
            'assignfeedbackaidraft_logid' => $logid,
            'assignfeedbackaidraft_release' => (int) $release,
        ];
    }

    public function test_unreviewed_ai_draft_is_hidden_from_students_and_gradebook(): void {
        global $DB;
        $this->resetAfterTest();
        [$plugin, $grade, $logid, $html] = $this->generated_draft();

        $this->assertTrue($plugin->save($grade, $this->formdata($html, $logid, false)));

        $record = $plugin->get_feedback_record((int) $grade->id);
        $this->assertEquals(1, $record->aiassisted);
        $this->assertEquals(0, $record->released);
        $this->assertTrue($plugin->is_empty($grade));
        $this->assertSame('', $plugin->view($grade));
        $this->assertSame('', $plugin->text_for_gradebook($grade));
        $this->assertSame(0, $DB->count_records(audit_log::TABLE, ['action' => audit_log::ACCEPTED]));

        // Graders see a "not released" badge in the summary.
        $showlink = true;
        $this->assertStringContainsString(
            get_string('status:pending', 'assignfeedback_aidraft'),
            $plugin->view_summary($grade, $showlink)
        );
    }

    public function test_tutor_release_shows_feedback_and_audits_acceptance(): void {
        global $DB;
        $this->resetAfterTest();
        [$plugin, $grade, $logid, $html, $assign, $teacher, $student] = $this->generated_draft();
        $edited = str_replace('Cite at least two sources.', 'Cite at least two peer-reviewed sources (APA 7).', $html);
        $sink = $this->redirectEvents();

        $plugin->save($grade, $this->formdata($edited, $logid, true));

        $record = $plugin->get_feedback_record((int) $grade->id);
        $this->assertEquals(1, $record->released);
        $this->assertEquals($teacher->id, $record->reviewedby);
        $this->assertFalse($plugin->is_empty($grade));
        $this->assertStringContainsString('peer-reviewed sources', $plugin->view($grade));
        $this->assertStringContainsString('peer-reviewed sources', $plugin->text_for_gradebook($grade));

        $accepted = $DB->get_record(audit_log::TABLE, ['action' => audit_log::ACCEPTED], '*', MUST_EXIST);
        $this->assertEquals($logid, $accepted->draftlogid);
        $this->assertEquals($teacher->id, $accepted->userid);
        $this->assertEquals($student->id, $accepted->studentid);
        $this->assertGreaterThan(0, (int) $accepted->editratio);
        $this->assertLessThan(30, (int) $accepted->editratio);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\draft_accepted);
        $this->assertCount(1, $events);

        // Saving again without changes does not log a second acceptance.
        $plugin->save($grade, $this->formdata($edited, 0, true));
        $this->assertSame(1, $DB->count_records(audit_log::TABLE, ['action' => audit_log::ACCEPTED]));
    }

    public function test_release_can_be_withdrawn(): void {
        $this->resetAfterTest();
        [$plugin, $grade, $logid, $html] = $this->generated_draft();
        $plugin->save($grade, $this->formdata($html, $logid, true));
        $this->assertFalse($plugin->is_empty($grade));
        $plugin->save($grade, $this->formdata($html, 0, false));
        $this->assertTrue($plugin->is_empty($grade), 'AI-assisted feedback stays gated once marked as AI');
    }

    public function test_handwritten_feedback_needs_no_release_tick(): void {
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->setUser($teacher);
        $grade = $assign->get_user_grade($student->id, true);
        $plugin = $assign->get_feedback_plugin_by_type('aidraft');

        $plugin->save($grade, $this->formdata('<p>Well argued.</p>'));
        $record = $plugin->get_feedback_record((int) $grade->id);
        $this->assertEquals(0, $record->aiassisted);
        $this->assertEquals(1, $record->released);
        $this->assertStringContainsString('Well argued.', $plugin->view($grade));
    }

    public function test_log_id_from_another_student_is_ignored(): void {
        $this->resetAfterTest();
        [$plugin, , $logid, $html, $assign, $teacher] = $this->generated_draft();
        $other = $this->getDataGenerator()->create_and_enrol($assign->get_course(), 'student');
        $this->setUser($teacher);
        $othergrade = $assign->get_user_grade($other->id, true);

        $plugin->save($othergrade, $this->formdata($html, $logid, false));
        $record = $plugin->get_feedback_record((int) $othergrade->id);
        $this->assertEquals(0, $record->aiassisted, 'Forged log id must not mark feedback as AI-assisted');
        $this->assertEquals(1, $record->released);
    }

    public function test_clearing_text_resets_draft_state(): void {
        $this->resetAfterTest();
        [$plugin, $grade, $logid, $html] = $this->generated_draft();
        $plugin->save($grade, $this->formdata($html, $logid, false));
        $plugin->save($grade, $this->formdata('<p><br></p>'));
        $record = $plugin->get_feedback_record((int) $grade->id);
        $this->assertEquals(0, $record->aiassisted);
        $this->assertEquals(0, $record->released);
        $this->assertSame('', $record->feedbacktext);
    }

    public function test_is_feedback_modified(): void {
        $this->resetAfterTest();
        [$plugin, $grade, $logid, $html] = $this->generated_draft();
        $this->assertTrue($plugin->is_feedback_modified($grade, $this->formdata($html, $logid)));
        $plugin->save($grade, $this->formdata($html, $logid));
        $this->assertFalse($plugin->is_feedback_modified($grade, $this->formdata($html)));
        $this->assertTrue($plugin->is_feedback_modified($grade, $this->formdata($html, 0, true)));
    }

    public function test_delete_instance_removes_feedback_and_log(): void {
        global $DB;
        $this->resetAfterTest();
        [$plugin, $grade, $logid, $html] = $this->generated_draft();
        $plugin->save($grade, $this->formdata($html, $logid, true));
        $plugin->delete_instance();
        $this->assertSame(0, $DB->count_records('assignfeedback_aidraft'));
        $this->assertSame(0, $DB->count_records(audit_log::TABLE));
    }
}
