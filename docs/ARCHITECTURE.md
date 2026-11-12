# Architecture

## 1. Overview

```
                ┌───────────────────────────── Laravel 13 application ─────────────────────────────┐
 Browser ──────▶│  Livewire pages (UI only)  ─┐                                                      │
 (requesters,   │                             ├─▶  Services (business rules, transactions, audit)  ─┼─▶ MySQL 8
  MIS staff)    │  REST API /api/v1 (Phase 5)─┘        │                                            │
                │                                      ├─▶ Policies / Gates (authorization)          │
 Discord bot ──▶│  (Sanctum token, bot user)           ├─▶ Events → queued Notifications (mail, web,│
 (Node.js,      │                                      │   Discord webhook/bot)                     │
  Phase 5)      │  Scheduler: SLA reminders/escalation (Phase 6)                                     │
                └────────────────────────────────────────────────────────────────────────────────────┘
```

Principles:

- **One backend, one database.** The website and the Discord bot both go through the
  same service layer. The bot never touches the database directly.
- **Thin UI, fat services.** Livewire components validate input and call services in
  `app/Services`. Rules such as "can't remove the last administrator" and "status X
  can only move to Y" live in services and enums, so web, API and CLI share them.
- **Authorization on the server, always.** Route middleware (`can:`) *and* checks inside
  each Livewire action, because every Livewire action is its own HTTP request. Hiding
  a button is never the only control.
- **Everything important is recorded.** `audit_logs` (who/what/when/before/after/IP) for
  administrative and security events. `ticket_status_histories` and `ticket_assignments`
  for the ticket lifecycle.

## 2. Authorization model

| Concept | Where | Notes |
|---|---|---|
| Permission catalogue | `App\Enums\Permission` | 24 abilities, e.g. `tickets.claim`, `users.manage`. Each is registered as a Gate ability. |
| Roles | `roles` table + `App\Enums\RoleSlug` | Requester, MIS Personnel, MIS Supervisor, System Administrator. One role per user. |
| Role → permissions | `permission_role` | Editable at **Admin → Roles & Permissions**. Administrator always keeps `users.manage` and `roles.manage`. |
| Record-level rules | Policies (Phase 2) | e.g. "a requester may view only their own tickets", "internal notes are MIS-only". |
| Ticket visibility | `Ticket::scopeVisibleTo()` | view_all → everything; view_queue → own + assigned + unassigned open; else own only. |

Deactivated users (`is_active = false`) lose every permission, can't log in, and are
signed out mid-session by `EnsureUserIsActive`. Their database sessions are deleted.

## 3. Database design

All tables have surrogate `id` primary keys, foreign keys with explicit delete
behaviour, `created_at`/`updated_at`, and soft deletes where records must survive
for history.

### Accounts & access

| Table | Key columns | Notes |
|---|---|---|
| `users` | role_id → roles, department_id → departments, email (unique), user_type, id_number (unique), is_active, last_login_at, deleted_at | `role_id` / `is_active` are not mass-assignable. Password nullable for future SSO. |
| `roles` | slug (unique), name | |
| `permissions` | name (unique), label, group | Synced from the enum. |
| `permission_role` | (role_id, permission_id) PK | |
| `departments` | code (unique), name (unique), is_active, deleted_at | |
| `user_identities` | user_id, (provider, provider_user_id) unique | For Google/Microsoft SSO later; no `users` schema change needed. |
| `passkeys`, `sessions`, `password_reset_tokens` | | From the Fortify starter kit. |

### Ticket configuration

| Table | Key columns | Notes |
|---|---|---|
| `ticket_priorities` | slug, level (unique), color | Low / Normal / High / Critical |
| `ticket_categories` | slug, parent_id (self), default_priority_id, sort_order, is_active, deleted_at | 10 seeded; admin-managed. |
| `ticket_category_fields` | category_id, key, label, type (text/textarea/number/select), options JSON, is_required | Drives the **dynamic form** per category. |
| `sla_policies` | priority_id, category_id (nullable override), response/resolution/escalation/reminder minutes | Unique (priority, category). |
| `ticket_sequences` | year PK, last_number | Row-locked to generate `MIS-YYYY-NNNN` without duplicates. |

### Tickets

