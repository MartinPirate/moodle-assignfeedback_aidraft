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

use assignfeedback_aidraft\tests\aidraft_test_trait;
use core_external\external_api;

/**
 * Tests for the generate_draft web service, including a full run through core_ai with the
 * offline demo provider when it is installed.
 *
 * @package    assignfeedback_aidraft
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \assignfeedback_aidraft\external\generate_draft
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\external\generate_draft::class)]
final class generate_draft_test extends \advanced_testcase {
    use aidraft_test_trait;

    public function test_returns_draft_and_cleans_output(): void {
        $this->resetAfterTest();
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, 'Essay text.');
        $this->setUser($teacher);
        $this->accept_policy($teacher, $assign);
        $this->mock_ai_manager();

        $result = generate_draft::execute((int) $assign->get_course_module()->id, (int) $student->id);
        $result = external_api::clean_returnvalue(generate_draft::execute_returns(), $result);
        $this->assertStringContainsString('<li>Clear thesis in the opening paragraph.</li>', $result['html']);
        $this->assertGreaterThan(0, $result['logid']);
        $this->assertTrue($result['structured']);
        $this->assertFalse($result['truncated']);
        $this->assertContains('brief', $result['sources']);
    }

    public function test_student_cannot_call_it(): void {
        $this->resetAfterTest();
        [$assign, , , $student] = $this->create_aidraft_assignment();
        $this->setUser($student);
        $this->mock_ai_manager();
        $this->expectException(\required_capability_exception::class);
        generate_draft::execute((int) $assign->get_course_module()->id, (int) $student->id);
    }

    public function test_end_to_end_through_core_ai_with_demo_provider(): void {
        global $DB;
        if (!class_exists(\aiprovider_aidraftdemo\provider::class)) {
            $this->markTestSkipped('aiprovider_aidraftdemo (demo/ folder) is not installed.');
        }
        $this->resetAfterTest();
        $manager = \core\di::get(\core_ai\manager::class);
        $manager->create_provider_instance(
            classname: \aiprovider_aidraftdemo\provider::class,
            name: 'Demo',
            enabled: true,
        );
        [$assign, , $teacher, $student] = $this->create_aidraft_assignment();
        $this->submit_text($assign, $student, "<p>Firms should export first. For example, 40% of SMEs do.</p><p>Second.</p>");
        $this->setUser($teacher);
        $this->accept_policy($teacher, $assign);

        $result = generate_draft::execute((int) $assign->get_course_module()->id, (int) $student->id);
        $this->assertStringContainsString('Firms should export first', $result['html']);
        $this->assertSame('aidraftdemo-deterministic', $result['model']);
        // Core logged the action in its own register too.
        $this->assertSame(1, $DB->count_records('ai_action_register', ['actionname' => 'generate_text', 'success' => 1]));
    }
}
