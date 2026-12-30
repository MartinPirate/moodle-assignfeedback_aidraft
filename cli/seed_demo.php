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
 * Demo seed: an assignment with a marking guide and three online-text submissions.
 *
 * Idempotent. Also switches AI drafts on for the course and, when the offline demo provider
 * (aiprovider_aidraftdemo) is installed, creates an enabled instance of it so the demo never
 * calls an external AI service.
 *
 * Run from the Moodle root: php mod/assign/feedback/aidraft/cli/seed_demo.php [--course=BUS101]
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Work when the plugin is symlinked into Moodle (dev setups): resolve config.php from the
// script path as invoked, not from the symlink target.
$script = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
if ($script !== '' && $script[0] !== '/') {
    $script = getcwd() . '/' . $script;
}
$configcandidates = [dirname($script, 6) . '/config.php', dirname(__DIR__, 5) . '/config.php'];
$configfile = null;
foreach ($configcandidates as $candidate) {
    if (is_readable($candidate)) {
        $configfile = $candidate;
        break;
    }
}
if ($configfile === null) {
    fwrite(STDERR, "Cannot find Moodle config.php; run this from the Moodle root.\n");
    exit(1);
}
require($configfile);
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

[$options] = cli_get_params(['course' => 'BUS101', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln("Seed the AI feedback draft demo.\n--course=SHORTNAME  Course to use (default BUS101)");
    exit(0);
}

\core\session\manager::set_user(get_admin());

$course = $DB->get_record('course', ['shortname' => clean_param($options['course'], PARAM_TEXT)], '*', MUST_EXIST);
\assignfeedback_aidraft\local\course_settings::set_enabled((int) $course->id, true, (int) get_admin()->id);
cli_writeln("AI feedback drafts switched on for course {$course->shortname} (id {$course->id}).");

// Offline demo provider instance (never an external service).
$manager = \core\di::get(\core_ai\manager::class);
if (class_exists(\aiprovider_aidraftdemo\provider::class)) {
    $existing = $manager->get_provider_records(['provider' => \aiprovider_aidraftdemo\provider::class]);
    if (!$existing) {
        $manager->create_provider_instance(
            classname: \aiprovider_aidraftdemo\provider::class,
            name: 'Local demo provider (offline)',
            enabled: true,
            config: ['enableuserratelimit' => true, 'userratelimit' => 30],
        );
        cli_writeln('Created an enabled "Local demo provider (offline)" AI provider instance.');
    } else {
        cli_writeln('Demo AI provider instance already present.');
    }
} else {
    cli_writeln('aiprovider_aidraftdemo is not installed: configure a real provider under Site administration > AI.');
}

// The assignment.
$name = 'Market entry strategy essay';
$intro = '<p>A Nairobi-based maker of solar lanterns wants to start selling in Uganda.</p>' .
    '<p>In <strong>400 to 600 words</strong>, recommend a market entry strategy (exporting, a local distributor, ' .
    'a joint venture or a subsidiary). Justify your choice with evidence about the Ugandan market and refer to at ' .
    'least two sources using APA 7.</p>';
$assignrecord = $DB->get_record('assign', ['course' => $course->id, 'name' => $name]);
if (!$assignrecord) {
    $moduleinfo = (object) [
        'modulename' => 'assign',
        'course' => $course->id,
        'section' => 1,
        'visible' => 1,
        'name' => $name,
        'introeditor' => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0],
        'showdescription' => 0,
        'alwaysshowdescription' => 1,
        'submissiondrafts' => 0,
        'requiresubmissionstatement' => 0,
        'sendnotifications' => 0,
        'sendlatenotifications' => 0,
        'sendstudentnotifications' => 0,
        'duedate' => time() - DAYSECS,
        'allowsubmissionsfromdate' => time() - 14 * DAYSECS,
        'cutoffdate' => 0,
        'gradingduedate' => time() + 7 * DAYSECS,
        'grade' => 30,
        'teamsubmission' => 0,
        'requireallteammemberssubmit' => 0,
        'blindmarking' => 0,
        'markingworkflow' => 0,
        'markingallocation' => 0,
        'attemptreopenmethod' => 'untilpass',
        'maxattempts' => -1,
        'assignsubmission_onlinetext_enabled' => 1,
        'assignsubmission_onlinetext_wordlimit' => 0,
        'assignsubmission_onlinetext_wordlimit_enabled' => 0,
        'assignsubmission_file_enabled' => 0,
        'assignfeedback_comments_enabled' => 0,
        'assignfeedback_aidraft_enabled' => 1,
        'advancedgradingmethod_submissions' => 'guide',
    ];
    $moduleinfo = create_module($moduleinfo);
    cli_writeln("Created assignment \"{$name}\" (cmid {$moduleinfo->coursemodule}).");
    $cm = get_coursemodule_from_id('assign', $moduleinfo->coursemodule, 0, false, MUST_EXIST);
} else {
    $cm = get_coursemodule_from_instance('assign', $assignrecord->id, $course->id, false, MUST_EXIST);
    cli_writeln("Assignment \"{$name}\" already exists (cmid {$cm->id}).");
}
$context = context_module::instance($cm->id);
$assign = new assign($context, $cm, $course);

