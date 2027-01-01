# MedAlbumin — project instructions

These instructions apply to every task in this repo. **The goal is to ship MedAlbumin to the Apple App Store and Google Play.** Every change must keep the app releasable on both stores. If a request would break a store rule, say so before you make the change.

## What this is

MedAlbumin is a study app for Ethiopian medical exams (question bank, mocks, flashcards, notes, videos, residency "match" tools). It has one backend and one app:

| Folder | What it is |
|---|---|
| `backend/` | Laravel 12, PHP 8.2. It serves the API `/api/v1`, the Livewire admin `/admin`, the public site `/`, the student account `/account`, and the legal pages `/privacy`, `/terms` and `/delete-account`. |
| `mobile/` | Expo SDK 58 + Expo Router (RN 0.88, React 19). The screens are in `mobile/src/app/`. Also read `mobile/AGENTS.md`: Expo APIs change every SDK, so check the v58 docs and don't rely on memory. |
| `deploy/` | How the backend is deployed to the cPanel host (`DEPLOY.md`). |
| `MedNexus-App-Design/` | The original screen designs (`screens/*.dc.html`). Match them when you build UI. |

Production is **https://medalbumin.com** (LiteSpeed/cPanel at yegara.com). It is live and the app talks to it.

## Fixed identifiers: do not change

- App name **MedAlbumin**. iOS bundle ID and Android package are both **`com.medalbumin.app`**. Once a build is uploaded, these IDs can never change.
- URL scheme `medalbumin://`. App Group `group.com.medalbumin.app` (used by the widget).
- EAS project ID `22bce7c8-060a-4083-a707-b7ae5d34b36f`, which is bound to the EAS slug **`mednexus`**. Keep the slug as `mednexus`.
- These keep the old name on purpose: the local DB `mednexus`, the repo folder `MedNexus`, and t.me/mednexus_support.
- Support email contact@medalbumin.com.

## Store rules this app must keep (check them on every change)

1. **Payments happen on the website only.** Plans are bought at medalbumin.com (Chapa / bank receipt). The app must have **no prices, buy or upgrade buttons, "pay on our website" text, or links/redirects to checkout**. It may show plan status only (`mobile/src/app/plan.tsx`). This applies to i18n strings, notifications and any HTML pushed from the admin. Apple guidelines 3.1.1 and 3.1.3 and the Play Payments policy apply here.
   - Known risk: Apple can still ask for in-app purchase because paid features unlock in the iOS app. If review rejects under 3.1.1, stop and ask the user to choose: add IAP (StoreKit), or something else. Don't add a workaround on your own.
