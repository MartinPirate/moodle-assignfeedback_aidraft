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

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\drafter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\context_collector::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\audit_log::class)]
/**
 * Tests for the draft orchestration: checks, core_ai call, audit trail.
 *
 * @package    assignfeedback_aidraft
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \assignfeedback_aidraft\local\drafter
 * @covers \assignfeedback_aidraft\local\context_collector
 * @covers \assignfeedback_aidraft\local\audit_log
 */
final class drafter_test extends \advanced_testcase {
    use aidraft_test_trait;

    public function test_generate_sends_brief_guide_and_submission_and_audits(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, '<p>Kenyan SMEs should partner with a Kampala distributor first.</p>');

        // Marking guide with two criteria.
        $this->setUser($teacher);
        $this->getDataGenerator()->get_plugin_generator('gradingform_guide')->create_instance(
            $assign->get_context(),
            'mod_assign',
            'submissions',
            'Essay guide',
            'Guide',
            [
                'Argument' => ['description' => 'Clear thesis', 'descriptionmarkers' => 'Look for a rebuttal', 'maxscore' => 10],
                'Evidence' => ['description' => 'Uses sources', 'descriptionmarkers' => '', 'maxscore' => 10],
            ]
        );
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();
        $sink = $this->redirectEvents();

        $result = (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);

        // Prompt contents.
        $this->assertCount(1, $this->prompts);
        $prompt = $this->prompts[0];
        $this->assertStringContainsString('Assignment: Market entry essay', $prompt);
        $this->assertStringContainsString('Ugandan market', $prompt);
        $this->assertStringContainsString(
            '- Criterion: Argument | Clear thesis Marker notes: Look for a rebuttal | Max score 10',
            $prompt
        );
        $this->assertStringContainsString('- Criterion: Evidence', $prompt);
        $this->assertStringContainsString('partner with a Kampala distributor', $prompt);

        // Structured result.
        $draft = $result['draft'];
        $this->assertSame(['Clear thesis in the opening paragraph.', 'Good use of a local example.'], $draft->strengths);
        $this->assertSame('Argument', $draft->improvements[0]['criterion']);
        $this->assertFalse($result['truncated']);
        $this->assertSame('mock-model', $result['model']);
        $this->assertContains('marking guide (2 criteria)', $result['sources']);

