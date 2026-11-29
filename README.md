# WellDone Group Inc. — Corporate Website & CMS

Laravel 12 · PHP 8.3 · MySQL 8.4 · Bootstrap 5 · Laragon

An enterprise corporate website and content management system for WellDone
Group Inc., covering five business divisions: ICT Services, Logistics &
Procurement Services, Mining Services, Medical Supply Services, and Trading &
Investment. Company content comes from the October 2026 Company Profile.

| Document | For |
|---|---|
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Putting the site live: server setup, `.env`, mail, queue worker, cron, staff accounts, launch checklist |
| [docs/LAUNCH-AUDIT.md](docs/LAUNCH-AUDIT.md) | What was checked before launch, what was fixed, and what is still open |
| This README | Local development and how the system works |

---

## First run

```bash
composer install && npm install && npm run build && php artisan storage:link && php artisan migrate --seed
```

`storage:link` is not optional. Uploaded media — avatars, team photos,
project galleries, the logo — is written to `storage/app/public` and served
from `public/storage`. Without the symlink every uploaded image returns 404
while the files sit safely on disk, which looks exactly like a broken upload.
Run it again after any fresh clone or deploy.

The database (`welldone`) is already created, migrated and seeded on this
machine. To rebuild it from scratch:

```bash
php artisan migrate:fresh --seed
```

### Serving the site

`APP_URL` is set to `http://127.0.0.1:8000` to match `php artisan serve`. If
you switch to Laragon's virtual host at `http://welldone.test`, change
`APP_URL` to match.

It has to match the address you actually browse, because `APP_URL` is what
builds the links inside emails — verification, password reset — and any
absolute URL generated outside a web request, such as from a queued job. A
mismatch produces verification links that lead nowhere.

Uploaded media is *not* affected: the `public` disk URL is deliberately
root-relative (`/storage`), so images resolve against whatever host served
the page and keep working across localhost, the vhost and production.

### Staff accounts

The seeder (`database/seeders/UserSeeder.php`) creates one account for each of
the six leaders in the Company Profile:

| Leader | Email | Role | Lands on |
|---|---|---|---|
| Gbogbah Matthew Tarr — Founder & CEO | gbogbah@welldonegroupinc.com | CEO | `/staff` |
| Garjay Jestin Tarr — Co-Founder & Managing Director | garjay@welldonegroupinc.com | Managing Director | `/staff` |
| Shadrach Jimice Jr. — Director of ICT Services | shadrach@welldonegroupinc.com | Super Administrator | `/staff` |
| Philip Saywray Gongar — Strategy & Business Development | philip@welldonegroupinc.com | Director of Strategy, Business Development, Innovation & Research | `/staff` |
| Stephen V. Kollie — Logistics, Procurement & Trading | stephen@welldonegroupinc.com | Division Manager | `/staff/division/procurement-logistics` |
| William Lee Davis — Medical Supplies & Healthcare | william@welldonegroupinc.com | Division Manager | `/staff/division/medical-equipment` |

**Locally** (`APP_ENV=local`) they all use the development password
**`WellDone@2026`** and no emails are sent.

**On a live server** none of that applies: each account gets a private
password, must choose a new one at first sign-in, and is emailed a "Choose
your password" link as it is created. See
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md#staff-accounts).

The addresses are each person's company mailbox, created in cPanel on the
`welldonegroupinc.com` domain. Earlier versions seeded 14
placeholder accounts (`superadmin@welldonegroup.com` and so on); the seeder now
removes those wherever they exist.

### Creating a division account

**Admin → Users → New account.** Set the **Division** field and give the user a
role that is not group-level (Sales Officer suits most division staff). On
save the system sends two emails — a welcome message with a link to set their
own password, and an email verification link. No password is ever emailed.

The new user then signs in at the same `/login` as everyone else and is taken
straight to their division's dashboard.

### Brand assets — action required

Save the official logo to `public/images/brand/logo.png` (and optionally
`logo-mark.png` for the favicon and `logo-light.png` for dark backgrounds).
See `public/images/brand/README.md`.

Until that file exists, every surface falls back to a built-in "WD" mark
rather than a broken image. Once it is there, the logo appears automatically
in the site header and footer, the admin sidebar, the sign-in screen, email
templates, the browser tab, and as a watermark on page banners.

---

## Sign-in and dashboards

There is **one** sign-in form for the whole organisation, at `/login`.
Where a user goes next is decided by `App\Support\Navigation`:

