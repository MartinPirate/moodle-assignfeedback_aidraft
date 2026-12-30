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

namespace aiprovider_aidraftdemo;

/**
 * Deterministic "generate text": reads the prompt and composes a structured reply locally.
 *
 * Understands the prompt shape produced by assignfeedback_aidraft (criterion lines and the
 * <<<SUBMISSION ... SUBMISSION>>> block); any other prompt gets a short generic reply.
 * The same prompt always yields the same text, so screenshots and tests are reproducible.
 *
 * @package    aiprovider_aidraftdemo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_generate_text extends \core_ai\process_base {
    #[\Override]
    protected function query_ai_api(): array {
        $prompt = (string) $this->action->get_configuration('prompttext');
        // A short pause so the UI shows its busy state like a real provider would.
        if (!PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
            usleep(700000);
        }
        $text = self::compose($prompt);
        return [
            'success' => true,
            'id' => 'aidraftdemo-' . substr(sha1($prompt), 0, 12),
            'fingerprint' => 'aidraftdemo-v1',
            'generatedcontent' => $text,
            'finishreason' => 'stop',
            'prompttokens' => (string) str_word_count($prompt),
            'completiontokens' => (string) str_word_count($text),
            'model' => 'aidraftdemo-deterministic',
        ];
    }

    /**
     * Build the reply.
     *
     * @param string $prompt
     * @return string
     */
    public static function compose(string $prompt): string {
        preg_match_all('/^- Criterion: ([^|\n]+)/m', $prompt, $m);
        $criteria = array_map('trim', $m[1] ?? []);
        $submission = '';
        if (preg_match('/<<<SUBMISSION\n(.*?)\nSUBMISSION>>>/s', $prompt, $sm)) {
            $submission = trim(preg_replace('/\[Submission truncated:.*?\]/s', '', $sm[1]));
        }
        if ($submission === '') {
            return "STRENGTHS:\n- You have made a start on the task.\nIMPROVEMENTS:\n- General: Add more detail.\n" .
                "NEXT STEP:\nRe-read the brief and plan your answer before writing.";
        }

        $words = str_word_count($submission);
        $paragraphs = count(array_filter(preg_split('/\n\s*\n/', $submission), fn($p) => trim($p) !== ''));
        $sentences = preg_split('/(?<=[.!?])\s+/', $submission, -1, PREG_SPLIT_NO_EMPTY);
        $opening = self::shorten($sentences[0] ?? $submission, 16);
        $hasevidence = (bool) preg_match('/\d|for example|e\.g\.|according to|\(\w+,? \d{4}\)/i', $submission);
        $hasreferences = (bool) preg_match('/\(\w[^)]*\d{4}\)|references|bibliography/i', $submission);

        $out = ["STRENGTHS:"];
        $out[] = "- You open with a clear position (\"{$opening}\"), so the reader knows straight away what you will argue.";
        $out[] = "- Your answer runs to about {$words} words across {$paragraphs} paragraph" . ($paragraphs === 1 ? '' : 's') .
            ", which keeps it focused on the question.";
        if ($hasevidence) {
            $out[] = "- You support your points with specific examples or figures rather than general statements.";
        } else {
            $out[] = "- You stay on topic throughout and avoid padding.";
        }

        $out[] = "IMPROVEMENTS:";
        foreach ($criteria ?: ['General'] as $name) {
            $out[] = "- {$name}: " . self::suggestion($name, $hasevidence, $hasreferences, $paragraphs);
        }

        $out[] = "NEXT STEP:";
        $out[] = $hasreferences
            ? "Pick the weakest paragraph and rewrite it so it makes one claim, backs it with a cited source " .
                "and explains why it matters."
            : "Find two credible sources for your main claim and add in-text citations before you submit your next draft.";
        return implode("\n", $out);
    }

    /**
     * Suggestion for one criterion, chosen from its name and simple features of the text.
     *
     * @param string $name
     * @param bool $hasevidence
     * @param bool $hasreferences
     * @param int $paragraphs
     * @return string
     */
    protected static function suggestion(string $name, bool $hasevidence, bool $hasreferences, int $paragraphs): string {
        $n = strtolower($name);
        return match (true) {
            str_contains($n, 'referenc'), str_contains($n, 'citation') => $hasreferences
                ? 'Use one referencing style consistently (for example APA 7) in the text and in the reference list.'
                : 'Add in-text citations and a reference list; at the moment readers cannot check where your claims come from.',
            str_contains($n, 'evidence'), str_contains($n, 'research'), str_contains($n, 'source') => $hasevidence
                ? 'Explain how each example supports your point, rather than leaving the reader to make the link.'
                : 'Support your main claims with specific evidence, such as data, a case study or a published source.',
            str_contains($n, 'structure'), str_contains($n, 'organis'), str_contains($n, 'clarity'),
                str_contains($n, 'writing'), str_contains($n, 'present') => $paragraphs < 3
                ? 'Break the answer into an introduction, two or three body paragraphs and a conclusion, ' .
                    'each with a topic sentence.'
                : 'Start each paragraph with a topic sentence and end with a sentence that links back to the question.',
            str_contains($n, 'argument'), str_contains($n, 'analysis'), str_contains($n, 'critical'),
                str_contains($n, 'understanding') => 'Go one step further after each claim: say why it matters and ' .
                'answer the strongest counter-argument.',
            default => 'Make the link to this criterion explicit, using the wording of the brief.',
        };
    }

    /**
     * First $max words of a sentence.
     *
     * @param string $text
     * @param int $max
     * @return string
     */
    protected static function shorten(string $text, int $max): string {
        $words = preg_split('/\s+/', trim($text));
        $short = implode(' ', array_slice($words, 0, $max));
        return rtrim(count($words) > $max ? $short . '…' : $short, '.');
    }
}
