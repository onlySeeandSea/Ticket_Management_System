# MIS Helpdesk — Integrated School IT Helpdesk & Ticket Management System

Centralized IT service management for the university MIS office. The website is the
primary platform; a Discord bot (Phase 5) will be a second interface to the **same**
backend and database.

- Architecture, data model and security design: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Development roadmap and checklist: [docs/ROADMAP.md](docs/ROADMAP.md)

## Stack

| Layer | Choice |
|---|---|
| Backend | Laravel 13 (PHP 8.3+) |
| UI | Livewire 4 single-file components, Flux UI (free), Tailwind CSS 4 |
| Auth | Laravel Fortify — email/password, email verification, 2FA, passkeys |
| Database | MySQL 8 (tests also run on MySQL) |
| Queue / cache / sessions | Database drivers (Redis optional later) |
| Discord bot (Phase 5) | Separate Node.js + discord.js process calling the Laravel API |

## Local setup (Windows + Laravel Herd)

```bash
composer install
npm install
cp .env.example .env          # then edit DB_* and HELPDESK_* values
php artisan key:generate

# MySQL databases
mysql -u root -e "CREATE DATABASE mis_helpdesk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
                  CREATE DATABASE mis_helpdesk_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

php artisan migrate --seed       # roles, permissions, categories, priorities, SLA defaults, feedback form
php artisan helpdesk:create-admin  # first System Administrator (password is prompted)

npm run build                    # or: composer run dev  (server + vite + queue + logs)
php artisan serve
```

Optional local sample data (refuses to run in production):

```bash
php artisan db:seed --class=DemoSeeder
```

This adds 7 departments and one account per role, all with password `password`
(override with `DEMO_PASSWORD`): `admin@`, `supervisor@`, `staff1@`, `staff2@`,
`faculty@`, `student@example.edu`.

## Environment variables

Standard Laravel variables apply (`APP_*`, `DB_*`, `MAIL_*`, `SESSION_*`, `QUEUE_CONNECTION`).
Helpdesk-specific:

| Variable | Default | Purpose |
|---|---|---|
| `APP_TIMEZONE` | `Asia/Manila` | Application timezone (PH has no DST, so stored times are unambiguous). |
| `HELPDESK_INSTITUTION_NAME` | `University MIS Office` | Display name. |
| `HELPDESK_ALLOWED_EMAIL_DOMAINS` | *(empty)* | Comma-separated institutional domains, e.g. `university.edu.ph`. Subdomains are accepted. **Empty = no restriction; always set in production.** |
| `HELPDESK_SELF_REGISTRATION` | `true` | Allow requesters to create their own accounts. Set `false` if accounts are provisioned by MIS only. |
| `HELPDESK_TICKET_PREFIX` | `MIS` | Ticket number prefix → `MIS-2026-0001`. |
| `HELPDESK_ATTACHMENT_DISK` | `local` | Private storage disk for ticket attachments. |
| `HELPDESK_ATTACHMENT_MAX_KB` | `10240` | Max upload size per file. |
| `DEMO_PASSWORD` | `password` | Password for `DemoSeeder` accounts (local only). |

`SESSION_ENCRYPT=true` is set by default. In production also set `APP_ENV=production`,
`APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and a real `MAIL_*` transport
(password-setup and verification emails depend on it).

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan helpdesk:create-admin` | Create (or promote) a System Administrator. |
| `php artisan helpdesk:sync-permissions` | Sync permissions after deploying code that adds permissions. Never overwrites admin-customised role permissions. |
| `php artisan test` | Run the test suite (uses the `mis_helpdesk_test` MySQL database). |
| `vendor/bin/pint` | Format PHP code. |

## Tests

```bash
php artisan test
```

The suite runs against MySQL (`mis_helpdesk_test`, configured in `phpunit.xml`) because
ticket numbering and claiming rely on MySQL row locking and JSON/full-text features.
