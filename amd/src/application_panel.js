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

const POLL_INTERVAL_MS = 5000;

/**
 * Format non-negative seconds as HH:MM:SS.
 *
 * @param {number} totalSeconds Elapsed seconds.
 * @return {string} Formatted duration.
 */
const formatDuration = (totalSeconds) => {
    const safe = Math.max(0, Math.floor(totalSeconds));
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const seconds = safe % 60;
    const pad = (value) => String(value).padStart(2, '0');
    return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
};

/**
 * Replace the {$a} placeholder in a localized string template.
 *
 * @param {string} template Localized template string.
 * @param {string|number} value Replacement value.
 * @return {string} Formatted string.
 */
const formatPlaceholder = (template, value) => String(template || '').replace('{$a}', String(value));

/**
 * Build a lowercase searchable string for a student card.
 *
 * @param {string} fullname Student full name.
 * @param {Array<{label: string, value: string}>} identity Identity fields.
 * @return {string} Lowercase search text.
 */
const buildSearchText = (fullname, identity) => {
    const parts = [fullname || ''];
    (identity || []).forEach((field) => {
        if (field && field.value) {
            parts.push(field.value);
        }
    });
    return parts.join(' ').toLowerCase();
};

/**
 * Create a DOM element with optional classes and text content.
 *
 * @param {string} tag Tag name.
 * @param {string} className CSS class list.
 * @param {string} text Text content.
 * @return {HTMLElement} Created element.
 */
const el = (tag, className = '', text = '') => {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== '') {
        node.textContent = text;
    }
    return node;
};

/**
 * Initialise the interactive three-column Application panel, polling, and incident modal.
 *
 * @param {number} cmid Quiz course-module id.
 * @param {number} page Current requested-column page.
 */
