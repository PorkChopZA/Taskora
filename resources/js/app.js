// Sidebar drawer (below the md breakpoint the sidebar slides in over the content, ADR-4).
const drawerParts = () => document.querySelectorAll('[data-sidebar], [data-sidebar-backdrop]');

function setSidebarOpen(open) {
    drawerParts().forEach((element) => element.toggleAttribute('data-open', open));
    document.querySelectorAll('[data-sidebar-open]').forEach((button) => button.setAttribute('aria-expanded', String(open)));

    if (open) {
        document.querySelector('[data-sidebar] [data-sidebar-close]')?.focus();
    }
}

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-sidebar-open]')) {
        setSidebarOpen(true);
    } else if (event.target.closest('[data-sidebar-close]')) {
        setSidebarOpen(false);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.querySelector('[data-sidebar][data-open]')) {
        setSidebarOpen(false);
        document.querySelector('[data-sidebar-open]')?.focus();
    }
});

// Segmented tabs (<x-tabs> with <x-tab-panel>): click or arrow keys select a tab and show its panel.
function selectTab(tab) {
    tab.closest('[data-tabs]').querySelectorAll('[role="tab"]').forEach((other) => {
        const selected = other === tab;

        other.setAttribute('aria-selected', String(selected));
        other.tabIndex = selected ? 0 : -1;
        document.getElementById(other.getAttribute('aria-controls'))?.toggleAttribute('hidden', !selected);
    });
}

document.addEventListener('click', (event) => {
    const tab = event.target.closest('[data-tabs] [role="tab"]');

    if (tab) {
        selectTab(tab);
    }
});

document.addEventListener('keydown', (event) => {
    const tab = event.target.closest?.('[data-tabs] [role="tab"]');

    if (!tab || !['ArrowLeft', 'ArrowRight'].includes(event.key)) {
        return;
    }

    const tabs = [...tab.closest('[data-tabs]').querySelectorAll('[role="tab"]')];
    const step = event.key === 'ArrowRight' ? 1 : -1;
    const next = tabs[(tabs.indexOf(tab) + step + tabs.length) % tabs.length];

    selectTab(next);
    next.focus();
});

// Tabs whose panel holds the element an address points to (#comments, #checklist, #logs in the card drawer)
// open that tab, so a redirect back to the card shows what was just changed.
function showTabFor(target) {
    const panel = target?.closest('[role="tabpanel"]');

    if (panel?.hidden) {
        const tab = document.getElementById(panel.getAttribute('aria-labelledby'));

        if (tab) {
            selectTab(tab);
        }
    }
}

if (window.location.hash.length > 1) {
    showTabFor(document.getElementById(decodeURIComponent(window.location.hash.slice(1))));
}

// Toasts: a short message at the bottom of the screen that fades after a few seconds. Screen readers hear it
// through the live region.
function showToast(message) {
    let region = document.querySelector('[data-toasts]');

    if (!region) {
        region = document.createElement('div');
        region.dataset.toasts = '';
        region.setAttribute('role', 'status');
        region.className = 'pointer-events-none fixed inset-x-0 bottom-6 z-[60] flex flex-col items-center gap-2 px-4';
        document.body.appendChild(region);
    }

    const toast = document.createElement('p');
    toast.className = 'rounded-lg bg-ink px-4 py-2 text-sm font-medium text-white shadow-lg transition-opacity duration-300';
    toast.textContent = message;
    region.appendChild(toast);

    window.setTimeout(() => {
        toast.classList.add('opacity-0');
        window.setTimeout(() => toast.remove(), 300);
    }, 2500);
}

// Card ID in the card drawer (ADR-18): a click copies the number to the clipboard.
async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.className = 'fixed -left-full';
        document.body.appendChild(field);
        field.select();
        const copied = document.execCommand('copy');
        field.remove();

        return copied;
    }
}

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-card-number]');

    if (button) {
        const number = button.dataset.copyCardNumber;

        showToast((await copyText(number)) ? `Card ID ${number} copied` : `Couldn't copy. The Card ID is ${number}.`);
    }
});

// Card panel on the board page: Escape closes it, like the close button (plan Phase 4).
document.addEventListener('keydown', (event) => {
    const close = document.querySelector('[data-card-panel] [data-card-panel-close]');

    if (event.key === 'Escape' && close && !event.target.closest?.('details[open]')) {
        close.click();
    }
});

