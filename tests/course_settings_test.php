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

use assignfeedback_aidraft\local\course_settings;
use assignfeedback_aidraft\local\hook_callbacks;

/**
 * Tests for the per-course switch and its course-form hooks.
 *
 * @package    assignfeedback_aidraft
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \assignfeedback_aidraft\local\course_settings
 * @covers \assignfeedback_aidraft\local\hook_callbacks
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\course_settings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\hook_callbacks::class)]
final class course_settings_test extends \advanced_testcase {
    public function test_default_and_upsert(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        set_config('coursedefault', 0, 'assignfeedback_aidraft');
        $this->assertFalse(course_settings::is_enabled((int) $course->id));
        $this->assertFalse(course_settings::has_explicit_setting((int) $course->id));

        course_settings::set_enabled((int) $course->id, true, 2);
        course_settings::set_enabled((int) $course->id, true, 2);
        $this->assertTrue(course_settings::is_enabled((int) $course->id));
        $this->assertSame(1, $DB->count_records(course_settings::TABLE, ['courseid' => $course->id]));

        set_config('coursedefault', 1, 'assignfeedback_aidraft');
        course_settings::set_enabled((int) $course->id, false, 2);
        $this->assertFalse(course_settings::is_enabled((int) $course->id), 'Explicit off beats site default on');
    }

    public function test_course_form_submission_hook_saves_switch(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        // Data without our field (e.g. web service course update) leaves the setting alone.
        update_course((object) ['id' => $course->id, 'fullname' => 'Renamed']);
        $this->assertFalse(course_settings::has_explicit_setting((int) $course->id));

        update_course((object) ['id' => $course->id, hook_callbacks::FIELD => 1]);
        $this->assertTrue(course_settings::is_enabled((int) $course->id));
        update_course((object) ['id' => $course->id, hook_callbacks::FIELD => 0]);
        $this->assertFalse(course_settings::is_enabled((int) $course->id));
    }

    public function test_course_form_shows_switch_only_with_capability(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/edit_form.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        course_settings::set_enabled((int) $course->id, true, 2);
        $category = \core_course_category::get($course->category);
        $editoroptions = ['maxfiles' => 0, 'context' => \context_course::instance($course->id)];

        $this->setAdminUser();
        $form = new \course_edit_form(null, ['course' => get_course($course->id), 'category' => $category,
            'editoroptions' => $editoroptions, 'returnto' => 0,
            'returnurl' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false)]);
        $form->definition_after_data();
        $mform = (fn() => $this->_form)->call($form);
        $this->assertTrue($mform->elementExists(hook_callbacks::FIELD));
        $this->assertEquals(1, $mform->getElement(hook_callbacks::FIELD)->getValue());

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher'); // Non-editing teacher.
        $this->setUser($teacher);
        $form = new \course_edit_form(null, ['course' => get_course($course->id), 'category' => $category,
            'editoroptions' => $editoroptions, 'returnto' => 0,
            'returnurl' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false)]);
        $mform = (fn() => $this->_form)->call($form);
        $this->assertFalse($mform->elementExists(hook_callbacks::FIELD));
    }
}
