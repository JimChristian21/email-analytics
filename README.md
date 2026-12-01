# Email App

A personal email sending and analytics application: compose and schedule emails
to contacts and groups, reuse templates with personalisation variables, and track
delivery, opens, clicks, bounces and unsubscribes.

Built with Laravel 13, Inertia v3, Vue 3 + TypeScript, Tailwind v4 and shadcn-vue.
Architecture and coding standards are documented in [CLAUDE.md](CLAUDE.md);
progress is tracked in [DEVELOPMENT_PLAN.md](DEVELOPMENT_PLAN.md).

## Features

- **Dashboard & analytics** — sent, delivered, opens / unique opens, clicks /
  unique clicks, bounces, failures, open rate, CTR, bounce rate, daily chart
  (with table view), recent activity, per-email performance, date filters.
- **Emails** — rich-text or raw-HTML composer, contacts and groups as recipients,
  templates, attachments, drafts, send now, scheduling, history, per-recipient
  status and activity timeline, per-email open/click tracking toggles.
- **Templates** — create, edit, duplicate, delete, sandboxed preview, test send,
  `{{first_name}}`, `{{last_name}}`, `{{email}}`, `{{company}}` variables.
- **Contacts** — CRUD, groups, search and filters, CSV import/export, duplicate
  prevention, email history, unsubscribe and suppression management.
- **Settings** — SMTP or Resend, sender identity, reply-to, tracking defaults,
  sending rate limit, connection test, test email, webhook signing secret.

### How statuses are reported

| Status           | Meaning                                                                       |
| ---------------- | ----------------------------------------------------------------------------- |
| Sent (accepted)  | The SMTP server / Resend API accepted the message. **Not** proof of delivery. |
| Delivered        | Confirmed by a verified Resend webhook. Plain SMTP cannot confirm delivery.   |
| Bounced / Failed | Reported by the provider (webhook) or the send failed after retries.          |
| Suppressed       | Skipped because the contact unsubscribed, bounced or complained.              |

Opens come from a tracking pixel and are estimates — image blocking and privacy
proxies (e.g. Apple Mail Privacy Protection) mean an open is not proof that a
person read the email. Rates use _sent − bounced_ as the denominator.

## Requirements

- Docker (for Laravel Sail), **or** PHP 8.4+, Composer, Node 20+, MySQL 8
- A mail provider: any SMTP server, or a [Resend](https://resend.com) account

## Installation (Laravel Sail)

```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d                 # app, MySQL 8.4, Mailpit
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev

# Public registration is disabled — create your account from the CLI:
./vendor/bin/sail artisan user:create
```

Open http://localhost and log in. Mailpit (catches all local email) runs at
http://localhost:8025.

Optional sample data (contacts, groups, a template, sent emails with activity):

```bash
./vendor/bin/sail artisan db:seed --class=DemoSeeder
```

### Without Sail

Set `DB_HOST=127.0.0.1` and your MySQL credentials in `.env`, then:

```bash
composer install && npm install
php artisan key:generate
php artisan migrate
php artisan user:create
composer dev     # web server + queue worker + scheduler + logs + Vite
```

## Background processes

Sending is queued (database queue) and scheduled emails are dispatched by the
scheduler every minute. Both must be running:

| Process      | Development                                               | Production                                        |
| ------------ | --------------------------------------------------------- | ------------------------------------------------- |
| Queue worker | included in `composer dev` / `sail artisan queue:work`    | `php artisan queue:work` under Supervisor/systemd |
| Scheduler    | included in `composer dev` / `sail artisan schedule:work` | cron: `* * * * * php /path/artisan schedule:run`  |

## Configuration

### Mail provider

Configure in **Settings → Mail**. Until settings are saved, the mailer from
`.env` (`MAIL_*`, Mailpit under Sail) is used.

- **SMTP** — host, port, encryption (STARTTLS or SSL/TLS), username, password.
- **Resend** — an API key (`re_…`). A _sending-only_ key is sufficient.

Credentials and the webhook secret are stored encrypted with `APP_KEY` and are
never sent back to the browser. **Rotating `APP_KEY` makes them unreadable** —
re-enter them after a key rotation.

### Resend webhooks (delivery, bounces, complaints)

1. In Resend → Webhooks, add an endpoint pointing to
   `https://your-domain/webhooks/resend` (shown in Settings → Mail).
2. Subscribe to `email.delivered`, `email.bounced`, `email.complained`,
   `email.failed`.
3. Copy the signing secret (`whsec_…`) into Settings → Mail.

Webhooks are verified (Svix HMAC signature, 5-minute timestamp tolerance) and
deduplicated by event id. Hard bounces and complaints automatically suppress the
contact.

### Open/click tracking and unsubscribe links

Tracking pixels, tracked links and unsubscribe links are absolute URLs built from
`APP_URL`, so **`APP_URL` must be publicly reachable** for tracking to work. In
local development, expose the app with a tunnel (e.g. `sail share`, ngrok or
Cloudflare Tunnel) and set `APP_URL` to the tunnel URL.

Marketing emails include an unsubscribe footer link plus `List-Unsubscribe` and
`List-Unsubscribe-Post` (RFC 8058 one-click) headers.

### Contacts CSV format

Header row required. Recognised columns (case-insensitive, common aliases
accepted): `email` (required), `first_name`, `last_name`, `company`. Up to
10,000 rows / 5 MB. Invalid and duplicate rows are skipped and reported.

## Development

```bash
php artisan test                               # Pest (in-memory SQLite)
vendor/bin/pint                                # PHP code style
vendor/bin/phpstan analyse --memory-limit=1G   # Larastan (level 7)
npm run types:check                            # vue-tsc
npm run check                                  # lint + format check
npm run build                                  # production assets
```

Prefix with `./vendor/bin/sail` when using Sail. Tests use in-memory SQLite so
they run without Docker; keep SQL portable between MySQL and SQLite.

## Security notes

- Single-user app: registration is disabled; all app routes require login.
- Login, imports, test sends, tracking and webhooks are rate limited.
- Email HTML is only previewed in sandboxed iframes (`sandbox` + CSP `sandbox`).
- Template variables are escaped; templates are never executed as code.
- Subjects and sender names reject line breaks (header injection).
- Click redirects only go to URLs stored for that email (no open redirect).
- Attachments are allow-listed by extension and MIME type, size-limited, and
  stored on the private disk.
- CSV export neutralises spreadsheet formula injection.