// Collapsible swimlanes on the board page: double-click a swimlane's header, or use its toggle button, to
// shrink it to a narrow strip. Each viewer's collapsed swimlanes are remembered per board in this browser only.
const boardList = document.querySelector('[data-board][data-board-id]');
const collapsedKey = boardList ? `i2wt:collapsed-swimlanes:${boardList.dataset.boardId}` : null;

function readCollapsed() {
    try {
        const ids = JSON.parse(window.localStorage.getItem(collapsedKey) ?? '[]');

        return Array.isArray(ids) ? ids : [];
    } catch {
        return [];
    }
}

function saveCollapsed() {
    const ids = [...document.querySelectorAll('[data-swimlane][data-collapsed]')].map((lane) => lane.dataset.swimlane);

    try {
        window.localStorage.setItem(collapsedKey, JSON.stringify(ids));
    } catch {
        // Storage can be unavailable (private windows, blocked site data); collapsing still works for this visit.
    }
}

function setSwimlaneCollapsed(lane, collapsed) {
    const toggle = lane.querySelector('[data-swimlane-toggle]');
    const label = collapsed ? toggle?.dataset.expandLabel : toggle?.dataset.collapseLabel;

    lane.toggleAttribute('data-collapsed', collapsed);

    if (toggle) {
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.title = label;
        toggle.querySelector('[data-swimlane-toggle-label]').textContent = label;
    }
}

if (boardList) {
    const collapsed = readCollapsed();

    boardList.querySelectorAll('[data-swimlane]').forEach((lane) => {
        if (collapsed.includes(lane.dataset.swimlane)) {
            setSwimlaneCollapsed(lane, true);
        }
    });

    boardList.addEventListener('click', (event) => {
        const lane = event.target.closest('[data-swimlane-toggle]')?.closest('[data-swimlane]');

        if (lane) {
            setSwimlaneCollapsed(lane, !lane.hasAttribute('data-collapsed'));
            saveCollapsed();
        }
    });

    boardList.addEventListener('dblclick', (event) => {
        const lane = event.target.closest('[data-swimlane]');
        const onHeader = lane?.hasAttribute('data-collapsed') || event.target.closest('[data-swimlane-header]');

        if (!lane || !onHeader || event.target.closest('button, a, input, select, textarea, details')) {
            return;
        }

        window.getSelection()?.removeAllRanges();
        setSwimlaneCollapsed(lane, !lane.hasAttribute('data-collapsed'));
        saveCollapsed();
    });
}

// The "Add a swimlane" strip at the end of the board: collapsed until it is double-clicked or its + button is used.
// Opening it puts the cursor in the name field; double-clicking its header again, or Escape in the field, closes it.
const addSwimlane = document.querySelector('[data-add-swimlane]');

function setAddSwimlaneOpen(open) {
    addSwimlane.toggleAttribute('data-collapsed', !open);
    addSwimlane.querySelector('[data-add-swimlane-toggle]').setAttribute('aria-expanded', String(open));

    if (open) {
        addSwimlane.querySelector('input[name="name"]').focus();
    }
}

if (addSwimlane) {
    addSwimlane.querySelector('[data-add-swimlane-toggle]').addEventListener('click', () => {
        setAddSwimlaneOpen(addSwimlane.hasAttribute('data-collapsed'));
    });

    addSwimlane.addEventListener('dblclick', (event) => {
        const onHeader = addSwimlane.hasAttribute('data-collapsed') || event.target.closest('[data-add-swimlane-header]');

        if (!onHeader || event.target.closest('button, input')) {
            return;
        }

        window.getSelection()?.removeAllRanges();
        setAddSwimlaneOpen(addSwimlane.hasAttribute('data-collapsed'));
    });

    addSwimlane.querySelector('input[name="name"]').addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            setAddSwimlaneOpen(false);
            addSwimlane.querySelector('[data-add-swimlane-toggle]').focus();
        }
    });
}

// Archived cards drawer on the board page: the button opens it in place, the search box filters as you type,
// and the close button, the backdrop or Escape close it. Opening a card closes it, so the card drawer shows.
const archivedDrawer = document.querySelector('[data-archived-cards]');
const archivedSearch = archivedDrawer?.querySelector('[data-archived-cards-search]');