| Table | Key columns | Notes |
|---|---|---|
| `tickets` | ticket_number (unique), requester_id, department_id (snapshot), category_id, priority_id, assigned_to_id, subject, description, location, category_details JSON, status, source, resolution_summary, resolved_by_id, closed_by_id, accepted_at, first_responded_at, resolved_at, closed_at, response_due_at, resolution_due_at, escalated_at, escalation_level, reopened_count, deleted_at | Fully guarded model: changes go through the workflow service. Indexed for queue, "my tickets", reports. |
| `ticket_assignments` | ticket_id, assigned_to_id, assigned_by_id, type (claim/assign/transfer/unassign), assigned_at, ended_at | Full assignment history. |
| `ticket_messages` | ticket_id, user_id, body, source | Visible to the requester. |
| `ticket_internal_notes` | ticket_id, user_id, body | **Separate table** so a forgotten filter can never leak notes. |
| `ticket_attachments` | ticket_id, attachable (morph: ticket/message/note), is_internal, disk, path, original_name, mime_type, size, sha256 | Private disk; served through an authorized route only. |
| `ticket_status_histories` | ticket_id, from_status, to_status, changed_by_id (null = system), remarks, source, created_at | Append-only. |

Status workflow (enforced by `App\Enums\TicketStatus::allowedTransitions()`):

```
NEW → ACCEPTED → IN_PROGRESS ⇄ PENDING_REQUESTER → RESOLVED → CLOSED
                                                    │           │
                                                    └─▶ REOPENED ◀┘ → ACCEPTED / IN_PROGRESS / …
```

### Feedback (configurable — the official form will replace the interim one)

| Table | Notes |
|---|---|
| `feedback_forms` | Versioned. One active at a time. |
| `feedback_questions` | key, label, type (rating/single_choice/multi_choice/text/textarea), options JSON, `maps_to` (promotes an answer to a reporting column). |
| `feedback` | ticket_id, form_id, submitted_by_id, staff_id (snapshot), attempt, resolution_outcome, overall_rating, comments, submitted_at. **Unique (ticket_id, attempt)** blocks double submission at DB level. |
| `feedback_answers` | (feedback_id, question_id) unique, value, numeric_value |

### Platform

| Table | Notes |
|---|---|
| `notifications` | Laravel database notifications (in-app bell). |
| `knowledge_base_articles` | category_id, slug, summary, body, keywords, is_published, view/helpful counters, FULLTEXT(title, summary, keywords). |
| `audit_logs` | user_id, event, auditable (morph), old_values/new_values JSON (secrets redacted), ip, user_agent, source. Append-only. |
| `system_settings` | key/value JSON, cached; admin-editable runtime settings. |
| `discord_accounts` | user_id (unique), discord_user_id (unique snowflake). Never matched on username. |
| `discord_link_codes` | user_id, code_hash (sha256, unique), expires_at, used_at. |
| `discord_ticket_channels` | ticket_id (unique), channel_id, notification_message_id. |

Discord tables are separate from the core ticket tables, so the integration can be
removed or replaced without touching ticketing.

## 4. Folder structure

```
app/
  Actions/Fortify/        registration & password reset (Fortify hooks)
  Concerns/               shared validation rules (profile, password)
  Console/Commands/       helpdesk:create-admin, helpdesk:sync-permissions
  Enums/                  Permission, RoleSlug, TicketStatus, TicketSource, UserType
  Http/Middleware/        EnsureUserIsActive
  Http/Controllers/Api/   (Phase 5) REST API for the Discord bot and future integrations
  Models/                 Eloquent models (one per table)
  Policies/               (Phase 2) TicketPolicy, AttachmentPolicy, FeedbackPolicy
  Rules/                  InstitutionalEmail
  Services/               AuditLogger, UserAdministration, (Phase 2) TicketWorkflow, TicketNumberGenerator, AttachmentStorage
  Notifications/          (Phase 2+) mail/database/Discord notifications
config/helpdesk.php       deployment-level helpdesk settings
database/
  migrations/             2026_11_12_00000x_* helpdesk schema
  seeders/                RolesAndPermissions, TicketCatalog (production-safe), Demo (local only)
resources/views/
  layouts/                app shell (sidebar), auth layouts
  pages/                  Livewire single-file page components (⚡*.blade.php)
    admin/                users, roles, departments  (+ categories, SLA, audit, reports later)
    tickets/              (Phase 2) create, show, my-tickets, queue
    settings/             profile, security, appearance
routes/web.php            web routes (permission middleware per area)
routes/api.php            (Phase 5)
discord-bot/              (Phase 5) separate Node.js project
docs/                     architecture, roadmap
tests/Feature/            per-area feature tests (Auth, Admin, Settings, Tickets…)
```