2. **Account deletion must stay inside the app**: Profile → Delete account (`DELETE /api/v1/me`). The web form at `/delete-account` (account email + a 6-digit emailed code) is the URL for Play's data-safety form. Never remove either one, and never put an extra step in front of deletion (Apple 5.1.1(v)).
3. **Sign in with Apple** must stay on iOS as long as Telegram login exists. Email/password, Telegram and guest are the other options. **Guest mode** has to stay so reviewers and users can try the app without an account.
4. **A reviewer login must work.** Set `OTP_REVIEW_EMAIL` and `OTP_REVIEW_CODE` in the server `.env`, which gives a fixed sign-up code. Then create a real email+password demo account with an active plan, and put those credentials in App Store Connect → App Review Information and Play Console → App access.
5. **No user-generated content in v1.** Question discussions are switched off: the API answers 404 behind `feature:discussions` and the app hides the Discuss button. That keeps Apple 1.2 out of scope. Before switching them on, build **block user**, keep report/flag, author delete, admin moderation and a contact link, and ship it in a reviewed store version (rule 11).
6. **Medical content**: the app is study material, not clinical advice. Keep a disclaimer in the app and in the store listing. Don't word features as if they diagnose or advise treatment (Apple 1.4.1).
7. **Permissions are minimal.** Android allows INTERNET, ACCESS_NETWORK_STATE, POST_NOTIFICATIONS and VIBRATE only, and blocks mic and storage. iOS asks for photos and camera only (avatar and student ID). Each new permission needs a clear purpose string. It also changes the Play data-safety form, the Apple privacy labels and the iOS privacy manifest (`privacyManifests` in `app.config.ts`), so tell the user which forms to update.
8. **No ads, analytics SDKs or tracking.** Because of this the app needs no ATT prompt and the privacy labels stay simple. Ask before adding any SDK that collects data.
9. **Privacy policy** is at https://medalbumin.com/privacy and has to describe what the app actually collects: name, email, phone, Telegram/Apple ID, student ID photo, avatar, device info, push token and study progress. If collection changes, update `/privacy` too.
10. **Export compliance**: `ITSAppUsesNonExemptEncryption: false` (HTTPS only). Keep it that way.
11. **No hidden features turned on behind review's back (Apple 2.3.1).** The feature switches are `FEATURE_*` lines in the server `.env` (`config/medalbumin.php` → `App\Support\Features`), not in the admin, so staff can't flip them. They exist so v1 can ship small; admin menu items for hidden features (Community, Match data, Lab values) disappear while they are off. Turning one on for live users counts as adding a feature. Do it together with a new App Store version that includes it, and mention it in the review notes. Never use a switch to show reviewers one app and users another.
12. **No empty sections (Apple 2.1 / 4.2).** Every department or subject a student can see must have real questions or notes at submission time. Untick "Visible to students" on empty ones in Admin. "Coming soon" tiles across a whole category get apps rejected as incomplete.
13. **No mention of the website's prices from inside the iOS app.** The app may say the account works on "1 phone and 1 computer", but must not link to or name pages where plans are bought.

## Version 1 scope (decided 2026-12-30)

- **Flow:** Welcome (language, "Create a free account", "I already have an account · Log in") → sign-in → **hub** (`mobile/src/app/hub.tsx`) with three illustrated category cards → that category's home. The category is kept in `useSettings().audience` and on the user (`users.audience`). Users switch through the chip on Home or Profile → Study category.
- **Audiences** (`backend/app/Support/Audience.php`): every department and paper has `audience` = `resident` | `medical` | `highschool`. High school departments are *subjects*, with `grade` 9–12. Catalogue endpoints take `?audience=&grade=` (departments, papers, notes, quiz/options, offline/packs).
  - Residents → 10 departments (Internal Medicine … Radiology), each with its own subcategories, notes, questions and videos.
  - Medical students → the original content: readiness, past questions (papers 2018–2025), exams & topics, notes.
  - High school → pick a grade → Questions | Notes → subject.
  - `AudienceSeeder` creates the resident departments and Grade 9–12 subjects. It is safe to re-run.
