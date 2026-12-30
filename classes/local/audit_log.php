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

use core_text;

/**
 * Audit trail of AI draft activity: generated, accepted (released by a tutor), failed.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_log {
    /** @var string Table name. */
    public const TABLE = 'assignfeedback_aidraft_log';
    /** @var string A draft was produced by the AI provider. */
    public const GENERATED = 'generated';
    /** @var string A tutor reviewed the AI-assisted feedback and released it. */
    public const ACCEPTED = 'accepted';
    /** @var string The provider call failed (no provider, rate limit, error). */
    public const FAILED = 'failed';

    /** @var int Cap the text compared for the edit ratio (similar_text is quadratic). */
    protected const RATIO_MAX_CHARS = 4000;

    /**
     * Current time from the DI clock (frozen in tests).
     *
     * @return int
     */
    protected static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Record a successful generation.
     *
     * @param int $assignid
     * @param int $studentid
     * @param int $userid Tutor.
     * @param string $text Draft as plain text.
     * @param string|null $model
     * @param bool $truncated
     * @return int Log id.
     */
    public static function record_generated(
        int $assignid,
        int $studentid,
        int $userid,
        string $text,
        ?string $model,
        bool $truncated
    ): int {
        global $DB;
        return $DB->insert_record(self::TABLE, (object) [
            'assignment' => $assignid,
            'studentid' => $studentid,
            'userid' => $userid,
            'action' => self::GENERATED,
            'generatedtext' => $text,
            'model' => $model !== null ? core_text::substr($model, 0, 100) : null,
            'truncated' => (int) $truncated,
            'timecreated' => self::now(),
        ]);
    }

    /**
     * Record a failed generation.
     *
     * @param int $assignid
     * @param int $studentid
     * @param int $userid
     * @param int $errorcode
     * @param string $errormessage
     * @return int
     */
    public static function record_failed(
        int $assignid,
        int $studentid,
        int $userid,
        int $errorcode,
        string $errormessage
    ): int {
        global $DB;
        return $DB->insert_record(self::TABLE, (object) [
            'assignment' => $assignid,
            'studentid' => $studentid,
            'userid' => $userid,
            'action' => self::FAILED,
            'errorcode' => $errorcode,
            'errormessage' => core_text::substr($errormessage, 0, 255),
            'timecreated' => self::now(),
        ]);
    }

    /**
     * Record that a tutor released AI-assisted feedback.
     *
     * @param int $assignid
     * @param int $studentid
     * @param int $userid
     * @param int|null $draftlogid The generated row the feedback started from.
     * @param int|null $editratio 0-100.
     * @return int
     */
    public static function record_accepted(
        int $assignid,
        int $studentid,
        int $userid,
        ?int $draftlogid,
        ?int $editratio
    ): int {
        global $DB;
        return $DB->insert_record(self::TABLE, (object) [
            'assignment' => $assignid,
            'studentid' => $studentid,
            'userid' => $userid,
            'action' => self::ACCEPTED,
            'draftlogid' => $draftlogid,
            'editratio' => $editratio,
            'timecreated' => self::now(),
        ]);
    }

    /**
     * A generated row, but only if it belongs to this assignment and student.
     *
     * @param int $logid
     * @param int $assignid
     * @param int $studentid
     * @return \stdClass|null
     */
    public static function get_generated(int $logid, int $assignid, int $studentid): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, [
            'id' => $logid,
            'assignment' => $assignid,
            'studentid' => $studentid,
            'action' => self::GENERATED,
        ]);
        return $record ?: null;
    }

    /**
     * Most recent generated row for a student.
     *
     * @param int $assignid
     * @param int $studentid
     * @return \stdClass|null
     */
    public static function get_latest_generated(int $assignid, int $studentid): ?\stdClass {
        global $DB;
        $records = $DB->get_records(
            self::TABLE,
            ['assignment' => $assignid, 'studentid' => $studentid, 'action' => self::GENERATED],
            'timecreated DESC, id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Recent trail for one student, newest first, with the actor's name.
     *
     * @param int $assignid
     * @param int $studentid
     * @param int $limit Clamped to 1..50.
     * @return array
     */
    public static function get_trail(int $assignid, int $studentid, int $limit = 10): array {
        global $DB;
        $limit = max(1, min(50, $limit));
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT l.id, l.action, l.userid, l.editratio, l.errorcode, l.errormessage, l.model,
                       l.truncated, l.timecreated, {$userfields}
                  FROM {" . self::TABLE . "} l
                  JOIN {user} u ON u.id = l.userid
                 WHERE l.assignment = :assignment AND l.studentid = :studentid
              ORDER BY l.timecreated DESC, l.id DESC";
        return array_values($DB->get_records_sql($sql, ['assignment' => $assignid, 'studentid' => $studentid], 0, $limit));
    }

    /**
     * How much of the draft the tutor changed, as a percentage (0 = released verbatim).
     *
     * @param string $draft Plain text draft.
     * @param string $final Plain text released feedback.
     * @return int
     */
    public static function edit_ratio(string $draft, string $final): int {
        $norm = fn(string $t): string => core_text::substr(
            trim(preg_replace('/\s+/u', ' ', $t)),
            0,
            self::RATIO_MAX_CHARS
        );
        $a = $norm($draft);
        $b = $norm($final);
        if ($a === $b) {
            return 0;
        }
        if ($a === '' || $b === '') {
            return 100;
        }
        similar_text($a, $b, $percent);
        return (int) max(0, min(100, round(100 - $percent)));
    }

    /**
     * Delete all rows for an assignment.
     *
     * @param int $assignid
     */
    public static function delete_for_assignment(int $assignid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['assignment' => $assignid]);
    }
}
