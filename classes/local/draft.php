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
 * A structured feedback draft: strengths, improvements per criterion, next step.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class draft {
    /**
     * Constructor.
     *
     * @param string[] $strengths
     * @param array $improvements List of ['criterion' => string, 'text' => string].
     * @param string $nextstep
     * @param string $raw The provider's raw reply.
     * @param bool $structured False when the reply had none of the expected headings.
     */
    public function __construct(
        /** @var string[] Strengths. */
        public readonly array $strengths,
        /** @var array Improvements per criterion. */
        public readonly array $improvements,
        /** @var string Suggested next step. */
        public readonly string $nextstep,
        /** @var string Raw provider text. */
        public readonly string $raw,
        /** @var bool Whether headings were found. */
        public readonly bool $structured = true,
    ) {
    }

    /**
     * True when the draft holds nothing usable.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return !$this->strengths && !$this->improvements && trim($this->nextstep) === '' &&
            ($this->structured || trim($this->raw) === '');
    }

    /**
     * Number of words in the visible draft.
     *
     * @return int
     */
    public function word_count(): int {
        return count_words($this->to_plain_text());
    }

    /**
     * Plain-text rendering (used for edit-distance in the audit log).
     *
     * @return string
     */
    public function to_plain_text(): string {
        return trim(html_to_text($this->to_html(), 0, false));
    }

    /**
     * HTML for the feedback editor. Every model-supplied string is escaped.
     *
     * @return string
     */
    public function to_html(): string {
        if (!$this->structured) {
            $paragraphs = preg_split('/\n\s*\n/', trim($this->raw));
            return implode('', array_map(fn($p) => '<p>' . nl2br(s(trim($p))) . '</p>', $paragraphs));
        }
        $html = '';
        if ($this->strengths) {
            $html .= '<p><strong>' . s(get_string('draft:strengths', 'assignfeedback_aidraft')) . '</strong></p><ul>';
            foreach ($this->strengths as $item) {
                $html .= '<li>' . s($item) . '</li>';
            }
            $html .= '</ul>';
        }
        if ($this->improvements) {
            $html .= '<p><strong>' . s(get_string('draft:improvements', 'assignfeedback_aidraft')) . '</strong></p><ul>';
            foreach ($this->improvements as $item) {
                $html .= '<li><strong>' . s($item['criterion']) . ':</strong> ' . s($item['text']) . '</li>';
            }
            $html .= '</ul>';
        }
        if (trim($this->nextstep) !== '') {
            $html .= '<p><strong>' . s(get_string('draft:nextstep', 'assignfeedback_aidraft')) . '</strong></p>';
            $html .= '<p>' . s($this->nextstep) . '</p>';
        }
        return $html;
    }

    /**
     * Array form for the external function.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'strengths' => array_values($this->strengths),
            'improvements' => array_values($this->improvements),
            'nextstep' => $this->nextstep,
            'structured' => $this->structured,
        ];
    }
}
