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
 * Admin settings for assignfeedback_aidraft.
 *
 * @package    assignfeedback_aidraft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use assignfeedback_aidraft\local\prompt_builder;

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'assignfeedback_aidraft/providerinfo',
        '',
        get_string('settings:providerinfo', 'assignfeedback_aidraft', (object) [
            'providers' => (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out(),
            'policy' => (new moodle_url('/ai/policy_acceptance_report.php'))->out(),
        ])
    ));

    $settings->add(new admin_setting_configcheckbox(
        'assignfeedback_aidraft/default',
        new lang_string('settings:default', 'assignfeedback_aidraft'),
        new lang_string('settings:default_help', 'assignfeedback_aidraft'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'assignfeedback_aidraft/coursedefault',
        new lang_string('settings:coursedefault', 'assignfeedback_aidraft'),
        new lang_string('settings:coursedefault_help', 'assignfeedback_aidraft'),
        0
    ));

    $tones = [];
    foreach (prompt_builder::TONES as $tone) {
        $tones[$tone] = new lang_string('tone:' . $tone, 'assignfeedback_aidraft');
    }
    $settings->add(new admin_setting_configselect(
        'assignfeedback_aidraft/tone',
        new lang_string('settings:tone', 'assignfeedback_aidraft'),
        new lang_string('settings:tone_help', 'assignfeedback_aidraft'),
        'supportive',
        $tones
    ));

    $settings->add(new admin_setting_configtext_with_maxlength(
        'assignfeedback_aidraft/wordlimit',
        new lang_string('settings:wordlimit', 'assignfeedback_aidraft'),
        new lang_string('settings:wordlimit_help', 'assignfeedback_aidraft', (object) [
            'min' => prompt_builder::MIN_WORDS, 'max' => prompt_builder::MAX_WORDS,
        ]),
        250,
        PARAM_INT,
        5,
        3
    ));

    $settings->add(new admin_setting_configtext_with_maxlength(
        'assignfeedback_aidraft/maxsubmissionchars',
        new lang_string('settings:maxsubmissionchars', 'assignfeedback_aidraft'),
        new lang_string('settings:maxsubmissionchars_help', 'assignfeedback_aidraft', (object) [
            'min' => prompt_builder::MIN_CHARS, 'max' => prompt_builder::MAX_CHARS,
        ]),
        12000,
        PARAM_INT,
        7,
        5
    ));

    $settings->add(new admin_setting_configcheckbox(
        'assignfeedback_aidraft/includefiles',
        new lang_string('settings:includefiles', 'assignfeedback_aidraft'),
        new lang_string('settings:includefiles_help', 'assignfeedback_aidraft'),
        1
    ));
}