function filterArchivedCards() {
    const query = (archivedSearch?.value ?? '').trim().toLowerCase();
    const items = [...archivedDrawer.querySelectorAll('[data-archived-card-title]')];
    let shown = 0;

    items.forEach((item) => {
        const matches = item.dataset.archivedCardTitle.includes(query);

        item.hidden = !matches;
        shown += matches ? 1 : 0;
    });

    const empty = archivedDrawer.querySelector('[data-archived-cards-empty]');

    if (empty) {
        empty.hidden = shown > 0 || items.length === 0;
    }
}

function setArchivedDrawerOpen(open) {
    if (!archivedDrawer) {
        return;
    }

    archivedDrawer.hidden = !open;

    if (open) {
        filterArchivedCards();
        archivedSearch?.focus();
    } else {
        document.querySelector('[data-archived-cards-open]')?.focus();
    }
}

if (archivedDrawer) {
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-archived-cards-open]')) {
            event.preventDefault();
            setArchivedDrawerOpen(true);
        } else if (event.target.closest('[data-archived-cards-close]')) {
            event.preventDefault();
            setArchivedDrawerOpen(false);
        } else if (event.target.closest('[data-archived-cards] a[data-card-id]')) {
            archivedDrawer.hidden = true;
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !archivedDrawer.hidden && !document.querySelector('[data-card-panel]')) {
            setArchivedDrawerOpen(false);
        }
    });

    // 'search' also fires when the box is cleared with its x button or Escape.
    ['input', 'search'].forEach((type) => archivedSearch?.addEventListener(type, filterArchivedCards));
}

// Card filters on the board page: typing or choosing hides the cards that don't match straight away, without
// reloading, and the address bar keeps the filters so a reload or a shared link shows the same cards. The
// swimlane counts show the cards that match. BoardController matches the same way without JavaScript.
const boardFilters = document.querySelector('form[data-board-filters]');
const boardFilterNames = ['search', 'priority', 'assignee', 'label'];

function updateSwimlaneCounts() {
    document.querySelectorAll('[data-board] [data-swimlane]').forEach((lane) => {
        const badge = lane.querySelector('[data-card-count]');

        if (badge) {
            const count = lane.querySelectorAll('[data-card]:not([hidden])').length;
            badge.textContent = String(count);
            badge.title = `${count} cards`;
        }
    });
}

function applyBoardFilters({ updateAddress = false } = {}) {
    if (!boardFilters) {
        return;
    }

    const value = (name) => boardFilters.elements.namedItem(name)?.value.trim() ?? '';
    const search = value('search').toLowerCase();
    const priority = value('priority');
    const assignee = value('assignee');
    const label = value('label');
    const cards = [...document.querySelectorAll('[data-board] [data-card]')];
    let shown = 0;

    cards.forEach((card) => {
        const data = card.querySelector('[data-card-filter]')?.dataset ?? {};
        const assignees = (data.filterAssignees ?? '').split(' ').filter(Boolean);
        const matches = (!search || (data.filterSearch ?? '').includes(search))
            && (!priority || data.filterPriority === priority)
            && (!assignee || (assignee === 'none' ? assignees.length === 0 : assignees.includes(assignee)))
            && (!label || (data.filterLabels ?? '').split(' ').includes(label));

        card.hidden = !matches;
        shown += matches ? 1 : 0;
    });

    const filtering = Boolean(search || priority || assignee || label);
    const summary = boardFilters.querySelector('[data-board-filters-summary]');

    summary.textContent = filtering ? `Showing ${shown} of ${cards.length} cards.` : '';
    summary.classList.toggle('sr-only', !filtering);
    boardFilters.querySelector('[data-board-filters-clear]').hidden = !filtering;
    updateSwimlaneCounts();

    if (updateAddress) {
        const url = new URL(window.location.href);

        boardFilterNames.forEach((name) => {
            if (value(name)) {
                url.searchParams.set(name, value(name));
            } else {
                url.searchParams.delete(name);
            }
        });

        window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
    }
}

if (boardFilters) {
    boardFilters.querySelector('[data-board-filters-submit]').hidden = true;

    // 'search' also fires when the box is cleared with its x button or Escape.
    ['input', 'search', 'change'].forEach((type) => boardFilters.addEventListener(type, () => applyBoardFilters({ updateAddress: true })));

    boardFilters.addEventListener('submit', (event) => {
        event.preventDefault();
        applyBoardFilters({ updateAddress: true });
    });

    boardFilters.querySelector('[data-board-filters-clear]').addEventListener('click', (event) => {
        event.preventDefault();
        boardFilterNames.forEach((name) => {
            const field = boardFilters.elements.namedItem(name);

            if (field) {
                field.value = '';
            }
        });
        applyBoardFilters({ updateAddress: true });
        boardFilters.querySelector('[name="search"]').focus();
    });
}

