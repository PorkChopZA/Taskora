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
