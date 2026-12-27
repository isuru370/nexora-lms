# NexoraLMS

Multi-tenant LMS for Sri Lankan tutors and institutes. Every teacher or institute gets their own site (`kasun.nexoralms.lk`, `savidya.nexoralms.lk`) with classes, YouTube lessons, Zoom live classes and monthly fee collection.

Laravel 13 · PHP 8.3+ · MySQL 8 · Blade + Tailwind CSS v4 + Alpine.js

## Sites

| Who | URL (local) |
|---|---|
| Central site | `http://app.nexoralms.localhost` |
| Super Admin | `http://app.nexoralms.localhost/admin` |
| Teacher site (students) | `http://kasun.nexoralms.localhost` |
| Teacher panel | `http://kasun.nexoralms.localhost/manage` |

The base domain comes from `APP_BASE_DOMAIN` in `.env`. Nothing else hard-codes a domain.

## Local setup (WAMP)

1. PHP 8.3+, Composer, Node 20+.
2. Apache virtual host for `nexoralms.localhost` with `ServerAlias *.nexoralms.localhost`, `DocumentRoot` = `public/`.
3. Create a MySQL database `nexora_lms` (`utf8mb4_unicode_ci`).
4. Then:

```bash
composer install
copy .env.example .env        # cp on Linux/macOS
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

Demo logins after `--seed` (password is `password` for all):

| Where | Login |
|---|---|
| `app.nexoralms.localhost/admin` | `admin@nexoralms.test` |
| `kasun.nexoralms.localhost/manage` | `kasun@nexoralms.test` or `077 000 0001` |
| `nimal.nexoralms.localhost/manage` | `nimal@nexoralms.test` or `077 000 0002` |
| `kasun.nexoralms.localhost/login` | `071 000 0001` (or its email once verified) |
| `apex.nexoralms.localhost/manage` (institute admin) | `apex@nexoralms.test` or `077 000 0010` |
| `apex.nexoralms.localhost/manage` (institute teachers) | `ruwan@nexoralms.test` / `dilini@nexoralms.test` |
| `apex.nexoralms.localhost/manage` (assistant) | `kamal@nexoralms.test` |
| `apex.nexoralms.localhost/login` (students) | `071 000 0001`, `071 000 0002` (brother and sister, same password: pick a name), `071 000 0003` |

Create a real Super Admin with `php artisan nexora:create-super-admin`.

New teachers created by the Super Admin get an email with their site link and a "Set your password" link (valid 48 hours, single use). With `MAIL_MAILER=log` the email is written to `storage/logs/laravel.log`.

## Deploy and production check

```bash
php artisan nexora:deploy     # every deploy (Coolify post-deployment command)
php artisan nexora:doctor     # check readiness any time; --production to use production rules locally
```

`nexora:deploy` puts the site in maintenance mode (production only), runs migrations, seeds platform data (`PlatformSeeder`, safe to run every time), creates the storage link, builds caches, restarts queue workers, brings the site back and runs `nexora:doctor`. It exits non-zero if anything fails, so a broken deploy is marked as failed.

The first time on a new server, also run `php artisan nexora:create-super-admin`.

## Tests

```bash
php artisan test
vendor/bin/pint --test
```

Tests run on SQLite in memory. Tenant isolation, access rules and payment idempotency must always have tests.

## Tenancy in one paragraph

`ResolveTenant` finds the teacher from the subdomain and stores it in `CurrentTeacher`. Tenant models use the `BelongsToTeacher` trait: their queries are limited to the current teacher and fail closed (`TenantNotResolved`) when there is none. Users are looked up through `TenantUserProvider`, so a session from one teacher's site can never log in on another. Cross-tenant code must say so explicitly with `Teacher::withoutTenancy(fn () => ...)`.

## Teacher sites and institute sites

A site (`teachers` table, `kind` column) is either:

- **teacher**: one teacher (the owner, role `teacher`) and optional assistants;
- **institute**: an institute admin (the owner, role `teacher`, shown as "Institute admin") and many teachers (role `instructor`), plus assistants.

The owner adds teachers and assistants at **Teachers & staff** (`/manage/staff`). Each gets an email (and a link the owner can send on WhatsApp) to accept and set a password; nothing happens until they open it. If the same email or mobile already teaches on NexoraLMS, an empty subject line, bio and photo are copied from there; nothing else from that site is shared, and another institute's name is never shown.

An institute teacher sees and manages only the classes given to them (`offerings.instructor_id`); another teacher's class answers 404. What each teacher or assistant may do is set per person (`users.permissions`: `lessons`, `payments`). The `nexora_*` columns are for the Nexora connector and stay empty until then.

## Student registration and login

1. The student fills in name, **mobile** (required), **email** (optional), school, grade and password.
2. A 6-digit code goes to the mobile, and one to the email if given. The account is made only when the code(s) are right (`phone_verified_at`, `email_verified_at`).
3. Login: mobile number **or verified email**, and password.

Brothers and sisters may register with the same mobile (or email). Each has their own password, so the password says who logs in; if two of them use the same password, they pick their name. "Forgot password?" sends a code to the mobile or verified email, then asks whose password when the number is shared.

Codes: only a hash is stored; they work for 5 minutes and once; 5 wrong tries end a code; one code a minute and 10 a day per mobile / email, 20 an hour per IP (`config/nexora.php`, `otp`).

**SMS:** `SMS_DRIVER=log` (the default) writes each SMS, code included, to `storage/logs/laravel.log`. A real SMS provider is added later as another `App\Services\Sms\SmsSender`. Emails go through Laravel mail (`MAIL_MAILER=log` locally).

## Student profile

- **My profile** (student menu → avatar): photo, date of birth, NIC (old 9+V/X or new 12 digits), WhatsApp, address, district (25), school, grade, parent / guardian name, relation and phone. NIC and address are stored **encrypted**. The name is changed by the institute only. The student home page shows **Complete your profile · n%** until it is full.
- **Changing the login mobile / email:** the current password, then a code to the **new** number / email (`OtpService`, purposes `change-phone` / `change-email`, the usual limits). It changes only after the code; the old number is told by SMS. The email can be removed if the mobile was checked. The value being changed waits in the session only.
- **Staff** (owner, or assistants with `students`): see everything and edit the whole profile on the Students page, including the login mobile / email when the student cannot get a code (logged as `student.phone_changed` / `student.email_changed` with `by: staff`). **Institute teachers** see only the name, code, photo, school and grade.

## Students page (staff)

`/manage/students`, for the owner and staff with the `students` permission. An institute teacher sees only students of their own classes and never their mobile numbers or emails (`User::seesStudentContacts()`).

- List with search (name, student ID; mobile for owner / assistants), filter by class and "paid this month or not".
- A student's page: details, each class with its last 6 months (paid / free / temporary access / grace / not paid, from `AccessService`), and actions per class: **free month**, **temporary access until a date** (up to 2 months ahead), **block**, add to / remove from a class. Every action goes to the audit log.
- Owner and assistants edit name, school and grade (not the mobile: it was checked with a code). The owner can deactivate a student and make a one-time **password link** (24 hours) to send on WhatsApp.

Old one-time codes are deleted every night (`model:prune`, 03:10): the server needs `php artisan schedule:work` (or a cron running `schedule:run`).

## Banner, class pictures, other fees

- **Banner:** Settings → *Students' dashboard banner* (cut to 1600 × 500) with an optional link; shown at the top of every student's home page. Institute sites also show **Our teachers** there (teachers with a published class); a teacher opens *My classes* filtered to that teacher.
- **Class picture:** on the class form (cut to 1280 × 720), shown on class cards.
- **Other fees:** on the class form (owner and assistants only) a class can have more fees besides its own, e.g. *Sibling discount 2,000*, *Free card 0*. A student starts on the class fee; on the Students page the owner or an assistant gives them another (`enrolments.offering_fee_id`). A fee of 0 is a **free card**: every month is open without paying. Removing a fee puts its students back on the class fee. The student sees *Your fee* on the class page.

## Teacher pages (institutes)

- Every institute teacher has a public page, **`/teachers/<name>`** (`users.profile_slug`, made from the name, unique per site). Anyone can open it, logged in or not. It shows a full-width **banner** (1600 × 500), photo, name, subjects, **qualifications**, **About** (up to 1500 characters), YouTube / Facebook buttons, the next 3 live days, the teacher's **published classes**, and **Free videos** (published lessons set to *Free for everyone* in those classes). It shows no phone or email.
- The page is filled by the admin (**Teachers & staff → Teacher page**, with **Show on the site** on / off) or by the teacher (**My profile**: photo, subjects, short and long description, banner, links; not the name, the login or the switch).
- Links to it: **Our teachers** on the site and on the student home page, and the teacher's name on a class page. A hidden or inactive teacher has no page and is not in Our teachers.

## Students' home page banners (slider)

- **Settings → Banner & colour → Add a banner** (owner): up to **5** pictures (cut to 1600 × 500), `banners` table. When a student taps one: **Nothing**, **A class** (its page, if published), **A page** (All classes, My classes, Live classes, WhatsApp us), or **Any link** (new tab). An optional **button** on the picture (e.g. *Join now*). Optional **From / To** dates (Sri Lanka date), **On / Off**, ↑ ↓ order.
- The student home page shows them as a slider: every 5 s (not with *reduce motion*, paused on hover / focus), dots, arrows, swipe. One banner: no slider.
- Migration `000011` moves the old single banner (`teachers.banner_path` / `banner_link`) to the first slide and drops those columns.

## Theme colours and white-label

- **Settings → Banner & colour** (owner): two colours. **Main colour** (`brand_color`) is used for buttons, links and highlights. **Menu colour** (`sidebar_color`) is used for the side menu, the login panel and the site's hero. There are 8 ready-made themes, a custom picker and a preview. Both colours must be dark enough for white text (contrast ≥ 3 and ≥ 7). `App\Support\Theme` mixes every shade and writes them as `--color-accent-*` / `--color-ink-*` on `:root` of every site page (site, login, student, panel).
- **No platform name on a site:** page titles, favicon (the site's logo or photo, else its initials), login and home footers (`© year <site>`), panel texts, and staff emails (subject, sender name, header, footer, sign-off) all use the site's name. `ResolveTenant` sets `app.name` / `mail.from.name` to it. "Powered by NexoraLMS" is hidden unless the Super Admin turns it on for that site (**Admin → Teachers → Powered by**, `features.powered_by`). NexoraLMS shows only on the central site and the Super Admin panel.

## Live classes (Zoom)

A class is **Live on Zoom** or **Videos only** (`offerings.delivery`), chosen when it is made. Every teacher can do this for their own classes (the `lessons` permission).

1. **Make the class with its schedule**: a live class's form has *Live schedule* (from / to, days, start / end time, up to **5 years**, e.g. every Friday 8.00 – 12.00 from 2026-12-26 to 2029-07-31) → one class day per date (`live_sessions`, times stored in UTC). It can be left for later. Zoom meetings are made only for the next 14 days (see below).
2. **The class page** has two tabs: **Schedule** (default) and **Extra videos** (videos that are not from a class day: a paper discussion, a free sample). A videos-only class has no Schedule tab. Each day: **▶ Start** (opens Zoom as the host, from 60 minutes before), **Edit**, **Cancel**, **Add video**. **Add a day**, **New schedule**.
3. **Edit all days** (a schedule) changes only days from now on; days that are over keep their attendance and video. Days changed one by one are kept unless *Also change the days I changed one by one* is on. **Remove days still to come** ends a schedule.
4. Students see the coming days (Live tab, dashboard). **Join Zoom** opens 15 minutes before the start, only for students whose month is open (paid, free month, free card, temporary access, grace). The Zoom link is never in a page: `/live/{id}/join` checks access, notes attendance (`live_attendances`), then redirects. Not paid: *Pay to join*.
5. Status (worked out): **Scheduled** → **Live now** once a student joins → **Completed** when the time is over (or Zoom ends it) and someone joined; **Cancelled** if nobody joined or staff cancelled it (with a reason students see); **Video added** when a cancelled day (or one nobody joined) still got a video.
6. **Add video** (only once the day is over, or it was cancelled): an unlisted YouTube link and the students who may watch it (ticked by default: those whose month is open; *Paid for …*, *Select all*, *Clear*). It becomes a lesson of that month with visibility **Chosen students** (`lesson_students`); link and list can be changed later.
7. Panel → **Live classes**: **Today** (my classes, with Start and status), **Coming up**, **Recordings to add**.

**▶ Start** asks Zoom for the meeting's host link at that moment (`GET /meetings/{id}`, scope `meeting:read:meeting:admin`), because Zoom's host links expire. Without Zoom keys, or a pasted link, it opens the join link (sign in to Zoom as the host there).

Zoom links and passcodes are stored encrypted.

### Zoom API (meetings made automatically)

- **Settings → Zoom** (owner): Account ID, Client ID, Client Secret of the site's Zoom **Server-to-Server OAuth** app, and the **Secret Token** for event notifications. Stored encrypted, never shown again; *Test connection* checks them. Scopes the app needs: `meeting:write:meeting:admin`, `meeting:update:meeting:admin`, `meeting:delete:meeting:admin`, `meeting:read:meeting:admin`, `meeting:read:list_past_participants:admin`, `user:read:user:admin`.
- With keys, a class day with no link of its own gets a Zoom meeting **14 days before** (`zoom:prepare`, hourly; also right after a schedule is made or changed) or at once with **Create Zoom now**. Host: the class's teacher's **Zoom email** (Teachers & staff), else the owner's, else the Zoom account owner. Settings: passcode, join before host off, mute on entry, no waiting room, no recording.
- A meeting NexoraLMS made follows its day: new time → updated; cancelled, removed or replaced by a pasted link → deleted. A pasted link is never touched. A Zoom error never stops the day from being saved: the day shows the error and **Try again**.
- **Event notifications:** in the Zoom app, Features → Event Subscriptions, URL `https://<site>/zoom/webhook`, event *Meeting → End Meeting*. Requests are checked with the Secret Token (HMAC, max 5 minutes old). *meeting.ended* marks the day ended (Completed, or Cancelled if nobody joined). Needs a public URL, so only on the server.
- **Institutes: three ways** (Settings → Zoom, `teachers.zoom_mode`; a teacher-only site always uses its own keys):
  1. **One Zoom account for everyone** (`shared`): every meeting on the institute's account, host = account owner. Teachers host with **▶ Start** without the Zoom password. One Zoom user runs one meeting at a time.
  2. **One account, a Zoom user for each teacher** (`users`, default): host = the teacher's **Zoom email** (Teachers & staff), else the owner's, else the account owner. Classes at the same time work (a licence each).
  3. **Each teacher's own Zoom account** (`own`): the teacher adds their own keys under **My Zoom** (`users.zoom_*`, encrypted). Their meetings are made on their account; without keys, the institute's account (host = owner), or pasted links. Their app's Secret Token is accepted by the webhook only for their own meetings.
  Each meeting remembers whose keys made it (`live_sessions.zoom_user_id`, null = the site's), so it is changed and deleted on that account even after the way changes. **Your teachers and Zoom** on the settings page shows where each teacher's meetings go.
- **On your own computer:** with `APP_ENV=local`, a site without keys uses `ZOOM_ACCOUNT_ID`, `ZOOM_CLIENT_ID`, `ZOOM_CLIENT_SECRET` (and `ZOOM_WEBHOOK_SECRET`) from `.env`. Never on the server. Never commit real keys.
- A free (Basic) Zoom account limits meetings to 40 minutes; real classes need a paid Zoom user (way 1 or 3), or one per teacher teaching at the same time (way 2).

## Nexora connection (institutes with physical classes)

- Physical classes keep running on **Nexora** unchanged; the LMS runs the online side. Online income stays in the LMS (My earnings / Money report) and is **not** added to Nexora salaries.
- **In Nexora:** turn on the feature (`php artisan nexora:feature lms on`) and set `NEXORA_LMS_KEY` (a long random secret) and `NEXORA_LMS_URL`. Nexora then answers `GET /api/lms/teachers` (read only, header `X-Lms-Key`; otherwise 404) and shows admins an *Online classes (LMS)* link.
- **Here, Settings → Teachers → Nexora connection** (institute owner): the Nexora link and the same key (kept encrypted; never shown again), **Test**, **Disconnect**.
- **Teachers & staff → Import from Nexora:** Nexora's teachers with what will happen — *new* (added as a teacher with a login link; an email must be typed if Nexora has none), *will link* (already a teacher here with that mobile / email), *online* (brought in before), or *blocked* (the mobile / email is someone else's here, or no valid mobile). Tick and **Bring online**. Nothing is added twice (`users.nexora_teacher_id`).
- What comes over: name, mobile, email, subjects (subject line), qualifications, experience (About), active. **Never** NIC, birthday, address or bank details.
- **Update from Nexora:** name, subjects, qualifications, experience and active again (not the login mobile / email). A teacher inactive in Nexora gets an *Inactive in Nexora* badge here; the owner decides whether to deactivate them.

