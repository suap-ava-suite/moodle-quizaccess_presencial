// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

import Ajax from 'core/ajax';
import * as FormChangeChecker from 'core_form/changechecker';

const POLL_INTERVAL_MS = 5000;

/**
 * Poll the student's active attempt and redirect immediately without browser prompts if closed remotely.
 *
 * @param {number} attemptId Quiz attempt id.
 */
export const init = (attemptId) => {
    if (!attemptId) {
        return;
    }

    const redirectClosed = (url) => {
        FormChangeChecker.disableAllChecks();
        FormChangeChecker.resetAllFormDirtyStates();
        window.onbeforeunload = null;
        if (window.M && window.M.mod_quiz && window.M.mod_quiz.autosave &&
            typeof window.M.mod_quiz.autosave.stop_autosaving === 'function') {
            window.M.mod_quiz.autosave.stop_autosaving();
        }
        const form = document.getElementById('responseform');
        if (form) {
            form.querySelectorAll('input, textarea, select, button').forEach((node) => {
                node.disabled = true;
            });
        }
        window.location.replace(url);
    };

    const poll = () => {
        Ajax.call([{
            methodname: 'quizaccess_presencial_read_attempt_status',
            args: {attemptid: attemptId},
        }], true, true, false, 10000)[0].then((result) => {
            if (result && result.finishedbyincident) {
                redirectClosed(result.redirecturl);
                return result;
            }
            if (result && result.state && !['inprogress', 'overdue'].includes(result.state)) {
                return result;
            }
            window.setTimeout(poll, POLL_INTERVAL_MS);
            return result;
        }).catch(() => {
            window.setTimeout(poll, POLL_INTERVAL_MS);
        });
    };

    window.setTimeout(poll, POLL_INTERVAL_MS);
};
