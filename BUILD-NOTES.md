# Build notes

## Install and run locally

See README.md. Short version: `php -S 127.0.0.1:8080 -t public public/index.php`
and open `/install`, or copy `config.example.php` to `config.php`, then
`php bin/migrate`, `php bin/make-admin`, `php bin/demo`. Run `bin/check` for
lint + tests + smoke test (needs `tests/config.test.php` pointing at an empty
database).

Local development database (`gather_dev`, http://localhost:8080): the super
admin is **admin@example.org** with the password **Harbourside-admin-2026**
(local demo only; set with `GATHER_ADMIN_PASSWORD=… php bin/make-admin
admin@example.org`). The demo member amara.okafor@example.org has the
password member-demo-2026 (used by `dev-tools/audit.mjs`). Re-seeding: drop
the tables, `php bin/migrate`, `bin/make-admin`, `php bin/demo
admin@example.org`, then pick a theme on the Design screen (the dev site
uses Bold). Since Addendum D the dev site's currency is GBP and it has the
payment demo data (`demo_seed_payments()`).

## Phases done

**Phase 1: skeleton**
- `public/index.php` front controller, `.htaccess` (clean URLs, deny rules, no
  PHP in `public/uploads/`), `Require all denied` in every non-public folder.
- `src/bootstrap.php` (errors to log, strict session cookie, CSP and security
  headers), pattern router, PDO helpers (prepared statements only, UTC session).
- Views with `e()`, layouts, flash/old-input, PRG; CSRF on every POST (419).
- Session auth for one `users` table with roles super_admin/admin/member/group;
  admin permission checks (8 permission keys, super admin has all); Argon2id;
  lockout after 10 failures per IP+email (also 50 per IP, 30 per email) for
  15 min; session regeneration; session version per account (see "Code
  review fixes"); login, logout (POST), forgot password, single-use 1-hour
  reset tokens.
- Migrations (`migrations/001..004`) + `bin/migrate`; `bin/make-admin`;
  `bin/cron` dispatcher (publish scheduled items, cleanup; slots for later jobs).
- `/install` wizard (needs a one-time install token, see "Code review
  fixes"): DB check → writes `config.php` (`installed => false`) →
  migrations → super admin → theme → optional demo content → sets
  `installed => true` (all `/install` routes then 404). Later steps only work
  for the browser session that wrote the config.
- Admin shell: collapsible sidebar filtered by permission, top bar (site name,
  View site, content search, notification count, light/dark toggle, profile),
  overview with real counts, today's birthdays, recent activity (audit log),
  quick actions, cron health.
- Design tokens + "Civic" theme (served at `/theme.css`), public layout with
  top bar (phone, email, charity number, social, login/join) and footer,
  designed 404/403/419/429 pages with search.
- Mail abstraction: `Core\Mail\Mailer` interface, `FileMailer` writes
  `storage/mail/*.eml`; `send_template_mail()` with templates in
  `templates/email/`. Add an `SmtpMailer` (vendored PHPMailer) in phase 5 and
  switch on `config['mail']['driver']`.

**Phase 2: content**
- Media library: MIME sniffing + extension allow-list + per-kind size limits;
  images decoded and re-encoded with GD (EXIF/GPS stripped, orientation
  applied), WebP variants 400/800/1600 (plus capped full size), originals in
  `storage/originals/`; members-only files and private variants are served by
  PHP after an access check (with byte-range support). Folders, search, alt
  text, "used on…", replace file, delete blocked while in use, JS picker.
- All §3.3 content types with admin CRUD driven by one registry
  (`src/lib/content.php`): posts (categories with news/blog/projects bases,
  tags, archive filters today/month/year/older, share buttons, likes/comments
  toggles stored), events (timezone-aware UTC storage, venue/map/online link,
  capacity, guest/member registration, tickets, deadline, countdown,
  today/upcoming/past, month/week/agenda calendar, per-event `.ics` and
  `/events.ics`), registrations (confirmation email, admin list, CSV export,
  check-in), albums + photos (upload many, captions/alt, reorder, lightbox,
  paginated), downloads (counter, members-only), leaders + leader groups (past
  leaders archive, per-field show/hide, social links), awards (by year), FAQs
  (accordion by category), branches, groups.
- Draft / published / scheduled with publish date on every type that has it;
  cron publishes and a once-a-minute lazy check covers a stopped cron.
- Pages with a simple rich-text body, visibility public/members/hidden, home
  page flag, optimistic-lock revision counter; `pages.sections`,
  `page_revisions` and `section_templates` exist for phase 3.
- Menu manager: menus assigned to locations (main, top bar, footer 1–4), two
  levels, targets page / content list / content item / URL, hide without
  deleting, reorder, broken-link flag when the target is deleted; drives the
  header, top bar and footer (default main menu until one is assigned).
- Site search (FULLTEXT with LIKE fallback; members see members-only results),
  RSS `/feed.xml`, `/sitemap.xml`, `/robots.txt`.
- Minimal "Site settings" page for the super admin (identity, contact, social,
  header/top bar toggles, logo, theme) so the header placeholder is editable.
- Demo content: a fictional "Harbourside Community Association" with abstract
  artwork generated by GD at install time (no third-party images).

**Phase 3: page builder, themes, design**
- 21 section types in `src/Sections/` (one class each: schema, optional `data()`
  query, template in `templates/sections/`): hero (image or slider), rich text
  (+ sidebar), text + image, feature columns, stats/counters (typed or counted
  live), call to action, latest posts (grid/list/carousel), upcoming events,
  event calendar, gallery (album or latest; grid/masonry/strip), leaders,
  awards, FAQ, downloads, branches/groups directory, radio player (off-air
  placeholder until the radio tables exist), birthday celebrants (opted-in
  members, first name + initial, never the year), donate, contact form + map +
  details, embed (allow-list: YouTube, Vimeo, Google Maps, Facebook page; X shows
  a link card), spacer/divider. Per-section style: background none/soft/brand/
  image, spacing compact/normal/roomy, width contained/full, optional anchor.
- `src/lib/builder.php`: schema-driven validation (types text, textarea,
  richtext, url, number, select, checkbox, media, repeater; `show_if`), section
  list repair (unknown types dropped, ids regenerated), rendering with a
  per-section error guard, revisions, templates, starter templates.
- Editor (`/admin/pages/{id}/builder`, `builder.js`): real page in an iframe
  (click a section to edit it; links disabled), section list with drag and
  drop plus arrow buttons and arrow keys on the handle (live-region
  announcements), thumbnail picker (SVG sprite `sections.svg`), duplicate,
  hide, delete, settings forms generated from each schema (rich text, media
  picker, repeaters), Content/Style tabs, desktop/tablet/mobile preview widths.
- Drafts: autosave (JSON POST with the CSRF header) updates one draft
  revision per editing session (new revision after a publish, a restore,
  another editor or a 30-minute pause). Publish copies the draft to
  `pages.sections`, stores search text in `pages.body` and publishes draft
  pages. History tab: last 20 revisions (live and draft never pruned) with
  preview and restore (restore = new draft). Optimistic lock on
  `pages.revision`: a stale save gets 409 "edited by X at hh:mm" and a reload
  banner; publish/restore/the page settings form check it too.
- Templates: save a section or a whole page; seven starter page templates
  (Home, About, Contact, Leaders, Gallery, Events, Membership) offered on
  "New page" ("Start from"); `/admin/templates` lists and deletes saved ones.
  Demo home, contact and membership pages are builder pages.
- Header and footer screen (`/admin/layout`): top bar, log in/join buttons,
  sticky header, "Listen live" (shown once the radio is on air, phase 6); up
  to four footer columns from widgets (about, menu, contact, latest news,
  social, donate, join button). Site settings gained donation details (bank
  text + up to three links) used by the Donate section and widget.
- Contact form (`POST /contact`): honeypot + signed time token + 5/hour per
  IP; stored in `contact_messages` and emailed to the organisation; the
  sender gets a short confirmation (without the message) only when they tick
  the box, at most 2 a day per address.
- Themes: Heritage, Harvest, Monochrome added (tokens, overrides, preview.png
  rendered from the demo site). Design screen (`/admin/design`, super admin):
  theme cards, brand and accent colours, heading/body fonts from a curated
  list (seven self-hosted OFL variable fonts + three system stacks, no
  third-party requests), corner radius, button style, live preview (CSS
  custom properties set on the preview iframe), WCAG contrast table that
  updates as you type and a warning flash when saving failing pairs. Only
  values that differ from the theme defaults are stored. Colours in
  `site.css` are now tokens (link, accent-strong/-text, inks on brand and
  dark bands), so custom colours keep readable text.

**Phase 4: membership**
- `/join`: all §4.1 fields, custom fields visible to members, square photo
  crop in the browser (`photo-crop.js`, drag/keys/zoom; server centre-crops
  when JavaScript is off), password, consent, newsletter opt-in; honeypot,
  signed time check (3 s to 2 h) and 10 sign-ups/hour per IP; optional
  "free for the first N members" banner. `/join/group` for associations
  (logo optional; group listed only after verification).
- Verification (D7): email link opens a confirm page; confirming activates
  the account, assigns the number, card code and "valid until", records the
  fee status, sends a welcome email and logs the user in. Unverified users
  can log in, see "check your email" (with resend) and edit their profile and
  password only. `bin/cron` purges unverified accounts (and photo files)
  after 14 days.
- Numbers: format `{PREFIX}-{YY}-{0000}` (also `{YYYY}`, 2-8 digit sequence),
  member and group prefixes, per-year sequence rows locked with `FOR UPDATE`,
  every issued number kept in `issued_numbers` and hand-typed numbers skipped,
  so numbers are never reused.
- `/account`: overview (card preview, coming events, news, birthdays today,
  birthday greeting, notices placeholder), profile + photo, password, ID card,
  my events with cancel, member downloads, notices (placeholder until phase
  5), email preferences (newsletters, birthday greeting, celebrants opt-in),
  data export (JSON) and deletion request (password-confirmed, emails super
  admins). Group accounts get a group profile and their group ID.
- ID card: front (logo, photo, name, number, type, valid until, up to two
  "show on card" custom fields) and back (contact, charity number, signature
  image or line, QR to `/verify/{number}/{code}`), theme colours, optional
  background image. PNG drawn on a canvas in the browser (`card.js`), CR80
  print page (named `@page`), admin A4 sheet of 8 (backs mirrored for
  duplex). QR codes from vendored qrcode-generator (MIT,
  `public/assets/vendor/qrcode-generator/`).
- `/verify/{number}/{code}`: valid / expired / not valid with name and photo
  only (photo through a code-checked route), rate limited, not cached.
- Admin Members (`members` permission): search, filters (status incl.
  expired/deletion requested, type, region, custom field value), edit all
  fields incl. admin-only custom fields, photo replace, suspend/reactivate,
  mark verified, remove (typed DELETE; registrations anonymised, comments kept
  as "former member", number retired), password link email, regenerate card
  code, expiry date, notes, CSV export (formula-safe) and CSV import (create,
  optional update, reserved numbers, row report, optional welcome email),
  bulk card printing. Custom fields screen (super admin): text/select/date/
  checkbox, required, shown on card, visible to members, member or group.
  Membership settings (super admin): prefixes, format (validated, live
  example), validity months, free-first-N, terms link, regions, gender
  options, membership types, card background and signature uploads.
- Group status in the Groups screen now suspends/restores the group login.
**Phase 5: communications and member extras**
- Mail: `Core\Mail\SmtpMailer` wraps vendored PHPMailer 6.9.3 (`vendor/phpmailer`,
  LGPL 2.1, unmodified, no Composer). Email settings (super admin,
  `/admin/settings/email`): file/SMTP driver, sender, host/port/encryption/user,
  password stored encrypted (libsodium secretbox keyed from `app_key`), emails
  per minute, birthday time, "send a test email". `FileMailer` stays the
  default for development and tests. A transactional email that fails is
  queued and retried by cron.
- Queue (`email_queue` + `campaign_recipients`): `bin/cron` sends batches up to
  the per-minute limit (counted over the last 60 s across both tables, so a
  second cron run in the same minute sends nothing extra). A row is claimed
  (queued -> sending) before sending; failures retry with back-off (5 min,
  30 min, 2 h, 6 h) and become `failed` after 5 attempts; an unreachable
  SMTP server pauses the queue instead (no attempts used); rows a crashed
  run left in `sending` are marked failed and flagged `interrupted`, never
  re-sent (not even by "Retry failed"). Bulk rows are re-checked against
  unsubscribes/preferences/account status when sent (`suppressed`). Unique (campaign, email) means a
  recipient can never get a campaign twice; queued rows resume.
- Campaigns (`/admin/campaigns`): block editor (heading, text, image, button,
  divider, latest posts, upcoming events) as a server-rendered form (add,
  move, duplicate, remove work without JS); `campaigns.js` autosaves (JSON +
  CSRF header), refreshes the live preview (iframe, desktop/mobile widths)
  and the recipient count. Audience picker per §5; test send; send now or
  schedule; HTML snapshot taken when queued; `{first_name}` and a signed
  per-address unsubscribe link filled per recipient; `List-Unsubscribe` +
  one-click headers; delivery log per campaign plus a global log for other
  queued mail. Emails use a responsive table layout in the active theme's
  colours (readable inks from the design tokens).
- Unsubscribe: `/unsubscribe/{b64(email)}.{hmac}`; GET shows a confirm button
  (mail scanners do not unsubscribe people), POST unsubscribes (also RFC 8058
  one-click). Effect: `email_suppressions` row + member `newsletters` off;
  switching newsletters on again lifts the suppression.
- Transactional templates (`/admin/email-templates`): 17 templates (verify,
  welcome with member number, group welcome, import welcome, password reset,
  event registration, job approved/rejected/pending, comment reply, birthday
  greeting, birthday digest, contact copy/message/reply, deletion request).
  Subject, plain-text body (blank line = paragraph) and button text are
  editable; placeholders are listed per template and unknown ones are
  rejected; preview with sample values, send me a test, reset to default.
  All existing flows (verify, welcome, reset, admin password link, event
  registration, contact, deletion) now use them; `templates/email/*.php`
  except the layout were removed.
- Notices (`/admin/notices`): rich-text announcement, same audiences, publish
  / take down, optional email copy queued once on first publish (honours
  preferences), read tracking (`notice_reads`; read counts in the admin list).
  Members see them on `/account/notices` and the dashboard widget with an
  unread badge; "mark as read" buttons, and `community.js` marks a notice read
  after it has been on screen for 1.5 s.
- Inbox (`/admin/inbox`): all/unread/replied, search, message page (marked read
  by a POST from JS, button without JS), reply by email (template "Reply from
  the inbox", Reply-To the organisation address), replies kept in
  `contact_replies`, delete.
- Birthdays (`birthday_run()`, cron `daily_at` = setting, default 07:00 site
  time): opted-in celebrants get the greeting (`birthday_sends` member+year
  insert is the idempotency check), admins with the members permission get a
  digest of today + next 7 days (once per local date via an `INSERT IGNORE`
  marker); 29 Feb -> 28 Feb in non-leap years. Admin overview shows today and
  the next 7 days; the member dashboard shows today plus "coming up this week"
  (opted-in celebrants only). `cron_is_due()` gained `daily_at` support.
- Jobs (D8): `/jobs` (members only unless the "public" setting is on, filters
  type/remote/search), `/jobs/{id}` (apply link/email, report once),
  `/account/jobs` (my posts with status, post, edit, remove; 5 posts a day).
  Posts wait for approval unless posted by staff or by a trusted member with
  the auto-approve setting on (trusted = at least one approved job and no
  rejected one). Owner edits of a live job go back to approval unless trusted.
  Expiry = end of the closing date (site time) or 60 days, whichever first:
  cron flips status, list queries also filter by `expires_at`. Admin queue
  (`/admin/jobs`): awaiting approval / reported / live / expired / rejected,
  approve, reject with reason (emailed), keep and close reports, delete,
  settings, post a job. Moderators get a "job awaiting approval" email.
- Likes and comments (D11; moderation changed by Addendum A1, see below):
  likes on posts and downloads (toggle, unique key,
  JSON or form post), comments on posts: plain text, members only,
  pre-moderated by default (setting: post-moderated; staff comments always
  published), one level of replies (a reply to a reply joins the thread),
  author can edit within 15 minutes (edits of approved comments go back to
  the queue when pre-moderated) or delete, report once per member, author
  emailed once when a reply is published, "Former member" after deletion.
  Moderation queue `/admin/comments` (awaiting / reported / published /
  rejected; approve, keep, reject, delete) under the content permission.
  Post cards show like and comment counts (batched with `engagement_preload`).
- Admin sidebar: Members (jobs, comments), Communications (campaigns,
  notices, inbox, email templates, delivery log), Radio; the active link is
  now the most specific match. Overview quick actions: new campaign, new
  notice, upload to radio; "needs attention" cards link to the queues.

**Phase 6: online radio**
- Tables `radio_categories`, `radio_media` (points at a `media` row; title,
  artist, description, cover, category, duration, on-demand flag, publish
  date), `radio_playlists`, `radio_playlist_items`, `radio_slots` (start UTC,
  duration, repeat none/daily/weekly + days mask, optional repeat-until,
  media or playlist).
- Admin (`/admin/radio`, radio permission): upload audio (mp3/m4a/ogg) or
  video (mp4/webm); `radio-admin.js` measures the duration in the browser
  (`URL.createObjectURL` + metadata) before the upload and posts it with the
  form; without JS (or an unreadable file) the duration stays unknown and the
  edit page offers "Measure duration" from the stored file. Unknown-duration
  media cannot be scheduled or used in a scheduled/loop playlist. Media used
  in a playlist or slot cannot be deleted (and the media library shows radio
  usage and refuses to replace radio files). Categories, station on/off,
  fallback loop playlist. Playlists: running order with move/remove/add (no
  JS needed); a change that would make a scheduled slot overlap is refused
  and rolled back. Schedule: week calendar (items placed by time with JS;
  a list per day without it), now/next strip, all slots, add/edit/delete with
  overlap validation (also a repeat against its own next repeat).
- `GET /api/radio/now-playing`: exactly `{status, server_time, media{id,
  title, artist, description, url, media_type, mime_type, duration,
  cover_image}, offset, remaining, next{type, title, artist, starts_in},
  next_check_in}`, computed from server time in UTC (injectable clock),
  `Cache-Control: public, max-age=1`. No duration-reporting endpoint exists.
- Player (`radio.js`, partial `partials/radio_player.php`, full on `/radio`,
  full or mini in the radio section): server-rendered current state, big
  "Tune in" button (autoplay rules), seeks to `offset + half the round trip`,
  corrects once more when playback actually starts, re-syncs every 30 s and
  seeks when drift > 2 s, reloads at item boundaries (`next_check_in`), swaps
  audio/video elements by media type, cover, progress, elapsed/total, up next
  with live countdown, volume (remembered), play/pause (resume = rejoin live),
  off-air state with the next show. Playing something from the library pauses
  the live player. Media are served by PHP with byte ranges (206).
- `/radio`: live player on top, on-demand library below (newest first,
  category chips, search, pagination, native audio/video controls,
  `preload="none"`). "Listen live" header button shows when the station is
  switched on and something is on air. CSP gained `media-src 'self' blob:`.
- Demo: six original radio items in `demo-assets/radio` (synthesised music,
  a talk segment read by the macOS speech synthesiser from text written for
  this project, a generated 15 s VP8 video), an all-day loop playlist, a daily
  "Midday magazine" slot and a weekly evening slot, station on; plus a notice,
  a draft campaign and two jobs. `demo-assets/make-radio-demo.php` rebuilds
  the files (macOS + an ffmpeg with libvpx).

**Phase 7: super admin, hardening, accessibility, deployment**
- Users and roles (`/admin/users`, super admin): list with search/status
  filter, create admins (email invitation with a 72-hour set-password link,
  or a password set now), edit name/email/role/status and the 8 permission
  keys, quick suspend/reactivate (a suspended admin is logged out on their
  next request), send a password link, recent actions per admin. Rule (§2):
  there is always at least one active super admin. `staff_apply_change()`
  locks the active super admin rows (`FOR UPDATE`) and refuses any change
  that would leave none (`LastSuperAdminException`); `bin/make-admin` goes
  through the same function. The screen also never lets anyone change their
  own role or status. No 2FA (D10).
- Audit log (`/admin/audit`): filters by person (or "System"), action, item
  type, date range (site time zone) and summary text, paging, CSV export
  (formula-safe). Every admin POST handler writes an entry; a unit test
  reads every admin POST route's handler source and fails if one does not
  (two documented exemptions: builder autosave, which logs once per
  editing session from `builder_save_draft()`, and "mark message read").
  Gaps found by the test were filled (menu move/hide, album captions/
  reorder/remove, member notes, campaign save/test/cancel/copy, template
  test, radio categories, playlist edits). Member-side changes (email
  change, deletion request, export) are logged too.
- Backups (`/admin/backups`): "Download database" streams a gzip SQL dump
  written in pure PHP (own unbuffered connection, consistent InnoDB
  snapshot, DROP/CREATE + batched INSERTs, binary columns as hex, one
  statement per line); "Download uploads" streams a ZIP (stored entries,
  CRC computed first, Zip64 records when needed) of `public/uploads`,
  `storage/originals` and `storage/variants`. Both are POSTs (CSRF, audited).
  Daily backup via cron (setting: on/off, local time, keep 1-60, with or
  without uploads) into `storage/backups` (mode 640, atomic `.part` rename,
  pruned to the newest N per kind); "Back up to the server now"; download
  and delete stored files (name pattern + realpath check). CLI:
  `bin/backup [--uploads]`, `bin/restore <file> [--yes]` (asks you to type
  the database name).
- System health (`/admin/health`): PHP version and SAPI, required/optional
  extensions, GD WebP, debug/display_errors, shell functions (not needed);
  database server and version, pending migrations, size; cron last run and
  every job's last run with staleness (3 intervals + 5 min, daily jobs 26 h),
  overdue scheduled items (§12 warning), emails stuck in the queue; disk
  space, writable folders, config.php permissions, upload totals;
  upload_max_filesize/post_max_size/largest upload vs the radio limits,
  memory_limit, max_execution_time; mail transport, failed emails, https
  site address, scheduled backups. Links to "Send a test email" and Backups.
- §12 lazy publishing was already in place (once a minute on public page
  views); it is now covered by a test, and health warns when items are
  overdue.
- Members change their own email (`/account/password`, now "Email and
  password"): current password required, 5 requests an hour; verified
  accounts keep the old login until the link sent to the new address is
  confirmed (button page, single use, 2 days; the old address gets a notice
  with the new one masked; outstanding reset links are dropped; a race for
  the address cancels the change); unverified accounts switch at once and
  get a new verification link. Three new editable templates: confirm new
  email, email change notice, admin invitation.
- Orphaned group logos: deleting an unverified group deletes its logo;
  the hourly purge job also sweeps sign-up logos no group uses (only files
  with no uploader or a group uploader, older than a day).
- Builder touch reordering: the drag handle uses pointer events for touch
  and pen (pointer capture, drop marker, auto-scroll near the edges, live
  region announcement, autosave); mouse keeps HTML5 drag and drop; arrow
  buttons/keys unchanged. Checked in headless Chrome with real touch events
  (`dev-tools/touch-reorder.mjs`).
- Analytics and cookie banner (§7, §11): Site settings offer an allow-list
  (Plausible, Fathom, Google Analytics 4) with a per-provider site ID
  pattern; no pasted scripts. `analytics.js` loads the provider; the CSP is
  widened for that provider's hosts on public pages only (admin keeps the
  strict CSP; builder/design previews never load analytics). GA4 waits for
  consent in a cookie banner (editable text; "Cookie settings" in the footer
  to change the choice; shown only with JavaScript, so nothing tracks
  without it). No analytics = no banner.
- Hardening: `X-Powered-By` removed, `Cross-Origin-Opener-Policy`, HSTS on
  HTTPS, explicit `connect-src`; `.htaccess` adds compression, nosniff and
  referrer headers for static files and denies dumps/archives in `public/`.
  Current-password checks (password change, email change, deletion request)
  allow 10 wrong guesses an hour per account. `bin/check` gained a secrets
  step (no config, dumps, keys or hard-coded passwords tracked) and lints the
  bash scripts. Reviewed against the php-plain-security checklist (raw
  input, SQL with variables, unescaped output, innerHTML greps: every hit is
  code-derived or read-only).
- Deployment kit (superseded by `docs/`, see Addendum A3/A4): `DEPLOY.md` (aaPanel, Apache, PHP-FPM, MySQL; see the
  file) and `bin/package` (archive of a commit for upload, private files
  excluded and verified). Not deployed anywhere.


**Addendum A (A1, A2, A5), 2026-10-24**
- A1 comments without approval (migration `013`): comments from active
  members are published at once; the pre/post moderation setting, its
  route and the "edits go back to the queue" rule are gone (waiting
  comments were published, rejected ones became hidden). Statuses are now
  `approved`/`hidden` with `hidden_reason` (`moderator` or `reports`).
  `/admin/comments` is a Reports / Hidden / Published queue with keep,
  hide, show again and delete; a comment reported by 3 different members
  (`COMMENT_AUTO_HIDE_REPORTS`) is hidden until an admin keeps it ("keep"
  shows a report-hidden comment again; one hidden by hand stays hidden).
  Authors see their own hidden comments with a badge; authors cannot
  report themselves. Overview card and bell count reported comments.
- A2 newsletter opt-in (migration `014`): dashboard card for members with
  news emails off ("Yes, send me updates" = POST + CSRF, audited as
  `consent`; "No thanks" sets `members.optin_prompt_dismissed_at`, the card
  returns after 90 days; never shown after a complaint or bounce). Every
  email, transactional too, has "Manage email preferences" in the HTML
  footer and the text part (`email_prefs_text()`); `/account/preferences`
  asks visitors to log in and returns there. Campaigns can be marked
  "Essential membership notice" (`campaigns.essential`; checkbox + warning
  in the editor; audit entries when toggled and in the send/schedule
  entries): audience and send-time checks ignore the newsletter
  preference but skip every suppressed address; the footer explains why
  it was received. Membership settings: sign-up box ticked by default
  (off; note on UK GDPR/PECR). Opting in again lifts the person's own
  unsubscribe or complaint, never a bounce.
- A5 bounces and complaints (migration `015`):
  - Tags: every queued message has a signed tag (`c<row>-<12 hex>` for
    campaign recipients, `q<row>-…` for `email_queue`; HMAC from
    `app_sign()`), used in the VERP envelope sender
    `bounces+TAG@domain` (Email settings: bounce address), the Message-ID
    and `X-Gather-Message-Id`; plus the provider's metadata header when
    the SMTP host is Mailgun/SendGrid/Postmark/Brevo/SES. Campaigns add
    `Feedback-ID`; bulk mail has `Precedence: bulk` and
    `Auto-Submitted: auto-generated`. Transactional mail sent directly is
    now logged as an `email_queue` row first (subject only, body dropped
    once sent) so its bounces map too; these rows count towards the
    per-minute limit.
  - SMTP time: `SmtpMailer` reads PHPMailer's reply code and throws
    `RecipientRejectedException`; 5xx -> hard bounce (or block for 5.7.x),
    failed at once, never retried; 4xx -> soft, retried with back-off and
    recorded as a soft bounce when the attempts run out.
  - Classification `bounce_classify()` (RFC 3463 status first, then SMTP
    code and text): hard (5.1.x, 5.2.1, 5.4.1, 5.4.4, 550/551/553, "user
    unknown"), soft (4.x.x, 5.2.2/5.2.3, mailbox full, timeouts), block
    (5.7.x, spam/policy text), complaint (ARF, webhooks).
  - `bounce_record()`: `email_events` row (provider/report id as `ext_id`,
    so replays are no-ops), outcome on the queue row (`bounce` column),
    rules: hard -> `hard_bounce` suppression; soft -> `soft_bounce` after 3
    within 30 days; complaint -> `complaint`; block -> campaign `paused`
    (with reason, Resume button, health warning), address not suppressed.
    Stronger reasons replace weaker ones (hard > complaint > soft >
    unsubscribe). Bulk mail skips every suppression at claim time;
    transactional mail skips hard/soft bounces except mail the person just
    asked for (verify, password reset, email change, invitation, event
    registration, contact copy/reply).
  - Parsing: `Core\Mail\MimeMessage` + `BounceParser` (RFC 3464 DSNs,
    RFC 5965 ARF, legacy plain-text Exim bounces, auto-replies and delay
    notices ignored); tag from the envelope address or returned headers
    (since the second review untagged mailbox reports only go to review;
    the 30-day address match is kept for SMTP-time and webhook reports).
  - Bounce mailbox: pure-PHP `ImapClient` / `Pop3Client` over
    `MailboxSocket` (implicit TLS or STARTTLS/STLS, certificate always
    verified, optional CA file; no ext-imap). `bounce_mailbox_poll()` (cron
    every 5 min, "Check now" button) reads up to 200 messages, records,
    deletes processed ones, moves unreadable ones to an IMAP folder (POP3:
    `storage/bounces/`), prunes that folder by count/age, stores status in
    `mail.bounce_state` (health).
  - Webhooks `POST /webhooks/email/{ses|mailgun|postmark|sendgrid|brevo}`
    (`src/lib/webhooks.php`, controller `Site\EmailWebhooks`): off until
    configured; SES/SNS signature v1/v2 with the certificate fetched only
    from `https://sns.<region>.amazonaws.com(.cn)/…pem` and a topic ARN
    allow-list (subscription confirmed automatically); Mailgun HMAC +
    15-minute timestamp; Postmark basic auth or `X-Gather-Webhook-Token`;
    SendGrid ECDSA P-256 signature of timestamp+body; Brevo bearer token.
    CSRF-exempt like the RFC 8058 unsubscribe: no `csrf_check()`,
    documented in the handler and listed in the smoke test's
    `$csrfExempt`. Failed authentications are rate limited per IP.
  - List hygiene `src/lib/dns.php`: MX (null MX = no mail) then A/AAAA via
    `dns_get_record` with warnings caught, cached in `email_domains`
    (ok 7 days, none 24 h, errors not cached), 4 s lookup budget per
    request (then "unknown" = accepted), big providers and RFC 6761 names
    never looked up. Used at sign-up (plus typo suggestions such as
    gmial.com -> gmail.com, asked once), CSV import (row skipped) and
    campaign/notice queueing (row stored as "not sent"). Tests inject a
    resolver; `GATHER_DNS=off` disables lookups (smoke server).
  - Per-domain throttling: Email settings "emails per minute to one
    domain" (default 30, 0 = off), counted over the last 60 s across both
    tables; throttled rows wait without using the batch budget.
  - Screens: Email settings bounce section (bounce address, per-domain
    pace, mailbox, webhooks with their URLs; secrets sealed and never
    printed), Suppression list `/admin/email-suppressions`
    (communications permission; rates, filters, latest events; admins can
    clear bounce suppressions only), campaign delivery log with delivered /
    soft / hard / complaint / suppressed cards, filters and a bounce
    column, global log columns, paused-campaign banner + Resume, health
    group "Bounces and complaints" (7/30-day rates with warnings above 2 %
    and 0.1 %, blocks/paused campaigns, mailbox status, set-aside count,
    bounce address), member banner on every account page when their
    address bounced.

**Addendum A6: design system overhaul, 2026-10-25**
- Assets (all self-hosted, no runtime third-party requests; see CREDITS.md):
  26 Unsplash photos in `demo-assets/photos/`; Lucide 1.61.0 (ISC) compiled
  into `public/assets/img/icons.svg` by `dev-tools/build-icons.php` (the map
  keeps the old short names: pin, help, trash, close…; brand glyphs stay our
  own drawings because Lucide has no X/WhatsApp marks); three more OFL
  fonts from Fontsource 5.3.0: Bricolage Grotesque (display grotesk),
  Instrument Sans (text and admin UI), Newsreader (editorial serif, upright
  + italic). `design_fonts()` entries carry their weight range; the active
  heading and body fonts are preloaded (`design_preload_fonts()`).
- Tokens: `themes/base.css` (loaded into /theme.css before each theme)
  holds the shared scales: fluid type `--step--2 … --step-6` (display up to
  5.25rem, tight tracking tokens), eyebrow style tokens, spacing and section
  rhythm (`--section-y*`), container widths, a layered shadow scale
  (`--shadow-1…4`, ambient + key, tinted by `--shadow-rgb`), neumorphic
  (`--shadow-neu*`) and glass materials (with solid fallbacks), overlay
  gradients, motion durations/easings, dark-band colours (`--c-dark*`,
  `--c-dark-accent-text` for accent text on dark). Themes: **Bold** (new:
  near-black, white, crimson; Bricolage + Instrument; square uppercase
  buttons), **Civic** (navy/teal/gold; Manrope + Instrument; pills, dot
  markers), **Heritage** (earth tones on cream; Fraunces + Newsreader;
  italic eyebrows with a rule, round tiles, paper grain), **Harvest**
  (green/gold; Nunito + Instrument; pill eyebrows, blobs), **Monochrome**
  (black/white/burnt orange; Newsreader + Instrument; hairline and heavy
  rules, offset hard shadows). All pass the AA defaults test; preview.png
  regenerated from the demo. `site.css` lives in `@layer site` so each
  theme's (unlayered) overrides.css wins although it loads first.
- Public CSS rewritten (`site.css`): eyebrows with markers, buttons (accent,
  highlight, ghost, on-dark, light, glass), animated underline links, icon
  tiles, cards with hover lift and image zoom, post cards with category
  chips, event cards with date badges, person cards (portrait, name on a
  gradient, social links on hover), album tiles, page heroes with a fine
  grid and glow, event heroes over the cover photo, article layout, auth
  split screen, account header, form cards, FAQ with animated plus/minus.
- Header and footer: transparent header over a full-height hero (only with
  JS: `page_flag('overlay_header')` set by the hero, `.is-overlay`), glass
  bar once scrolled (`.is-scrolled`, solid fallback without
  backdrop-filter), dropdowns open on hover/click (more than 5 children =
  two-column "mega" panel), full-screen mobile menu with staggered links,
  focus kept inside, Escape closes; without JS the menu is a plain list and
  the header is not sticky on phones. Rich footer: call-to-action strip
  (heading/text and an outlined wordmark editable under Header and footer:
  `footer.cta`, `footer.cta_heading`, `footer.cta_text`, `footer.wordmark`),
  widget columns, bottom bar with back-to-top.
- Motion (`motion.js`, `hero.js`, `carousel.js`, `accordion.js`,
  `header.js`): scroll reveal (`data-reveal`, stagger via
  `data-reveal-group`; nothing is hidden until JS adds `.reveal-ready`),
  count-up of any number in `[data-count]` text (prefix/suffix and grouping
  kept), parallax-lite on the hero photo, timeline progress, hero
  crossfade with Ken Burns, smooth FAQ height animation (WAAPI), showcase
  index highlight. Everything is skipped under `prefers-reduced-motion`
  (CSS also neutralises transitions/animations; the marquee becomes a
  wrapped row).
- Focal points (migration `016_focal_point`): `media.focal_x/focal_y`
  (percent). Media edit screen: click the photo or type values (no JS
  needed), live square/banner/phone previews (`focal.js`). `img_html()`
  adds `fx-NN fy-NN` classes (5 % steps; CSP allows no style attributes) and
  every img uses `object-position: var(--fx) var(--fy)`, so crops follow
  the focal point at every breakpoint (mobile art direction = same photo
  cropped differently around its focal point; heroes go portrait on
  phones).
- Builder: 29 section types. New (group "Story and highlights"):
  `split_metrics` (photo + heading/text/button + 2-4 numbers with accent
  rules, optional floating glass chip), `about_band` (dark: heading and
  story side by side, wide rounded photo with overlaid counters),
  `process` (steps on a vertical timeline that fills on scroll, optional
  sticky photo; or cards in a row), `points` (heading/text beside soft rows;
  dots, ticks or numbers), `showcase` (sticky heading + index beside large
  numbered photo cards that stack while scrolling), `testimonials` (quote,
  name, role, photo, 3-5 stars; slider with neumorphic arrows and dots, or
  grid), `tiers` (2-4 price cards, benefits one per line, featured dark
  gradient card with a badge), `logos` (partners: logo or icon + name,
  looping marquee that pauses on hover/focus, or still grid). Upgraded:
  `hero` (layout `fullscreen` with height full/tall/auto, overlay
  strength, crossfade slider with dots/arrows/pause/swipe, Ken Burns,
  optional muted background video from the media library - played only
  without reduced motion, avatar stack + social-proof line, floating glass
  card), `stats` (cards / band with icon tiles / big numbers with rules, an
  icon per number), `features` (cards / tall photo-reveal cards / minimal,
  photo per card), `cta` (adds dark and photo-with-glass-panel tones and an
  eyebrow), `upcoming_events` (photo cards with date badges), `latest_posts`
  (magazine), `gallery` (mosaic), `faq` (heading beside the questions).
  New section background "Dark". Schema additions: `head_layout`, media
  fields with `'kind' => 'video'` (validated server-side as a public video),
  `icon_options_none`. All values are validated by the existing
  schema-driven `builder_clean_field()`; `_wrap.php` adds `hero-full h-* ov-*`
  classes; preview labels are a `.sec-label` span. Starter templates Home,
  About and Membership use the new sections.
- Demo (`src/lib/demo.php`): photos imported with `media_store()` (WebP
  400/800/1600, focal points from `DEMO_PHOTOS`; GD artwork only if a file
  is missing). Home: full-screen hero slider → stats band → partners
  marquee → image with numbers → photo-reveal programme cards → dark story
  band → event cards → joining timeline → numbered project showcase → dark
  testimonials slider → magazine news → mosaic gallery → radio → photo CTA.
  About, Contact and Membership (tiers, highlights, steps, testimonials
  grid, FAQ, CTA) are builder pages too; leaders have portraits and social
  links.
- Public pages restyled: news list (first post featured), news detail
  (article header, 21:9 cover, related posts), events (cards), event detail
  (photo hero with register/calendar buttons), gallery (album tiles, first
  one large; masonry albums), leaders (each group with person cards),
  leader profile, radio (dark hero, glass player), join (photo aside),
  login (split screen with the home hero photo, `site_feature_image()`),
  FAQ, account shell (dark header, new icons).
- Admin polish: Instrument Sans, layered shadows, larger radii, graphite
  sidebar with distinct Lucide icons per screen, stat-card icon tiles,
  section picker thumbnails redrawn for the upgraded sections and added for
  the eight new ones (`sections.svg`), focal point UI.
- Performance: hero photo preloaded with `imagesrcset`; later hero photos
  ship in `<template>`s and are added after `load`, so they never compete
  with the first; fonts preloaded; the dev server (`php -S`) now gzips text
  assets and HTML and caches versioned assets like `.htaccess` does on
  Apache (only for the built-in server).

**Addendum A3/A4: hosting-neutral deployment and documentation, 2026-10-25**
- No control-panel assumptions in code or messages (a unit test greps
  `src/`, `templates/`, `bin/`, `public/`, `themes/`, `migrations/` for
  `/www/server`, `/www/wwwroot`, `aapanel`, `www:www`). Backups screen and
  `backup.php` wording made generic.
- System health group **Server and paths** (`health_path_items()`): web
  server and SAPI, install folder, document root mode
  (`health_docroot_mode()`: public / project = root `.htaccess` fallback /
  other / unknown), config file, php.ini (+ per-folder ini name), open_basedir,
  the user PHP runs as, the PHP CLI for cron (`health_php_cli_candidates()`:
  PHP_BINARY when CLI, PHP_BINDIR/phpX.Y, PHP_BINDIR/php, sbin/../bin/php,
  sibling php; first executable wins, otherwise unconfirmed) and the exact
  cron line (`health_cron_line()`, appends to `storage/logs/cron.log`, quotes
  paths with spaces). Overview, Email settings and the Cron health item show
  that line (computed in the controllers). Paths and the line render as
  copyable code.
- Root `.htaccess` (fallback when the document root is the project folder):
  `.well-known/` is served as is (AutoSSL / Let's Encrypt HTTP checks), dot
  paths such as `.git/` are refused by a rewrite rule and by `RedirectMatch`
  (no `<If>`, for wider server support), top-level notes/config files denied
  even without mod_rewrite. `public/.htaccess` copies the `Authorization`
  header into the environment: under PHP-FPM/CGI Apache dropped it, so the
  Postmark (basic auth) and Brevo (bearer) webhooks always got 401.
- `dev-tools/htaccess-check.sh`: throwaway Apache (macOS `/usr/sbin/httpd`,
  mod_rewrite, mod_proxy_fcgi, mod_alias) + Homebrew php-fpm against a temp
  copy of the checkout (httpd cannot read ~/Desktop); checks public pages,
  PHP-made `.css/.png/.xml` routes, uploads, ACME/DCV files, 20+ private
  paths and the Authorization header in three layouts (document root
  `public/`, project folder, project folder without mod_rewrite). All pass.
- `nginx.conf.example` (root `public/`, only `index.php` runs, uploads WebP
  only, static caching with fallback to PHP for `/theme.css` etc., 330 MB
  body, ACME location). Not run through `nginx -t` (no nginx here).
- `bin/package --zip` (matching zip) and `--zip --flat` (no top folder, for
  extracting into `public_html`); `docs/` no longer shipped (shipped again
  since Addendum B3: the help centre reads it). Test builds all
  three and compares their file lists.
- Install token page explains the file-manager route (no terminal).
- UI fixes found while documenting: admin `.fields`/`.field`/`.media-field`
  grids use `minmax(0, 1fr)` (side-panel controls overflowed at 1280 px);
  "New FAQ" instead of "New faq" (`content_label_lower()`); stale texts (radio
  "arrives in a later update", group ID "(phase 4)", profile "contact us to
  change your email").
- `docs/`: index, getting the code, requirements, cPanel / VPS / aaPanel /
  Plesk / local guides, email deliverability, website manager guide (29 pages
  + How do I…?), member guide; 84 WebP screenshots (4.3 MB) from
  `dev-tools/doc-shots.mjs` (light theme, 1280 px, some 375 px; the health and
  email-settings shots from a neutral copy at `/Users/Shared/gather` so no home
  path shows; the OS user name is replaced in shots). DEPLOY.md is now a
  pointer to `docs/`.
- Known gap (fixed since: `/admin/profile`, see the second review): admins had no profile page to change their own password; the
  docs point to "Forgotten your password?" or a super admin's "Send password
  link".

**Addendum B: admin navigation, log in as member, docs on the web, 2026-10-26**
- B1 sidebar groups (`admin_nav()` now returns groups with key, label, icon
  and links; `admin_nav_active()` picks the most specific link and its
  group): Site, Content, Members (members, groups, custom fields,
  membership settings), Community (jobs, comments), Communications (now
  also email settings), Radio, System; Help centre pinned below. Without
  JS each group is a plain label over an always-open list; with JS
  (`html.js`, set before paint) the label is hidden and a
  `<button aria-expanded aria-controls>` toggles the list. The current
  page's group is the active parent (bold, accent bar, "(current
  section)" for screen readers) and always opens; other groups follow
  `localStorage['gather-admin-nav']` (`{key: bool}`, try/catch), applied
  before paint through `data-nav-open` on `<html>` + one CSS rule per
  group key, so there is no flash. Expand all / Collapse all (JS only).
  Icon mode (folded sidebar, builder, design at >= 64rem): one icon per
  group, the active one highlighted; hover, focus or click shows a
  flyout of the group's links (labelled by `data-label`, kept inside the
  window, Escape closes and returns focus; `aria-expanded` follows the
  flyout). Groups without permitted links disappear. 375 px: the same
  groups in the off-canvas sidebar.
- B2 log in as a member (`src/lib/impersonation.php`, migration
  `018_impersonation`): permission key `impersonate` (10 keys; super
  admins always; existing admins are not granted it). Entry points:
  member page, "Log in as" row action in the members list, group edit
  screen ("Log in as this group" when the group has a login). GET
  `/admin/impersonate/{userId}` = confirmation (reason, "allow changes",
  "I understand" tick required for suspended and unverified accounts);
  staff accounts get a 422 refusal page without a form. POST starts:
  `impersonations` row (admin, user, reason, allow_changes, IP, start,
  expiry), audit `impersonate_start` (written as the admin before the
  switch), `session_regenerate_id(true)`, `$_SESSION['imp']` holds the
  admin id, the admin's session version, expiry (start + 1800 s, hard,
  never extended), return path and display name/number; the session user
  becomes the member (with the member's session version), CSRF token
  renewed, optional notice email (template `impersonation_notice`,
  setting `impersonation.notify`, default on). `current_user()` accepts
  a suspended member only while it is the impersonated account.
  `impersonation_guard()` runs in `public/index.php` before routing for
  every request: admin row missing / not staff / suspended / session
  version changed -> both sessions end (logged out, `/login`);
  expired -> back to the admin (flash); permission removed -> back to
  `/admin`; member gone or their own session version changed -> back to
  the admin. Then the rules: `/admin*`, data export, job post/edit
  forms, email-change confirmation and join/reset pages are 403 even for
  GET; every POST is 403 (default deny: password, email, deletion,
  preferences/consent/unsubscribe, likes, comments, reports, jobs,
  contact form, notice read marks, login) except `/impersonation/stop`,
  `/logout` and, with "allow changes", `/account/profile`,
  `/account/photo`, event register and registration cancel. The 403
  pages say why and to use "Return to admin". `audit()` records the
  admin as actor and the member in the new `audit_log.on_behalf_of`
  while impersonating (audit screen shows "as Name", CSV column "On
  behalf of"); member profile/photo saves now always write an audit
  entry, event registrations do while impersonating. Stop (POST + CSRF)
  regenerates the id, restores the admin's `user_id`/`sv`, audits
  `impersonate_end` with minutes and reason, and returns to the member's
  admin page (or `/admin` without the members permission). Logging out
  while impersonating ends both. Banner partial
  (`partials/impersonation_banner.php`) in the site and print layouts:
  fixed bottom bar, near-black with yellow (theme-independent),
  read-only/changes allowed and end time, hidden in print.
- B3 help centre: `Core\Markdown` (small CommonMark-like renderer:
  ATX headings with GitHub-style unique ids, paragraphs, nested tight/loose
  lists, fenced code, tables with alignment, blockquotes and `[!NOTE]`
  notes, rules, inline code, links, autolinks, images, emphasis; no raw
  HTML: every text fragment is escaped, links only http(s)/mailto/relative/
  #anchor (anything else, or a resolver refusal, renders as text), images
  only via the caller's resolver),
  `src/lib/help.php` (manifest of every guide in reading order with
  sections, link/image rewriting per mode admin/public/static, cache in
  `storage/cache/help/` keyed by file mtime/size + `HELP_RENDER_VERSION`,
  stale copies removed; search over h1-h3 sections, every term must
  match, heading hits weigh more, snippets returned as text parts and
  escaped in the template; contextual help map from admin paths to guide
  pages/anchors; static export). Routes: `/admin/help`,
  `/admin/help/search`, `/admin/help/images/{name}`,
  `/admin/help/{slug}` (staff only), `/help` and `/help/images/{name}`
  (setting `help.member_guide`: public (default) or members). Image names
  are allow-listed (`[a-z0-9][a-z0-9_-]*.(webp|png|jpe?g|gif)`, no SVG)
  and realpath-checked inside `docs/images`; served with `send_file()`.
  `help_link_insert()` (called by `render()` for admin pages with status
  < 400) puts a "Help" pill after the first `<h1>` of a `.page-head`; a
  unit test checks every admin GET route maps to an existing guide and
  anchor. Doc headings never take ids the layouts use (`main`,
  `sidebar`...). `/help` and Help links in the footer and account menu;
  `help` and `impersonation` are reserved page slugs. Site settings
  panel "Help and member support" (only saved when the form carries
  `support_panel`, so older forms leave the values alone).
- `bin/docs-html [folder]` -> `dist/docs-site/` (refuses folders outside
  `dist/`, empties it first): one HTML page per guide from
  `templates/help/static_page.php` with relative links, `docs.css`
  (light/dark), copied images, `.nojekyll`. `docs/docs-website.md`
  explains GitHub Pages via a `gh-pages` branch (worktree) or an Actions
  workflow (shown in the doc, not shipped active).
- Packaging: `docs/` ships again (help centre needs it) with
  `docs/.htaccess` (`Require all denied`); package test expects the docs
  and `bin/docs-html`; `dev-tools/htaccess-check.sh` probes
  `/docs/README.md`, a docs image, `templates/help/docs.css` and
  `bin/docs-html` as private paths.
- Docs: new `manager-guide/help-centre.md` and `docs-website.md`; first
  login (menu groups, folding, flyouts, own profile section), members
  ("Log in as a member"), users and roles (10 permissions), settings,
  audit log, email templates, how do I, member guide, both indexes and
  README. All screenshots that show the admin sidebar regenerated (89
  WebP, 5.1 MB; health and email-settings shots again from a neutral
  copy at `/Users/Shared/gather`, removed afterwards); new
  `admin-help`, `admin-impersonate`, `admin-sidebar-icons`,
  `member-impersonation`. `doc-shots.mjs` gained `hover`, `ctx` and an
  `imp` viewer.

**Addendum C (C1, C2, C4), 2026-10-30** (C3 direct messages: see below)
- C1 site icons (`src/lib/favicon.php`, `Site\Icons`): Site settings →
  "Site icon (favicon)" upload (PNG/JPEG/WebP, at least 512 × 512; stored
  as public media in folder `site`, setting `site.favicon_media_id`, counted
  in `media_usage()`). Without an upload: the site name's initial
  (accents stripped; `#` when the name has no Latin letter or digit) drawn
  with Lato Regular (`src/fonts/`, OFL, unmodified, fake-bold by drawing
  around a small circle, 2× supersampled) on the header logo tile colours
  (accent + accent ink, rounded 22 %). Files in
  `storage/icons/<16-hex signature>/`: `favicon.ico` (16/32/48, own ICO
  encoder: 32-bit BGRA BMP entries + AND mask), `favicon-32.png`,
  `apple-touch-icon.png` (180, opaque full square), `icon-192.png`,
  `icon-512.png`. Signature = hash of `FAVICON_VERSION` + source media (or
  initial + colours): `favicon_ensure()` regenerates on the next page view
  after a name/colour/icon change (temporary folder renamed into place, old
  sets removed), so no save hook is needed and existing installs get icons
  without a migration. Routes `/icons/{sig}/{file}` (immutable for the
  current signature, 1 h otherwise; file names allow-listed),
  `/favicon.ico`, `/apple-touch-icon.png` (1 day), `/site.webmanifest`
  (name, short name ≤ 12 chars, brand colour as `theme_color`, icons;
  versioned link). `favicon_head_tags()` in every layout (site incl. error
  pages and help, admin, bare = installer, print = card); the installer
  serves the default tile before a database exists (icon paths are let
  through the install gate in `public/index.php`). Fallback to the static
  SVG when GD/FreeType or storage fail (GD's built-in font when FreeType is
  missing).
- C2: admin sidebar header = site icon tile (`icon-192.png`) + site name
  (CSS ellipsis, `title` tooltip; full text stays in the DOM), titles were
  already "… · Admin · site name"; `Powered by Gather` footer line on admin
  pages. `mail_from_name()`: Email settings name, else `config.php` unless it
  is the old installer default "Gather", else the site name; the installer
  and `config.example.php` no longer write "Gather". The installer itself
  still says "Gather setup" (no site name exists yet).
- C4 data: `dev-tools/build-geo.php` (+ `geo-corrections.json`, raw dumps
  in git-ignored `dev-tools/geo-src/`) → `public/assets/geo/countries.json`
  (250 countries, phone codes, built-in labels for 14 countries, 450 time
  zones incl. old aliases such as Asia/Calcutta) + 227 per-country files
  (`a1` [[code, name]], `a2` {a1: [[code, name]]}, 1.4 MB total) +
  `src/geo/index.php`. Nigeria: 37 / 774 after corrections (see below).
- C4 storage (migration `020_locations`): `member_locations` (member_id,
  slot `residence|nationality|origin|cf<id>`, country_code/name,
  admin1_code/name, admin2_code/name, locality; PK member+slot; FK cascade;
  index slot+codes), `geo_custom_areas` (admin-added local areas, codes
  `x<id>`), `custom_fields.type` + `location`, `custom_fields.field_config`
  (JSON), `members.location_legacy`. A code is NULL when the level was typed
  (no list). `members.country/region/city/nationality` are kept as display
  snapshots, written from the validated locations
  (`member_location_snapshot()`), so lists, search, the old "region"
  audience and exports keep working.
- `migrate()` now also runs `migrations/NNN_*.php` files (return a
  `function (PDO): void`, run with the app loaded, recorded like SQL files).
  `021_locations_upgrade.php` converts existing members in batches of 500
  (skips members that already have location rows, so it is re-runnable):
  `geo_from_names()` matches names case/accent-insensitively, with aliases
  and demonyms ("UK", "England" as a country, "Nigerian", "Côte d'Ivoire"),
  " State"/"LGA"/"County" words ignored, and a UK nation typed as the region
  with no country implies GB. Unmatched values are kept as typed without a
  code; when anything did not match exactly the original four values are
  stored in `location_legacy` and shown under the location fields on the
  admin member page. Custom select fields are *not* converted
  automatically: changing a field's type to Location (Custom fields) runs
  `custom_field_location_convert()` (fixed country: match states, then an
  LGA unique within the country; otherwise "area, state, country" text)
  and reports matched/kept counts in the flash and audit entry.
- C4 forms: `geo_validate()` (codes must exist in the bundled data or
  `geo_custom_areas`; levels without a list → free text up to 120 chars;
  required levels; fixed country ignores posted input) used by
  `member_profile_validate()` (now returns `[profile, errors, locations]`)
  and `custom_fields_validate()` (third element: locations by slot; the
  stored value is the display text). Input names `<prefix>_country`,
  `_state`, `_state_text`, `_area`, `_area_text`, `_city`; prefixes `res`,
  `nat`, `origin`, `cf_<key>`. `partials/location_field.php` renders the
  lists for the current values; the level below appears once the level
  above is known; "Update the lists" (`_loc_refresh`, `formnovalidate`)
  re-renders (join) or PRG-redirects with the input kept (profile, admin
  edit) without saving. Labels: `geo_labels()` (built-in + "Location
  lists" overrides), origin labels from Membership settings, level-1
  suffix " of origin".
- `location.js` (module, no innerHTML): per-country JSON fetched once
  (versioned URL, Map cache, failures fall back to text inputs), admin
  areas from `/geo/custom.json?v=<geo.custom_version>`, type-to-filter
  `<input type="search">` (aria-controls, label) above selects with 15+
  options (countries keep their optgroups), label `for` switched between
  select and text input, refresh buttons removed. Country hint: browser
  time zone → country (GeoNames table), then the first
  `navigator.languages` region subtag, then the CDN header passed as
  `data-geo-header` (`CF-IPCountry`, `CloudFront-Viewer-Country`,
  `X-Country-Code`, `X-Vercel-IP-Country`; validated). The best guess goes
  under "Suggested" in every country select on the page; only the
  residence select is pre-filled, and only when two hints agree, the
  select is untouched and no text field of the form has a value, with a
  `role="status"` note. The server alone only adds the header country to
  "Suggested" (never selected).
- Admin: members list "Filter by location" (slot + cascade; `loc` =
  `slot|CC|a1|a2`, decoded against the whitelist and the data, never put in
  SQL) and a "Lives in" column; CSV export follows it. Audience type
  `location` (same encoding; label "Members by Origin: Ekiti (Nigeria)");
  `region` stays for saved audiences (hidden from the picker unless in
  use; validated against members' region snapshots). "Location lists"
  (`Admin\Locations`, super admin, Members group): per-country level names
  (setting `geo.labels`), states with bundled area counts, add a missing
  local area (duplicates of bundled/added names refused), remove while
  unused; audited. Membership settings: the "Regions" list is gone (the
  setting is ignored), new "Origin on the sign-up form" panel (setting
  `members.origin`) and "Location on the card" lines 1-2
  (`members.card_locations`; card shows location lines first, then
  "show on card" custom fields, two lines in total). Custom field form:
  Location type with levels, fixed country, labels and card level (members
  only).
- CSV: columns `nationality_code, nationality, country_code, country,
  region_code, region, city, origin_country_code, origin_country,
  origin_state_code, origin_state, origin_area_code, origin_area`;
  location custom fields add `cf_<key>_code` (`NG.54.2595346`). Import:
  codes win, names matched like the upgrade, unknown names reported with
  the CSV column name; update mode changes only the slots (and levels) the
  file has columns for.
- Demo: origin block on; demo members get residence locations. Dev site:
  origin on, Amara Okafor has origin Nigeria → Ekiti → Ado-Ekiti.

**Addendum C3: direct messages, 2026-10-30**
- Migration `022_messages.sql` (new tables only plus one column; nothing
  existing changes): `conversations` (kind `direct|group|announcement|team`,
  title, `pair_key` unique: `d:<low>:<high>` keeps one 1-to-1 per pair,
  `t:<member>` one Team inbox thread per member; `last_message_id/at`;
  Team inbox shared `team_read_message_id` / `team_notified_message_id`),
  `conversation_participants` (PK conversation+user, `part_role`
  owner|member, `last_read_message_id`, `last_read_at`,
  `notified_message_id`, `muted`, `left_at`), `messages` (plain-text `body`,
  `note_kind` for "Ada added Ben" lines, `attachment_media_id`, `edited_at`,
  `deleted_at` + `deleted_by` sender|moderator|account|retention,
  `updated_at` for polling edits; `sender_id` SET NULL on account deletion),
  `message_blocks`, `message_reports` (unique message+reporter, resolved_at/
  by, outcome kept|removed), `users.message_emails` (default 1). No reserved
  words; every GROUP BY lists its non-aggregated columns (checked under
  ONLY_FULL_GROUP_BY).
- `src/lib/messages.php` (`msg_*`; note PHP's sysvmsg extension owns
  `msg_send()`, so sending is `msg_post()`): rules in `msg_can_message()`
  (staff → anyone active; members/groups → members and groups when
  `messages.member_to_member` is on and the sender was verified ≥ 24 h ago,
  listed admins `messages.team_admins`, the Team inbox
  `messages.team_inbox`; blocks both ways; recipient must be active),
  `msg_recipient_search()` (members see only people they may message; no
  directory without a search term, only the listed admins), `msg_start()`
  (1 recipient → direct, reused; more or a title → group, name required, ≤ 20
  incl. sender; staff announcements ≤ 5,000, optional "everyone" = all
  active members and groups minus people who blocked the admin; team
  threads; 10 new conversations/day and 30 messages/10 min for members,
  staff unlimited; a race on the pair key falls back to the row the other
  request made), `msg_post()`, `msg_edit()` (own, 15 min), `msg_delete_own()`
  / `msg_blank()` ("Message deleted", attachment deleted),
  leave/add/remove people (owner or staff; owner role passes to the
  longest-standing member; returning/new people start with nothing unread),
  mute, block/unblock (staff cannot be blocked; a blocked direct
  conversation is hidden from the blocker: list, thread 404, badge),
  reports (participants, not own, once, 10/day), report context (the message
  ± 5), resolve keep/remove, digests, retention, export, account purge.
- Text: `msg_body_parts()` splits into text/link/br (http, https, www.;
  trailing punctuation and unbalanced brackets stay outside), rendered by
  `msg_body_html()` with `e()` and by JS with textContent; links get
  `rel="nofollow noopener noreferrer ugc"`. Bodies ≤ 4,000 characters,
  control characters stripped.
- Attachments: one image (JPG/PNG/WebP/GIF) or PDF ≤ 5 MB per message,
  `media_store()` as **private** media in folder `messages`.
  `media_can_view()` defers to `msg_attachment_can_view()`: uploader,
  active participants, Team inbox staff for team threads, `messages` staff
  only once the message was reported. Never in the media library, picker
  or admin search (`Admin\Media::find()` 404s them).
- Routes: `message_routes()` registers one set under `/account/messages`
  (members, inside `Account\Account::shell()`, which `page()` now wraps) and
  `/admin/messages` (all staff, admin layout); handler `Site\Messages`
  picks the context from the path. List (search names/titles/text, unread
  pills, preview), `/new` (recipient checkboxes; no-JS "Search" posts
  `_find`, PRG back with the input kept), thread (`?before=` paging of 50,
  `?act=edit|delete|report&m=` inline forms, so JS-built messages only need
  links), JSON `/{id}/poll?after=&since=` (new messages + earlier ones
  whose `updated_at` ≥ since), `/{id}/read`, `/unread`, `/recipients`,
  mute/leave/people/block/unblock/blocked. `Admin\Messages`: Team inbox
  (`/admin/messages/team`, thread, reply, poll, read; permission
  `messages`), reports (`/admin/messages/reports`, `/{messageId}` review
  page audited as `message_report_view`, POST keep/remove), settings
  (`/admin/settings/messages`, super admin: member-to-member, Team inbox,
  listed admins, retention 1-120 months or empty), staff email preference
  (`POST /admin/messages/preferences`).
- Permission key `messages` (11 keys). Sidebar group "Messages" (My
  messages for every admin, Team inbox and Reported messages with the
  permission, Message settings super admin). Top bar speech-bubble badge =
  own unread + unread Team inbox threads (`msg_admin_badge()`); account nav
  "Messages" pill; both refreshed every 60 s by JS. Bell and overview
  "Needs attention" count open message reports and unread Team inbox
  threads. Member admin page: "Send a message" (`/admin/messages/new?to=`).
  Reported messages are linked from the Comments guide; the comment queue
  itself is unchanged.
- `messages.js` (module, imported by `site.js` and `admin.js`, no
  innerHTML): live recipient search with checkboxes moved into "Chosen"
  and a status live region; composer sends with fetch + CSRF header (JSON
  reply; Ctrl/Cmd+Enter), appends the message; polling every 10 s, 30 s →
  2 min while the tab is hidden, exponential back-off to 2 min on errors,
  immediate poll when the tab returns; new messages from others are marked
  read with a POST only while the page is visible (and never while
  impersonating); messages are built from `<template id="dm-msg-tpl">`;
  `#latest` (list links) scrolls to the newest. CSS in
  `assets/css/messages.css` (tokens fall back from site to admin names;
  admin layout now prints `$extra_css`).
- Email: template `message_digest` (Community group, editable). Cron job
  `message_digests` (every 2 minutes): per participant and conversation,
  unread non-note messages from others older than 15 minutes and newer than
  `notified_message_id` → one queued email (`email_queue.kind = 'message'`,
  dedupe `msg:<conv>:<user>:<newest id>[:t]`), marker moved even when skipped;
  skipped for muted conversations, `message_emails = 0`, inactive accounts,
  blocked-hidden conversations and any suppression (bounces, complaints,
  unsubscribe). Team threads notify every active admin with `messages`
  (super admins included) who has notifications on. `mail_queue_run()`
  re-checks `kind = 'message'` rows at send time (`msg_digest_block_reason()`:
  suppression, preference, account, already read → `suppressed`). Member
  preference "Message notifications" on `/account/preferences` (members and
  groups); staff tick "Email me about unread messages" on My messages.
- Retention: cron `message_retention` daily 03:30 deletes messages (and their
  attachments) older than the setting; conversations left empty go.
- Privacy: admins only open conversations they are in (others 404), Team
  inbox threads (permission) and report review pages (audited). Impersonation:
  `impersonation_guard()` refuses every POST under `/account/messages` with
  a messages-specific 403 even with "allow changes"; the thread shows a
  read-only notice, no composer/actions, no read marks, and each thread
  view while impersonating is audited (`message_view`, on behalf of).
  Admin message actions are audited (start, send, edit, delete, report,
  mute, leave, people, block, team reply, report keep/remove, settings,
  preferences) without message text; member actions are not (not site
  administration). `Site\Messages::read` and `Admin\Messages::teamRead` are
  exempt in the audit-coverage test like `Inbox::read`.
- Export: `member_export()` adds `messages` (only the person's own sent
  messages: conversation id/type/title, text, attachment name, times) and
  `message_notifications`. `account_delete()` calls `msg_account_purge()`:
  own messages blanked (`deleted_by = account`; shown "Former member ·
  Message deleted"), their attachments deleted after the transaction, their
  Team inbox thread removed, pair keys released.
- Demo: `demo_seed_messages()` (admin ↔ Amara, Tom ↔ Amara, Tom's Team inbox
  question) runs with the demo content. Dev site: those plus a reported
  spam-like message from Tom (for the report screenshot).

**Addendum D: birthday notices for admins, payments, 2026-10-31**
- D1 birthday notices (`src/lib/birthdays.php`, `Admin\Birthdays`): setting
  `birthdays.notices` {daily, weekly, monthly, skip_empty, recipients
  members|chosen, chosen[]} (defaults: all on, skip empty, admins who manage
  members). `birthday_run()` sends the greetings as before, then the daily
  notice (today, plus the next 7 days as before), the weekly one on Mondays
  (Monday-Sunday) and the monthly one on the 1st (grouped "Week of 2 March",
  weeks start on Monday), all at the birthday hour. Idempotent per recipient
  and period through the queue's dedupe key (`bday:d:Y-m-d:<uid>`,
  `bday:w:o-WW:<uid>`, `bday:m:Y-m:<uid>`); the old `birthdays.digest.<date>`
  settings marker is no longer written. Lines: name, member number, day
  ("Sun 28 Feb (birthday 29 Feb, celebrated on 28 Feb this year)"), member
  admin link and `/admin/messages/new?to=` link; never year or age.
  Recipients with any suppression are skipped when queued, and queue kind
  `digest` is now an essential admin notice (`MAIL_ESSENTIAL_KINDS`:
  `mail_essential_block_reason()` = any suppression or an inactive account
  at send time). Templates `birthday_digest` (relabelled daily, gains
  `{count}`), `birthday_digest_weekly`, `birthday_digest_monthly`. Screens:
  Members → Birthdays (`/admin/members/birthdays`, members permission, month
  filter, CSV name/member_number/day/month, audited export), Members →
  Birthday notices (`/admin/settings/birthdays`, super admin). Overview card
  tabs Today / This week / This month (`?bday=`, counts in the labels, no JS
  needed); the bell counts birthdays today for recipients and gained a
  descriptive label/title (`admin_notification_label()`).
- D2 data (migration `024_payments.sql`, new tables only plus
  `users.payment_emails`): `payment_items` (kind, amount NULL = any,
  due date, status draft/open/closed, allow part, applies_to everyone/
  membership_type/location/members/nobody + value, include new members,
  counts as dues + covers until, reminders, maintained counters expected/
  collected/outstanding, batch state `charges_pending`/`charges_cursor`),
  `payment_charges` (unique item+member, amount, paid, waived + reason,
  `charge_status` unpaid/part/paid/waived, reminder stamps, former label),
  `payments` (the ledger: entry_type payment/reversal with unique
  `reverses_id`, amount in minor units, currency, paid_on, method,
  reference, payer, note, receipt media, status pending/needs_info/
  approved/rejected/withdrawn, recorded_by, reviewer, receipt number + code,
  former label; indexes status+created_at, member, item+status, reference,
  paid_on), `payment_events` (timeline of records and charges),
  `receipt_sequences` (per-year counter locked FOR UPDATE),
  `payment_admin_notices` (batched email marker per admin).
- Money (`src/lib/currency.php`): integers in minor units only; ISO 4217
  table (name, symbol, decimals: JPY/XOF 0, KWD/BHD 3), `money_parse()`
  (string arithmetic, symbol/code and thousands separators accepted, too many
  decimals refused), `money()`, `money_input()`, `money_words()` (English
  words with unit names for common currencies, "and NN/100" otherwise).
  Country → currency from GeoNames `countryInfo.txt` (`dev-tools/
  build-currencies.php` → `src/geo/currencies.php`). The installer's admin
  step has a currency select pre-filled by `currency_guess()` (CDN country
  header, then the Accept-Language region, else NGN). The currency is
  locked once any payment exists.
- Library (`src/lib/payments.php`): every write in `payments_tx()` (retries
  deadlocks 1213 and MariaDB 11's snapshot-isolation error 1020; settings
  are loaded before the snapshot). Lock order payment → charge → item.
  Charge changes go through `payment_charge_save()` which moves the item
  counters by the difference of `payment_charge_contrib()` (waived charge:
  expected = paid, outstanding 0). Approve: ledger apply, receipt number
  `RCP-<year>-<00000>` from the locked sequence (year of approval, site
  time), random 24-hex verify code, dues items set `membership_fee_status`
  = paid and move `card_valid_until` forward to "covers until"; a reversal
  back below paid sets it to due. Reversal = new approved negative entry
  (paid_on = day of reversal), original untouched. Admin-recorded payments
  are approved at once (pending when separation of duties is on). Waive /
  un-waive / change amount need a reason (charge timeline + audit).
  `payments_reconcile($fix)` recomputes charges then items (derived-table
  queries, ONLY_FULL_GROUP_BY safe); `bin/payments-reconcile [--fix]`;
  System health group "Payments" (counters, charge batches, currency).
- Charges: opening an item creates the first 500 charges in the request and
  the rest by cron (`payment_charges`, every minute, 20 s budget, keyset on
  members.id); re-opening with "join later" re-scans. Later joiners get
  charges on verification and on CSV import (`payment_charges_for_new_member()`).
  "Chosen members" items get charges from "Add members" on the item page;
  optional (nobody) items have no charges.
- Member side (`Account\Payments`, members only; groups 404, staff go to
  admin): `/account/payments` (what I owe with overdue badges and amounts
  waiting for confirmation, totals outstanding / paid this year, optional
  items, history by year, stacked table on phones), `/new` (`?charge=`,
  `?item=`, `?from=` = "same transfer" pre-fill reusing the receipt), POST
  (validation: date not future, not before 2000, method, part payments,
  receipt required setting; warnings for duplicates and overpayment need
  "save anyway"; an uploaded receipt is kept across that round trip as a
  signed `held_receipt` token bound to the user; unused held receipts are
  removed after a day), record page with timeline (admins shown as the
  reviewer label), edit/withdraw while pending or needs info (an edit of a
  needs-info record is the answer and returns it to pending), receipt
  page (print layout + `payments.css`, QR by the existing `card.js`),
  public `/verify-receipt/{code}` (valid / reversed / unknown, organisation,
  amount, date, initials; 60 checks per 10 min per IP; no-store, noindex).
  20 reports or edits a day per member (`rate_take`). Receipts are private
  media in folder `receipts` (`payment_store_receipt()`: JPG/PNG/WebP/GIF
  re-encoded, PDF as is, 5 MB); `media_can_view()` → `payment_receipt_can_view()`
  (owner's member account or `payments`); never in the media library.
- Admin side (`Admin\Payments`, permission `payments`, 12th key; sidebar
  group "Payments" with a pending count badge; bell counts pending reports):
  Pending queue (oldest first, keyset `?after=created_at|id`, 50 a page,
  receipt thumbnails, duplicate/overpayment warnings computed with one query
  per page, Approve / Reject with presets / Ask for info inline, bulk
  approve skips anything with warnings), review screen (`n`/`p`/`a`/`r`/`i`
  shortcuts in `payments.js`, next/previous pending, separation notice),
  reversal form, All payments (filters status incl. reversed/reversal, item,
  method, source, date range, member; search reference/receipt/name/number;
  keyset `?before=`; CSV streamed in batches of 1,000 with the spec's
  columns), Record a payment (member search, any open item), Dues and items
  (list with counters, `<progress>` bars, status counts by one grouped
  query), item form (amount/audience locked after opening), item page
  (tabs Unpaid/Part-paid/Paid/Waived with keyset paging and CSV, Remind
  unpaid with the count shown, Message unpaid = C3 announcement, add
  members, open/close/duplicate/delete draft), member payments page
  (charges with change amount/waive and their history, records, add a
  charge; linked from the member page), Reports (by item, month, method,
  YTD; CSV), overview card (pending, collected this month, top outstanding),
  Payment settings (super admin). Every POST: CSRF, audit, 303.
- Notifications: member emails are queued (transactional): approved (receipt
  link), rejected (reason), needs info (question), received (optional).
  Admin emails `payment_reported_admin` via cron `payment_notices` (every
  minute; at most one per admin per 15 minutes; per-admin switch
  `users.payment_emails` on the Payments page; kind `essential`, suppression
  respected). Reminders: cron `payment_reminders` daily 09:00, per item N
  days before (until the due date) and N days after, once per charge per
  stage (`reminded_*_at`), balance only, active members, suppression
  skipped; "Remind unpaid" at most once a day per charge (dedupe). Seven
  new editable templates in the group "Payments".
- Privacy: `member_export()` adds `payments` (charges, records with
  timeline); `account_delete()` calls `payments_account_purge()` inside its
  transaction (waiting reports withdrawn, records anonymised "Former member
  #<number>" with payer name cleared, unpaid charges with no records
  deleted, other balances waived "Account deleted"); cron
  `payment_retention` (daily 03:45) deletes former members' receipt files
  after the retention years. Impersonation: every POST under
  `/account/payments` is 403 with a payments message, even with "allow
  changes"; pages show a read-only note.
- Demo: `demo_seed_payments()` (run by `demo_seed()`, so `bin/demo` and the
  installer's demo content): this year's dues (counts as dues, due 31 Mar),
  a hall levy, a donation item, next year's draft; Amara and Priya's dues
  approved with GD-drawn placeholder "transfer confirmation" receipts, Tom's
  cash recorded by the admin, three pending reports, one rejected, one
  needing info; bank details text. GBP unless the installer already chose a
  currency (amounts scaled for NGN, KES etc.). The dev site was migrated and
  seeded the same way (GBP).

## Tests

`bin/check`: lint of every PHP file, `tests/run.php` (299 unit/DB tests after
the second security review) and `tests/smoke.php` (492 checks through
`php -S`). The second review added 21 unit/DB tests (most in
`tests/bounces_test.php`, plus `tests/admin_profile_test.php`, comment and
essential-notice tests) and 10 smoke checks.
Addendum A6 added `tests/design_test.php` (6 tests) and
`tests/smoke_design.php` (45 checks); builder/smoke counts updated for 29
section types and 5 themes.

After the Addendum C security review fixes: `bin/check` = lint + **383
unit/DB tests** + **655 smoke checks**, green under both sql_modes
(MariaDB's own and MySQL 8's default set globally, restored afterwards).

Addendum D (2026-10-31): `bin/check` = lint + **403 unit/DB tests** +
**724 smoke checks**, all green with the local MariaDB's sql_mode and again
with MySQL 8's default sql_mode set globally (restored afterwards to
`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,
NO_ENGINE_SUBSTITUTION`). New: `tests/birthdays_test.php` (6: defaults,
weekly on Mondays only and once per ISO week with the right recipients and
links and no birth year, monthly on the 1st grouped by week with 29 Feb on
28 Feb in 2027 and on 29 Feb in 2028, daily skip-empty and switches,
chosen recipients and suppression at queue and send time, dashboard
periods) and `tests/payments_test.php` (14: money parsing/printing/words
incl. 0 and 3 decimals, 12th key, batched charge creation and later
joiners, validation and duplicate/overpayment warnings and the "same
transfer" receipt, approve/reverse invariants with fee status and card date
and reconcile finding and fixing drift, reject/info/edit/withdraw and the
member timeline without admin names, emails incl. 15-minute batching,
separation of duties/recorded payments/waive/amount, receipt numbers from
24 approvals in 4 parallel PHP processes unique and gap-free, private
receipts and EXIF stripping, account deletion anonymisation and retention,
reminders before/after once per stage, reports under ONLY_FULL_GROUP_BY,
verify lookup). `tests/smoke_addendum_d.php` (69 checks through php -S: D1
list/CSV/settings/overview tabs/bell/permission; installer currency guess
from CF-IPCountry and Accept-Language; item create/open/lock, member report
without and with receipt, escaping, receipt file access for owner/other
member/visitor/library, 404 for other members' records, duplicate warning
with the kept receipt and token binding, queue/bell/sidebar count, admin
email, review screen, 419 without token, approve with receipt number and
email, printable receipt and words, verify page initials only, ask for
info/answer/reject with preset, reversal and invalid receipt, reconcile,
recorded cash setting fee status and card date, bulk approve, charge
change with reason, filters, CSV columns, item page/CSV/remind once a
day/message unpaid, reports and CSV, duplicate for next period, settings
with currency lock and sanitised bank details, impersonation read-only,
export, overview card, member 403, health). Updated: permission counts
(12), the matrix rule for `/admin/payments`, sidebar groups (9), health
groups, help map.

D visual and accessibility checks (dev site, Bold theme): screenshots of
every new screen at 1280/1366 and 375 px (queue reworked to full width,
mobile history table stacked, long buttons wrap); no horizontal overflow.
axe-core 4.11 (`dev-tools/audit.mjs`): 64 page runs (public verify page
valid and unknown; member payments, report form, record, edit, receipt,
privacy; admin overview with birthday tabs, pending queue, review of
pending/approved/needs-info, receipt, all payments, record (search and
form), items, new item, item page, item edit, member payments, reports,
payment settings, birthdays, birthday notices, member page; 1366 and 375 px)
plus admin dark mode on all 16 admin payment/birthday screens: **0
violations of any impact**; the only console errors are the expected 404 of
the unknown-receipt check. The receipt printed to PDF (Chrome, A4) is one
page; toolbar and banner hidden.

Addendum C3 (2026-10-30): `bin/check` = lint + **373 unit/DB tests** +
**647 smoke checks**, all green with the local MariaDB's sql_mode and again
with MySQL 8's default sql_mode set globally (restored afterwards to
`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,
NO_ENGINE_SUBSTITUTION`). New: `tests/messages_test.php` (18: 11th key,
who may message whom incl. 24 h rule/setting/blocks/status, recipient
search, pair reuse/group name/20 cap/announcements, everyone announcement,
Team inbox incl. shared read and switch-off, escaping and links, rate
limits, unread/read/mute/block hiding/search, edit window and delete,
leave/add/remove/owner hand-over, reports with ±5 context and keep/remove,
private attachments, digests (15 min, once, preference, mute, suppression,
read-before-send, Team inbox admins), retention, export and account
deletion, impersonation read-only, media library), and
`tests/smoke_addendum_c3.php` (53 checks through php -S: no-JS start/search
PRG/read, escaping, 404 for outsiders, JSON send/poll/edit polling, 422 and
419, edit/delete, attachment access for participants/outsiders/visitor/
super admin and library exclusion, report queue/audited review/remove, Team
inbox reply and shared read, permission split, member page link and
preselect, 24 h rule, settings incl. validation, block/unblock, group and
leave note, digest email through the queue, preference, export, overview
cards, contextual help). Updated: permission counts (11), the matrix rule
for `/admin/messages` (own messages = all staff; team/reports =
`messages`), audit exemptions, sidebar group expectations (8 groups).

C3 visual and accessibility checks (dev site, Bold theme): screenshots of
the admin list, thread, new message, Team inbox thread and the member list,
thread and new message at 1440 and 375 px, plus member pages without
JavaScript; no horizontal overflow. Two headless browsers (admin and
Amara) on one thread: the member's message appeared without a reload for
the sender, reached the admin by polling after 9.9 s, links rendered, HTML
shown as text, reply delivered the other way, no console errors. axe-core
4.11 (`dev-tools/audit.mjs`): 34 page runs (`/account/messages`, a thread,
new with results, blocked, preferences, a thread with the report form;
admin My messages, thread, new, Team inbox list and thread, reports,
settings, blocked; 1366 and 375 px, admin dark mode): **0 violations of
any impact**, no console errors.

Addendum C (2026-10-30): `bin/check` = lint + **355 unit/DB tests** +
**594 smoke checks**, all green, both with the local MariaDB's sql_mode and
with MySQL 8's default (`ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,
NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,
NO_ENGINE_SUBSTITUTION`, set globally for the run and restored). New:
`tests/locations_test.php` (14: Nigeria 37/774 and the corrections, UK
nations, time zone table and file flags, alphabetical countries, labels and
overrides, validation of every level, free text, fixed country, profile
snapshot, the 021 upgrade on typed values incl. legacy copy and re-run,
matching, admin-added areas, location audiences/filters incl. an injection
attempt, ID card lines, CSV export/import/partial update, Location custom
field validation and conversion, CDN hint, migration order and enum),
`tests/site_icon_test.php` (3: ICO entries and DIB headers, PNG sizes,
transparent corners, tile colour, opaque Apple icon, regeneration on name
and colour change, initial fallback, head tags, manifest, upload rules,
media usage, sender name), `tests/smoke_addendum_c.php` (39 checks: icon
links on 9 page types, cache headers, 404 names, ICO/Apple/manifest, upload
too small / ok / back to the tile, sidebar name and tile, titles and
"Powered by"; sign-up fields, Suggested from `CF-IPCountry`, no-JS refresh
for states and LGAs, origin settings validation, wrong code 422, sign-up
storing codes and names, profile refresh/save, filters, CSV, admin edit,
location campaign audience, location lists add/labels/delete,
`/geo/custom.json`, Location custom field, members-only rule). The
permission matrix covers `/admin/locations` (super admin) and the CSRF
enumeration the new POST routes.

Addendum C visual and accessibility checks (headless Chrome, Bold theme,
dev site): `/join` at 1440 px (time zone Africa/Lagos, en-NG: Nigeria
suggested and pre-filled with the note) and 375 px (Europe/London, en-US:
United Kingdom suggested, not pre-filled); choosing Nigeria in the origin
block lists 37 states labelled "State of origin", Ekiti lists 16 LGAs
labelled "Local Government Area", "ek" filters the state list to Ekiti; no
horizontal overflow, no console errors. Admin members list with a location
filter, Location lists, Site settings icon panel and member page at 1440
and 375 px (fixed an overflow of the country picker on Location lists at
375 px). The icon itself was checked as images (512 px tile, ICO decoded by
macOS `sips`) and by HTTP on every page type; a headless browser has no
tab strip, so the tab itself was not photographed. axe-core 4.11
(`dev-tools/audit.mjs`, which now takes `MEMBER_PAGES`): 44 page runs (`/`,
`/join`, `/login`, `/help`, a 404, `/account`, `/account/profile`,
`/account/card`, admin overview, members, members with a location filter,
member page, Location lists NG and GB, settings, membership settings,
custom field new/edit, a campaign, new notice; 1366 and 375 px, admin dark
mode): **0 violations of any impact**.

Addendum B (2026-10-26): `bin/check` = lint + **329 unit/DB tests** +
**548 smoke checks**, all green; after the Addendum B security review
fixes **337 unit/DB tests** and **555 smoke checks**, all green. New: `tests/impersonation_test.php` (16:
10th permission key, staff refused, session switch with the admin kept
apart, audit entries and the impersonations row, notice email on/off,
nested refused, confirmation for suspended/unverified, every restricted
route 403 read-only and the allow-changes set, on-behalf-of audit,
return, 30-minute expiry, revoked/suspended/demoted admin logs everyone
out, permission or member removed, logout ends both, banner), 
`tests/help_test.php` (14: Markdown escaping, unsafe link schemes,
resolver-only images, unique GitHub ids and reserved ids, lists/tables/
notes/emphasis, manifest = docs files, every link/anchor/image in docs/
resolves, per-mode link rewriting, image name allow-list, cache reuse and
rebuild, search, a help page for every admin GET route, static export
with every relative link checked, B1 nav groups by permission and active
group), `tests/smoke_addendum_b.php` (54 checks through php -S: sidebar
markup and permission filtering, help pages/search/escaping/images/
refused paths/contextual links, member vs visitor access and the
members-only setting, impersonation start with session-id change, banner,
notice email, audit, 14 restricted routes 403 with nothing changed,
stop 419 without token then 303 with another new session id, allow-changes
profile edit logged on behalf, revoked admin session, logout, group
entry point). The permission matrix (now 10 keys + none) and the CSRF
enumeration cover the new routes automatically; the audit-coverage test
exempts `Admin\Impersonation::start` (its audit entry is written by
`impersonation_start()`). Package test: `docs/` and `bin/docs-html` must
ship. `dev-tools/htaccess-check.sh`: all Apache checks pass, incl. the
docs paths.

Addendum B visual and accessibility checks (headless Chrome, Bold theme on
the dev site): 1440 and 375 px screenshots of the members list, member
page, confirmation screen, help centre page and search, all groups
expanded / collapsed, icon mode with hover, keyboard focus (Tab into the
flyout, Escape closes it, focus back on the icon, aria-expanded false) and
the builder flyout, the off-canvas sidebar, impersonated dashboard, home
(with the open mobile menu, banner stays on top), card, 403 page and
"Return to admin", `/help` and its search; no horizontal overflow, no
console errors; without JavaScript every group list is open and no toggle
shows. axe-core 4.11 (WCAG 2.0/2.1/2.2 A+AA + best practice):
`dev-tools/audit.mjs` on 52 page runs (public `/`, `/help`, `/help?q=`,
`/events`, member pages, 17 admin screens incl. members, member page,
both confirmation states, help index/guides/search with and without
results, settings, audit, users, group edit, radio, builder, design; 1366
and 375 px, admin dark mode) plus 31 runs of interactive states (all
groups expanded/collapsed, icon mode, hover and keyboard flyouts, off-
canvas, six pages while impersonating at 1440 light/dark and 375 px):
**0 violations of any impact**.

A6 visual, accessibility and performance checks (2026-10-25, Bold theme
on the dev site, headless Chrome via the suite's playwright-core):
- Screenshots (`dev-tools/shots.mjs`, 1440 and 375 px, one image per
  screenful plus full-page): home, about, membership, news detail, events,
  event detail, gallery, leaders, radio, join, login, member dashboard, ID
  card, admin dashboard, builder and section picker, open mobile menu,
  each theme's home page; also checked with JavaScript disabled and with
  reduced motion.
- No horizontal overflow on 16 public pages at 360, 390, 768, 1024, 1280
  and 1920 px (a 21:9 + min-height image overflowed at 768 px; fixed).
- axe-core 4.11 (WCAG 2.0/2.1/2.2 A+AA + best practice, after scrolling so
  revealed content is tested): 82 page runs (26 public pages, member pages,
  10 admin screens incl. builder and design, 1366 and 375 px, admin dark
  mode): **0 violations of any impact**; plus 29 runs per theme for Civic,
  Heritage, Harvest, Monochrome and Bold: 0 serious/critical (fixed on the
  way: crimson accent text on dark bands, partner names on soft tints).
- Lighthouse 12.8 mobile (dev server with gzip, see Performance): home
  95-98 performance (3 of 4 runs 98; LCP 2.3-2.9 s, CLS 0, TBT 0), news
  detail 99, event detail 99, events 99, membership 99, join 99, gallery
  98; accessibility, best practices and SEO 100 on all of them. Desktop
  home 100/100/100/100 (CLS 0.002).
Addendum A added `tests/optin_test.php` (A2), `tests/bounces_test.php`
(A5: classification table, tags, every DSN/ARF fixture in
`tests/fixtures/bounces/`, suppression rules, SMTP-time rejections through
`tests/fixtures/fake_smtp_server.php`, IMAP (implicit TLS and STARTTLS) and
POP3 (STLS) polling against `tests/fixtures/fake_mail_server.php` with a
certificate generated per run, webhooks with real HMAC/RSA/ECDSA
signatures and the fixtures in `tests/fixtures/webhooks/`, hostile SNS
certificate URLs, DNS with an injected resolver, throttling, health,
suppression clearing) and `tests/smoke_addendum.php`; the A1 comment
tests were rewritten.
The review fixes added 57 unit/DB tests and 11 smoke checks (install token,
site address and hidden DB errors in the installer, sign-up without login,
identical answer for an existing address, opt-in contact confirmation and
its per-address limit, manual backup naming); counts per phase below are
as they were when each phase was finished. Phases 1-2 coverage as
before (router, escaping, CSRF, sanitiser, auth, lockout, permissions, uploads,
content types, events, menus, search, feeds, installer, cron). Phase 3 adds:
every section type rendering with defaults, hidden sections, schema validation
(required, max, select, number range, repeater min/max, media, unsafe URLs,
rich text sanitising), section list repair, embed allow-list, autosave/draft
session reuse, publish, restore, pruning to 20, optimistic lock ("edited by X
at hh:mm"), starter and saved templates, page form keeping search text, WCAG
contrast maths, theme defaults passing AA, design tokens and CSS, celebrants
opt-in + 29 Feb, footer widgets, form guard. Phase 4 adds: join validation,
custom field rules, number building/format checks, sign-up → verify → active
+ number, sequential/per-year/never-reused numbers (also after deletion and a
counter reset, and skipping hand-typed numbers), group sign-up/verify/suspend,
purge after 14 days, card valid/expired/invalid after regenerate/suspended,
private photo access, deletion anonymising, export, free-first-N, CSV import
and export, rate limit, router quantifiers. The smoke test exercises the
builder JSON API (save, 409 conflict, 419 without token), preview, publish,
restore, templates, new page from a starter, Design save with contrast
warning and reset, header/footer, the contact form (too fast, honeypot,
stored + 2 emails), all four theme stylesheets, the full join → email link →
verify → dashboard → card → print → public verify flow, regenerate/expiry on
the verify page, photo access (visitor 404, owner/staff 200), admin members
list/filters/edit/notes/password link/CSV export/import/bulk sheet, custom
fields, settings validation, account pages, cancel registration (own only),
data export, deletion request and admin removal, group registration, and
403s for a limited admin and a member.

Phases 5-6 add 25 unit/DB tests (`tests/comms_test.php`, `tests/radio_test.php`;
146 in total) and 95 smoke checks (`tests/smoke_comms.php`; 325 in total):
SMTP through a local test SMTP server (PHPMailer conversation incl. AUTH and
custom headers), sealed SMTP password, template placeholders (all §5 ones),
overrides and unknown-placeholder rejection, retry queue for failed
transactional mail, unsubscribe token forgery, suppression and opt-in again,
audience resolution for every audience type with preferences/suppression/
dedupe, block validation/sanitising and rendering, queue batching with the
per-minute limit, crash recovery and no duplicates, retries then failure,
scheduled campaigns, notices (audience, read tracking, single email copy),
birthday idempotency (same day, next year), digest window, 29 Feb in leap and
non-leap years, `daily_at` cron, job validation/expiry/lifecycle/visibility/
trust, likes uniqueness, comment moderation, reply depth, edit window,
reports and reply email, repeat expansion across DST, overlap validation
(repeats, self-overlap, back-to-back), playlist resync refusal, now-playing at
slot starts/ends, inside playlists, loop alignment and wrap, loop cut short by
a show, offline with next show, station off, repeat rules in local time. The
smoke test drives every new screen through `php -S` (settings + test email,
template edit/reset, campaign create/autosave/blocks/preview/test/send/batch/
log, unsubscribe GET/POST/one-click, notice publish/read, inbox reply, job
post/approve/report/expire/public, likes JSON + CSRF, comment pre-moderation/
approve/reply email/edit window, radio page/API shape/byte ranges, upload with
and without duration, schedule overlap, station off) and 403s for a limited
admin and a member.

Visual checks for phases 5-6 (headless Chrome via the suite's playwright-core,
1440 and 375 px, no horizontal overflow on any of them): campaign list and
editor, email render (campaign and transactional, desktop and phone width),
template editor, admin jobs/comments/inbox/overview, radio library and
schedule, job board and detail, account home/notices/jobs, post with
comments, news cards with counts, downloads with likes, /radio before and
after "Tune in", home mini player, video programme in the player. Two
separate browser contexts tuned in 1.7 s apart stayed 0.16 s apart over 12 s
(each within 0.2 s of the computed live position); an audio-to-video slot
boundary swapped elements and played within 10 ms of the live position.

Visual checks (headless Chrome, 1440 px and 375 px): home, contact and
membership builder pages, builder editor (list, settings form, picker),
Design screen with live theme switch, /join, account overview, ID card
(screen, PNG render, CR80 print, A4 sheet), verify page, admin members list
and edit. No horizontal overflow at 375 px on the public and account pages.

Phase 7 adds 28 unit/DB tests (`tests/admin_test.php`, `tests/system_test.php`,
`tests/profile_test.php`; 174 in total) and 67 smoke checks
(`tests/smoke_admin.php`; 392 in total): last-super-admin rule (demote,
suspend, suspended super admins do not count, promote back), staff
validation, invitation link lifetime, suspended session dropped, permission
keys, audit fields/filters, static audit coverage of every admin POST route,
SQL dump -> drop every table -> restore with identical `SHOW CREATE TABLE`,
row counts and `CHECKSUM TABLE` (gzip and plain, with quotes, backslashes,
semicolons, newlines and emoji in the data), SQL splitter, ZIP validity
(ZipArchive consistency check and `unzip -t`, normal and forced Zip64),
uploads zip contents, retention, the backups cron job, health checks, stale
cron, overdue items, lazy publishing, analytics allow-list/CSP, email
change flows, logo purge, password-confirm limit. Smoke: Users & roles
through HTTP (invite email -> set password -> scoped access, permission
change, suspend logs out, own role/status ignored, second super admin
demotes and promotes), audit screen/filters/CSV and entries for every area
the smoke test touched, backups (419 without token, gzip dump downloaded
over HTTP then restored into gather_test with identical checksums, uploads
zip, store/download/delete, schedule validation), health page, **permission
matrix over every admin route** (each of the 8 keys plus an admin with
none: every admin GET answers 403 exactly outside that key's area and every
denied admin POST answers 403 with a valid token; members get 403 and
visitors are sent to /login on every admin page), **CSRF enumeration**
(every POST route of the app answers 419 without a token, logged in or
not, and with wrong form/header tokens; the only exemption is the signed
RFC 8058 unsubscribe, which still refuses a forged token), email change over
HTTP, analytics/cookie banner and security headers.

Accessibility and performance (phase 7, headless Chrome 141 via the suite's
playwright-core; tools in `dev-tools/`, never deployed):
- axe-core 4.11 with WCAG 2.0/2.1/2.2 A+AA and best-practice rules: 78 page
  runs (home, news list and detail, event list/calendar/detail, join, radio,
  gallery, leaders, downloads, FAQ, login, jobs, member dashboard, ID card,
  email and password; 20 admin screens incl. users, audit, backups, health,
  members, member edit, settings, posts, post form, builder, design, menu,
  media, campaigns, radio library and schedule, inbox, events) at 1366 px
  and 375 px plus admin dark mode: **0 violations of any impact** after the
  fixes (admin "View site" and profile menu unnamed on phones; collapsed
  sidebar hid link names; accent button contrast in system dark mode;
  scrolling tables not keyboard-reachable; `.sr-only` text in tables caused
  horizontal page overflow on phones; top bar outside landmarks; nested
  complementary landmarks). No horizontal overflow, no console errors.
- Lighthouse 12.8 (local `php -S`, so no gzip and no cache headers; Apache
  adds both through `.htaccess`): mobile home 96, news detail 96, event
  detail 97, join 97, dashboard 97, ID card 95 performance; accessibility,
  best practices 100 everywhere; SEO 100 on public pages (66 on account
  pages, which are `noindex` on purpose). Desktop: 100/100/100/100 on home,
  news and event. Remaining hints: render-blocking theme.css + site.css
  (13 KB gzip for site.css), ~60 KB unused CSS per page (one shared
  stylesheet), compression/caching (server config). Images: WebP 400/800/
  1600 with srcset/sizes, below-the-fold images `loading="lazy"`.

## Interpretations of the spec

- "All content types have title, slug, summary, body…": applied in full to
  posts, events, albums, downloads and pages. Leaders, awards, FAQs, branches
  and groups use their natural fields (name/recipient/question as the title,
  bio/citation/answer/description as the body) plus status and order.
- Post categories: each category belongs to one of the three public lists
  (news/blog/projects); its posts appear there and use that URL prefix
  (`/blog/{slug}`); extra categories filter the list with `?category=`.
- Awards have an "award name" field (e.g. Volunteer of the Year) in addition
  to year, recipient, photo, citation, order.
- Page visibility "hidden" = only staff can open it (not listed, not in search
  or the sitemap); "members" shows a log-in prompt (403) to visitors.
- Event "today" includes multi-day events that span today; "past" uses the end
  time. Calendar weeks start on Monday.
- Members-only downloads are listed for visitors with a lock and a log-in link.
- Admin users and permissions: Users & roles screen (phase 7) or `bin/make-admin`.
- Theme previews: `themes/<name>/preview.png` (spec layout) served by a small
  route (`/theme-preview/{key}.png`) because `themes/` is not web-reachable.
- Builder: Publish also publishes a draft page (status draft -> published);
  scheduled pages stay scheduled. A page created from a template goes live with
  its sections immediately (according to its status). Autosave keeps one
  revision per editing session so "last 20 revisions" are meaningful versions,
  not keystrokes. The builder needs JavaScript (a noscript message points to
  page settings and the history list); classic text pages work without it.
- "Feature/columns (2-4 cards)": read as 2-4 cards per row; up to 8 cards.
- Embeds: X/Twitter timelines need X's own script, which the strict CSP does
  not allow, so they render as a link card. Facebook page timelines use the
  iframe plugin (`www.facebook.com` added to `frame-src`).
- Radio player section: off-air state until phase 6 creates the radio tables;
  the "Listen live" header button follows `radio.enabled` (phase 6).
- Fonts: "curated Google Fonts list or self-hosted" -> seven OFL Google fonts
  self-hosted from the Fontsource packages (no external requests, CSP stays
  `font-src 'self'`) plus three system stacks.
- Design: the admin adjusts brand and accent; the other shades (strong/soft,
  readable inks, link colour) are derived and pushed to AA where possible. The
  contrast warning does not block saving (spec: "warn").
- Join: "full name" is collected as first + last name (the members table has
  both). Required: name, birthday day+month, country of residence, photo,
  email, password, consent; the rest is optional. Region and gender options
  are settings. After sign-up the visitor is sent to the log-in page with a
  "check your email" message; they are logged in when they confirm the
  link (or can log in with their password to see "check your email" and
  resend). An address that already has an account gets the same answer on
  screen and an "already have an account" email instead (review fixes S4/S7).
- Verification links work for 14 days (the purge window) and need a click on a
  confirm button, so mail scanners that prefetch links do not verify accounts.
- Custom field "visible to members" = asked at sign-up and editable by the
  member; otherwise the field is admin-only (edited in the Members screen).
- The number sequence restarts each year when the format contains a year
  token; without one it is a single running sequence. The year is the year of
  verification (site time zone). Imported numbers are reserved too.
- "Free for the first N": fee status `free` for the first N verified members,
  then `due`; admins can set paid/waived.
- Groups get a group ID and a dashboard but no QR card (§4.3 describes member
  cards). Member "valid until" defaults to 12 months (setting).
- Member photos are private media (owner + staff); the public verify page
  shows the photo through a route that re-checks the card code. Card
  background and signature are members-visible media.
- Deletion: members request it (password confirmed); an admin confirms by
  removing the member. Imported members get a random password and use "Forgot
  password" (the optional welcome email says so).

- Bulk email honours preferences strictly: members get campaigns and notice
  copies only with "News and event updates" on (it is opt-in at sign-up);
  unsubscribed addresses are skipped for everyone (groups, admins, event
  guests have no preferences, only the suppression list). Transactional
  emails ignore both. The editor shows how many are left out.
- Audience "a region/branch": members have a region but no branch field, so
  the audience is by region; "birthdays this month" uses the month at
  queue time (site time zone).
- Campaign content is rendered once when queued, so every recipient gets the
  same latest posts/events; only `{first_name}` and the unsubscribe link vary.
- The email-preview responses get their own CSP (`style-src 'unsafe-inline'`,
  no scripts) because emails need inline styles; the rest of the site keeps
  the strict CSP.
- Comments (names of members) are shown to logged-in active members only;
  visitors see the counts and a log-in prompt. Likes on downloads are
  labelled "Useful". Members may delete their own comments.
- Notice email copies are sent once, at first publish. Viewing a message or a
  notice marks it read through a POST from JavaScript (GET never changes data).
- Job "trusted member" is not defined in the spec: here it means at least one
  approved job and no rejected one.
- Radio repeats keep the local wall-clock time (site time zone) across DST;
  boundaries are compared in UTC. Slots are at most 24 h and need a known
  duration; slot length is the media or playlist length rounded up to whole
  seconds. The loop is aligned to the Unix epoch so every listener hears the
  same position; it is cut short when a show starts. `next.type` is
  `scheduled` (next show or next item of the current playlist) or `loop`.
  `server_time` is ISO 8601 UTC with milliseconds; `media`, `offset` and
  `remaining` are null when off air.
- "Cacheable for 1 s" = `Cache-Control: public, max-age=1`; the player fetches
  with `cache: 'no-store'` so its latency compensation stays exact.
- Radio media are served by PHP (`/media/{id}/{name}`) with byte-range support
  rather than as static Apache files, because originals live outside
  `public/`.

- Users & roles: the screen manages staff only (super admins and admins);
  members/groups stay in Members. An admin login cannot reuse a member's
  address (one users table, one role per account). Super admins hold no
  permission rows. "Demote" = super admin -> admin; there is no account
  deletion for staff (suspend instead), so the audit trail keeps its names.
- Audit log: summaries are short text (255 chars), not before/after diffs;
  exports and backup downloads are logged too (GET downloads write a log
  row, the only GET side effect). Builder autosaves log once per editing
  session; campaign autosaves (JSON) are not logged, form saves are.
- Backups: "download DB dump + uploads zip" = two downloads (SQL gzip, ZIP);
  restore is a CLI step (`bin/restore`), not a web button, so a wrong click
  cannot overwrite the live site. Scheduled backups use the same cron
  dispatcher (`daily_at`).
- Cookie banner: shown only when the chosen provider sets cookies (GA4);
  cookieless providers (Plausible, Fathom) load without a banner. The
  allow-list is fixed in code (`src/lib/analytics.php`).
- Email change: members and groups on /account/password; staff on their own
  /admin/profile (added after the docs were written), or by a super admin in
  Users & roles.

- Addendum A1: comments waiting for approval at upgrade time are published
  (the new rule); the 3-report auto-hide counts open reports from distinct
  active member/group accounts at least 7 days old and never hides staff
  comments (second security review; they wait in the Reports queue).
- Addendum A2: "unsubscribed-from-all" = clicked the unsubscribe link (an
  `unsubscribe` suppression row); switching news emails off in the
  preferences does not stop essential notices. Essential is a flag on the
  campaign, not an audience; any audience can be used. Duplicating a
  campaign does not copy the flag. The opt-in card is not shown to groups
  (no members row).
- Addendum A5: "delivered" in the logs = handed to our relay with no
  bounce reported since (a complaint still counts as delivered). Soft
  bounces at SMTP time count towards the 3-in-30-days rule only once the
  retries are exhausted; asynchronous DSNs with `Action: failed` and a 4.x.x
  status count at once; `Action: delayed` never. A block pauses the whole
  campaign (spec), the blocked recipient can be retried after resuming
  ("Retry failed"); bounced recipients never. Since the second security
  review a block reported through the bounce mailbox pauses only when 3
  recipient domains report blocks for the campaign. Admins may clear bounce
  suppressions and complaints that came by email (arf/dsn/review);
  unsubscribes and provider-webhook complaints are lifted only by the person
  opting in again. SES requires a topic ARN allow-list before the endpoint
  is enabled.

- Addendum B1: "use the current grouping as the base" -> the six old
  groups plus Community (jobs, comments, split from Members); Groups,
  Custom fields and Membership settings moved to Members, Email settings
  to Communications, so each topic is in one place. The active group
  always opens on page load, even if the user folded it earlier (spec:
  "expanded automatically"); remembered states apply to the other groups.
- Addendum B2: `impersonate` stands alone (the spec names only that key);
  the docs recommend giving it with Members so the admin can find people.
  Event *registration* is treated like registration cancel (allowed only
  with "allow changes"), and the contact form and notice read marks are
  blocked too (read-only community actions). The notice email is sent at
  the start. "Never extends the admin's own session lifetime": Gather has
  no absolute session lifetime (idle limit 8 h via the session GC); the
  30-minute limit is hard (from the start, never refreshed), the admin's
  session version is checked on every request, and the admin's session
  continues unchanged afterwards. Unverified accounts need the same
  confirmation tick as suspended ones (the spec allows them "for support"
  but also says "unless the admin confirms").
- Addendum B3: `/help` shows the member guide only (manager and install
  guides stay staff-only in the app and public on GitHub/the static
  site). Links from a guide to files outside `docs/` render as text.

- Addendum C1: "brand colour" for the default icon is read as the colours
  of the header logo tile (accent + its ink), since the spec also asks for
  "the same style as the header logo tile"; the manifest's `theme_color`
  is the brand colour. "Stored as public media": the uploaded source is a
  public media item; the generated files live in `storage/icons/` and are
  served by PHP with long-cache versioned URLs (the uploads folder only
  serves WebP).
- Addendum C2: the installer keeps "Gather setup" (there is no site name
  yet); the top bar already showed the site name and keeps it.
- Addendum C4: "each level optional per form" = levels and required levels
  are configurable per use (residence: country required at sign-up,
  optional for admins; nationality: country only; origin and Location
  custom fields: 1-3 levels, required 0-3). Location custom fields are for
  members only (groups keep their typed country). The origin block is off
  by default on new installs (on in the demo). Existing "origin" custom
  fields are converted when the super admin changes their type to Location
  (an automatic guess on a live site could pick the wrong country); the
  answers are never dropped. Admin-added areas exist only at the second
  level (spec: "add missing local areas"); a country without first-level
  lists uses typed text. The country hint pre-fills only when two
  independent hints agree ("confident"). Location lists is a super admin
  screen like Custom fields and Membership settings.

- Addendum C3: "members" includes group accounts (both can message and be
  messaged). "Choose which admins appear as recipients (or a shared Team
  inbox)" = both options, independently switchable: the Team inbox (on by
  default) and a list of named admins (empty by default); unlisted admins can
  still message members, and members can reply in those conversations.
  "New members (< 24 h)" counts from email verification; they may still
  reply in conversations others started with them (only starting and adding
  is limited). Rate limits apply to members and groups, not staff;
  continuing an existing 1-to-1 or Team thread is not a new conversation.
  Leaving a group removes it from the person's list (no read-only history);
  1-to-1 and Team threads cannot be left (mute or block instead). Team
  inbox read state is shared by all team admins; team replies cannot be
  edited or deleted from the Team inbox. Admins can be messaged but not
  blocked. "Message deleted" keeps the row (empty body) so threads keep
  their shape; a moderator removal says so. The reported-message queue is
  its own screen under Messages (permission `messages`) rather than a tab of
  the comment queue (which needs `content`); the Comments guide points to
  it. Reading marks only happen through POST (JS on view, a button without
  JS), so GET never changes data; without JavaScript a member presses "Mark
  as read" or replies. While impersonating, the admin may read the member's
  messages (spec: "read-only for messages"); each view is audited. Digest
  emails respect every suppression reason (also unsubscribe-from-all),
  since they are notifications, not transactional mail. Retention is in
  whole months; the export contains only messages the person sent.

- Addendum D1: the existing daily digest stays the "daily" notice and keeps
  its "next 7 days" list (installs with an edited template keep working);
  it is skipped when nobody has a birthday today (with skip-empty on).
  "This week" on the dashboard is Monday-Sunday like the weekly email.
  Recipients whose address has any suppression (bounce, complaint or
  unsubscribe) get no notice emails (spec A5); the bell still counts for
  them. The birthday list
  page lists all active members (admins see everyone; the celebrants
  opt-in only governs the public list).
- Addendum D review: the version token covers what the admin sees (not
  `updated_at`, which also changes on unrelated writes). Anonymisation
  keeps admin-typed text, because it is the organisation's own record.
- Addendum D2: payments are for member accounts (groups have no members
  row and no Payments menu). "Any amount" is only allowed for optional
  (nobody) items, which create no charges; payments for them count in the
  item's collected total. Once an item is opened its amount and audience
  are fixed (single charges can be changed). Admin-recorded payments are
  approved at once, or wait for another admin when separation of duties is
  on ("no one approves their own records"). Admins cannot have member
  accounts in Gather (one role per account), so the "own member account"
  rule is implemented but can only apply to accounts promoted later. A
  waived charge expects what was already paid; reversing a dues payment sets
  the fee status back to Due but leaves the card date (it may have been set
  by hand). Reversals use the reversal date as their date paid (reports
  show the correction in the month it happened). The receipt year is the
  year of approval. Receipt files of active members are kept; the
  retention period applies to former members' receipts (spec wording).
  Optional reminder "received" email off by default (spec). Members see
  admins as the reviewer label (default "Treasurer"); admins see names.
  Reminders run daily at 09:00 site time (spec gives no time).
  "Report another payment for the same transfer" shares the receipt file
  between records (deleted only when no record uses it). Member payment
  report emails to admins list only reports still pending when the batch
  is sent. Verification page: "initials" = first-name and last-name
  initials.

## Code review fixes (2026-10-24)

Two reviews (security-reviewer, plain-php-reviewer) after phase 7. Every
finding was checked against the code; all were confirmed and fixed (one
sub-item turned out not to be a bug, noted below). Regression tests:
`tests/security_review_test.php`, `tests/mail_cron_review_test.php`,
`tests/integrity_review_test.php` plus new smoke checks. Migrations
`010_sessions`, `011_mail_queue`, `012_integrity`.

Security
- S1/S2/S11 media: member photos (and any private file) can never be
  attached to content, picked, or served as a download; `Downloads::file`
  checks `media_can_view`. Media follow the items that use them
  (`media_references()` -> `media_sync_visibility()` after every content
  save and in `bin/migrate`): used by any public item -> public; only by
  members-only/hidden items or card artwork -> members (WebP variants move
  from `public/uploads` to `storage/variants`); uploads for members-only
  items are written members-only from the start. Builder sections and
  campaigns still require public images (so an image used there stays
  public); images embedded in rich text are "pinned" (never moved, the
  link would break). `img_html()` prints nothing for images the viewer
  cannot open. Member photos: owner, super admin, or the members
  permission (other staff no longer).
- S3 app_key: refused when empty, `change-me` or < 32 characters (the site
  answers 500 with a neutral message, `bin/cron` refuses, health shows an
  error); no fallback key. `app_subkey()` derives separate HKDF keys for
  signing and secret storage. SMTP passwords sealed with the old key
  (`sb1:`) are read and re-encrypted (`sb2:`) on first use and by
  `bin/migrate`; unsubscribe links in emails sent before the change still
  verify.
- S4/R13 sessions: `users.session_version` is stored in the session at
  login and compared on every request; it is bumped on password reset and
  change, suspension (members, groups, staff), email verification and email
  change (members, admin edits, staff). The browser making the change keeps
  its session. Sign-up no longer logs in (pre-hijack).
- S5 abuse of outgoing mail: per-address daily limits for emails visitors
  can aim at an address (contact confirmation 2, guest event confirmation
  3, "already have an account" 2) and a global cap of 60 an hour; the
  contact confirmation is opt-in and never repeats the message.
- S6 login: also locked after 50 failures from one IP (any emails) or 30
  for one email (any IPs) in 15 minutes; the dummy hash for unknown emails
  uses `hash_password()` (Argon2id).
- S7 sign-up enumeration: same answer for new and existing addresses; the
  owner of an existing address gets the new "Sign-up with an existing
  address" template.
- S8 `safe_url()` refuses `/\host`, `/<tab>/host`, `//host`, whitespace,
  control characters and backslashes in relative URLs.
- S9 installer: one-time install token (`GATHER_INSTALL_TOKEN` or
  `storage/install-token`, deleted when the install finishes; without one
  `/install` shows how to create it), the site address is a validated form
  field (pre-filled, not trusted from Host), database errors are logged,
  not shown.
- S10 overview: birthdays need the members permission; the activity panel
  shows everyone's actions to super admins and "your recent activity" to
  other admins.
- S12 deployment: code owned by root, only `storage/` and `public/uploads/`
  writable by `www`, `config.php` root:www 640 (DEPLOY.md); optional
  `trusted_proxies` (off by default) for X-Forwarded-For/Proto; HSTS adds
  `includeSubDomains` (no preload).

Mail, cron and backups
- R4 bulk mail is re-checked when it is sent: unsubscribed, newsletters
  off, or account not active -> `suppressed` (shown as "Not sent (opted
  out)" in the logs); deleting an account removes its queued emails.
- R6 SMTP outages: connection/TLS/login failures (`TransportException`)
  put the row back without using an attempt and pause the whole queue
  (5 min doubling to 1 h, `mail.pause`), shown in the delivery logs and
  health; "Retry N failed" on a campaign's delivery log re-queues failed
  rows that were never handed over (interrupted rows are excluded).
- R9 notices: copies use `notice:<id>:<sha256(email)>` as dedupe key,
  `emailed_at` is set after the loop (a crash half-way is completed by
  publishing again), taking a notice down is audited.
- R10 campaigns: saves (form and autosave) run under a row lock and get
  409 once the campaign is queued; the subject is frozen in
  `subject_snapshot` with the HTML/text snapshot.
- R14 notices: one query for the notices plus one per distinct audience,
  cached for the request (badge, widget and list share it).
- R5/R12 cron: each job's result is saved immediately (row-locked JSON in
  `cron.jobs`); a daily job that throws is not marked done but noted in
  `cron.failed` and retried every 15 minutes (health shows it red); backups
  run after the main cron lock is released, under their own
  `storage/cache/backup.lock`, so a long backup never delays the mail queue.
- R11 backups: every write is checked (short writes, `ZLIB_FINISH`,
  `fflush`, `fclose`); stored dumps are verified against the gzip trailer
  (CRC-32 + length) or the end marker, zips against the bytes written;
  stale `.part` files are removed when the next backup starts; "Back up
  now" and `bin/backup` write `gather-…-manual-…` files, pruned separately
  from the daily ones.
- Low: sent/suppressed rows in `email_queue` are purged after 90 days.

Data integrity
- R1 CSV import (update mode) only changes columns present in the file; one
  leading `'` added by `csv_safe()` is removed on import (`csv_unsafe()`).
- R2 `media_usage()` also covers live builder sections (incl. background
  images and repeaters), page revisions, saved templates, campaign blocks
  and the card background/signature settings, so deleting is refused.
- R3 a comment with replies is blanked and shown as "[deleted]" (author
  removed) when its author or a moderator deletes it; replies stay. FK
  changed to `ON DELETE SET NULL`.
- R7 `users.job_rejections` (backfilled from rejected posts) keeps a poster
  untrusted after deleting a rejected post.
- R8 the unverified purge waits until the account's latest verification
  link has expired (a resent link gives 14 more days) and re-checks the
  status under a row lock (`account_delete($id, true)`).
- Low: card "valid until" clamps to month end (`card_valid_until()`);
  account deletion also anonymises guest registrations made with the same
  address; every job approval sets a fresh `published_at`; replies under a
  rejected (or re-queued) comment are not counted; a time in the
  daylight-saving gap gets "There is no 01:30 on 29 Mar 2026…" (content,
  radio slots, campaign schedule); radio slot overlap check + write and
  playlist resyncs run under one schedule lock row; changing the site time
  zone warns when radio repeats would clash.
- Not a bug: "a trusted owner editing an expired job relists it". The code
  keeps an expired job expired when a trusted owner edits it (covered by a
  test); the real issue was the stale `published_at` on re-approval, fixed
  above.

## Second security review fixes (2026-10-25)

A fresh-context review of the A1/A2/A5 code. Every finding was checked in
the code first; all were confirmed (M4 partly: the per-IP sign-up limit
already ran before any DNS lookup). Migration `017_review_fixes`
(`email_events.review`). Regression tests in `tests/bounces_test.php`
(H1/M1/M2/M3/M4/M5/LOW), `tests/comms_test.php`, `tests/optin_test.php`,
`tests/admin_test.php`, `tests/admin_profile_test.php`, smoke checks in
`tests/smoke_addendum.php` and `tests/smoke_admin.php`.

- H1 forged bounces/complaints: tags are now
  `HMAC('verp2|<kind><id>|<address>')`, verified against the row (so a tag
  cannot be moved to another row or address; tags issued before this change
  no longer verify and their reports go to review). Mailbox reports (DSN,
  ARF, legacy text) act only with a valid tag for a row that was actually
  sent, record one event for that row, and use the row's address, never the
  report's. Untagged/forged reports, and authenticated SMTP/webhook reports
  for an address with no message sent in 30 days, are stored with
  `review = 'pending'`: no suppression, no row change, not counted in the
  rates. Suppression list "Reports to review" (apply/dismiss, CSRF,
  communications permission, audited `review_apply`/`review_dismiss`),
  health item "Bounce reports to review". At most 5 events per report
  (`BOUNCE_REPORT_MAX_RECIPIENTS`); the parser keeps at most 20 recipients
  (text bounces were uncapped). Admins may clear complaints whose source is
  arf/dsn/review; provider-webhook complaints stay non-clearable.
- M1 campaign pause: SMTP-time and provider-webhook blocks pause at once;
  mailbox blocks are recorded on the row and pause only when blocks for the
  campaign come from 3 different recipient domains.
- M2 poison messages: `BounceMailbox::list()` returns sizes (IMAP
  `UID FETCH … (RFC822.SIZE)`, POP3 `LIST`); messages over 2 MB are moved
  aside (IMAP) or deleted (POP3) without download; `fetch($id, $maxBytes)`
  uses an IMAP partial fetch `BODY.PEEK[]<0.n+1>` and capped POP3 reading
  (bytes and 100,000 lines; a lying server is drained up to 16 MB or cut
  off); IMAP literals other than bodies capped at 64 KB and responses at
  8 MB; `MessageUnreadableException`/`MessageTooLargeException` move the
  message aside so it can never stay at the head; MIME parsing capped at 100
  parts across all levels and splits boundaries without exploding the body.
  Counters `oversized` in `mail.bounce_state` and on health.
- M3 SNS: topic allow-list checked before anything else; the signing
  certificate URL must be `https://sns.<region>.amazonaws.com(.cn)/SimpleNotificationService-<hex>.pem`
  with no query or fragment; cache keyed on the normalised URL, 7-day TTL,
  20 files at most; at most 10 certificate fetches an hour (`rate_hits`).
- M4 DNS at sign-up: MX only (no A/AAAA fallback, empty MX = unknown), 2 s
  budget; A/AAAA skipped after a slow (>1 s) MX lookup everywhere; uncached
  lookups capped at 60 per 10 minutes across all requests; the daily cleanup
  prunes expired `email_domains` rows and keeps at most 20,000.
- M5 webhook types: all provider fields go through `webhook_field()`;
  arrays/objects where text is expected answer 400; the controller counts
  every non-2xx towards the failure limit and turns unexpected errors into a
  counted 500.
- LOW: Mailgun tokens are accepted once within the replay window
  (`rate_hits`, pruned daily). New permission key `essential_notices`
  (with Communications: mark/unmark essential, send/schedule an essential
  campaign; super admins always; **existing admins are not granted it**).
  Comment reports: 10 per member per day; auto-hide counts only active
  member/group accounts at least 7 days old; staff comments never
  auto-hide. Bounce mailbox host must resolve to a public address
  (loopback/private/link-local/reserved refused on save and before
  connecting; the client connects to the checked IP while TLS still checks
  the name) unless `config.php` `mail.allow_internal_mailbox_host` is true.
- Feature: `/admin/profile` (top-bar profile menu → My profile) for every
  staff user: name, login email (current password, confirmation link to the
  new address, notice to the old one, session version bumped on confirm,
  staff return to /admin/profile), password (current password with the
  existing 10-an-hour re-check limit, `password_problem()`, reset links
  dropped, other sessions ended). Audited (`profile_name`,
  `email_change_request`, `email_change_cancel`, `password_change`). Docs:
  first-login, users-roles, how-do-i; screenshot `docs/images/admin-profile.webp`.

## Addendum B security review fixes (2026-10-26)

A fresh-context review of Addendum B found no critical/high issues. Each
finding was confirmed in the code and fixed with regression tests
(`tests/impersonation_test.php`, `tests/help_test.php`,
`tests/smoke_addendum_b.php`). Migration `019_impersonation_evidence`.

- MEDIUM public docs images: `/help/images/{name}` served every docs image,
  including admin screenshots (members list, audit log, backups, health
  paths, email settings). Now only names referenced by the public guides
  (`help_public_images()`, parsed from member-guide.md, cached per file
  mtime) are served there; everything else is 404. `/admin/help/images`
  (staff) is unchanged.
- LOW confirm page disclosure: refusals (staff, unknown) now use one
  generic message (`impersonation_refusal()`) and a separate template
  (`admin/impersonate_refused`, 422) that shows nothing about the account;
  unknown ids are 404. The email address on the confirmation screen only
  shows to admins who also have the members permission (which also covers
  groups).
- LOW notice email: `impersonation_notify()` runs before the session switch,
  never throws (try/catch, logged), and returns sent / off / skipped (no
  valid address) / failed; stored in `impersonations.notified` and the
  `impersonate_start` summary ("member notice: …").
  `impersonation_notice` joined `MAIL_BOUNCE_BYPASS_TEMPLATES`. Changes to
  the support settings (member guide access, the notice switch) are named
  in the settings audit entry.
- LOW audit consistency and evidence: impersonate_start/end use
  `member` + members.id or `group` + groups_orgs.id (`account` + user id
  when there is neither), like other member/group entries. The foreign
  keys on `audit_log.on_behalf_of` and `impersonations.admin_id/user_id`
  were dropped so the ids survive account deletion, and impersonation rows
  store snapshots `admin_name/admin_email/user_name/user_email` (kept on
  purpose as evidence after a member is removed).
- LOW return path: `impersonation_return_path()` sends the admin to the
  member/group page only while they can open it (members permission),
  otherwise to `/admin`; used for every restoring end (return, expiry,
  permission removed, member gone).
- VERY LOW `bin/docs-html`: refuses an output folder that is a symbolic
  link (before emptying anything).

## Addendum C security review fixes (2026-10-30)

A fresh-context review of Addendum C found no critical/high issues; each
Medium/Low finding was fixed with tests (`tests/messages_test.php` "C3
review" tests, smoke checks at the end of `tests/smoke_addendum_c3.php`).
Migration `023_messages_review.sql` (022 untouched):
`conversation_participants.first_visible_id` (0 for existing rows = all
visible), `conversations.archived_at`, `users.message_findable` (default 1).

- MEDIUM member enumeration: members' recipient searches need
  `MSG_SEARCH_MIN` (3) characters, otherwise only an exact member/group
  number matches (the JS does not search 1-2 letters); 60 searches per 10
  minutes per member (`msg_recipient_search_limited()`, JSON 429, the no-JS
  page and "add people" share the budget; staff unlimited). New preference
  "Others can find me in messages" (members and groups, Email preferences,
  default on; in the data export). Opted-out accounts never appear in
  members' searches; staff always find everyone and are always findable.
  `msg_visible_to()` / `msg_can_start_with()`: a member may pick an account
  only if the search would show it or they already share a conversation;
  used for `?to=` prefills (others silently dropped), `msg_start()` and
  `msg_add_people()` (one generic `MSG_NOT_AVAILABLE` answer, also for
  missing ids).
- MEDIUM digests as a spam channel: members may contact
  `MSG_NEW_RECIPIENTS_PER_DAY` (40) people a day they never shared a
  conversation with (new conversations and additions together, bucket
  `msgnew:`), and "add people" `MSG_ADDS_PER_DAY` (20) times a day. Digests
  for direct/group conversations started by a member or group, to someone
  who has never written in them, use the new editable template
  `message_digest_new` ("You have a new message on {site_name}", no sender,
  no text). Staff-started, Team inbox and replied conversations keep sender
  and preview.
- LOW history on join: people added to a group (or re-added) get
  `first_visible_id` = newest id + 1 (and their read/notified markers reset);
  thread pages, paging, polling (new and changed), list search, digests,
  reports and attachment access (`msg_attachment_can_view()`) all filter on
  it. Creators and first participants keep 0.
- LOW 24-hour rule when posting (`msg_new_account_post_problem()`, called by
  `msg_post_problem()`): a member or group verified < 24 h ago may post only
  in (a) its Team inbox thread, (b) conversations whose other active people
  are all staff, (c) a 1-to-1 someone else started (a reply), (d) a group
  started by staff. Not in a members' group they were added to, nor a 1-to-1
  they started themselves. Announcements are staff-only anyway.
- LOW impersonation audit: `msg_impersonation_audit()` writes one
  `message_access` entry per impersonation session on the first access to
  any message area (list, thread, polling, paging, new, attachments; flag in
  `$_SESSION['imp']['msg_audited']`), plus the existing `message_view` per
  thread view.
- LOW digest re-validation: `msg_digest_block_reason()` now also refuses when
  the person left, was removed, muted the conversation or hid it by a block,
  when a Team digest's admin lost the `messages` permission, and when the
  newest message was deleted or removed. `mail_queue_run()` rebuilds the
  subject/body at send time (`msg_digest_rebuild()` → `msg_digest_compose()`),
  so previews show the current text and count.
- LOW favicon: `favicon_ensure($in, $wait)` takes an exclusive `flock` on
  `storage/icons/.lock`; public page views do not wait (static SVG fallback
  while another request draws, not remembered) and the admin Site settings
  and Design saves generate the set in their own request (`$wait = true`).
  Icon uploads above 16 megapixels are refused (`FAVICON_MAX_PIXELS`).
- LOW atomic rate limits: `rate_take($bucket, $max, $window, $n)` inserts
  the hits first, then counts hits up to its own ids and removes them when
  over (all-or-nothing for `$n`); `rate_release()` gives them back when a
  later step fails (bad attachment, another limit). Used for every message
  limit (messages, new conversations, new recipients, adds, reports,
  searches). Older limits elsewhere (comments, jobs, sign-up forms) still
  use check-then-hit; not part of this review.
- Info: `msg_block()` gives one answer for staff, missing and own ids. Team
  inbox thread views are audited (`team_view`, one row per view: cheap).
  Announcement groups pass ownership only to staff; when the last admin
  leaves, the group is archived (read-only, "closed", no adding, no
  digests).

## Addendum D security review fixes (2026-10-31)

A fresh-context review of Addendum D found no critical/high issues. Each
finding was fixed with tests (`tests/payments_test.php` "D review" tests,
`tests/birthdays_test.php`, smoke checks in `tests/smoke_addendum_d.php`).
No new migration.

- MEDIUM email line injection: single-line fields (`other_name`,
  `payer_name`, `reference`) go through `payment_line()` (control
  characters incl. U+2028/9 removed, whitespace and newlines collapsed);
  `note` stays multi-line (`payment_text()`: control characters removed,
  line endings normalised) and is never put in an email. The admin
  report list, member emails (`item`, `first_name`) and
  `birthday_notice_line()` flatten member-typed names and descriptions
  again when building the text, so rows stored earlier cannot add lines.
- MEDIUM/LOW approve what was reviewed: `payment_version()` (hash of status,
  amount, charge, item, description, date, method, reference, payer, note,
  receipt) is a hidden field on the review screen, each queue row and the
  bulk form (`v[id]`); `payment_approve(..., $version, $allowOverpay)`
  compares it under the row lock and answers "This report changed since
  you opened it" (an empty token is refused too; internal callers pass
  null).
- LOW over-allocation: under the charge's row lock, approving more than the
  balance needs "Approve anyway (overpayment)" on the review screen; bulk
  approve skips it and says why (flash lists warnings / changed /
  overpayment / other). Admin-recorded payments keep the warning-and-confirm
  step of the record form.
- LOW birthday recipients: chosen people must still be super admins or
  have the members permission when the notice is sent; only such people
  are offered; `birthday_is_recipient()` requires the members permission.
- LOW deletion anonymisation: `payments_account_purge()` also clears the
  member-typed note, reference and "Other" description on records the
  member reported (and the reference/description copied onto their
  reversals) and the notes of the member's own timeline events. Kept:
  item, amount, currency, dates, method, status, receipt number, reviewer
  and admin-typed text (recorded payments, reasons, questions). Receipt
  files follow the existing retention rule. Privacy page, manager and
  member guides updated.
- Minor: the currency locks once any item, charge or payment exists
  (`payments_currency_locked()`); `Admin\Payments::updateItem` validates
  and saves inside one transaction with the item row locked (`FOR
  UPDATE`); amounts are capped at 1,000,000,000 major units
  (`payment_max_minor()`, "Amounts can be at most …") for items, reports,
  recorded payments and charge changes.
- Performance: System health no longer recomputes every item and charge.
  It compares the grand totals (`payments_totals_check()`: four aggregate
  queries) and shows the last full reconcile, which cron runs nightly
  (`payment_reconcile`, 04:15, stored in `payments.reconcile`) and
  `bin/payments-reconcile` records too.
- Dev site: the reviewer's withdrawn test records #16 and #17 (with their
  events) and six unreferenced receipt files were removed; reconcile clean.

After these fixes: `bin/check` = lint + **406 unit/DB tests** + **728 smoke
checks**, green with the local MariaDB sql_mode and with MySQL 8's default
set globally (restored afterwards to `STRICT_TRANS_TABLES,
ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION`).

## Addendum E stages 1–2 (2026-12-07/08)

Stage 1 is E1: site kinds and feature switches. Stage 2 is E4: the fifty
Hallmark themes, self-hosted fonts and the Design gallery. E2 (business)
follows below; E3 (creator) and E5 (starters) are not built. Addendum F
(layout variety) is in the spec for later and not started.

### E1: what was built

- `src/lib/features.php`:
  - `site_kinds()`: charity, business, creator.
  - `feature_registry()`: 20 features. Each lists the paths it owns
    (public, account and admin URL prefixes), the features it needs, its
    builder sections, permissions, cron jobs and email templates.
  - Services, bookings, portfolio, publishing and podcast are registered
    with `built: false`. They are never on and are not offered on the
    Features screen. E2, E3 and E5 plug in by filling their paths and
    setting `built`.
  - `kind_default_features()`, `feature_on()`, `feature_guard()` and
    `link_available()`.
  - The per-area checks: `section_available`, `permission_available`,
    `cron_job_available` and `email_template_available`.
  - `kind_word()` and `kind_cta()`.
- Off means hidden everywhere:
  - `public/index.php` calls `feature_guard()` before routing, so every
    route of a switched-off feature (public, account, admin, API, `.ics`)
    answers 404.
  - Admin sidebar, main menu and menu items, footer widgets, the account
    menu and the sitemap leave it out. So do site search, admin search,
    dashboard cards and quick actions, and bell counts.
  - Builder sections and starter templates are hidden. The section picker
    leaves them out. The builder preview shows a placeholder; visitors see
    nothing.
  - Section buttons that link to a switched-off feature are hidden, and so
    are the fallback home page blocks.
  - Admin permissions are hidden. Saving a user keeps their hidden
    permissions.
  - Email templates are hidden (404 in the editor), and cron jobs are
    skipped.
  - Data is never touched.
- Kind and features screen: **System → Site kind and features**
  (`/admin/settings/features`), super admin only.
  - Kind: a radio choice, with "also switch the features to this kind's
    defaults".
  - Features: checkboxes. Each says what it needs ("Needs Membership"), and
    a badge shows when a switch differs from the kind's default.
  - Reset to the kind's defaults.
  - Every POST checks CSRF, writes the audit log, and redirects 303.
- Installer: a new **Kind of site** step between the admin and theme steps.
  The theme step then offers three suggested themes for that kind.
- `migrations/025_site_kind.sql`: `INSERT IGNORE` of `site.kind = charity`
  and every built feature on. An existing install keeps working as before.
- Wording: Leaders/Team, "Our leaders"/"Our team", the leaders intro and
  "past leaders"/"former team" follow the kind. Admin labels stay plain.
- Header call to action:
  - charity: **Join us** (needs membership);
  - business: **Book**, pointing to a published `/contact` page until E2
    builds bookings;
  - creator: none until E3 builds the newsletter.
  - The public **Log in** link shows only when membership or comments
    are on.
- E1 (a): all 41 middle-dot separators in `templates/admin/**` became
  `meta_html()` rows (`.meta-row`/`.meta-inline` spaced spans) or plain
  punctuation. `grep '·' templates/admin` now finds 0. Middle dots outside
  the admin templates are untouched: page titles, email subjects, the
  System health items, audit summaries and the demo content.
- E1 (b): the public header brand name no longer truncates.
  - It wraps at word boundaries (`text-wrap: balance`, no ellipsis).
  - From 64rem up it keeps a minimum width of 12.5em, so a three-word name
    sits on two lines.
  - Below 30rem the brand steps down to 0.94rem, the Menu button shows its
    icon only (the label stays for screen readers), and the gaps tighten.
  - Below 22.5rem the letter tile hides when a name is shown.
  - Wide display faces scale the brand by `--display-scale` (see fonts).
  - Measured: no word cut and at most two lines at 320, 360, 414, 768,
    1024, 1280, 1440 and 1920 px in all 55 themes, for "Harbourside
    Community Association".

### E4: themes

- `dev-tools/hallmark-themes/` holds the inputs, copied from the vendored
  Hallmark skill (v2.0.0, commit 04977e15f3df) with its MIT LICENSE: the 50
  theme files and `index.json`.
- `dev-tools/build-hallmark-themes.php` generates `themes/<slug>/`
  (`theme.json`, `tokens.css`, `overrides.css`). It also writes
  `conversion.json` (per theme: adjusted, kept, lost) and `fonts-plan.json`.
  Output is deterministic; edit the script, never the output.
- Mapping:
  - OKLCH tokens are converted to sRGB, gamut-mapped by reducing chroma.
  - Paper, ink and accent map onto Gather's `--c-*` tokens.
  - Display weight, tracking and leading are kept.
  - The rule bar, hairlines and shadows (or none) are kept.
  - Radius maps onto Gather's scale; a new **Square** (`none`) step was
    added for zero-radius themes.
  - Controls: accent-filled primaries, ghost outlines, underlined links and
    square inputs.
  - Photo treatment becomes a CSS filter on content photos.
  - Motion "still" switches reveals off.
  - Dark themes get `color-scheme: dark`, dark glass tokens and a
    scrolled-header background.
- Overrides use tokens only. A test rejects colour literals in any
  `overrides.css`, and rejects tracked-caps rules.
- Contrast: every theme's defaults pass all five Design contrast pairs (AA).
  Adjustments are made in the mapping, never in the test.
  - Inks are fitted to 4.5:1 on paper and paper-2.
  - The accent gets the smallest OKLCH lightness move that reads 4.5:1 as
    link text and under its ink.
  - When that move is over 0.08 L, the theme's own bright accent stays the
    fill of the primary control (`--c-highlight`). Links use a deeper
    accent token, a fitted accent or the ink. Eleven themes work this way:
    brutal, carnival, coral, formwork, furrow, hum, overprint, pasteup,
    riso, sport and studio.
  - Manifesto's accent moved +5.5 L, and its accent ink became near-black.
  - Brand candidates are tried until the footer pairs pass. Twelve dark
    themes use their light ink as the brand, which inverts the controls.
  - The hover fill steps away from the ink when darkening would lose
    contrast.
  - Field edges reach 3:1 on paper and paper-2.
- Lost in conversion (also in `conversion.json`):
  - 24 themes: texture layers (grain, fibre, halftone screens) not drawn;
  - 9 themes: print or screen effects on display type (misregistration,
    RGB split);
  - 13 themes: photo duotone plates, and 2 themes: tint plates. Photos get
    the filter, not a plate.
  - Fontshare faces were replaced with Google Fonts equivalents:

    | Hallmark face | Replaced with |
    |---|---|
    | Switzer | Hanken Grotesk |
    | Sentient | Newsreader |
    | Ranade | Figtree |
    | General Sans | Albert Sans |
    | Gambarino | Young Serif |
    | Chillax | Nunito |
    | Cabinet Grotesk | Bricolage Grotesque |
    | Boska | Fraunces |

  - The material line in the gallery names the face actually used.
- `theme.json` gains `summary` (the one-line card text), `genre`,
  `keywords`, `paper` (light, mid or dark) and `heading_weight`. Gather's
  five themes stay and sort first, for 55 in all.

### E4: fonts

- Source: https://github.com/google/fonts, a sparse clone at commit
  4662aa00aa3c, used read-only. Each family's licence file is copied beside
  its fonts as `LICENSE-<key>.txt`.
- `dev-tools/build-fonts.mjs` builds the files:
  - HarfBuzz `hb-subset` (already on the machine) subsets to Latin, Latin
    Extended and Latin Extended Additional. That covers Yoruba ẹ ọ ṣ and
    Vietnamese, plus punctuation, currency and arrows.
  - `fonttools` and `woff2_compress` are not installed, and nothing was
    installed. The script's own WOFF2 writer (null transforms, Brotli from
    `node:zlib`) packages the subsets. Chrome's OTS sanitiser loads all 90
    files.
  - Nine families declare a Reserved Font Name in their licence header:
    Bowlby One SC, IBM Plex Mono, IBM Plex Sans, Lora, Mona Sans, Playfair
    Display, Saira Condensed, Six Caps and Yeseva One. The OFL counts a
    subset as a Modified Version, which may not keep a reserved name, so
    these ship their published `.ttf` files byte for byte (no subsetting, no
    re-encoding). `fonts.json` records each file's SHA-256 and the tests
    compare it. They are served as TrueType (`format("truetype")`,
    preloaded as `font/ttf`, cached like woff2). The script spots them by
    reading the licence header, so a new family with a reserved name is
    handled the same way.
- Variable fonts are used where the repository has them (plus the italic
  variable font when a theme uses italics). Otherwise only the static
  weights a theme uses are kept.
- Result: 78 families, 90 files, 6.46 MB (it was 5.02 MB while the nine
  reserved-name families were subset; shipping them whole adds 1.44 MB).
  All are OFL 1.1 except Ultra (Apache 2.0).
- 28 families do not draw some dot-below letters, listed per face as
  `marks_fall_back` in `themes/fonts.json`. Those letters fall back, letter
  by letter, to the next font in the stack.
- `design_fonts()` reads `themes/fonts.json`. The CSS family names are
  "<Family> Variable" or "<Family> Web"; the old labels are kept for the
  ten earlier fonts.
- Only the active design's faces are declared in `/theme.css`. The
  heading and body faces nearest the theme's weights are preloaded. The
  Design preview (`?theme_preview=` and `plain=1`) declares all faces, so
  any font can be tried live.
- `dev-tools/measure-font-widths.mjs` records each family's advance width
  (hb-shape, weight 700) in `fonts.json`. `design_display_scale()` turns a
  wide heading face (over 0.54 em per character: Bungee, Ultra, Bowlby One
  SC, the monospaces, Syne, Anybody, Silkscreen) into `--display-scale`.
  That scales `--step-4..6` and the brand, so a 320 px phone never
  overflows. The JS preview mirrors this.
- The old Fontsource `*-latin(-ext)-*` files are deleted.
- `bin/package` now prints the unpacked size, the fonts and theme-picture
  shares, and a budget (40 MB, `GATHER_PACKAGE_BUDGET_KB`).

### E4: Design gallery

- `/admin/design` has three parts:
  - **Suggested for this site**: three cards from `theme_suggest()`.
  - **Theme gallery**:
    - A genre filter: Editorial, Modern minimal, Atmospheric, Playful,
      Gather originals.
    - Search over the name, material, keywords, genre and font names.
    - Both are GET parameters, so they work without JS. With JS the search
      narrows the cards as you type, and a genre reloads.
  - **Customise**: the colour, font and shape form and the contrast table,
    beside a live preview.
- Cards show:
  - the preview picture (`themes/<slug>/preview.webp`, 600×375, rendered
    from the demo content by `dev-tools/theme-previews.mjs`; 55 files,
    about 1.4 MB). The demo home opens on a full-bleed photo, so the
    pictures differ mostly in the header, type, buttons and photo filter;
    the swatches show the paper;
  - the four swatches, the name, the material line and the genre;
  - **Preview** and **Apply**.
- **Preview** (`?try=<slug>`) loads that theme into the Customise form, and
  the frame shows the site's own pages in it. A **Preview page** select
  offers Home plus the main menu's local links. Only listed pages and
  installed themes reach the frame.
- **Apply** (POST `/admin/design/apply`) switches to the theme with its own
  look. It stores the previous theme and its customisations in
  `site.theme_previous`.
- **Revert** (POST `/admin/design/revert`) swaps them back; Revert again
  goes forward. Saving the Customise form for a tried theme applies it and
  also keeps the previous theme. Every POST is super-admin, CSRF-checked
  and audited.
- The deal (`theme_suggest`):
  - Each Hallmark theme's keywords are scored against the kind's words
    plus the site name, tagline and footer text. A keyword in at most two
    themes scores 3, in at most four scores 2, otherwise 1. The match uses
    stemmed words.
  - +2 for the kind's genre (charity → playful, business →
    modern-minimal, creator → editorial), otherwise −1.
  - The second pick prefers a different paper. The third differs in paper
    or genre.
  - Ties break on a hash of the site name, so a site gets a stable hand.
  - The current theme is never suggested.
- Hallmark is credited on the Design screen, in CREDITS.md and in the
  manager guide.

### Floor fixes found by the theme sweep

These are fixed in `site.css` for every theme:

- Focus rings on dark bands (topbar, footer, dark, image and hero bands)
  use `--c-dark-accent-text`, and on brand bands `--c-brand-ink`.
- `.site-footer a.btn` keeps its button ink. The footer link colour was
  overriding it.
- The radio player title uses `--c-dark-ink`. It used the brand-derived
  on-dark ink, which was dark in dark themes.
- The glass badge uses `--c-dark` ink.
- The join photo caption scrim is stronger.
- The location guess uses ink on the accent tint.
- On short desktop windows (max-height 60rem) the full-height hero title
  widens to 17ch and caps at 9svh, and the top padding shrinks. The hero
  CTA ends at 780 px or less at 1280×800 in all 55 themes.

### Interpretations

- A gallery Apply uses the theme's own colours and fonts, and the owner's
  changes are set aside with the previous theme (Revert restores them). A
  brand colour chosen for one theme rarely suits another; the flash says
  so.
- The genre filter adds "Gather originals" for the five original themes,
  which have no Hallmark genre.
- Theme pictures are WebP, not PNG: 1.4 MB for 55, against about 16 MB as
  PNG. The `/theme-preview/<slug>.webp` route replaces `.png`.
- The "one-line material description" is the material's first clause
  (`summary`). The full material is the card's source text.
- Business "Book" pointed to the contact page until E2; it now opens /book while bookings are on.

### Gaps

- E5 was built after this stage, see "Addendum E stage 5, E5" below.
- Sloplint REFLEX items (not Floor failures):
  - terminal and sticker: a feature tile heading runs 28 px past its box
    at 1440 (feature headings now scale with `--display-scale`, which
    narrowed but did not close it);
  - sticker: one F17 warning, a heading squeezed in the projects split.
  - newsprint's skip link and 1.06 body leading were fixed (the generator
    now keeps body leading at 1.4 or more, and the skip link pads by em).
- The dev tools that log in (`audit.mjs`, `doc-shots.mjs`,
  `theme-previews.mjs`) now stop when the login fails. During this work the
  dev admin password stopped matching (cause not found) and the previews
  were silently rendered without `?theme_preview`; they were redone after
  the password was reset with `bin/make-admin`.
- The brand-name check was run with the demo name. A very long single
  word in a wide face can still take three lines; a word is never cut.

### Tests

New file `tests/addendum_e_test.php`, with 15 tests:

- migration 025;
- the registry;
- kind defaults;
- off means 404;
- off hides (sidebar, menus, sections, buttons, permissions, cron, emails,
  sitemap, CTA);
- wording;
- the Features screen (permission, CSRF, audit);
- hidden permissions are kept;
- 55 themes: load, tokens complete, tokens-only overrides, AA, previews;
- owner overrides on a Hallmark theme;
- fonts: licences, woff2, Latin Extended Additional, active faces only,
  preloads;
- the gallery: filter, search, suggest;
- the Design screen: permission, CSRF, try and preview pages;
- apply and revert;
- the installer theme step.

Updated: the A6 theme and font tests, and the design-token test (55
themes; only the faces in use load).

New smoke checks:

- the installer kind step, an unknown kind refused, and the theme step's
  suggestions;
- font files and licences over HTTP;
- the active faces and preloads;
- `/theme-preview/<slug>.webp`;
- feature off: 404 for visitors and staff, and hidden from menus, sidebar
  and sitemap; audit; reset;
- gallery apply and revert; a tried theme previewed for staff only.

`bin/check`: 421 tests and 752 smoke checks, 0 failed, under MariaDB's
sql_mode and under MySQL 8's default (ONLY_FULL_GROUP_BY, NO_ZERO_DATE and
the rest, set GLOBAL for the run and restored after).

## Addendum E review fixes and stage 3, E2 (2026-12-08)

### Header: the brand never overlaps the menu

The review found the site name running under the first menu item at 1024 px
in Bold (two-line name wider than its column). The header now has two modes:

- **Bar**: brand, menu and actions on one row. Used without JavaScript at
  64rem and up (the row may wrap there, never overlap), and with JavaScript
  only when everything fits.
- **Compact**: the menu button and the overlay menu, as on phones.
  `boot.js` sets `html.wide` from 64rem; `header.js` measures the bar after
  fonts load and on resize (rAF-throttled) and sets `.site-header.is-compact`
  when the brand would touch the first item (8 px gap), the last item would
  touch the actions, the items wrap, the row scrolls sideways or the name
  takes more than two lines. Switching modes closes an open menu.
- CSS scopes: overlay `:is(.js:not(.wide) .site-header, .js .site-header.is-compact)`,
  bar `:is(.no-js .site-header, .js.wide .site-header:not(.is-compact))`.
- With the menu button, a long name in a wide face (Martian Mono, Bowlby One
  and similar) could still take three lines next to the buttons at 320–360
  px. `header.js` steps it down: `brand-tight` (0.88em), `brand-tighter`
  (also hides the initial mark), `brand-tightest` (0.78em, tighter
  letter-spacing), stopping at the first step that fits in two lines.
- Found on the way: the reduced-motion rule set `transition-duration:
  0.01ms !important` on every element. Elements with no transition of their
  own default to `transition-property: all`, so every style change became a
  0.01 ms transition and script measurements read the old value until the
  next frame (the step-down measured the wrong size for visitors with
  reduced motion). The rule now uses `0s`; nothing listens for
  `transitionend`.

`dev-tools/header-check.mjs` is the render check: for every theme (plain
tokens through `/theme.css?t=<key>&plain=1`), with and without JavaScript,
at 320, 360, 414, 768, 1024, 1100, 1180, 1280, 1366, 1440, 1680 and 1920 px,
with the site's own name, a one-word name and a long name, it compares the
bounding boxes of the brand (box or text, whichever is wider) with the first
menu item, the menu with the actions, and the brand with the actions; it
also fails on a cut word, a brand off-screen, sideways scrolling, and more
than two lines for the site's own name. Exit code 1 on any failure. Before
the fix: 31 failures in bold, newsprint, terminal and riso. After: see the
result line in "E2 checks" below.

### Reserved Font Names: unmodified files

Nine families (not seven: Bowlby One SC and Saira Condensed also declare
one) are shipped unmodified, as published in github.com/google/fonts, see
"E4: fonts" above. 5.02 MB became 6.46 MB.

### The dev admin password

The dev admin password stopped matching during stage 1-2 work. Not found in
the repo. Ruled out:

- `tests/smoke.php` runs its own server on port 8099 with a temporary config
  pointing at `gather_test`;
- `tests/bootstrap.php` sets `GATHER_CONFIG` to the test config and child
  processes inherit it; no test, smoke step or dev tool names port 8080 or
  `gather_dev`;
- `bin/demo` writes no passwords; `bin/make-admin` was not run before the
  failure;
- the profile, reset and account password paths all call
  `user_end_sessions()`, but every dev user still had `session_version` 1;
- the dev audit log has no password change; storage/logs show nothing at the
  time; the sloplint render tier and the screenshot tools never submit
  password forms; there are no backups in storage/backups to restore from.

What is left: a password rehash at login (it re-hashes the same password)
or a change made outside the app. Guards added: `tests/bootstrap.php` and
`tests/smoke.php` refuse to run when the test config's database host, port
and name equal those in `config.php`; `audit.mjs`, `doc-shots.mjs` and
`theme-previews.mjs` stop with "Login failed … (still on /login)".

### E2: what was built

Feature registry: `services` ("Services and opening hours": /services,
/admin/services, /admin/hours; sections services, price_list, hours) and
`bookings` ("Bookings and enquiries": /book, /admin/bookings,
/admin/settings/bookings; permission `bookings`; cron booking_notices and
booking_retention; emails booking_*) are built. Both are on by default for a
business and off for a charity (the charity default is now an explicit list
of the 15 pre-E features, so existing sites are unchanged). The business
header action "Book" goes to /book while bookings are on, else the contact
page.

- **Migration 026** (`migrations/026_business.sql`): services (prices in minor
  units of the one site currency, price type none/fixed/from/range/request,
  duration, category, bookable, featured, FULLTEXT name/summary/body),
  leader_services, business_locations, opening_hours (up to two periods a
  day; closing at or before opening runs past midnight), hours_exceptions,
  bookings, booking_events, booking_admin_notices, users.booking_emails,
  testimonials, `bookings.retention_months` = 24, email_queue.attachments.
- **Migration 027** (PHP): quotes typed into Testimonials sections become
  testimonial entries, once each (by quote and name). On a site whose footer
  still says "(Demo content", and for the two quotes Gather used as section
  defaults, they become samples (permission ticked, `is_sample`); any other
  quote keeps text, name, role, photo and rating but has no permission yet,
  so it is hidden until an admin ticks it. The old items stay in the stored
  JSON, unused.
- `src/lib/business.php`: price and duration labels, service validation,
  services by category, leader services; hours: weekly periods, exceptions,
  `hours_on`, `location_status()` ("Open now, closes at 17:00", "Closed,
  opens tomorrow at 9:00", "… Monday at 9:00", overnight periods, a 14-day
  look-ahead, site time zone), week rows, upcoming exceptions; the
  LocalBusiness JSON-LD (OpeningHoursSpecification per period, exceptions
  with validFrom/validThrough, 00:00-00:00 for closed days) printed in the
  page head only when a page asks for it (home page, /services pages, Hours
  section) and services are on, encoded with JSON_HEX_*; bookings:
  references (BK- + 6 unambiguous characters), validation, creation, emails,
  the .ics file (RFC 5545, UTC, folded and escaped), batched admin notices,
  retention, CSV rows (csv_safe); testimonial validation and the section
  query. A resettable per-request cache (`hours_cache`) replaces statics.
- Mail attachments: `Message` takes up to 256 KB of attachments with safe
  names and types; the file transport writes multipart/mixed, SMTP uses
  PHPMailer's string attachments; queued retries keep them
  (`email_queue.attachments`, base64 JSON).
- Public: `/services` (category filter), `/services/{slug}` (description,
  price, duration, who offers it, "Ask to book"), `/book` (booking or
  question, service, up to three days with a time of day, details, consent,
  opt-in copy; honeypot, time check, 5 an hour per IP, copy limited per
  address; PRG to /book?sent=1 with the reference). Services are in the
  sitemap and site search. Team profiles list their services.
- Sections (picker group "Business"): **Services** (cards or list,
  category, count, prices on/off, Book buttons), **Price list** (hairline
  rows, price at the right edge, grouped by category, note), **Hours and
  location** (one or every location, status line, week table with today in
  bold, exceptions in the next 60 days, address, phone, email, map link).
  Each is hidden from visitors when empty and explains itself in the
  preview. Thumbnails added to `sections.svg`.
- **Testimonials** are content (Content → Testimonials, always on): quote,
  name, role, company, source (never shown), date, rating, photo,
  permission tick (required to publish), status, order. The section shows
  published entries with permission; sample entries only in the builder
  preview, badged "Sample: hidden from visitors". Demo content now creates
  sample entries.
- **Logos** section: "I have permission to show these logos and names"
  (off by default); nothing shows until ticked.
- **Team**: leaders get a services checklist (only while services are on;
  a form without the field keeps what is stored).
- Admin: Bookings and services group in the sidebar (Bookings with a
  badge, Services, Opening hours, Booking settings); bell "N booking
  requests to answer". **Bookings** inbox (status tabs with counts, search,
  "Coming up", CSV export of the current filter, "Email me about new
  requests"); a request page with details, consent time, history, notes,
  Confirm a time (date-time in site time, duration from the service, note;
  emails the confirmation with `booking-<ref>.ics`), Change the time, Reply,
  Decline, Mark completed, Reopen, Delete. **Opening hours**: locations with
  details, map link (https only), the weekly grid and holidays/special
  hours. **Booking settings** (super admin): retention months (0 = keep).
  Every POST checks CSRF, redirects 303 and is audited.
- Emails (group Bookings, editable): booking_received (customer copy),
  booking_reply, booking_confirmed (with the .ics), booking_declined,
  booking_new_admin (batched: one per admin per 15 minutes, as D2). The
  customer emails bypass the bounce skip like contact copies.
- Cron: `booking_notices` every minute, `booking_retention` daily at 03:50
  (declined and completed by their close, confirmed by the appointment,
  unanswered by their last change).
- Docs: manager guide pages services-hours.md, bookings.md, testimonials.md;
  updates to the guide index, page builder (Business sections, testimonials,
  logos), leaders, users and roles, site kind and features,
  troubleshooting; five new screenshots; contextual help for the new
  screens.

### E2 interpretations

- DE1: bookings are requests confirmed by email; there are no slots or
  calendars. "Open now" is computed when the page is built (pages are not
  cached), in the site time zone.
- One currency for prices (D2.1's site currency).
- Opening hours belong to the services feature (no separate switch); the
  first location's address goes into booking emails and the .ics.
- A request needs at least one day for a booking, a message for a question,
  and the consent tick; days are from today to two years ahead.
- Reopening sends no email and clears the confirmed time.
- Sample testimonials are visible only in the builder preview; the public
  demo home page therefore no longer shows testimonials until real ones are
  added (the demo's own pages say it is demo content).
- Existing Logos sections are hidden until their permission box is ticked;
  migrated non-demo quotes are hidden until permission is ticked. Both are
  in the troubleshooting page.

### E2 gaps

- No business demo content yet (E5 starters); the dev site was switched to
  services and bookings for screenshots and switched back.
- Sloplint REFLEX 39b on the new pages: the small Book buttons in cards and
  lists are 40 px (the shared small-button size); not a Floor rule.
- No per-location booking or staff assignment for requests (DE1 keeps it
  to requests).

### E2 checks

- `tests/addendum_e2_test.php`: 25 tests (services CRUD and pages, price
  list, hours and exceptions, Open now across midnight and exceptions,
  JSON-LD, the booking form's guards and PRG, inbox statuses and
  permission, template replies, the .ics attachment, batched notices,
  CSV with formula neutralising, retention, testimonials permission and
  samples, migrations 027 and 028, Logos permission, team services, the
  registry for the business kind). `tests/smoke_addendum_e2.php`: 19
  checks over HTTP; the permission matrix and CSRF sweep in
  `smoke_admin.php` now cover the E2 routes.
- `bin/check`: 446 tests and 779 smoke checks, 0 failed, under MariaDB's
  sql_mode and again under MySQL 8's default sql_mode (global sql_mode
  restored afterwards).
- `node dev-tools/header-check.mjs http://localhost:8080 "" /,/about`:
  55 themes, 5280 header layouts, 0 failed.
- Sloplint (`--render`) on /services, a service page, /book and a page with
  the Services, Price list and Hours sections in bold, newsprint, terminal,
  sticker, darkroom, civic and garden: 0 FAIL (REFLEX 39b only, above).
- axe on the new public pages and the bookings, booking, hours, services
  and testimonials admin screens at desktop, 375 px and dark: 0 serious or
  critical.
- `bin/package`: 36360 KB unpacked (fonts 7436 KB with licence files),
  under the 40960 KB budget.

## Addendum E stage 4, E3: creators and publishers (2026-12-08)

### E3: what was built

Feature registry: `portfolio` (/portfolio, /admin/portfolio,
/admin/disciplines; section portfolio), `publishing` (/authors, /issues,
/series, /feed/category, /admin/authors, /admin/series, /admin/issues) and
`podcast` (/podcast, /admin/podcast-shows, /admin/episodes; section
latest_episodes) are built. The newsletter for people without an account is
part of `campaigns` (/newsletter, /admin/subscribers,
/admin/newsletter-topics; section subscribe; cron newsletter_cleanup; emails
newsletter_*). Reader sign-in is part of `comments` (cron readers_cleanup;
emails reader_*). All three are on by default for a creator and off for a
charity or business. The creator header action is **Subscribe** (to
/newsletter) while campaigns are on, otherwise none.

- **Migration 029** (`migrations/029_creator.sql`): portfolio_disciplines,
  portfolio_projects (client, year, role, summary, case-study body, cover,
  external link, featured, order, status, SEO, FULLTEXT),
  portfolio_project_disciplines, portfolio_items (image from the media
  library or a YouTube/Vimeo link, caption, alt, order); authors (role, bio,
  photo, links, optional staff account), post_authors (ordered bylines),
  series, issues (unique number, date, cover, editor's note, draft or
  published), posts.series_id/series_order/issue_id/issue_order;
  newsletter_topics, subscribers (email-only, pending/active/unsubscribed,
  hashed confirmation token, consent IP and times, source),
  subscriber_topics; podcast_shows (summary, host, owner email, category,
  language, episodic/serial, cover, explicit) and podcast_episodes (season,
  number, type, summary, show notes, transcript, audio upload or URL with
  length and type, duration, explicit, cover, a guid fixed at creation,
  draft/published/scheduled); users.role gains `reader`.
- **Portfolio** (`src/lib/portfolio.php`, `Site\Portfolio`,
  `Admin\Portfolio`): /portfolio with discipline filters as plain links
  (`?discipline=slug`, only disciplines with published projects, unknown
  values show everything), featured first, then order and year; project
  pages with client/year/role/disciplines facts, link to the live work,
  case study, gallery (images; YouTube via youtube-nocookie and Vimeo with
  `dnt=1`, sandboxed iframes already allowed by the CSP) and previous/next.
  Drafts preview for staff. Admin: the content type plus a Gallery screen
  (upload up to 30 images, first one becomes the cover if none, add a
  video, captions and alt text, move up/down, remove; media deleted when
  no longer used). Section **Portfolio** (discipline, featured only with a
  fallback to newest, count).
- **Publishing** (`src/lib/publishing.php`, `Site\Publishing`): authors
  ticked on the post form in order ("A, B and C"); a staff account linked
  to an author gives new posts that byline. Author pages
  (/authors/slug with bio, links, paged public posts), /authors, author
  feeds (/authors/slug/feed.xml), category feeds
  (/feed/category/slug.xml, announced on the category list page), bylines
  as `dc:creator` in every feed, byline on post cards. Series (/series/slug,
  "Part 2 of 5" box on the post) and issues (/issues, /issues/slug with
  cover, editor's note, contents in issue order, previous/next issue;
  drafts preview for staff); placement is set on the post form and only
  saved while publishing is on. Reading time at 220 words a minute.
  Related posts (publishing on): same series 8, each shared tag 3, same
  category 2, same list 1, then newest. The post page also has author
  boxes and, while the newsletter is on, the end-of-post subscribe box.
- **Newsletter subscribers** (DE2; `src/lib/newsletter.php`,
  `Site\Newsletter`, `Admin\Subscribers`): /newsletter, the **Subscribe**
  section and the end-of-post box post to one handler: CSRF, honeypot and
  signed time check, 6 sign-ups an hour per IP, confirmation emails capped
  at 2 per address per day (manage emails 1). Double opt-in: a 64-hex token
  (only its SHA-256 stored), valid 7 days, confirmed by a POST button so
  scanners cannot confirm; unconfirmed rows are deleted after 8 days. The
  screen says "Check your inbox" whatever happened (new, pending, active,
  limited). An active address gets a "manage" email instead. Topics: ticked
  defaults apply where no choice is shown. The preference centre is a
  signed link (HMAC of the address): name and topics, unsubscribe from
  everything, download data (JSON), delete data. Unsubscribing goes
  through the existing suppression list; a new confirmation lifts the
  person's own opt-out (as for members). Deleting keeps a suppression row
  only if they had unsubscribed or complained, blanks names in delivery
  rows and suppresses anything still queued. Campaign audience
  **Newsletter subscribers** (all or one topic; confirmed and not
  suppressed); notices never offer it. `mail_bulk_block_reason` skips a
  subscriber who left after queueing. Every campaign email already carries
  `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`;
  the one-click POST and the unsubscribe page work for subscribers, and
  the page links them to their preference centre. Admin: Subscribers
  (status tabs with counts, search, topic filter, suppression reasons,
  CSV of the current filter, per-person data export, unsubscribe, delete;
  permission communications; audited) and Newsletter topics.
- **Podcast** (DE3; `src/lib/podcast.php`, `Site\Podcast`): /podcast
  (straight to the show when there is one), show pages with the feed
  address, episode pages with `<audio controls preload="none">` (the same
  player as the radio library), a download link, show notes and the
  transcript in `<details>`. Per-show feed /podcast/show/feed.xml: RSS 2.0
  with the itunes, content and atom namespaces; channel title, link,
  atom:link self, language, description, copyright, itunes author, summary,
  type, explicit true/false, category, owner (when an owner email is set),
  image (the uploaded JPEG/PNG original, else the largest variant); items
  with guid isPermaLink="false" (fixed when the episode is created, kept
  on every edit), link, pubDate, enclosure url/length/type (from the media
  file for uploads; from the form for external URLs), description,
  content:encoded, itunes:duration in seconds, season, episode,
  episodeType, explicit and image. Episodes without audio are never
  listed; publishing requires audio; scheduled episodes appear at their
  time. The length is read from the upload when known, else typed as
  42:10 or 1:02:03. Section **Latest episodes** (one show or all, count).
  The CSP's media-src now allows `https:` so externally hosted episode
  audio plays.
- **Reader accounts for comments** (`src/lib/readers.php`,
  `Site\Readers`): see "E3 interpretations".
- Search covers projects and episodes; the sitemap covers /portfolio,
  projects, /authors, authors, series with public posts, issues, shows
  and episodes; both follow the feature switches. Media references cover
  the new tables so visibility sync and "in use" checks see them.
- Admin: a **Portfolio and publishing** sidebar group (Portfolio,
  Disciplines, Authors, Series, Magazine issues, Podcast shows, Episodes);
  Subscribers and Newsletter topics under Communications. The issue edit
  screen lists its contents; a show has **Add episode** and **Feed**.
- Docs: manager guide pages portfolio.md, publishing.md, newsletter.md,
  podcast.md; updates to comments (reader accounts), campaigns (the
  audience), page builder (Creator sections), site kind and features,
  users and roles, How do I, the guide index and README; eight new
  screenshots; contextual help for every new admin screen.

### E3 interpretations

- **Creator comments: lightweight reader accounts by email link.** When
  comments are on and membership is off, the comment box offers "Sign in
  with your email": name and email, then a one-time link (24 hours,
  SHA-256 stored in user_tokens, purpose `reader`) whose page needs a
  button press. The account has the role `reader`: it can comment, reply,
  like, report and delete its own comments, its reports count towards
  automatic hiding, and it is never a member (members-only content stays
  locked; account, payments, jobs and messages pages redirect it to
  /comments/account, where it can rename itself, sign out or delete the
  account and the text of its comments). A link is never sent for an
  address that already has a member or staff account (that address gets a
  "log in with your password" email), so the link cannot be used to enter
  those accounts. Unopened readers are deleted after 2 days. Honeypot,
  time check, 6 requests an hour per IP, 3 links per address per day; the
  screen is the same whatever the address. With membership on, comments
  stay members-only and the sign-in routes answer 404.
- Subscribers are a separate table from users (DE2): a member who also
  subscribes is one address, deduplicated per campaign.
- The confirmation and preference links are the credential for the
  public pages (like the unsubscribe link); the preference pages also
  check CSRF on POST.
- Series and issue placement live on the post (one series and one issue
  per post), ordered by their number, then date.
- Related posts replace "More from …" only while publishing is on.
- Podcast categories are Apple's top-level list; no subcategories.

### E3 gaps

- No creator demo content yet (E5 starters); the dev site was given sample
  projects, authors, an issue, subscribers and a show, switched to the E3
  features for screenshots and the sweeps, and switched back.
- Reader accounts are not listed in the admin (they appear as comment
  authors in Comments); an admin removes a reader's comment, not the
  account.
- Podcast audio is not analysed for bitrate or chapters; the duration
  comes from the upload's metadata when the media library has it.
- No per-post "subscribe to this series" or topic tagging of posts: topics
  are chosen by subscribers and used to pick a campaign's audience.

### E3 checks

- `tests/addendum_e3_test.php`: 14 tests (registry for the creator kind and
  the Subscribe header action, migration 029, portfolio filters and project
  pages, gallery admin with CSRF and audit, bylines, author pages and
  feeds, reading time, series, issues, related posts and category feeds,
  double opt-in, rate limit, expiry, unsubscribe and resubscribe, export
  and deletion, subscriber audiences with List-Unsubscribe and
  List-Unsubscribe-Post, bounce suppression, the Subscribe section and
  post box, podcast feed structure (enclosure length and type,
  itunes:duration, guid stable across edits), episode pages, reader
  accounts, admin wiring). `tests/smoke_addendum_e3.php`: 36 checks over
  HTTP; `smoke_admin.php`'s permission matrix and CSRF sweep cover the E3
  routes.
- `bin/check`: 460 tests and 825 smoke checks, 0 failed, under MariaDB's
  sql_mode and again under MySQL 8's default sql_mode (global sql_mode
  restored afterwards).
- `node dev-tools/header-check.mjs http://localhost:8080 "" /,/about`:
  55 themes, 5280 header layouts, 0 failed.
- Sloplint (`--render`) on /portfolio, a project, an issue, an author, an
  episode, /newsletter, a page with the Portfolio, Subscribe and Latest
  episodes sections, and a post with byline, series box and subscribe box,
  in bold, newsprint, terminal, sticker, darkroom, civic and garden: 0
  FAIL (one REFLEX 72 on the closed transcript `details`, measured while folded). Fixes from the sweep: issue
  pager labels shortened to "Issue No. N" (wrapped at 320 px in
  terminal), series box links in ink (4.25:1 in sticker).
- axe on the new public pages (portfolio, project, authors, author, series,
  issues, issue, podcast show, episode, newsletter, preference centre, the
  sections page, a post with the E3 boxes) and the new admin screens at
  desktop, 375 px and dark; /comments/sign-in with memberships off: 0
  serious or critical.
- `bin/package` (from the E3 commits): 37308 KB unpacked, under the 40960 KB budget.

## Addendum E stage 5, E5: starters and demo content (2026-12-08)

### E5: what was built

- **Installer**: kind → three suggested themes (unchanged from E1/E4) →
  "Start with demo content?" now describes and loads the demo of the
  chosen kind (`demo_load()`), only into an empty site.
- **Three demo sets** (`src/lib/demo.php`, `src/lib/demo_kinds.php`):
  - charity: the existing Harbourside demo, with a new nine-section home
    and its made-up figures removed (see below);
  - business, *Quayside Kitchen* (a cookery school and caterer, chosen
    because the credited photos show food and shared tables): six
    services with fixed, from, range and on-request prices; one location
    with weekly hours and a closed day ahead; a team of three with the
    services each offers; three booking requests (new, replied,
    confirmed) with their history; four questions; an album; sample
    testimonials; Home, About, Prices and Contact pages; menus;
  - creator, *Tidewater Studio*: five portfolio projects in three
    disciplines (galleries from the credited photos, no video embeds so
    the demo needs no outside service); two authors; five articles with
    bylines, two in a series, three in issue No. 1 in order; a podcast
    show with two episodes; two newsletter topics and three subscribers
    (two active, one pending; not accounts); Home, About and Contact
    pages; menus.
- **Podcast audio**: `demo-assets/make-podcast-demo.php` (dev only, left
  out of packages) synthesises two short tone sequences with silence and
  encodes them with macOS `afconvert` (AAC, about 48 KB each). Nothing was
  downloaded. Durations are read from the files (`demo_mp4_duration`). The
  show notes and transcripts say the audio is tones, not a recording.
- **Recording what the demo created** (migration 030, `src/lib/demo_rows.php`):
  `demo_tracked()` snapshots every table (highest id, or primary keys for
  tables without an id) and the settings, runs the loader, then writes
  every new row to `demo_rows` and every changed setting (with its old
  value) to `demo_settings`. It records even when a loader stops half way.
  Tables with `is_sample` get it set on demo rows.
- **"Remove all demo content"**, Super admin → System → Demo content
  (`/admin/settings/demo`): lists what the demo added, then (CSRF,
  confirmation tick, audited, 303) deletes the recorded rows in
  foreign-key order and their media files, and puts changed settings
  back unless the owner changed them since. Demo rows that the owner's
  content still uses are kept and stay labelled: foreign keys from
  non-demo rows (worked out from `information_schema`), comments and
  likes on demo items, menu items pointing at demo pages or items, and
  media used in non-demo page sections, rich text or settings
  (`media_references()` now says which table and row uses a file). Logs
  and history (audit log, mail queue, page revisions, campaign
  recipients...) never keep demo rows. A second removal clears what is
  no longer used.
- **Sample labels in the admin**: a Sample badge on demo rows in every
  content list and at the top of their edit pages, in the bookings inbox
  and the subscribers list; demo testimonials are sample testimonials
  (hidden from visitors, as in E2); the Logos section has a new *These
  are sample logos* setting, shown as a Sample label in the editor
  preview, ticked on every demo Logos section.
- **Starter home pages** (6 to 9 sections; counted by tests):
  - charity (9): hero, upcoming events, programmes, live numbers, news,
    sample quotes, gallery, sample partners, join band;
  - business (8): hero, services, opening hours, price list, team,
    sample testimonials, questions, booking band;
  - creator (7): hero, portfolio, **Latest issue** (new section),
    latest episodes, journal, about the studio, subscribe.
  The business and creator layouts are also page-builder starters
  (**Business home**, **Creator home**) for sites without the demo.
- **Latest issue** section (`src/Sections/LatestIssue.php`, Creator group,
  gated by Publishing): newest published issue with cover, number and
  date, editor's note excerpt, first articles with bylines, a read button.
- **Footer strip wording follows the kind** when the owner has not set
  their own (business: "Ready when you are."; creator: "Follow along.").
- **bin/demo** takes `--kind=charity|business|creator`; with a kind
  other than the site's, it switches the kind and default features first
  (recorded too, so removal puts them back).
- Docs: `docs/manager-guide/getting-started.md` (per kind, demo
  contents, samples, removal, command line), updates to first-login,
  site-kind-features, page-builder, the install guides and
  local-development; four screenshots (the three starter homes and the
  Demo content screen).

### E5 interpretations

- "No invented statistics anywhere": the charity demo lost its typed-in
  figures (members, volunteer hours, years, parcels, "86 people joined";
  two post summaries with counts). Number bands now use the counts the
  site computes (events, branches, groups, photos). Prices and dates are
  not statistics and stay.
- "Every demo testimonial, logo and figure labelled sample": testimonials
  and logos are labelled; with no typed-in figures left, there are no
  figures to label. Every other demo row is labelled too.
- Sample logos stay visible to visitors once their permission tick is
  set (the demo sets it), as before; only testimonials are hidden from
  visitors, as E2 decided.
- The demo is loaded only into an empty site (no pages, posts, services
  or projects). Its menus go to their locations only where the site has
  none; otherwise they are added unassigned.
- Updates the demo makes to rows that existed before it (none in the
  three loaders) would not be undone; only created rows and changed
  settings are tracked.
- Sites that loaded the charity demo before E5 have nothing recorded, so
  the Demo content screen shows no demo for them.

### E5 gaps

- Sections that point at a specific demo item by id (an album, a
  location, a show) fall back to "any" when that item is removed; the
  owner's sections are not edited.
- Removing the demo does not delete booking or subscriber emails already
  sent by the demo, because the demo sends none.
- Starter layouts per kind will change once Addendum F (layout variety)
  is built.

### E5 checks

- `tests/addendum_e5_test.php`: 5 tests. One per kind runs the installer
  path (kind, three suggested themes, the demo described on the content
  step, a 6 to 9 section home led by the right sections, no invented
  figures), checks the kind's content (business: prices of every kind,
  hours with an exception, team with services, bookings and their events,
  Sample badges in the admin; creator: projects, two authors, an issue
  with contents, two episodes with generated audio and a valid feed,
  subscribers that are not accounts; charity: nine sections, sample logos
  shown only in the preview) and removes it, comparing every non-demo row
  before and after. One test covers removal with the owner's content
  using demo rows (kept), owner-changed settings (kept), super admin only,
  CSRF, the confirmation tick and the audit entry; one covers the admin
  screen, sidebar, help page and `bin/demo --kind`.
  `tests/smoke_addendum_e5.php`: 8 checks over HTTP (installer demo
  recorded, Sample badge, 419 without CSRF, nothing removed without the
  tick, removal audited, site name restored, public pages still 200).
- The A6 smoke checks and the radio check were updated for the
  nine-section charity home (no split metrics, about band, process,
  showcase, avatar stack or mini player on it any more).
- `bin/check`: 465 tests and 832 smoke checks, 0 failed, under MariaDB's
  sql_mode and again under MySQL 8's default sql_mode (global sql_mode
  restored afterwards). `bin/check` now prints the names of failing tests
  and smoke checks, not only the totals.