## 5. Discord integration design (Phase 5, summarised)

- The bot is a separate Node.js process. It authenticates to `/api/v1` with a Sanctum
  token belonging to a dedicated **bot service account**.
- Every request carries the acting Discord user ID. The backend maps it to an
  institutional user through `discord_accounts` and authorizes **that user**. The bot's
  own token is never treated as staff authority.
- Account linking: the user logs into the website → generates a one-time code (hash
  stored, 10-minute expiry, single use, rate-limited) → runs `/link <code>` in Discord →
  the backend binds the Discord user ID (a snowflake, not the username).
- Website → Discord sync: domain events (TicketCreated, StatusChanged, …) dispatch
  queued jobs that post or update Discord messages. A Discord outage never blocks a
  web action.
- Private ticket channels are visible only to the requester and the MIS role. Messages
  in public channels contain no personal data beyond the ticket number and category.

## 6. Security & data privacy

Implemented in Phase 1:

- Fortify auth with throttled login (5/min per email+IP), email verification, optional
  2FA and passkeys, and password confirmation for sensitive settings.
- Production password policy: min 12, mixed case, numbers, symbols, breached-password check.
- Institutional email domain restriction (`HELPDESK_ALLOWED_EMAIL_DOMAINS`).
- Role/permission checks at the route and in every Livewire action. Mass-assignment
  protection on `role_id` / `is_active` and on all ticket workflow columns.
- Deactivation revokes sessions immediately. Lockout guards stop admins from removing
  their own access or the last administrator.
- Audit trail for logins, failed logins (without passwords), password resets,
  registrations, profile changes, user/role/permission/department changes.
- Encrypted sessions, CSRF on every form (Laravel/Livewire default), Blade
  auto-escaping (XSS), Eloquent parameter binding (SQL injection).
- Admins never set or see user passwords. New accounts get a password-setup link.
- Self-service account deletion is disabled: tickets and audit records reference
  accounts. Closure and erasure requests go through MIS.

Planned (tracked in the roadmap):

- Attachments: private disk, MIME sniffing + extension allow-list, size limit,
  randomized storage names, authorized download route, no direct public URLs.
- API: Sanctum tokens, per-token abilities, rate limits, request signing for the bot.
- **Data Privacy Act of 2012 (RA 10173)**: privacy notice and consent at registration,
  retention policy (configurable auto-anonymization of closed tickets after N years),
  data-subject export and erasure tooling (anonymize, not hard-delete, where records
  must be retained), DPO contact in the footer, and breach-response logging.
- Security headers (CSP, HSTS, frame-ancestors) at the web server or middleware.
- Backups: nightly `mysqldump` + storage folder, encrypted, off-site, restore drills.

## 7. Known technical considerations

| Issue | Plan |
|---|---|
| Concurrent claims (two staff claim the same ticket) | `SELECT … FOR UPDATE` on the ticket row inside a transaction; second claim gets a friendly "already claimed" message. |
| Ticket number collisions | `ticket_sequences` row lock per year (not `MAX()+1`). |
| SLA in calendar vs. business hours | Phase 1 seeds calendar-minute targets. Business hours and holiday calendars are a Phase 6 decision for MIS. |
| Email deliverability | Verification and password-setup links need a real SMTP relay (institutional Google/Microsoft or a provider). |
| Discord rate limits / downtime | Queue all outbound Discord calls with retries and backoff; never call Discord synchronously in a web request. |
| Queue worker | `QUEUE_CONNECTION=database` requires a running `php artisan queue:work` (Supervisor or Windows service) in production. |
| Scheduler | `php artisan schedule:run` every minute (cron / Task Scheduler) for SLA jobs. |
| Repository | The project currently sits inside a git repository rooted at the user's home folder. It should have its own repository. |