// Forms marked data-auto-submit (the calendar's board picker, the card drawer's labels) submit as soon as a
// choice changes, so their submit button is only needed without JavaScript.
document.querySelectorAll('form[data-auto-submit] [data-auto-submit-button]').forEach((button) => {
    button.hidden = true;
});

document.addEventListener('change', (event) => {
    event.target.closest?.('form[data-auto-submit]')?.requestSubmit();
});

// Incoming cards chart on the Overview (ADR-24) and on the platform administrators' dashboard: a filter change
// fetches just the chart and swaps it in place, keeping the old one dimmed until the new one arrives. The address
// bar keeps the filters, so a reload shows the same chart. Without JavaScript the form reloads the page instead.
document.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('form[data-incoming-cards-form]');

    if (!form) {
        return;
    }

    event.preventDefault();

    const wrapper = form.closest('[data-incoming-cards]');
    const query = new URLSearchParams(new FormData(form)).toString();

    wrapper.setAttribute('aria-busy', 'true');

    const response = await fetch(`${form.dataset.incomingCardsUrl}?${query}`, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => null);

    if (!response?.ok) {
        wrapper.removeAttribute('aria-busy');
        showToast('Could not load the chart. Reload the page and try again.');

        return;
    }

    const fresh = document.createRange().createContextualFragment(await response.text()).querySelector('[data-incoming-cards]');
    const focusedName = form.contains(document.activeElement) ? document.activeElement.name : null;

    fresh.querySelectorAll('[data-auto-submit-button]').forEach((button) => {
        button.hidden = true;
    });
    wrapper.replaceWith(fresh);
    window.history.replaceState(null, '', `${form.action}?${query}`);

    if (focusedName) {
        fresh.querySelector(`[name="${focusedName}"]:checked, select[name="${focusedName}"]`)?.focus();
    }
});

// Checklist template picker in the card drawer (ADR-19): the search box (shown only with JavaScript) narrows
// the dropdown to the templates whose names match, and picks the first match.
document.addEventListener('input', (event) => {
    const search = event.target.closest?.('[data-template-search]');

    if (!search) {
        return;
    }

    const form = search.closest('[data-template-picker]');
    const select = form.querySelector('select');
    const query = search.value.trim().toLowerCase();
    const matches = [...select.options].filter((option) => {
        const match = option.dataset.templateName.includes(query);
        option.hidden = !match;

        return match;
    });

    if (matches.length > 0 && !matches.includes(select.selectedOptions[0])) {
        select.value = matches[0].value;
    }

    select.disabled = matches.length === 0;
    form.querySelector('button[type="submit"]').disabled = matches.length === 0;
    form.querySelector('[data-template-none]').hidden = matches.length > 0;
});

function revealTemplateSearch(root = document) {
    root.querySelectorAll('[data-template-search][hidden]').forEach((search) => {
        search.hidden = false;
    });
}

revealTemplateSearch();

// The card title in the drawer's Edit tab reads as text, wrapping when it is long, until it is clicked; then its
// text box shows, focused. A title the server rejected keeps its box open, so the error stays next to it.
function setUpTitleFields(root = document) {
    root.querySelectorAll('[data-title-field]').forEach((field) => {
        const display = field.querySelector('[data-title-display]');
        const input = field.querySelector('[data-title-edit]');

        if (!display || !input || input.getAttribute('aria-invalid') === 'true') {
            return;
        }

        display.hidden = false;
        input.parentElement.hidden = true;
    });
}

setUpTitleFields();

document.addEventListener('click', (event) => {
    const display = event.target.closest('[data-title-display]');
    const input = display?.closest('[data-title-field]')?.querySelector('[data-title-edit]');

    if (!input) {
        return;
    }

    display.hidden = true;
    input.parentElement.hidden = false;
    input.focus();
});

// Changes in the card drawer saved in the background (labels and checklist): forms marked data-panel-ajax are
// sent with fetch and answered with JSON. Then the drawer's labels, checklist and activity are fetched again
// and swapped in, and so is the card on the board. The rest of the drawer is left alone, so a half-written
// description or comment survives. Without JavaScript these forms post and redirect as before.
const savingForms = new WeakMap();

