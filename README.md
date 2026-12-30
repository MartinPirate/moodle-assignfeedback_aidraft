# AI-assisted feedback for Moodle assignments (`assignfeedback_aidraft`)

**Requirements:** Moodle 5.0 (core AI subsystem) · PHP 8.2+ · **Maturity:** Beta (0.1.0) · [![Moodle plugin CI](https://github.com/MartinPirate/moodle-assignfeedback_aidraft/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/MartinPirate/moodle-assignfeedback_aidraft/actions/workflows/moodle-ci.yml)

**Needs an AI provider:** any core `aiprovider_*` instance with the *Generate text* action (OpenAI,
Azure AI, Ollama, ...). The plugin sends nothing until a provider is configured and the tutor
accepts the core AI policy.

An assignment feedback plugin that gives tutors a **Draft feedback** button on the grading page.
It sends the assignment brief, the rubric or marking-guide criteria and the student's submission
to the AI provider configured in Moodle's core AI subsystem. Then it puts an editable draft into
the feedback editor: strengths, one improvement per criterion, and a suggested next step.

The tutor stays in charge. An AI draft is clearly marked, is **never shown to the student on its own**,
and is released only when a tutor ticks "I have reviewed this feedback" and saves. Every generation
and every release is audited.

![Draft inserted with the review banner](docs/screenshots/03-draft-inserted.png)

## Why

At scale (thousands of online students, many submissions per tutor per week), the slow part of
marking is writing useful, criterion-referenced comments, not choosing the mark. Students get
feedback late, and its quality depends on how tired the marker is. A first draft that already
names the strengths and gives one concrete improvement per marking-guide criterion turns "write
from scratch" into "check and edit". That keeps the academic judgement with the tutor and makes
feedback more consistent and faster to return.

## Human-in-the-loop design

| Guarantee | How it is enforced |
|---|---|
| AI text is clearly marked | A banner reading "AI draft: review before releasing" appears above the editor as soon as a draft is inserted, and stays on reload until the feedback is released. Graders see an "AI draft, not released" badge in the grading table. |
| Never auto-released | Generating only returns text to the browser. Nothing is saved until the tutor saves the grading form. Feedback that started from an AI draft stays hidden from the student, the gradebook (`text_for_gradebook`) and `is_empty()`/`view()` until the release box is ticked. |
| Tutor must accept | "I have reviewed this feedback and it is ready for the student" checkbox. Unticking it hides the feedback again. A forged or foreign draft id is ignored (checked against the assignment and the student). |
| Audit | `assignfeedback_aidraft_log` records `generated` (tutor, student, draft text, model, truncated?), `accepted` (who released it, which draft, **% edited** compared with the draft) and `failed` (error code, for example 429). The two events `draft_generated` and `draft_accepted` go to the standard log. The last five entries show in the grading panel (capability `viewlog`). |
| Per-course switch | "AI feedback drafts" checkbox in the standard course settings form, added through the `core_course\hook\after_form_*` hooks. Only users with `assignfeedback/aidraft:managecourse` can change it. A course with no setting uses a site default. |
| core_ai policy | Before the first request the core AI usage-policy modal (`core_ai/policymodal`) is shown. The server refuses to generate if `manager::get_user_policy_status()` is false. |
| Rate limits | Provider user/global rate limits are core's (`provider::is_request_allowed`). A 429 is shown as "rate limit reached" and audited. |
| Prompt safety | The submission is fenced and the model is told to treat it as data. No marks are suggested. Every model string is HTML-escaped before it reaches the editor. |
| Bounded input | Tone is validated against a list. The word limit (50 to 800) and submission cap (500 to 60,000 chars) are clamped. Long submissions are cut at a word boundary and the model is told they were truncated. The brief is capped at 4,000 chars. Only `.docx` files up to 10 MB with `document.xml` up to 5 MB are read (zip-bomb guard). |

## Which core_ai API it uses (Moodle 5.0, tested on 5.0.12)

- `core_ai\manager` obtained with `\core\di::get(\core_ai\manager::class)` (injected, so tests mock it).
- The core action `core_ai\aiactions\generate_text(contextid, userid, prompttext)` sent through
  `manager::process_action()`. Core picks the first enabled, configured provider instance that
  supports the action, applies its rate limits and logs it in `ai_action_register`. The plugin
  reads `response_generate_text::get_response_data()['generatedcontent']` and `model`.
- `manager::is_action_available(generate_text::class)` decides whether the button appears.
- `manager::get_user_policy_status()` / `core_ai/policy` + `core_ai/policymodal` handle policy acceptance.

Moodle 4.5 shipped an earlier version of this API (several `manager` methods were static), so the
plugin requires Moodle 5.0.

It is a feedback subplugin, not an `aiplacement_*`, so it calls the manager directly as a consumer of
the core action. It needs no custom action class.

## What is sent to the AI provider

- Assignment name, description and activity instructions (plain text).
- Marking guide criteria (short name, description, marker notes, max score) or rubric criteria and levels.
- The student's **online text**, plus the text of submitted **.docx** and **.txt/.md** files (admin
  setting, on by default). **PDF is not read**: core has no PDF text extractor and the plugin does not
  shell out to `pdftotext`. Skipped files are listed to the tutor ("scan.pdf (not read)").

The privacy provider declares this as an external location (`aiprovider`) and links `core_ai`.
It also exports and deletes the feedback and audit rows.

## Install

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/assignfeedback_aidraft>, or install it from *Site administration > Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-assignfeedback_aidraft/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `aidraft/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-assignfeedback_aidraft.git mod/assign/feedback/aidraft
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade above).

## Configuration

1. *Site administration > AI > AI providers*: create and enable a provider instance with the **Generate text** action on.
2. *Site administration > Plugins > Activity modules > Assignment > Feedback plugins > AI-assisted feedback*: tone, word limit, submission cap, .docx reading, defaults.
3. In a course: *Settings > AI feedback drafts*: switch it on.
4. In an assignment: *Feedback types > AI-assisted feedback*: enable it (optionally with a marking guide or rubric).

### Providers

Any provider that supports `generate_text` works, because the plugin only talks to core:

- **OpenAI** (`aiprovider_openai`, in core): API key + model (for example `gpt-4o`).
- **Azure AI** (`aiprovider_azureai`, in core): endpoint + key + deployment.
- **Ollama** (`aiprovider_ollama`, core since 5.0): self-hosted, for example `http://localhost:11434` with `llama3`. Submission text then never leaves your infrastructure.

**Demo / offline provider.** `demo/aiprovider_aidraftdemo` is a tiny real `aiprovider_*` plugin. It
answers `generate_text` locally and deterministically from the prompt, with no network call and no
key. It exists so the demo and screenshots go through the real core_ai path. To use it, symlink it
to `ai/provider/aidraftdemo` and run the upgrade. It is not part of the plugin: it lives only in the
Git repository and is left out of the release ZIP. The seed script creates an enabled instance of it.
**Do not use it in production.** To switch to a real provider, disable or delete the "Local demo
provider (offline)" instance and enable OpenAI, Azure AI or Ollama on the same page. The plugin needs
no change.

### Demo data

```bash
php mod/assign/feedback/aidraft/cli/seed_demo.php --course=BUS101
```

This switches drafts on for the course and creates "Market entry strategy essay" with a three-criterion
marking guide and three online-text submissions of different quality (student1 to student3). It also
creates the offline demo provider instance if that plugin is installed. It is idempotent.

## Screenshots

| | |
|---|---|
| ![Grading page](docs/screenshots/01-grading-page.png) Grading page with the **Draft feedback** panel | ![Policy](docs/screenshots/02-ai-policy-modal.png) Core AI usage policy, asked first |
| ![Draft](docs/screenshots/03-draft-inserted.png) Editable draft + "AI draft: review before releasing" banner | ![Reviewed](docs/screenshots/04-reviewed-ready-to-release.png) Tutor ticks "I have reviewed this feedback" |
| ![Released](docs/screenshots/05-released-with-audit-trail.png) Released, with the audit trail | ![Student](docs/screenshots/06-student-sees-reviewed-feedback.png) Student sees only reviewed feedback |
| ![Settings](docs/screenshots/07-admin-settings.png) Admin settings | ![Course](docs/screenshots/08-course-setting.png) Per-course switch in course settings |

## Tests

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite assignfeedback_aidraft_testsuite
```

There are 51 tests and 216 assertions. Tests never call an AI service: `core_ai\manager` is replaced
in DI with a mock, and one end-to-end test runs through the real manager with the offline provider
(it is skipped if that provider is not installed).

- `prompt_builder_test`: brief + criteria + submission layout, truncation at a word boundary with marker and count, brief cap, setting clamps, tone validation.
- `draft_parser_test`: requested format, markdown variants, criterion-label normalisation, headings vs. look-alike criteria, unstructured fallback, HTML escaping.
- `drafter_test`: marking guide and rubric in the prompt, audit row + event, disabled course (no AI call), site default, capability/prohibit, policy not accepted, no provider, plugin off, 429 audited, empty submission, non-participant, truncation flag, `.docx` extraction (PDF skipped), edit ratio.
- `feedback_plugin_test`: unreviewed draft hidden from student and gradebook, release + accepted audit with % edited, withdrawing a release, hand-written feedback, foreign draft id ignored, clearing resets, `is_feedback_modified`, `delete_instance`.
- `course_settings_test`: default/upsert, course-form hook saves only when the field was on the form, field shown only with capability.
- `privacy/provider_test`: metadata declares the AI-provider transfer, export (student and tutor scope), contexts/user ids, delete for grade, context and grades.
- `external/generate_draft_test`: web service output, students refused, end-to-end via core_ai.

## Capabilities

- `assignfeedback/aidraft:generate`: teacher, editing teacher, manager (`RISK_PERSONAL`: sends submission text to the provider). `mod/assign:grade` is also required.
- `assignfeedback/aidraft:managecourse`: editing teacher, manager.
- `assignfeedback/aidraft:viewlog`: teacher, editing teacher, manager.

## Limitations / next steps

- PDF submissions are not read (see above).
- The draft goes into this plugin's own feedback editor, not the core "Feedback comments" editor. That is deliberate: it is what lets the plugin hide unreviewed AI text from students.
- Team (group) submissions use the group's submission text. The release is per student grade.

## Privacy

When a tutor clicks **Draft feedback**, the assignment brief, the grading criteria and the student's
submission text are sent to the AI provider configured in core AI (declared as the `aiprovider`
external location; core also logs the action in `ai_action_register`). The plugin stores the draft and
released feedback (`assignfeedback_aidraft`) and an audit row per generation and release
(`assignfeedback_aidraft_log`: tutor, student, action, generated text, % edited). The per-course switch
(`assignfeedback_aidraft_course`) records who changed it. The Privacy API provider
exports and deletes them for students and tutors. Use a self-hosted provider such as Ollama to keep
submission text inside your own infrastructure.

## Issues and support

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-assignfeedback_aidraft/issues>.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

Copyright 2026 Martin Kiragu.