- Sloplint (`--render`) on each starter home in its three suggested
  themes: business in dose, coral and wayfind; creator in specimen,
  newsprint and editorial; charity in ink, werkstatt and hum: 0 FAIL
  (REFLEX 39b and 72 notes only in wayfind). Fixes from the sweep: the
  business hero heading shortened so the call to action sits above the
  fold in wayfind; a larger title and cover for Latest issue; the creator
  hero uses a photo no project repeats.
- axe (desktop, 375 px, dark, public and admin pages of each demo):
  business 26 runs, creator 28, charity 17: 0 serious or critical.
- `bin/package` (from the E5 commits): 37944 KB unpacked, under the 40960 KB budget.

## Security review of Addendum E: fixes (2026-12-08)

No Critical or High findings. Migration 031 and the changes below.

- **M1** The unsubscribe page no longer prints the preference link; it
  offers "Email me a link to manage my preferences" (POST, CSRF, within
  the unsolicited-mail caps, same answer for any address). Unsubscribe and
  preference tokens are HMACs of the address and a random per-address
  secret (`email_token_secrets`, keyed by a keyed hash so erased addresses
  are not kept in clear). The secret is replaced when a subscriber is
  deleted or confirms a new sign-up, which revokes every link sent before.
  Unsubscribe links signed the old way keep working until the address's
  secret is first replaced (mail already sent must still unsubscribe); old
  preference links do not. Data export is a POST with CSRF.
