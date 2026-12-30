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
 * Turns a provider's free-text reply into a structured draft.
 *
 * Models drift from the requested format (markdown headings, bold, numbered lists, "Areas for
 * improvement" instead of "IMPROVEMENTS"), so the parser is deliberately forgiving and falls back
 * to an unstructured draft rather than losing text.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_parser {
    /** @var string Criterion label used when the model gives none. */
    public const GENERAL = 'General';

    /** @var int Ignore absurdly long replies beyond this (defensive bound). */
    public const MAX_RAW_CHARS = 20000;

    /**
     * Parse a reply.
     *
     * @param string $raw Provider reply.
     * @param string[] $criterianames Known criterion names, used to normalise labels.
     * @return draft
     */
    public function parse(string $raw, array $criterianames = []): draft {
        $raw = core_text::substr(str_replace(["\r\n", "\r"], "\n", trim($raw)), 0, self::MAX_RAW_CHARS);
        $sections = ['strengths' => [], 'improvements' => [], 'nextstep' => []];
        $current = null;
        $found = false;

        foreach (explode("\n", $raw) as $line) {
            [$heading, $rest] = $this->match_heading($line);
            if ($heading !== null) {
                $current = $heading;
                $found = true;
                if ($rest !== '') {
                    $sections[$current][] = $rest;
                }
                continue;
            }
            if ($current === null) {
                continue; // Preamble such as "Here is your feedback:".
            }
            $line = trim($line);
            if ($line !== '') {
                $sections[$current][] = $line;
            }
        }

        if (!$found) {
            return new draft([], [], '', $raw, false);
        }

        $strengths = array_values(array_filter(
            array_map([$this, 'strip_bullet'], $sections['strengths']),
            fn($s) => $s !== ''
        ));
        $improvements = [];
        foreach ($sections['improvements'] as $line) {
            $line = $this->strip_bullet($line);
            if ($line === '') {
                continue;
            }
            $improvements[] = $this->split_criterion($line, $criterianames);
        }
        $nextstep = trim(implode(' ', array_map([$this, 'strip_bullet'], $sections['nextstep'])));

        return new draft($strengths, $improvements, $nextstep, $raw, true);
    }

    /**
     * Detect a section heading.
     *
     * @param string $line
     * @return array [?string section, string trailing text]
     */
    protected function match_heading(string $line): array {
        $pattern = '/^\s*(?:#{1,6}\s*)?(?:\*\*|__)?\s*' .
            '(strengths?|what (?:you did|went) well|improvements?|areas? (?:for|to) improve(?:ment)?|' .
            'what to improve|(?:suggested )?next steps?)' .
            // The label must end the line or be followed by a colon, so "Strength of argument: ..." or
            // "Strengths of this essay include ..." are not mistaken for headings.
            '\s*(?:\*\*|__)?\s*(?::\s*(?:\*\*|__)?\s*(.*)|)$/i';
        if (!preg_match($pattern, $line, $m)) {
            return [null, ''];
        }
        $label = strtolower($m[1]);
        $m[2] = $m[2] ?? '';
        $section = match (true) {
            str_starts_with($label, 'strength'), str_starts_with($label, 'what you did'),
                str_starts_with($label, 'what went') => 'strengths',
            str_contains($label, 'next step') => 'nextstep',
            default => 'improvements',
        };
        return [$section, trim($m[2])];
    }

    /**
     * Remove list markers and stray markdown emphasis.
     *
     * @param string $line
     * @return string
     */
    public function strip_bullet(string $line): string {
        $line = preg_replace('/^\s*(?:[-*\x{2022}\x{2013}]|\d+[.)])\s*/u', '', $line);
        return trim($line);
    }

    /**
     * Split "Criterion: suggestion" into its parts and map the label onto a known criterion.
     *
     * @param string $line
     * @param string[] $criterianames
     * @return array ['criterion' => string, 'text' => string]
     */
    protected function split_criterion(string $line, array $criterianames): array {
        $label = '';
        $text = $line;
        if (preg_match('/^(?:\*\*|__)?([^:.!?]{1,80}?)(?:\*\*|__)?\s*:\s*(?:\*\*|__)?\s*(.+)$/u', $line, $m)) {
            $label = trim($m[1], " *_\t");
            $text = trim($m[2]);
        }
        return ['criterion' => $this->normalise_criterion($label, $criterianames), 'text' => $text];
    }

    /**
     * Match a model-written label to the rubric/guide's criterion name.
     *
     * @param string $label
     * @param string[] $criterianames
     * @return string
     */
    protected function normalise_criterion(string $label, array $criterianames): string {
        if ($label === '') {
            return self::GENERAL;
        }
        $needle = core_text::strtolower($label);
        foreach ($criterianames as $name) {
            if (core_text::strtolower($name) === $needle) {
                return $name;
            }
        }
        foreach ($criterianames as $name) {
            $hay = core_text::strtolower($name);
            if (str_contains($hay, $needle) || str_contains($needle, $hay)) {
                return $name;
            }
        }
        return $label;
    }
}