## Staff dashboard

- **Hello** with today's date and the plan status (trial days left / paid until; owner).
- **To do** cards that open the right page: slips to check, students who have not paid this month (a waiting slip is not counted), admission fees not paid (when on), live-class recordings to add. Nothing to do: a green "all done".
- **This month:** active students (+ new), collected (vs last month), **class fees paid %** (students who paid / should pay), institute income and profit.
- **Today's live classes** with *Start* (or the next one), **last 6 months** bars, **classes** (students, paid % this month, collected), **latest receipts**, **newest students**, **quick actions**.
- Each part only for those allowed: money with `payments` / `reports`; an institute teacher sees their own classes, no money (paid % only with *see payments*), never phone numbers.

## Expenses, the teacher / institute split and the money report

- **Who:** the owner and assistants with the **`reports`** permission (Teachers & staff). Institute teachers never see these pages (except *My earnings*, below).
- **Shares on a class** (institute classes with a teacher; admin / assistants only): **Teacher share %** and **Institute share %**, typing one fills the other; they must add up to **100%** (checked on the server). No teacher: all to the institute.
- **Split per payment** (`income_splits`): when a receipt is made, each line is split with the class's % **of that moment** (a later change does not touch past money). Class fees and class extras are split; admission and other income go to the institute. Voiding a receipt voids its splits. Receipts made before were split once with each class's % (migration `000022`).
- **Expenses** (`expenses`, kinds in Settings → Payments): date, kind, amount, cash / bank, class, note, private bill. **A month's expenses together cannot be more than that month's institute income** — the form shows what is left. Voided, never deleted.
- **Money report** (`manage/reports?month=`): collected − teachers' income = institute income; − expenses = **profit**. Income by kind; **Teachers** (collected, their income, **Mark paid** per teacher and month — `teacher_payouts`, undo allowed); **By class** (fees, extras, teacher part with %, institute part); last 12 months; Excel and PDF.
- **My earnings** (`manage/earnings`, Settings → Teachers → *Teachers see their earnings*): a teacher's own part per class and month and whether it was paid. Nothing about students, other teachers or the institute's income.
- Dates such as "today" use Sri Lanka time (the server runs in UTC).

