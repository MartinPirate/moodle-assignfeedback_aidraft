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

use assign;
use core_text;

/**
 * Collects brief, marking criteria and submission text for one student.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class context_collector {
    /**
     * Constructor.
     *
     * @param assign $assign
     * @param text_extractor|null $extractor
     */
    public function __construct(
        /** @var assign The assignment. */
        protected assign $assign,
        /** @var text_extractor File text extractor. */
        protected ?text_extractor $extractor = null,
    ) {
        $this->extractor = $extractor ?? new text_extractor();
    }

    /**
     * Collect everything for one student.
     *
     * @param int $userid Student id.
     * @param bool $includefiles Also read .docx/.txt file submissions.
     * @return submission_context
     */
    public function collect(int $userid, bool $includefiles = true): submission_context {
        [$method, $criteria] = $this->get_criteria();
        [$text, $sources] = $this->get_submission_text($userid, $includefiles);

        $allsources = [get_string('source:brief', 'assignfeedback_aidraft')];
        if ($criteria) {
            $allsources[] = get_string('source:' . $method, 'assignfeedback_aidraft', count($criteria));
        }
        return new submission_context($this->get_brief(), $method, $criteria, $text, array_merge($allsources, $sources));
    }

    /**
     * Assignment brief: description plus activity instructions, as plain text.
     *
     * @return string
     */
    public function get_brief(): string {
        $instance = $this->assign->get_instance();
        $context = $this->assign->get_context();
        $parts = [];
        $parts[] = get_string('briefname', 'assignfeedback_aidraft', format_string(
            $instance->name,
            true,
            ['context' => $context]
        ));
        foreach ([['intro', 'introformat'], ['activity', 'activityformat']] as [$field, $format]) {
            if (!empty($instance->$field)) {
                $html = format_text(
                    $instance->$field,
                    $instance->$format ?? FORMAT_HTML,
                    ['context' => $context, 'noclean' => false]
                );
                $parts[] = trim(html_to_text($html, 0, false));
            }
        }
        return implode("\n\n", array_filter($parts));
    }

    /**
     * Criteria of the active advanced grading form (rubric or marking guide), if any.
     *
     * @return array [string $method, array $criteria]
     */
    public function get_criteria(): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');

        $manager = get_grading_manager($this->assign->get_context(), 'mod_assign', 'submissions');
        $method = $manager->get_active_method();
        if (!in_array($method, ['rubric', 'guide'], true)) {
            return ['', []];
        }
        $controller = $manager->get_controller($method);
        if (!$controller->is_form_defined()) {
            return ['', []];
        }
        $definition = $controller->get_definition();
        $criteria = [];
        if ($method === 'guide') {
            foreach ($definition->guide_criteria ?? [] as $c) {
                $description = trim(html_to_text($c['description'] ?? '', 0, false));
                $markers = trim(html_to_text($c['descriptionmarkers'] ?? '', 0, false));
                if ($markers !== '') {
                    $description .= ($description !== '' ? ' ' : '') . 'Marker notes: ' . $markers;
                }
                $criteria[] = [
                    'name' => trim($c['shortname']),
                    'description' => $description,
                    'maxscore' => isset($c['maxscore']) ? (float) $c['maxscore'] : null,
                ];
            }
        } else {
            foreach ($definition->rubric_criteria ?? [] as $c) {
                $description = trim(html_to_text($c['description'] ?? '', 0, false));
                $levels = [];
                $max = null;
                foreach ($c['levels'] ?? [] as $level) {
                    $levels[] = format_float((float) $level['score'], -1) . ' = ' .
                        trim(html_to_text($level['definition'] ?? '', 0, false));
                    $max = max($max ?? (float) $level['score'], (float) $level['score']);
                }
                $criteria[] = [
                    // Rubric criteria have no short name; use the start of the description.
                    'name' => shorten_text($description, 60, true, '…'),
                    'description' => $levels ? 'Levels: ' . implode('; ', $levels) : '',
                    'maxscore' => $max,
                ];
            }
        }
        return [$method, $criteria];
    }

    /**
     * The student's submitted text: online text, plus readable files when allowed.
     *
     * @param int $userid
     * @param bool $includefiles
     * @return array [string $text, string[] $sources]
     */
    public function get_submission_text(int $userid, bool $includefiles = true): array {
        global $DB;
        $instance = $this->assign->get_instance();
        if (!empty($instance->teamsubmission)) {
            $submission = $this->assign->get_group_submission($userid, 0, false);
        } else {
            $submission = $this->assign->get_user_submission($userid, false);
        }
        if (!$submission) {
            return ['', []];
        }

        $chunks = [];
        $sources = [];

        $onlinetext = $this->assign->get_submission_plugin_by_type('onlinetext');
        if ($onlinetext && $onlinetext->is_enabled()) {
            $raw = $onlinetext->get_editor_text('onlinetext', $submission->id);
            $text = trim(html_to_text((string) $raw, 0, false));
            if ($text !== '') {
                $chunks[] = $text;
                $sources[] = get_string('source:onlinetext', 'assignfeedback_aidraft', count_words($text));
            }
        }

        $fileplugin = $this->assign->get_submission_plugin_by_type('file');
        if ($includefiles && $fileplugin && $fileplugin->is_enabled()) {
            $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
            foreach ($fileplugin->get_files($submission, $user) as $file) {
                if (!$file instanceof \stored_file || $file->is_directory()) {
                    continue;
                }
                $name = $file->get_filename();
                if (!text_extractor::supports($name)) {
                    $sources[] = get_string('source:fileskipped', 'assignfeedback_aidraft', $name);
                    continue;
                }
                $text = trim($this->extractor->extract($file));
                if ($text === '') {
                    continue;
                }
                $chunks[] = "[File: {$name}]\n" . $text;
                $sources[] = get_string('source:file', 'assignfeedback_aidraft', $name);
            }
        }

        return [core_text::trim_utf8_bom(implode("\n\n", $chunks)), $sources];
    }
}
