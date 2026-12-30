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

use assignfeedback_aidraft\local\audit_log;
use assignfeedback_aidraft\local\drafter;
use assignfeedback_aidraft\tests\aidraft_test_trait;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;

/**
 * Privacy provider tests.
 *
 * @package    assignfeedback_aidraft
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \assignfeedback_aidraft\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\privacy\provider::class)]
final class provider_test extends \mod_assign\tests\provider_testcase {
    use aidraft_test_trait;

    /**
     * Assignment with a released AI-assisted feedback for one student.
     *
     * @return array [assign, teacher, student, grade]
     */
    protected function released_feedback(): array {
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'Essay text for privacy.');
        $this->setUser($teacher);
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();
        $result = (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
        $grade = $assign->get_user_grade($student->id, true);
        $assign->get_feedback_plugin_by_type('aidraft')->save($grade, (object) [
            'assignfeedbackaidraft_editor' => ['text' => $result['draft']->to_html(), 'format' => FORMAT_HTML],
            'assignfeedbackaidraft_logid' => $result['logid'],
            'assignfeedbackaidraft_release' => 1,
        ]);
        return [$assign, $teacher, $student, $grade];
    }

    public function test_metadata_declares_ai_provider_transfer(): void {
        $collection = provider::get_metadata(new collection('assignfeedback_aidraft'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('assignfeedback_aidraft', $names);
        $this->assertContains('assignfeedback_aidraft_log', $names);
        $this->assertContains('aiprovider', $names);
        $this->assertContains('core_ai', $names);
        foreach ($collection->get_collection() as $item) {
            if ($item->get_name() === 'aiprovider') {
                $this->assertArrayHasKey('submissiontext', $item->get_privacy_fields());
            }
        }
    }

    public function test_export_for_student_and_teacher(): void {
        $this->resetAfterTest();
        [$assign, $teacher, $student, $grade] = $this->released_feedback();
        $context = $assign->get_context();

        $writer = writer::with_context($context);
        $this->assertFalse($writer->has_any_data());
        provider::export_feedback_user_data(new assign_plugin_request_data($context, $assign, $grade, [], null));
        $data = $writer->get_data([get_string('privacy:path', 'assignfeedback_aidraft')]);
        $this->assertStringContainsString('Clear thesis in the opening paragraph.', $data->feedbacktext);
        $this->assertCount(2, $data->audit); // Generated + accepted.

        // A tutor export only includes that tutor's own audit rows.
        $other = $this->getDataGenerator()->create_user();
        \core_privacy\local\request\writer::reset();
        provider::export_feedback_user_data(new assign_plugin_request_data($context, $assign, $grade, [], $other));
        $data = writer::with_context($context)->get_data([get_string('privacy:path', 'assignfeedback_aidraft')]);
        $this->assertSame([], $data->audit);
    }

    public function test_contexts_and_userids(): void {
        $this->resetAfterTest();
        [$assign, $teacher, $student] = $this->released_feedback();

        $contextlist = new \core_privacy\local\request\contextlist();
        provider::get_context_for_userid_within_feedback((int) $teacher->id, $contextlist);
        $this->assertContains((int) $assign->get_context()->id, array_map('intval', $contextlist->get_contextids()));

        $useridlist = new \mod_assign\privacy\useridlist($teacher->id, $assign->get_instance()->id);
        provider::get_student_user_ids($useridlist);
        $this->assertEquals([$student->id], array_map(fn($r) => $r->id, array_values($useridlist->get_userids())));

        $userlist = new \core_privacy\local\request\userlist($assign->get_context(), 'assignfeedback_aidraft');
        provider::get_userids_from_context($userlist);
        $ids = $userlist->get_userids();
        sort($ids);
        $expected = [(int) $teacher->id, (int) $student->id];
        sort($expected);
        $this->assertEquals($expected, array_map('intval', $ids));
    }

    public function test_delete_for_grade_and_context(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, , , $grade] = $this->released_feedback();
        $context = $assign->get_context();

        provider::delete_feedback_for_grade(new assign_plugin_request_data($context, $assign, $grade));
        $this->assertSame(0, $DB->count_records('assignfeedback_aidraft'));
        $this->assertSame(0, $DB->count_records(audit_log::TABLE));

        [$assign2, , , ] = $this->released_feedback();
        provider::delete_feedback_for_context(new assign_plugin_request_data($assign2->get_context(), $assign2));
        $this->assertSame(0, $DB->count_records('assignfeedback_aidraft'));
        $this->assertSame(0, $DB->count_records(audit_log::TABLE));
    }

    public function test_delete_for_grades(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, , $student] = $this->released_feedback();
        $request = new assign_plugin_request_data($assign->get_context(), $assign);
        $request->set_userids([$student->id]);
        $request->populate_submissions_and_grades();
        provider::delete_feedback_for_grades($request);
        $this->assertSame(0, $DB->count_records('assignfeedback_aidraft'));
        $this->assertSame(0, $DB->count_records(audit_log::TABLE));
    }
}
