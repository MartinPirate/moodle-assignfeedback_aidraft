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

/**
 * Per-course on/off switch for AI drafts. Falls back to the site default when a course has no row.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_settings {
    /** @var string Table name. */
    public const TABLE = 'assignfeedback_aidraft_course';

    /**
     * Is AI drafting switched on for this course?
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_enabled(int $courseid): bool {
        global $DB;
        $enabled = $DB->get_field(self::TABLE, 'enabled', ['courseid' => $courseid]);
        if ($enabled === false) {
            return (bool) get_config('assignfeedback_aidraft', 'coursedefault');
        }
        return (bool) $enabled;
    }

    /**
     * Does the course have an explicit setting (as opposed to the site default)?
     *
     * @param int $courseid
     * @return bool
     */
    public static function has_explicit_setting(int $courseid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Switch AI drafting on/off for a course. Upsert inside a transaction (courseid is unique).
     *
     * @param int $courseid
     * @param bool $enabled
     * @param int $userid Who changed it.
     */
    public static function set_enabled(int $courseid, bool $enabled, int $userid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $existing = $DB->get_record(self::TABLE, ['courseid' => $courseid], 'id', IGNORE_MISSING);
        $record = (object) [
            'courseid' => $courseid,
            'enabled' => (int) $enabled,
            'usermodified' => $userid,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ];
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
        $transaction->allow_commit();
    }

    /**
     * Remove a course's row (course deletion).
     *
     * @param int $courseid
     */
    public static function delete(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }
}
