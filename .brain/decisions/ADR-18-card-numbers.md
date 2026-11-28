# ADR: Random 8-digit card numbers, used in card addresses

- Created: 2026-11-28 19:49 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Cards are identified only by UUIDv7 (ADR-6, ADR-7), and card addresses use it: `/{client}/boards/{board}/cards/{uuid}`, `/{client}/cards/{uuid}/panel` and `?card={uuid}`. Charl asked for a short Card ID shown in the card drawer for everyone, copied to the clipboard when clicked (with a toast). Charl's requirements:

- a new column holding a generated number between 10000000 and 99999999;
- no two cards can have the same number (across all clients);
- card addresses use the number instead of the UUID;
- the user's access is checked before a card is shown.

Every client-owned table carries `client_id`, and client pages only see the current client's rows (ADR-5). Today every member of a client can see every board in it (plan v0.1 Q3, unchanged by ADR-17); there are no private boards.

## Options considered
1. **Random 8-digit number, unique across all cards; addresses use it.** (Charl's choice.)
   - Advantages: short and easy to read out or paste; random numbers don't reveal how many cards a client has or let someone guess neighbouring cards; one number finds one card.
   - Disadvantages: needs a retry when a random number is already taken (rare until tens of millions of cards); numbers aren't in creation order.
2. **Sequential number per client (1, 2, 3…).**
   - Advantages: short; shows creation order.
   - Disadvantages: not what was asked; numbers repeat across clients; reveals card counts.
3. **Keep UUIDs and show a shortened one.**
   - Advantages: no migration.
   - Disadvantages: not a number; addresses stay long.

## Decision
Proposed: option 1.

- New column `cards.number` (unsigned integer, not null, unique index). It is called `number` rather than `card_id`, because `card_id` already means "the card this row belongs to" in `checklist_items`, `card_comments`, `card_label`, `card_assignees` and `card_activities`. The interface calls it "Card ID".
- A new card gets a random number from 10000000 to 99999999 (`random_int`), retried while it is taken. The unique index is the final guard; an insert that still collides is retried.
- The migration gives every existing card a number the same way, then makes the column required and unique.
- `Card::getRouteKeyName()` returns `number`, so every card address, `?card=` and emailed link uses the number. Card routes accept 8-digit numbers instead of UUIDs.
- Old UUID addresses (for example, in assignment emails already sent) keep working: route binding also accepts a UUID and finds the same card.
- Access is checked as today, before anything is shown: the address must be inside a client the user belongs to (`SetCurrentClient`, 404 otherwise), the card is looked up only through that client's board or cards (scoped bindings and the ADR-5 client scope, 404 for another client's card), and `BoardPolicy::view` must pass. A number from another client answers 404, the same as a number that doesn't exist.
- Drag and drop and other form fields that name a card keep sending the UUID; only addresses change.
- The card drawer shows the Card ID beside the title. Clicking it copies the number to the clipboard and shows a short toast ("Card ID 12345678 copied"). The Archive card button moves from the sidebar to the drawer's header, for board administrators only (ADR-17).

## Consequences
Card addresses are short and shareable, and the number is easy to quote. Members still see every card on every board of their client: card numbers don't add board-level privacy. Restricting boards to invited people would be a new decision (it would change plan v0.1 Q3). A full 8-digit range allows 90 million cards in total before numbers run out.

## Approval and evidence
Approved by Charl on 2026-11-28 (Claude Code session, answer "yes").
Implemented in: commit 9ea72cf (branch feature/board-administrators, see REL-23). Tests: `tests/Feature/Client/CardNumberTest.php`, `tests/Feature/CardNumbersMigrationTest.php`.
Implementation note: a clashing insert is not retried. PostgreSQL aborts the surrounding transaction after a failed insert, so a retry inside it can't work. A new number is checked as unused before it is used (`Card::unusedNumber()`); if two cards still drew the same number at the same instant, the unique index makes that save fail rather than store a duplicate.
