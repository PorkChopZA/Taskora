# Set up the Taskora project brain (.brain)

Taskora keeps a `.brain/` folder at the root of the repository. It records three things over the life of the project: decisions made during development, release notes for each change, and knowledge notes for later reference. Once it exists, follow the rules in this document for every commit and every decision.

## Purpose

| Folder | What goes in it | When to write it |
|---|---|---|
| `.brain/decisions/` | Architecture Decision Records (ADRs): a decision, the options considered, and why it was made | When a decision is made or proposed for approval |
| `.brain/release-notes/` | Release note drafts describing what a commit changed | After every commit |
| `.brain/knowledge/` | Knowledge notes (KN): findings, gotchas, and verified behaviour worth keeping | When something worth remembering is learned |

## Step 1: Create the structure

1. Confirm you are at the repository root (the folder that contains `.git`). If it is not a git repository, stop and ask the person where the project root is.
2. Create `.brain/decisions/`, `.brain/release-notes/` and `.brain/knowledge/`.
3. Create `.brain/README.md` using the README template at the end of this document.
4. Add an empty `.gitkeep` to each folder so git keeps the structure before the first entry. A `.gitkeep` is not an entry.
5. Do not create placeholder entries. Create each entry when there is something to record.

## Step 2: Naming

- File names: `ADR-<n>-<slug>.md`, `REL-<n>-<slug>.md`, `KN-<n>-<slug>.md`.
- `<n>` is the next number in that folder. Check the existing files first (for example with `ls`), take the highest number, and add 1. Never reuse or renumber an entry.
- `<slug>` is 3 to 6 lowercase words joined by single hyphens, describing the subject: `task-assignment-notifications`.
- Use single hyphens only. Write `KN-1-queue-worker-needs-restart`, not `KN-1--queue-worker-needs-restart`.

## Step 3: Timestamps, authors and privacy

- Timestamps use the form `YYYY-MM-DD HH:MM <IANA timezone>`, for example `2026-11-03 13:42 Africa/Johannesburg`. Taskora's default is `Africa/Johannesburg`; use the person's own timezone if it differs. Get the current time from the system clock, not from memory.
- Author is the name of the person the work is for. Add `(recorded with Claude Code)` when you wrote the entry. Do not write email addresses into entries.

## Step 4: Decisions (ADRs)

Write an ADR when a choice shapes how the project is built: a library or technology, an authentication method, a data model, a security control, a rate-limiting approach, a deployment method, or a deliberate trade-off. Do not write one for routine implementation.

Workflow:

1. Before implementing, write the ADR with `Status: Draft`. Include the context, at least two options with their advantages and disadvantages, and the decision proposed.
2. Wait for the person to approve it. Only after they approve should you change the status to `Accepted`, and then record who approved it and when. Never mark a decision as approved yourself.
3. After implementation, record the PR, the merge commit and the test files under "Approval and evidence".
4. Never rewrite the decision in an accepted ADR. Write a new ADR with `Supersedes: ADR-<n>`, and change the old ADR's status to `Superseded by ADR-<m>`.

Template:

```
# ADR: <short decision title>

- Created: <YYYY-MM-DD HH:MM Timezone>
- Author: <name> (recorded with Claude Code)
- Status: Draft | Accepted | Superseded by ADR-<m>
- Supersedes: None | ADR-<n>

## Context
The problem, the constraints, and the project rules that apply. Cite the rule's source (for example, CLAUDE.md, AGENTS.md or a file in `docs/`, and its section name).

## Options considered
1. <option>: advantages and disadvantages.
2. <option>: advantages and disadvantages.

## Decision
The chosen option, and the specific rules that follow from it as a list.

## Consequences
What becomes easier, what becomes harder, and what trade-offs are accepted.

## Approval and evidence
Approved by <name> on <YYYY-MM-DD> (<where>), or "Approval: pending".
Implemented in <PR or merge commit>. Tests: <paths>.
```

## Step 5: Release notes (REL)

