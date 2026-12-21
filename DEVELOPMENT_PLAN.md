# Development Plan

Status legend: `[x]` done · `[ ]` pending

## Phase 1 — Setup, authentication, database, layout ✅

- [x] Scaffold Laravel 13 + Vue starter kit (Inertia v3, TS, Tailwind v4, shadcn-vue) with Pest
- [x] Sail with MySQL 8.4 + Mailpit; Resend PHP SDK
- [x] Authentication reduced to login / logout / password reset / password confirm
- [x] Removed registration, email verification, 2FA, passkeys (code, migrations, UI, tests)
- [x] `user:create` Artisan command (replaces registration)
- [x] Migrations: mail_settings, contacts, contact_groups, contact_contact_group, email_templates, emails,
      contact_email, contact_group_email, email_attachments, email_recipients, email_links, email_events
- [x] Enums for every status/option set
- [x] Models with relationships, casts, scopes; factories
- [x] Sidebar layout (collapsible, light/dark), removed starter marketing page
- [x] CLAUDE.md, DEVELOPMENT_PLAN.md

## Phase 2 — Contacts, templates, mail settings ✅

- [x] Contacts CRUD, search, status/group filters, pagination
- [x] Contact groups CRUD
- [x] CSV import (aliases, dedupe, validation report, optional update, group assignment)
- [x] CSV export (respects filters, formula-injection safe)
- [x] Contact history, unsubscribe/suppression management, bulk actions
- [x] Templates CRUD, duplicate, Tiptap editor + HTML mode, variable picker
- [x] Sandboxed preview (sample data), test send
- [x] TemplateRenderer (whitelisted variables, escaping, header-injection safe)
- [x] Mail settings (SMTP/Resend, encrypted credentials, test connection, test email)
- [x] Tests

## Phase 3 — Composition, sending, scheduling, history ✅

- [x] Compose with recipients (contacts + groups), template prefill, attachments
- [x] Drafts, send now, schedule, cancel schedule
- [x] DispatchEmail action (row lock, dedupe, suppression) + SendRecipientEmail job (atomic claim, rate limited)
- [x] emails:dispatch-scheduled command (every minute, also runs under `composer dev`)
- [x] Sent history, email detail, recipient status, stored rendered content
- [x] Tests (Mail fake, scheduling, duplicate prevention, crash/retry handling)

## Phase 4 — Tracking, analytics, dashboard ✅

- [x] Open pixel, click redirect (stored URLs only), unsubscribe (confirm page + RFC 8058 one-click)
- [x] Resend webhooks (Svix verification, replay window, dedupe; delivered/bounced/complained/failed)
- [x] Bounce/complaint → suppression via events/listener
- [x] AnalyticsService (totals, uniques, rates, daily series, per-email report, recent activity)
- [x] Dashboard + Analytics pages with chart (validated palette, table view) and date filters
- [x] Recipient activity timeline
- [x] Tests

## Phase 5 — Hardening and documentation ✅

- [x] Security review: no v-html/raw Blade, no Blade compilation of user content, static raw SQL only,
      secrets hidden, CSRF exemptions limited to unsubscribe/webhooks, security headers middleware
- [x] Rate limits: login, imports, test sends, tracking, webhooks, sending
- [x] Query review: eager loading, `withCount` engagement scope, paginated lists, indexes
- [x] Quality gate: Pest, Pint, Larastan level 7, vue-tsc, lint, production build
- [x] HTTP smoke test of every page against seeded data (DemoSeeder) and an end-to-end send
- [x] README (install, configure, develop, deploy notes)

## Fixes

- 2026-12-01 — Contacts index crashed in the browser (`props.groups.map is not a function`):
  the group filter options were sent as a resource collection (`{ data: [...] }`) instead of a
  plain list. Now uses the same `groupOptions()` array as create/edit; regression test added.
  Lesson: HTTP smoke tests don't catch prop-shape mismatches — non-paginated lists must be
  plain arrays, and new pages should be opened in a real browser.
