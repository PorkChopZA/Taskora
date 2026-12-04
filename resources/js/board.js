// Drag and drop on the board page (ADR-8). Loaded only where an editable board is shown (see app.js).
// Each drop sends the card's (or swimlane's) new neighbours to the move endpoint; the server decides the
// position (ADR-7). If the save fails, the item goes back where it was and the error is shown.
import Sortable from 'sortablejs';

const board = document.querySelector('[data-board][data-board-editable]');
const statusRegion = document.querySelector('[data-board-status]');
const errorBanner = document.querySelector('[data-board-error]');

const sortableOptions = {
    animation: 150,
    forceFallback: true,
    fallbackOnBody: true,
    // A drag starts only after the mouse moves 8px with the button down, so a click with a slight wobble still
    // opens the card. Sortable's default (0) turned any 1px movement into a drag and swallowed the click.
    fallbackTolerance: 8,
    delayOnTouchOnly: true,
    delay: 150,
    ghostClass: 'opacity-40',
    chosenClass: 'board-drag-chosen',
    fallbackClass: 'board-drag-fallback',
};

function announce(message) {
    if (statusRegion) {
        statusRegion.textContent = message;
    }
    if (errorBanner) {
        errorBanner.hidden = true;
    }
}

function showError(message) {
    if (errorBanner) {
        errorBanner.querySelector('[data-board-error-text]').textContent = message;
        errorBanner.hidden = false;
    }
}

function neighbours(item, selector) {
    let previous = item.previousElementSibling;
    while (previous && !previous.matches(selector)) {
        previous = previous.previousElementSibling;
    }

    let next = item.nextElementSibling;
    while (next && !next.matches(selector)) {
        next = next.nextElementSibling;
    }

    return [previous, next];
}

async function saveMove(url, body) {
    const response = await fetch(url, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });

    if (response.status === 419) {
        throw new Error('Your session has expired. Reload the page and try again.');
    }

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;

        throw new Error(firstError ?? data.message ?? "That move couldn't be saved. Reload the board and try again.");
    }

    return response.json();
}

function rememberOrigin(event) {
    event.item.dataset.originIndex = String(Array.prototype.indexOf.call(event.from.children, event.item));
    event.item.i2wtOrigin = { parent: event.from, next: event.item.nextElementSibling };
}

function putBack(item) {
    const origin = item.i2wtOrigin;

    if (origin) {
        origin.parent.insertBefore(item, origin.next);
    }
}

function updateCardCounts() {
    board.querySelectorAll('[data-swimlane]').forEach((swimlane) => {
        const count = swimlane.querySelectorAll('[data-card]:not([hidden])').length;
        const badge = swimlane.querySelector('[data-card-count]');

        if (badge) {
            badge.textContent = String(count);
            badge.title = `${count} cards`;
        }
    });
}

function moved(event) {
    return event.from !== event.to || event.oldDraggableIndex !== event.newDraggableIndex;
}

if (board) {
    board.querySelectorAll('[data-cards]').forEach((list) => {
        Sortable.create(list, {
            ...sortableOptions,
            group: 'cards',
            // Cards hidden by the board's filters can't be dragged; drops still send their real neighbours.
            draggable: '[data-card]:not([hidden])',
            onStart: rememberOrigin,
            onEnd(event) {
                if (!moved(event)) {
                    return;
                }

                const { item } = event;
                const [previous, next] = neighbours(item, '[data-card]');
                const swimlaneName = event.to.closest('[data-swimlane]')?.querySelector('[data-swimlane-name]')?.textContent.trim();
                const title = item.querySelector('[data-card-title]')?.textContent.trim();

                updateCardCounts();

                saveMove(item.dataset.moveUrl, {
                    swimlane_id: event.to.dataset.cards,
                    previous_card_id: previous?.dataset.card ?? null,
                    next_card_id: next?.dataset.card ?? null,
                })
                    .then(() => announce(`Moved ${title} to ${swimlaneName}.`))
                    .catch((error) => {
                        putBack(item);
                        updateCardCounts();
                        showError(error.message);
                    });
            },
        });
    });

    Sortable.create(board, {
        ...sortableOptions,
        draggable: '[data-swimlane]',
        handle: '[data-swimlane-handle]',
        onStart: rememberOrigin,
        onEnd(event) {
            if (!moved(event)) {
                return;
            }

            const { item } = event;
            const [previous, next] = neighbours(item, '[data-swimlane]');
            const name = item.querySelector('[data-swimlane-name]')?.textContent.trim();

            saveMove(item.dataset.moveUrl, {
                previous_swimlane_id: previous?.dataset.swimlane ?? null,
                next_swimlane_id: next?.dataset.swimlane ?? null,
            })
                .then(() => announce(`Moved ${name}.`))
                .catch((error) => {
                    putBack(item);
                    showError(error.message);
                });
        },
    });
}