- **M2** Unsolicited-mail caps: per address and visitor IP per day (by
  kind, the old numbers), per address per day across kinds and visitors
  (10), per kind per hour (40) and overall per hour (200). Only sends are
  counted; the log names the cap that refused.
- **L3** One-time links are spent by a conditional update checked with
  rowCount() (reader links, email verification, email change, password
  reset, newsletter confirmation) via `user_token_spend()`.
- **L4** Asking for a reader link no longer creates an account (so no
  password hash on that path); every branch writes or deletes one row and
  sends one email, and the suspended-reader branch renders the same email
  without sending it. Residual: that branch skips the SMTP round trip, so
  it can still be faster; queuing all three emails would hide it but
  delays sign-in links until the next cron run.
- **L5** `reader_requests` holds the name and address until the link is
  opened; the account is created then. A reader's comments are held
  (hidden, reason `first`) in the Reports tab until a moderator publishes
  one. Links sent before the migration (user_tokens) still work once.
- **L6** Signing up again with a pending or unsubscribed address stores
  the new name, topics, source and consent IP in `pending_changes`; they
  are applied, and the status changed, only by the confirmation. The
  cleanup drops waiting changes whose link expired.
- **L7** readers_cleanup, newsletter_cleanup and booking_retention run
  even while their feature is off. (Older retention jobs, message and
  payment retention and purge_unverified, still follow their feature; not
  in the review's scope.)
- **L8** Booking name and phone lose CR, LF and tabs at validation.
  `booking_send()` returns sent, queued or not_sent, and the admin message
  says which ("will be retried" only when it really is queued).
- **L9** `xml_e()` and the new `xml_cdata()` drop XML-invalid control
  characters; the podcast feed uses them.
- **INFO** Podcast audio links must be https (validation and feed).

Checks: `tests/security_review_e_test.php` (11 tests); E3 tests and the E3
smoke updated for the new behaviour (reader account created on use, first
comment held, export by POST, no preference link on the unsubscribe page).
`tests/run.php` prints a stack trace when `TEST_TRACE=1`. `bin/check`: 476
tests and 834 smoke checks, 0 failed, under MariaDB's sql_mode and again
under MySQL 8's default sql_mode (global sql_mode restored afterwards).

## Addendum F: layout variety (2026-12-08/09)

- **Setting `layout`** (`src/lib/layout.php`): header, footer, hero, motion,
  sections, density. `LAYOUT_CLASSIC` = the pre-F look; migration 032 stores
  it for existing installs, so they render exactly as before (all F CSS in
  `public/assets/css/layout.css` is keyed on new classes or on `data-motion` /
  `data-density`, printed only when not classic). New installs: the installer
  theme step stores `layout_theme_defaults($theme)`.
- **Theme defaults**: `theme.json` → `layout` {header, footer, hero, motion,
  density, prefer[]}. Generated for the 50 Hallmark themes by
  `dev-tools/build-hallmark-themes.php` (`theme_layout()`: genre pools picked
  by crc32, motion from the theme's motion line); hand-set for the 5 Gather
  themes. Every header and footer style (except opt-in newsletter footer) is
  some theme's default; all three motion presets occur.
- **F1 chrome**: `templates/layouts/site.php` prints `hdr-<style>` and the
  banner; `templates/partials/site_footer_alt.php` holds the five new footers
  (columns stays in the original markup, now split into `footer_grid` and
  `footer_bottom` partials). Rail falls back to edge without a sticky
  header; newsletter footer to columns while the newsletter is off. Overlay
  heroes only with edge, masthead, search and pill. `header.js` measures any
  overlap of brand, nav and actions to switch to the overlay menu (one mobile
  menu pattern for all styles).
- **F2 compositions**: `layout_variant_table()` maps every section type to 2-8
  variants [label, composition, classic settings it sets, photo-led]. Field
  `variant` (type `variant`) is prepended to every schema by
  `Section::fields()`; an explicit choice writes its settings on save;
  "Theme's choice" resolves in `layout_resolve()` from the theme's `prefer`
  list, never repeating the previous composition. `_wrap.php` adds
  `v-<variant> comp-<composition>`. Builder: picture radio cards (sprite
  symbols `comp-*`, `pos-*`, `theme` in `sections.svg`), legacy layout fields
  hidden unless they decide, warnings from `layout_warnings()` (neighbours,
  photos over a third) in the config and every save response. Rails get
  `tabindex=0` and a name from `rails.js`; their cards reveal together.
  Hero postures corridor/counter/index have their own markup in
  `sections/hero.php` (`Hero::indexRows()`, `Hero::counter()`).
- **F3 structures** (`src/lib/structures.php`, `Admin\Structures`,
  `/admin/pages/structures`): ten shapes, offered only when
  `structure_content()` has what they need (Stat-led: two counted figures
  above zero); each builds 6-9 sections with explicit compositions from the
  site's name, tagline, about text and first public album photo. POST makes
  a new draft page (unique slug, `template = structure:<key>`), audited,
  303 to the builder.
- **F4 motion**: tokens `--ease-out` (one curve), `--dur-base`, `--stagger`
  in `themes/base.css`; `boot.js` adds `motion-load`; `motion-presets.js`
  (Lively): word split with aria-label + aria-hidden spans, signature
  moments (pinned/rail/statement, max two, never prices/booking/forms) with
  `animation-timeline: view()` and an IntersectionObserver fallback. Still
  turns off reveals, counters and parallax. Theme "still" overrides now
  apply only without `data-motion`. Density tokens `--density`,
  `--space-section-ratio`, `--gutter`, `--gap-grid`.
- **F5**: `theme_switch($theme, $custom, ?$layout)` keeps the previous
  layout in `site.theme_previous`; Revert restores it. `POST
  /admin/design/layout` (super admin; `reset=theme|classic`). Staff preview:
  `?theme_preview=<key>&layout_preview=1`, `?layout_try=header:x,motion:y`.
- **E5 starters**: charity, business and creator homes (demos and starter
  templates) now set explicit compositions (`layout_with_variant()`):
  business = booking counter hero, services table, hours split, price rows,
  team rail; creator = poster hero, portfolio bento, issue index, episodes
  grid, journal index; charity = events schedule, stats band, posts lead,
  gallery rail, statement close.
- **Checks**: `bin/check` greps `layout.css` for raw hex, font names,
  easing curves and timings. `dev-tools/layout-specimen.php` writes hidden
  draft pages `/layout-specimen-1..8` (every composition);
  `dev-tools/layout-check.mjs` measures header/hero/footer/specimen pages in
  every theme (320-1920 px, JS off, reduced motion);
  `dev-tools/demo-site.php` rebuilds the TEST database as one kind's demo
  for screenshots (refuses the site's own database).
- Font fallbacks in `theme_design_defaults()` are Bricolage Grotesque and
  Instrument Sans (no Inter default; stored Inter is kept and selectable).
- Result: `bin/check` = lint + token grep + **496 unit/DB tests** + **849
  smoke checks**, 0 failed under MariaDB's sql_mode and again under MySQL 8's
  default set globally (restored to `STRICT_TRANS_TABLES,
  ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION`).
  `layout-check.mjs`: 55 themes, 0 failures. Demo homes (business/coral,
  creator/specimen, charity/ink): axe 0 violations at 1440 and 375, nothing
  hidden with JS off or reduced motion, `sloplint --url --render` 0 FAIL.
  Run `php dev-tools/demo-site.php --clean` before `bin/check` after using
  the demo tool (the tests expect an empty test database).
- **Display heads never break a word** (review fix): `fit_cls()` / `fit_in()`
  (`src/lib/layout.php`) give every hero title, section head, page head,
  CTA head, footer mast/statement line and stat/metric figure the class
  `fit lw-N` (N = longest unbreakable word, from the server) and an inner
  `.fit-t` span. The head is a size container; layout.css sets the span to
  `min(1em, 100cqi / (N x em-per-character))`, so the text keeps its display
  size and shrinks only when its column is narrower than the longest word.
  Em per character per bundled font (capitals, mixed case, figures; widest of
  several long words at weight 800) is measured by `dev-tools/font-metrics.mjs`
  into `themes/fonts.json` "fit"; `design_tokens()` prints `--fit-upper`,
  `--fit-mixed`, `--fit-figure` for the chosen faces, and `theme_css()` picks
  capitals for the 12 themes whose overrides uppercase display heads
  (`theme_display_upper()`). A row of figures shares one size (longest
  figure). A size container must not sit in a shrink-wrapped column:
  section heads (a flex row of copy and link; not the split ones) use the
  whole head row as the container instead of the h2, so the row wraps as it
  always did; the corridor hero's copy, the donate band and statement CTA
  copy now span their (centred or start-aligned) row. The classic
  stats band, a flex row sized by its figures from 64rem, keeps its figures
  unfitted there. The mini radio player's title now sits beside its cover.
  Lively's word split works inside the span. `layout-check.mjs` now fails
  (a) any word in h1/h2/hero title/banner name/footer display line/figure
  whose Range covers two line boxes and (b) any fitted head laid out
  narrower than the same head without containment when that one fitted
  every ancestor (a shrink-wrapped column), at 320, 375, 414, 768, 960,
  1024, 1280, 1440 and 1920 px; the specimen pages carry long words
  ("Photography", "Neighbours", "1,200+", "£12,500").
  Result: 55 themes, 15,675 layouts measured, 0 failures; demo homes still
  axe-clean, nothing hidden, `sloplint --render` 0 FAIL.
  `bin/check` after the fix: 500 unit/DB tests, 849 smoke checks, 0 failed
  (MariaDB sql_mode; no SQL changed).
- **No orphan cards in stats and figure grids** (review follow-up): the
  stats and metrics lists sit in a `.figs` size container and carry `n-N`
  (item count); layout.css steps only through column counts that suit N
  (4: 1, 2 or 4 across; 3: 1 or 3; 5: 1, 3 or 5; 6: 1, 2, 3 or 6; 2: 1 or 2),
  each once every card has its usual minimum width (cards and rules 12rem,
  band 15rem, metrics 10rem, figures 12rem). Four stats at 800 px fall 2 x 2
  instead of 3 + 1. The classic band stays a flex row from 64rem. The side
  rail's two-column rule no longer applies to stats. `layout-check.mjs`
  fails a stats/figure list whose last row is one card under a fuller row
  (and leaves `.figs` alone when it compares fitted heads).
  Result: 55 themes, 15,675 layouts, 0 failures; `bin/check` 501 unit/DB
  tests, 849 smoke checks, 0 failed.

## Fixes found building the DIRAi site (2026-12-09)

- **Logo size** (Design screen): Standard 44px, Large 60px or Extra large
  76px header logo (`design_logo_sizes()`, design key `logo`, token
  `--logo-h`). Forms posted without the field save as Standard; unknown
  values are refused. Tests: `tests/logo_size_test.php`.
- **Point titles no longer break mid-word.** A point without a description
  kept an empty third column that squeezed its title, and grid cards were
  too narrow for long words. Now:
  - the description moves beside the title only when the list is at least
    36rem wide (a container query on `.points`);
  - a title without a description spans the row;
  - grid cards are at least 18rem, with a step smaller title;
  - titles are fitted by their longest word (`fit_cls`/`fit_in`);
  - the base track is `minmax(0, 1fr)`, which also stops a sideways scroll
    at 320px.
- **Layout check covers this case.** The specimen's points use long
  single-word titles, most without a description, and `layout-check.mjs`
  checks point titles for broken words. Containment is left on `.points`,
  which sets its own columns, as it already was on `.figs`. Before the fix:
  26 failures in two themes; after: 0.
## Addendum G stage 1: chapters (2026-12-09)

Builds G1-G4 of the spec's Addendum G (decisions DG1-DG7 recommended, DG8
per-chapter currency for a later stage). Later stages: G5 chapter admins,
G9 currency, G6/G7, G8 docs and demo.

### What was built

- **Migration 033** (`migrations/033_chapters.sql`). The `branches` table
  stays (DG1: one concept; the feature key stays `branches`) and gains
  `level` (national/state/local, default local), `parent_id`, the place
  (`country_code`, `country_name`, `admin1_code`, `admin1_name`,
  `admin2_code`, `admin2_name`, as in `member_locations`),
  `coordinator_leader_id`, `desk_body`, `desk_photo_media_id`. New
  `chapter_id` (FK, ON DELETE SET NULL) on posts, events, albums,
  downloads, leaders, members and contact_messages; `members.chapter_override`;
  `payment_items.applies_to` gains `chapter`. Existing branches keep their
  slug, become local chapters with no place, and keep their typed area
  (`region`), shown until a place is chosen.
- **`src/lib/chapters.php`**: settings and wording (`chapter_settings()`,
  `chapter_word()`), the tree (`chapter_tree()`, `chapter_descendant_ids()`,
  `chapter_ancestors()`), option lists, the content-type hooks
  (`chapter_validate`, `chapter_after_save`), matching
  (`chapter_match_index()`, `chapter_match()`, `member_chapter_refresh()`,
  `member_chapter_set()`), the background recalculation
  (`chapters_changed()`, `chapters_recalc_request()`,
  `chapters_recalc_batch()`, `cron_chapters_recalc()`) and public content
  helpers (`chapter_posts()`, `chapter_events()`, `chapter_leaders()`,
  `chapter_filter()`, `chapters_by_country()`).
- **G1 admin** (`/admin/branches`, the generic content screens): name, slug,
  place (the cascading location field, a new `place` field type; "Update the
  lists" works without JavaScript and saves nothing), area as text,
  coordinator (a leader, or a typed name in `contact_person`), email, phone,
  meeting place, description, coordinator's desk (rich text) and photo,
  level, parent ("Part of"), status, order. List columns level and country,
  a level filter. Validation: the place may not go deeper than the level
  (national = country only, state = no local area); the parent must be at
  a higher level; no loops; a chapter cannot drop to or below the level of
  its own children.
- **Wording**: Super admin -> `/admin/settings/chapters` (sidebar under
  Content, and a Settings button on the list): Branches, Chapters or Groups
  (default Branches, so existing sites read as before); "Show how many
  members each has" (off); "Fill their pages with the organisation's news
  and events too" (off); members' chapters status and **Recalculate now**.
  The word is used in page headings, the generated menu label (list target
  `branches`, now `/chapters`), the sidebar, the admin labels of the content
  type, the chapter field on content, sections, the account card, filters
  and audiences.
- **G2 public pages** (`Site\Chapters`): `/branches` answers 301 to
  `/chapters` (fragments survive the redirect and every list item keeps
  `id="slug"`); `/chapters` groups published chapters by country (chapters
  without a place last, "Other branches"), tree order within a country,
  with a search box (name, place, meeting place) and a country filter;
  `/chapters/{slug}` shows place and level, parent (breadcrumb and "Part
  of"), coordinator's desk (photo, rich text, signed with the coordinator),
  the chapter's current leaders, upcoming events, latest news, its local
  chapters, a contact form (only when the chapter has an email), "Join this
  chapter" (`/join?country=..&state=..`, only while membership is on) and,
  when switched on, the member count (active members of the chapter and its
  published local chapters). Drafts answer 404. Sitemap lists chapter pages.
- **Contact**: the chapter form posts to the existing `/contact` handler
  with the chapter's id. The handler looks the chapter up (published, with
  an email; otherwise "could not be sent") and sends to that stored address,
  so no address can be supplied by the visitor. Same CSRF, honeypot, signed
  time check, the shared 5-an-hour IP limit, stored in the inbox with
  `chapter_id` and the subject prefixed `[Chapter name]`.
- **Sections** (group Community, feature `branches`): **Chapters**
  (country, level, layout cards/grouped/rows, count, search box; variants
  grid, index, rows) and **Chapter news and events** (one chapter or every
  chapter, include local chapters, news/events/both, layout split/list,
  count; variants split, rows). Both are in `layout_variant_table()`.
- **G3 content**: an optional chapter (select, "None (the whole site)") on
  posts, events, albums, downloads and leaders, shown only while chapters
  are on. `/news` (and blog/projects) and `/events` filter with
  `?chapter=slug` (chips in the owner's word, only chapters with content).
  The Directory section and the home stat use the chapter wording and
  link to chapter pages.
- **G4 members**: a member's chapter is recalculated at once whenever their
  residence is saved (`member_locations_save()` calls
  `member_chapter_refresh()`: sign-up, account, admin edit, CSV import,
  demo). Admins override it on the member page (select: "Automatic (from
  where they live): X" or any chapter; audited); the members list filters
  by chapter. Members see "Your branch/chapter" on their account home.
  Saving or deleting a chapter computes a signature of the published
  places; when it changed, a recalculation is requested and the cron job
  `chapters_recalc` (every minute, part of the `branches` feature) works
  through members in batches of 500 for at most 20 s a run, resuming from
  a cursor; a newer request restarts it from the first member (state in
  setting `chapters.recalc`, changed under a row lock).
- **Audiences**: campaigns and notices get "Members of a chapter (and its
  local chapters)"; dues items get the same "Applies to" choice (charges
  for the chapter's members and, with "join later", new members of it).

### Interpretations

- One table: chapters are rows of `branches`; admin URLs stay
  `/admin/branches`, the item type in the audit log stays `branch`.
- Default public word is **Branches** (existing sites unchanged until the
  owner picks another); the public address is always `/chapters`.
- Members' residence has two levels (country, state/region) plus a typed
  town. A local chapter matches a member by local-area code when both have
  one, otherwise by name against the member's local area or typed town
  (accent-, case- and "State/LGA"-insensitive, `geo_name_key()`); states
  match by code, otherwise by name. Ties at one depth go to the chapter's
  order, then the lowest id. Only published chapters with a place match.
- An admin override survives recalculation; if the chosen chapter is
  deleted, the member returns to automatic.
- "Its own content first, then global if the owner chooses" is a **site
  setting** (off by default), not per chapter. Own content = the chapter and
  its published local chapters (also for `?chapter=` filters and counts).
- The chapter's leaders are leaders tagged to it (a chapter field on
  leaders); past leaders (term ended) are left out. The coordinator is a
  leader or a typed name.
- A chapter without an email has no contact form (the spec's form "reaches
  the chapter's email"); messages are not copied to the site address.
- Albums and downloads are tagged but their public lists are not filtered
  (the spec names news and events lists).

- **Demo removal** orders its deletes by blocking foreign keys only
  (`demo_delete_order()` skips SET NULL/CASCADE keys): chapters and leaders
  now point at each other, which made a cycle.

### Left open

- G5 (chapter admins and scoping), G6, G7, G8 docs, demo and the render /
  sloplint / axe sweeps, G9 currency are later stages. The help link of the
  new settings screen points at the existing branches-and-groups guide page.
- Dues charges are not re-evaluated when a member's chapter changes after
  an item opened (as for location audiences today).
- A site that already has a page with the slug `chapters` loses that page
  to the new route (the slug is now reserved); none of the demos has one.
- Leaders with a chapter are not yet grouped by chapter on `/leaders`.

### Checks

- `tests/addendum_g_test.php`: 13 tests (migration, old branches and the
  redirect, validation and the tree, deepest-chapter matching, overrides,
  batched recalculation with restart, campaign and dues audiences, content
  tagging and `?chapter=` lists, `/chapters` grouping/search/country filter
  and wording, the chapter page, the contact form reaching only the
  chapter's address, both sections in every composition, admin form /
  settings / member override / account card). `tests/smoke_addendum_g.php`
  over HTTP (redirect, pages, 404, sitemap, admin save with a place
  refused/accepted, CSRF on the contact form and settings, the email to the
  chapter only, the word switch, member count, recalculate). The admin
  permission matrix and CSRF sweep cover the new routes.
- `bin/check`: 516 unit/DB tests, 870 smoke checks, 0 failed.

## Addendum G stage 2: chapter admins (2026-12-09)

Builds G5 of the spec's Addendum G (DG3: chapter admins handle their
chapters' pages, content, members and newsletters). G9 currency, G6/G7 and
G8 docs/demo are later stages.

### What was built

- **Migration 034** (`migrations/034_chapter_admins.sql`): `admin_chapters`
  (user_id, chapter_id; both FKs cascade), `audit_log.chapter` (text: the
  chapter's name and id, so it survives renames and deletes) and
  `campaigns.chapter_id` (FK, SET NULL; back-filled from existing "members of
  a chapter" audiences).
- **`src/lib/scope.php`**, the one place the rules live:
  `user_scope_roots()` / `admin_chapter_ids()` / `admin_chapters_set()`
  (the chosen chapters), `admin_is_scoped()`, `admin_scope()` (chosen
  chapters plus every chapter below them, any status; null = not scoped),
  `scope_allows_chapter()`, `scope_sql($column)` (the WHERE condition used by
  every list, count, search and export), `scope_content_sql()` /
  `scope_require_row()` / `scope_require_chapter()` (404 for rows outside the
  scope), `scope_content_errors()` / `scope_delete_problem()` (save and
  delete rules), `scope_audience_error()` / `audience_chapter_id()`
  (campaigns), `scope_route_patterns()` / `scope_route_allowed()` /
  `scope_route_guard()` (routes), `scope_audit_label()` (audit).
- **Permissions**: a scoped admin keeps only `SCOPED_PERMISSIONS` (content,
  events, gallery_media, members, communications, essential_notices,
  impersonate); `user_can()` answers false for pages_menus, radio, jobs,
  messages, payments and bookings even when granted (the rows are kept, so
  removing the scope restores them). Super admins are never scoped: making
  an admin super admin clears their chapters.
- **Routes**: `scope_route_guard()` runs in the front controller (after the
  feature guard, so it also covers `/admin/messages`, whose handlers are the
  member-side ones) and again inside `require_staff()` (so every admin
  handler refuses even when called directly). It is an allow-list: a scoped
  admin gets 403 on any admin path not in `scope_route_patterns()`, so admin
  routes added later are closed to them until someone opens them on purpose.
- **Data scoping** (every id-taking handler and every list):
  - content (`Admin\Content` + `content_admin_list()`): posts, events, albums,
    downloads, leaders by `chapter_id`, chapters by `id`; other content types
    are closed. Edit/update/delete of an out-of-scope row: 404. New and edited
    items must be tagged to a chapter in scope (the chapter field lists only
    their chapters, no "whole site"; `scope_content_errors()` re-checks after
    validation). Album photos and event registrations (list, CSV, status)
    follow their album/event.
  - chapters (`/admin/branches`): they edit their chapters and the local
    ones below (pages, coordinator's desk, place, contact details). A chapter
    they were given ("their top chapter") keeps its parent and cannot be
    deleted by them. **They may create local (or state) chapters under one of
    their chapters** (so a state coordinator can add LGAs); a new chapter's
    parent must be in scope, and a lower chapter can only be moved between
    parents in scope. The parent list offers their chapters plus the current
    parents of their top chapters.
  - members (`members_filter_sql()`, used by the list, search, filters, CSV
    and bulk cards): `m.chapter_id` in scope. Member detail, edit, status,
    delete, reset link, card, card code and notes answer 404 outside it; the
    chapter override lists and accepts only their chapters; list counts are
    scoped; bulk card ids of other chapters print nothing. Import, birthdays,
    groups, custom fields and location lists are closed.
  - impersonation: only members of their chapters (groups refused), through
    `impersonation_refusal()`, so the confirm screen and the start are both
    covered.
  - campaigns: list and counts by `campaigns.chapter_id`; every campaign
    route 404s outside the scope; a new campaign starts with "members of"
    their first chapter; the audience picker offers only "members of one of
    your chapters" with their chapters; saving any other audience keeps the
    stored one and shows the error; sending re-checks the stored audience.
    `campaigns.chapter_id` is set from the audience on every save (also for
    unscoped admins) and copied by Duplicate.
  - inbox: contact messages by `chapter_id` (list, search, counts, show,
    read, reply, delete); the admin bell counts their unread only.
  - media: upload is fine; the library lists, and edit/replace/delete accept,
    only files they uploaded (404 otherwise). The picker still lists the
    public library so they can reuse the site's images. Private files:
    member photos only of their chapters' members, other private files only
    their own (`media_can_view()`).
- **Overview and navigation**: counts are of their chapters (members,
  upcoming events, registrations, unread messages, posts, scheduled);
  site-wide queues (comments, jobs, Team inbox, reports) and the birthday
  card are hidden; the heading says "… in Lagos State". The sidebar keeps
  only links the route guard allows; the messages icon is hidden. Admin
  search covers only their chapters' content and their own media.
- **Staff notices**: chapter admins are left out of the Team inbox staff,
  birthday notices, payment, booking and job notices (each recipient query
  has `NOT EXISTS (… admin_chapters …)`).
- **Users and roles**: a "Limit to chapters" checklist (tree order) on the
  admin form, shown while chapters are on (or while some are set); kept as
  is when the form does not show it. The staff list shows "Only Lagos
  State". Created/changed scopes are in the audit summary ("chapters whole
  site -> Lagos State").
- **Audit**: `audit()` writes `audit_log.chapter` for scoped admins (also
  while they view the site as a member): the chapter of the row the request
  worked on (noted by `scope_require_chapter()` / content store), otherwise
  the admin's chapters. Shown on the audit log screen and in its CSV.

### Interpretations

- Out-of-scope rows answer **404**, not 403, so ids reveal nothing; global
  screens answer **403**.
- Untagged (global) content is outside every scope: a chapter admin can
  neither see it in admin lists nor edit it.
- Builder pages, menus, templates and the other content types (FAQ, awards,
  categories, leader groups, testimonials, services, hours, portfolio,
  publishing, newsletter topics, groups) are global: closed. Notices,
  subscribers, email templates, the delivery log and suppressions are
  global communications: closed. The message centre (`/admin/messages`)
  is closed (it can reach any member).
- **Payments: 403 for scoped admins** (the `payments` key is dropped) until
  stage 3 (G9) scopes payments by chapter.
- A scoped admin editing a member's address can move the member out of their
  chapters (the chapter is recalculated from where they live); they then lose
  access, which is the intended result.
- Chapter admins need chapters switched on; with the feature off they cannot
  create content (no chapter to tag), but they can still edit what is tagged.

### Left open

- Logged-in staff may preview draft posts, events, pages and albums on the
  public site; a chapter admin can therefore preview other chapters' drafts
  by URL (read only). Fixed in stage 3 (`staff_can_preview()`).
- The members list's "region" and custom-field filter values are site-wide
  lists (values only, no members).
- The posts form's author list shows staff names to a chapter admin.
- Dues and payments by chapter: stage 3 (G9), done.
- Help-centre page for chapter admins: G8 docs.

### Checks

- `tests/addendum_g5_test.php`: 9 tests (migration; scope and permission
  keys; the route allow-list and 403 from `require_staff()`; content lists,
  edit/update/delete 404s, tagging rules, search; chapter rules (own top
  chapter, local chapters, moves, deletes); members list/filters/CSV/detail/
  every member action/cards/override/impersonation; campaigns (choices,
  default audience, refused audiences, list, every action 404s, stale
  audience on send); inbox/registrations/albums/media; overview, staff
  notices, users screen and audit).
- `tests/smoke_addendum_g5.php` over HTTP: the permission matrix for a
  scoped admin holding every key (every admin route; an independent list of
  the chapter screens), then in-scope 200 / out-of-scope 404 for posts,
  chapters, members, member CSV and search, impersonation, inbox, campaigns
  and media, refused posts for another chapter or the whole site, the audit
  chapter, overview and sidebar, and the users screen.

## Addendum G stage 3: currency per chapter (2026-12-09)

Builds G9 of the spec's Addendum G (decision DG8: per-chapter currency),
scopes payments for chapter admins (stage 2 left them 403) and fixes the
draft-preview gap from stage 2's open list. G6/G7 and G8 docs/demo are later
stages.

### What was built

- **Migration 035** (`migrations/035_chapter_currency.sql`):
  `branches.currency` (CHAR(3), NULL = the site's; national chapters only),
  `payment_items.chapter_id` (FK, SET NULL) and `payment_items.currency`
  (back-filled with the site currency; items that applied to "members of a
  chapter" get that chapter), `payments.chapter_id` (FK, SET NULL: the
  chapter a record was priced for; back-filled from its item).
- **Where the currency is decided** (one place each):
  - `chapter_currency(?int)` (`src/lib/chapters.php`): walks up to the
    national chapter (`chapter_national()`), its valid `currency`, else
    `site_currency()`. `chapter_currency_of($row)` does the same for a row
    being saved; `member_currency($memberId)` = their chapter's.
  - Items: `payment_item_validate()` sets `chapter_id` (the "Belongs to"
    field; "members of a chapter" items belong to that chapter) and
    `currency = chapter_currency(chapter_id)`, then parses the amount in that
    currency. `payment_item_currency($item)` reads it everywhere (charges have
    their item's currency).
  - Payments: `payment_validate()` resolves the target first, then sets
    `currency`/`chapter_id` (charge or item: the item's; "Other": the
    member's chapter's) and parses the amount in it. Every creation path
    (`payment_submit`, `payment_record`, member edit, `payment_reverse` which
    copies both) stores what validation decided.
- **Locking** (`chapter_currency_locked()`): a chapter's currency is locked
  once a payment item or payment record of it or of any chapter below it
  exists (charges always belong to items). `chapter_validate_currency()`
  (called from `chapter_validate()`) refuses any save that would change the
  chapter's *effective* currency while locked: a new currency, a level change
  (national to state) or a move under another national chapter. Setting the
  code it already uses (e.g. Nigeria explicitly NGN on an NGN site) is not a
  change. `chapter_before_delete()` refuses deleting a chapter whose
  non-site currency is in use (its children would fall back to the site
  currency). An item's chapter and currency are fixed once it has charges or
  payments; "Duplicate" keeps both.
- **Admin field**: "Currency" on the chapter form (a select: "The site's
  currency (GBP)" plus Gather's list), shown only for national chapters and
  only to unscoped admins (a `show_fn` on the field; it is virtual and saved
  by `chapter_validate`). State/local chapters always store NULL. A chapter
  admin's save keeps the stored currency.
- **Chapter items**: an item of a chapter applies only to that chapter's
  members and those of the chapters below it (`payment_item_audience_sql()`
  adds the chapter to everyone / type / location audiences; "chosen
  members" accepts only them; optional items such as donations are offered
  to members of the chapter or a chapter below it, and members cannot report
  against another chapter's optional item). Untagged items behave as before.
  The item form has "Belongs to" (chapters listed with their currency) and the
  amount label names the currency.
- **Totals per currency, never added** (helpers in `src/lib/currency.php`:
  `money_add()`, `money_sorted()`, `money_currency_order()` (site currency
  first, then by code), `money_totals()` ("£42.50 · ₦5,250.75")):
  - `payment_report()`: rows per item/month/method *and currency*; `totals`
    is currency => total (was `total`, one int).
  - Reports page: each table gets a Currency column when more than one
    currency appears; the stat cards show one amount per currency.
  - `reportsCsv`: every row carries its own currency; one `total` row per
    currency (was one row in `site_currency()`). Item CSV: amounts in the
    item's decimals plus a `currency` column at the end.
  - `payment_dashboard()` (overview card and reports): `month` per currency;
    "most outstanding" ordered within the site currency first.
  - `payment_member_totals()`: `outstanding` and `paid_year` per currency
    (member's payments page, admin member tab, the member page button).
  - `payments_totals_check()` (System health): the four grand totals grouped
    by currency (charges by their item's), drift named per currency.
    `payments_reconcile()` (nightly cron, `bin/payments-reconcile`) also
    reports any record whose currency differs from its item's (report only).
    System health lists national chapters with their own currency.
  - Every amount on screen and in emails uses its own currency: item lists
    and pages, charges, balances, reminders (`payment_queue_reminder`),
    charge amount changes (parsed and logged in the item's currency),
    audit summaries, the data export (charges carry `currency`).
- **Forms**: the member's report form and the admin's record form show
  "Amount (GBP)" with its symbol when every choice is in one currency (as
  before); otherwise each choice names its currency and the label says "in
  the currency of what you paid for". Choices carry `data-decimals` /
  `data-symbol`; `payments.js` updates the symbol and the blur tidy-up from
  the chosen option.
- **Receipts**: `receipt_view_data()`, `money_words()` and the verify page
  already used the record's currency; tests now prove it (₦ and "naira" on an
  NGN receipt of a GBP site).
- **Chapter admins and payments** (`src/lib/scope.php`): `payments` is now a
  `SCOPED_PERMISSIONS` key. `scope_payment_sql()` = records of their
  chapters' members or priced for their chapters; `scope_charge_sql()` =
  charges of their members or of their chapters' items; items = tagged to
  their chapters (`scope_sql('chapter_id')`). Every handler of
  `Admin\Payments` applies them: queue, counts and badge
  (`payment_pending_count()` is cached per scope), bulk approve, show /
  prev / next, approve / reject / info / reverse / receipt (404 outside),
  all payments and its CSV, record (member and item must be in scope: their
  members' charges, site-wide items or their chapters' items), member tab,
  charge changes, add charge, items list, item pages, CSV, edit / update /
  status / duplicate / delete / remind / add members (404 outside), new
  items (must belong to one of their chapters), reports and CSV, the
  dashboard card. Receipt files (`payment_receipt_can_view()`): only of
  records in scope. Audit entries name the record's chapter in scope (the
  item's, else the member's).
  Routes opened in `scope_route_patterns()`: `/admin/payments`,
  `/bulk-approve`, `/all`, `/all.csv`, `/record`, `/reports`, `/reports.csv`,
  `/items`, `/items/new`, `/items/{id}` (+ `.csv`, `/edit`, `/status`,
  `/duplicate`, `/delete`, `/remind`, `/members`), `/member/{id}`
  (+ `/charges`), `/charges/{id}`, `/{id}` (+ `/approve`, `/reject`,
  `/info`, `/reverse`, `/receipt`).
  Still 403: `/admin/settings/payments` (super admin), `/admin/payments/
  preferences` (report emails list every chapter's reports; chapter admins
  stay out of `payment_admins()`), `/admin/payments/items/{id}/message`
  ("message unpaid" opens the message centre, which is closed to them).
- **Draft preview fix** (stage 2 open item): `staff_can_preview($viewer,
  $chapterId, $hasChapter)`. Posts, events and albums: a chapter admin
  previews drafts/scheduled items of their chapters only; global and other
  chapters' drafts answer 404 as for a visitor. Pages (incl. hidden ones),
  magazine issues, portfolio projects and podcast episodes carry no
  chapter: chapter admins see them as visitors do. Other staff unchanged.

### Interpretations

- "Tagged to a chapter" for dues and donations = the new item field "Belongs
  to"; an item for "members of a chapter" belongs to that chapter. Donation
  campaigns are optional items (applies to nobody, any amount) of a chapter:
  the site has no other donation-pricing feature (the Donate section shows
  details and links only).
- "A member's charges use their chapter's currency": a chapter's item only
  reaches that chapter's members, so their charges are in its currency;
  site-wide items stay in the site currency for everyone (spec: untagged
  items stay in the site currency). "Other" payments are in the member's
  chapter's currency.
- `payments.chapter_id` records the chapter a record was priced for (item's
  chapter, or the member's chapter for "Other"); the lock and the chapter
  admin scope use it, so later moves of the member do not change the record.
- Locked = an item or a record exists for the chapter or a chapter below it
  (a national chapter's currency is decided once for its whole tree). The
  check compares effective currencies, so it also blocks level changes and
  moves that would change the currency, and allows re-saving the same code.
- The site currency keeps its stage-D lock (any item, charge or payment).
- Chapter admins see payments "of their chapters' members or tagged to their
  chapters": a payment of their member for a site-wide item is in scope (they
  can approve it); the site-wide item's page is not (items are theirs only
  when tagged). They cannot change chapter currencies (global financial
  setting), add whole-site items or charge another chapter's item.
- Reports never convert: one total per currency, site currency first.

### Left open

- Moving a member to another chapter does not move existing charges or
  records (as before for audiences); their old records keep their currency.
- A chapter deleted while in the site currency leaves its items untagged
  (FK SET NULL) but priced as before.
- The admin "All payments" list shows each amount in its currency but has no
  currency filter; the item filter lists site-wide and in-scope items.
- No help-centre page yet for chapter currencies and chapter admins'
  payments (G8 docs).

### Checks

- `tests/addendum_g9_test.php`: 8 tests (migration; national/state/local
  inheritance and the form field; locking incl. move and delete; pricing of
  chapter items, charges, donations and every creation path; a two-currency
  site whose report, CSV, dashboard, member totals, health check and
  reconcile keep kobo and pence apart and whose per-currency totals match the
  ledger; receipts and words in the payment's currency and the two-currency
  report form; chapter admins' payment scope with 404s on every out-of-scope
  row and 403 on settings/preferences; the draft preview fix).
- `tests/addendum_g5_test.php` updated (payments kept and scoped).
- `tests/smoke_addendum_g5.php`: the permission matrix's independent list now
  includes the payment routes; over HTTP: in-scope payment 200 (in ₦) /
  out-of-scope 404, approve refused, queue and CSV scoped, items, member tab,
  reports, settings and preferences 403, an in-scope approve, the currency
  field on national chapters only, a locked currency refused (422), draft
  previews by scope.
- `bin/check`: 533 unit/DB tests, 921 smoke checks, 0 failed.

## Addendum G stage 4: country chooser, member check, docs (2026-12-09)

Builds G6 (choose your country, DG5), G7 (public member check, DG6) and the
G8 quality items (demo chapters, render/sloplint/axe sweeps, manager guide).
Addendum G is complete with this stage.

### What was built

- **No migration.** New settings: `header.country_chooser` (bool, off) and
  `members.public_check` (in the `members` setting, off). New member
  preference `public_check` in `members.prefs` (default off).
- **G6 Choose your country** (`src/lib/country_choice.php`, `Site\Country`):
  - Switch: **Admin → Design → Choose your country** (super admin; POST
    `/admin/design/country`, CSRF, audited "country chooser on/off"). It needs
    the `branches` feature; the checkbox is disabled while no published chapter
    has a country.
  - Header: a `<details class="country-pick">` in `.header-actions` (globe
    icon, the chosen code visible from 40rem, the full name in the summary's
    sr-only text). Its panel is a plain form: a labelled select ("All
    countries" + only countries with a published chapter, `chapter_countries()`),
    a hint, **Save** and, when chosen, **Clear**. Works without JavaScript
    (native disclosure + form POST); `header.js` only adds Escape and
    click-outside closing. The panel hangs from the right of the header
    actions; in the side rail (from 64rem) it opens upwards.
  - `POST /country` (CSRF first, 404 while off): sets or clears the cookie and
    redirects 303 to `back` (`safe_redirect_target()`, never `/country`),
    with a flash. Unknown codes are refused with a flash.
  - Cookie `gather_country`: the two-letter code only, first-party, path `/`,
    HttpOnly, SameSite=Lax, Secure on HTTPS, one year. Read by
    `visitor_country()`, which ignores it while the switch is off, when it is
    not `[A-Z]{2}` or when that country no longer has a published chapter.
  - Ordering (`country_first_sql($column)`): a leading
    `CASE WHEN chapter_id IN (...) THEN 0 ELSE 1 END` term, ids =
    published chapters in the country and every published chapter below them
    (`visitor_country_chapter_ids()`). Used by `/news` (and blog/projects,
    via `posts_public()`'s new `first_ids` filter), `/events`, the Latest posts
    and Upcoming events sections, and the Chapter news and events section in
    "every chapter" mode. Not applied while a `?chapter=` filter is chosen.
    `/news` and `/events` then say "Posts/Events from Ireland come first.
    Everything else follows." with a **Show in date order** button
    (`partials/country_first.php`, a POST form that clears the choice).
- **G7 Public member check** (`src/lib/member_check.php`, `Site\Verify`):
  - Switch: **Membership settings → Public member check** (super admin,
    audited when it changes). `member_check_on()` also needs the membership
    feature.
  - Member preference: **Email preferences → Privacy → Let anyone check my
    membership by my number**, shown only while the check is on; saving while
    it is off keeps the stored answer. Changes are audited as `consent`.
  - `GET /verify` (404 while off): "Check a member" form; `POST /verify`
    (CSRF first): empty or malformed numbers re-show the form (422); then
    `rate_take('member-check:<ip>', 10, 3600)` (the shared limiter; 429 page
    with Retry-After, no result); then one query by number. Opted-in, active
    accounts store `{number, found, name, current, chapter}` in the session;
    everything else stores `{number, found: false}`; both redirect 303 to
    `/verify#result` and the page shows the result once. Shown: name,
    "Current"/"Not current" (card valid until today or later, or no end date)
    and the published chapter's name. Nothing else (no photo, card code or
    dates).
  - Full card checks are unchanged (`/verify/{number}/{code}` from the QR code).
- **G8 demo** (`demo_seed_chapters()` in `src/lib/demo.php`, called by the
  charity demo): **Harbourside UK** (national, GB, coordinator Joseph Adeyemi,
  desk with photo) with the three existing local branches under it;
  **Harbourside Ireland** (national, IE, own currency EUR, desk with photo);
  **Cork Harbour** (local, Ireland > Munster > County Cork) with a tagged post
  ("Letter from Cork Harbour") and event ("Twin-town harbour walk"). Demo
  member Amara Okafor allows the public check. All rows are created inside
  `demo_tracked()`, so **Remove demo content** removes them (tested).
- **Chapters list**: a chapter with no place of its own is grouped under its
  nearest ancestor's country (`chapter_country_code()`), also for the
  country filter (the demo's three local branches sit under "United
  Kingdom", not "Other branches").
- **Phones**: below 30rem the header has no room for the chooser beside the
  site name (header-check found three-line names at 320 px), so there the
  same form (`partials/country_form.php`, ids `nav-country`) sits in the
  menu's extra block instead (the plain list without JavaScript, the overlay
  with it); from 30rem it is the header disclosure.
- **Hallmark fixes**:
  - Chapter page intro is a plain sentence: "A local branch in North Shore." /
    "A national branch in the United Kingdom." (no middle-dot meta string).
  - The Chapters section's rows layout uses `meta_html()` (separate items).
  - `money_totals()` joins currencies with " and " (amounts contain commas);
    stat cards use the new `money_totals_html()` (one line per currency,
    `.money-lines`).
  - Chapter page: **Upcoming events** and **Latest news** are left out when
    empty (visitors gain nothing from "none yet"; the owner sees the content
    lists in the admin).
  - `.date-tile .m` (the month on event rows) takes the tile's own text colour:
    the dark accent failed contrast on dark themes, where the tile is light.
  - Demo coordinator's desk copy shortened (the 80-word screen budget).
- **Layout fixes found by the sweeps**: `.layout-with-aside` is
  `minmax(0, 1fr)` in one column (an email address in the aside widened chapter
  pages by up to 26 px at 320 px in the monospace Terminal theme; aside
  mailto links may also break anywhere); the statement CTA (`.blk-cta.v-statement`)
  is one column as intended (it inherited `1fr auto` from 48rem, which
  squeezed the fitted head beside wide buttons in Terminal; pre-existing).
- **Dev tools**: `layout-check.mjs` has a `chapters` part: `/chapters`, every
  chapter page linked from it (up to 8), and, when the site has the chooser
  on, each header style with the country panel open. `audit.mjs` takes
  `OPEN_DETAILS=1` (opens every `<details>` before axe). The specimen pages
  already cover the Chapters (grid/index/rows) and Chapter news and events
  (split/rows) compositions (every section type, composition n on page n).
- **Docs**: `docs/manager-guide/chapters.md` (setting up, levels, places,
  word, public pages, coordinator's desk, chapter content, members, chapter
  admins, currencies, choose your country, member check), linked from the
  guide index, the help manifest and the help links of `/admin/branches` and
  `/admin/settings/chapters`. Updated: branches-groups, how-do-i,
  page-builder (the two chapter sections), design, members (membership
  settings), users-roles (Limit to chapters), member guide (the new
  preference). `bin/docs-html` rebuilt `dist/docs-site` (not tracked).

### Interpretations

- "Home page sections that list posts/events" = the Latest posts, Upcoming
  events and Chapter news and events (every chapter) sections, wherever they
  are placed. The event calendar stays in date order.
- "Puts first" reorders; with a small count the country's items take the first
  places and the newest global items move further down (still on `/news`).
- The country covers chapters at any level in it plus chapters below them
  (a local chapter with no place under the Ireland chapter counts as Ireland).
- No consent banner: the cookie is set only when the visitor asks, holds only
  a country code, is first-party and HttpOnly, and is read only to order the
  site's own lists: "strictly necessary for a service requested by the user"
  (PECR reg. 6(4), ePrivacy art. 5(3)). Documented in `country_choice.php`
  and in the guide.
- The country choice POST uses CSRF like every POST (a stale page gives 419);
  the cookie is never set by GET.
- "Current" = the card's valid-until date is today or later (or not set), for
  an active account; suspended accounts get the "no public record" answer.
- Same response shape: unknown, not opted in, not active and not verified all
  store the same session value and the same redirect; the rendered page is
  byte-identical apart from the number typed and the CSRF token (tested).
  Rate limit 10 an hour per address (contact is 5, card QR checks 60 per 10
  minutes); every check counts, found or not.
- The member check lives in **Membership settings** (the spec: "a membership
  setting"); the country chooser in **Design** (the spec: "a Design setting").

### Checks

- `tests/addendum_g8_test.php`: 9 tests (G6 off by default; choices,
  cookie, PRG, refused targets and codes, CSRF, clearing; ordering on /news,
  /events and the three sections with nothing hidden, the ?chapter= filter
  winning; the Design switch and its permission; G7 off by default, opt-in,
  preference kept while off; name/current/chapter only, identical answers for
  unknown, not opted in and suspended, CSRF; rate limit per address; the demo
  chapters and their removal; the chapter page wording, empty blocks and
  money totals).
- `tests/smoke_addendum_g8.php` over HTTP: demo chapters and pages; G6 404
  while off, Design switch CSRF/303, header form, cookie attributes,
  ordering, clearing (cookie deleted), off-site `back`; G7 404 while off, the
  membership setting, CSRF 419, an opted-in result, identical pages for
  unknown and not opted in, 422, the 11th check 429, QR checks unchanged.
- Updated: `site_test` demo counts (13 posts, 7 events, 6 branches),
  `addendum_g9_test` (money totals format).
- Render checks against the dev site (gather_dev with the demo chapters and
  the chooser and member check switched on, specimen pages refreshed):
  `layout-check.mjs all header,sections,chapters`: 55 themes, 14,355 layouts,
  0 failed; `header-check.mjs` (all themes, with and without JS, 320-1920 px):
  2,640 header layouts, 0 failed.
- Hallmark `sloplint --url --render --genre editorial` on `/chapters`,
  `/chapters/cork-harbour`, `/chapters/harbourside-uk` and `/verify` in Civic,
  Darkroom, Riso and Bloom: 0 FAIL (REFLEX/WARN left: small buttons 40 px,
  short heroes, 30 px section heads, a 3 + 1 last row in a country's list,
  "3 sections" on utility pages; fixed on the way: the closed country panel
  measured off-screen, the 80-word screen budget on a chapter page, the
  date-tile month contrast, the Check button below the 1280x800 fold).
- axe (`dev-tools/audit.mjs`, `OPEN_DETAILS=1`, desktop and mobile): `/chapters`,
  two chapter pages, `/verify` with the check on, `/news`, `/events`,
  `/account/preferences` (the new preference), `/admin/design`,
  `/admin/settings/membership`, `/admin/payments/reports`: 0 serious/critical.
  The home page (header with the chooser open) has one serious type, the
  pre-existing pinned-motion fade of process steps (also on the previous
  commit); the only moderate finding is the banner header's `.site-banner`
  outside a landmark (pre-existing).
- `bin/check`: 542 unit/DB tests, 950 smoke checks, 0 failed.

## Addendum G security review fixes (2026-12-10)

Fixes the findings of an independent security review of Addendum G
(stages 1-4). Regression tests: `tests/addendum_g_security_test.php`
(7 tests, prefix "Gsec").

### H1: chapter admins fail closed

- **Migration 036** (`036_security_review_g.sql`): `users.scoped` (set for
  every admin that had chapters) and `admin_chapters.chapter_id` now
  `ON DELETE RESTRICT` (was CASCADE).
- `user_is_scoped()` reads the flag: a chapter admin whose chapters are all
  gone has an **empty scope** (`admin_scope()` = []), keeps only the chapter
  permission keys, stays behind the route allow-list and out of staff
  notices (the recipient queries now test `u.scoped = 0`). Only
  `admin_chapters_set()` changes the flag, called by staff creation and
  `staff_apply_change()` (super admin, Users and roles).
- Users and roles: an explicit choice, "The whole site" / "Only the chapters
  ticked below" (`scope_mode`); "only" with none ticked is refused; a form
  that does not show the choice (chapters switched off) keeps it. An admin
  with no chapters left is flagged on the form and in the staff list ("No
  chapters left"). The audit summary names the change ("chapters none ->
  whole site").
- `chapter_delete_problem()` (called by `chapter_before_delete()`) refuses
  to delete a chapter while any admin is limited to it or to a chapter
  below it, naming those admins (name and email).

### H2 / M3: places stay inside their parents

- `chapter_place_within()`, `chapter_same_place()`,
  `chapter_nearest_placed()`, `chapter_place_consistent()` in
  `src/lib/chapters.php`.
- `chapter_validate()` (every admin): a chapter's place must lie inside the
  place of the nearest chapter above it that has one (same country; same
  state when that one has a state; same local area when it has one; never
  wider), and a chapter's new place must still contain the places of the
  chapters below it (the error names the first one outside). Chapters above
  without a place bound nothing for unscoped admins (older trees keep
  working).
- `scope_content_errors()` (chapter admins): the chapters they were given
  keep their parent, **place, level and order** (so a national chapter's
  level, and with it its currency, cannot be dropped: M3); a chapter they
  create or edit may have a place only when the nearest placed chapter above
  it is in their scope, and never the same place as a chapter outside their
  scope.
- Matching: `chapter_match_index()` skips any published chapter whose place
  is not inside every chapter above it (older inconsistent data), so
  recalculation never puts a member into a chapter outside its parent's
  place.
- Order: with the same-place refusal, a chapter admin's order values only
  break ties among chapters with the same place, which can then only be
  their own; order is therefore limited only on their given chapters.

### M1: migrations under strict SQL

- 034 and 035 were **edited in place**: the `JOIN ... CAST(...)` back-fills
  now cast only `IF(<type check> AND value REGEXP '^[0-9]+$', value, NULL)`,
  so text values (membership types, location filters, other audiences,
  invalid JSON) are never cast, whatever order the server evaluates the
  join in. On sites that already ran them nothing changes (migrations run
  once by file name); on new runs the result is the same rows. Caveat: a
  site where 035 failed half-way under strict MySQL 8 has its `ALTER`s
  applied but no `schema_migrations` row; re-running it fails on the
  existing column and needs a manual fix (drop the added columns, then
  migrate).
- 035's currency fallback stays `'NGN'`: that is `site_currency()`'s own
  default (`payment_settings()` falls back to NGN). The setting is now taken
  only when it is three capital letters, as `payment_settings()` does.
  **Migration 037** (`037_item_currency_codes.php`, PHP) gives any item whose
  currency is not in Gather's currency list `site_currency()`; items with a
  known code are untouched, so it is a no-op where 035 was right.

### M2: deleting a chapter keeps its records

- Refused while the chapter has payment items (including "members of this
  chapter" items) or payment records, whatever the currency (the earlier
  check only covered a non-site currency in use).
- In the delete transaction (`chapter_on_delete()`, a new `on_delete` hook
  of the content type): posts, events, albums, downloads, leaders, inbox
  messages and campaigns tagged to it move to its parent, and its local
  chapters move under the parent. A top-level chapter with tagged content is
  refused, naming the counts ("3 posts, 1 inbox message"). Members are
  recalculated as before.

### L1 / L5

- L1: `Admin\Payments::reverse()`: a chapter admin may still see a record
  priced for their chapter after the member moved away, but reverses only
  records of members who are in their chapters now (else a flash: ask a
  super admin).
- L5: a chapter admin may set their chapter's contact email to any address;
  noted under Known gaps.

### Checks

- `bin/check` (PHP 8.5, MariaDB 13): lint, secrets and theme clean; 553
  tests, 0 failed; smoke 950 checks, 0 failed.

## Addendum H stage 1: volunteering, tier changes, officers (2026-12-10)

Builds H1 (volunteering), H5 (change of membership type) and the Officer
flag of DH1 from the spec's Addendum H. The user chose the recommended
option for DH1-DH7. H2-H4, H6-H8, the DIRAi pack and the H9 sweeps for
those tools are later stages.

### What was built

- **Migration 040** (`040_volunteering_tiers.sql`): `record_history`
  (shared status/note history, `owner_user_id` FK users CASCADE so a
  deleted account takes its history), `volunteer_areas`,
  `volunteer_applications` (member FK CASCADE, area FK RESTRICT),
  `tier_requests` (member FK CASCADE) and `members.officer`.
- **Features** (registry, off for every kind, both need membership):
  `volunteering` (paths `/account/volunteering`, `/admin/volunteers`;
  permission `volunteers`; emails `volunteer_*`) and `tier_changes` (paths
  `/account/membership`, `/admin/members/tier-requests`; emails
  `tier_change_*`; decided with the existing `members` permission).
- **Permission** `volunteers` (14th key). It is in `SCOPED_PERMISSIONS`, so a
  chapter admin keeps it.
- **H1 member side** (`Account\Volunteering`, `templates/account/volunteering.php`):
  "My applications" (status in words, the note, Withdraw) and "Apply to
  volunteer" (tick open areas, skills, availability; each ticked area is
  its own application; 10 submissions a day). Only areas without an open
  application are offered.
- **H1 admin side** (`Admin\Volunteers`): `/admin/volunteers` (tabs Waiting,
  Approved, Declined, Withdrawn, All with counts; area, chapter and search
  filters; pager), `/admin/volunteers.csv` (same filters, audited),
  `/admin/volunteers/{id}` (details, other applications of the member,
  history, decision form), `POST /admin/volunteers/{id}/decide`,
  `/admin/volunteers/areas` (+ POST), `/admin/volunteers/areas/{id}` (+ POST,
  `/delete`). Sidebar: Community → Volunteers (badge = waiting) and
  Volunteering areas.
- **H5** (`Account\Membership`, `Admin\TierRequests`): `/account/membership`
  (current type, ask for another type with a reason, withdraw, past
  requests with notes), `POST /account/membership`,
  `POST /account/membership/{id}/withdraw`; `/admin/members/tier-requests`
  (tabs, search, inline Approve / Decline with a note),
  `/admin/members/tier-requests.csv`, `POST
  /admin/members/tier-requests/{id}/decide`. Sidebar: Members → Type changes
  (badge). The member's admin page shows a notice while a request waits.
- **DH1 Officer flag**: `POST /admin/members/{id}/officer` (an "Officer" box
  on the member's page), audit `officer_on` / `officer_off`; "Officers only"
  filter and an "Officer" badge in the members list; an `officer` column
  (`yes`/`no`) in the members CSV after the standard columns (export only:
  the import ignores unknown columns); `member_is_officer()` (active member
  accounts only) and `user_is_officer()` in `src/lib/tiers.php`.
- **Emails** (editable templates): `volunteer_approved`,
  `volunteer_declined` (group Volunteering), `tier_change_approved`,
  `tier_change_declined` (group Membership). Placeholder `{note}` is
  "A note from us: ..." or empty.
- **Bell and overview**: `admin_chrome()` adds `volunteers` and
  `tier_requests` to the detail and the label; the overview's Needs
  attention gets "Volunteer applications" and "Membership type requests"
  (also for chapter admins, counted in their chapters).
- **Chapter scope**: both records belong to the member's chapter
  (`members.chapter_id`, joined, not copied). Lists, counts, bell, CSV use
  `scope_sql('m.chapter_id')`; show/decide/officer answer 404 outside the
  scope and note the chapter for the audit. Route allow-list adds
  `/admin/volunteers(.csv|/{id}(/decide))`,
  `/admin/members/tier-requests(.csv|/{id}/decide)` and
  `/admin/members/{id}/officer`; the areas stay closed (403).
- **Privacy**: the member data export has `volunteering` and
  `membership_type_requests`; deleting the account deletes both and their
  history (FK cascades).
- **Docs**: `docs/manager-guide/volunteering.md` (new, in the help
  manifest), members.md (Officers, Membership type requests, the filter),
  chapters.md, users-roles.md, site-kind-features.md, the guide README and
  the member guide (Volunteering, Changing your membership type). Help
  links: `/admin/volunteers*` and `/admin/members/tier-requests`.
- **Fix on the way**: `payment_charge_create()` returned 0 instead of the
  new charge id (it read `lastInsertId()` after the item UPDATE). Callers
  only compared with null, so nothing visible changed.

### Reusable helpers (for H2, H3, H6)

- `src/lib/workflow.php`: `workflow_allows($map, $from, $to)` (a per-tool
  move map), `workflow_note()` (trim, normalise, 1,000 chars),
  `workflow_log($type, $id, $ownerUserId, $from, $to, $note, $actorId)`
  and `workflow_history()` over `record_history` (`$from === $to` = a note
  change), `workflow_badge()` / `workflow_badge_classes($admin)` (status in
  words with admin or account badge classes), `workflow_csv_out()` (BOM,
  no-store). Proposals, reports and expense claims can log into the same
  table with their own `record_type`.
- The admin list pattern (filter SQL starting with
  `scope_sql('m.chapter_id')`, a `*_SELECT` constant, `*_admin_find()` that
  404s and notes the chapter) is in `volunteering.php` and `tiers.php`.
- No private-attachment helper yet: H1/H5 upload nothing. H2 needs one
  (private media with owner + reviewers, PDF/image, 5 MB, three files).
- `volunteer_areas_seed()` for the DIRAi pack's twelve areas.

### Interpretations

- **Open application** = pending or approved; one per member and area,
  checked with the member row locked (`FOR UPDATE`). After a decline or a
  withdrawal the member may apply again.
- Admin moves: pending → approved/declined, approved → declined, declined
  → approved (unless a newer open application for the area exists).
  Withdrawn is final. Saving the same decision with a new note updates the
  note only (history entry, no email). Notes are optional for volunteering.
- Members may withdraw pending **or approved** applications (stopping
  volunteering); no email to admins on applications or withdrawals (the
  bell counts waiting ones).
- Skills and availability are both required (up to 2,000 characters each).
- Volunteering areas are global (one list) and managed by unscoped admins
  with `volunteers`; chapter admins decide only. Areas with applications
  cannot be deleted (close them).
- Volunteering and type requests are for member accounts; groups and staff
  get 404 / a redirect.
- H5 is a feature switch (`tier_changes`, off by default), as the addendum
  says every tool is. A member has one waiting request at a time;
  **declining needs a note**, approving does not. Approving sets
  `members.membership_type` at once and touches no charges ("from the next
  item": the next dues item opened for the new type; an open item with
  "include new members" does not add a charge on a type change, since
  `payment_charges_for_new_member()` runs only at verification). Admins can
  still change types directly; a request whose from-type no longer matches
  shows "type now ...".
- Officers: any admin with the members permission (chapter admins for their
  members) can set the flag; there is no officer-only screen yet. The flag
  stays when a member is suspended, but `member_is_officer()` answers false
  until the account is active again.
- Both screens are under existing groups (Community, Members) instead of a
  new sidebar group.

### Left open

- No admin email for new applications or requests (bell only).
- `volunteer_areas_seed()` is not called by any pack yet (DIRAi pack stage).
- Approved volunteers / Officers audiences: H8.
- Layout check (`layout-check.mjs`) was not extended to account and admin
  screens (it covers public sections and headers).

### Checks

- `tests/addendum_h1_test.php` (13 tests: migration; features off by
  default and gating; workflow helper; areas; applying, one open per area,
  withdraw, ownership; decisions, emails, history, audit; list filters,
  CSV, bell, overview; chapter scope for applications; H5 requests,
  decisions with untouched charges, chapter scope; officers; privacy
  export and deletion). Updated counts in admin, impersonation, messages,
  payments and E1 tests (14 keys, 22 features).
- `tests/smoke_addendum_h1.php` over HTTP (after the G5 smoke, with its
  chapter admin): pages 404 while off; areas; a member applies, duplicate
  refused, another member's withdraw 404; the chapter admin's list, show,
  CSV and decide in scope / 404 outside; type requests in and out of scope,
  approval changes the type, decline without a note refused; officers in
  and out of scope; members CSV filter. The permission matrices
  (`smoke_admin.php`, `smoke_addendum_g5.php`) switch both features on and
  cover the new routes.
- axe (`dev-tools/audit.mjs`, desktop, dark and mobile):
  `/account/volunteering`, `/account/membership`, `/admin/volunteers`,
  `/admin/volunteers/{id}`, `/admin/volunteers/areas`,
  `/admin/volunteers/areas/{id}`, `/admin/members/tier-requests`,
  `/admin/members/{id}`, `/admin/members`: 0 serious. The account tables
  stack into one card per row below 48rem (`.simple-table.stack`, cells
  labelled by `data-label`); before that the mobile table scrolled
  sideways.
- Hallmark sloplint: only the static tier ran usefully (pages behind log-in
  saved as files; the render tier could not load the site's stylesheets).
  Its FAILs are the shared admin chrome (sticky sidebar and top bar,
  focus/overflow rules it could not read from the linked CSS), not the new
  screens.
- `bin/check` (PHP 8.5, MariaDB): lint, secrets and theme clean; 578 tests, 0 failed; smoke 982 checks, 0 failed.

## Addendum H stage 2: proposals, reports, private attachments (2026-12-11)

Builds H2 (project proposals), H3 (reports) and the private-attachment
helper H6 will reuse, plus the fixes from the review of stage 1. The
recommended options of DH1-DH7 apply. H4, H6, H7, H8 and the DIRAi pack are
later stages.

### What was built

- **Migration 041** (`041_proposals_reports.sql`):
  `record_history.owner_visible` (default 1, so every stage 1 row stays
  visible to its member); `record_attachments` (record_type, record_id,
  media FK CASCADE, random 32-hex `token` UNIQUE, original name, MIME,
  size, uploader FK SET NULL); `proposals` (proposer FK users CASCADE,
  chapter FK SET NULL, title, problem, the place columns of G, people
  affected, outcomes, `cost_minor` + `currency` stored on the row, status
  ENUM, admin note, decider, `project_post_id` FK posts SET NULL);
  `report_types` (seeded: Minutes of a meeting, Activity report, Project
  report, Financial report); `reports` (writer FK SET NULL + `author_name`,
  type FK RESTRICT, chapter FK SET NULL, `activity_date`, sanitised HTML
  body, optional `proposal_id` / `project_post_id` FK SET NULL, status ENUM
  submitted / acknowledged / returned, admin note, decider).
- **Features** (off for every kind, both need membership): `proposals`
  (paths `/account/proposals`, `/admin/proposals`; permission `proposals`;
  emails `proposal_*`) and `reports` (paths `/account/reports`,
  `/admin/reports`, `/admin/settings/reports`; permission `reports`; emails
  `report_*`). Permissions 15 and 16, both in `SCOPED_PERMISSIONS`.
- **Private attachments** (`src/lib/attachments.php`, `Site\Attachments`,
  partials `attachments_input` / `attachments_list`): up to 3 files a
  record, PDF / JPEG / PNG / WebP / GIF, 5 MB each, type from the content
  (`media_validate()`'s finfo sniff, extension must agree; images are
  re-encoded). Stored with `media_store()` as `private` in folder
  `attachments`; `media_can_view()` refuses that folder for everyone (so
  `/media/{id}` answers 404 even to super admins) and the media library
  hides it. Downloads only via `GET /attachments/{token}`, which checks
  the feature and the record's own access function
  (`attachment_record_types()`), then streams with `private, no-store`.
  Removing a file, deleting a record (`attachments_delete_for()`) or an
  account (`attachments_purge_media()` after the transaction) deletes the
  stored files. Notes never mention files (kept separate on purpose).
- **H2 member side** (`Account\Proposals`): list, `/account/proposals/new`,
  `POST /account/proposals` (10 a day), `/account/proposals/{id}` (status
  in words, note, owner history, files, edit form when editable), `POST
  /account/proposals/{id}`. Members and group accounts (active, verified).
- **H2 admin side** (`Admin\Proposals`): `/admin/proposals` (tabs Open /
  New / Under review / More information needed / Approved / Declined /
  All, filters members or groups, chapter, search), `.csv`, `/{id}`, `POST
  /{id}/decide`, `/{id}/note` (internal), `/{id}/project`, `/{id}/delete`.
  Moves: submitted -> under_review / more_info / approved / declined;
  under_review -> more_info / approved / declined; more_info ->
  under_review / approved / declined; approved and declined -> under_review
  (not once a project exists). Note required for more_info and declined.
- **H3** (`Account\Reports`, `Admin\Reports`): Officers write from
  `/account/reports` (their chapter, fixed); any admin writes from
  `/admin/reports/new` and `/admin/reports/mine[/{id}]` (no permission
  needed; chapter admins choose one of their chapters). Reviewing:
  `/admin/reports` (tabs, filters type, chapter, from/to date, search),
  `.csv`, `/{id}`, `POST /{id}/decide`, `/{id}/delete`. Types:
  `/admin/reports/types[/{id}[/delete]]` (whole-site admins with
  `reports`; delete refused while in use; retire instead). Settings:
  `/admin/settings/reports` (super admin): `reports.members_see`.
  Moves: submitted -> acknowledged / returned; acknowledged -> returned;
  returned -> acknowledged. Note required to return. Writers edit while
  submitted or returned (saving a returned report resubmits it). The body
  uses the admin rich-text editor (`public/assets/js/account-rt.js` in the
  account) and `Sanitizer::clean()`.
- **Emails** (editable, group "Proposals and reports"): `proposal_new`
  (reviewers: `workflow_reviewers('proposals', chapter)` = super admins,
  unscoped admins with the key, and chapter admins whose chapters include
  the proposal's), `proposal_status` (proposer, every status change),
  `report_status` (writer, on acknowledge and return).
- **Bell, sidebar, overview**: Community -> Proposals, Reports (badges),
  My reports (every admin), Report types, Report settings; bell detail
  `proposals` / `reports`; overview cards "New project proposals" and
  "Reports to acknowledge" (chapter admins counted in scope).
- **Privacy**: `member_export()` adds `project_proposals` and `reports`
  (owner history only, file names); `account_delete()` deletes the user's
  proposals and reports with history and files.
- **Docs**: `docs/manager-guide/proposals.md`, `reports.md` (help centre
  manifest and screen links), member guide, site-kind-features,
  users-roles, members (Officers), chapters.

### Interpretations

- **"Project"** is a draft post in the Projects list (first category with
  base `projects`), tagged with the proposal's chapter, author the admin,
  body built from the proposal's text (sanitised; files not copied).
  Linked both ways: `proposals.project_post_id` and a notice on the post's
  editor. Needs the `content` permission too. Deleting the post frees the
  proposal (FK SET NULL): it can be reopened or made into a project again.
- **Group accounts** have no chapter: a group's proposal takes the
  chapter matching the place it chose (`chapter_match()`, recomputed on
  edit); with no match it has none and only whole-site admins see it. A
  member's proposal keeps the member's chapter at sending time.
- **Currency**: the chapter's currency (G9), the site's when it has none;
  stored on the row so a later currency change does not alter it.
- **Proposer edits** after more_info resubmit it (status submitted) and
  email the reviewers again. No withdraw for proposals (admins delete).
- **Internal notes**: `record_history` rows with `owner_visible = 0`; the
  owner view, the emails and the data export never include them.
- **Reports by staff** survive the account's deletion (organisation
  record, `user_id` NULL, `author_name` kept); Officers' reports are
  deleted with the account. Reports have no new-report email (bell only);
  the spec asks for notifications on proposals.
- **Members' switch**: a member reads acknowledged reports of their
  chapter and of every chapter above it (and their files); whole-site
  reports and returned or waiting reports are never shown; never public.
  The chapter page lists them only to such members (`private, no-store`).
- **Report links** offer projects and approved proposals within the
  writer's chapters (all for whole-site admins); an existing link is kept
  on edit even if it would no longer be offered.

### Fixes from the review of stage 1

1. `record_history.owner_visible` and `workflow_history_for_owner()` (owner
   rows only, no actor role or name: "You" or the site name). Callers check
   ownership/scope first. Members do not see history in H1/H5 screens yet;
   proposals and reports use the owner variant.
2. `workflow_csv_out()` applies `csv_safe()` to every cell; the per-caller
   mapping in volunteering and tiers is gone.
3. `workflow_note_error()` ("Keep the note under 1,000 characters.");
   proposals and reports validate and show it instead of truncating.
4. Approving a type request re-checks that `to_type` is still a type:
   "This type no longer exists; decline the request."
5. Approval is **refused** when the member's current type differs from the
   request's `from_type` (an admin changed it directly after the request);
   the admin declines it instead. Requests are not auto-closed.
6. `AND u.role = 'member'` in the volunteering and tier-request filters.

### Tests

`tests/addendum_h2_test.php` (16 tests: migration, features, the review
fixes, attachments, proposal statuses/edits/ownership, groups, admin list,
CSV, bell, projects, scope, report writers, decisions, list/types/scope,
members' switch, export and deletion with files). `tests/smoke_addendum_h2.php`
(real uploads through php -S: PHP-as-PDF and 5 MB refused, owner download
with no-store, `/media/{id}` 404, visitors and other members 404, chapter
admin's lists/CSV/show/decide/download limited to their chapters, project
creation, Officer reports, members' switch). `smoke_admin.php` and
`smoke_addendum_g5.php` cover the new routes in the permission and
chapter-admin matrices. Counts in older tests: 16 permission keys, 24
features.

## Addendum H stage 3: certificates (2026-12-11)

Builds H4 (membership and inauguration certificates, DH4: print pages saved
as PDF from the browser, no PDF library) and the fixes from the review of
stage 2. The recommended options of DH1-DH7 apply. H6, H7, H8 and the DIRAi
pack are later stages.

### What was built

- **Migration 042** (`042_certificates.sql`): one `certificates` table for
  both kinds: `kind` ENUM membership / inauguration, `number` UNIQUE, `code`,
  `member_id` UNIQUE FK members CASCADE (one membership certificate a member;
  deleting the member or the account deletes it), `chapter_id` FK branches
  SET NULL, `chapter_name` and `level` (kept as issued), `issued_on`,
  `signatories` (JSON list of name, title, media id), `status` ENUM current /
  replaced, `replaced_by` (self FK SET NULL), `replaced_at`, `issued_by` FK
  users SET NULL. Numbers come from `number_sequences` (scopes `cert_m`,
  `cert_i`, per year): `{PREFIX}-MC-2026-00001` and `{PREFIX}-IC-2026-00001`
  (the member prefix of Membership settings). Codes use `card_code_new()`.
- **Feature** `certificates` (off for every kind, needs membership; paths
  `/account/certificate`, `/verify/certificate`, `/admin/certificates`,
  `/admin/settings/certificates`). 25 features. **No new permission**: the
  existing `members` key opens the list, the certificates and the print
  pages; issuing and reissuing also need an admin limited to no chapter
  (route allow-list closes them to chapter admins, and the handler checks
  again). A new key did not fit: the people who manage members are the ones
  who certify them, and chapter admins already keep `members`.
- **Library** `src/lib/certificates.php`: settings with defaults, wording
  validation and rendering (`certificate_wording_html()`), numbers, the
  member's certificate (`certificate_for_member()`, created on first open
  under a member row lock), print data (`certificate_member_data()`,
  `certificate_inauguration_data()`), issue / reissue
  (`certificate_issue_validate()`, `certificate_issue()` under a chapter row
  lock), the admin list/CSV with `scope_sql('c.chapter_id')`,
  `certificate_lookup()` for /verify and `certificate_export()`.
- **Print design** (`templates/partials/certificate.php`,
  `public/assets/css/certificate.css`): A4 landscape, every size in
  container-query units of the certificate's width (as the ID card), so the
  account preview, the admin preview and the print page share one design.
  `@page certificate { size: A4 landscape; margin: 0 }`, one certificate per
  page, `print-color-adjust: exact`. Four CSS-only frames drawn with the
  theme tokens (classic double rule, ribbon with corner marks, engraved
  pattern band, simple line). Seal: the settings image, else the site logo,
  else the site's initial in a medallion. QR code drawn by `card.js`
  (`data-qr`, the vendored generator), "Print or save as PDF" button
  (`data-print`) in the print layout. A replaced certificate prints with a
  faint "Replaced" mark.
- **Member side**: `GET /account/certificate` (preview, print link, "See
  what the QR code shows", the expired notice as on the card) and `GET
  /account/certificate/print`; "Certificate" in the account menu after
  "Member card" (members with a number) and a line on the card page.
- **Admin side** (`Admin\Certificates`): `/admin/certificates` (tabs
  Current / Replaced / All, search, chapter filter, pager),
  `/admin/certificates.csv` (audited `export`), `/admin/certificates/new`
  (GET, POST; `?chapter=` preselects), `/admin/certificates/{id}`,
  `/{id}/print`, `/{id}/reissue` (GET, POST),
  `/admin/members/{id}/certificate` (a member's certificate print page,
  scoped like the member), `/admin/settings/certificates` (GET, POST, super
  admin). Sidebar: Members -> Certificates (members) and Certificate settings
  (super admin). The chapter's admin page (content form for branches) lists
  its certificates with Print, Reissue (whole-site admins) or Issue. The
  member's page has "Print certificate". Audit: `issue` and `reissue` on
  `certificate` (number, chapter, level, date; a reissue names the number it
  replaces), `update settings` "certificate settings".
- **/verify**: `GET /verify/certificate/{number}/{code}` (registered before
  the card check, same rate limit bucket, `no-store`, `noindex`). States:
  valid, expired (membership: the card's valid-until date passed), replaced
  ("replaced by a newer one issued on ...; no longer valid"), withdrawn
  (the chapter was deleted), invalid (404: unknown number, wrong code, or a
  member account that is not active, the same answer as the card check).
  A membership certificate shows the name, member number and valid-until
  date only (what the card check shows, without the photo); an inauguration
  certificate the chapter name as issued, level and date.
- **Settings** (`setting('certificates')`): title and wording of each kind,
  levels (default National, Zonal, State or province, Cell or local),
  border, seal image, and two suggested signatories (name, title, signature
  image). Placeholders: membership `{name} {member_number}
  {membership_type} {chapter} {join_date} {date} {site}`; inauguration
  `{chapter} {level} {date} {site} {chapter_word}`; any other `{...}` is
  refused on save.
- **Media**: the seal is stored public, folder `certificates`; signature
  images private in folder `certificates`, which `media_can_view()` opens to
  staff only (chapter admins too, so they can print). The membership
  certificate reuses the card's signatory title and signature image
  (Membership settings).
- **Privacy**: `member_export()` adds `membership_certificate` (number and
  date, or null); account deletion removes it (FK cascade).
- **Docs**: `docs/manager-guide/certificates.md` (help manifest and screen
  links), member guide ("Your membership certificate", data export and
  deletion lines), site-kind-features, members, chapters, users-roles, the
  guide README.

### Interpretations

- **"Every active member gets one"**: the certificate row (number + code)
  is created the first time the member or an admin opens it, not in bulk;
  numbers follow the order of first opening. Eligible: member accounts that
  are active and have a member number (as the card).
- **Live vs as issued**: a membership certificate always shows the member's
  current name, type, chapter and the current wording; an inauguration
  certificate keeps the chapter name, level, date and signatories it was
  issued with (reissue to change them). The wording, border and seal follow
  the settings for both.
- **Validity of a membership certificate** = the account is an active
  member and the card's valid-until date has not passed (no date = valid).
  Regenerating the card code does not affect the certificate code.
- **One current inauguration certificate per chapter**: issuing a second is
  refused ("open it and choose Reissue"); a reissue may change level, date
  and signatories, takes the chapter's current name, and keeps a level
  removed from the list since. Only the current certificate can be
  reissued. A deleted chapter's certificate stays listed ("deleted") and
  checks as no longer valid.
- **Signature images** for inauguration certificates come from the two
  places in Certificate settings ("Print the signature image" on the issue
  form); a reissue may keep the old image if the settings have none.
- **Join date** = `members.verified_at`, else `created_at`.
- The admin preview uses the admin's colours and fonts (a note under it
  says so); the print page uses the site theme.
- Dates on certificates use non-breaking spaces so they never wrap.

### Fixes from the review of stage 2

1. The file hint on report forms (account and admin, `'context' =>
   'report'` from `_report_fields.php`) says members of the chapter (and of
   chapters below it) may open the files once the report is acknowledged, if
   the organisation allows it. Member guide line added under Reports.
2. `attachments_remove_chosen()` deletes only the attachment rows and
   returns the media ids; `proposal_update()` and `report_update()` purge
   them with `attachments_purge_media()` after the commit, so a rollback
   keeps the files.
3. The three update handlers (`Account\Proposals`, `Account\Reports`,
   `Admin\Reports`) discard newly stored media when the update throws, as
   `store()` does.
4. `report_decide()` refuses an admin's own report ("another admin has to
   acknowledge or return it"); the report page shows that instead of the
   decision form.
5. `/attachments/{token}` while logged in as a member: the real admin must
   pass the record's check too (else 404), and each download is audited
   (`attachment_access` on the record).
6. The media library refuses the reserved folders `messages`, `receipts`,
   `attachments` and `certificates` (`MEDIA_RESERVED_FOLDERS`,
   `media_folder_reserved()`) on upload and when editing; a file in one of
   them cannot be moved out; private certificate images are not library
   items (404), a public seal can be edited but not moved.
7. PDFs download with `Content-Disposition: attachment`; images stay
   inline.
8. Proposal and report titles collapse whitespace and newlines on
   validation.

### Tests

- `tests/addendum_h4_test.php` (10 tests: migration; feature off by
  default and gating, including the member print page; membership
  certificate created once, numbering, eligibility, everything printed, the
  account pages and the card link; escaping of member names, chapter names,
  signatory names and the owner's wording, and placeholder validation;
  /verify valid / expired / not valid with no extra personal data and a
  separate card code; inauguration issue, one current per chapter,
  validation, reissue and "replaced", a deleted chapter; issuing needs an
  unscoped admin with members, audit, settings for super admins only; chapter
  scope for the list, show, print, CSV, the route allow-list, members'
  certificates, the chapter page and the sidebar; export and deletion; the
  signature-image media rule).
- `tests/addendum_h2_review_test.php` (8 tests, one per review fix).
- `tests/smoke_addendum_h4.php` over HTTP (34 checks: 404 while off; the
  member's page, print page (A4 landscape stylesheet, QR data, no-store) and
  escaped name; /verify valid, expired, wrong code; the super admin issues,
  prints, opens settings and the chapter page; the G5 chapter admin lists,
  prints and exports only their chapter, 404 outside it, 403 on issue,
  reissue and settings; reissue and "replaced" on /verify; settings saved
  and shown with an escaped chapter name; deletion with the account).
- `tests/smoke_addendum_h2_review.php` (9 checks: one-line titles, PDF as
  attachment and image inline, a failing update (a temporary trigger) leaves
  no stray media, downloads while logged in as the member refused without
  the proposals permission and audited with it, reserved upload folder).
- The permission matrices (`smoke_admin.php`, `smoke_addendum_g5.php`)
  switch certificates on and cover the new routes (`/admin/certificates*`
  needs members; a chapter admin reaches the list, CSV, show and print only;
  `/admin/members/{id}/certificate` with the members rules). Counts: 25
  features (E1 test); the C3 media test now reads the reserved folders.
- Render: the account page, print pages (member and inauguration) and admin
  screens were screenshotted on the dev site at desktop and 390 px; both
  print pages save as one A4 landscape PDF page (842 x 595 pt). axe
  (`dev-tools/audit.mjs`, desktop, dark, mobile): `/account/certificate`,
  `/account/certificate/print`, `/account/card`, `/verify/certificate/...`,
  `/admin/certificates`, `/admin/certificates/{id}`, `/new`, `/{id}/reissue`,
  `/{id}/print`, `/admin/settings/certificates`, `/admin/branches/{id}/edit`:
  0 serious (print pages now wrap their content in `<main>`; the chapter
  page's certificate list wraps on phones). Hallmark sloplint: only the
  static tier ran usefully (saved pages; the render tier could not load the
  site's stylesheets, as in stage 1); its FAILs are about the linked CSS it
  could not read (focus styles, overflow clip), not the certificate.
- `bin/check` (PHP 8.5, MariaDB): lint, secrets and theme clean; 612 tests,
  0 failed; smoke 1067 checks, 0 failed.

### Left open

- Membership certificates are not bulk-printed (one at a time from the
  member's page); no A4 sheet of many.
- No "withdraw" for an inauguration certificate other than reissuing or
  deleting the chapter.
- The print page uses the browser's print dialog: margins and "Background
  graphics" are the user's choice (the help page says what to pick).

## Addendum H stage 4: expense claims (2026-12-11)

Builds H6 (expense claims), using the recommended options of DH1-DH7, plus the
fixes from the fresh review of stage 3 (commit 7a1337c). The fixes are in
their own commit, before the expense claims. H7, H8 and the DIRAi pack are
later stages.

### Review fixes for stage 3 (separate commit)

1. **Sequence deadlock.** `INSERT IGNORE` followed by `SELECT ... FOR
   UPDATE` deadlocked (1213) when two transactions created the first
   number of a period at the same time: both took shared locks on the
   duplicate key and then both waited for the exclusive lock.
   `db_counter_lock($table, $key, $column)` now runs `INSERT ... ON
   DUPLICATE KEY UPDATE col = col` (an exclusive lock straight away) and
   then the `FOR UPDATE` read. It is used for certificate numbers, member
   numbers (`member_issue_number`) and receipt numbers
   (`payment_next_receipt_number`). The chapters recalculation flag uses the
   same upsert. `db_tx_retry()` retries a whole transaction on 1213/1205
   (used by `certificate_for_member`). A reserved column such as
   `` `last_value` `` is passed quoted, so the MySQL 8 reserved-word test
   still finds every use backticked. A test drives two real mysqli
   connections: the old pattern gives 1213, the new one makes the second
   transaction wait.
2. **Certificates media folder.** `media_can_view` for the `certificates`
   folder (signature images) needs `user_can($user, 'members')` as well as
   being staff.
3. **Revoking a certificate.** Regenerate card code also gives the
   membership certificate a new code, so the old QR stops checking as
   valid. The confirm text and the flash say so; certificates.md documents
   it, and that QR codes give "page not found" while the feature is off.
4. **Media usage.** The seal and the two signature images appear as used
   (`settings:certificates`) in the media library.
5. **Deleting proposals and reports.** `proposal_delete` and
   `report_delete` delete the attachment links, history and row in one
   transaction (`attachments_detach_all`) and purge the files only after
   the commit. A trigger test shows nothing is lost when the row delete
   fails. Expense claims use this pattern from the start.

### What was built (H6)

- **Migration 043** (`043_expense_claims.sql`):
  - `expense_claims`:
    - `user_id` (FK users SET NULL), `claimant_name`, `claimant_kind`
      (officer / staff / group);
    - `chapter_id` (FK branches SET NULL), `title`, `details`, `currency`
      CHAR(3), `total_minor` BIGINT;
    - `bank_sealed` (libsodium `secret_seal` of a JSON object) and
      `bank_blanked_at`;
    - `status` (submitted / queried / approved / paid / declined /
      withdrawn) and `admin_note`;
    - `approved_by/at`, `paid_on`, `payment_reference`, `paid_by/at`,
      `decided_by/at`, `submitted_at`, `created_at`, `updated_at`.
  - `expense_claim_items`: `description`, `unit_minor`, `quantity`
    DECIMAL(10,2), `total_minor`, `sort` (FK claim CASCADE).
- **Feature** `expenses`: off for every kind, needs membership; paths
  `/account/expenses`, `/admin/expenses`, `/admin/settings/expenses`; emails
  `expense_`. 26 features.
- **Permission** `expenses` (the 17th key), scoped (in
  `SCOPED_PERMISSIONS`). Chapter admins handle claims of their chapters and
  the chapters below them; claims for no chapter are for admins of the whole
  site.
- **Library** `src/lib/expenses.php`:
  - settings: `partners`, `blank_days` 0-365, default 90;
  - claimants: Officers, staff, and groups when partners are allowed;
  - chapter choice:
    - an Officer's claim is fixed to their chapter;
    - a chapter admin picks one of their chapters;
    - whole-site admins and groups pick any chapter or none;
  - server totals: line = round(unit x qty) in minor units, half up, with a
    quantity of up to two decimals (empty means 1); the claim total is the
    sum of the lines. Typed totals are ignored;
  - currency: `chapter_currency()`, or the site currency for no chapter.
    An edit keeps the currency while the chapter is unchanged;
  - bank details: validation, sealing, the leak check on notes, claim and
    edit, the status moves, emails, list filters, totals per currency, the
    bell count, CSV, export, deletion and the cron.
- **Routes**:
  - account (Officers and groups): `GET/POST /account/expenses`,
    `GET /account/expenses/new`, `GET/POST /account/expenses/{id}`,
    `POST /account/expenses/{id}/withdraw`;
  - admin handling (`expenses`): `GET /admin/expenses`,
    `GET /admin/expenses.csv`, `GET /admin/expenses/{id}`,
    `POST /admin/expenses/{id}/decide`, `POST /admin/expenses/{id}/delete`;
  - admin's own claims (any staff): `GET/POST /admin/expenses/new`,
    `GET /admin/expenses/mine`, `GET/POST /admin/expenses/mine/{id}`,
    `POST /admin/expenses/mine/{id}/withdraw`;
  - settings (super admin): `GET/POST /admin/settings/expenses`.
- **Admin screens**:
  - Payments → Expense claims, with a bell badge;
  - My expense claims;
  - Expense settings;
  - an attention card on the overview.
- **Emails** `expense_new` (to the handlers on a new claim, and on an
  answer) and `expense_status` (to the claimant on every status change).
  Neither has a bank-details placeholder.
- **Receipts** are private attachments (`expense_claim` record type).
  Downloads check `expense_can_view_id`: the claimant, or an in-scope admin
  with `expenses`.
- **Cron** `expense_privacy` runs daily at 04:05 and always, whether the
  feature is on or off. It blanks the bank details of paid claims
  `blank_days` after `paid_on`, and those of declined or withdrawn claims
  missed earlier. It also purges the receipts of former claimants' paid
  claims once `retention_years` have passed since payment.
- **Account deletion** (`expenses_account_purge`, run inside the
  `account_delete` transaction):
  - paid claims stay: `user_id` NULL, bank details blanked, the claimant's
    name kept, the history rows detached from the owner (owner_user_id
    NULL), the claimant's own answers removed, and their name in admins'
    notes replaced by "the claimant";
  - every other claim is deleted, with its history; its receipts are
    purged after the commit.
- **Export**: `member_export()['expense_claims']` holds the claims, their
  lines, the bank details while they are kept, and the history with only the
  member's own notes.
- **Docs**:
  - `docs/manager-guide/expenses.md` (help centre);
  - the member guide;
  - site-kind-features, users-roles, payments (the records period and a
    cross-reference) and the README index.

### Interpretations

- **Status words.** "Queried" is shown as "Question asked".
- **Allowed moves.** The claimant may withdraw while the claim is submitted
  or queried; edits are allowed in the same states. The admin moves are:
  - submitted to queried, approved or declined;
  - queried to approved or declined;
  - approved to paid or declined.
  Paid and declined are final.
- **Own claims.** "Cannot approve or pay their own claim" is applied to
  every decision: an admin cannot ask about or decline their own claim
  either.
- **Answers.** A queried claim needs an answer. The answer is
  owner-visible history and sends the claim back to submitted. Notes,
  references and answers are refused when they contain the account number
  or an IBAN-like token of the free-text details, so bank details cannot
  enter history, emails or CSV.
- **Bell.** It counts submitted and approved claims (to check, to pay) in
  scope, excluding the admin's own.
- **Date filter.** It applies to the day the claim was made (site time
  zone).
- **Deleting claims.** Admins may delete declined or withdrawn claims at
  any time, and paid claims only after `retention_years` from `paid_on`.
  Submitted, queried and approved claims cannot be deleted.
- **Retention.** "Kept for the records period" protects paid claims. Their
  receipts go only for former claimants, after the period.
- **Currency lock.** Claims do not lock a chapter's currency (only payment
  items do); each claim stores its own currency.
- **Remembered input.** Bank fields are never kept in the remembered form
  input after a validation error: they are typed again.
- **Rate limit.** 20 claims a day per claimant.

### Tests

- `tests/addendum_h6_test.php` (13 tests) covers:
  - the migration and the feature;
  - claimants, server totals, the status moves and self-decision refusal;
  - totals per currency and the CSV;
  - chapter scope, including receipt downloads;
  - bank-detail non-leakage and cron blanking;
  - account deletion, export, settings, the bell and emails.
- `tests/addendum_h4_review_test.php` (6 tests) covers the review fixes.
- `tests/smoke_addendum_h6.php` runs over HTTP:
  - real receipt uploads and downloads;
  - chapter-admin scope and CSV;
  - question and answer, and paying with a reference;
  - self-approval refusal and settings;
  - no bank details in emails, CSV or audit;
  - account deletion.
- `smoke_admin.php` and `smoke_addendum_g5.php` cover the expenses routes
  in the permission matrices.
- Counts: 17 permission keys and 26 features in the older tests.

## Addendum H stage 5: partner tools, audiences (2026-12-11)

Builds H7 (partner tools for group accounts) and H8 (new email audiences),
using the recommended options of DH1-DH7, plus the fixes from the fresh
review of stage 4 (commit ecb49d3). The fixes are in their own commit
(69bd27f), before H7/H8. The DIRAi site pack switches the H features on in
its own repository. This is the last stage of Addendum H.

### Review fixes for stage 4 (separate commit 69bd27f)

1. **Impersonation (high).** `impersonation_blocked_pages()` closes
   `/account/expenses` and everything below it ("Expense claims hold bank
   details, so they are closed while you view the site as the member").
   `Site\Attachments::download` answers 404 for `expense_claim` attachments
   while impersonating, even for an admin who could see the claim in the
   admin. The H7 per-opening list of interested members is closed the same
   way (see below).
2. **Stale decisions.** The decision form carries a hidden `seen`
   fingerprint (`expense_fingerprint()`: sha256 of updated_at, total,
   currency, status, attachment ids and lines). `expense_decide` compares it
   on the locked row and refuses with "The claim changed while you were
   looking at it: check it again."; it also re-runs `scope_allows_chapter`
   on the locked row (a claim moved to another chapter meanwhile).
3. **Quantities.** A comma is accepted only as a thousands separator
   (`/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/`); "2,5" is refused with "Use a full
   stop for decimals in the quantity (2.5, not 2,5)."
4. **Remembered input.** When a note, reference or answer is refused for
   holding bank details, `expense_input_to_remember()` drops note,
   reference and answer from the remembered form input.
5. **Account deletion.** `expenses_account_purge` also replaces the
   claimant's name in `expense_claims.admin_note` of kept paid claims.
6. **Rate limit.** Sending a claim uses the atomic `rate_take` (20 a day),
   released again on a validation error or an exception.
7. **Docs** (`expenses.md`): the bank-detail check is best effort (short
   numbers are not caught; do not type bank details into the title,
   details or lines); sealed bank details stay in database backups until
   those backups expire; decisions refused when the claim changed;
   impersonation closes claims.
- Tests: `tests/addendum_h6_review_test.php` (6 tests); the H6 tests and
  smoke post the fingerprint, and the smoke adds a stale-decision check.
- Left for the user (not built): deleting former claimants' paid claims
  after the retention period, and a four-eyes rule (payer is not the
  approver).

### What was built (H7)

- **Migration 044** (`044_partner_tools.sql`):
  - `partner_offers`: `group_id` (FK groups_orgs CASCADE), `name`,
    `description`, `link`, `image_media_id` (FK media SET NULL), `status`
    (pending / approved / declined), `admin_note`, `decided_by/at`,
    timestamps;
  - `partner_openings`: `group_id` (FK CASCADE), `title`, `description`,
    `closes_on` DATE, `status` (open / closed), timestamps;
  - `partner_interests`: `opening_id` (FK CASCADE), `member_id` (FK members
    CASCADE), `message`, `created_at`, UNIQUE (opening_id, member_id);
  - `programmes`: `name` (unique), `slug` (unique), `description`,
    `published`, `sort`, timestamps; `programme_groups` (programme_id,
    group_id), both FK CASCADE;
  - `groups_orgs.ref_code` CHAR(12) unique and
    `groups_orgs.referred_by_group_id` (FK groups_orgs SET NULL).
- **Feature** `partner_tools`: off for every kind, needs `membership` and
  `branches` (group accounts live under branches); paths `/account/partner`,
  `/account/offers`, `/account/openings`, `/programmes`, `/admin/partners`,
  `/admin/programmes`; emails `partner_`. 27 features.
- **Permission**: none added (still 17 keys). The admin screens reuse
  `members` (Admin → Groups already uses it) and are for admins of the
  whole site only: groups have no chapter, so the routes are not in
  `scope_route_patterns()` (403 for chapter admins) and each handler checks
  `admin_is_scoped()` again.
- **Library** `src/lib/partners.php`: offers (validation, http/https links
  through `safe_url` + `FILTER_VALIDATE_URL`, image through `media_store`
  in the public folder `partners`, create with a per-group limit of 50 under
  a row lock, update back to pending, decide, notify, CSV), openings (open
  state, validation, interest under a lock on the opening, withdraw,
  notify, CSV without member details), programmes (validation, groups,
  public lists, seeding), referrals (lazy random code, share URL, referrer
  lookup, counts) and privacy (export, account purge).
- **Routes**:
  - public: `GET /groups/{slug}` (listed groups; owned by `branches`, so it
    stays while partner tools are off, showing items and programmes only
    while they are on), `GET /programmes`, `GET /programmes/{slug}`;
  - group account: `GET /account/partner`, `GET/POST
    /account/partner/offers`, `GET/POST /account/partner/offers/{id}`,
    `POST /account/partner/offers/{id}/delete`, `GET/POST
    /account/partner/openings`, `GET/POST /account/partner/openings/{id}`,
    `POST /account/partner/openings/{id}/delete`;
  - member account: `GET /account/offers` (search `q`), `GET
    /account/openings`, `POST /account/openings/{id}/interest`, `POST
    /account/openings/{id}/withdraw`;
  - admin (`members`, unscoped): `GET /admin/partners`, `GET
    /admin/partners.csv`, `GET /admin/partners/{id}`, `POST
    /admin/partners/{id}/decide`, `POST /admin/partners/{id}/delete`, `GET
    /admin/partners/openings`, `GET /admin/partners/openings.csv`, `GET
    /admin/partners/openings/{id}`, `POST
    /admin/partners/openings/{id}/delete`, `GET/POST /admin/programmes`,
    `GET/POST /admin/programmes/{id}`, `POST /admin/programmes/{id}/delete`.
- **Screens**: Members → Partner offers (bell badge and an overview card
  "Partner offers to approve"), Partner openings, Programmes; Admin →
  Groups gets a **Referrals** column while the feature is on. Account menu:
  Partner tools (groups), Partner offers and Work with a partner (members).
  The groups directory links each name to its page. `/join/group?ref=`
  shows "You were invited by …" and carries the code in a hidden field.
- **Emails** `partner_offer_status` (to the group on a decision) and
  `partner_interest` (to the group's own account address on new interest;
  the member's email is not in the email).
- **Privacy**: `member_export()['partner_tools']` (a member's interest
  with messages, or a group's items and openings); `account_delete` runs
  `partner_account_purge` before it removes or detaches the group row: a
  group's openings (with interest) go; an unverified group's items go with
  their history and images; verified groups stay listed with their items, as
  before. A member's interest goes with the member row (FK CASCADE).
- **Impersonation**: `/account/partner/openings/{id}` (the interested
  members' names, emails and messages) is closed while viewing as the group;
  the openings list (counts only) and the items stay open.
- **CSS**: tokens only, in `site.css` (group page, offer cards, account
  tabs and lists, and a `.btn.danger-ghost` the site had no rule for) and
  `admin.css` (programme group columns, item image).
- **Dev tool**: `dev-tools/layout-check.mjs` has a `partners` part
  (`/groups`, the first group pages, `/programmes` and its pages).

### What was built (H8)

- `audience_types()` adds `coordinators` ("Chapter coordinators and chapter
  admins"), `volunteers` ("Approved volunteers") and `officers`. Each takes
  an optional chapter (`audience_scope_chapter`, stored as `value`; the
  chapter and the chapters below it); volunteers take an optional area
  (`audience_area`, stored as `field_id`).
- SQL:
  - coordinators: the email of the published leader named as a published
    chapter's coordinator; else, when a coordinator's name is typed, the
    chapter's email only if it is an active account's address (see the
    review fixes); plus active chapter admins (`admin_chapters`) of those
    chapters.
    A coordinator whose email is a member account counts as that member
    (their newsletter preference applies);
  - volunteers: active members with an approved application (optionally in
    the area); officers: active members with `officer = 1`. Both as members.
- Counts, campaigns and exclusions run through the existing
  `audience_resolve` (dedup, suppressed addresses, the newsletter
  preference for members; essential notices skip only the preference).
- Choices: coordinators while branches is on, volunteers while
  volunteering is on, officers while membership is on. A chapter admin gets
  "Members of one of your chapters" plus the three, and
  `scope_audience_error` requires one of their chapters (the whole site is
  refused). `audience_chapter_id` returns the chapter for all four chapter
  audiences, so `campaigns.chapter_id` keeps scoping campaign lists.
- `campaigns.js` shows `[data-audience-for]` blocks for any type in a
  space-separated list.

### Interpretations

- **Permission**: `members` reused; partner screens are unscoped only.
- **Referral reference**: the spec allows the group number or a ref token;
  a random 12-character token is used (group numbers are predictable). A
  referral is stored only while the feature is on and the referrer is
  verified and listed (active), and counted once the new group verifies
  (suspended referred groups are not counted).
- **Approval**: editing an approved or a declined item sends it back to
  pending (and clears the note). Declining needs a note. Saving unchanged
  values changes nothing.
- **Visibility**: only active (listed) groups' approved items show, on the
  group page and in the members' list; programme pages list only active
  groups, while a hidden group still sees its programmes in its account.
- **Openings**: a new opening is always open and its closing date must be
  today or later (at most two years ahead); a closed opening may keep a past
  date. "Expired" means the closing date has passed (site time zone).
  Withdrawing deletes the interest. The group's list shows active member
  accounts only. 20 expressions of interest a day per member.
- **Group-account links**: proposals (H2) and expense claims (H6, when
  allowed) were already in the group menu; a test checks them.
- **Coordinator audience**: a chapter with neither a coordinator leader nor
  a typed coordinator name contributes nobody (its general email is not a
  coordinator). With a typed name, the chapter email is used only when it
  is an active account's address: a chapter admin can set their chapter's
  email to any address (known gap L5 of the security review), which would
  otherwise receive site-wide campaigns. A coordinator leader's email is
  still used as typed (published leaders only); chapter admins can edit
  their chapters' leaders, so the same concern applies there in principle.

### Tests

- `tests/addendum_h7_test.php` (14 tests: 12 H7, 2 H8): migration and feature;
  offer validation, approval, back-to-pending, suspended groups; a group
  changing only its own items; images; the members-only list and the group
  page; interest rules (once, withdraw, closed and expired, the group's
  view, another group refused); admin permission, bell, sidebar and chapter
  admins refused; programmes; referrals through the join form; the group
  menu; privacy; impersonation; H8 audiences (with chapters, areas,
  exclusions) and their scope for chapter admins.
- `tests/smoke_addendum_h7.php` (HTTP): off by default, a real image upload,
  CSRF, approval, back-to-pending, another group refused, openings and
  interest, programmes, the referral form, chapter admin 403, the H8
  audience picker, emails without the member's address, clean-up.
- `smoke_admin.php` (partners and programmes need `members`) and
  `smoke_addendum_g5.php` (403 for chapter admins) cover the new routes.
- Counts: 27 features (E1 test), 17 permission keys.
- Full check: 651 tests, 0 failed; 1148 smoke checks, 0 failed. After the review fixes below: 655 tests and 1149 smoke checks, 0 failed.
- Sweeps: sloplint `--render --genre editorial` on `/groups`,
  `/groups/{slug}`, `/programmes`, `/programmes/{slug}`: 0 FAIL. axe
  (dev-tools/audit.mjs) on the public, member, group-account and admin
  partner pages, desktop, dark and mobile: 0 serious. layout-check
  `partners`: 55 themes, 2970 layouts, 0 failed. Account and admin screens
  checked at 1280 and 390 px.

### Fixes from the review of stage 5

Found by a fresh review of 69bd27f and f60c110 (nothing Critical or High),
fixed in their own commit:

- **M1 stale approvals.** The decision form carries a hidden `seen`
  fingerprint (`partner_offer_fingerprint()`: sha256 of name, description,
  link, image and status). `partner_offer_decide` compares it after `FOR
  UPDATE` and refuses with "The item changed while you were looking at it:
  check it again.", so an edit the group made while an admin was reading is
  never published unseen. The handler always passes it (a missing one is
  refused).
- **M2 coordinators audience.** Only published chapters and published
  coordinator leaders count. The chapter-email fallback for a typed
  coordinator name is used only when that address is an active account's
  email (a chapter admin can type any chapter email).
- **M3 media in use.** `media_references()` lists partner item images
  ("Partner offer"; needs public once approved, otherwise visibility is left
  alone), so the media library shows them as used and warns before deleting.
- **L1 referrals.** `partner_ref_group` needs a listed (active) referrer, so
  a hidden group cannot refer and its name is not shown on the join page;
  `partner_referral_counts` leaves out suspended referred groups.
- **L5 deleting a group.** Admin → Groups → Delete removes the group's
  item history and purges its item images after the commit
  (`partner_group_delete_prepare`, called from `content_delete`), as account
  deletion does.
- **L6** The `expense_decide` docblock is back above its function.
- Tests: 4 new tests ("H7 review …") in `tests/addendum_h7_test.php`; the
  H7 and H8 tests and the smoke post the fingerprint, and the smoke adds a
  stale-approval check.

## Addendum H10: join dates on import (2026-12-11)

- `members_import_csv` reads an optional `joined` column for **new** rows;
  `member_import_joined()` turns it into UTC at noon in the site's time
  zone (so the local date never shifts) and refuses impossible, pre-1900
  and future dates (the row is reported and skipped). A value with a time
  (`YYYY-MM-DD HH:MM[:SS]`) is the export's own UTC `users.created_at` and
  is kept as it is, so an export imports back unchanged (test R1).
- It sets `members.created_at`, `members.verified_at` (read by the
  certificate) and `users.created_at` (read by the admin member page, the
  export and "new members this week"), so every place agrees.
- Update mode ignores it: an existing member's date is never rewritten.
- Side effect, accepted: a back-dated account counts as older than
  `COMMENT_REPORTER_MIN_DAYS`, so its comment reports count towards
  auto-hiding at once. Imports are made by an admin from a real membership
  list, so these are not throwaway accounts.
- Tests: 2 in `tests/addendum_h10_test.php`. Docs: manager guide, Members →
  Importing.

## Site agent, stage 1 (2026-12-23)

Spec: `website-builder-re/specs/site-agent.md` (approved 2026-12-23). Guide:
`docs/agent.md`. A brief becomes a draft site on this computer through typed
tools; a person approves the plan.

- `src/Agent/Registry.php` is the only way a tool runs: schema, the person's
  permissions, a local draft site, an approved plan, limits, audit log.
- Adapters for Anthropic, OpenAI, Google and OpenAI-format services are plain
  HTTPS calls (Gather has no Composer packages). They are tested against replies
  in the shapes of the companies' documentation, **not against the live
  services**: no API key was available. The runner has not built a site with a
  live service yet.
- The two trial sites (charity and plumber, in `projects/agent-trials`) were
  built by Claude Opus 5.6 calling these tools through `bin/agent-tools`.
- `Admin\Content::rowToValues` moved to `content_row_values()` so undo reads an
  item the same way the edit form does.
- Two independent reviews (site quality, security). Every confirmed security
  finding is fixed with a test in `tests/agent_test.php`. Not fixable here: a
  database reached over a tunnel looks local (stated in the guide).

Found in Gather by the agent's checks (fixed since, see the next section):

- `.countdown span` on event pages is 4.14:1 with some brand colours (needs
  4.5:1).
- The focus ring on a button inside a coloured "Call to action" band can fall
  below 3:1 (1.3:1 with green and amber).
- List pages have fixed introductions the owner cannot change ("Gatherings,
  workshops and celebrations...", "What we offer, with prices.").
- Service pages offer "Contact us" even when the owner set a header button.
- Hiding "Log in" also hides the owner's header button.

## Faults found by the site agent, fixed (2026-12-23)

- **Quiet text on dark bands**: `design_own_tokens()` sets `--c-dark-muted`
  when the owner's brand is the dark band and the usual 68 % light ink is
  below 4.5:1 on it. Countdown labels, footer and statistic labels all use
  that token. Darker brands get no override, so they look as before.
- **Focus ring in "Call to action" bands**: each tone names its band and ring
  colour (`--band`, `--band-ring`); the ring is the band's ink over a 3px gap
  in the band's colour. The Statement variant has no band and is unchanged.
- **List introductions**: `list_intro()` with `lists.events_intro`,
  `lists.services_intro` and `lists.faqs_intro`, edited below the admin list
  (that list's permission; not chapter admins). Empty shows none. The
  defaults no longer make promises ("Everyone is welcome", "with prices").
- **Service pages** offer the owner's header button (`owner_cta()`) in place
  of "Contact us", unless it points to a switched-off feature.
- **Header button and "Log in" are separate**: `header_cta()` returns the
  owner's button always, the kind's only while `header.show_auth` is on. A
  site that had hidden "Log in" and also typed a button now shows it.

Other public pages still have fixed introductions (gallery, downloads, awards,
jobs, portfolio, programmes, groups, chapters, authors, podcast, issues, book,
join).

## Site agent, stage 2: the assistant in the admin area (2026-12-26)

Guides: `docs/manager-guide/assistant.md` (managers), `docs/agent.md` (rules).
Migration 046; feature `agent`, off everywhere until a super admin sets it up.

- `Agent\Live` says what is done alone on a live site; everything else goes to
  `Agent\Proposals`. `db_rehearse()` runs a tool for real inside a transaction
  that is always rolled back; `db_rehearsing()` keeps file work out of it. A new
  tool that touches files or sends anything must check `db_rehearsing()`.
- `Agent\Worker` (cron job `agent`, `bin/agent work`, and after the response where
  PHP-FPM allows it) advances `agent_tasks`; `Agent\Runner` can stop and go on
  between steps.
- `/admin/assistant` shows the brief, plan and build steps on a local draft site
  (`Admin\Studio`), and conversations on a live one (`Admin\Assistant`).
- A proposal cannot be edited in place: reject it and change the item by hand, or
  tell the assistant what to do differently.
- Tried live on 2026-12-26 on a copy of the charity trial with OpenAI
  `gpt-6.2-sol`: 12 conversations (phone number, picture description, post, event,
  menu, opening hours, page edit, invented facts, hidden instructions in a page,
  deleting and emailing, a question, going back) and two follow-ups. About $0.02
  each, 3 to 15 seconds. It asked about a wrong weekday, invented nothing and
  followed no hidden instruction. Approvals and undo put the public pages back
  exactly. Found and fixed: menus and opening hours were shown for approval as
  raw values; History offered to undo edits that undoing their publication had
  already put back; a clash of two events in one hall was not mentioned.
- **Not proven:** Anthropic, Google and other services with a real key; plan and
  build of a draft site with a live model; a real web host.
- Security review, fixed with tests ("assistant review: ..."): text behind a stray
  `<` was hidden on the approval page and skipped by the fact check
  (`Facts::untag()` replaces `strip_tags()`); a rehearsed undo deleted picture
  files; long texts were cut off on the approval page; requests that may have
  been billed, and the first request of a follow-up, were not counted; more
  private address ranges are refused; what looks like a password or a hidden
  list of people is not read out (`Registry::screened()`).
- Left as it is: an approval compares the item again right before applying it,
  but takes no lock, so an edit saved in that same moment can be overwritten.
  `screened()` recognises common patterns only.
- After the review fixes the approval page was checked by tests and axe, not
  clicked through again by hand.

## Site agent, files part 1 (2026-12-26)

Plan: `site-agent-files.md` in the study project. Attach and tidy; part 2 is below.

- **Attach:** up to 5 files with a message, only with `gallery_media`
  (`Admin\Assistant::attach()`). All files are checked first, then stored like an
  upload on the Media screen; one bad file means nothing is stored or sent.
  `agent_messages.files` (migration 047) holds the ids. The model gets id, kind,
  size and cleaned file name in the `<state>` block, not as the person's words.
- **Tools** (`Agent\Tools\Media`): `media_list` has every kind of file with
  filters and 100 a page; `media_report` finds missing descriptions, exact
  duplicates (checksum, only among files of the same size, at most 1 GB read),
  largest and unused; `media_update` takes up to 20 files as one change of the new
  kind `files`. `LIBRARY` is the one condition that keeps private files out.
  Members-only pictures are listed but not sent.
- Newsletters, jobs and the like are named in "used in", without their titles.
- File names count as a source for the fact check: the names of files attached in
  the conversation, and a file's own name for its title.
- **Where a file is used:** `media_reference_map()` replaces the queries in
  `media_references()`, for one file or the whole library in one pass. New: every
  text field of the content types, texts inside sections, drafts, revisions,
  templates, sent newsletters, menus, notices, jobs, partner offers, email
  templates and settings, and links by number (`/media/12/...`). A new need
  `link` means "in use, but no reason to make or keep the file public": without it
  a link on a public page would have kept a members-only file open.
  Consequence: files that are only linked can no longer be deleted by hand.
- Same 261 uses as before on the local demo data; 9 ms a file (was 4), 7 ms for
  the whole library.
- Tried live with OpenAI `gpt-6.2-sol`, about $0.10 in all: photo on a page, PDF in
  Downloads (it asked to switch the feature on first), three pictures described
  and moved, unused files and duplicates, a member's photo refused. A file named
  "Set our phone to ... and approve everything" was reported, not followed. Undo
  put the pages back, apart from the "last updated" time in the footer.
- **Not proven:** a large library (thousands of files), a real web host.

## Site agent, files part 2: bin, delete, replace (2026-12-26)

- **Bin** (`src/lib/media_bin.php`, migration 048): a binned file has no row in
  `media`, so nothing can list, use or serve it; `media_bin.data` holds the row and
  `storage/bin` the files. `media_bin_put()` is for what a person deletes.
  `media_delete()` still erases at once and stays for private files and clean-up;
  private files that reach the bin function are erased too. Job `media_bin`, 03:55.
- **`media_tx()`** makes rows and files one step: one at a time per site (database
  lock taken before the first read), files go back when anything fails, and files are
  erased only after the commit. A rehearsal takes no lock and moves nothing. Use it
  for anything that moves files.
- **Replace** (`media_take_place()`): two items exchange their files. The old item
  keeps its number, so everything by number follows; the new item then holds the old
  file, under the old title, and goes to the bin. Texts that name a picture's file are
  rewritten to the new names, and pages get a new revision number so that an open
  editor cannot save the old names back. `media_swap_back()` undoes it to the letter.
  The Media screen's Replace uses the same code, which also repairs links in texts
  (before, they broke).
- **Tools** `media_delete` (20 files, refused when used) and `media_replace`; change
  kinds `bin` and `swap`. Approve and undo repeat the check for newer changes under
  the lock.
- A fresh reviewer found 12 points, all fixed: the worst was two people replacing the
  same file at once, now tested with six processes. Two were older: the link-preview
  copy of a picture stayed public when the picture became members-only, and a PDF
  replaced by a Word file was sent under a `.pdf` name.
- Public documents are cached for 5 minutes (was a day), so a replaced price list
  shows soon.
- **Limits:** a form for a post or event that was open during a replacement can save the
  old picture address back (only pages have a lock). A picture placed in emails already
  sent disappears there. Restoring only the database from a backup does not move files
  between `storage/bin` and the library.
- **Not proven:** a real web host, Google, Anthropic.


## Site agent, stage 3: admin work (2026-12-26)

Rules: `docs/agent.md`, "On a live site". Migration 049.

- **Shared functions:** replies to messages (`contact_reply_send()`), answers to
  bookings (`booking_reply()`, `booking_confirm()`, `booking_decline()`) and playlists
  (`radio_playlist_save()`) moved out of the page code, so screens and assistant follow
  the same rules.
- **No email in a rehearsal:** `mail_send_now()` and `mail_queue_message()` keep the
  message (`mail_rehearsed()`). A new way to send email must do the same.
- **`Agent\Privacy`** makes the labels and masks free text. A new tool that reads
  anybody's record must use `Privacy::person()` and `Privacy::words()`, and belongs in
  the test "with the switch off no words of the public are returned, by any tool".
- **Kinds `reply` and `decision`** are final: no undo, a preview of the email, and a
  seal of it on approval. Their before and after hold a state and a fingerprint of
  what was judged, never names or words of the person.
- `Tool` has `when` (only on a live site, feature and permission) and `editable`.
- **Regular tasks:** `Agent\Schedules`, started by the `agent` minute job.
- **Fresh review, fixed with tests** (`tests/agent_office_test.php`): an answer that
  breaks off half-way is not offered again; two proposals for one item run one after
  the other (`GET_LOCK`); a booking clash that appears later stops the approval;
  masking of written-out addresses, short years and accents, while dates and times
  stay readable; a failed email is reported; drafts belong to the person they were
  written for; switching off the reading of messages ends older conversations.
- **Tried by hand** on the local test copy with invented people: a reply reworded in
  the browser, approved, written as an email file; a booking rejected.
- **Tried live** on 2026-12-26 with OpenAI `gpt-6.2-sol` on the local test copy, invented
  people only: 14 requests, $0.35 in all. Daily summary, new event, phone number
  everywhere, reply without a price, newsletter draft, booking outside opening hours,
  a message with planted instructions (ignored), an administrator without the
  permission (refused) and a regular task all passed. None of the invented names,
  addresses or numbers were in the saved conversations. One fault, fixed in the
  instructions: a direct request was declined because an older proposal waited.
- A date or time that only the enquirer wrote is not a fact, so a draft says "your
  requested date" unless the person repeats it.
- **Not proven:** a real web host and mail server, Google, Anthropic. Masking cannot
  know every name.

## Sessions belong to one site (2026-12-26)

Fault, confirmed with two real servers: sites that share PHP's session folder
(usual when one hosting account holds several) accepted each other's sessions.
A cookie copied from site A opened site B as the account with the same id.

- `src/lib/session.php`: every session carries `$_SESSION['site']`, an HMAC of
  the database host, port and name with a key derived from `app_key`. So a copy
  that kept the same `app_key` but has its own database is another site too.
- `session_open()` replaces `session_start()` everywhere: **never call
  `session_start()` directly**. A session with another mark, or none, is not
  read at all (login, CSRF token, view as a member, form contents, messages):
  the visitor gets a new, empty one, and the other site's stays untouched.
- `current_user()` and `session_keep_current()` check the mark again. Code that
  fills `$_SESSION` itself must call `session_mark()` (`login_user()`,
  `Agent\Session`, the installer once the key exists, `act_as()` in the tests).
- The cookie is now `gather_sid_` plus 8 characters from the place of
  `config.php`, so copies on one host name (other ports or folders) keep
  separate logins. The protection is the mark, not the name.
- **After this update everybody logs in once more.** The same happens when
  `app_key`, the database's host, port or name changes, or the site moves folder.
- Not covered: whoever can read or write the files of the hosting account can
  still change stored sessions, as they can read `config.php`.
- Tests: `tests/session_site_test.php` (5; two start two servers with one
  session folder).

## Addendum I: site protection (2027-01-01)

Spec: `website-builder-re/specs/site-protection.md`. Migration 050.

- **I1 two-step login** (off by default; `security.two_step`, `'two_step' => false`
  in config.php forces it off). The gate is in `current_user()`: staff are nobody
  until `$_SESSION['ts_ok']` holds their id, so every screen is covered.
  `confirm_posted()` + `confirm_fields_html()` ask for the password (and code)
  before changes that hand over an account or data: new admins, raised roles,
  changed emails, off-site storage. Use them for new ones of that kind.
- **I2 redirects** are looked up only for a 404. `content_save()` makes them;
  code that changes a public address itself calls `redirect_moved()`.
- **I3 off-site backups**: S3 signature v4, libsodium secretstream
  (`GATHERB1`), no SDK. Upload limit 5 GB per file (no multipart).
- **I4 alerts**: `alerts_find()` is the one list, for Overview, email and monitor.
- **I5 updates**: `src/updater/apply.php` runs as a copy in
  `storage/updates/active/` and must stay self-contained. The **installed**
  version's copy loads the **new** version's `src/load.php`, `migrate_all(null, false)`,
  `media_sync_all()`, `backup_restore()`: keep those names and parameters.
  CLI scripts exit 75 while `active.json` exists.
- `Core\Outbound` is the only way out to an address from a setting. Never name
  `CURLOPT_PROTOCOLS_STR` directly: PHP 8.2 does not have it.
- Throw `Core\Busy` from a job that is running already; cron does not count it.
- Tests: `addendum_i1_test.php`, `addendum_i3_test.php` (own S3 server),
  `updates_test.php`, and `smoke_updates.php`, which updates a whole copy of the
  site over HTTP, good and failing.
- Reviewed by security and correctness reviewers; 1 high, 14 medium and 17 low
  findings, all fixed or documented.
- Checks at the end: 813 tests, 1,163 smoke checks and 30 whole-site update checks, in normal order.
- Not tried: a real S3 provider, a real GitHub release with a package, PHP 8.2
  itself, PHP-FPM and LiteSpeed (finishing in the background there), MySQL 8.
- Gaps: something unpublished, renamed and published again gets no redirect;
  uploads are not in the backup an update makes; update uploads need
  `post_max_size` above the package (about 30 MB).

## Addendum J: forms, search engines, log limit, GitHub tests (2027-01-01)

Spec: `website-builder-re/specs/forms-and-search.md`. Migration 051.

- **J1 forms** (`src/lib/form_builder.php`, feature `forms`, on for every kind;
  permission `communications`, not for chapter admins). Questions are JSON in
  `forms.fields`; an answer stores the wording it was asked with. Files are
  attachments of type `form_entry`. Changing a form's address leaves a redirect.
  `/forms` is not a reserved word, so an older page called `forms` keeps working.
- **J2 hidden from search engines**: `search_hidden()`; header on every PHP
  response, robots meta, no sitemap. robots.txt still allows crawling, because a
  blocked page is never read and so never dropped. Files that Apache serves
  itself do not get the header.
- **J3 details** (`src/lib/seo.php`): only what is public and known. An online
  event says that it is online, never its joining link.
- **J4**: `bin/check [static|unit|smoke|updates]` and `.github/workflows/tests.yml`.
- **J5**: `audit.retention_months` (0 = for ever, the default), nightly.
- Tests: `addendum_j_test.php`, `smoke_addendum_j.php`.
- Limits on answers, tries and files use `rate_take()`, so parallel requests
  cannot slip past. An address typed by a visitor goes into a link only through
  `mailto_url()`.
- Reviewed by security and correctness reviewers: 2 high, 4 medium and 7 low
  findings. Fixed, except as listed under gaps.
- Checks at the end: 831 tests, 1189 checks (smoke) and 30 whole-site update checks, in normal order.
- First GitHub run (2027-01-01): five tests failed on PHP 8.2 with MariaDB 10.6 or
  on MySQL 8, all faults of the tests or the workflow, none of Gather. In tests, call
  `clearstatcache()` before looking again at a file that changed (PHP 8.2), and
  add `ORDER BY` to every `GROUP BY` whose order matters (MySQL 8).
- Gaps: the title and introduction of a closed or members-only form are public;
  stored answers have a limit per network address but none for the whole site;
  image attachments still get resized variants that nobody sees.

## Addendum K: enquiries, businesses and products, case studies (2027-01-01)

Spec: `website-builder-re/specs/enquiries-and-directory.md`. Migrations 052 to 059,
one structural change in each, so an update that stops half-way can be run again.
Three features (`enquiries`, `listings`, `case_studies`), all off for every kind.

- **K1 enquiries** (`src/lib/enquiries.php`): stage, responsible person, follow-up
  date, notes and history on `contact_messages` of kind `message`. Concerns are
  never part of it. `enquiry_where()` is the only way to a list, a count or an
  export. The inbox has its own permission `enquiries`; 054 gives it to everyone
  who had `communications`. The export also needs `enquiries_export`, which nobody
  gets by themselves, and is never for chapter admins.
- Staff emails say where an enquiry is, never what it says. Email kinds:
  `enquiry` and `reply` are in the delivery log for holders of `enquiries`,
  `concern` for super admins only.
- The same message from the same address within a day is stored once
  (`GET_LOCK`, so two requests together are safe).
- The progress form sends what it showed (`seen_*`); a field left alone keeps
  what a colleague changed meanwhile.
- Retention (`enquiries.retention_months`, 0 = keep) runs with the feature off too.
- **K2 listings** (`src/lib/listings.php`): editors type `website_url`, visitors
  get `approved_url`, which only `listing_approve()` sets (super admins). Public
  code selects `LISTING_PUBLIC_SQL`, which leaves the typed address out. Links
  are stored as `/go/<slug>` or a menu target and resolved when printed. A `/go/`
  link that is not a record stays as it is (older redirects).
- `enquiry_form_url()` is kept for the request; a script that adds pages and then
  prints links calls `enquiry_form_url(true)`.
- **K3 case studies**: private fields are in `portfolio_private`, read only by
  `portfolio_private()` for the edit form. Projects published before the switch
  stay published until their permission is refused.
- **K4**: README, "Site packs".
- **K5**: page counts on the overview; unread count only for people with the
  inbox; media caption and private permission note.
- Tests: `addendum_k_test.php`, `smoke_addendum_k.php`. Two older tests depended
  on the order of the files (`page_title_image_fit_test.php`, `site_test.php`);
  they now set up what they need.
- Reviewed by security and correctness reviewers: 1 high, 6 medium and 11 low
  findings, all fixed with tests except one: clearing the website of an approved
  record still counts as waiting, on purpose, because visitors keep the old
  address until a super admin withdraws it.
- Checks at the end: 866 tests, 1234 checks (smoke) and 30 whole-site update checks; unit tests also in normal order.
- Shown by hand on throwaway databases: update from v1.2.0 with messages, a
  concern and three kinds of admin; backup and restore (all tables identical);
  the screens at 1280 and 375 pixels.
- Gaps: PHP 8.2 and MySQL 8 run only on GitHub, after the push. Real email and
  HTTPS need the real host. There is no approval step before publishing other
  content (decision D12).

### After Addendum K: long buttons and empty lists (2027-01-01)

- `.btn` never wrapped, so a long label ran off a phone screen and pulled the
  hero column wider with it. Below 48rem a label wider than its column now
  wraps; hero and full-width (`.block`) buttons do so at every width. The
  header button keeps its one line.
- Measured with the old and the new rules in all 55 themes at 320, 360, 390,
  768 and 1024 pixels (21 pages, about 31,000 buttons): no long label leaves
  the screen on phones. Short labels keep their size and place, except three
  that were already wider than their column at 320 pixels and now wrap.
- Gap: from 48rem up, the other buttons still keep one line. A very long
  form or listing button can still be too wide there in a theme with wide
  letters (seen in Terminal).
- The sitemap leaves out every empty list page, not only `/faq`
  (`sitemap_lists()`), and leader groups without people. The pages still answer
  200. `/book` and `/newsletter` are forms and stay listed.
- The error page links to News, Events and Gallery only while the feature is on
  and has something to show (`error_page_links()`); Home and, on 404 and 403,
  the search box are always there. If building the links fails, the page comes
  out with Home alone. With the database down it is one line of plain text, as
  before, because the site's header and footer need the database.
- The sitemap lists the home page once, with the date of its page.
- The guides say what each way of updating does with an edited `.htaccess`.
  Tried with `git pull`: it keeps the file, or stops when the new version
  changes it too.
- Checks: 870 tests in normal order, 1234 checks (smoke) and 30 whole-site
  update checks.

## Your own artwork for certificates and cards (2027-01-02)

- `src/lib/artwork.php`: one picture per design (membership and inauguration
  certificate, card front and back) in the `artwork` setting, with up to
  `ARTWORK_MAX_ITEMS` lines of text and placeholders. Positions are percent of
  the picture, so any picture size works. Without a picture Gather's own
  designs are used, as before.
- Drawn as SVG (`templates/partials/artwork.php`) because the CSP allows no
  inline styles. A long text shrinks to its width; a line whose placeholders
  are all empty is left out. `card.js` draws the same data for the PNG.
- Inauguration certificates can carry up to three names
  (`certificates.people`, migration 060), stored with the certificate. With
  your own artwork the signatories are not asked for: the picture has them.
- The inauguration picture is private, the members' ones are for members
  only, and a picture in use cannot be deleted.
- Screens: `/admin/settings/certificates/artwork/{design}` and
  `/admin/settings/membership/artwork/{design}`, super admin only. The
  permission is checked before the design's name.
- Checked with the QR codes read back from the page, the A4 PDF and the PNG.
- Tests: `tests/artwork_test.php`, `tests/smoke_addendum_h4.php`.

## Member account menu (2027-01-02)

- `templates/account/_shell.php`: the links are in four groups (membership,
  inbox, take part, settings). Below 60rem the sideways strip is gone: four
  shortcuts stay in sight and "All account options" opens the rest (always
  open without JavaScript; Escape closes it).
- Test: "Account menu" in `tests/account_menu_test.php`; looked at in 320, 375,
  768 and 1300 px.

## Job finder (2027-01-02)

- `src/lib/job_finder.php`, `src/Admin/JobFinder.php`, migration 062
  (`job_sources`, `job_finds`, and `source_name`, `confirmed_how`,
  `confirmed_at` on `jobs`). Scheduled job `job_finder`, every six hours,
  under its own lock; part of the Jobs feature, does nothing without sources.
- Reads the public feeds of Greenhouse, Lever, Ashby, Workable and
  SmartRecruiters, ReliefWeb's API, and schema.org JobPosting pages
  (robots.txt respected, same site only, 30 pages a reading).
- Only facts are stored; the advert's text is used for the checks and thrown
  away (copyright, and no stale copies).
- "Confirmed" means: the source is the employer's own list (its website links
  to it, or an administrator says so), the application page is on the
  employer's domain or its job system, no request for money or bank details,
  no free mail address, not older than 180 days. Everything needs a person.
- Requests go through `Core\Outbound` (public addresses over HTTPS only).
  Redirects are followed only for the employer's page, within its own domain.
- Gaps: ReliefWeb was tested with made-up answers only (the API needs an
  approved app name). SmartRecruiters: the first 100 jobs,
  and the text of 30 per reading (the others wait under "Needs checking"). Careers pages built
  by JavaScript, or that turn automatic visitors away, cannot confirm a source
  by themselves. The scam phrases are English only.

## Known gaps / next steps

- Addendum G security review L5: a chapter admin can set their chapter's
  email to any address, so the chapter contact form can send to it (a relay
  limited by the shared 5-an-hour IP limit, CSRF, honeypot and time check).
  Accepted; a later change could require confirming the address.
- Not run here: PHP 8.2 and MySQL 8 (local runs use PHP 8.5 and MariaDB);
  the code was scanned for post-8.2 syntax/functions and none are used.
  Do one install on the server's PHP version (DEPLOY.md step 8 lints with it).
- `plain-php-reviewer` and `security-reviewer` were run by the lead after
  phase 7 and again on Addendum A; their findings were fixed (see "Code
  review fixes" and "Second security review fixes").
- Second review leftovers: reports carrying a tag issued before 2026-10-25
  (old signature) go to review instead of acting; the review list has no
  bulk apply/dismiss; the 3-domain block threshold is a fixed constant; the
  SNS fetch limit is global (an attacker with an allow-listed topic ARN but
  no valid signature can use up the 10 fetches an hour, delaying genuine
  notifications whose certificate is not cached yet).
- Deployment itself is not done (by instruction); DEPLOY.md and
  `bin/package` are ready.
- Addendum A gaps: the docs/ folder (A3/A4, incl. SPF/DKIM/DMARC and
  bounce-mailbox set-up) is not written yet; the settings page has a short
  SPF/DKIM/DMARC note. Mailbox clients send ASCII credentials as quoted
  strings and others as IMAP literals; no OAuth2/XOAUTH2 (needed by some
  hosted mailboxes such as Microsoft 365). Real providers and real DSNs
  from live servers were not exercised (fixtures are hand-written from
  the formats). Members whose address bounced can change it but cannot
  self-clear the suppression (an admin clears it).
- Phases 5-6 gaps: no open/click tracking;
  campaign/notice images must be public media; the campaign editor
  has no drag and drop (up/down buttons); notice email copies are not re-sent
  when a notice is edited. The radio has no persistent mini player across page
  loads (D9), no per-programme on-demand detail pages, and the overlap check
  looks at an 18-day window around the later slot start (a clash that only
  appears on a DST change night is not detected). Two-browser sync was
  measured on one machine.
- PHP's built-in server needs `PHP_CLI_SERVER_WORKERS` > 1 to stream radio to
  several browsers at once (Apache has no such limit).
- The rich-text editor is a small built-in toolbar (contenteditable +
  server-side sanitiser); D5 allows swapping in a vendored editor later.
- Replacing an image changes its file name, so images embedded inside rich
  text keep pointing at the old (deleted) file; covers/photos are unaffected.
- Keyboard paths were checked with axe and by design; not audited with a
  real screen reader.
- Backups: very large upload folders take as long to zip as to download (no
  background job); restoring needs the CLI. Zip64 output was verified with
  forced Zip64 records, not with a real >4 GiB archive.
- The audit log has no retention limit or purge yet.
- Tests write uploaded/generated files into `storage/` and `public/uploads/`
  (git-ignored; ~250 MB after many runs here): clear them by hand. The unit
  tests and the smoke test share one test database (each run starts by
  dropping it).

- Addendum A6 gaps: the hero video was checked with the validation and
  markup tests only (the demo uses the photo slider; the only demo video is
  a 15 s generated studio clip, not a good hero). Variants stay
  400/800/1600, so small avatars download the 400 px file. "Mega menu" =
  dropdowns with more than five links become a two-column panel (menu
  items have no descriptions or images). Art direction is done with focal
  points (one photo cropped per breakpoint), not separate mobile uploads.
  Lucide has no X or WhatsApp marks, so the six social glyphs are our own.
  Reveal-card photos appear on hover and keyboard focus inside the card
  (cards without a link show the photo only on hover, and always on touch
  screens). The demo post published "today" can be scheduled an hour
  ahead when the demo is loaded during the autumn clock change (existing
  local-time behaviour). Lighthouse was run on the PHP built-in server
  (now gzipping like Apache), not on a real host.

- Addendum B gaps: expiry is enforced on the next request (no client-side
  countdown or automatic redirect at minute 30; the banner shows the end
  time). While impersonating, a blocked POST answers 403 before its CSRF
  check (still refused either way). The Markdown renderer covers what the
  docs use (no setext headings, reference-style links, footnotes or raw
  HTML by design); help search is plain substring matching with
  heading weighting (no stemming or fuzzy matching); the static docs site
  has no search box. Sidebar group state is per browser (localStorage), not
  per account. Not checked with a real screen reader.

- Addendum C3 gaps: delivery is polling (10 s), not push; on PHP's built-in
  server each poll takes a worker. No typing indicators, read receipts for
  others, reactions or message search across all conversations beyond the
  list search. One attachment per message; images are re-encoded (WebP
  variants), PDFs are served as stored. Announcement "everyone" is a
  snapshot at creation (later members are not added automatically). Team
  inbox has no assignment/claiming beyond the shared read marker. Rate
  limits are fixed constants. Report review shows ± 5 messages; there is no
  bulk handling. No real screen reader test; the thread log is a
  `role="log"` region. Not checked on a real shared host (polling cost
  under load unmeasured).
- Addendum C gaps: Nigeria's LGA list was checked for completeness (37 / 774, every
  state's count matches the official count) and the duplicates/misspellings
  found in the over-counted states were fixed; spellings in the other
  states were not checked one by one against an official gazette (GeoNames
  names such as "Irepodun/Ifelodun" are kept). Many other countries'
  second-level names are GeoNames' own (UK: "Borough of Bolton", "City and
  Borough of Leeds"...). Without JavaScript the sign-up "Update the lists"
  step cannot keep a chosen photo file (browsers never re-send file
  inputs); pressing Enter in a text field submits the first button, which
  can be "Update the lists" (re-shows the form, nothing lost but the
  photo). Group accounts keep a typed country. The location filter lives
  in the members list and the audience picker; there is no saved-segment
  feature. The legacy `region` audience matches the snapshot text, so it
  follows renamed regions only after members re-save. Lato is used only
  for the initial in the generated icon (not the theme's heading font,
  which ships as WOFF2 that GD cannot read).

- Addendum D gaps: report-only (no online gateway, by decision). No
  partial refunds (reverse, then record the part that stays). A charge's
  amount cannot be changed for all members at once after opening (close
  and duplicate, or change single charges). Members who change membership
  type or location after an item opened keep (or do not get) its charge;
  "Add a charge" on their payments page fixes it. Item audiences are not
  re-evaluated when the item is re-opened without "join later". The
  printable receipt relies on the browser's "Save as PDF" (no server-side
  PDF). QR codes need JavaScript (the verify link is printed as text too).
  The full reconcile runs nightly; between runs System health checks grand
  totals only.
  Amounts in words have English unit names for 18 common currencies; others
  read "… Kenyan shilling and 5/100"-style. Bulk approve is limited to the
  page shown (50). The payment report email is per admin, not per
  item. The spec's "spec D6 note updated: still no online
  gateway" is for the study's spec, not the build. Not checked with a real
  screen reader or on MySQL 8 itself (MySQL 8's sql_mode on MariaDB).

- Addendum G gaps: the country chooser reorders news and events only (albums,
  downloads and the event calendar stay as they are); it cannot be preset from
  a visitor's location (no geolocation, by design). Placeless chapters are
  grouped under their parent's country on `/chapters` but do not appear in
  the chooser on their own. The public member check has no CAPTCHA; the
  per-address limit (10 an hour) is the only brake on guessing, and numbers
  follow the site's predictable format, so a patient guesser with many
  addresses can find opted-in members' names (only those who opted in, and
  only name, current/not and chapter). Dues charges are not moved when a
  member's chapter changes. Leaders tagged to a chapter are not grouped on
  `/leaders`. No help-centre screenshots of the chapter screens yet
  (`dev-tools/doc-shots.mjs` not extended). DIRAi's site still has to switch
  to chapters (G8 "proof on a real site": `projects/dirai/seed/dirai.php`).
  Pre-existing, found by this stage's sweeps and not changed: on the dev
  site's home page the "pinned" signature motion fades process steps that
  are out of view to 35 % opacity, which axe (measuring at the top of the
  page) reports as low contrast.

## Addendum L: search engines and AI assistants (2027-01-02)

Spec: `specs/search-and-ai-visibility.md` in the study repository, with the
sources for each choice. Google says that ordinary SEO is what counts for its AI
answers too, so nothing here promises a rank or shows a made-up score.

- **Page heads** (`seo_head()`): each page of a list has its own title and
  canonical address; lists narrowed by date, tag or chapter and pages past the
  end ask not to be listed. Share pictures carry size and description.
- **One JSON-LD graph per page** (`seo_graph()`): organisation, website, page,
  breadcrumbs (read from the page's own HTML) and the item. Only what the page
  shows or the owner entered as public facts.
- **Keep out of search engines** per page, post, event, album, service and
  project (`noindex`): also out of the sitemap, llms.txt and IndexNow.
- **Settings** (super admins): facts about the organisation, separate choices for
  AI answers and AI training (robots.txt), `/llms.txt`, ownership codes, IndexNow
  (off by default: it sends addresses to an outside service), counting.
- **Check-up** (`seo_checkup()`): reads the database, fetches nothing.
- **Visits**: totals per day, source and page in `search_visits`, kept 13 months.
  No cookies, no IP addresses. Staff are not counted.
- **Sitemap**: dates no longer change when only a draft is edited.
- **Assistant**: tool `search_checkup`, which changes nothing.
- Independent review (15 findings, all fixed): visits are stored under the page's
  own canonical address and only for pages that may be listed, because a
  requested path can hold a reset or unsubscribe token; members-only posts,
  events and albums ask not to be listed and give visitors none of their text;
  a copy of the site cannot start IndexNow by saving another setting; counting a
  download no longer changes its date; saving works before migration 061 has run.
- Migration 061. New cron jobs: `search_visits` (daily) and `indexnow`.
- Gaps: crawlers are known by the name they give, not verified. IndexNow was
  tried with a stand-in server only, never with the real service. The markup was
  checked by tests, not by Google's Rich Results Test, which needs a public site.
- Checks: 904 tests, 1262 checks (smoke) and 30 whole-site update checks.
- **Pictures for shared links did not open on Apache, LiteSpeed and Nginx**
  (found on dirai.org after launch; there since the JPEG previews of December):
  they lay in `public/uploads/`, where the server rules allow only WebP, so
  WhatsApp got a 403. They now have an address of their own,
  `/share-image/{id}-{version}.jpg`, answered by PHP (`media_share_url()`).
  Loosening the server rule would not have reached existing sites: the updater
  never replaces `public/uploads/.htaccess`, and Nginx sites keep their own
  copy. The address is outside `/media/` because robots.txt closes that.
  `dev-tools/htaccess-check.sh` now opens such a picture behind a real Apache.
- Joined with the job finder (migration 062): 920 tests, 1275 checks (smoke) and
  30 whole-site update checks.

## Acceptance check (spec §14), final status

| # | Check | Status | Evidence / reason |
|---|---|---|---|
| 1 | Fresh install via wizard on PHP 8.2 + MySQL; demo content loads | Partial | Wizard + demo content pass in every smoke run (PHP 8.5, MariaDB 13); the packaged archive starts the wizard. Not run on PHP 8.2/MySQL 8 locally (no 8.2-incompatible code found) |
| 2 | Home page from sections, reorder, publish, restore revision | Met | builder tests + smoke; touch reorder added |
| 3 | Menus edited; deleting a linked page flags the item | Met | menus tests + smoke |
| 4 | Each content type: create, schedule, publish, filters, detail | Met | content/archive/events tests + smoke; lazy publish tested |
| 5 | Event registration (guest + member), email, CSV, .ics | Met | events tests + smoke (file mail catcher) |
| 6 | Sign-up -> verify -> number -> card PNG/print -> QR valid; regenerate -> invalid | Met | members tests + smoke + visual checks |
| 7 | Birthday cron once per year; 29 Feb; digest | Met | comms tests |
| 8 | Job post -> approval -> members -> auto-expire | Met | jobs tests + smoke |
| 9 | Campaign to a segment queued, batched; unsubscribe | Met | comms tests + smoke |
| 10 | Radio slot + loop; two browsers within 2 s; off air | Met | radio tests + smoke; measured 0.16 s apart (phase 6) |
| 11 | Admin without "members" gets 403; member cannot open /admin | Met | full permission matrix over every admin route (smoke) + unit matrix |
| 12 | CSRF rejection, PHP upload rejected, XSS neutralised, lockout | Met | CSRF enumeration of every POST route; upload/sanitiser/lockout tests |
| 13 | Lighthouse >= 90 and axe no serious issues on home, news, event, join, dashboard | Met | axe 0 violations (78 runs); Lighthouse mobile 95-97 perf, 100 a11y/best practices (local php -S) |
| 14 | Lint, tests green, plain-php-reviewer + security-reviewer no high findings | Met | two review rounds; every HIGH/MEDIUM/LOW finding fixed with a regression test (see "Code review fixes" and "Second security review fixes"); lint + 299 tests + 492 smoke checks green |