- **Group-level roles** (Super Administrator, Administrator, ICT, Content,
  Marketing, HR) → `/staff`, the group dashboard.
- **Division-scoped staff** (a user with a division assigned and no group
  role) → `/staff/division/{slug}`, their own division's dashboard.
- **Clients** → the public website.

A division dashboard shows that division's requests and orders, pipeline
breakdown, most-requested services, active projects, recruitment activity and
team size. Group staff get a division switcher.

### What a division head can and cannot see

Division staff are confined to their own division across **every** module.
The restriction is applied to the database query, not just hidden in the
navigation, so it holds even against a guessed or hand-typed URL:

| Module | Scoped by |
|---|---|
| Division dashboard | their own division only |
| Quote requests | `division_id` on the request |
| Contact enquiries | `division_id` chosen by the sender on the contact form |
| Job applications | the division of the vacancy applied for |

Anything belonging to another division — or a general enquiry with no
division set — returns **403**. Group-level roles see everything.

Division heads can reply to their own division's enquiries from inside the
panel; the reply is emailed to the sender and kept on the record.

### Registered visitors

Members of the public register at `/register`, which creates a **Client**
account. Client accounts carry no admin permissions whatsoever, so they can
never reach the control panel.

Visitors can browse everything freely without an account at all. An account is
needed to submit a quotation request, a job application or a contact enquiry,
so every lead is traceable to a confirmed address and the sender can follow it
at `/account`.

### Confirming an address happens before sign-in

An address nobody has confirmed cannot become a signed-in session. Registering
does not sign the new account in, and correct credentials for an unconfirmed
account do not either — both land on the same screen at `/verify-email/code`,
with the code field ready and a fresh code already sent.

Two ways through it, and the visitor picks:

| | What it does |
|---|---|
| **The six-digit code** | Typed on the confirmation screen. Confirms the address *and* signs them in — they proved control of the inbox a moment ago, so making them retype the password they just typed serves nobody. Expires after ten minutes; five wrong attempts locks that code. |
| **The link in the same email** | Confirms the address and returns them to the sign-in form. It does **not** sign anyone in: a link can be forwarded and sits in an inbox indefinitely, so it proves an address is reachable, not that whoever opened it owns the account. |

Neither path requires an existing session. That is the point — Laravel's stock
verification route sits behind `auth`, which assumes the link is opened in the
same signed-in browser that asked for it. Mail gets read on a phone, the link
opens in a browser with no session, and the visitor is bounced to a sign-in
form they cannot get past until they verify. Verifying before sign-in closes
that loop.

The account waiting to confirm is held in the session
(`App\Support\PendingVerification`), never in the URL, so the address being
confirmed cannot be guessed or swapped from outside that browser. It grants
nothing: a pending account reaches the confirmation screen and nothing else.

"Continue with Google" accounts are confirmed on creation — Google has already
proved ownership of the address — so they sign in directly. Staff logins
created by HR go through the same confirmation as everyone else, then straight
on to the forced password change.

The account area shows their quotation requests (with status and any quoted
amount), their job applications and status, their enquiries with our replies,
and their own details — which pre-fill the forms.

## Document reviews and staff messages

**Document reviews.** Every division dashboard has a *Documents for review*
panel. A division head (or officer) gives the document a title, a type and a
note, attaches the file (PDF, Word, Excel or image, up to 20 MB) and sends it.
The CEO and Managing Director are emailed and see it under *Awaiting your
review* on their dashboard and in **Reviews & Messages → Document Reviews**.
They open the document in the browser, then **approve**, **reject** or **ask
for changes** (a comment is required for the last two). The submitter is
emailed the decision, and the status shows on the division dashboard.

A division only ever sees its own submissions; reviewers see all of them.

**Staff messages.** The CEO and Managing Director (and administrators) have a
*Send a message or document* panel on their dashboard: choose a member of staff,
write a subject and message, optionally attach a document. The recipient gets
it in **Reviews & Messages → Inbox** (with an unread badge) and by email, and
can reply — with a document if needed. A message is visible only to its sender
and recipient.

Files for both are kept on the private disk (`storage/app/private`) and are
only served, after a permission check, through the staff panel. Emails link to
them; they never attach them.

| Permission | Who has it |
|---|---|
| `document_reviews.submit` | Division Manager, Division Officer |
| `document_reviews.review` | CEO, Managing Director (and Administrator / Super Administrator) |
| `staff_messages.send` | CEO, Managing Director (and Administrator / Super Administrator) |

