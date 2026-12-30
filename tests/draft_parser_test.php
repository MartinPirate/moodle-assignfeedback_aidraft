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

use assignfeedback_aidraft\local\draft_parser;

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\draft_parser::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_aidraft\local\draft::class)]
/**
 * Tests for turning provider replies into structured drafts.
 *
 * @package    assignfeedback_aidraft
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \assignfeedback_aidraft\local\draft_parser
 */
final class draft_parser_test extends \advanced_testcase {
    public function test_parses_requested_format(): void {
        $raw = "STRENGTHS:\n- Clear thesis.\n- Good example.\nIMPROVEMENTS:\n- Argument: Address counter-arguments.\n" .
            "- Evidence: Cite two sources.\nNEXT STEP:\nRewrite the conclusion.";
        $draft = (new draft_parser())->parse($raw, ['Argument', 'Evidence']);

        $this->assertTrue($draft->structured);
        $this->assertSame(['Clear thesis.', 'Good example.'], $draft->strengths);
        $this->assertSame([
            ['criterion' => 'Argument', 'text' => 'Address counter-arguments.'],
            ['criterion' => 'Evidence', 'text' => 'Cite two sources.'],
        ], $draft->improvements);
        $this->assertSame('Rewrite the conclusion.', $draft->nextstep);
        $this->assertFalse($draft->is_empty());
    }

    public function test_parses_markdown_variants_and_ignores_preamble(): void {
        $raw = "Here is a draft for the tutor:\n\n## **Strengths**\n* You define key terms.\n1. Your structure is clear.\n\n" .
            "**Areas for improvement:**\n- **argument quality**: Go deeper.\n- Use more data.\n\n### Next steps\n" .
            "- Read chapter 4\n  before resubmitting.";
        $draft = (new draft_parser())->parse($raw, ['Argument quality', 'Evidence']);

        $this->assertSame(['You define key terms.', 'Your structure is clear.'], $draft->strengths);
        $this->assertSame('Argument quality', $draft->improvements[0]['criterion'], 'Label not normalised to the guide');
        $this->assertSame('Go deeper.', $draft->improvements[0]['text']);
        $this->assertSame(draft_parser::GENERAL, $draft->improvements[1]['criterion']);
        $this->assertSame('Read chapter 4 before resubmitting.', $draft->nextstep);
    }

    public function test_heading_inline_text_is_kept(): void {
        $draft = (new draft_parser())->parse("Strengths: Strong opening.\nNext step: Proofread.");
        $this->assertSame(['Strong opening.'], $draft->strengths);
        $this->assertSame('Proofread.', $draft->nextstep);
    }

    public function test_criterion_named_like_a_heading_is_not_a_heading(): void {
        $raw = "STRENGTHS:\n- Fluent.\nIMPROVEMENTS:\nStrength of argument: Add a rebuttal.\nNEXT STEP:\nPlan first.";
        $draft = (new draft_parser())->parse($raw, ['Strength of argument']);
        $this->assertSame(['Fluent.'], $draft->strengths);
        $this->assertSame([['criterion' => 'Strength of argument', 'text' => 'Add a rebuttal.']], $draft->improvements);
    }

    public function test_partial_criterion_label_maps_to_known_name(): void {
        $raw = "IMPROVEMENTS:\n- Referencing: Use APA 7.";
        $draft = (new draft_parser())->parse($raw, ['Referencing and citation (APA)']);
        $this->assertSame('Referencing and citation (APA)', $draft->improvements[0]['criterion']);
    }

    public function test_unstructured_reply_falls_back_without_losing_text(): void {
        $raw = "Good work overall.\n\nTry to cite more sources next time.";
        $draft = (new draft_parser())->parse($raw);
        $this->assertFalse($draft->structured);
        $this->assertFalse($draft->is_empty());
        $html = $draft->to_html();
        $this->assertStringContainsString('<p>Good work overall.</p>', $html);
        $this->assertStringContainsString('<p>Try to cite more sources next time.</p>', $html);
    }

    public function test_empty_reply_is_empty(): void {
        $this->assertTrue((new draft_parser())->parse("   \n ")->is_empty());
        $this->assertTrue((new draft_parser())->parse("STRENGTHS:\nIMPROVEMENTS:\nNEXT STEP:")->is_empty());
    }

    public function test_html_escapes_model_output(): void {
        $raw = "STRENGTHS:\n- <script>alert(1)</script> bold claim\nIMPROVEMENTS:\n- <b>Evil</b>: x & y\nNEXT STEP:\n<img src=x>";
        $draft = (new draft_parser())->parse($raw);
        $html = $draft->to_html();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<p><strong>Strengths</strong></p>', $html);
        $this->assertStringContainsString('<p><strong>Suggested next step</strong></p>', $html);
    }

    public function test_plain_text_and_word_count(): void {
        $draft = (new draft_parser())->parse("STRENGTHS:\n- One two three.\nNEXT STEP:\nFour five.");
        $text = $draft->to_plain_text();
        $this->assertStringContainsString('One two three.', $text);
        $this->assertStringContainsString('Four five.', $text);
        // Headings (Strengths, Suggested next step) + 5 content words; list markers may count.
        $this->assertGreaterThanOrEqual(9, $draft->word_count());
        $this->assertLessThanOrEqual(10, $draft->word_count());
        $this->assertSame(['strengths', 'improvements', 'nextstep', 'structured'], array_keys($draft->to_array()));
    }
}