- **Devices:** 1 phone/tablet + 1 browser (the web app) per account (`AuthService::classOf`, settings `max_phone_devices` / `max_web_devices`). A second phone gets `409 DEVICE_LIMIT` with `class`, and can sign the old phone out. Guests and the review account (`OTP_REVIEW_EMAIL`) are exempt.
- **Hidden in v1** (`backend/app/Support/Features.php`; the app reads `config.features` via `useFeatures()`): discussions, leaderboard, lab values, search & image bank, referral rewards (the invite stays as a plain "share the app"), quick-actions grid. All default off except `widget` and `match` (the residency match predictor, on the medical and resident Homes, phone and web). Set them in the server `.env` only.
- **Removed in v1:** the drug-dose reference in Tools (App Store 1.4.1 risk). The app only has calculators there; `GET /api/v1/tools/drugs` stays for compatibility but nothing calls it.
- **Widget: in v1 on iOS and Android.** `app.config.ts` always includes `expo-widgets` (App Group `group.com.medalbumin.app`; EAS registers it on the first iOS build, so let EAS manage credentials). `features.widget` defaults on. Sizes: iOS small/medium/large + Lock Screen circular/rectangular/inline; Android resizes from a 2×1 strip to full screen. Its ⇄ button flips streak / goal / exam inside the widget (iOS 17+ App Intent, Android clickable) and its Practice/Progress buttons deep-link into the app. The Android widget is still experimental in expo-widgets and needs `patches/expo-widgets+58.0.35.patch`. Test both on real phones before submitting.
- **Study reminders are planned on the phone, not pushed by the server.** `mobile/src/lib/reminders.ts` + `useReminderSync` plan the next 7 days after every Home load: a daily reminder at the chosen time (skipped once studied that day), a 21:30 streak nudge, and an exam countdown (30/14/7/3/1 days). The time and on/off switch live in `useSettings().reminders`. The server no longer runs `reminders:study`, `reminders:streak` or `notify:countdown`. The system permission prompt only appears after the student taps "Turn on" on the Home card (`ReminderPrompt`) or in Notification settings, never straight after sign-in.
- **Home announcements:** Admin → Home announcements (`announcements` table, `GET /api/v1/announcements?audience=`) feeds a swipeable card row on every Home, in the app and the web app. Cards are news only: the admin rejects price/buy wording (`Announcement::BLOCKED_WORDS`), and `Announcement::LINKS` has no plans/checkout screen (rule 1). Don't add one.
- **Web app** for the computer slot: `https://medalbumin.com/app`, Laravel + Livewire, installable as a PWA. It mirrors the phone app's study features. Sign-in there registers a `platform = web` device.

- **Web app code:** `backend/app/Livewire/Web/*` (pages) and `resources/views/livewire/web/*`. It calls the v1 API controllers in-process through `App\Web\ApiBridge`, so add features to the API first and the web gets them too. Browser sign-in goes through `App\Web\WebSession`, and the `webapp` middleware signs a browser out once its device is revoked. PWA files: `public/app-sw.js`, `/app/manifest.webmanifest`, `public/images/app-icon-*.png`.
- **Server steps for this release:** `deploy/server-update.sh` does them all (backup, migrate incl. `audience`/`grade`, `announcements`, `questions.import_hash`; AudienceSeeder; exam import; ui strings; `public/` copy; caches). Run `npm run i18n` locally first so `en.json` is current.
- **Content library:** `backend/database/content/library/*.json` holds questions, notes and flashcard decks for every resident department, the thin medical subcategories and all Grade 9–12 subjects. `php artisan medalbumin:import-content` (run by `server-update.sh`) adds only new items (questions by `import_hash`, notes by department + title, decks by title) and spreads the right answer over A–E. Department/subcategory names must match the admin exactly. Flashcard decks follow the user's study category (`FlashcardDeck::forAudience`).
- **Past-exam import:** drop `.txt`/`.docx` files in `backend/database/content/exams/` and list them in `exams.json`. `php artisan medalbumin:import-exams` (or Admin → Question bank → Import questions) parses them; re-runs skip questions already imported (`import_hash`). Add `--dry-run` to check a change first.
  - `exams.json` has `papers` (one past paper per file, medical students) and `departments` (files for one department + subcategory, no paper; residents: the 10 departments plus Dermatology, Medical Ethics, NGAT from `AudienceSeeder`). A department entry's `paper_place` files the same question in the medical papers by topic; unedited paper questions are re-filed that way on every run. Subcategories are created on their first question only (rule 12).
  - Outside papers the fingerprint is per audience, so residents get their own copy of a paper question; inside an audience the same stem with shuffled choices counts as a repeat (`ExamFileImporter::looseKey`).
  - Layouts: the review-tool export (`ExamFileParser`) and anything with `Q1` / `Question 1` / `1.` blocks, ✔ marks or `Correct Answer: B — …` (`LooseExamLayout`). Questions that need a figure, table, earlier question or reading passage not in the file are skipped.
  - **The question files are not in git** (paid content; `.gitignore`). `deploy/deploy.sh` uploads them to `~/question-files` on the server and `server-update.sh` copies them in before importing. Keep the originals safe locally.
  - `2022-part-2.txt` has answers and explanations written by Claude (the source had questions only); 91 of 92 agree with the client's department files. Q35 (45,X vs trisomy 16) still needs a decision.