## Fee reminders

- **From a class** (Class → Students, owner / assistants with `payments`): students who have not paid the month are ticked (not those already reminded today); **Send reminder** → edit the message → in the app (bell) and / or SMS. `{name}`, `{class}`, `{month}`, `{amount}`, `{link}` (the pay page) are filled per student. Paid, free, slip-waiting and reminded-today students are skipped. Each row shows *Reminded 10 Feb*.
- **By themselves** (Settings → Payments → Fee reminders): on / off, day of the month (1–28), also by SMS. `payments:remind-due` runs at 09:00 Sri Lanka time; on the day it reminds every unpaid student in every published monthly class (not anyone reminded in the last 3 days). Locked sites send nothing.
- The default message is in the same settings. In the app a reminder is an announcement of kind `reminder` to that one student (with a *Pay now* button, shown 14 days), not listed in the staff Announcements. Each send is kept in `fee_reminders` (no phone numbers).
- SMS go out only when an SMS provider is set; with the `log` driver they are only written to the log (the page says so).

## Receipts, admission, class extras, other income

- **Receipts** (`receipts`): every approved payment gets the next number **REC-00001, REC-00002…** per site — class fees, admission, class extras and other income share one numbering. Numbers are never reused. Older `R-000001` numbers were renumbered (migration `000019`, in date order).
- **Void, never delete:** on a payment's page, with a reason. The receipt stays (marked VOID, not in totals) and its months, admission and extras become not paid again.
- **Lines** (`payment_lines.kind`): `class_fee` (a class's months), `admission`, `item` (a class extra), `income`.
- **Admission fee** (Settings → Payments, on / off + amount + note): students who register after it is on owe it once (`students.admission`: due / paid / waived; null = not asked). Shown on the register page and as a card on the home page; it is always on the student's first slip. Staff can take it at the office, **waive** it (reason, audited) or **ask** an older student for it.
- **Class extras** (`offering_items`, Class → *Extra payments*): seminar, tute pack, paper… each paid **once per student**. *Online* on: students tick it on the pay page and the class page shows Paid / Checking / Not paid; off: office only. *Online until* date. Paid-for extras keep their amount; deleting one that was paid turns it off. Set by anyone with `payments` (a teacher: own classes).
- **Pay page** (`/pay`): admission + months of every class + extras, one total, one slip.
- **Take a payment** (student page, owner / assistants): months, extras (office-only too), admission; cash or bank; receipt at once.
- **Other income** (Payments → *Other income*; kinds in Settings → Payments): for a student or a named person.
- **Receipts page** (Payments → *Receipts*): dates, what for, how paid, class, search; total of valid ones; Excel and PDF.
- Class → Students gains an **Admission** column (when on) and an **Extra payment** picker (who paid the seminar).

## Class students report (by month)

- **Classes → a class → Students** (`manage/classes/{id}/students`, `students` permission): pick a **month**, search by name / number, filter by tapping a total (*Paid / Not paid / Checking slip / Free*).
- Each student: number, grade, school, **mobile** (owner / assistants only), **fee** (and fee option), the month's **payment** (Paid + receipt, Free, Checking slip, Not paid — grace / temporary access count as not paid), **live classes joined** out of those held that month (not cancelled, already started; from the Join button), **recordings watched** out of that month's.
- Totals: students, paid, not paid, checking, free, collected vs expected.
- **Excel** (`.xlsx`, OpenSpout — needs PHP `zip`) and **PDF** (a print page: *Print / save as PDF*, so Sinhala names print correctly). Exports are in the audit log.
- Institute teachers: their own classes only, never mobiles; the payment columns only when **Settings → Teachers → see payments** is on.

## Announcements

- **Who sends:** anyone with the **`announcements`** permission (the owner always). Owner / assistants: **every student**, **some classes**, or **chosen students** (one or a few, up to 200, found by name or student number; no phone numbers in the search). An institute teacher: only **their own classes**, or students of them, and sees / changes only their own. Existing institute teachers got the permission in migration `000018`; for new ones it is on by default.
- **What:** title, message (links clickable, new lines kept; text is escaped), an optional picture (kept whole, max 1600 px), an optional button like a banner's (a class, a page, any link), **pin**, **show from** (schedule) and **show until**.
- **Students:** the **bell** counts unread; **Announcements** page (opening it marks them read); the home page shows the pinned / newest 3; a class page shows that class's. A class announcement reaches students active in the class now, including ones who join later.
- **Staff:** Announcements menu: list with *Showing / Scheduled / Ended* and *read / reached*; a page per announcement with the student view and the read count. **Send a message** on a student's page starts one to that student.
- In the app only for now; SMS (and push in the student app) can be added on top later.
- Tables: `announcements`, `announcement_offering`, `announcement_student`, `announcement_reads`.

## Class fee payments (students)

- **Fees:** a class has its fee and **Other fees** (e.g. *Special offer 1,500*, *Free card 0*). Setting them and giving a student a fee option (also while adding them to a class): anyone with the **`payments`** permission; an institute teacher with it, for **their own classes** only.
- **Who checks money:** slips, approve / reject, cash and receipts are for the **owner and assistants** with `payments` only (routes `role:teacher,assistant`). Institute teachers never see slips, amounts or the Payments menu, so they never see what a student paid for another teacher's class.
- **Settings → Teachers** (institutes only; one switch for every teacher; more rules go in `Teacher::TEACHER_SETTINGS`, stored in `teachers.teacher_settings`): **Teachers see the payments of their classes**, off by default. On, a teacher gets a read-only **Payments** page (`manage/class-payments`): waiting, approved and rejected, for their own classes only, with their class's line and amount, receipt number and reject reason, so they can remind the office of a missed slip. Never the slip, the slip's total or other classes on it, and no actions.
- **Student** (monthly classes): the class page shows **Payments**: last month, this month and next month as *Paid / Free / Checking / Not paid*, and **Pay and send the slip**. The pay page (`/pay`, `?class=<slug>` starts with that class ticked) lists **all** the student's monthly classes that have months to pay, so **one slip can pay several classes**: pick up to **3 months for each class** (last month if they were already in the class, this month, the next two; inside the class's dates) → the total of all classes → the site's **bank accounts** (Settings → Payments, up to 2, plus a note) → a photo / PDF of the slip (made smaller in the browser), date and reference → **pending**. A pending slip does **not** open the class.
- **Staff → Payments:** *Waiting* (count on the menu), *Approved*, *Rejected*, by class. A payment (`payments`) has one line per class (`payment_lines`: class, months, amount). Its page shows the slip and each line; **Approve** marks every line's months paid (`payment_periods` source `payment`) and gives a receipt (`REC-00001`, per site; see Receipts); **Reject** needs a reason the student sees, and the months can be paid again. **Record a cash payment** on the student's page: approved at once, with a receipt.
- **Receipts:** printable page (print / save as PDF) for the student (My payments) and staff.
- **Privacy:** slips are on the private disk (`storage/app/private/payments/<site>`), served only to the student who sent it and to the owner / assistants with `payments` (`Cache-Control: private, no-store`). Everything is in the audit log.

