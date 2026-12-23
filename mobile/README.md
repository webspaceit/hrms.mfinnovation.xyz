# RMS Android App (Capacitor + Firebase Push)

This folder holds the **Android app** for the Rent Management System. It is a thin
Capacitor shell that loads the live PHP site, so there is **one codebase** — the web
app and the Android app show the same pages — plus native **Firebase Cloud Messaging**
(FCM) notifications for tenants.

```
mobile/
├── package.json            # Capacitor 6 + push-notifications plugin
├── capacitor.config.json   # appId, app name, server.url (the live site)
├── www/index.html          # only shown if the phone is offline
└── android/                # generated Android Studio project (Gradle)
    ├── app/src/main/java/xyz/mfinnovation/rms/MainActivity.java
    ├── app/src/main/AndroidManifest.xml
    └── app/build.gradle
```

The PHP side lives at the project root and is **already wired**:

| File | Role |
|---|---|
| `classes/PushDevice.php` | FCM tokens per tenant (`wsit_push_devices`), rebind + prune. |
| `classes/Fcm.php` | Firebase HTTP v1 sender (service-account JWT → OAuth token → `messages:send`). |
| `ajax/push_device_register.php` | Tenant registers the phone's FCM token (CSRF + session). |
| `ajax/push_device_unregister.php` | Tenant removes the token (sign-out / off). |
| `ajax/reminder_settings.php` | Save the service-account JSON + combined test notification. |
| `classes/Reminder.php` | `push` channel now delivers to browser **and** Android devices. |
| `assets/js/native_push.js` | Bridge: asks permission, registers the token, opens `url` on tap. |
| `db_push_devices_upgrade.sql` | Optional manual migration (the app also creates the table on first use). |

## 1. Firebase project (one-time, ~5 minutes)

You need a free [Firebase project](https://console.firebase.google.com/) — this is what
actually delivers push to Android phones. No code changes are needed in the app itself;
you only add the config file and paste one key into the admin panel.

1. Go to the Firebase console → **Add project** (any name, Google Analytics optional).
2. **Add app → Android**. Package name **must be** `xyz.mfinnovation.rms`.
3. Download **`google-services.json`** and put it at
   `mobile/android/app/google-services.json`.
4. **Project settings → Service accounts → Generate new private key** — download the
   JSON file. This is the server key that lets PHP send messages.
5. In the RMS admin panel go to **Settings → Rent reminders → Android app notifications
   (Firebase / FCM)** and paste the whole service-account JSON, then **Save Firebase
   settings**. (Alternatively define `FCM_SERVICE_ACCOUNT_FILE` in `config/config.php`
   pointing at a JSON file outside the web root.)

   > **Never commit the service-account key.** `*-firebase-adminsdk-*.json` and
   > `service-account*.json` are git-ignored here; the key is a server-side secret
   > (GitHub push protection rejects it if it reaches a commit). Keep the downloaded
   > file out of the repo and paste its contents into the admin panel instead.

## 2. Build the APK

Requirements: JDK 17 (Android Studio's bundled JBR is fine) and Android SDK 36.

```bash
cd mobile
npm install                 # once
npx cap sync android        # copies web assets + plugins into android/
cd android

# Debug build (installable directly on a phone — good for testing):
./gradlew assembleDebug
# → android/app/build/outputs/apk/debug/app-debug.apk

# Release bundle for Google Play:
./gradlew bundleRelease
# → android/app/build/outputs/bundle/release/app-release.aab
```

On Windows just run `gradlew.bat` instead of `./gradlew`.

### Release signing (Play Store)

Create a keystore once and point Gradle at it (do **not** commit the keystore):

```bash
keytool -genkeypair -v -keystore rms-release.keystore -alias rms -keyalg RSA -keysize 2048 -validity 10000
```

Then add a `signingConfigs.release` block in `android/app/build.gradle` (or use Android
Studio → **Build → Generate Signed App Bundle**). Keep the keystore safe — losing it
means you can never update the app on Play.

### Install on a phone (debug)

```bash
adb install -r android/app/build/outputs/apk/debug/app-debug.apk
```

## 3. How push works at runtime

1. Tenant opens the app, signs in to the tenant portal.
2. `native_push.js` asks for notification permission and calls Capacitor
   `PushNotifications.register()`.
3. The FCM token is POSTed to `ajax/push_device_register.php` and stored in
   `wsit_push_devices` for that tenant (one tenant can have several phones).
4. The daily reminder cron (`cron/reminders.php`) picks `push` as the first channel and
   `Reminder::sendPush()` sends the same reminder to:
   - browser Web Push subscriptions (`wsit_push_subscriptions`), and
   - Android devices (`wsit_push_devices`, via `Fcm`).
5. Tapping the notification opens the invoice / tenant portal URL from the payload.

Dead tokens (uninstalled app, token rotated) are removed automatically when FCM answers
`UNREGISTERED` / `INVALID_ARGUMENT`, so they never block the fallback to WhatsApp/email.

## 4. Testing

- **From the admin panel:** Settings → Rent reminders → **Send test notification**.
  It reports totals for both browser and Android devices.
- **Debugging on the phone:** `chrome://inspect` with the phone connected shows the
  WebView console (`native_push.js` logs registration errors).
- **No Firebase yet?** Nothing breaks: `Fcm::isConfigured()` is false, so `push` stays
  browser-only exactly as before and the other channels still work.

## 5. Notes & limitations

- The app requires HTTPS on the live site (`server.url` in `capacitor.config.json`).
  To point it at staging, change that URL there (and `allowNavigation`).
- `server.url` hosting means web deploys are instantly reflected in the app — no store
  update needed for content changes. Only native changes (icons, permissions, plugins)
  need a new APK.
- iOS is not configured in this project (the `@capacitor/ios` platform and APNs
  certificates would be added separately).
- The `android/` folder is generated by Capacitor; `npx cap sync android` is safe to run
  after changing `capacitor.config.json` or adding plugins. Keep the hand edits in
  `MainActivity.java`, `AndroidManifest.xml`, `colors.xml`, `ic_launcher_background.xml`
  and the mipmap/drawable icons.