        // Audit row + event.
        $log = $DB->get_record(audit_log::TABLE, ['id' => $result['logid']], '*', MUST_EXIST);
        $this->assertSame(audit_log::GENERATED, $log->action);
        $this->assertEquals($teacher->id, $log->userid);
        $this->assertEquals($student->id, $log->studentid);
        $this->assertStringContainsString('Address the strongest counter-argument.', $log->generatedtext);
        $this->assertSame('mock-model', $log->model);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\draft_generated);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertEquals($student->id, $event->relateduserid);
        $this->assertEquals($teacher->id, $event->userid);
    }

    public function test_rubric_criteria_are_included(): void {
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'Some essay text.');
        $this->setUser($teacher);
        $this->getDataGenerator()->get_plugin_generator('gradingform_rubric')->create_instance(
            $assign->get_context(),
            'mod_assign',
            'submissions',
            'Essay rubric',
            'Rubric',
            ['Structure and clarity' => ['Weak' => 0, 'Strong' => 5]]
        );

        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();
        (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
        $this->assertStringContainsString('=== MARKING CRITERIA (rubric) ===', $this->prompts[0]);
        $this->assertStringContainsString(
            '- Criterion: Structure and clarity | Levels: 0 = Weak; 5 = Strong | Max score 5',
            $this->prompts[0]
        );
    }

    public function test_disabled_course_blocks_generation_without_calling_ai(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment(false);
        $this->submit_text($assign, $student, 'Text');
        $this->accept_policy($teacher, $assign);
        $mock = $this->mock_ai_manager();
        $mock->expects($this->never())->method('process_action');

        $drafter = new drafter($assign);
        $this->assertSame('error:coursedisabled', $drafter->get_unavailable_reason((int) $teacher->id));
        try {
            $drafter->generate((int) $student->id, (int) $teacher->id);
            $this->fail('Expected exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:coursedisabled', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records(audit_log::TABLE));
    }

    public function test_site_default_applies_when_course_has_no_setting(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, $course, $teacher] = $this->create_aidraft_assignment();
        $DB->delete_records('assignfeedback_aidraft_course', ['courseid' => $course->id]);
        $this->mock_ai_manager();

        set_config('coursedefault', 0, 'assignfeedback_aidraft');
        $this->assertSame('error:coursedisabled', (new drafter($assign))->get_unavailable_reason((int) $teacher->id));
        set_config('coursedefault', 1, 'assignfeedback_aidraft');
        $this->assertNull((new drafter($assign))->get_unavailable_reason((int) $teacher->id));
    }

    public function test_students_and_users_without_capability_cannot_generate(): void {
        $this->resetAfterTest();
        [$assign, $course, $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'Text');
        $this->accept_policy($student, $assign);
        $mock = $this->mock_ai_manager();
        $mock->expects($this->never())->method('process_action');

        $this->assertSame('error:nopermission', (new drafter($assign))->get_unavailable_reason((int) $student->id));

        // Teacher with the plugin capability prohibited.
        $roleid = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->role_assign($roleid, $teacher->id, \context_course::instance($course->id));
        assign_capability('assignfeedback/aidraft:generate', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        accesslib_clear_all_caches_for_unit_testing();
        $this->accept_policy($teacher, $assign);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:nopermission', 'assignfeedback_aidraft'));
        (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
    }

    public function test_policy_must_be_accepted(): void {
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'Text');
        $mock = $this->mock_ai_manager();
        $mock->expects($this->never())->method('process_action');

        $drafter = new drafter($assign);
        $this->assertNull($drafter->get_unavailable_reason((int) $teacher->id));
        $this->assertFalse($drafter->has_accepted_policy((int) $teacher->id));
        $this->expectExceptionMessage(get_string('error:policynotaccepted', 'assignfeedback_aidraft'));
        $drafter->generate((int) $student->id, (int) $teacher->id);
    }

    public function test_no_provider(): void {
        $this->resetAfterTest();
        [$assign, , $teacher] = $this->create_aidraft_assignment();
        $this->mock_ai_manager(null, false);
        $this->assertSame('error:noprovider', (new drafter($assign))->get_unavailable_reason((int) $teacher->id));
    }

    public function test_plugin_disabled_on_assignment(): void {
        $this->resetAfterTest();
        [$assign, , $teacher] = $this->create_aidraft_assignment(true, ['assignfeedback_aidraft_enabled' => 0]);
        $this->mock_ai_manager();
        $this->assertSame('error:pluginnotenabled', (new drafter($assign))->get_unavailable_reason((int) $teacher->id));
    }

    public function test_rate_limit_is_reported_and_audited(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'Text');
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager(null, true, false, 429);

        try {
            (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
            $this->fail('Expected exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:ratelimited', $e->errorcode);
        }
        $log = $DB->get_record(audit_log::TABLE, ['action' => audit_log::FAILED], '*', MUST_EXIST);
        $this->assertEquals(429, $log->errorcode);
        $this->assertEquals($teacher->id, $log->userid);
    }

    public function test_empty_submission_is_refused_before_calling_ai(): void {
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->accept_policy($teacher, $assign);
        $mock = $this->mock_ai_manager();
        $mock->expects($this->never())->method('process_action');
        $this->expectExceptionMessage(get_string('error:nosubmissiontext', 'assignfeedback_aidraft'));
        (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
    }

    public function test_non_participant_is_refused(): void {
        $this->resetAfterTest();
        [$assign, , $teacher] = $this->create_aidraft_assignment();
        $outsider = $this->getDataGenerator()->create_user();
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();
        $this->expectExceptionMessage(get_string('error:notparticipant', 'assignfeedback_aidraft'));
        (new drafter($assign))->generate((int) $outsider->id, (int) $teacher->id);
    }

    public function test_long_submission_truncation_is_recorded(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('maxsubmissionchars', 500, 'assignfeedback_aidraft');
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, str_repeat('Long essay sentence here. ', 100));
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();

        $result = (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
        $this->assertTrue($result['truncated']);
        $this->assertEquals(1, $DB->get_field(audit_log::TABLE, 'truncated', ['id' => $result['logid']]));
        $this->assertStringContainsString('[Submission truncated:', $this->prompts[0]);
    }

    public function test_docx_submission_text_is_extracted(): void {
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment(true, [
            'assignsubmission_onlinetext_enabled' => 0,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 2,
            'assignsubmission_file_maxsizebytes' => 1024 * 1024,
        ]);
        $this->setUser($student);
        $submission = $assign->get_user_submission($student->id, true);
        $fs = get_file_storage();
        $record = ['contextid' => $assign->get_context()->id, 'component' => 'assignsubmission_file',
            'filearea' => ASSIGNSUBMISSION_FILE_FILEAREA, 'itemid' => $submission->id, 'filepath' => '/'];
        $fs->create_file_from_string($record + ['filename' => 'essay.docx'], $this->make_docx(
            'Docx paragraph one.',
            'Paragraph two & more.'
        ));
        $fs->create_file_from_string($record + ['filename' => 'scan.pdf'], '%PDF-1.4 fake');
        $GLOBALS['DB']->insert_record('assignsubmission_file', (object) ['assignment' => $assign->get_instance()->id,
            'submission' => $submission->id, 'numfiles' => 2]);

        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();
        $result = (new drafter($assign))->generate((int) $student->id, (int) $teacher->id);
        $this->assertStringContainsString("[File: essay.docx]\nDocx paragraph one.\nParagraph two & more.", $this->prompts[0]);
        $this->assertStringNotContainsString('%PDF', $this->prompts[0]);
        $this->assertContains('file essay.docx', $result['sources']);
        $this->assertContains('scan.pdf (not read)', $result['sources']);
    }

    /**
     * Minimal valid .docx with the given paragraphs.
     *
     * @param string ...$paragraphs
     * @return string
     */
    protected function make_docx(string ...$paragraphs): string {
        $body = '';
        foreach ($paragraphs as $p) {
            $body .= '<w:p><w:r><w:t>' . htmlspecialchars($p, ENT_XML1) . '</w:t></w:r></w:p>';
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><w:document ' .
            'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>';
        $path = make_request_directory() . '/t.docx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
        return file_get_contents($path);
    }

    public function test_edit_ratio(): void {
        $this->assertSame(0, audit_log::edit_ratio('Same text here', " Same  text\nhere "));
        $this->assertSame(100, audit_log::edit_ratio('Something', ''));
        $small = audit_log::edit_ratio('You argue clearly and use a good example.', 'You argue clearly and use a strong example.');
        $big = audit_log::edit_ratio('You argue clearly and use a good example.', 'Completely rewritten by the tutor.');
        $this->assertGreaterThan(0, $small);
        $this->assertLessThan(25, $small);
        $this->assertGreaterThan($small, $big);
    }
}