function panelMessage(panel, selector, text) {
    const element = panel.querySelector(selector);

    if (element) {
        element.textContent = text ?? '';
        element.hidden = !text && selector === '[data-card-panel-error]';
    }
}

async function failureMessage(response) {
    if (response?.status === 419) {
        return 'Your session has expired. Reload the page and try again.';
    }

    if (response?.status === 413) {
        return 'That file is too large to upload.';
    }

    if (response?.status === 422) {
        const errors = (await response.json().catch(() => ({}))).errors ?? {};

        return Object.values(errors).flat()[0] ?? 'That change could not be saved.';
    }

    return response ? 'That change could not be saved. Reload the page and try again.' : 'Could not reach i2wT. Check your connection and try again.';
}

async function refreshPanel(panel) {
    const cardId = panel.dataset.cardPanelId;
    const base = document.querySelector('[data-card-panel-root]')?.dataset.cardPanelBase;
    const response = base ? await fetch(`${base}/${encodeURIComponent(cardId)}/panel`, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => null) : null;

    if (!response?.ok) {
        return;
    }

    const fresh = document.createRange().createContextualFragment(await response.text());
    const focusedId = panel.contains(document.activeElement) ? document.activeElement.id : null;
    const returnTo = panel.querySelector('input[name="return_to"]')?.value;

    fresh.querySelectorAll('[data-tab-count]').forEach((count) => {
        const current = panel.querySelector(`[data-tab-count="${count.dataset.tabCount}"]`);

        if (current) {
            current.innerHTML = count.innerHTML;
            current.hidden = count.hidden;
        }
    });

    fresh.querySelectorAll('[data-panel-section]').forEach((section) => {
        const current = panel.querySelector(`[data-panel-section="${section.dataset.panelSection}"]`);

        if (returnTo) {
            section.querySelectorAll('form').forEach((form) => {
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'return_to';
                field.value = returnTo;
                form.appendChild(field);
            });
        }

        current?.replaceWith(section);
    });

    revealTemplateSearch(panel);

    // A move from the drawer (progress line or Move to): put the card at the bottom of its new swimlane on
    // the board, and update the swimlanes' card counts.
    const swimlaneId = fresh.querySelector('[data-card-panel]')?.dataset.cardSwimlane;
    const boardItem = document.querySelector(`[data-board] [data-card="${CSS.escape(panel.dataset.cardUuid)}"]`);
    const targetList = swimlaneId ? document.querySelector(`[data-board] [data-cards="${CSS.escape(swimlaneId)}"]`) : null;

    if (boardItem && targetList && boardItem.parentElement !== targetList) {
        targetList.appendChild(boardItem);
        updateSwimlaneCounts();
    }

    if (swimlaneId) {
        panel.dataset.cardSwimlane = swimlaneId;
    }

    const face = fresh.querySelector('template[data-card-face-template]');
    const boardLink = document.querySelector(`[data-board] [data-card="${CSS.escape(panel.dataset.cardUuid)}"] a[data-card-id]`);

    if (face && boardLink) {
        boardLink.innerHTML = face.innerHTML;
        // The change may mean the card no longer matches the board's filters (or now does).
        applyBoardFilters();
    }

    // Keep the keyboard where it was; when that control is gone (an item was removed), go to "Add an item".
    if (focusedId) {
        (document.getElementById(focusedId) ?? panel.querySelector('#new-checklist-item'))?.focus();
    }
}

async function savePanelForm(form) {
    if (savingForms.has(form)) {
        // Labels can change again while a save is under way: send the latest ticks once that save is done.
        savingForms.set(form, 'again');

        return;
    }

    const panel = form.closest('[data-card-panel]');
    let response;

    form.setAttribute('aria-busy', 'true');

    do {
        savingForms.set(form, 'saving');
        response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).catch(() => null);
    } while (response?.ok && savingForms.get(form) === 'again');

    savingForms.delete(form);
    form.removeAttribute('aria-busy');

    if (response?.ok) {
        const { status } = await response.json().catch(() => ({}));

        panelMessage(panel, '[data-card-panel-error]', null);
        await refreshPanel(panel);
        panelMessage(panel, '[data-card-panel-status]', status);
    } else {
        panelMessage(panel, '[data-card-panel-error]', await failureMessage(response));

        // Show what was really saved (for example, untick a label that didn't save), but keep a new checklist
        // item's text so it can be fixed and sent again.
        if (!form.querySelector('#new-checklist-item')) {
            await refreshPanel(panel);
        }
    }
}

