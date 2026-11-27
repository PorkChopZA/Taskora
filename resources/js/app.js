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

// Card panel on the board page: Escape closes it, like the close button (plan Phase 4).
document.addEventListener('keydown', (event) => {
    const close = document.querySelector('[data-card-panel] [data-card-panel-close]');

    if (event.key === 'Escape' && close && !event.target.closest?.('details[open]')) {
        close.click();
    }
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
const panelRoot = document.querySelector('[data-card-panel-root]');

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

    const target = window.location.hash ? panelRoot.querySelector(window.location.hash) : null;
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

        if (link) {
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
