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
 * "Draft feedback" button on the assignment grading form.
 *
 * Written as a plain AMD module (no build step needed); amd/build/draft.min.js is a copy.
 *
 * Flow: core_ai policy check -> assignfeedback_aidraft_generate_draft -> insert the draft into the
 * AI-assisted feedback editor -> show the "AI draft, review before releasing" banner and untick the
 * release box. Nothing is saved until the tutor saves the grading form.
 *
 * @module     assignfeedback_aidraft/draft
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'core/ajax',
    'core/notification',
    'core/str',
    'core/custom_interaction_events',
    'core_ai/policy',
    'core_ai/policymodal',
], function(Ajax, Notification, Str, CustomEvents, PolicyModule, PolicyModalModule) {
    'use strict';

    var Policy = PolicyModule && PolicyModule.default ? PolicyModule.default : PolicyModule;
    var PolicyModal = PolicyModalModule && PolicyModalModule.default ? PolicyModalModule.default : PolicyModalModule;
    var EDITOR = 'assignfeedbackaidraft_editor[text]';
    var LOGID = 'assignfeedbackaidraft_logid';
    var RELEASE = 'assignfeedbackaidraft_release';
    var initialised = false;

    /**
     * Find the editor textarea and, if present, its TinyMCE instance.
     *
     * @param {HTMLElement} form
     * @return {Promise<{textarea: HTMLTextAreaElement, tiny: Object|null}>}
     */
    var getEditor = function(form) {
        var textarea = form.querySelector('textarea[name="' + EDITOR + '"]');
        return new Promise(function(resolve) {
            if (!textarea) {
                resolve({textarea: null, tiny: null});
                return;
            }
            require(['editor_tiny/editor'], function(TinyEditor) {
                var api = TinyEditor && TinyEditor.getInstanceForElement ? TinyEditor : (TinyEditor || {}).default;
                var tiny = api && api.getInstanceForElement ? api.getInstanceForElement(textarea) : null;
                resolve({textarea: textarea, tiny: tiny || null});
            }, function() {
                resolve({textarea: textarea, tiny: null});
            });
        });
    };

    /**
     * Current editor content as plain text (to decide whether to ask before replacing).
     *
     * @param {Object} editor
     * @return {String}
     */
    var currentText = function(editor) {
        if (editor.tiny) {
            return (editor.tiny.getContent({format: 'text'}) || '').trim();
        }
        return editor.textarea ? editor.textarea.value.replace(/<[^>]*>/g, '').trim() : '';
    };

    /**
     * Put the draft into the editor and make sure the textarea is in sync for form submission.
     *
     * @param {Object} editor
     * @param {String} html
     */
    var insertDraft = function(editor, html) {
        if (editor.tiny) {
            editor.tiny.setContent(html);
            if (editor.tiny.undoManager) {
                editor.tiny.undoManager.add();
            }
            editor.tiny.save();
            if (typeof editor.tiny.dispatch === 'function') {
                editor.tiny.dispatch('change');
            } else if (typeof editor.tiny.fire === 'function') {
                editor.tiny.fire('change');
            }
            editor.tiny.focus();
        } else if (editor.textarea) {
            editor.textarea.value = html;
        }
        if (editor.textarea) {
            editor.textarea.dispatchEvent(new Event('change', {bubbles: true}));
        }
    };

    /**
     * Toggle the busy state of the button.
     *
     * @param {HTMLElement} button
     * @param {Boolean} busy
     */
    var setBusy = function(button, busy) {
        button.disabled = busy;
        button.classList.toggle('is-busy', busy);
        button.setAttribute('aria-busy', busy ? 'true' : 'false');
    };

    /**
     * Show an inline error inside the panel.
     *
     * @param {HTMLElement} panel
     * @param {String} message
     */
    var showError = function(panel, message) {
        var region = panel.querySelector('[data-region="status"]');
        region.innerHTML = '';
        var div = document.createElement('div');
        div.className = 'alert alert-danger aidraft-error mb-0';
        div.setAttribute('role', 'alert');
        div.textContent = message;
        region.appendChild(div);
    };

    /**
     * After a draft was inserted: banner on, released box off, hidden log id set.
     *
     * @param {HTMLElement} panel
     * @param {HTMLElement} form
     * @param {Object} result
     * @return {Promise}
     */
    var markAsDraft = function(panel, form, result) {
        var logid = form.querySelector('input[name="' + LOGID + '"]');
        if (logid) {
            logid.value = result.logid;
        }
        var release = form.querySelector('input[type="checkbox"][name="' + RELEASE + '"]');
        if (release) {
            release.checked = false;
        }
        panel.querySelector('[data-region="released"]').classList.add('d-none');
        var banner = panel.querySelector('[data-region="banner"]');
        banner.classList.remove('d-none');
        banner.classList.add('aidraft-banner-flash');
        window.setTimeout(function() {
            banner.classList.remove('aidraft-banner-flash');
        }, 1200);

        var strings = [
            {key: 'details:generated', component: 'assignfeedback_aidraft', param: result.wordcount},
            {key: 'details:sources', component: 'assignfeedback_aidraft', param: result.sources.join(' · ')},
        ];
        if (result.truncated) {
            strings.push({key: 'details:truncated', component: 'assignfeedback_aidraft'});
        }
        return Str.get_strings(strings).then(function(texts) {
            var details = panel.querySelector('[data-region="details"]');
            details.innerHTML = '';
            texts.forEach(function(text, index) {
                var span = document.createElement('span');
                span.className = index === 2 ? 'aidraft-detail aidraft-detail-warn' : 'aidraft-detail';
                span.textContent = text;
                details.appendChild(span);
            });
            return texts;
        });
    };

    /**
     * Ask the tutor whether to replace the feedback they have already typed.
     *
     * @return {Promise} Resolves true to replace, false to keep the current text.
     */
    var confirmReplace = function() {
        return Str.get_strings([
            {key: 'confirm:replacetitle', component: 'assignfeedback_aidraft'},
            {key: 'confirm:replace', component: 'assignfeedback_aidraft'},
            {key: 'confirm:replacebutton', component: 'assignfeedback_aidraft'},
        ]).then(function(s) {
            return Notification.saveCancelPromise(s[0], s[1], s[2]);
        }).then(function() {
            return true;
        }, function() {
            return false;
        });
    };

    /**
     * Call the web service and insert the result.
     *
     * @param {HTMLElement} panel
     * @param {HTMLElement} button
     * @return {Promise}
     */
    var generate = function(panel, button) {
        var form = panel.closest('form');
        panel.querySelector('[data-region="status"]').innerHTML = '';
        setBusy(button, true);
        var pending = M.util.js_pending('assignfeedback_aidraft_generate');

        var result = null;
        var editor = null;
        return Ajax.call([{
            methodname: 'assignfeedback_aidraft_generate_draft',
            args: {cmid: parseInt(panel.dataset.cmid, 10), userid: parseInt(panel.dataset.userid, 10)},
        }])[0].then(function(response) {
            result = response;
            return getEditor(form);
        }).then(function(found) {
            editor = found;
            if (!editor.textarea) {
                throw new Error('Feedback editor not found');
            }
            return currentText(editor) === '' ? true : confirmReplace();
        }).then(function(replace) {
            if (!replace) {
                return null;
            }
            insertDraft(editor, result.html);
            return markAsDraft(panel, form, result);
        }).catch(function(error) {
            showError(panel, (error && (error.message || error.error)) || String(error));
        }).then(function() {
            setBusy(button, false);
            pending();
            return null;
        });
    };

    /**
     * Show the core_ai policy modal; generate once the tutor accepts.
     *
     * @param {HTMLElement} panel
     * @param {HTMLElement} button
     * @return {Promise}
     */
    var showPolicyModal = function(panel, button) {
        return PolicyModal.create().then(function(modal) {
            modal.getModal().on(CustomEvents.events.activate, modal.getActionSelector('save'), function() {
                panel.dataset.policyaccepted = '1';
                generate(panel, button);
            });
            return modal;
        });
    };

    /**
     * Ask for core_ai policy acceptance first if needed, then generate.
     *
     * @param {HTMLElement} panel
     * @param {HTMLElement} button
     * @return {Promise}
     */
    var handleClick = function(panel, button) {
        var tutorid = parseInt(panel.dataset.tutorid, 10);
        Policy.preconfigurePolicyState(tutorid, panel.dataset.policyaccepted === '1');
        return Policy.getPolicyStatus(tutorid).then(function(accepted) {
            return accepted ? generate(panel, button) : showPolicyModal(panel, button);
        }).catch(Notification.exception);
    };

    /**
     * Keep the banners in step with the release checkbox.
     *
     * @param {Event} e
     */
    var handleReleaseChange = function(e) {
        var form = e.target.closest('form');
        var panel = form ? form.querySelector('[data-region="assignfeedback_aidraft-panel"]') : null;
        if (!panel) {
            return;
        }
        var banner = panel.querySelector('[data-region="banner"]');
        var released = panel.querySelector('[data-region="released"]');
        var hasdraft = !banner.classList.contains('d-none') || !released.classList.contains('d-none');
        if (!hasdraft) {
            return;
        }
        banner.classList.toggle('d-none', e.target.checked);
        released.classList.toggle('d-none', !e.target.checked);
    };

    return {
        /**
         * Register delegated listeners once; the grader app re-renders the form for each student.
         */
        init: function() {
            if (initialised) {
                return;
            }
            initialised = true;
            document.addEventListener('click', function(e) {
                var button = e.target.closest('[data-action="assignfeedback_aidraft-generate"]');
                if (!button || button.disabled) {
                    return;
                }
                e.preventDefault();
                handleClick(button.closest('[data-region="assignfeedback_aidraft-panel"]'), button);
            });
            document.addEventListener('change', function(e) {
                if (e.target.matches && e.target.matches('input[type="checkbox"][name="' + RELEASE + '"]')) {
                    handleReleaseChange(e);
                }
            });
        },
    };
});
