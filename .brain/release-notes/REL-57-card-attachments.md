# Release note draft: File attachments on cards

- Created: 2026-12-03 15:02 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (a new feature on paid plans; existing behaviour unchanged)
- Related PR/issue:
- Commit: 6ec8933 (branch feature/card-attachments)

## User-visible change
- Cards have a new **Files** tab (between Checklist and Logs) with a count. On plans with file uploads (Standard, Pro, Team), anyone who can change the card can attach screenshots and images (PNG, JPG, GIF, WebP), PDFs and office documents (Word, Excel, PowerPoint, OpenDocument, CSV, TXT), up to 10 MB each. Files can be chosen, dragged onto the tab, or pasted as a screenshot with Ctrl+V; they upload in the background. SVG and HTML are refused.
- Each file shows its name, size, uploader and date; images show a small preview. Clicking a file downloads it under its original name. The uploader and board administrators can remove a file.
- On Free, the tab explains that attachments aren't included and links client administrators to the Plan page. After a downgrade, existing files can still be downloaded but no new ones added.
- Adding and removing files appear in the card's Logs and in followers' digest emails.
- On the board, cards with files show a paper-clip with the number of files.
- Platform administrators' dashboard has a **Files uploaded** chart (count over time and total size) above "Open cards per customer", following the range, customer and board filters.

## Security/compatibility impact
- Permissions: uploading needs the plan's `file_uploads` and the right to change the card's contents; downloading needs access to the board; removing is for the uploader and board administrators. Uploads are limited to 30 a minute per user. Files are not virus-scanned; they are always downloaded rather than opened in the browser (images are shown inline only as previews).
- Migrations: new `attachments` table.
- Configuration (build or deploy steps):
  - New dependency `league/flysystem-aws-s3-v3` (installed by the image build).
  - Live `.env`: `UPLOADS_DRIVER=s3`, `UPLOADS_BUCKET=i2w-taskboard`, `UPLOADS_ROOT=production/uploads`, `AWS_DEFAULT_REGION` set to the bucket's region; AWS keys left empty.
  - The instance role needs `s3:PutObject`, `s3:GetObject` and `s3:DeleteObject` on `i2w-taskboard/production/uploads/*`, and the instance's metadata hop limit must be 2 (server guide section 21.1).
  - PHP upload limits (10M/12M) and nginx `client_max_body_size 12m` are raised in the image; `i2w-web` needs `client_max_body_size 12m;` for `taskboard.i2w.co.za` (section 21.3).
  - Before release, make sure no S3 lifecycle rule on `production/` exists; backups should expire with the prefix `production/20` (section 17.4, KN-22).
  - Developers: rebuild the dev PHP image (`docker compose build app queue`) for the new upload limits, and restart `web`.
- Browser storage: none.
- API clients or integrations: Amazon S3 (bucket `i2w-taskboard`).

## Validation
Committed on branch feature/card-attachments and fast-forwarded into main on 2026-12-03 (main at 1f161b3). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 804 tests. New tests: `tests/Feature/Client/CardAttachmentControllerTest.php` (17); a new case in `tests/Feature/Admin/IncomingCardsControllerTest.php`; `tests/Feature/SetCurrentClientTest.php` covers the three new client routes.

On 2026-12-03, in Chromium (Playwright) against throwaway `i2wt:browser-fixture` data on the local disk: choosing a file, pasting a screenshot, the 10 MB refusal, downloading under the original name, removing, the Logs entries, the board's paper-clip count (live and after reload) and the admin chart all worked, with no page errors. The fixture data was deleted afterwards.

Not tested: storage in the real S3 bucket (no AWS credentials in development), the instance role, and uploads through `i2w-web`.

## Customer release note (draft)
**Attach files to your cards**
Keep screenshots, PDFs and documents with the work they belong to. Open a card, go to Files, and drop files in or paste a screenshot. Cards with files show a paper-clip on your board. Available on the Standard, Pro and Team plans.