Everyone with a staff account has an inbox and can reply to what they receive.

**Managing Director.** The MD is group-wide: the sidebar lists every
division's dashboard, and the MD is copied on each division's new quotation
requests, contact enquiries and job applications (alongside the sales, info and
HR inboxes), as well as being asked to review every submitted document.

**Sidebar.** Each section heading (Division Dashboards, Reviews & Messages,
Leads & Enquiries, …) is a dropdown. The section holding the current page opens
by itself; the others remember whether you left them open or closed. A closed
section with something waiting shows a red dot.

## Sign-in security

- **Two-step sign-in.** Staff must set up an authenticator app at their first
  sign-in (registered clients may, under *Two-step sign-in*). Enforced on every
  request by `EnsureTwoFactor`, so password, Google, reset-link and emailed-code
  sign-ins all end there. Eight one-use recovery codes. Five wrong codes end the
  attempt. An administrator resets it from **Administration → Users**; for a
  locked-out Super Administrator run `php artisan two-step:reset email`.
- **Idle sign-out.** After `SESSION_IDLE_MINUTES` (30) without activity,
  decided on the server (`SignOutWhenIdle`). Typing or clicking counts as
  working. There is no "remember me".
- **System administrators.** The ICT division's head and ICT Managers may create
  a Super Administrator under **System Control → System Administrators**. It asks
  for their password and emails the CEO, the Managing Director and every Super
  Administrator. They cannot edit or remove one.

## Documents

- **Document IDs.** Every uploaded document gets one (`WDG-2026-000001`) through
  the `HasDocumentId` trait, with a SHA-256 fingerprint, in the **Document
  Register**. Add the trait to any new model that stores a file. Run
  `php artisan documents:register` once for files uploaded before this existed.