- **Scraping protection:** question endpoints allow 60/min, 900/hour, 3,000/day per account (`throttle:quiz`, also applied to web-app quiz starts and answers in `ApiBridge`); offline packs 6/day (`throttle:packs`). Hitting an hour/day cap logs one error per account per day, which reaches the super admin on Telegram. The web app blocks copy/select/right-click/print on `.protect` (quiz, notes, flashcards); the phone app blocks screenshots on content screens (`useProtectedContent`, expo-screen-capture, no permission: its extra permissions are in `blockedPermissions`).

## Free questions and website payments

- **Free sets** (`App\Services\ContentAccess`): each audience's free set is the first `free_question_count` (default 20) published `is_free` questions, ordered by id. The guest set is the first `guest_question_count` (default 10) of it. Both counts are in Admin → Settings. `tier()` is `guest` | `free` | `full`. Every question endpoint checks this on the server (`allowedIds` / `scopeQuestions` / `canOpenQuestion`) and answers 402. `/me` returns `access {tier, free_total, free_left}`, and config returns `guest_free_questions` / `free_account_questions`.
- **Flow:** Welcome → "Try N free questions" (guest) → hub → questions → score → create a free account. The guest is converted, so its answers stay. Signup emails a signed payment link (`PaymentEmails::afterSignup`). When the free set is finished, one reminder goes out, unless an order was already submitted (`afterAnswer`, `users.free_done_reminded_at`).
- **Orders** (`App\Models\Order`, `App\Services\Payments\OrderService`): statuses awaiting_payment → pending_review → approved | rejected (rejected can resubmit).
  - The amount always comes from the plan on the server.
  - Transaction numbers are normalised: whitespace removed, uppercased. `orders.tx_key` ("methodId|NUMBER", set only while pending or approved) has a unique index, so the same number can't be used twice.
  - Approval runs in a transaction with a row lock and is idempotent. Every step is logged in `order_events`.
  - Payment methods (CBE, Telebirr…) and the approval-hours text are set in Admin → Payment orders.
