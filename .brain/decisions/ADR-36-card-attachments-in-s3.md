# ADR: Card attachments stored in the i2w-taskboard S3 bucket

- Created: 2026-12-03 14:35 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for the ability to upload screenshots, PDFs and office documents. Uploads go in the existing S3 bucket `i2w-taskboard` under `production/uploads/{client-identifier}/{card-identifier}/{file}`, and only plans with uploads enabled get the feature.

What is already in place:
- The plans already have a `file_uploads` limit (ADR-33): off on Free and on for Standard, Pro and Team. `PlanLimits::has($client, 'file_uploads')` answers it, but nothing uses it yet.
- The bucket holds the production backups (REL-35) at `production/YYYY/MM/DD/HHMM/`. The server guide (`docs/Installation_on_server.md` section 17) suggests a lifecycle rule that expires everything under `production/`. **That rule would delete uploads too**, so it has to be narrowed before uploads go live.
- Laravel has an `s3` disk in `config/filesystems.php`, but the `league/flysystem-aws-s3-v3` package it needs is not installed. The app has no S3 credentials: `.env` leaves the `AWS_*` values empty, and the backup script uses the host's AWS CLI, not the app.
- Uploads are capped by PHP's defaults (2 MB per file, 8 MB per request) and nginx's default (1 MB). Neither `docker/production/php.ini` nor the nginx configs raise them. The shared `i2w-web` proxy in front of the live server (ADR-25) may have its own cap.
- Cards already have tabs (Edit, Comments, Checklist, Logs), an activity log (ADR-12), follower notifications (ADR-26) and client scoping (ADR-5).

## Options considered
**A. How files reach the bucket**
1. **Upload through the app**: the browser posts the file to Laravel, which checks it and writes it to S3.
   - Advantages: one place checks permission, plan, type and size; simple to test with `Storage::fake`; no CORS setup on the bucket.
   - Disadvantages: every file passes through PHP, so the upload limits above have to be raised, and large files tie up a PHP worker.
2. **Direct to S3 with a presigned upload URL**, with the app confirming the upload afterwards.
   - Advantages: big files don't pass through the server.
   - Disadvantages: needs CORS on the bucket and a two-step upload with clean-up for unfinished ones, and the type and size can only be checked after the file is in the bucket.

**B. How files are downloaded**
1. **A short-lived presigned S3 link**: the app checks access, then redirects to a URL that is valid for 5 minutes.
   - Advantages: the bucket stays private; downloads don't use PHP.
   - Disadvantages: someone who copies the link can use it until it expires.
2. **Stream the file through the app.**
   - Advantages: there's never a direct link to the file.
   - Disadvantages: every download uses a PHP worker.

**C. What the path is made of**
1. **IDs that never change**: the client's UUID, the card's UUID, and a new UUID for each file, with its extension (`…/{uuid}.pdf`). The original file name is kept in the database and used when the file is downloaded.
   - Advantages: renaming a client's slug or uploading two files with the same name never breaks or overwrites anything; no user-supplied text ends up in the path.
   - Disadvantages: browsing the bucket by hand isn't readable without the database.
2. **The client's slug, the card's 8-digit number and the original file name.**
   - Advantages: readable in the bucket.
   - Disadvantages: platform administrators can change slugs, which would orphan files. Names would clash and need cleaning.

**D. Credentials**
1. **An IAM user just for the app**, with its access keys in `.env` and permissions only for `s3:PutObject`, `GetObject` and `DeleteObject` on `i2w-taskboard/production/uploads/*`.
   - Advantages: the app's rights are limited to its own prefix, separate from the backups; works inside Docker as is.
   - Disadvantages: a long-lived key to keep secret and rotate.
2. **The server's instance role.**
   - Advantages: no keys stored.
   - Disadvantages: the containers need the instance metadata service to allow 2 hops. The role is shared with the backups unless it is split.

## Decision
A1, B1, C1, D2. Files can be up to 10 MB each (Charl, 2026-12-03).

