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

/**
 * English strings for assignfeedback_aidraft.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aidraft:generate'] = 'Generate AI feedback drafts';
$string['aidraft:managecourse'] = 'Switch AI feedback drafts on or off for a course';
$string['aidraft:viewlog'] = 'View the AI feedback draft audit trail';
$string['banner:releasedtext'] = 'A tutor reviewed this AI-assisted feedback. It is visible to the student once grades are released.';
$string['banner:releasedtitle'] = 'Reviewed by a tutor';
$string['banner:text'] = 'This text was written by AI. The student cannot see it until you edit it as needed, tick "I have reviewed this feedback" and save.';
$string['banner:title'] = 'AI draft: review before releasing';
$string['briefname'] = 'Assignment: {$a}';
$string['confirm:replace'] = 'The feedback box already has text. Replace it with the new AI draft?';
$string['confirm:replacebutton'] = 'Replace';
$string['confirm:replacetitle'] = 'Replace feedback?';
$string['coursesetting:enabled'] = 'AI feedback drafts';
$string['coursesetting:enabled_help'] = 'When on, tutors in this course can ask the site\'s AI provider for a first draft of assignment feedback. Drafts are never shown to students until a tutor reviews and releases them. The student\'s submission text is sent to the AI provider configured by the site administrator.';
$string['coursesetting:enabled_label'] = 'Allow tutors to draft assignment feedback with AI';
$string['coursesetting:header'] = 'AI feedback drafts';
$string['default'] = 'Enabled by default';
$string['default_help'] = 'If set, AI-assisted feedback is enabled by default for all new assignments.';
$string['details:generated'] = 'Generated just now · {$a} words';
$string['details:sources'] = 'Sent: {$a}';
$string['details:truncated'] = 'The submission was long, so only the first part was sent.';
$string['draft:improvements'] = 'What to improve';
$string['draft:nextstep'] = 'Suggested next step';
$string['draft:strengths'] = 'Strengths';
$string['enabled'] = 'AI-assisted feedback';
$string['enabled_help'] = 'If enabled, markers get a "Draft feedback" button that asks the site\'s AI provider for a first draft (strengths, improvements per marking criterion, next step). Drafts stay hidden from students until a marker reviews and releases them.';
$string['error:coursedisabled'] = 'AI feedback drafts are switched off for this course.';
$string['error:coursedisabled:short'] = 'AI drafts are switched off for this course (Course settings > AI feedback drafts).';
$string['error:emptyresponse'] = 'The AI provider returned an empty draft. Please try again.';
$string['error:nopermission'] = 'You do not have permission to generate AI feedback drafts.';
$string['error:nopermission:short'] = 'You do not have permission to generate AI drafts.';
$string['error:noprovider'] = 'No AI provider is set up for text generation. Ask your site administrator to configure one under Site administration > AI.';
$string['error:noprovider:short'] = 'No AI provider is set up for text generation.';
$string['error:nosubmissiontext'] = 'This student has no text the AI can read yet (online text, .docx or .txt).';
$string['error:notparticipant'] = 'That user is not a participant in this assignment.';
$string['error:pluginnotenabled'] = 'AI-assisted feedback is not enabled for this assignment.';
$string['error:pluginnotenabled:short'] = 'AI-assisted feedback is not enabled for this assignment.';
$string['error:policynotaccepted'] = 'You need to accept the AI usage policy before generating drafts.';
$string['error:providerfailed'] = 'The AI provider could not produce a draft. Please try again later.';
$string['error:ratelimited'] = 'The AI rate limit has been reached. Please wait a little and try again.';
$string['event:draft_accepted'] = 'AI-assisted feedback reviewed and released';
$string['event:draft_generated'] = 'AI feedback draft generated';
$string['panel:button'] = 'Draft feedback';
$string['panel:drafting'] = 'Drafting…';
$string['panel:humanreview'] = 'Tutor review required';
$string['panel:subtitle'] = 'Drafts strengths, an improvement per marking criterion and a next step from the brief and the student\'s work. You edit and release it.';
$string['panel:title'] = 'AI feedback draft';
$string['panel:tone'] = 'Tone: {$a}';
$string['panel:trail'] = 'Audit trail';
$string['panel:wordlimit'] = 'Up to {$a} words';
$string['pluginname'] = 'AI-assisted feedback';
$string['privacy:metadata:aiassisted'] = 'Whether the feedback started from an AI draft.';
$string['privacy:metadata:aiprovider'] = 'When a tutor clicks "Draft feedback", the student\'s submission text, the assignment brief and the marking criteria are sent through Moodle\'s AI subsystem to the AI provider configured by the site administrator, which returns a feedback draft.';
$string['privacy:metadata:aiprovider:assignmentbrief'] = 'The assignment name, description and instructions.';
$string['privacy:metadata:aiprovider:criteria'] = 'The rubric or marking guide criteria.';
$string['privacy:metadata:aiprovider:submissiontext'] = 'The student\'s online text submission and the text of any .docx or .txt files they submitted.';
$string['privacy:metadata:assignmentid'] = 'Assignment ID.';
$string['privacy:metadata:core_ai'] = 'Requests are processed and logged by Moodle\'s AI subsystem.';
$string['privacy:metadata:course'] = 'Per-course switch for AI feedback drafts.';
$string['privacy:metadata:course:courseid'] = 'The course.';
$string['privacy:metadata:course:usermodified'] = 'The user who last changed the switch.';
$string['privacy:metadata:feedback'] = 'Feedback written by a tutor, possibly starting from an AI draft.';
$string['privacy:metadata:feedbacktext'] = 'The feedback text.';
$string['privacy:metadata:gradeid'] = 'The grade the feedback belongs to.';
$string['privacy:metadata:log'] = 'Audit trail of AI draft generation and release.';
$string['privacy:metadata:log:action'] = 'What happened: generated, accepted or failed.';
$string['privacy:metadata:log:editratio'] = 'How much of the AI draft the tutor changed before releasing it.';
$string['privacy:metadata:log:generatedtext'] = 'The draft returned by the AI provider.';
$string['privacy:metadata:log:studentid'] = 'The student whose submission the draft is about.';
$string['privacy:metadata:log:timecreated'] = 'When it happened.';
$string['privacy:metadata:log:userid'] = 'The tutor who performed the action.';
$string['privacy:metadata:released'] = 'Whether a tutor released the feedback to the student.';
$string['privacy:metadata:reviewedby'] = 'The tutor who reviewed and released the feedback.';
$string['privacy:metadata:timereviewed'] = 'When the feedback was released.';
$string['privacy:path'] = 'AI-assisted feedback';
$string['release:label'] = 'I have reviewed this feedback and it is ready for the student';
$string['release:label_help'] = 'Feedback that started from an AI draft stays hidden from the student, the gradebook and exports until this box is ticked and the form saved. Feedback you type yourself without an AI draft does not need this.';
$string['settings:coursedefault'] = 'On for courses by default';
$string['settings:coursedefault_help'] = 'Whether AI feedback drafts are allowed in courses that have not set the switch in their course settings.';
$string['settings:default'] = 'Enabled by default';
$string['settings:default_help'] = 'If set, AI-assisted feedback is enabled by default for all new assignments.';
$string['settings:includefiles'] = 'Read .docx and .txt submissions';
$string['settings:includefiles_help'] = 'Also send the text of submitted .docx and .txt files, not just online text. PDF files are not read.';
$string['settings:maxsubmissionchars'] = 'Maximum submission characters';
$string['settings:maxsubmissionchars_help'] = 'Longer submissions are cut at a word boundary and the AI is told the text was truncated. Between {$a->min} and {$a->max}.';
$string['settings:providerinfo'] = 'Drafts are generated through Moodle\'s AI subsystem with the core "Generate text" action. Choose and configure the provider (OpenAI, Azure AI, Ollama...) under <a href="{$a->providers}">AI providers</a>; its rate limits apply. Tutors must accept the AI usage policy (<a href="{$a->policy}">acceptance report</a>).';
$string['settings:tone'] = 'Tone';
$string['settings:tone_help'] = 'The tone the AI is asked to write in.';
$string['settings:wordlimit'] = 'Word limit';
$string['settings:wordlimit_help'] = 'Maximum length of a draft, in words. Between {$a->min} and {$a->max}.';
$string['source:brief'] = 'brief';
$string['source:file'] = 'file {$a}';
$string['source:fileskipped'] = '{$a} (not read)';
$string['source:guide'] = 'marking guide ({$a} criteria)';
$string['source:onlinetext'] = 'online text ({$a} words)';
$string['source:rubric'] = 'rubric ({$a} criteria)';
$string['status:pending'] = 'AI draft, not released';
$string['tone:direct'] = 'Direct';
$string['tone:formal'] = 'Formal';
$string['tone:neutral'] = 'Neutral';
$string['tone:supportive'] = 'Supportive';
$string['trail:accepted'] = 'Reviewed and released by {$a->name} ({$a->ratio}% edited)';
$string['trail:failed'] = 'Draft request failed ({$a->name})';
$string['trail:generated'] = 'Draft generated by {$a->name}';