- **Verification.** `/verify` checks a Document ID or its QR code. *Verified*
  means issued by the company or approved in a document review; anything else
  is *on file*. Private documents never show their title. A QR code can be
  copied, so the page can also compare the file itself (on the visitor's device).
- **Company documents.** Letters and notices on the letterhead, with watermark,
  Document ID and QR code, as Word files: written in the panel, or uploaded
  from the downloadable Word template. Draft → issue → print or email
  (addresses, or all confirmed subscribers). Built by
  `App\Support\Word\Letterhead`.

## Editing the website

- **Website Content → Website Text** changes headings, introductions, buttons
  and menus. Wording in templates is `site_text('page.key', 'Original')`; adding
  a call is all it takes for it to appear there.
- Everything else (slides, divisions, team, projects, news, logo, brochure…) has
  its own screen. A Division Manager edits their own division's page.

## Email

Three mailers are available. Switch with `MAIL_MAILER` in `.env` — nothing
else changes, because they all plug in behind Laravel's mailer:

| `MAIL_MAILER` | Behaviour |
|---|---|
| `emailjs` | Sends through EmailJS (see below) |
| `smtp` | Mailpit locally, or any real SMTP host |
| `log` | Writes messages to `storage/logs` instead of sending |

**Currently configured: Gmail SMTP, sending for real.** Mail goes out through
`smtp.gmail.com:587` authenticated as `sjimice6@gmail.com`.

Two Gmail constraints worth knowing:

- `MAIL_PASSWORD` must be a **Google App Password**, not the account
  password. Generate one at Google Account → Security → 2-Step Verification →
  App passwords.
- Gmail only lets you send **as the authenticated account** or a verified
  alias, so `MAIL_FROM_ADDRESS` is the Gmail address. Recipients see the
  Gmail address, not `@welldonegroup.com`. To send as the company domain you
  need Google Workspace (or any host) with a mailbox on that domain — then
  just change `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS`.
- Free Gmail allows roughly **500 messages a day**; Workspace allows 2,000.

To go back to capturing mail locally instead of sending it, point the SMTP
settings at Mailpit (`127.0.0.1:1025`, no auth) and read it at
<http://localhost:8025>. The commented block in `.env` has the exact values.

Check the configuration at any time with:

```bash
php artisan mail:test you@example.com
```

### Sender address

Two different addresses are in play, and they do different jobs:

- `MAIL_USERNAME` — **the transport.** `sjimice6@gmail.com` is the account that
  authenticates to Gmail and physically carries the mail. Recipients never
  need to see it.
- `MAIL_FROM_ADDRESS` — **the company address.** `welldonegroupinc@gmail.com`
  is what messages are sent from, and it is also the general contact address
  and the recipient for enquiry notifications.

`MAIL_FROM_NAME` is **WellDone Group Inc.**, so that is the sender name every
normal mail client displays.

**One step is required outside this repository.** Gmail only sends as an
address the sending account has verified. Until then it silently rewrites the
From back to `sjimice6@gmail.com` — the mail still arrives, it just shows the
wrong sender. To finish it, sign in as `sjimice6@gmail.com` → Settings →
Accounts and Import → *Send mail as* → add `welldonegroupinc@gmail.com` and
click the link in the verification email Google sends there. No code or config
changes; it starts working the moment the alias is verified.

The stronger long-term answer is a mailbox on the company domain (Google
Workspace, cPanel, any host), with `MAIL_USERNAME`, `MAIL_PASSWORD` and
`MAIL_FROM_ADDRESS` all on that domain. Deliverability improves when the
sending domain matches the brand.

### Email branding

Messages use a branded template rather than Laravel's default:

- royal-blue header carrying the WellDone logo, company name and slogan
- gold call-to-action buttons
- footer with the registered name, address, phone and website

The template lives in `resources/views/vendor/mail/html`, and the colours in
`html/themes/welldone.css` (selected by `MAIL_THEME`).

**The logo will not load while the site runs on `127.0.0.1`.** Mail clients
fetch images over the public internet and cannot reach your machine. It
appears correctly as soon as the site is on a public domain; until then the
company name and slogan carry the branding on their own.

## Sign in with Google

Visitors can register or sign in with a Google account. Accounts created this
way get the **Client** role, exactly like the registration form — social
sign-in never grants staff access. The email is treated as verified, because
Google has already confirmed it.

The button only appears once credentials are configured, so it never leads to
a dead end.

### Setting it up

1. **Google Cloud Console** → create or select a project.
2. **APIs & Services → OAuth consent screen** → configure it (External is
   fine) and add your email as a test user while in testing mode.
3. **APIs & Services → Credentials → Create credentials → OAuth client ID** →
   application type **Web application**.
4. Under *Authorised redirect URIs*, add this **exactly** — scheme, host, port
   and path all have to match or Google returns `redirect_uri_mismatch`:

   ```
   http://127.0.0.1:8000/auth/google/callback
   ```

   Add the production URL alongside it when you deploy.
5. Copy the client ID and secret into `.env`:

   ```
   GOOGLE_CLIENT_ID=xxxxxxxx.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=xxxxxxxxxxxx
   ```

### How accounts are matched

An existing account is matched on the provider's own user id first, then on
email address. Matching on email is safe here because Google has verified
ownership of it — so a visitor who registered with a password can later use
the Google button and reach the same account rather than a duplicate.

### EmailJS

Set `MAIL_MAILER=emailjs` and fill in the four values in `.env`:

```
MAIL_MAILER=emailjs

EMAILJS_SERVICE_ID=service_xxxxxxx
EMAILJS_TEMPLATE_ID=template_xxxxxxx
EMAILJS_PUBLIC_KEY=xxxxxxxxxxxxxxxx
EMAILJS_PRIVATE_KEY=xxxxxxxxxxxxxxxx
```

Then check it works:

```bash
php artisan mail:test you@example.com --mailer=emailjs
```

#### Required setup in the EmailJS dashboard

1. **Email Services** → connect the sending account → copy the **Service ID**.
2. **Account → API Keys** → copy the **Public Key** and the **Private Key**.
3. **Account → Security** → enable
   **"Allow EmailJS API for non-browser applications"**. Without this the REST
   endpoint refuses server-side calls and every message fails.
4. **Email Templates** → create a template → copy the **Template ID**.

The template must be built around the variables this application sends.
The critical one is `message_html`, which must use **triple** braces so the
HTML renders instead of being escaped:

| Variable | Contains |
|---|---|
| `{{to_email}}` | Recipient address — put this in the template's **To** field |
| `{{to_name}}` | Recipient name |
| `{{from_name}}` | Sender name |
| `{{reply_to}}` | Monitored inbox — put this in the template's **Reply To** field |
| `{{subject}}` | Subject line — put this in the template's **Subject** field |
| `{{{message_html}}}` | The full rendered email body |
| `{{message}}` | Plain-text fallback |

A minimal template body is just:

```
{{{message_html}}}
```

One template serves every message the site sends, because the whole body is
rendered by Laravel and passed through.

#### Worth knowing before you rely on it

- EmailJS's free tier allows **200 emails a month**. A busy careers or
  quotation period will exceed that; check your plan against expected volume.
- It sends **one recipient per API call**, so a message addressed to several
  people costs several sends against your quota.
- It is built for contact forms rather than bulk transactional mail. If you
  later outgrow it, switching to SMTP or a transactional provider is a
  one-line change to `MAIL_MAILER` — no application code is affected.
- The **private key is server-side only**. It lives in `.env`, is read in
  `config/services.php`, and never reaches the browser. Do not put it in any
  Blade template or JavaScript file.

### Using SMTP instead

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.yourprovider.com
MAIL_PORT=587
MAIL_USERNAME=no-reply@welldonegroup.com
MAIL_PASSWORD=your-smtp-password
MAIL_SCHEME=tls
MAIL_FROM_ADDRESS="no-reply@welldonegroup.com"
MAIL_FROM_NAME="WellDone Group Inc."
```

Most providers require `MAIL_FROM_ADDRESS` to match an address you own and
have verified, or mail will be rejected or land in spam. Set SPF and DKIM
records for the domain at the same time.

Outbound mail is sent from the no-reply address, but every client-facing
message carries a **Reply-To** pointing at a monitored inbox — sales for
quotations, HR for applications, and the department that answered for enquiry
replies. Those addresses are configured in
**Admin → Website Settings → Contact**, so replies always reach a real person.

Notifications are queued (`QUEUE_CONNECTION=database`), so run a worker:

```bash
php artisan queue:work
```

Mail sent automatically:

| Trigger | To | Notification |
|---|---|---|
| Staff account created | The new user | `StaffAccountCreated` — link to set their own password. **No password is ever emailed.** |
| Staff account created | The new user | Laravel email verification |
| Email address changed | The user | Re-verification |
| Quote request submitted | Requester | `QuoteRequestSubmitted` with reference number |
| Quote request submitted | Sales inbox | `QuoteRequestReceived` |
| Contact form submitted | Info inbox | `ContactMessageReceived` (reply-to is the enquirer) |
| Job application submitted | Candidate | `JobApplicationSubmitted` with reference |
| Job application submitted | HR inbox | `JobApplicationReceived` |
| Newsletter signup | Subscriber | `NewsletterConfirmation` (double opt-in) |
| Staff replies to an enquiry | Enquirer | `ContactMessageReply` |

Internal recipients are configured in **Admin → Website Settings → System**.

---

## Site assistant

A chat helper sits in the corner of every public page. It answers questions
about the company and walks visitors through the things they came to do —
request a quotation, apply for a job, reach the right department, find a
document.

**It works with no configuration and no API key.** Answers are retrieved from
the site's own content: divisions, services, projects, open vacancies,
downloads, FAQs, articles and the settings table, compiled into a knowledge
base (`App\Services\Assistant\KnowledgeBase`) and matched against the question
by a weighted term scorer (`Retriever`). Publish a service and the assistant
knows about it; take a vacancy down and it stops mentioning it. Nothing is
hand-maintained and nothing can go stale.

Because every answer is retrieved rather than recalled, the assistant cannot
invent a price, a deadline or a service that does not exist. When nothing
matches well enough it says so and hands the visitor the phone number.

### Turning on the conversational phrasing

Set `ANTHROPIC_API_KEY` in `.env` (Anthropic Console → API Keys). Claude then
phrases the answer and resolves follow-ups like *"and how long does that
take?"* against the conversation so far. The facts are identical either way —
the model only ever sees the entries the retriever selected, and is instructed
to answer from them alone. If the API is slow, down or unconfigured, the reply
falls back to the local phrasing; the widget never breaks because a third party
is having a bad day.

```
ANTHROPIC_API_KEY=sk-ant-...
ANTHROPIC_MODEL=claude-opus-5
ANTHROPIC_EFFORT=low     # low | medium | high | xhigh | max
```

`ANTHROPIC_EFFORT` trades answer depth against speed and cost. Visitors are
waiting on a chat bubble and the questions are shallow, so `low` is the right
default here.

### Operating it

- **Settings → Assistant** in the admin panel carries the on/off switch, the
  assistant's name, its opening message, and the starter questions offered as
  buttons.
- `ASSISTANT_ENABLED=false` removes the widget entirely, whatever the setting
  says.
- The knowledge base is cached for 15 minutes, so new content appears on its
  own. `php artisan assistant:refresh` rebuilds it immediately and reports how
  many entries it holds.
- Conversations live in the visitor's session and are never written to the
  database — they are thrown away when the tab closes.
- Rate limited to 10 questions a minute and 80 an hour per IP, which is what
  stops a script running up a bill on the account.

## What is built

### Public website — complete

Home (hero slider, counters, divisions, why-us, projects, testimonials,
partners, news, CTA, newsletter), About, Leadership, CSR, Certifications,
FAQs, Privacy, Terms, Divisions index + detail, Services index + detail,
Projects index (filterable) + detail, Gallery, News/blog index + detail with
moderated comments, Careers index + detail with résumé upload, Contact,
multi-step Request a Quote, Downloads, `sitemap.xml`, `robots.txt`, and the
site assistant on every page.

All 30 public routes return 200, and the contact and quote forms were verified
end to end.

### Admin panel — complete

165 routes across 26 modules, all verified.

**Dashboards** — group dashboard (traffic sparkline, lead tiles, recent
activity) and a per-division dashboard for each business division.

**Leads & enquiries** — Quote Requests (queue, detail, assignment, status
pipeline, attachment download), Contact Messages (with in-panel reply that
emails the enquirer), Job Applications (review workflow, résumé download),
Newsletter Subscribers (with CSV export of confirmed addresses only).

**Corporate structure** — Divisions, Services, Clients.

**Website content** — Hero Slides, Projects (with gallery management),
Galleries, News & Blog (rich text, tags, scheduling), Blog Categories,
Comment moderation, Testimonials, Partners, Downloads.

**Company profile** — Leadership & Team, Milestones, Certificates, CSR
Initiatives, FAQs.

**Recruitment** — Vacancies.

**Administration** — Users, Roles & Permissions (grouped matrix), Media
Library, SEO Metadata, Website Settings, Activity Log, My Profile.

Around twenty of these are thin subclasses of `Admin\BaseCrudController`,
which handles listing, search, filters, uploads, rich-text sanitising and
authorisation. They declare a column set and a field set, and
`admin/generic/{index,form}.blade.php` render both — so a new module is
roughly eighty lines and no markup. `Admin\DivisionController` is the worked
example; `Admin\ProjectController` shows how to extend the generic form with
bespoke sections.

---

## Architecture notes

- **Divisions are data, not code.** Adding a fifth subsidiary is a CMS task:
  navigation, the mega menu, quote form, filters and dashboards all follow.
- **Authorisation** is spatie/laravel-permission plus policies. A super
  administrator is granted everything via a `Gate::before` hook, so new
  permissions reach it without a re-seed. Deactivated accounts are denied in
  the same hook — not in `Gate::after`, which cannot overturn a granted result.
- **Private uploads** (résumés, quote attachments) live on the `local` disk,
  outside the web root, and are streamed through authorised controller actions.
  Public media goes to the `public` disk and is resized on upload.
- **Rich text** is sanitised with HTMLPurifier on save, even though only
  trusted staff reach those forms.
- **Settings** are one cached map per request; writes flush it automatically.
- **Caching**: homepage blocks, navigation and route-level SEO are cached for
  hours, and invalidated centrally in `AppServiceProvider` when content changes.
- `Model::preventLazyLoading()` is on outside production, so an N+1 fails loudly
  in development rather than shipping.
- **The assistant retrieves, it does not recall.** The knowledge base is built
  from published records, the language model is optional and only ever phrases
  what the retriever already selected. That is what keeps an answer about a
  tender deadline honest, and it is why the widget still works with no API key.

## Security

CSRF on every form; HTMLPurifier on rich text and `strip_tags` on public
submissions; per-endpoint rate limiting (`RouteServiceProvider`); honeypot
fields on all public forms; MIME-sniffed upload validation with regenerated
filenames; encrypted 60-minute sessions; hashed visitor IPs in analytics;
audit logging via spatie/laravel-activitylog; security headers middleware.

No Content-Security-Policy is set — the site embeds Google Maps and admins can
paste analytics snippets, so a CSP needs authoring against the final
deployment. That is a deliberate gap, marked in
`app/Http/Middleware/SetSecurityHeaders.php`.

## Before going live

1. Save the real logo to `public/images/brand/`.
2. Change every seeded password; delete unused accounts.
3. Set `APP_ENV=production`, `APP_DEBUG=false`, and a fresh `APP_KEY`.
4. Point `MAIL_*` at real SMTP; run a queue worker under a process supervisor.
5. Have the Privacy Policy and Terms of Use reviewed — they ship as templates.
6. Replace the seeded demo projects, articles and testimonials with real ones.
7. `php artisan config:cache route:cache view:cache` and `npm run build`.