// Marking guide with three criteria.
$gradingmanager = get_grading_manager($context, 'mod_assign', 'submissions');
$gradingmanager->set_active_method('guide');
$controller = $gradingmanager->get_controller('guide');
if (!$controller->is_form_defined()) {
    $criteria = [
        ['Argument and analysis', 'Recommends one entry mode and justifies it; weighs at least one alternative.',
            'Top band: clear recommendation, trade-offs discussed, counter-argument answered.'],
        ['Use of evidence', 'Supports claims with relevant data about Uganda (market size, regulation, competitors).',
            'Look for specific figures or cases, not generic statements.'],
        ['Structure and referencing', 'Logical structure with introduction and conclusion; APA 7 citations and reference list.',
            'At least two sources, cited in text and listed.'],
    ];
    $guidecriteria = [];
    foreach ($criteria as $i => [$shortname, $description, $markers]) {
        $guidecriteria['NEWID' . $i] = [
            'sortorder' => $i + 1,
            'shortname' => $shortname,
            'description' => $description,
            'descriptionmarkers' => $markers,
            'maxscore' => 10,
        ];
    }
    $controller->update_definition((object) [
        'name' => 'Market entry essay marking guide',
        'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
        'guide' => ['criteria' => $guidecriteria, 'options' => [], 'comments' => []],
        'saveguide' => 'Continue',
        'status' => gradingform_controller::DEFINITION_STATUS_READY,
    ]);
    cli_writeln('Marking guide created (3 criteria x 10 marks).');
}

// Three submissions of different quality.
$essays = [
    'student1' => <<<TXT
<p>I recommend that the company enters Uganda through a partnership with an established local distributor rather than exporting directly or opening a subsidiary.</p>
<p>Uganda has a population of about 47 million people and, according to the World Bank (2023), only around 45% of households have access to grid electricity. This creates strong demand for off-grid solar products, especially in rural areas. However, last-mile distribution is expensive and the company has no brand recognition in Uganda yet. A distributor such as a pay-as-you-go solar retailer already has agents in rural trading centres and understands mobile-money collections.</p>
<p>Exporting directly would be cheaper to start but would leave the company dependent on informal traders and unable to control after-sales service. A subsidiary would give full control but requires a large investment and dealing with the Uganda Registration Services Bureau and local tax rules, which is risky for a first international move (Hill, 2021).</p>
<p>One risk of the distributor route is lower margins, because the partner will take a share of each sale. The company can reduce this by agreeing exclusive territories for two years and revisiting the contract once sales volumes are proven.</p>
<p>In conclusion, a distributor partnership balances cost, speed and local knowledge, and can later be upgraded to a joint venture if the market performs well.</p>
<p>References: Hill, C. (2021). International Business. McGraw-Hill. World Bank (2023). Access to electricity (% of population) - Uganda.</p>
TXT,
    'student2' => <<<TXT
<p>The company should open its own subsidiary in Kampala because this gives the most control. Having your own office means you can make all the decisions and you do not need to share profits with anybody else.</p>
<p>Uganda is a big market and lots of people need solar lanterns. The company is already successful in Kenya so it will probably be successful in Uganda too because the countries are next to each other and are similar.</p>
<p>A subsidiary is also good for the brand because customers will trust a company that has a real office. The company could hire local staff which is good for the community.</p>
<p>Some people might say a subsidiary is expensive but the company can make the money back in a few years.</p>
TXT,
    'student3' => <<<TXT
<p>Market entry strategies include exporting, licensing, franchising, joint ventures and wholly owned subsidiaries. Each one has advantages and disadvantages. Exporting is the simplest because the firm keeps production at home. Joint ventures share risk with a local partner. Subsidiaries give full control but cost the most.</p>
<p>For the solar lantern company I think a joint venture could work because a Ugandan partner would know the market, for example which districts have the lowest electricity access, and could help with import permits from the Uganda National Bureau of Standards. The Kenyan company would bring the product and the brand.</p>
<p>On the other hand exporting could also be good because East African Community rules reduce tariffs between Kenya and Uganda, so the product would not become too expensive.</p>
<p>Overall both options are possible and the company should research more before deciding.</p>
TXT,
];
foreach ($essays as $username => $html) {
    $student = $DB->get_record('user', ['username' => $username]);
    if (!$student) {
        cli_writeln("Skipping {$username}: user not found.");
        continue;
    }
    $existing = $assign->get_user_submission($student->id, false);
    if ($existing && $existing->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED) {
        cli_writeln("{$username} already submitted.");
        continue;
    }
    \core\session\manager::set_user($student);
    $data = (object) [
        'userid' => $student->id,
        'onlinetext_editor' => ['itemid' => file_get_unused_draft_itemid(), 'text' => $html, 'format' => FORMAT_HTML],
    ];
    $notices = [];
    $assign->save_submission($data, $notices);
    $submission = $assign->get_user_submission($student->id, false);
    $submission->status = ASSIGN_SUBMISSION_STATUS_SUBMITTED;
    $submission->timemodified = time() - rand(3600, 3 * DAYSECS);
    $DB->update_record('assign_submission', $submission);
    cli_writeln("Submitted essay for {$username} (" . fullname($student) . ').');
}
\core\session\manager::set_user(get_admin());

cli_writeln('');
cli_writeln('Grade it: ' . (new moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grader']))->out(false));
