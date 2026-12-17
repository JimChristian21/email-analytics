# Email App — Engineering Guide

Personal-use email sending and analytics application. Single user, no tenancy,
no roles. Simplicity, security and working software beat cleverness.

## Stack

Laravel 13 · PHP 8.4+ · Inertia v3 · Vue 3 (`<script setup>`, TypeScript strict) ·
Tailwind v4 · shadcn-vue (reka-ui) · MySQL 8 (Sail) · database queue · scheduler ·
Pest 5 · Pint · Larastan (level 7) · Wayfinder (typed routes) · Tiptap (editor) ·
Unovis (charts) · Resend PHP SDK.

## Architecture

Standard Laravel MVC with a thin service layer.

```
app/
  Actions/          One business operation per class, single public handle()
                    (DispatchEmail, SaveEmail, ImportContacts, ProcessResendWebhook, ...)
  Console/Commands/ user:create, emails:dispatch-scheduled
  Enums/            All statuses and fixed option sets (string-backed)
  Events/ Listeners/ Decoupled side effects (bounce/complaint -> suppress contact)
  Http/Controllers/ Thin: validate (Form Request) -> call action/service -> respond
  Http/Requests/    All validation lives here
  Jobs/             SendRecipientEmail (one job per recipient, idempotent)
  Mail/             RecipientMessage mailable
  Models/           Eloquent models, relationships, scopes, small state helpers
  Services/         Reusable logic: TemplateRenderer, TrackingInjector,
                    RecipientMessageBuilder, MailerFactory, AnalyticsService, ...
resources/js/
  pages/            Inertia pages (one folder per section)
  components/       App components; components/ui = shadcn-vue (generated, don't edit by hand)
  composables/      Reusable stateful logic (useFilters, useConfirm, ...)
  lib/              Pure helpers (formatting, navigation)
  types/            Shared TypeScript types mirroring backend payloads
```

### Key rules

- **Controllers are thin.** No business logic, no query building beyond simple
  scopes/pagination. Validation always via Form Requests.
- **Actions** for multi-step operations that change state; **Services** for
  reusable, mostly stateless logic. Don't create an interface until there is a
  second implementation (YAGNI). No repositories — Eloquent + scopes suffice.
- **Enums** for every status. Never compare raw status strings.
- **Transactions** around multi-table writes. Dispatch jobs `afterCommit`.
- **No N+1.** Eager-load relations and use `withCount`. Paginate every list.

### Email pipeline

1. Compose → `SaveEmail` stores subject/body, selected contacts/groups, attachments.
2. Send now / scheduled (`emails:dispatch-scheduled`, every minute) → `DispatchEmail`
   locks the email, resolves recipients (deduplicated, suppressed/unsubscribed
   contacts recorded as `suppressed`), creates `email_recipients` with opaque
   tokens and queues one `SendRecipientEmail` job each.
3. `SendRecipientEmail` atomically claims the recipient (`pending → sending`).
   A retry that finds the recipient past `pending` never resends. A recipient
   found in `sending` at job start means a previous attempt crashed mid-send;
   it is marked failed (at-most-once delivery — never duplicates).
4. `RecipientMessageBuilder` renders variables, adds the unsubscribe footer
   (marketing), stores the rendered copy (`rendered_html`, without tracking),
   then `TrackingInjector` adds the pixel and rewrites links for sending.
   Attachments are never attached: the sent copy lists them as tracked
   download links (`tracking.download`, recorded as a click with
   `email_attachment_id`); the stored copy only names them.
   Uploaded **Documents** (PDF library) have a public link `f/{token}`
   (`documents.view`, opens inline). Pasted into a body, it is rewritten like
   any link; `TrackingInjector` tags the `email_links` row with `document_id`,
   so its clicks count as document views. Each document also has a **share
   link** `s/{share_token}` (`documents.share`) for use outside emails: it
   counts anonymous opens (`document_share_opens`, via `ShareOpenRecorder`:
   bots/link previews, HEAD, resumed ranges and same-browser reloads within
   30 min are not counted). A share link pasted into an email is stored as
   the plain link, so a recipient's view is never also a share open.
   "Send me a copy" (`emails.copy_to`, always the signed-in user) queues one
   `SendEmailCopy` at dispatch: untracked, not a recipient, no analytics.
   **Shared emails** (`delivery_mode = shared`): one message To/CC/BCC sent by
   `SendSharedEmail` (`SharedMessage` mailable); roles live on the selection
   pivots and `email_recipients.role`. Tracked in total only: one email-level
   `tracking_token` (`tracking.shared.open`/`tracking.shared.click`) records
   `shared_email_events`, never per-recipient counters. No attachments, max 50
   addresses, unsubscribe by reply. All recipients share one
   `provider_message_id`; `ProcessResendWebhook` handles that.
   **Link domains** (`LINK_DOMAINS`): emails from a configured sender domain
   have every URL in the _sent_ copy rewritten from APP_URL to that brand's
   host by `LinkDomains` (in `RecipientMessageBuilder` and `TestEmailSender`);
   build URLs with `route()`/APP_URL as usual. `RestrictLinkDomains` keeps
   link hosts to public token routes only.
