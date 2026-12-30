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
use core_ai\aiactions\generate_text;
use core_ai\manager;
use moodle_exception;

/**
 * Orchestrates one "Draft feedback" request.
 *
 * Checks (in order): capability, plugin enabled on the assignment, course switch, core_ai policy
 * acceptance, provider availability. Then collects context, builds the prompt, calls
 * core_ai\manager::process_action() with a core generate_text action (so provider choice,
 * rate limits and the ai_action_register log are all core's), parses the reply and audits it.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class drafter {
    /** @var manager The core AI manager. */
    protected manager $manager;

    /**
     * Constructor. Collaborators are injectable for tests; defaults come from core DI / config.
     *
     * @param assign $assign
     * @param manager|null $manager
     * @param prompt_builder|null $builder
     * @param draft_parser|null $parser
     * @param context_collector|null $collector
     */
    public function __construct(
        /** @var assign The assignment. */
        protected assign $assign,
        ?manager $manager = null,
        /** @var prompt_builder|null Prompt builder. */
        protected ?prompt_builder $builder = null,
        /** @var draft_parser|null Parser. */
        protected ?draft_parser $parser = null,
        /** @var context_collector|null Context collector. */
        protected ?context_collector $collector = null,
    ) {
        $this->manager = $manager ?? \core\di::get(manager::class);
        $this->builder = $builder ?? prompt_builder::from_config();
        $this->parser = $parser ?? new draft_parser();
        $this->collector = $collector ?? new context_collector($assign);
    }

    /**
     * Why drafting is unavailable for this tutor, or null when it is available.
     *
     * Returns a lang string identifier so the UI can explain itself.
     *
     * @param int $tutorid
     * @return string|null
     */
    public function get_unavailable_reason(int $tutorid): ?string {
        $context = $this->assign->get_context();
        if (
            !has_capability('mod/assign:grade', $context, $tutorid) ||
                !has_capability('assignfeedback/aidraft:generate', $context, $tutorid)
        ) {
            return 'error:nopermission';
        }
        $plugin = $this->assign->get_feedback_plugin_by_type('aidraft');
        if (!$plugin || !$plugin->is_enabled()) {
            return 'error:pluginnotenabled';
        }
        if (!course_settings::is_enabled((int) $this->assign->get_course()->id)) {
            return 'error:coursedisabled';
        }
        if (!$this->manager->is_action_available(generate_text::class)) {
            return 'error:noprovider';
        }
        return null;
    }

    /**
     * Has the tutor accepted the core AI usage policy?
     *
     * @param int $tutorid
     * @return bool
     */
    public function has_accepted_policy(int $tutorid): bool {
        return (bool) manager::get_user_policy_status($tutorid);
    }

    /**
     * Generate a draft. Never writes to the student-visible feedback.
     *
     * @param int $studentid
     * @param int $tutorid
     * @return array ['draft' => draft, 'logid' => int, 'truncated' => bool, 'sources' => string[], 'model' => ?string]
     * @throws moodle_exception When the tutor may not draft, or the provider failed.
     */
    public function generate(int $studentid, int $tutorid): array {
        $reason = $this->get_unavailable_reason($tutorid);
        if ($reason !== null) {
            throw new moodle_exception($reason, 'assignfeedback_aidraft');
        }
        if (!$this->has_accepted_policy($tutorid)) {
            throw new moodle_exception('error:policynotaccepted', 'assignfeedback_aidraft');
        }
        if (!$this->assign->get_participant($studentid)) {
            throw new moodle_exception('error:notparticipant', 'assignfeedback_aidraft');
        }

        $assignid = (int) $this->assign->get_instance()->id;
        $includefiles = (bool) get_config('assignfeedback_aidraft', 'includefiles');
        $context = $this->collector->collect($studentid, $includefiles);
        if (trim($context->submissiontext) === '') {
            throw new moodle_exception('error:nosubmissiontext', 'assignfeedback_aidraft');
        }
        $prompt = $this->builder->build($context);

        $action = new generate_text(
            contextid: $this->assign->get_context()->id,
            userid: $tutorid,
            prompttext: $prompt,
        );
        $response = $this->manager->process_action($action);

        if (!$response->get_success()) {
            $code = $response->get_errorcode();
            audit_log::record_failed($assignid, $studentid, $tutorid, $code, $response->get_errormessage());
            $errorkey = $code === 429 ? 'error:ratelimited' : ($code === -1 ? 'error:noprovider' : 'error:providerfailed');
            throw new moodle_exception(
                $errorkey,
                'assignfeedback_aidraft',
                '',
                null,
                $code . ': ' . $response->get_errormessage()
            );
        }

        $data = $response->get_response_data();
        $draft = $this->parser->parse((string) ($data['generatedcontent'] ?? ''), $context->get_criterion_names());
        if ($draft->is_empty()) {
            audit_log::record_failed($assignid, $studentid, $tutorid, 0, 'Empty response from provider');
            throw new moodle_exception('error:emptyresponse', 'assignfeedback_aidraft');
        }

        $model = $data['model'] ?? $response->get_model_used();
        $logid = audit_log::record_generated(
            $assignid,
            $studentid,
            $tutorid,
            $draft->to_plain_text(),
            $model,
            $this->builder->was_truncated()
        );

        \assignfeedback_aidraft\event\draft_generated::create([
            'context' => $this->assign->get_context(),
            'objectid' => $logid,
            'userid' => $tutorid,
            'relateduserid' => $studentid,
        ])->trigger();

        return [
            'draft' => $draft,
            'logid' => $logid,
            'truncated' => $this->builder->was_truncated(),
            'sources' => $context->sources,
            'model' => $model,
        ];
    }
}