- **Website `/pay`** (`PayController`): signed 7-day link `/pay/u/{user}`. It sets the `pay_user_id` session key only, never a full login. `/pay/new-link` sends a new link. Screenshots go on the private `local` disk, are images only and up to 5 MB, and only the owner or staff with 'approve payments' can see them.
- **Notifications** (`SendOrderNotifications`, queued): submitted → email to the payment staff; approved → email plus push `access_active` ("Your full access is active"); rejected → email with the reason only, no push. The app refreshes `/me` on login, on app open and when `access_active` arrives (`useAccessSync`). **Production needs `QUEUE_CONNECTION=database` and the queue cron in `deploy/DEPLOY.md`.**
- **Telegram:** login is OIDC + PKCE (`TelegramLogin`). With `TELEGRAM_BOT_TOKEN` set it also asks `telegram:bot_access`; Telegram-only accounts (no email) then get the payment link and order updates from the bot (`SendTelegramMessage`). Each new payment goes to the chats in Admin → Payment orders → Telegram alerts (`PaymentAlerts`, setting `payment_telegram_chats`) plus `TELEGRAM_ADMIN_CHAT_ID`; anyone gets their chat ID by sending `/id` to the bot (also in groups). Server errors (log level error+) go to the super admin via `TELEGRAM_ERROR_CHAT_ID` (`App\Logging\TelegramErrorHandler`: once per error per 10 min, max 30/h, emails masked); test with `php artisan medalbumin:test-error-alert`. `intent=pay` opens only the payment page (like the emailed link); `intent=webapp` converts the browser's guest.
- **Push:** phones via Expo (`ExpoPushChannel`, Android channels in `mobile/src/lib/notifications.ts`; channel names are visible in system settings, so no payment words). Web app via VAPID web push (`WebPushChannel`, `web_push_subscriptions`, `public/app-push.js`, push handler in `public/app-sw.js`), switched on in web Profile. Admin push campaigns refuse `Announcement::BLOCKED_WORDS` and have no plans link.
- **Web app start:** signed-out visitors land on `/app/welcome` (same as the phone welcome: try free questions, create account, log in). Guests can open all three categories; picking one always opens that category's Home, and the free questions start from its card (phone hub and web hub). Free sets take `is_free` questions first, then fill from the category's other published questions.
- **Setup outside the code** (BotFather, Firebase, EAS, review notes, privacy forms, demo accounts): `deploy/STORE-SETUP.md`.
- **Department page** (client request, 2027-01): only two big choices, **Study mode** (20 questions, practice) and **Exam mode** (50, timed), each starting straight away from the whole department (`mobile/src/app/department/[id].tsx`, `Livewire/Web/Department::startMode`). Notes stay behind the header/Notes button.
- **Quiz modes:** every other start (papers, topics, subcategories) asks Practice (answer + explanation after each question) or Mock exam (`mode=timed`: timer, flags, question map, answers only after submit, then review). Phone: `components/quiz/ModeSheet.tsx`; web: `Livewire/Web/Concerns/StartsQuiz` + `_mode-picker`. A wrong pick is red (`wrong`/`wrongBg` tokens), never the orange `danger` colour.
- **Telegram modes:** `TelegramLogin::mode()` is `oidc` with client id/secret, else `widget` with bot token + username (`/setdomain medalbumin.com`). The bot webhook (`medalbumin:telegram-webhook`, `TelegramConnect`) links email accounts to Telegram through `t.me/<bot>?start=<token>`; then updates go by email and Telegram.
- **Admin layout:** grouped menu (Overview, Content, Students & payments, Messages, System). Question bank and Videos browse category → department (or past paper) → subcategory, editors open as a side panel. Starter cards with illustrations (`database/content/announcements/*.png`) are added once by migration `2027_01_01_000100` when the table is empty (also `php artisan db:seed --class=SampleAnnouncementsSeeder`). Card design is shared: `<x-announcement-card>` (web + admin preview) and `components/home/AnnouncementCarousel.tsx` (phone). Emails use the `medalbumin` mail theme (`resources/views/vendor/mail`).
- **Logo:** use `<x-brand>` (mark tile + wordmark) wherever the name appears on web pages. Mail uses `vendor/mail/html/header.blade.php`.
- **Public site sign-up:** the header has Log in / Sign up free → `/app/login?mode=signup` (`/app/register` and `/app/signup` redirect there).
- **App wording:** use "full access" and "free questions" only. No payment, plan-buying or website-payment text (rule 1). `HtmlView` blocks links to `/pay`, `/pricing` and `/account`. Legal pages opened from the app use `?embed=1`, which hides the site navigation.

## iOS review: what could block approval, and the way around it