export const init = (cmid, page) => {
    const root = document.querySelector('[data-region="application-panel"]');
    if (!root) {
        return;
    }

    let initialState = {};
    let strings = {};
    try {
        initialState = JSON.parse(root.dataset.initialState || '{}');
    } catch (ignored) {
        initialState = {};
    }
    try {
        strings = JSON.parse(root.dataset.strings || '{}');
    } catch (ignored) {
        strings = {};
    }

    const actionUrl = root.dataset.actionurl || '';
    const sesskey = root.dataset.sesskey || '';

    const connectionRegion = root.querySelector('[data-region="panel-connection"]');
    const feedbackRegion = root.querySelector('[data-region="panel-feedback"]');
    const searchInput = root.querySelector('[data-region="panel-search"]');
    const filterButtons = Array.from(root.querySelectorAll('[data-column-filter]'));
    const columns = {
        requested: root.querySelector('[data-column="requested"]'),
        authorized: root.querySelector('[data-column="authorized"]'),
        inprogress: root.querySelector('[data-column="inprogress"]'),
        completed: root.querySelector('[data-column="completed"]'),
    };
    const lists = {
        requested: root.querySelector('[data-region="list-requested"]'),
        authorized: root.querySelector('[data-region="list-authorized"]'),
        inprogress: root.querySelector('[data-region="list-inprogress"]'),
        completed: root.querySelector('[data-region="list-completed"]'),
    };
    const emptyMessages = {
        requested: root.querySelector('[data-region="empty-requested"]'),
        authorized: root.querySelector('[data-region="empty-authorized"]'),
        inprogress: root.querySelector('[data-region="empty-inprogress"]'),
        completed: root.querySelector('[data-region="empty-completed"]'),
    };
    const counts = {
        requested: root.querySelector('[data-region="count-requested"]'),
        authorized: root.querySelector('[data-region="count-authorized"]'),
        inprogress: root.querySelector('[data-region="count-inprogress"]'),
        completed: root.querySelector('[data-region="count-completed"]'),
        filterRequested: root.querySelector('[data-region="filter-count-requested"]'),
        filterAuthorized: root.querySelector('[data-region="filter-count-authorized"]'),
        filterInprogress: root.querySelector('[data-region="filter-count-inprogress"]'),
        filterCompleted: root.querySelector('[data-region="filter-count-completed"]'),
    };

    const modalBackdrop = root.querySelector('[data-region="incident-modal-backdrop"]');
    const modal = root.querySelector('[data-region="incident-modal"]');
    const modalStudent = root.querySelector('[data-region="modal-student"]');
    const modalMeta = root.querySelector('[data-region="modal-attempt-meta"]');
    const modalHistory = root.querySelector('[data-region="modal-history"]');
    const modalError = root.querySelector('[data-region="modal-error"]');
    const descriptionInput = root.querySelector('[data-region="incident-description"]');
    const primaryActions = root.querySelector('[data-region="modal-primary-actions"]');
    const confirmStep = root.querySelector('[data-region="modal-confirm-step"]');
    const submitIncidentButton = root.querySelector('[data-action="submit-incident"]');
    const requestFinishButton = root.querySelector('[data-action="request-finish-confirm"]');
    const confirmFinishButton = root.querySelector('[data-action="confirm-finish-incident"]');
    const cancelConfirmButton = root.querySelector('[data-action="cancel-finish-confirm"]');

    let state = {
        now: Number(initialState.now || root.dataset.serverNow || Math.floor(Date.now() / 1000)),
        requestedtotal: Number(initialState.requestedtotal || 0),
        requested: Array.isArray(initialState.requested) ? initialState.requested : [],
        authorized: Array.isArray(initialState.authorized) ? initialState.authorized : [],
        rejected: Array.isArray(initialState.rejected) ? initialState.rejected : [],
        inprogress: Array.isArray(initialState.inprogress) ? initialState.inprogress : [],
        completed: Array.isArray(initialState.completed) ? initialState.completed : [],
    };
    let serverOffsetSeconds = state.now - Math.floor(Date.now() / 1000);
    let activeFilter = 'all';
    let currentWarning = '';
    let lastRequestedSignature = JSON.stringify(state.requested);
    let lastAuthorizedSignature = JSON.stringify(state.authorized);
    let lastCompletedSignature = JSON.stringify({rejected: state.rejected, completed: state.completed});
    let openAttemptId = null;
    let triggerElement = null;
    let submitting = false;
    let pollTimer = null;

    const getAttemptCardData = (attemptId) => {
        const numericId = Number(attemptId);
        const inProgress = state.inprogress.find((item) => Number(item.attemptid) === numericId);
        if (inProgress) {
            return {card: inProgress, column: 'inprogress'};
        }
        const completed = state.completed.find((item) => Number(item.attemptid) === numericId);
        if (completed) {
            return {card: completed, column: 'completed'};
        }
        return null;
    };

    const showConnectionWarning = (message = '') => {
        if (!connectionRegion || message === currentWarning) {
            return;
        }
        currentWarning = message;
        connectionRegion.textContent = message;
        connectionRegion.hidden = message === '';
        connectionRegion.className = message === ''
            ? 'presencial-panel-connection'
            : 'presencial-panel-connection alert alert-warning';
    };

    const showFeedback = (message, alertClass = 'alert-success') => {
        if (!feedbackRegion) {
            return;
        }
        feedbackRegion.textContent = message;
        feedbackRegion.hidden = message === '';
        feedbackRegion.className = message === ''
            ? 'presencial-panel-feedback'
            : `presencial-panel-feedback alert ${alertClass}`;
    };

    const applyFilters = () => {
        const query = (searchInput?.value || '').trim().toLowerCase();
        root.dataset.activeFilter = activeFilter;

        filterButtons.forEach((button) => {
            const selected = button.dataset.columnFilter === activeFilter;
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
            button.classList.toggle('btn-primary', selected);
            button.classList.toggle('btn-outline-secondary', !selected);
        });

        Object.entries(columns).forEach(([key, columnEl]) => {
            if (!columnEl) {
                return;
            }
            const visibleColumn = activeFilter === 'all' || activeFilter === key;
            columnEl.hidden = !visibleColumn;

            const listEl = lists[key];
            const emptyEl = emptyMessages[key];
            if (!listEl) {
                return;
            }
            let visibleCards = 0;
            Array.from(listEl.querySelectorAll('.presencial-card')).forEach((cardEl) => {
                const haystack = (cardEl.dataset.searchText || '').toLowerCase();
                const matches = query === '' || haystack.includes(query);
                cardEl.hidden = !matches;
                if (matches) {
                    visibleCards++;
                }
            });
            if (emptyEl) {
                emptyEl.hidden = visibleCards > 0;
            }
        });
    };

    const buildStudentBlock = (fullname, pictureUrl, identity) => {
        const wrapper = el('div', 'presencial-card-student');
        const img = document.createElement('img');
        img.src = pictureUrl || '';
        img.alt = '';
        img.width = 40;
        img.height = 40;
        img.className = 'userpicture';
        wrapper.appendChild(img);

        const info = el('div', 'presencial-card-identity');
        info.appendChild(el('div', 'presencial-student-name', fullname || ''));
        (identity || []).forEach((field) => {
            info.appendChild(el('div', 'presencial-identity-field', `${field.label}: ${field.value}`));
        });
        wrapper.appendChild(info);
        return wrapper;
    };

    const buildRequestedCard = (item, preservedDraft, hideAuthorize = false) => {
        const isRejected = item.state === 'rejected';
        const extraClass = isRejected ? ' presencial-card-rejected' : '';
        const card = el('article', `presencial-card presencial-request-card${extraClass}`);
        card.dataset.requestId = String(item.id);
        card.dataset.searchText = buildSearchText(item.fullname, item.identity);

        card.appendChild(buildStudentBlock(item.fullname, item.pictureurl, item.identity));

        if (!hideAuthorize && isRejected) {
            const badges = el('div', 'presencial-card-badges');
            const stateLabel = strings[`queuestate${item.state}`] || item.state;
            badges.appendChild(el('span', 'badge badge-danger bg-danger text-white', stateLabel));
            card.appendChild(badges);
        }

        if (hideAuthorize) {
            const dl = el('dl', 'presencial-card-meta');
            const reqRow = document.createElement('div');
            reqRow.appendChild(el('dt', '', strings.queuerequested));
            reqRow.appendChild(el('dd', '', item.timecreatedformatted || ''));
            dl.appendChild(reqRow);
            if (item.expiresatformatted) {
                const expRow = document.createElement('div');
                expRow.appendChild(el('dt', '', strings.queueexpiresat));
                expRow.appendChild(el('dd', '', item.expiresatformatted));
                dl.appendChild(expRow);
            }
            card.appendChild(dl);
        } else {
            const meta = el('div', 'presencial-card-meta');
            meta.appendChild(el('span', '', `${strings.queuerequested}: ${item.timecreatedformatted}`));
            card.appendChild(meta);
            if (isRejected && item.rejectionreason) {
                card.appendChild(el('div', 'presencial-rejection-reason small text-muted', item.rejectionreason));
            }
        }

        const actions = el('div', 'presencial-card-actions');
        const form = el('form', 'presencial-queue-actions');
        form.method = 'post';
        form.action = actionUrl;

        const addHidden = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = String(value);
            form.appendChild(input);
        };
        addHidden('cmid', cmid);
        addHidden('page', page);
        addHidden('requestid', item.id);
        addHidden('sesskey', sesskey);

        if (!hideAuthorize) {
            const authBtn = el('button', 'btn btn-primary', strings.queueauthorize);
            authBtn.type = 'submit';
            authBtn.name = 'decision';
            authBtn.value = 'authorize';
            form.appendChild(authBtn);
        }

        const details = el('details', 'presencial-rejection');
        if (preservedDraft?.open) {
            details.open = true;
        }
        details.appendChild(el('summary', 'btn btn-outline-danger', strings.queuereject));

        const fields = el('div', 'presencial-rejection-fields');
        const label = el('label', '', strings.rejectionreason);
        label.htmlFor = `rejectionreason-${item.id}`;
        fields.appendChild(label);

        const textarea = el('textarea', 'form-control');
        textarea.name = 'reason';
        textarea.id = `rejectionreason-${item.id}`;
        textarea.rows = 2;
        textarea.value = preservedDraft ? preservedDraft.reason : (item.rejectionreason || '');
        fields.appendChild(textarea);

        const rejectBtn = el('button', 'btn btn-danger mt-2', strings.queuerejectconfirm);
        rejectBtn.type = 'submit';
        rejectBtn.name = 'decision';
        rejectBtn.value = 'reject';
        fields.appendChild(rejectBtn);

        details.appendChild(fields);
        form.appendChild(details);
        actions.appendChild(form);
        card.appendChild(actions);
        return card;
    };

    const buildAttemptCard = (item, isInProgress) => {
        let extraClass = '';
        if (!isInProgress && item.finishedbyincident) {
            extraClass = ' presencial-card-incident-finished';
        } else if (Number(item.incidentcount) > 0) {
            extraClass = ' presencial-card-has-incidents';
        }
        const card = el('article', `presencial-card presencial-attempt-card${extraClass}`);
        card.dataset.attemptId = String(item.attemptid);
        card.dataset.columnType = isInProgress ? 'inprogress' : 'completed';
        card.dataset.searchText = buildSearchText(item.fullname, item.identity);

        card.appendChild(buildStudentBlock(item.fullname, item.pictureurl, item.identity));

        const badges = el('div', 'presencial-card-badges');
        badges.appendChild(el(
            'span',
            'badge badge-info bg-info text-white',
            formatPlaceholder(strings.attemptnumber, item.attemptnumber),
        ));

        if (isInProgress && item.state === 'overdue') {
            const overdueLabel = strings.attemptstate_overdue || item.state;
            badges.appendChild(el('span', 'badge badge-warning bg-warning text-dark', overdueLabel));
        } else if (!isInProgress && item.state === 'abandoned' && !item.finishedbyincident) {
            const abandonedLabel = strings.attemptstate_abandoned || item.state;
            badges.appendChild(el('span', 'badge badge-secondary bg-secondary text-white', abandonedLabel));
        }

        if (item.preauthorized) {
            badges.appendChild(el(
                'span',
                'badge badge-primary bg-primary text-white presencial-badge-preauthorized',
                strings.attemptpreauthorized,
            ));
        }

        if (Number(item.incidentcount) > 0) {
            badges.appendChild(el(
                'span',
                'badge badge-warning bg-warning text-dark presencial-badge-incidents',
                formatPlaceholder(strings.incidentcount, item.incidentcount),
            ));
        }
        card.appendChild(badges);

        const dl = el('dl', 'presencial-card-meta');
        const addMeta = (term, definition, attrs = {}) => {
            const row = document.createElement('div');
            row.appendChild(el('dt', '', term));
            const dd = el('dd', '', definition);
            Object.entries(attrs).forEach(([attr, val]) => dd.setAttribute(attr, String(val)));
            row.appendChild(dd);
            dl.appendChild(row);
        };
        addMeta(strings.attemptstarted, item.timestartformatted || '');
        if (!isInProgress) {
            addMeta(strings.attemptfinished, item.timefinishformatted || '');
            addMeta(strings.attemptduration, item.durationformatted || '');
        } else {
            const elapsed = Math.max(0, Math.floor(Date.now() / 1000) + serverOffsetSeconds - Number(item.timestart));
            addMeta(strings.attemptduration, formatDuration(elapsed), {
                'data-region': 'attempt-duration',
                'data-timestart': item.timestart,
            });
        }
        card.appendChild(dl);

        const actions = el('div', 'presencial-card-actions');
        const btn = el('button', 'btn btn-outline-secondary btn-sm', strings.incidentrecord);
        btn.type = 'button';
        btn.dataset.action = 'open-incident-modal';
        btn.dataset.attemptId = String(item.attemptid);
        actions.appendChild(btn);
        card.appendChild(actions);

        return card;
    };

    const renderModalHistory = (incidents) => {
        if (!modalHistory) {
            return;
        }
        modalHistory.replaceChildren();
        if (!incidents || !incidents.length) {
            modalHistory.appendChild(el('p', 'text-muted mb-0', strings.incidenthistoryempty));
            return;
        }
        const list = el('ul', 'presencial-incident-history-list');
        incidents.forEach((incident) => {
            const item = el('li', 'presencial-incident-history-item');
            const header = el('div', 'presencial-incident-history-header');
            const actionClass = incident.action === 'finish'
                ? 'badge badge-danger bg-danger text-white'
                : 'badge badge-secondary bg-secondary text-white';
            const actionText = strings[`incidentaction_${incident.action}`] || incident.action;
            header.appendChild(el('span', actionClass, actionText));
            header.appendChild(el(
                'span',
                'small text-muted',
                `${incident.timecreatedformatted} — ${incident.authorname}`,
            ));
            item.appendChild(header);
            item.appendChild(el('div', 'presencial-incident-description', incident.description));
            list.appendChild(item);
        });
        modalHistory.appendChild(list);
    };

    const renderModalMetadata = (card, columnType) => {
        if (modalStudent) {
            modalStudent.replaceChildren(buildStudentBlock(card.fullname, card.pictureurl, card.identity));
        }
        if (modalMeta) {
            modalMeta.replaceChildren();
            modalMeta.appendChild(el(
                'span',
                'badge badge-info bg-info text-white',
                formatPlaceholder(strings.attemptnumber, card.attemptnumber),
            ));
            if (card.preauthorized) {
                modalMeta.appendChild(el(
                    'span',
                    'badge badge-primary bg-primary text-white',
                    strings.attemptpreauthorized,
                ));
            }
            const stateText = columnType === 'completed' && card.finishedbyincident
                ? strings.attemptfinishedbyincident
                : (strings[`attemptstate_${card.state}`] || card.state);
            modalMeta.appendChild(el('span', 'badge badge-secondary bg-secondary text-white', stateText));
            modalMeta.appendChild(el('span', 'small text-muted', `${strings.attemptstarted}: ${card.timestartformatted}`));
            if (columnType === 'completed' && card.timefinishformatted) {
                modalMeta.appendChild(el('span', 'small text-muted', `${strings.attemptfinished}: ${card.timefinishformatted}`));
            }
        }
        renderModalHistory(card.incidents || []);

        const inConfirmStep = confirmStep && !confirmStep.hidden;
        if (requestFinishButton && !inConfirmStep) {
            requestFinishButton.hidden = columnType !== 'inprogress';
        }
    };

    const captureRequestDrafts = () => {
        const drafts = new Map();
        [lists.requested, lists.authorized, lists.completed].forEach((listEl) => {
            if (!listEl) {
                return;
            }
            listEl.querySelectorAll('.presencial-request-card').forEach((cardEl) => {
                const details = cardEl.querySelector('details.presencial-rejection');
                const textarea = cardEl.querySelector('textarea[name="reason"]');
                if (details && textarea) {
                    drafts.set(cardEl.dataset.requestId, {
                        open: details.open,
                        reason: textarea.value,
                    });
                }
            });
        });
        return drafts;
    };

    const updateColumnCounts = () => {
        const completedTotal = state.completed.length + state.rejected.length;
        const pairs = [
            [counts.requested, state.requestedtotal],
            [counts.filterRequested, state.requestedtotal],
            [counts.authorized, state.authorized.length],
            [counts.filterAuthorized, state.authorized.length],
            [counts.inprogress, state.inprogress.length],
            [counts.filterInprogress, state.inprogress.length],
            [counts.completed, completedTotal],
            [counts.filterCompleted, completedTotal],
        ];
        pairs.forEach(([node, value]) => {
            if (node) {
                node.textContent = String(value);
            }
        });
    };

    const restoreReasonFocus = (textareaId, selectionStart, selectionEnd) => {
        if (!textareaId) {
            return;
        }
        const restored = document.getElementById(textareaId);
        if (restored) {
            restored.focus();
            if (selectionStart !== null && selectionEnd !== null) {
                restored.setSelectionRange(selectionStart, selectionEnd);
            }
        }
    };

    const renderPanel = () => {
        const activeEl = document.activeElement;
        const isReasonInput = activeEl && activeEl.matches &&
            activeEl.matches('.presencial-request-card textarea[name="reason"]');
        const focusedRequestTextarea = isReasonInput ? activeEl.id : null;
        const selectionStart = isReasonInput ? activeEl.selectionStart : null;
        const selectionEnd = isReasonInput ? activeEl.selectionEnd : null;
        const drafts = captureRequestDrafts();

        const requestedSignature = JSON.stringify(state.requested);
        if (lists.requested && requestedSignature !== lastRequestedSignature) {
            lastRequestedSignature = requestedSignature;
            const fragment = document.createDocumentFragment();
            state.requested.forEach((item) => {
                fragment.appendChild(buildRequestedCard(item, drafts.get(String(item.id)), false));
            });
            lists.requested.replaceChildren(fragment);
            restoreReasonFocus(focusedRequestTextarea, selectionStart, selectionEnd);
        }

        const authorizedSignature = JSON.stringify(state.authorized);
        if (lists.authorized && authorizedSignature !== lastAuthorizedSignature) {
            lastAuthorizedSignature = authorizedSignature;
            const fragment = document.createDocumentFragment();
            state.authorized.forEach((item) => {
                fragment.appendChild(buildRequestedCard(item, drafts.get(String(item.id)), true));
            });
            lists.authorized.replaceChildren(fragment);
            restoreReasonFocus(focusedRequestTextarea, selectionStart, selectionEnd);
        }

        const isAttemptBtn = activeEl && activeEl.matches &&
            activeEl.matches('[data-action="open-incident-modal"]');
        const focusedAttemptButton = isAttemptBtn ? activeEl.dataset.attemptId : null;

        if (lists.inprogress) {
            const fragment = document.createDocumentFragment();
            state.inprogress.forEach((item) => fragment.appendChild(buildAttemptCard(item, true)));
            lists.inprogress.replaceChildren(fragment);
        }
        const completedSignature = JSON.stringify({rejected: state.rejected, completed: state.completed});
        if (lists.completed && completedSignature !== lastCompletedSignature) {
            lastCompletedSignature = completedSignature;
            const fragment = document.createDocumentFragment();
            state.rejected.forEach((item) => {
                fragment.appendChild(buildRequestedCard(item, drafts.get(String(item.id)), false));
            });
            state.completed.forEach((item) => fragment.appendChild(buildAttemptCard(item, false)));
            lists.completed.replaceChildren(fragment);
            restoreReasonFocus(focusedRequestTextarea, selectionStart, selectionEnd);
        }

        updateColumnCounts();
        applyFilters();

        if (openAttemptId !== null) {
            const found = getAttemptCardData(openAttemptId);
            if (found) {
                renderModalMetadata(found.card, found.column);
            }
        } else if (focusedAttemptButton) {
            const restoredBtn = root.querySelector(
                `[data-action="open-incident-modal"][data-attempt-id="${focusedAttemptButton}"]`,
            );
            if (restoredBtn) {
                restoredBtn.focus();
            }
        }
    };

    const setModalError = (message = '') => {
        if (!modalError) {
            return;
        }
        modalError.textContent = message;
        modalError.hidden = message === '';
    };

    const setConfirmMode = (enabled) => {
        if (primaryActions) {
            primaryActions.hidden = enabled;
        }
        if (confirmStep) {
            confirmStep.hidden = !enabled;
        }
        if (descriptionInput) {
            descriptionInput.readOnly = enabled;
        }
    };

    const setModalBusy = (busy) => {
        submitting = busy;
        [submitIncidentButton, requestFinishButton, confirmFinishButton, cancelConfirmButton].forEach((btn) => {
            if (btn) {
                btn.disabled = busy;
            }
        });
    };

    const openModal = (attemptId, trigger) => {
        const found = getAttemptCardData(attemptId);
        if (!found || !modalBackdrop || !modal) {
            return;
        }
        openAttemptId = Number(attemptId);
        triggerElement = trigger || document.activeElement;
        setModalError('');
        setConfirmMode(false);
        setModalBusy(false);
        if (descriptionInput) {
            descriptionInput.value = '';
            descriptionInput.readOnly = false;
        }
        renderModalMetadata(found.card, found.column);
        modalBackdrop.hidden = false;
        if (descriptionInput) {
            descriptionInput.focus();
        }
    };

    const closeModal = () => {
        if (!modalBackdrop || openAttemptId === null) {
            return;
        }
        const closedAttemptId = openAttemptId;
        openAttemptId = null;
        modalBackdrop.hidden = true;
        setModalError('');
        setConfirmMode(false);
        setModalBusy(false);

        const replacementBtn = root.querySelector(
            `[data-action="open-incident-modal"][data-attempt-id="${closedAttemptId}"]`,
        );
        if (replacementBtn && !replacementBtn.closest('[hidden]')) {
            replacementBtn.focus();
        } else if (triggerElement && document.contains(triggerElement)) {
            triggerElement.focus();
        } else if (searchInput) {
            searchInput.focus();
        }
        triggerElement = null;
    };

    const getFocusableModalElements = () => {
        if (!modal) {
            return [];
        }
        const selector = 'button:not([disabled]), textarea:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])';
        return Array.from(modal.querySelectorAll(selector)).filter((node) => {
            if (node.hidden) {
                return false;
            }
            return node.offsetParent !== null;
        });
    };

    const pollNow = () => Ajax.call([{
        methodname: 'quizaccess_presencial_get_panel_state',
        args: {cmid, page},
    }], true, true, false, 10000)[0].then((result) => {
        showConnectionWarning('');
        state = {
            now: Number(result.now),
            requestedtotal: Number(result.requestedtotal),
            requested: Array.isArray(result.requested) ? result.requested : [],
            authorized: Array.isArray(result.authorized) ? result.authorized : [],
            rejected: Array.isArray(result.rejected) ? result.rejected : [],
            inprogress: Array.isArray(result.inprogress) ? result.inprogress : [],
            completed: Array.isArray(result.completed) ? result.completed : [],
        };
        serverOffsetSeconds = state.now - Math.floor(Date.now() / 1000);
        renderPanel();
        return result;
    }).catch((error) => {
        const {message, updateError} = connectionRegion?.dataset ?? {};
        showConnectionWarning(error?.errorcode ? updateError : message);
        return null;
    });

    const schedulePoll = () => {
        window.clearTimeout(pollTimer);
        pollTimer = window.setTimeout(() => {
            pollNow().then((result) => {
                schedulePoll();
                return result;
            }).catch(() => {
                schedulePoll();
            });
        }, POLL_INTERVAL_MS);
    };

    const submitIncident = (finishAttempt) => {
        if (submitting || openAttemptId === null || !descriptionInput) {
            return;
        }
        const description = descriptionInput.value;
        if (description.trim() === '') {
            setModalError(strings.incidentdescriptionrequired);
            descriptionInput.focus();
            return;
        }
        setModalError('');
        setModalBusy(true);
        Ajax.call([{
            methodname: 'quizaccess_presencial_record_incident',
            args: {
                cmid,
                attemptid: openAttemptId,
                description,
                finishattempt: Boolean(finishAttempt),
            },
        }])[0].then((result) => {
            const alertClass = result.alreadyfinished ? 'alert-warning' : 'alert-success';
            showFeedback(result.message || '', alertClass);
            return pollNow().then(() => {
                closeModal();
                return result;
            });
        }).catch((error) => {
            setModalBusy(false);
            setConfirmMode(false);
            setModalError(error?.message || strings.incidentdescriptionrequired);
            descriptionInput.focus();
        });
    };

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    filterButtons.forEach((button) => {
        button.addEventListener('click', () => {
            activeFilter = button.dataset.columnFilter || 'all';
            applyFilters();
        });
    });

    root.addEventListener('click', (event) => {
        const openBtn = event.target.closest('[data-action="open-incident-modal"]');
        if (openBtn) {
            openModal(openBtn.dataset.attemptId, openBtn);
            return;
        }
        if (event.target.closest('[data-action="close-incident-modal"]')) {
            closeModal();
            return;
        }
        if (event.target === modalBackdrop) {
            closeModal();
        }
    });

    if (submitIncidentButton) {
        submitIncidentButton.addEventListener('click', () => submitIncident(false));
    }

    if (requestFinishButton) {
        requestFinishButton.addEventListener('click', () => {
            if (submitting || !descriptionInput) {
                return;
            }
            if (descriptionInput.value.trim() === '') {
                setModalError(strings.incidentdescriptionrequired);
                descriptionInput.focus();
                return;
            }
            setModalError('');
            setConfirmMode(true);
            if (cancelConfirmButton) {
                cancelConfirmButton.focus();
            }
        });
    }

    if (cancelConfirmButton) {
        cancelConfirmButton.addEventListener('click', () => {
            if (submitting) {
                return;
            }
            setConfirmMode(false);
            if (requestFinishButton) {
                requestFinishButton.focus();
            }
        });
    }

    if (confirmFinishButton) {
        confirmFinishButton.addEventListener('click', () => submitIncident(true));
    }

    document.addEventListener('keydown', (event) => {
        if (openAttemptId === null) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
            return;
        }
        if (event.key === 'Tab') {
            const focusable = getFocusableModalElements();
            if (!focusable.length) {
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    window.setInterval(() => {
        const estimatedNow = Math.floor(Date.now() / 1000) + serverOffsetSeconds;
        root.querySelectorAll('[data-region="attempt-duration"]').forEach((node) => {
            const start = Number(node.dataset.timestart || 0);
            if (start > 0) {
                node.textContent = formatDuration(Math.max(0, estimatedNow - start));
            }
        });
    }, 1000);

    schedulePoll();
};
