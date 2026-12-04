# Release note draft: Ask people outside your team for a comment on a card

- Created: 2026-12-04 11:50 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (a new feature on paid plans; existing behaviour unchanged)
- Related PR/issue:
- Commit: c1056d1 (branch feature/outside-comment-requests)

## User-visible change
- A card's **Comments** tab has **Request a comment from someone outside**. The member enters an email address and a reason, and ticks what the person can see: Title, Description, Comments made so far (all off by default).
- The recipient gets an email with the reason first, a **View the card** button, and a note that they can add one comment, after which the card is read-only for them. The page needs no account and shows only what was ticked; earlier comments are those made before the request was sent, with other outside people shown as "Someone outside the team". After commenting, the page shows their comment and no comment box.
- Links work for 30 days. They stop working when revoked, when the card or board is archived, or while the client is suspended or read-only.
- The Comments tab lists the card's requests with their status (Waiting, Commented, Expired, Revoked). The sender and board administrators can revoke a waiting request. Sending and revoking appear in Logs.
- The response shows in the Comments tab under the recipient's email address with an **Outside** badge. The sender gets an email "… responded to your comment request on …" with their reason and the response, as long as they can still see the board. Followers get the usual comment email (the sender doesn't get both).
- Outside comments are a plan feature, like file uploads: off on Free, on for Standard, Pro and Team. On plans without it, the Comments tab explains this and links client administrators to the Plan page; links sent before a downgrade keep working. The plan cards list "Comments from people outside your team".
- Platform administrators: the admin **Plans** page shows each plan in its own tab, with a new **Outside comments** tick box. Saving or a rejected form returns to that plan's tab.
- The landing page's Cards section mentions asking people outside your team for feedback.

## Security/compatibility impact
- Permissions: sending needs the plan's `outside_comments` feature and the right to change the card (`BoardPolicy::updateContents`); revoking is for the sender and board administrators. The recipient's page has no sign-in: a random 40-character token in the link is the key, and only its SHA-256 hash is stored. The page is sent with `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer` and `Cache-Control: no-store`. One comment per request, enforced under a row lock. Rate limits: 10 requests an hour per user; the public page 30 views and 5 posts a minute per IP. Anyone the email is forwarded to can use the link until it expires or is revoked (ADR-38).
- Migrations: new `comment_requests` table; new nullable `card_comments.comment_request_id`; the plans' limits gain `outside_comments` (set to each plan's `file_uploads` value).
- Configuration (build or deploy steps): run the migrations; rebuild front-end assets (the image build does this). Client slug `request` is now reserved.
- Browser storage: none.
- API clients or integrations: none. The invitation email to the recipient is sent at once rather than queued, so the token never sits in the jobs table.

## Validation
Committed on branch feature/outside-comment-requests as c1056d1 and fast-forwarded into main on 2026-12-04 (main at ec63feb). Pushed to origin on 2026-12-04. Full suite passed locally: 881 tests. New tests: `tests/Feature/Client/CardCommentRequestControllerTest.php`, `tests/Feature/CommentRequestPageControllerTest.php`; extended: `tests/Feature/Admin/PlanControllerTest.php`, `tests/Feature/LandingPageTest.php`, `tests/Feature/SetCurrentClientTest.php`. ADR-38 and ADR-39 were approved by Charl on 2026-12-04. Not checked in a real browser by a person, and no real email was sent (tests use a fake mailer). Not deployed yet.

## Customer release note (draft)
**Get feedback from people outside your team**
Need a client or supplier to weigh in? Open a card, go to Comments and choose "Request a comment from someone outside". Add their email and a reason, and choose what they can see. They get a link, no account needed, and can leave one comment, which appears on your card. You get an email as soon as they respond. Available on the Standard, Pro and Team plans.