document.addEventListener('submit', (event) => {
    const form = event.target.closest('[data-card-panel] form[data-panel-ajax]');

    if (form) {
        event.preventDefault();
        savePanelForm(form);
    }
});

// Attachments in the card drawer (ADR-36). Choosing files, dropping them on the Files tab, or pasting a screenshot
// while the tab is open uploads them one at a time through savePanelForm, so the list, the tab count and the
// logs refresh like any other background save. Files over the limit (data-attachment-max-mb, 10 MB unless
// UPLOADS_MAX_MB lowers it) are refused here before they are sent.

function screenshotName(file) {
    const extension = file.type.split('/')[1] ?? 'png';
    const now = new Date();
    const pad = (number) => String(number).padStart(2, '0');
    const stamp = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ${pad(now.getHours())}.${pad(now.getMinutes())}.${pad(now.getSeconds())}`;

    return new File([file], `Screenshot ${stamp}.${extension}`, { type: file.type });
}

async function uploadAttachments(panel, files) {
    const maxMegabytes = Number(panel.querySelector('[data-attachment-form]')?.dataset.attachmentMaxMb) || 10;
    const attachmentMaxBytes = maxMegabytes * 1024 * 1024;
    const tooBig = files.filter((file) => file.size > attachmentMaxBytes);

    for (const file of files.filter((candidate) => candidate.size <= attachmentMaxBytes)) {
        // Each save swaps in a fresh Files section, so find the form again for every file.
        const form = panel.querySelector('[data-attachment-form]');
        const input = form?.querySelector('[data-attachment-input]');

        if (!input) {
            return;
        }

        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
        panelMessage(panel, '[data-card-panel-status]', `Uploading ${file.name}…`);
        await savePanelForm(form);
    }

    if (tooBig.length > 0) {
        panelMessage(panel, '[data-card-panel-error]', `${tooBig.map((file) => file.name).join(', ')} ${tooBig.length === 1 ? 'is' : 'are'} larger than ${maxMegabytes} MB, so ${tooBig.length === 1 ? 'it was' : 'they were'} not uploaded.`);
    }
}

function attachmentFormIn(element) {
    const form = element?.closest?.('[data-card-panel] [data-attachment-form]');

    return form ? { form, panel: form.closest('[data-card-panel]') } : null;
}

document.addEventListener('change', (event) => {
    const found = event.target.matches?.('[data-attachment-input]') ? attachmentFormIn(event.target) : null;

    if (found && event.target.files.length > 0) {
        uploadAttachments(found.panel, [...event.target.files]);
    }
});

document.addEventListener('submit', (event) => {
    const found = event.target.matches('[data-attachment-form]') ? attachmentFormIn(event.target) : null;

    if (found) {
        event.preventDefault();
        uploadAttachments(found.panel, [...found.form.querySelector('[data-attachment-input]').files]);
    }
});

['dragenter', 'dragover'].forEach((type) => {
    document.addEventListener(type, (event) => {
        const found = attachmentFormIn(event.target);

        if (found && event.dataTransfer?.types.includes('Files')) {
            event.preventDefault();
            found.form.dataset.dragging = '';
        }
    });
});

['dragleave', 'drop'].forEach((type) => {
    document.addEventListener(type, (event) => {
        const found = attachmentFormIn(event.target);

        if (!found || (type === 'dragleave' && found.form.contains(event.relatedTarget))) {
            return;
        }

        delete found.form.dataset.dragging;

        if (type === 'drop' && event.dataTransfer?.files.length > 0) {
            event.preventDefault();
            uploadAttachments(found.panel, [...event.dataTransfer.files]);
        }
    });
});

document.addEventListener('paste', (event) => {
    const form = document.querySelector('[data-card-panel] [data-attachment-form]');
    const files = [...(event.clipboardData?.files ?? [])];

    if (!form || files.length === 0 || form.closest('[role="tabpanel"]')?.hidden) {
        return;
    }

    event.preventDefault();
    uploadAttachments(form.closest('[data-card-panel]'), files.map((file) => (file.type.startsWith('image/') && /^image\.\w+$/.test(file.name) ? screenshotName(file) : file)));
});

// Drag and drop is only loaded where an editable board is shown (ADR-8).
if (document.querySelector('[data-board][data-board-editable]')) {
    import('./board.js');
}

// Rich-text fields (ADR-15) load their editor only when one is on the page or in a drawer.
function loadRichText(root = document) {
    if (root.querySelector('[data-rich-text]')) {
        import('./rich-text.js').then(({ mountRichText }) => mountRichText(root));
    }
}

loadRichText();

// Card drawer without leaving the page: a click on any card link (data-card-id) on a client page loads just
// the drawer and opens it over the current page. The address gains ?card=…, so refresh keeps it open,
// Back closes it, and forms in the drawer return here. Without JavaScript the link opens the card's page.
// On phones the link opens the card's own page instead (see isPhone).
const panelRoot = document.querySelector('[data-card-panel-root]');

// A phone: a narrow screen, or a touch screen that is short because the phone is on its side.
function isPhone() {
    return window.matchMedia('(max-width: 639px), (pointer: coarse) and (max-height: 500px)').matches;
}

// On the card's own page opened with ?from= (a phone, see above), saving a change comes back to this page,
// keeping ?from=, and archiving the card goes back to the page it was opened from.
const cardPage = new URL(window.location.href);
const cardPageFrom = cardPage.searchParams.get('from');

if (cardPageFrom) {
    document.querySelectorAll('[data-card-panel] form').forEach((form) => {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'return_to';
        field.value = form.matches('[data-card-archive-form]') ? cardPageFrom : cardPage.pathname + cardPage.search;
        form.appendChild(field);
    });
}

function currentUrlWith(cardId) {
    const url = new URL(window.location.href);

    if (cardId) {
        url.searchParams.set('card', cardId);
    } else {
        url.searchParams.delete('card');
    }

    url.hash = '';

    return url.pathname + url.search;
}

function closeCardPanel({ updateHistory = true } = {}) {
    if (!panelRoot || panelRoot.childElementCount === 0) {
        return;
    }

    panelRoot.replaceChildren();

    if (updateHistory) {
        window.history.pushState({}, '', currentUrlWith(null));
    }
}

async function openCardPanel(cardId, { updateHistory = true, fallbackUrl = null } = {}) {
    const response = await fetch(`${panelRoot.dataset.cardPanelBase}/${encodeURIComponent(cardId)}/panel`, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => null);

    if (!response?.ok) {
        if (fallbackUrl) {
            window.location.href = fallbackUrl;
        }

        return;
    }

    const returnTo = currentUrlWith(cardId);
    panelRoot.innerHTML = await response.text();

    panelRoot.querySelectorAll('form').forEach((form) => {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'return_to';
        field.value = returnTo;
        form.appendChild(field);
    });

    if (updateHistory) {
        window.history.pushState({ card: cardId }, '', returnTo);
    }

    loadRichText(panelRoot);
    revealTemplateSearch(panelRoot);
    setUpTitleFields(panelRoot);

    const target = window.location.hash.length > 1 ? panelRoot.querySelector(`#${CSS.escape(decodeURIComponent(window.location.hash.slice(1)))}`) : null;
    showTabFor(target);
    (target ?? panelRoot.querySelector('[autofocus]') ?? panelRoot.querySelector('[data-card-panel]'))?.focus?.();
    target?.scrollIntoView({ block: 'start' });
}

if (panelRoot) {
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const close = event.target.closest('[data-card-panel-root] [data-card-panel-close], [data-card-panel-root] [data-card-panel-backdrop]');

        if (close) {
            event.preventDefault();
            closeCardPanel();

            return;
        }

        const link = event.target.closest('a[data-card-id]');

        if (link && isPhone()) {
            // Phones open the card's own page instead of a drawer; ?from= lets its close button come back here.
            event.preventDefault();
            const url = new URL(link.href, window.location.href);
            url.searchParams.set('from', currentUrlWith(null));
            window.location.href = url.toString();
        } else if (link) {
            event.preventDefault();
            openCardPanel(link.dataset.cardId, { fallbackUrl: link.href });
        }
    });

    window.addEventListener('popstate', () => {
        const cardId = new URL(window.location.href).searchParams.get('card');

        if (cardId) {
            openCardPanel(cardId, { updateHistory: false });
        } else {
            closeCardPanel({ updateHistory: false });
        }
    });

    const cardOnLoad = new URL(window.location.href).searchParams.get('card');

    if (cardOnLoad) {
        openCardPanel(cardOnLoad, { updateHistory: false });
    }
}