**Storage**
- Add `league/flysystem-aws-s3-v3` (a new dependency, which needs approval).
- A new `uploads` disk. In production it uses the `s3` driver with bucket `i2w-taskboard` and the root `UPLOADS_ROOT`, which defaults to `production/uploads`. A staging site sets a different root, so it never writes into production. In development and tests it is a local disk, and tests use `Storage::fake('uploads')`.
- Path: `{root}/{client UUID}/{card UUID}/{attachment UUID}.{ext}`. The bucket stays private. Downloads go through a 5-minute presigned URL, which tells the browser to save the file (`Content-Disposition: attachment`) under its original name.

**Data**
- A new `attachments` table, owned by the client (ADR-5): `id` (UUIDv7), `client_id`, `card_id`, `uploaded_by`, `original_name`, `path`, `mime_type`, `size_bytes` and timestamps.

**What can be uploaded**
- Screenshots and images: PNG, JPEG, GIF and WebP.
- PDF.
- Office documents: DOC/DOCX, XLS/XLSX, PPT/PPTX, ODT/ODS/ODP, CSV and TXT.
- The type is checked by file contents and extension together. SVG and HTML are refused, because they can carry scripts.
- Up to **10 MB per file**. PHP's `upload_max_filesize` (10M) and `post_max_size` (12M), and nginx's `client_max_body_size` (12m) in both the dev and production configs, are raised to match. Check `i2w-web` as well.

**Who can do what**
- Uploading needs the `file_uploads` plan feature and the same right as changing the card (`BoardPolicy::updateContents`). The card must not be archived and the client must not be read-only.
- Without the feature, the Attachments tab explains the limit and links client administrators to the Plan page.
- Downloading needs only access to the board, so after a downgrade existing files can still be downloaded (data is never deleted, ADR-33) but no new ones added.
- Deleting is allowed for the person who uploaded the file and for board administrators. It removes the file from the bucket too.
- Archiving a card keeps its attachments. Files are only removed when the attachment is deleted.

**Card page**
- A new **Attachments** tab with a count, like the other tabs. It lists each file's name, type icon, size, uploader and date, with download and delete buttons.
- Files can be added by picking them, by dragging them onto the tab, or by pasting a screenshot (Ctrl+V).
- Images show a small preview, loaded through the same presigned URL.
- Adding and removing a file are logged on the card as `attachment_added` and `attachment_removed`, and go into followers' digest emails (ADR-26).

**Rate limits**
- Uploads are limited to 30 a minute per user.

**Operations (before release)**
- Narrow the backup lifecycle rule so it no longer covers `production/uploads/`: use the prefix `production/20`, which matches every backup path but not uploads (KN-22).
- **Credentials come from the server's instance role (D2).** Give the role `s3:PutObject`, `s3:GetObject` and `s3:DeleteObject` on `arn:aws:s3:::i2w-taskboard/production/uploads/*`. Leave `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` empty, so the AWS SDK falls back to the instance role. Set the instance's metadata hop limit to 2 (`aws ec2 modify-instance-metadata-options --http-put-response-hop-limit 2`), because the app runs one network hop away, inside Docker. Set `AWS_DEFAULT_REGION` to the bucket's region.

## Consequences
- Paid plans get file attachments, and Free shows them as an upgrade reason.
- The app now depends on S3 being reachable to upload and download. If it isn't, the card page still works and shows an error for that file.
- Uploads are not virus-scanned. Downloads are always saved as files rather than opened in the browser, and SVG and HTML are refused, to limit risk. Scanning can be added later in its own ADR.
- There is no storage quota per plan yet. Usage can be summed from `size_bytes` if one is needed.
- Two server changes are needed: the lifecycle rule, and the upload size limits in PHP and nginx (and possibly `i2w-web`).

## Approval and evidence
Approved by Charl on 2026-12-03 (Claude Code session: "Approve as written", 10 MB, instance role).
Implemented in: commit 6ec8933 (branch feature/card-attachments, see REL-57). Tests: tests/Feature/Client/CardAttachmentControllerTest.php, tests/Feature/Admin/IncomingCardsControllerTest.php, tests/Feature/SetCurrentClientTest.php.
Amended 2026-12-03 (REL-58, commit bdf300d): the 10 MB limit can be lowered with `UPLOADS_MAX_MB` (1-10) when a proxy in front allows less; the default is unchanged.
