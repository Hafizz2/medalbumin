# Store setup: Telegram, push, review notes, demo accounts

What to enter in BotFather, Firebase, EAS, App Store Connect and Play Console. The code is done; these are the outside steps. Secrets go in the server `.env` or in EAS, never in git.

## 1. Telegram login and bot

1. In Telegram, open **@BotFather** → `/newbot` (or pick your existing bot). Name it "MedAlbumin" and give it a username, e.g. `MedAlbuminBot`.
2. BotFather → your bot → **Bot Settings → Login Widget**:
   - **Allowed URLs**: add `https://medalbumin.com` and `https://medalbumin.com/auth/telegram/callback`.
   - Copy the **Client ID** and **Client Secret**.
3. BotFather → your bot → **API Token**: copy it.
4. Optional, for admins: create a Telegram group "MedAlbumin payments", add the bot, send one message, then open `https://api.telegram.org/bot<TOKEN>/getUpdates` and copy `chat.id` (it starts with `-100`).
5. Server `.env`:
   ```
   TELEGRAM_CLIENT_ID=<client id>
   TELEGRAM_CLIENT_SECRET=<client secret>
   TELEGRAM_BOT_USERNAME=MedAlbuminBot
   TELEGRAM_BOT_TOKEN=<api token>
   TELEGRAM_ADMIN_CHAT_ID=<-100… group id>   # optional; more chats in Admin → Payment orders → Telegram alerts
   TELEGRAM_ERROR_CHAT_ID=<your own id>      # server errors to your Telegram; send /id to the bot to get it
   ```
   Then run `php artisan config:cache`.

**Simplest setup (classic Login Widget):** only `TELEGRAM_BOT_USERNAME` and `TELEGRAM_BOT_TOKEN` are needed, plus BotFather → `/setdomain` → `medalbumin.com`. Leave `TELEGRAM_CLIENT_ID/SECRET` empty and login uses the widget (it only works on the domain set in BotFather, so not on localhost). If you later add the Client ID/Secret, login switches to OIDC on its own.

6. Connect the bot as a messaging channel (once, on the server):
   ```
   php artisan medalbumin:telegram-webhook
   ```
   This registers `https://medalbumin.com/webhooks/telegram-bot` with a secret header and sets the bot's command menu. `--remove` undoes it.

With these keys set:
- "Continue with Telegram" appears in the phone app, the web app, the website account page and the payment page.
- Sign-in asks the student to let the bot message them.
- Students who signed up with email can link Telegram from Profile (web) or Notification settings (phone): the button opens the bot with a one-time code.
- Payment links and order updates go by email **and** Telegram when the account has both; Telegram-only accounts get them from the bot.
- The admin group gets a message for each new payment, with a button to the review page.

## 1b. Email (verification codes, payment links, order updates)

Server `.env` (mailbox from cPanel → Email accounts):
```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.medalbumin.com
MAIL_PORT=465
MAIL_USERNAME=contact@medalbumin.com
MAIL_PASSWORD=<mailbox password>
MAIL_FROM_ADDRESS="contact@medalbumin.com"
MAIL_FROM_NAME="MedAlbumin"
```
Then `php artisan config:cache`, and test with `php artisan tinker` → `Mail::raw('test', fn ($m) => $m->to('you@example.com')->subject('test'));`. Email is queued, so the queue cron (§2) must be running.

## 2. Push notifications

### iPhone (APNs)
- Nothing to upload by hand. On the first `eas build -p ios`, answer **yes** when EAS asks to set up a Push Notifications key. EAS creates the APNs key and keeps it.
- No Info.plist text is needed for notifications. The app asks only after the student taps "Turn on" (Home card or Profile → Notifications), never at launch (Apple 4.5.4).

### Android (FCM v1)
1. Go to https://console.firebase.google.com → **Add project** "MedAlbumin" (Analytics **off**: the app has no analytics, store rule 8).
2. Add an Android app with package `com.medalbumin.app` and download `google-services.json`.
3. Store that file in EAS, not in git:
   ```
   cd mobile
   npx eas-cli@latest env:create --name GOOGLE_SERVICES_JSON --type file --value ./google-services.json --visibility secret --environment production --environment preview
   ```