- 2026-12-09 — Every confirmation dialog resolved as "cancelled" (Send now did nothing):
  reka's `AlertDialogAction` closes the dialog before its click handler runs, so
  `update:open` → `settle(false)` won the race. The confirm button is now a plain `Button`.
  Found by driving Compose → Send now in headless Chrome; sends had only been tested via tinker.
- 2026-12-15 — Contact edit page was blank (`contact.groups.map is not a function`) and the contact
  page showed groups wrongly: `ContactResource` nested `ContactGroupResource::collection()`, which pages
  rendered with `->resolve()` received as `{ data: [...] }`. Groups are now resolved to a plain list;
  regression test added. Found by opening the edit page in a real browser.

## Changes

- 2026-12-15 — Attachments are sent as tracked download links instead of attached files.
  The email gets an "Attachments" list linking to `t/d/{token}/{attachment}`, which serves the
  file from the private disk (only files of that recipient's email) and records a `clicked`
  event with `email_attachment_id`, so downloads count towards clicks and click rate. Links are
  always included; recording follows the email's "Track clicks" setting. The stored copy only
  names the files. The recipient timeline shows these events as "Downloaded".
- 2026-12-15 — Contact import can create a new group ("+ Create a new group…") and add every imported
  contact to it. The group is created inside the import transaction, so a rejected file leaves no
  empty group; names must be unique and can't be combined with an existing group.
- 2026-12-15 — Contact import reads a `groups` column (aliases: group, group_name, list, …): one or more
  names separated by `;` (the export's format, so export → edit → re-import works). Names match
  existing groups case-insensitively; missing groups are created in the import transaction.
  Membership is only added, never removed, and combines with the group chosen in the dialog.
- 2026-12-16 — Email page shows downloads per attachment ("3 downloads · 2 recipients", from
  `AnalyticsService::attachmentDownloads`) when the email was sent with click tracking on. The
  recipients table splits "Clicks" into "Link clicks" and "Downloads" (`clicks_count` still
  includes downloads, so overall click metrics are unchanged).
- 2026-12-16 — Documents library (sidebar → Documents): upload a PDF once (≤ 25 MB), copy its link
  (or an HTML `<a>` for the HTML editor) into any template or email. The public link `f/{token}`
  opens the PDF inline. In sent emails the link becomes a tracked click tagged with the document,
  so views appear per document (Documents page: emails, views, recipients), on the email page
  ("Linked documents"), and on the recipient timeline ("Viewed document"). The recipients table's
  "Downloads" column became "Files opened" (attachment downloads + document views). Renaming keeps
  the link; deleting removes the file (sent links then 404) but keeps the click history.
- 2026-12-16 — Production moved to `https://app.ydnpowerfiles.com` (APP_URL, templates, Resend webhook).
  The on-forge domain stays as an alias so links in emails already sent keep working.
- 2026-12-16 — Document share links (`s/{token}`) for sharing outside email (WhatsApp, website):
  every open is counted anonymously (Documents page: "Share opens" + last open). Link-preview bots,
  crawlers, HEAD/resumed range requests and same-browser reloads within 30 minutes are not counted.
- 2026-12-16 — Per-email sender: optional "From name" / "From email" on emails and templates
  (empty = Mail settings sender). Choosing a template fills in its sender; the template's
  "Send test" uses it; the email page shows who it was sent from. A custom sender gets replies
  at its own address (the settings reply-to only applies to the default sender). The domain must
  be verified with the provider (Resend), otherwise those sends fail.
- 2026-12-17 — "Send me a copy" (compose → Options): one copy of the campaign to the signed-in
  user when it is dispatched (also for scheduled emails), from the same sender and with the same subject.
  Variables stay visible, attachments are named only, nothing is tracked and the copy is not a
  recipient, so analytics are unaffected.
- 2026-12-17 — Shared emails ("Recipients see each other", compose → Recipients): one message
  addressed To/CC/BCC (`delivery_mode = shared`, roles on the `contact_email`/`contact_group_email`
  pivots and on `email_recipients.role`). `DispatchEmail` resolves recipients per role (a contact in
  several fields keeps To > CC > BCC) and queues one `SendSharedEmail`, which claims all pending
  recipients and sends at most once. Variables render empty,
  no attachments (link a Document), at most 50 addresses (Resend's per-email cap). Marketing shared
  emails ask for unsubscribe by reply (`List-Unsubscribe: mailto:`). Webhooks update every recipient
  of the message, narrowed to the addresses the event names; a bounce/complaint that can't be pinned
  to one address is recorded but changes no status and suppresses no one. Intended for the small
  YDN groups; individual tracked emails stay the default.
- 2026-12-17 — Shared email tracking: a shared email's one copy carries an email-level token
  (`emails.tracking_token`) for its pixel (`t/so/{token}`) and links (`t/sc/{token}/{link}`, only to
  the email's stored `email_links`). Opens and clicks go to `shared_email_events`, totals only (no
  one can be told apart), shown on the email page with clicks per link. Per-recipient counters and
  the dashboard/analytics totals do not include them.

- 2026-12-17 — Link domains (`LINK_DOMAINS`, `config/links.php`, `LinkDomains`): an email sent from
  an address at a configured sender domain (e.g. info@xtrastock.ca) shows recipients only that
  brand's link domain (e.g. go.xtrastock.ca) for images, tracking, documents and unsubscribe. The
  outgoing copy is rewritten from APP_URL (individual, shared, copy and test sends); the stored copy
  keeps APP_URL. `RestrictLinkDomains` lets a link domain serve only `t/`, `f/`, `s/`,
  `unsubscribe/` and `email-assets/` (its root redirects to the brand's website), and tracked
  redirects to app URLs stay on the link domain. Needs DNS + a Forge domain alias and TLS
  certificate for the host before it is configured.
- 2026-12-21 — Sortable tables: every table header with data sorts (`SortableHead`): click for
  ascending (descending first for numbers and dates), again for the other way, a third time for the
  default order. Paginated lists sort on the server across all pages via `?sort=&direction=`
  (`useSort`; filters, date range and page links keep it, a new sort returns to page 1). Each list's
  Form Request allows only its own keys (`SortsResults` → `Sort`), columns never come from the
  request, and ties are broken by id so pages stay stable. Lists with computed columns (emails and
  analytics: open rate, CTR; recipients: link clicks) select from a subquery so the count aliases
  are sortable on MySQL and SQLite. The analytics day table sorts in the page (`useLocalSort`).
  Not sortable: contact groups (many per contact) and action columns.

## Known limitations / possible next steps

- Attachment download links stop working if the email is deleted or `APP_URL` changes
  (e.g. an ngrok tunnel); use a stable public domain before sending real campaigns.
- Link scanners that prefetch links can record clicks and downloads that no person made.
- Document views are clicks on the tracked link: opening the public link directly (forwarded link,
  bookmark) is not counted, and we can't see pages read or time spent inside the PDF.
- Share opens are anonymous and approximate: bot filtering is by user agent, and one person on
  two devices (or after 30 minutes) counts twice.

- Plain SMTP cannot confirm delivery or bounces; only Resend webhooks are supported.
  Other providers (SES, Mailgun) would add a `WebhookHandler` strategy + a `MailProvider` case.
- Tests default to in-memory SQLite. Verified green on MySQL 8.4 (Sail, 2026-12-01) with:
  `docker exec -u sail -e DB_CONNECTION=mysql -e DB_HOST=mysql -e DB_DATABASE=testing -e DB_USERNAME=sail -e DB_PASSWORD=password email-app-laravel.test-1 php artisan test`
- Analytics days are grouped in UTC (the app timezone).
- The UI has not yet been clicked through in a real browser (only HTTP-level smoke tests).