| Risk | Guideline | Where we stand / what to do |
|---|---|---|
| Premium content bought on the website unlocks in the app, with no IAP | 3.1.1, 3.1.3(b) | **The biggest risk.** The app shows no prices, buy buttons or links (rule 1, rule 13), and has a real free tier plus guest mode. Review notes: "Accounts and plans are managed outside the app; the app has no purchasing." If Apple rejects anyway, the fallback is StoreKit IAP for the same plans on iOS only, with the Small Business Program (15%). That is the user's decision. |
| Remote switches turning features on without review | 2.3.1 | Rule 11: each switch-on ships with a reviewed version. |
| Discussions / user posts | 1.2 | Off in v1 at the API and in the UI. |
| Empty departments or subjects | 2.1, 4.2 | Rule 12: hide empty tiles in Admin before submitting. Check all three categories in the review build. |
| Drug doses / clinical wording | 1.4.1 | The drug-dose list was removed from the app in v1. Keep the "for exam study, not patient care" line under the calculators, add a "for exam study, not medical advice" line in About and the listing, and don't use treatment-advice wording. |
| Reviewer can't sign in or gets device-limited | 2.1 | A demo account with an active plan, exempt from the device limit. Put the credentials in App Review Information. |
| Login walls | 5.1.1 | Guest mode on the sign-in screen. The welcome screen is informational only. |
| Account deletion | 5.1.1(v) | In-app Profile → Delete account, plus `/delete-account`. |
| Third-party login without Apple | 4.8 | Sign in with Apple shown on iOS. |
| Marketing push without opt-in | 4.5.4 | Offers/promotional push stay off until the user turns them on in Notification settings. Reminders are fine. |
| Age rating | 2.3.6 | High school users are 14+. Answer "Medical/Treatment Information: Infrequent/Mild", no UGC (discussions off). Don't choose the Kids category. |
| Screenshots or metadata not matching | 2.3.3, 2.3.7 | Screenshots must show the v1 UI (hub, three homes). No "Android" or "Google Play" in the iOS listing, and no prices in the listing text. |
| Web app / PWA mentioned in the app | 3.1.1 | Fine as "1 phone and 1 computer". Never a link to `/pricing` or `/account` checkout. |

## Native vs. JS changes, and how each one ships

- **JS/asset-only change** (screens, text, styles): it can ship as an OTA update (`eas update`) after OTA is set up. It needs no store review, but it must not change what the app *is*: no new features that store review would need to see, and no payment UI.
- **Native change** (new native package, plugin, permission, `app.config.ts` native fields, the expo-widgets patch, icons/splash): it needs a **new store build**. Bump `version` in `mobile/app.config.ts` for every store release. Build numbers / versionCode are managed remotely by EAS (`appVersionSource: remote`, `autoIncrement`), so don't set them by hand.
- Android release builds use R8 code + resource shrinking (`expo-build-properties` in `app.config.ts`) for a smaller download. If a preview build crashes on start, check for a missing keep rule before shipping.
- `react-native-reanimated` / `react-native-worklets` look unused but expo-router and expo-modules-core link them anyway; keep them.
- Never edit `mobile/android/` or `mobile/ios/` by hand. They are generated and gitignored; the local `mobile/android/` is stale. Configure native behaviour through `app.config.ts` and plugins.
- Install packages with `npx expo install <pkg>`, never `npm install <pkg>`.
- `mobile/patches/expo-widgets+58.0.35.patch` (patch-package, postinstall) provides `env.widgetSize` for the Android widget. Upgrading `expo-widgets` breaks the patch: re-create it, or check that it is no longer needed.
- `.easignore` at the repo root limits the EAS upload to `mobile/`. Never add secrets (`*.jks`, `*.p8`, `*.p12`, service-account JSON) to git.

## Commands

```bash
# mobile (run from mobile/)
npx tsc --noEmit                 # must be clean before any commit
npx expo-doctor                  # must pass before any store build
npm run i18n                     # after adding t('key','English') text
npx eas-cli@latest build -p ios|android --profile production
npx eas-cli@latest submit -p ios|android --profile production

# backend (run from backend/)
php artisan test                 # 115 tests; must all pass
php artisan medalbumin:ui-import en ../mobile/src/i18n/en.json --prune   # after npm run i18n
```

EAS profiles (`mobile/eas.json`): `development` = dev client on LAN API 192.168.168.87:8000. `preview` = internal APK/ad-hoc build against production. `production` = store builds (AAB / IPA) against https://medalbumin.com.

All app text goes through `t('key', 'English')`. Admin → Languages has a "Let students choose a language" switch (setting `language_picker`); off = `/config` lists only English, which hides the picker in every app version. Bundled `en.json` is the fallback; live translations (Amharic first) come from Admin → Languages.

## Backend deploys