After every commit, write a release note in `.brain/release-notes/` describing what that commit changed. Do this for every commit, including internal ones. If the commit has no user-visible change, say so in the "User-visible change" section and keep the other sections short.

Exception: a commit that changes only files inside `.brain/` (for example, adding release notes, recording a commit hash in an ADR, or correcting a timestamp) does not get a release note of its own. Without this exception, every release-note commit would need another release note.

Choose the release type from the change:

- **Major:** breaking change or a significant new capability.
- **Minor:** new feature that keeps existing behaviour working.
- **Patch:** fix or small change.

If you are not sure, pick the most likely type and say why in one line.

Template:

```
# Release note draft: <title in plain words>

- Created: <YYYY-MM-DD HH:MM Timezone>
- Version/build: <version, or "unversioned">
- Release type: Major | Minor | Patch
- Related PR/issue: <link, or empty>
- Commit: <hash> (branch <name>)

## User-visible change
What the user sees or does differently, in plain language. "No user-visible change" if there is none.

## Security/compatibility impact
- Permissions:
- Migrations:
- Configuration (build or deploy steps):
- Browser storage:
- API clients or integrations:

## Validation
Where it was committed or merged, which tests were run and their result, and who approved or deployed it. Write "unknown" for anything you do not know.

## Customer release note (draft)
A short heading and one or two paragraphs for customers. No internal names or jargon. Mark it as a draft until a person submits it, then change the heading to "(submitted)".
```

A release note records only what happened. Do not claim that something was approved, tested, merged or deployed unless it was.

## Step 6: Knowledge notes (KN)

Write a KN note as soon as you learn something that will matter later: the cause of a bug, framework behaviour that is not obvious, a workaround, a measured limit, or an environment quirk. Write it at the time you learn it, not at the end of the session. Keep one finding to one note.

Validation status:

- **Tested:** you reproduced it. Name the test or command in References.
- **Observed:** seen in logs or output, not reproduced.
- **Unverified:** taken from documentation or memory. Say so.

Template:

```
# Knowledge: <the finding, stated as a fact>

- Date/time: <YYYY-MM-DD HH:MM Timezone>
- Author: <name> (recorded with Claude Code)
- Validation status: Tested | Observed | Unverified

## Context
The versions, setup and task that led to the finding.

## Finding
What is true, with the evidence.

## Resolution or guidance
What to do about it.

## Applicability and limitations
Where this applies and where it does not.

## References
Files, line numbers, docs, PRs or tests. Use paths relative to the repository.
```

## Rules for every entry

- Write short, plain sentences. Back any non-obvious statement with evidence.
- Use repository-relative paths and identifiers. Never use absolute machine paths.
- Never include secrets, tokens, passwords, personal email addresses or customer data.
- Cross-reference related entries by ID, for example "see KN-1" or "supersedes ADR-2".
- Never delete an entry. Correct it by adding a new entry that supersedes it, or by updating the status line where the template allows.
- Never invent approvals, test results or commit hashes. Write "unknown" or leave the field empty and say so.

## README template for .brain/README.md

```
# Taskora project brain

This folder records Taskora's decisions, release notes and knowledge. The full rules are in `docs/brain-setup.md`.

- decisions/: ADRs. Format: ADR-<n>-<slug>.md. Status: Draft, Accepted, or Superseded.
- release-notes/: one note per commit. Format: REL-<n>-<slug>.md.
- knowledge/: findings and gotchas. Format: KN-<n>-<slug>.md. Validation: Tested, Observed, or Unverified.

Numbers only increase. Entries are not deleted; they are superseded.

Timestamps use `YYYY-MM-DD HH:MM Africa/Johannesburg` unless the author is in another timezone.
```

## Done when

- The three folders and `.brain/README.md` exist at the repository root.
- Every ADR has a status and, if accepted, a named approver.
- Every commit made since setup has a matching REL note.
- Every KN note has a validation status and a References section.
- Nothing in `.brain/` contains secrets, personal email addresses or invented facts.
