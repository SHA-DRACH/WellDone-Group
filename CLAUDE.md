# WellDone Group website — project notes

Context for Claude Code (and people) picking this project up on any machine.
Read with `README.md` (how the system works) and `docs/DEPLOYMENT.md` (how it is
hosted). This repository is **public**: never put passwords, server addresses,
account usernames or `.env` values in it.

## What this is

Corporate website + staff panel for **WellDone Group Inc.**, a diversified
Liberian company (founded 2025). Laravel 12 · PHP 8.3 · MySQL (InnoDB) ·
Bootstrap 5 · Vite. Content comes from the October 2026 Company Profile.

- **Public site**: home, About (history, philosophy, 19 business activities,
  vision, mission, core values), Leadership, five divisions and their services,
  projects, news, careers, request-a-quote, contact, downloads.
- **Five divisions** (slugs kept from an earlier version, so they don't match
  the names): ICT Services `ict-services`, Logistics & Procurement
  `procurement-logistics`, Mining Services `mining-quarry`, Medical Supply
  `medical-equipment`, Trading & Investment `trading-investment`.
- **Staff panel** at `/staff` (`/admin` redirects there). Group dashboard,
  per-division dashboards, leads, content, company profile, HR, finance,
  administration. Sidebar sections are collapsible dropdowns
  (`initSidebarSections` in `resources/js/modules/admin.js`).
- **Document reviews**: a division submits a document from its dashboard; the
  CEO / Managing Director view it in the browser and approve, reject or ask for
  changes (`DocumentReviewController`, `admin.reviews.*`).
- **Staff messages**: CEO / MD send a message with optional document to a named
  staff member; everyone has an Inbox and can reply (`StaffMessageController`,
  `admin.inbox.*`).
- **Sign-in security**: mandatory two-step sign-in for staff (`HasTwoFactor`,
  `EnsureTwoFactor`), 30-minute idle sign-out (`SignOutWhenIdle`), ICT-created
  Super Administrators (`SystemAdministratorController`). Tests turn mandatory
  two-step off through `STAFF_TWO_FACTOR=false` in `phpunit.xml`.
- **Documents**: `HasDocumentId` + `RegisteredDocument` (Document IDs, QR,
  `/verify`), `CompanyDocument` + `App\Support\Word\Letterhead` (Word files).
- **Website text**: `site_text('page.key', 'Original')`, edited in the panel.
- Files for both live on the private disk and are served only after a policy
  check; emails link to them, never attach them.

## People and roles

Six leader accounts are created by `database/seeders/UserSeeder.php`, each on a
`firstname@welldonegroupinc.com` cPanel mailbox:

| Leader | Role | Division |
|---|---|---|
| Gbogbah Matthew Tarr | CEO | group-wide |
| Garjay Jestin Tarr | Managing Director | group-wide (copied on every division's new quotes, enquiries, applications) |
| Shadrach Jimice Jr. | Super Administrator | ICT Services (still group-wide) |
| Philip Saywray Gongar | Director of Strategy, Business Development, Innovation & Research | group-wide |
| Stephen V. Kollie | Division Manager | Logistics & Procurement only |
| William Lee Davis | Division Manager | Medical Supply only |

- Roles and permissions: `app/Support/Roles.php` (permission matrix) and
  `app/Support/Permissions.php`. A **System Administrator** role exists (all
  content + system settings) but no account holds it yet.
- **Division confinement**: `app/Support/DivisionScope.php`. A Division Manager
  sees only their own division everywhere — records, filters, pickers
  (`Division::visibleTo($user)`), dashboards. Group-wide roles are listed in
  `DivisionScope::UNCONFINED_ROLES` and `Navigation::GROUP_ROLES`; add any new
  executive role to both.
- Company email: `info@welldonegroupinc.com` is the main address (contact,
  sales, careers and alert recipients by default). The site sends from
  `no-reply@welldonegroupinc.com`.

## Seeder behaviour (important)

- `APP_ENV=local`: leaders get the development password from `UserSeeder`, no
  emails. Any other environment: each gets `SEED_STAFF_PASSWORD` or a random
  password, must change it at first sign-in, and is emailed a "Choose your
  password" link. Passwords are set only when an account is first created.
- `SettingsSeeder` only adds missing settings; it never overwrites values
  changed in Website Settings.
- `php artisan staff:invite [email…]` re-sends the set-password email.

## Hosting (live)

- **Namecheap Stellar Plus**, shared cPanel. The project lives in a `welldone`
  folder in the account's home directory; `public_html` is a symlink to its
  `public/`. Details and commands: `docs/DEPLOYMENT.md`.
- No Node.js on the server: build assets locally (`npm run build`), zip
  `public/build`, upload and extract into `public/`.
- Composer is installed in the account's `~/bin/composer`; run it with
  `php -d memory_limit=-1 ~/bin/composer …`.
- Cron (every minute): `schedule:run` and
  `queue:work --stop-when-empty --max-time=55`, using the PHP 8.3 binary at
  `/opt/alt/php83/usr/bin/php`. Almost all email is queued, so no cron means no
  email.
- MySQL there defaults to MyISAM; `config/database.php` forces InnoDB
  (`DB_ENGINE`).
- SSH: connect to the **account's own server IP** shown in cPanel → Manage
  Shell, port 21098. The shared hostname resolved to a different machine.
- Updating the live site: `git pull`, composer install, upload `public/build`,
  `php artisan migrate --force`, then
  `php artisan optimize:clear && php artisan config:cache && php artisan
  route:cache && php artisan view:cache`. Never `migrate:fresh`
  on live, and do not re-run `RolePermissionSeeder` there: it resets roles edited
  in the panel. Add new permissions with a migration instead.

## Local development (Windows / Laragon)

- On the original PC a separate MySQL 8.0 service held port 3306, so
  Laragon's MySQL ran on **3307** (`DB_PORT=3307` in that `.env`). On a new
  machine use whatever port its MySQL listens on.
- First run: `composer install`, `npm install && npm run build`,
  `cp .env.example .env`, `php artisan key:generate`,
  `php artisan migrate --seed`, `php artisan storage:link`.
- Tests: `php artisan test` (SQLite in memory; 133 tests).

## Open items

- Demo content not from the profile still needs replacing or hiding: clients,
  projects, testimonials, news, vacancies, certificates, CSR, FAQs
  (see `docs/LAUNCH-AUDIT.md`).
- Partners have no logos; Mamadou Camara's company name is unknown.
- Mining Services and Trading & Investment have no division manager.
- Brochure outside spread: the mission text is cut off, text overlaps a shape,
  and it shows the Gmail address. Replace the PDF in Website Settings → Company.
- Map coordinates still point to Sinkor, not Thinkers Village, Paynesville.
- Confirm with Namecheap whether the free SSL renews after year one
  (fallback: Cloudflare free plan).