## Trial, pricing, billing and terms

- **A site's life:** **Trial** (free, `trial_days`, default 14) → when it ends, **Grace** (`grace_days`, default 7; everything works, the owner sees a red banner, a bill is made) → **Locked** (students see "not available"; staff see only a lock page, the owner also *Plan & billing*; nothing is deleted). Paying makes it **Active** until `paid_until`, then the same Grace → Locked. `billing:daily` runs at 00:10 Sri Lanka time and sends the owner reminders 7, 3 and 1 days before the end, at grace and at the lock.
- **Price:** the tier for the number of **active students** (at least one active enrolment, login not deactivated) on the day the bill is made. Default tiers: 1–99 → 2,900 · 100–499 → 4,900 · 500–999 → 6,900 · 1000+ → 9,900 LKR a month. **Yearly** is 12 months less the yearly discount (10%) and is fixed for that year. A site can have its own monthly price and / or a discount (until a date).
- **Super Admin → Pricing & terms:** tiers, yearly discount, trial and grace days, bank details shown to owners, and the terms text (a starting draft in `resources/terms/draft.txt`). *Publish as a new version* makes every owner agree again. Public page: `app.<base>/terms`.
- **Super Admin → Teachers → a site:** status and dates, active students, price, **Mark as paid** (1 month / 1 year, amount, reference), **Extend trial**, **Block now** (with a reason; stays until **Unblock**), the site's own plan, its bills and history.
- **Owner → Settings → Plan & billing:** status, active students, monthly vs yearly (the choice updates an unpaid bill), the bill to pay with the bank details, all bills, the price list.
- **Terms:** a tutor or institute owner agrees (with the price list) on the set-password page, or on `manage/terms` before using the panel, and again after a new version. Who, when, IP and version are kept on the site. Staff and students never have to agree.

## Later (not built yet)

- **Payment gateway:** only for a site that asks for it, switched on per site (`teachers.features`); others never see it.
- **Nexora connector, more:** online payments back to Nexora was decided against (online income stays here, not in physical salaries).