Run `deploy/deploy.sh` locally (checks, tests, push, then `deploy/server-update.sh` on the server over SSH; needs `deploy/deploy.config.sh`), or run `deploy/server-update.sh` in cPanel Terminal. Details in `deploy/DEPLOY.md`. Only with the user's go-ahead. Rules:
- Every API change must stay **backward-compatible**. Old app versions stay installed for months, so add fields and don't remove or rename them. Version the API if you have to break it.
- Migrations must work on **strict-mode MySQL**. Local MariaDB is lenient and hides errors, see commit 6a24acd.
- Commit built Vite assets, because the server has no Node.
- Never commit a filled `.env`. `backend/.env.production` is a template.

## Release checklist (run through it before every store submission)

1. `tsc` is clean, `expo-doctor` passes, and backend tests are green.
2. Bump `version` in `app.config.ts`, and deploy the backend first if the app needs new API.
3. `curl https://medalbumin.com/api/v1/config` returns JSON, and /privacy, /terms and /delete-account load.
4. Test a `preview` build on a real iPhone and Android phone: sign-up, login (email, Telegram, Apple), guest, delete account, offline packs, push, widget.
5. Grep the app and `en.json`/`am.json` for anything about buying: price, birr, ETB, buy, upgrade, subscribe, website payment.
6. Do a `production` build and submit it. iOS goes to TestFlight → App Review. Android goes to the internal → closed → production tracks.
7. Store listing: screenshots of the current UI, privacy/support URLs, review credentials, age rating, content rating questionnaire, data safety (Play) and privacy nutrition labels (Apple). These must match rules 7–9.

## Known gaps to finish before launch

- [ ] **Block user**: only needed before discussions are switched back on (they are off in v1).
- [ ] **OTA updates are not configured.** `expo-updates` is installed, but `app.config.ts` has no `updates.url` or `runtimeVersion`. Run `eas update:configure`, then set `runtimeVersion: { policy: 'appVersion' }`.
- [ ] **`eas.json` submit profile is empty.** iOS needs `ascAppId` (App Store Connect app record). Android needs a Play service-account key, which stays out of git. Upload the first Android AAB by hand in Play Console.
- [ ] **Review account**: create it with `php artisan medalbumin:create-account` (see `deploy/STORE-SETUP.md` §5), give it full access, set `OTP_REVIEW_EMAIL`. `mobile/README.md` still describes the old phone-OTP review flow, so update it.
- [ ] Production keys: Chapa (webhook → medalbumin.com), Telegram login + bot (`TELEGRAM_CLIENT_ID/SECRET/BOT_USERNAME/BOT_TOKEN`, optional `TELEGRAM_ADMIN_CHAT_ID`, `TELEGRAM_ERROR_CHAT_ID`; steps in `deploy/STORE-SETUP.md` §1), `APPLE_CLIENT_IDS`, `EXPO_ACCESS_TOKEN` for push, `VAPID_PUBLIC_KEY/PRIVATE_KEY` for web push. Fill `PLAY_STORE_URL` / `APP_STORE_URL` once the apps are live.
- [ ] Push credentials: APNs key (EAS manages it), Firebase `google-services.json` as EAS file env `GOOGLE_SERVICES_JSON`, and the FCM v1 service account uploaded to EAS (`deploy/STORE-SETUP.md` §2).
- [ ] Google Play: if the developer account is a new *personal* account, Play requires a closed test with at least 12 testers for 14 days before production access. Plan for it.
- [ ] Review `am.json` (draft-quality Amharic) before launch.
- [x] Medical-content disclaimer in the app (rule 6): Profile footer (`profile.disclaimer`) and under the calculators.
- [ ] Stale `mobile/app.json` (name "mobile", different adaptive icon). `app.config.ts` overrides it, so delete it or keep it minimal to avoid confusion.

When you finish one of these, tick it off here in the same commit.

## Working rules

- Payments, store policy, the bundle ID and signing are the user's decisions. Ask before you change any of them.
- Don't run `eas build`, `eas submit` or `eas update`, push to git, or deploy to the server without the user's go-ahead. Each one costs build credits or reaches real users.
- Commit messages: conventional style (`fix:`, `feat:`, `build:`, `deploy:`).
