# ADR: Ask someone outside the team for one comment on a card

- Created: 2026-12-04 09:59 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for a button on a card that sends it to a person outside the client:

- The sender gives a reason and the recipient's email address.
- The sender chooses whether the card's title, description and comments can be seen through the link.
- The email shows the reason first, then a link to the card.
- The recipient sees only what was ticked, and can do one thing: add one comment.
- The recipient is told they can comment only once, after which the card is read-only for them.

What is already in place:
- Every card page is behind sign-in and client membership (ADR-5, ADR-30). Nothing in the app is reachable through a link without signing in, except invitations (ADR-6), which use a random token.
- Comments are plain text, up to 5000 characters, escaped when shown (ADR-12). `card_comments.user_id` is already nullable.
- Descriptions are sanitised HTML (ADR-15), so they are safe to show on a page outside the app.
- Followers get an email when someone comments (ADR-26), and every change goes into the card's Logs (ADR-12).
- Mail is queued and sent after the transaction commits (`CardCommentedMail`).

This opens card content to people without an account, so it is a security decision (`docs/brain-setup.md`, Step 4).

## Options considered
**A. How the recipient gets in**
1. **A random link token, stored only as a hash**, like a password reset.
   - Advantages: nothing to sign up for; a leaked database doesn't give working links; the link can be revoked or expire.
   - Disadvantages: anyone the email is forwarded to can use the link.
2. **Make the recipient a guest user** who signs in.
   - Advantages: a real identity.
   - Disadvantages: much heavier for one comment; guest accounts would count towards members and plans (ADR-33).
3. **Link plus a one-time code emailed when the page opens.**
   - Advantages: a forwarded link isn't enough without the mailbox.
   - Disadvantages: an extra step; the link already goes to that mailbox, so it adds little.

**B. Where the recipient's comment is stored**
1. **In `card_comments`, with no user and a link to the request.**
   - Advantages: shows in the Comments tab, counts, Logs and follower emails with almost no new code.
   - Disadvantages: comment code has to handle an author who isn't a user.
2. **In the request's own table**, shown separately.
   - Advantages: fully separate from team comments.
   - Disadvantages: a second kind of comment to show, count and email.

**C. What "comments" shows the recipient**
1. **The card's comments as they are when the page is opened.**
   - Advantages: the recipient sees the current conversation.
   - Disadvantages: comments written after sending are visible too.
2. **Only comments made before the request was sent.**
   - Advantages: the sender knows exactly what was shared.
   - Disadvantages: the recipient may reply to an out-of-date conversation.

## Decision
A1, B1, C2.

**Data**
- A new `comment_requests` table, owned by the client (ADR-5): `id` (UUID), `client_id`, `card_id`, `requested_by` (user), `recipient_email`, `reason` (plain text, up to 2000 characters), `show_title`, `show_description`, `show_comments` (booleans), `token_hash` (SHA-256, unique), `expires_at`, `commented_at`, `revoked_at` and timestamps.
- `card_comments` gets a nullable `comment_request_id`. A comment with one is from an outside person; it shows their email address and an "Outside" badge on the card. It can't be edited; client and platform administrators can delete it as usual.

**Sending**
- A **Request comment** button in the card's Comments tab. It opens a form: email address, reason (required), and three ticks: Title, Description, Comments (all off by default, so the sender chooses).
- Allowed for anyone who can change the card (`BoardPolicy::updateContents`), on cards that are not archived, while the client is writable. Limited to 10 requests an hour per user.
- The link is `/request/{token}`, with 40 random characters. Only its hash is kept. It expires after **30 days**.
- The email (queued, after commit): subject "{Sender} asks for your comment"; the reason first; then a **View the card** button; then: "You can add one comment. After that, the card is read-only for you." The sender's email address is not shown.
- The card's Logs record "asked {email} for a comment".

**The recipient's page**
- A plain page outside the app layout, with `noindex` and no referrer. It shows the sender's name and the client's name, the reason, and only what was ticked: the title, the description, and the comments made before the request was sent (authors by name; other outside people as "Someone outside the team"). Nothing else: no board, swimlane, assignees, files, checklist or Logs.
- Above the comment box: "You can comment once. After you send it, this card is read-only for you."
- One comment, plain text, up to 5000 characters. The one-comment rule is enforced in a transaction that locks the request row. Afterwards the page shows their comment and no box.
- The link stops working (a "This link is no longer available" page) when it expires, is revoked, the card or board is archived, or the client is suspended. The same page is shown for an unknown token. Opening and commenting are rate-limited per IP.

**When the comment arrives**
- It goes into the Comments tab and the Logs ("{email} commented, from an outside request").
- The sender and the card's followers get the existing comment email.

**Managing requests**
- The Comments tab lists the card's requests: email, sent date, and status (Waiting, Commented, Expired, Revoked). The sender and board administrators can revoke one that is still waiting.

## Consequences
- Cards can be shared with clients or suppliers for a single answer, without giving them an account.
- Anyone who has the link can read what was ticked and comment once, until it expires or is revoked. This is the trade-off of A1.
- Comment code has to handle a comment with no user.
- No plan limit is attached: every plan gets it (Charl can ask for one later).

## Approval and evidence
Approved by Charl on 2026-12-04 (Claude Code session: "Approve as written", comments up to when sent, every plan).
Amended by ADR-39 (2026-12-04): outside comment requests are now a plan feature, not on every plan.
Implemented in commit c1056d1 (branch feature/outside-comment-requests, fast-forwarded into main; see REL-62). Tests: tests/Feature/Client/CardCommentRequestControllerTest.php, tests/Feature/CommentRequestPageControllerTest.php, tests/Feature/SetCurrentClientTest.php.
Implementation notes (2026-12-04): the outside comment shows in the Comments tab (with the recipient's email and an "Outside" badge); sending a request and revoking one show in Logs. Corrected 2026-12-04 (branch fix/outside-comment-in-logs), as this ADR decided: the outside comment is also listed in Logs, as "{email} commented through an outside comment request". Members' comments still stay out of Logs (ADR-12). When the recipient comments, the sender gets their own email ("{email} responded to your comment request", with their reason and the response), whether or not they follow the card, as long as they can still see the board; they are left out of the followers' comment email so they don't get two (Charl, 2026-12-04). Sending a request does not make the sender a follower. The slug `request` is reserved for clients, because the link is `/request/{token}`.
