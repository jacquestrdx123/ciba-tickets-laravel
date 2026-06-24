---
name: ciba-tickets
description: >
  Query and categorize CIBA support tickets. Use when the user asks about
  tickets, ticket numbers, client issues, support queue, ticket comments,
  descriptions, GitHub branches, categorizing or classifying tickets, or
  any casual request like "show me ticket 12345", "what did the client say
  on ticket X", "list tickets", or "categorize uncategorized tickets".
---

# CIBA Tickets Skill

## Configuration

Credentials are stored in `config.env` in this skill directory:

```
APP_URL=https://ciba-tickets-laravel-x8h3axbp.on-forge.com
API_TOKEN=<token>
```

**Always read `config.env`** (at the same path as this SKILL.md) to get the
current `APP_URL` and `API_TOKEN` before making any API call.

---

## How to make API calls

The sandbox cannot reach external URLs directly. Use the SSH MCP tool to run
`curl` on the app server:

```
tool: mcp__ssh-102_219_40_228__exec
command: curl -s \
  -H "Authorization: Bearer <API_TOKEN>" \
  -H "Accept: application/json" \
  "<APP_URL>/api/..."
```

For PATCH/POST with a JSON body add:
```
-X PATCH \
-H "Content-Type: application/json" \
-d '{"key": "value"}'
```

---

## API Endpoints

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/api/tickets` | List all tickets (no comments) |
| GET | `/api/tickets?uncategorized=1` | List tickets without a category (includes `description`) |
| GET | `/api/tickets/{vendor_id}` | Full ticket with comments and GitHub branches |
| POST | `/api/tickets/sync` | Queue a vendor sync (returns `{"queued":true}`) |
| GET | `/api/tickets/sync/status` | Poll sync status (`completed` / `running` / `failed`) |
| GET | `/api/ticket-categories` | List all valid categories |
| PATCH | `/api/tickets/{vendor_id}/category` | Assign category `{"category_id": N}` |

### Key ticket fields

| Field | Notes |
|-------|-------|
| `vendor_id` | ID used in all API calls |
| `ticket_number` | Human-readable (e.g. `ITSM-202606-0001`) |
| `subject` | One-line title |
| `description` | Full description text |
| `client_name` | Who raised the ticket |
| `status` | Current status string |
| `last_comment_at` | Timestamp of most recent activity |
| `github_branches` | `[{name, is_default, sha}]` |
| `comments[].author_name` | Comment author |
| `comments[].body` | Comment text |
| `comments[].commented_at` | Comment timestamp |

---

## Categorization Workflow

Use this whenever the user asks to categorize, classify, or label tickets.

### Step 1 — Get valid categories

```
GET /api/ticket-categories
```

**Always use the live category list. Never invent category IDs.**

### Step 2 — Get uncategorized tickets

```
GET /api/tickets?uncategorized=1
```

This returns tickets with `category_id = null`, including their `description`.

### Step 3 — Classify each ticket

For each ticket, pick the single best-matching category using `subject` and
`description`. If those are ambiguous, fetch the full ticket (with comments)
via `GET /api/tickets/{vendor_id}` and read the comment thread.

**Category selection guide:**

| Category | Signals |
|----------|---------|
| Bug / broken functionality | Errors, crashes, wrong behaviour, something stopped working |
| Feature / enhancement request | New capability, UI change, "can we add", spec docs |
| Data / reporting | Exports, reports, incorrect figures, missing fields, lists |
| Document / file management | Uploads, downloads, templates, PDFs, letters, certificates |
| CPD | CPD hours, verifiable/non-verifiable entries, CPD balance, certificates |
| Tax / licence | Tax practitioner licence, SARS, TP renewals, tax license process |
| Membership / member profile | Member details, standing, profile updates, status, reinstatement |
| ECMS / applications | Application workflow, ECMS forms, application status, CCFM/CCFO |
| Payments / billing | Invoices, payments, balances, refunds, credit allocation |
| Email / notifications | Emails not sent/received, Brevo, mailer templates, notification links |

### Step 4 — Assign category

```
PATCH /api/tickets/{vendor_id}/category
Body: {"category_id": <id>}
```

- `200` → assigned successfully
- `409` → already categorized — **skip, do not retry**
- Process tickets in batches; summarize results when done

### Step 5 — Report results

Tell the user: how many processed, how many assigned, how many skipped (409),
and any failures. List any tickets you were uncertain about.

---

## Displaying tickets

When showing a ticket to the user:
1. Lead with **ticket number**, **subject**, **status**, **client**
2. Show description summary
3. Quote key comment excerpts with author and date
4. Note any linked GitHub branches
5. Flag tickets with no comments or old `last_comment_at`

---

## Error handling

| Error | Action |
|-------|--------|
| 401 | Check `API_TOKEN` in `config.env` |
| 404 | Ticket may not be synced — try `POST /api/tickets/sync` first |
| 409 on category assign | Already categorized — skip |
| Empty ticket list | Run sync first |