4. Firebase → Project settings → **Service accounts** → *Generate new private key*. Then run `npx eas-cli@latest credentials -p android` → production → Google Service Account → **Push notifications (FCM V1)** → upload that JSON. Keep the JSON out of git.
5. Expo access token (recommended): expo.dev → Account settings → Access tokens → create one, with push security turned on in the project settings. Put it in the server `.env` as `EXPO_ACCESS_TOKEN=`.

Android 13+ asks for notification permission (`POST_NOTIFICATIONS` is already declared). The status-bar icon is `mobile/assets/notification-icon.png`.

### Web app (browser push)
1. On the server: `php artisan medalbumin:vapid-keys`. If it fails on Windows, use the Node line it prints.
2. Put `VAPID_PUBLIC_KEY=` and `VAPID_PRIVATE_KEY=` in `.env` and run `php artisan config:cache`. Make the keys once and keep them: new keys silently stop every browser's notifications.
3. Students turn notifications on in the web app under Profile → Notifications on this computer. iPhone and iPad need iOS 16.4+ and must open the web app from the Home Screen first; the page explains this.

### Queue (needed for all email, Telegram and push)
`QUEUE_CONNECTION=database` in `.env`, plus the queue cron job in `deploy/DEPLOY.md`.

## 3. App Review notes (copy into App Store Connect → App Review Information → Notes)

> MedAlbumin is a study app for Ethiopian medical, residency and high school exams.
>
> **Sign-in for review:** email `<demo email>` / password `<demo password>`. This account has full access and is not limited by the device limit.
> You can also tap "Try 10 free questions" on the first screen to use the app without an account.
>
> **Accounts and plans are managed outside the app; the app has no purchasing.** It shows no prices, buy buttons or links to payment. Free accounts can practise a set of free questions. Students with full access see every question.
>
> **Account deletion:** Profile → Delete account.
>
> **Sign in with Apple** is offered next to Telegram and email sign-in.
>
> **Notifications** are asked for only after the user taps "Turn on". They are used for study reminders, exam countdowns and account updates. Promotional notifications are off unless the user turns them on.
>
> **Medical content** is exam study material, not medical advice; the app says so in About and under the calculators.
>
> Discussions and other user posts are not part of this version.

Play Console → **App content → App access**: "All or some functionality is restricted", with the same demo email and password and the line "Tap 'I already have an account · Log in'".

## 4. Privacy forms (must match https://medalbumin.com/privacy)

**Apple App Privacy** – Data used to track you: **none**. Data linked to the user (App Functionality only):
- Contact info: Name, Email address, Phone number.
- User content: Photos (avatar, student ID, only if the user adds them).
- Identifiers: User ID (account, Telegram/Apple ID), Device ID.
- Usage data: Product interaction (answers and study progress).
- Other: push notification token (choose "Other data types" if asked).
No ads, no analytics SDK, no third-party tracking: answer **No** to tracking, so no ATT prompt is needed.

**Google Play Data safety** – Collected, not shared for ads, encrypted in transit, deletable by request (in-app and https://medalbumin.com/delete-account):
- Personal info: Name, Email, Phone number, User IDs.
- Photos: optional (avatar, student ID).
- App activity: In-app actions (answers, progress).
- Device or other IDs: yes (device limit, push).
Purpose: App functionality and Account management only.

## 5. Accounts

On the server (cPanel Terminal, in the app folder):
```
php artisan medalbumin:create-account you@yourdomain.com --admin --name="Your Name"
php artisan medalbumin:create-account review@yourdomain.com --name="App Review"
```
Each prints a password once. For the review account:
1. Give it full access: Admin → Users → the account → grant plan, or pay for it once through `/pay` and approve it.
2. Set `OTP_REVIEW_EMAIL=` to its email in `.env`, which exempts it from the device limit.
3. Put the email and password in both store consoles (section 3).

Admins sign in at https://medalbumin.com/admin/login. Before launch, set `REQUIRE_ADMIN_2FA=true` and turn on two-factor in Admin → Security.

## 6. Before you submit

- Add your real payment methods (CBE, Telebirr, …) in Admin → Payment orders, and delete any test ones.
- Every visible category must have questions (store rule 12). Residents and high school need imported content, or untick "Visible to students" on them. Guests can open all three categories, so an empty one will be seen by the reviewer.
- Admin → Languages → Amharic: check the live texts. The bundled `am.json` was cleaned, but older payment wording may still be in the live database copy.
