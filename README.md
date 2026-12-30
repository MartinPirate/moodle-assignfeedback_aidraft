# AI-assisted feedback for Moodle assignments (`assignfeedback_aidraft`)

![CI](https://github.com/MartinPirate/moodle-assignfeedback_aidraft/actions/workflows/moodle-ci.yml/badge.svg)

**Requirements:** Moodle 5.0 (core AI subsystem) · PHP 8.2+ · **Maturity:** Beta 0.1.1

> **Needs an AI provider.** The plugin talks only to Moodle's core AI subsystem. You need an enabled
> `aiprovider_*` instance with the **Generate text** action (OpenAI, Azure AI, Ollama, ...). Nothing is
> sent anywhere until a provider is configured and the tutor has accepted the core AI usage policy.

![Editable AI draft in the feedback editor, with the "AI draft: review before releasing" banner](docs/screenshots/03-draft-inserted.png)

An assignment feedback plugin that adds a **Draft feedback** button to the grading page. It sends the
assignment brief, the rubric or marking-guide criteria and the student's submission to the AI
provider configured in core AI, and puts an editable draft into the feedback editor: strengths, one
improvement per marking criterion, and a suggested next step.

The tutor stays in charge. An AI draft is clearly marked, is **never shown to the student on its
own**, and is released only when a tutor ticks "I have reviewed this feedback" and saves. Every
generation, failure and release is written to an audit log.

## Contents

- [Why](#why)
- [Features](#features)
- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Providers](#providers)
- [Usage by role](#usage-by-role)
- [Privacy and data](#privacy-and-data)
- [Security notes](#security-notes)
- [Testing](#testing)
- [Status, limitations and roadmap](#status-limitations-and-roadmap)
- [Contributing and issues](#contributing-and-issues)
- [Licence](#licence)
- [Author](#author)

## Why

With many submissions per tutor per week, the slow part of marking is writing useful,
criterion-referenced comments, not choosing the mark. Students get feedback late, and its quality
depends on how tired the marker is. A first draft that already names the strengths and gives one
concrete improvement per criterion turns "write from scratch" into "check and edit". The academic
judgement stays with the tutor; the feedback gets faster and more consistent.

## Features

### Draft feedback panel on the grading page

![Grading page with the AI feedback draft panel above the feedback editor](docs/screenshots/01-grading-page.png)

*The panel sits above the plugin's own feedback editor. It shows the configured tone, the word limit
and a "Tutor review required" reminder. If drafting is not possible, the button is replaced by the
reason (no permission, plugin off for this assignment, switched off for the course, no provider).*

- One click asks the provider for a draft for the student currently being graded.
- If the editor already has text, the tutor is asked to confirm before it is replaced.
- After generation the panel shows what was sent (brief, marking guide or rubric with criterion
  count, online text with word count, file names) and lists files it skipped, for example
  "scan.pdf (not read)". It also says when a long submission was truncated.

### Core AI usage policy, asked first

![Core AI usage policy modal shown before the first request](docs/screenshots/02-ai-policy-modal.png)

*Before the first request the core `core_ai/policymodal` is shown. The draft is generated only after
the tutor accepts. The server checks acceptance again and refuses to generate without it.*

### Editable, clearly marked draft

![AI draft inserted into the editor with the review banner](docs/screenshots/03-draft-inserted.png)

*The draft lands in the editor as normal, editable text under a banner: "AI draft: review before
releasing". The banner stays on reload until the feedback is released. In the grading table, graders
see an "AI draft, not released" badge; students see nothing.*

The draft has three parts: **Strengths** (2 to 4 bullets), **What to improve** (one bullet per
marking criterion, or "General" when the assignment has no rubric or guide) and **Suggested next
step** (one sentence). Models do not always follow the format, so the parser accepts markdown
headings, bold labels, numbered lists and common heading variants, and falls back to unstructured
text instead of dropping anything.

### Explicit tutor release

![Tutor ticks "I have reviewed this feedback and it is ready for the student"](docs/screenshots/04-reviewed-ready-to-release.png)

*Feedback that started from an AI draft is released only when the tutor ticks "I have reviewed this
feedback and it is ready for the student" and saves the grading form. Unticking it later hides the
feedback again. Feedback a tutor types without using a draft needs no tick.*

### Audit trail

![Released feedback with the audit trail in the panel](docs/screenshots/05-released-with-audit-trail.png)

*Once released, the panel shows "Reviewed by a tutor" and the last five audit entries: who generated
the draft, who released it and how much of it they changed (% edited).*

The `assignfeedback_aidraft_log` table records:

| Action | Stored |
|---|---|
| `generated` | tutor, student, draft text, model, whether the submission was truncated |
| `accepted` | who released it, which draft, % edited compared with the draft |
| `failed` | error code (for example 429) and message |

The events `draft_generated` and `draft_accepted` also go to the standard Moodle log. The panel trail
is shown only to users with `assignfeedback/aidraft:viewlog`.

### Students see only reviewed feedback

![Student view showing only the released, reviewed feedback](docs/screenshots/06-student-sees-reviewed-feedback.png)

*Until release, the plugin reports itself as empty to the student view, the gradebook
(`text_for_gradebook`) and exports (`is_empty()` / `view()`), so unreviewed AI text cannot leak
through any of them.*

### Site-wide settings

![Admin settings page for AI-assisted feedback](docs/screenshots/07-admin-settings.png)

*Tone, word limit, submission cap, .docx/.txt reading, and the defaults for new assignments and for
courses. All settings are listed under [Configuration](#configuration).*

### Per-course switch

![AI feedback drafts switch in the course settings form](docs/screenshots/08-course-setting.png)

*An "AI feedback drafts" section in the standard course settings form, added through the
`core_course\hook\after_form_*` hooks. Only users with `assignfeedback/aidraft:managecourse` see and
can change it. A course that has never set it uses the site default.*

## How it works

```mermaid
flowchart TD
    A[Tutor clicks Draft feedback] --> B{core_ai policy accepted?}
    B -- no --> B1[core_ai/policymodal] -- accepted --> C
    B -- yes --> C[AJAX: assignfeedback_aidraft_generate_draft]
    C --> D[drafter checks: capabilities, plugin enabled,<br/>course switch, provider available,<br/>policy, student is a participant]
    D --> E[context_collector: brief, rubric or guide criteria,<br/>online text + .docx/.txt files]
    E --> F[prompt_builder: tone, word limit,<br/>fenced and truncated submission]
    F --> G["core_ai\manager::process_action(generate_text)"]
    G --> H[Configured AI provider<br/>OpenAI / Azure AI / Ollama / ...]
    H --> I[draft_parser: strengths, improvements<br/>per criterion, next step; HTML-escaped]
    I --> J[Draft inserted into the editor<br/>+ review banner]
    G -. error or 429 .-> L
    I --> L[(audit log: generated / failed<br/>+ draft_generated event)]
    J --> K{Tutor ticks 'I have reviewed'<br/>and saves?}
    K -- no --> K1[Saved, hidden from student]
    K -- yes --> M[Released to student and gradebook]
    M --> N[(audit log: accepted, % edited<br/>+ draft_accepted event)]
```

Generating only returns text to the browser. Nothing is stored in the student's feedback until the
tutor saves the grading form.

### What is sent to the AI provider

- Assignment name, description and activity instructions (plain text, capped at 4,000 characters).
- Marking guide criteria (short name, description, marker notes, max score) or rubric criteria and
  their levels.
- The student's **online text**, plus the text of submitted **.docx** and **.txt/.md** files (admin
  setting, on by default). **PDF submissions are not read**: core has no PDF text extractor and the
  plugin does not shell out to `pdftotext`. Skipped files are listed to the tutor.

The prompt tells the model to write to the student, base every point on the submission, not invent
quotes or sources, and **not suggest a mark**. The submission is fenced and the model is told to treat
it as data, not instructions.

### Which core_ai API it uses (Moodle 5.0, tested on 5.0.12)

- `core_ai\manager` obtained with `\core\di::get(\core_ai\manager::class)` (injected, so tests mock it).
- The core action `core_ai\aiactions\generate_text(contextid, userid, prompttext)` sent through
  `manager::process_action()`. Core picks the first enabled, configured provider instance that
  supports the action, applies its rate limits and logs it in `ai_action_register`. The plugin reads
  `response_generate_text::get_response_data()['generatedcontent']` and `model`.
- `manager::is_action_available(generate_text::class)` decides whether the button is available.
- `manager::get_user_policy_status()` together with `core_ai/policy` and `core_ai/policymodal`
  handle policy acceptance.

Moodle 4.5 shipped an earlier version of this API (several `manager` methods were static), so the
plugin requires Moodle 5.0.

It is a feedback subplugin, not an `aiplacement_*`, so it calls the manager directly as a consumer of
the core action. It needs no custom action class.

## Requirements

- Moodle 5.0 (`$plugin->requires = 2025041400`, supported range 5.0 only).
- PHP 8.2 or later. CI runs PHP 8.3.
- At least one enabled core AI provider instance with the **Generate text** action.
- The PHP `zip` extension (`ZipArchive`) to read `.docx` submissions. Without it, .docx files are
  skipped.

## Installation

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/assignfeedback_aidraft>, or install it from *Site administration >
Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-assignfeedback_aidraft/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `aidraft/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-assignfeedback_aidraft.git mod/assign/feedback/aidraft
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade
above).

## Configuration

Setup order:

1. *Site administration > AI > AI providers*: create and enable a provider instance with the
   **Generate text** action on.
2. *Site administration > Plugins > Activity modules > Assignment > Feedback plugins > AI-assisted
   feedback*: review the settings below.
3. In each course: *Settings > AI feedback drafts*: switch it on (unless the site default is on).
4. In each assignment: *Feedback types > AI-assisted feedback*: tick it. A marking guide or rubric is
   optional but gives better, per-criterion drafts.

### Admin settings

| Setting | Key | Default | What it does |
|---|---|---|---|
| Enabled by default | `assignfeedback_aidraft/default` | No | Ticks "AI-assisted feedback" by default on new assignments. |
| On for courses by default | `assignfeedback_aidraft/coursedefault` | No | Whether drafts are allowed in courses that have not set the course switch. |
| Tone | `assignfeedback_aidraft/tone` | Supportive | Tone the model is asked to write in: Supportive, Neutral, Formal or Direct. Any other value falls back to the default. |
| Word limit | `assignfeedback_aidraft/wordlimit` | 250 | Maximum draft length in words. Clamped to 50 to 800. |
| Maximum submission characters | `assignfeedback_aidraft/maxsubmissionchars` | 12000 | Longer submissions are cut at a word boundary and the model is told how much was left out. Clamped to 500 to 60,000. |
| Read .docx and .txt submissions | `assignfeedback_aidraft/includefiles` | Yes | Also send the text of submitted .docx, .txt and .md files, not just online text. PDF is never read. |

The page header links to the AI providers page and to the core AI policy acceptance report.

### Course setting

*Course settings > AI feedback drafts > Allow tutors to draft assignment feedback with AI.* Stored in
`assignfeedback_aidraft_course` with the user who last changed it. Shown only to users with
`assignfeedback/aidraft:managecourse`, and saved only when it was on the form. Courses without a
stored value follow **On for courses by default**.

### Assignment setting

*Assignment settings > Feedback types > AI-assisted feedback.* The standard on/off switch for a
feedback plugin; its default comes from **Enabled by default**. The plugin has no other per-assignment
settings. The criteria come from the assignment's active advanced grading method (marking guide or
rubric), if one is defined.

## Providers

Any provider that supports `generate_text` works, because the plugin only talks to core:

- **OpenAI** (`aiprovider_openai`, in core): API key + model (for example `gpt-4o`).
- **Azure AI** (`aiprovider_azureai`, in core): endpoint + key + deployment.
- **Ollama** (`aiprovider_ollama`, core since 5.0): self-hosted, for example `http://localhost:11434`
  with `llama3`. Submission text then never leaves your infrastructure.

Rate limits (per user and global) are the provider instance's, enforced by core. A 429 is shown to
the tutor as "rate limit reached" and audited as `failed`.

**Demo / offline provider.** `demo/aiprovider_aidraftdemo` is a tiny real `aiprovider_*` plugin. It
answers `generate_text` locally and deterministically from the prompt, with no network call and no
key. It exists so the demo and screenshots go through the real core_ai path. To use it, symlink it to
`ai/provider/aidraftdemo` and run the upgrade. It is not part of the plugin: it lives only in the Git
repository and is left out of the release ZIP. **Do not use it in production.** To switch to a real
provider, disable or delete the "Local demo provider (offline)" instance and enable OpenAI, Azure AI
or Ollama on the same page. The plugin needs no change.

### Demo data

```bash
php mod/assign/feedback/aidraft/cli/seed_demo.php --course=BUS101
```

This switches drafts on for the course and creates "Market entry strategy essay" with a
three-criterion marking guide and three online-text submissions of different quality (student1 to
student3). It also creates the offline demo provider instance if that plugin is installed. It is
idempotent. Run it only on a test site.

## Usage by role

### Administrator

1. Configure and enable an AI provider with **Generate text** (see [Providers](#providers)).
2. Set tone, word limit, submission cap, file reading and the two defaults.
3. Decide who may generate drafts. By default teachers, editing teachers and managers can; override
   `assignfeedback/aidraft:generate` per role or context if needed.
4. Open the core AI policy acceptance report (`/ai/policy_acceptance_report.php`, linked from the
   plugin's settings page) to see which users have accepted the AI usage policy.

### Teacher / tutor

1. Make sure the course switch is on and "AI-assisted feedback" is ticked in the assignment.
2. Open a submission on the grading page and click **Draft feedback**. Accept the AI usage policy the
   first time.
3. Read the draft against the submission. Edit, cut or rewrite as needed. The banner stays until you
   release it.
4. Tick **I have reviewed this feedback and it is ready for the student** and save. If you save
   without the tick, the draft is kept but stays hidden from the student.
5. Use the audit trail in the panel to see earlier generations and releases for that student.

### Student

Nothing changes for students. They see the AI-assisted feedback only after a tutor has released it,
and only when grades are released under the assignment's normal rules. Unreleased drafts do not
appear in the assignment view or the gradebook.

## Privacy and data

Declared in `classes/privacy/provider.php` (implements the core metadata provider and the
`mod_assign` feedback provider interfaces).

- **Sent externally:** when a tutor clicks **Draft feedback**, the assignment brief, the grading
  criteria and the student's submission text go to the AI provider configured in core AI. This is
  declared as the `aiprovider` external location, and the `core_ai` subsystem is linked (core logs the
  action in `ai_action_register`).
- **Stored by the plugin:**
  - `assignfeedback_aidraft`: feedback text, whether it started from an AI draft, whether it was
    released, who released it and when.
  - `assignfeedback_aidraft_log`: one row per generation, failure and release (tutor, student,
    action, generated text, % edited, time).
  - `assignfeedback_aidraft_course`: the per-course switch and who last changed it.
- **Export and deletion:** the provider exports and deletes feedback and audit rows for students and
  for tutors, per grade, per set of grades and per assignment context.
- To keep submission text inside your own infrastructure, use a self-hosted provider such as Ollama.

## Security notes

Capabilities (`db/access.php`):

| Capability | Context | Risk | Default roles |
|---|---|---|---|
| `assignfeedback/aidraft:generate` | module | `RISK_PERSONAL` (sends submission text to the provider) | teacher, editing teacher, manager |
| `assignfeedback/aidraft:managecourse` | course | `RISK_CONFIG` | editing teacher, manager |
| `assignfeedback/aidraft:viewlog` | module | none | teacher, editing teacher, manager |

Checks in code:

- **Web service** `assignfeedback_aidraft_generate_draft` (`db/services.php`, AJAX, type write) runs
  through core's AJAX layer, which requires a logged-in session and a valid sesskey. It validates its
  parameters, calls `validate_context()` and `require_capability()` for both `mod/assign:grade` and
  `assignfeedback/aidraft:generate`.
- **Drafter** (`classes/local/drafter.php`) checks again: capabilities, plugin enabled on the
  assignment, course switch, provider available, `manager::get_user_policy_status()`, and that the
  student is a participant in the assignment.
- **Release** happens in the plugin's `save()` from the standard grading form (sesskey-protected
  moodleform), inside a database transaction. A draft log id posted with the form is trusted only if
  it belongs to the same assignment and student; a forged or foreign id is ignored.
- **Output:** every string from the model is HTML-escaped before it reaches the editor. Over-long
  replies are cut at 20,000 characters.
- **Bounded input:** tone is checked against a fixed list; word limit and submission cap are clamped;
  the brief is capped at 4,000 characters. Only `.docx` files up to 10 MB whose `word/document.xml` is
  up to 5 MB are read (zip-bomb guard).
- No API keys are stored by this plugin; credentials live in the core provider instance.

## Testing

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite assignfeedback_aidraft_testsuite
```

There are 51 PHPUnit tests. Tests never call an AI service: `core_ai\manager` is replaced in DI with
a mock. One end-to-end test runs through the real manager with the offline demo provider and is
skipped if that provider is not installed.

- `prompt_builder_test`: brief + criteria + submission layout, truncation at a word boundary with marker and count, brief cap, setting clamps, tone validation.
- `draft_parser_test`: requested format, markdown variants, criterion-label normalisation, headings vs. look-alike criteria, unstructured fallback, HTML escaping.
- `drafter_test`: marking guide and rubric in the prompt, audit row + event, disabled course (no AI call), site default, capability/prohibit, policy not accepted, no provider, plugin off, 429 audited, empty submission, non-participant, truncation flag, `.docx` extraction (PDF skipped), edit ratio.
- `feedback_plugin_test`: unreviewed draft hidden from student and gradebook, release + accepted audit with % edited, withdrawing a release, hand-written feedback, foreign draft id ignored, clearing resets, `is_feedback_modified`, `delete_instance`.
- `course_settings_test`: default/upsert, course-form hook saves only when the field was on the form, field shown only with capability.
- `privacy/provider_test`: metadata declares the AI-provider transfer, export (student and tutor scope), contexts/user ids, delete for grade, context and grades.
- `external/generate_draft_test`: web service output, students refused, end-to-end via core_ai.

**CI:** `.github/workflows/moodle-ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/)
on every push to `main`, on tags and on pull requests, against `MOODLE_500_STABLE` with PHP 8.3 on
PostgreSQL and MySQL. Steps: PHP lint, Moodle code checker (zero warnings), PHPDoc checker, validate,
upgrade savepoints, Mustache lint, Grunt (zero lint warnings) and PHPUnit (fail on warning). The
`demo/` folder is excluded from these checks.

## Status, limitations and roadmap

**Status:** Beta (0.1.1). Works end to end on Moodle 5.0 with the core AI path; not yet listed in the
Moodle plugins directory.

**Limitations:**

- PDF submissions are not read (see [What is sent](#what-is-sent-to-the-ai-provider)).
- The draft goes into this plugin's own feedback editor, not the core "Feedback comments" editor.
  That is deliberate: it is what lets the plugin hide unreviewed AI text from students.
- Team (group) submissions use the group's submission text. The release is per student grade.
- One provider path only: core picks the first enabled provider instance that supports
  `generate_text`; the plugin does not choose a provider per course.
- Moodle 4.5 and earlier are not supported.

**Possible next steps:** PDF text extraction, and support for later Moodle releases as they ship.

## Contributing and issues

Bug reports and feature requests: <https://github.com/MartinPirate/moodle-assignfeedback_aidraft/issues>.

Pull requests are welcome. Please keep them passing the CI workflow above (Moodle coding style, PHPDoc,
PHPUnit) and add tests for behaviour changes.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Martin Kiragu, <https://github.com/MartinPirate>. Copyright 2026.
