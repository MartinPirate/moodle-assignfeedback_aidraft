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

namespace assignfeedback_aidraft\tests;

use assignfeedback_aidraft\local\course_settings;
use core_ai\aiactions\generate_text;
use core_ai\aiactions\responses\response_generate_text;
use core_ai\manager;

/**
 * Shared fixtures: an assignment with AI-assisted feedback, and a mocked core_ai manager.
 *
 * No test ever reaches a real AI provider: the manager is replaced in core DI.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait aidraft_test_trait {
    /** @var string[] Prompts the mocked manager received. */
    protected array $prompts = [];

    /** @var string A well-formed reply, as a provider following the prompt would return. */
    protected string $goodreply = "STRENGTHS:\n- Clear thesis in the opening paragraph.\n- Good use of a local example.\n" .
        "IMPROVEMENTS:\n- Argument: Address the strongest counter-argument.\n- Evidence: Cite at least two sources.\n" .
        "NEXT STEP:\nRewrite your conclusion so it answers the question directly.";

    /**
     * Course + editing teacher + student + assignment with online text and AI-assisted feedback.
     *
     * @param bool $courseenabled Per-course switch.
     * @param array $params Extra assignment params.
     * @return array [\assign $assign, \stdClass $course, \stdClass $teacher, \stdClass $student]
     */
    protected function create_aidraft_assignment(bool $courseenabled = true, array $params = []): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $instance = $generator->create_module('assign', array_merge([
            'course' => $course->id,
            'name' => 'Market entry essay',
            'intro' => '<p>Write 600 words on how a Kenyan SME could enter the Ugandan market.</p>',
            'introformat' => FORMAT_HTML,
            'assignsubmission_onlinetext_enabled' => 1,
            'assignfeedback_comments_enabled' => 1,
            'assignfeedback_aidraft_enabled' => 1,
        ], $params));
        $cm = get_coursemodule_from_instance('assign', $instance->id);
        $context = \context_module::instance($cm->id);
        $assign = new \assign($context, $cm, $course);

        course_settings::set_enabled((int) $course->id, $courseenabled, 2);
        return [$assign, $course, $teacher, $student];
    }

    /**
     * Save an online text submission for a student.
     *
     * @param \assign $assign
     * @param \stdClass $student
     * @param string $text
     */
    protected function submit_text(\assign $assign, \stdClass $student, string $text): void {
        $this->setUser($student);
        $data = (object) [
            'userid' => $student->id,
            'onlinetext_editor' => ['itemid' => file_get_unused_draft_itemid(), 'text' => $text, 'format' => FORMAT_HTML],
        ];
        $notices = [];
        $assign->save_submission($data, $notices);
    }

    /**
     * Replace core_ai\manager in DI with a mock.
     *
     * @param string|null $reply Generated content (null with $success = false for failures).
     * @param bool $available is_action_available() result.
     * @param bool $success
     * @param int $errorcode
     * @return \PHPUnit\Framework\MockObject\MockObject
     */
    protected function mock_ai_manager(
        ?string $reply = null,
        bool $available = true,
        bool $success = true,
        int $errorcode = 0
    ) {
        $reply = $reply ?? $this->goodreply;
        $mock = $this->getMockBuilder(manager::class)->disableOriginalConstructor()
            ->onlyMethods(['is_action_available', 'process_action'])->getMock();
        $mock->method('is_action_available')->willReturnCallback(
            fn(string $action) => $available && $action === generate_text::class
        );
        $mock->method('process_action')->willReturnCallback(function ($action) use ($reply, $success, $errorcode) {
            $this->assertInstanceOf(generate_text::class, $action);
            $this->prompts[] = $action->get_configuration('prompttext');
            if (!$success) {
                return new response_generate_text(success: false, errorcode: $errorcode, errormessage: 'Mock failure');
            }
            $response = new response_generate_text(success: true);
            $response->set_response_data(['id' => 'mock-1', 'generatedcontent' => $reply, 'model' => 'mock-model']);
            return $response;
        });
        \core\di::set(manager::class, $mock);
        return $mock;
    }

    /**
     * Accept the core AI policy for a user.
     *
     * @param \stdClass $user
     * @param \assign $assign
     */
    protected function accept_policy(\stdClass $user, \assign $assign): void {
        manager::user_policy_accepted((int) $user->id, $assign->get_context()->id);
    }
}
