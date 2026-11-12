# Development roadmap & checklist

Legend: `[x]` implemented **and** covered by tests or verified, `[~]` partially done
(schema or groundwork only), `[ ]` not started.

## Phase 1 — Foundation ✅ (2026-11-12)

- [x] Inspect project (empty folder → new Laravel 13 + Livewire 4 project, MySQL 8)
- [x] Architecture and conventions documented ([ARCHITECTURE.md](ARCHITECTURE.md))
- [x] Authentication: login, registration, email verification, password reset, 2FA, passkeys (Fortify starter kit)
- [x] Institutional email-domain restriction; optional self-registration switch
- [x] Registration and profile collect account type, department, ID number, phone
- [x] Deactivated accounts blocked at login and signed out mid-session
- [x] Roles (4) and permissions (24), Gate abilities, editable role-permission matrix
- [x] Admin: user list (search, role/department/status filters, pagination)
- [x] Admin: create user (password-setup link emailed), edit user, change role, activate/deactivate
- [x] Lockout safeguards (no self-demotion/deactivation, last active admin protected)
- [x] Admin: departments (create, edit, activate/deactivate, search)
- [x] Audit logging service + auth events + all Phase 1 admin actions
- [x] Full database schema and migrations for all phases (rollback verified)
- [x] Eloquent models and relationships for all tables
- [x] Seeders: roles/permissions, 4 priorities, 10 categories with dynamic fields, SLA defaults, interim feedback form
- [x] `helpdesk:create-admin`, `helpdesk:sync-permissions` commands
- [x] Role-aware sidebar navigation and dashboard (real data only)
- [x] Tests: 78 passing (auth, registration, profile, admin access, user mgmt, roles, departments, audit)

## Phase 2 — Core ticketing

- [~] Schema: tickets, messages, internal notes, attachments, assignments, status history, sequences
- [ ] `TicketNumberGenerator` (row-locked per-year sequence → `MIS-2026-0001`)
- [ ] `TicketWorkflow` service: create, claim, assign/transfer, change status, resolve, close, reopen (transactions, history, audit)
- [ ] `TicketPolicy` (view, reply, claim, assign, notes, resolve, close, reopen)
- [ ] Requester: create ticket with dynamic category fields + attachments
- [ ] Requester: My Tickets (filters, pagination), ticket detail with conversation
- [ ] MIS: Ticket Queue (unassigned), My Assigned, All Tickets (permission-based)
- [ ] Messages, internal notes, secure attachment upload/download
- [ ] SLA due dates computed at creation and on priority change
- [ ] In-app + email notifications for status changes and replies
- [ ] Admin: categories (incl. dynamic fields) and priorities management
- [ ] Dashboard ticket metrics from real data
- [ ] Tests: workflow transitions, concurrent claim, visibility, internal-note isolation, attachments

## Phase 3 — Feedback

- [~] Schema: configurable forms, questions, responses, answers
- [ ] Replace the interim form with the **official institutional form** (waiting for your sample)
- [ ] Feedback request on RESOLVED (web + email; Discord in Phase 5)
- [ ] Feedback form page (owner-only, one submission per resolution cycle)
- [ ] "Partially / not resolved" → reopen or request further assistance
- [ ] Admin feedback review + feedback form builder

## Phase 4 — MIS administration

- [ ] Admin dashboard indicators (totals by status, avg response/resolution, avg rating)
- [ ] Staff workload monitor
- [ ] SLA settings page
- [ ] Audit log viewer (filters, export)
- [ ] Reports with filters (date, department, category, priority, status, staff) + CSV/PDF export
- [ ] System settings page
- [ ] Data-privacy tools: retention policy, anonymization, data-subject export

## Phase 5 — Discord bot

- [~] Schema: discord_accounts, discord_link_codes, discord_ticket_channels
- [ ] Versioned REST API (`/api/v1`) with Sanctum + bot service account
- [ ] Account linking (one-time code)
- [ ] `/ticket create` modal → central backend
- [ ] MIS channel notifications; private ticket channels
- [ ] Claim / status / resolve / close buttons (backend-authorized per Discord user)
- [ ] Web ⇄ Discord sync via queued jobs; feedback notification

## Phase 6 — Automation

- [ ] Auto-routing rules (category → team/staff)
- [ ] Unclaimed-ticket reminders, SLA breach escalation (scheduler)
- [ ] Feedback reminders
- [ ] Knowledge base (admin CRUD, public search) + suggestions on the create-ticket form

## Phase 7 — Testing & deployment

- [ ] Security review (headers, upload hardening, rate limits, dependency audit)
- [ ] Backup and restore procedure
- [ ] Deployment guide (web server, queue worker, scheduler, mail, HTTPS)
- [ ] Load test on the queue and reports

## Decisions log

| Date | Decision | Reason |
|---|---|---|
| 2026-11-12 | Laravel 13 + Livewire 4 + Flux, MySQL 8 | Matches existing Laravel experience. Server-side rendering keeps authorization on the server. MySQL locking for ticket numbers and claims. |
| 2026-11-12 | Email/password auth limited to institutional domains; SSO-ready schema | No dependency on IT provisioning OAuth apps for the first release. |
| 2026-11-12 | Single role per user + editable permission matrix | Simple mental model for MIS, still configurable. |
| 2026-11-12 | Internal notes in a separate table | Removes a whole class of accidental-disclosure bugs. |
| 2026-11-12 | Self-service account deletion removed (was in starter kit) | Tickets and audit logs must keep referential integrity. Closures and erasure go through MIS. |
| 2026-11-12 | Storage timezone `Asia/Manila` | Single-timezone institution with no DST. Reports read naturally. |
| 2026-11-12 | Tests run on MySQL, not SQLite | Behaviour parity for locking, JSON and full-text. |
