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
 * Everything the AI needs to know about one submission, already flattened to plain text.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission_context {
    /**
     * Constructor.
     *
     * @param string $brief Assignment brief (intro + activity instructions), plain text.
     * @param string $gradingmethod '' | 'rubric' | 'guide'.
     * @param array $criteria List of ['name' => string, 'description' => string, 'maxscore' => ?float].
     * @param string $submissiontext Student's work, plain text.
     * @param string[] $sources Human readable list of what was included (for the tutor).
     */
    public function __construct(
        /** @var string Assignment brief. */
        public readonly string $brief,
        /** @var string Advanced grading method in use. */
        public readonly string $gradingmethod,
        /** @var array Marking criteria. */
        public readonly array $criteria,
        /** @var string Submission text. */
        public readonly string $submissiontext,
        /** @var string[] Sources included. */
        public readonly array $sources = [],
    ) {
    }

    /**
     * Criterion names, in order.
     *
     * @return string[]
     */
    public function get_criterion_names(): array {
        return array_values(array_map(fn(array $c): string => $c['name'], $this->criteria));
    }
}