5. Status semantics: `sent` = accepted by SMTP/API. `delivered`/`bounced` only
   from verified provider webhooks (Resend). Opens are _not_ proof of reading.

### Conventions learned the hard way

- `EmailRecipient` has an `email` **column** (address); its parent Email is the
  `message()` relationship. Never add an `email()` relation to it.
- Pivot tables follow Laravel naming: `contact_email`, `contact_group_email`,
  `contact_contact_group`.
- Mailables must not declare properties that exist on `Mailable` (`$html`,
  `$subject`, `$to`, …) — PHP fatals at runtime. `RecipientMessage` uses `$body`.
- Compose input reaches `SaveEmail` as the `EmailData` DTO (built by
  `EmailRequest::toData()`), never as a loose array.
- Multipart updates (attachments) are sent as POST with `_method=put`.
- Only `mail_settings` controls the sending mailer (`MailerFactory`); if no row
  exists the `.env` mailer is used. The sender is per email: `Email::sender()`
  (`HasSender`, also on templates) overrides the settings From; null = default.
- Tests disable Vite (`withoutVite()` in `TestCase`) and use in-memory SQLite.
- Demo data: `php artisan db:seed --class=DemoSeeder` (development only).

### Security rules (non-negotiable)

- Templates are **never** compiled with Blade. Only whitelisted `{{variable}}`
  placeholders are replaced; values are HTML-escaped in bodies and stripped of
  CR/LF in subjects.
- Authored email HTML is only displayed inside a sandboxed iframe
  (`sandbox` attribute + `Content-Security-Policy: sandbox` on raw HTML routes).
  Never `v-html` user content.
- Credentials use `encrypted` casts and are never serialized to the frontend
  (models mark them `#[Hidden]`; secrets surface only as `*_set` booleans).
- Tracking tokens are 64-char random strings; click redirects only go to URLs
  stored in `email_links` (no open redirects).
- Webhooks are verified (Svix HMAC + timestamp tolerance) and deduplicated via
  the unique `(provider, provider_event_id)` index.
- Unsubscribe GET shows a confirmation page; only POST unsubscribes
  (link scanners prefetch GETs). One-click `List-Unsubscribe-Post` supported.
- Attachments: extension/MIME allowlist + size limits, stored on the private disk.
  Download links serve only files of the recipient token's own email.
- Documents: PDF only (extension + MIME), private disk, served only by their
  40-char random token with an explicit `application/pdf` type and `nosniff`.
- CSV export neutralises formula injection.

## Coding standards

### PHP

- PSR-4/PSR-12 via Pint (`laravel` preset). Typed params/returns everywhere.
- Constructor injection; `final`-style small classes; meaningful names.
- Model attributes via `#[Fillable]`/`#[Hidden]`; casts in `casts()`.
- PHPDoc generics for relationships and collections so Larastan level 7 passes.
- Do not add `@phpstan-ignore` or baselines — fix the type.

### Vue / TypeScript

- `<script setup lang="ts">`, typed `defineProps`/`defineEmits`, no `any`.
- Routes via Wayfinder (`@/routes`, `@/actions`) — never hard-code URLs
  (exception: the `/settings` redirect used for nav highlighting).
- Shared payload types live in `resources/js/types`.
- Every data view handles loading, empty, error and success states.
- Accessibility: labelled inputs, `sr-only` headings, keyboard-reachable actions.

### Tests

- Pest, feature-first. `Mail::fake()` / `Queue::fake()` for sending.
- Cover: contacts, template rendering, sending, scheduling, tracking,
  analytics, duplicate-send prevention, unsubscribe, webhooks.
- Tests run on in-memory SQLite; keep SQL portable (no MySQL-only functions).

## Commands

```bash
composer dev            # server + queue + vite (non-Sail)
./vendor/bin/sail up -d # Sail (MySQL + Mailpit)
php artisan test        # Pest
vendor/bin/pint         # format PHP
vendor/bin/phpstan analyse --memory-limit=1G
npm run types:check     # vue-tsc
npm run check           # lint + format check (vite-plus)
```

Definition of done for any change: Pint clean, Larastan clean, `vue-tsc` clean,
`npm run check` clean, all tests green, DEVELOPMENT_PLAN.md updated.
