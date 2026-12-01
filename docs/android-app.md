# NordicNode Android app

Native Android app (Kotlin + Jetpack Compose) in `android/`. Danish UI, same
look as the website. Data comes live from the website; nothing is stored on the
phone except the website address and the app's API key (encrypted).

## Sections

| Tab | What it does | API |
|---|---|---|
| **Servere** | Server list with live status, overview with CPU/RAM/disk/network, start/restart/stop/kill, live console (Wings websocket), files (browse, edit text files, new file/folder, rename, delete), backups (create, download, delete), databases (host, user, password), rename, reinstall | `/api/client/*` (same as the website) |
| **Kundeområde** | Wallet balance and transactions, invoices, subscriptions and VPS, notifications, support tickets (list, read, reply, close, create) | `/api/mobile/client/*` |
| **Admin** (only for admins/roles) | Overview (revenue, unpaid, servers, customers, tickets, orders, node capacity), servers (search, open panel, suspend/unsuspend), users, nodes, support tickets (reply with status, internal notes) | `/api/mobile/admin/*` |
| **Konto** | Profile, 2FA status, links to account settings, log out | `/api/mobile/me`, `/api/mobile/auth/logout` |

## Login and security

* `POST /api/mobile/auth/login` with e-mail/username and password. If the account
  has 2FA, the response is `{ requires_2fa, ticket }` and the app calls
  `POST /api/mobile/auth/checkpoint` with the 6-digit code or a recovery code.
  The ticket is valid for 5 minutes; both steps are rate limited.
* A successful login creates a normal **account API key** named
  `NordicNode Android – <device>`. It shows up on the website under
  Account → API and can be revoked there. Logging out in the app deletes it.
* Panel-wide 2FA requirements are respected: the app refuses to sign in an
  account that must have 2FA but does not.
* Admin endpoints use the same role permissions as the website
  (`servers.view`, `servers.manage`, `tickets.manage` …) and every change is
  written to the admin audit log with `source: android`.

## Building

GitHub Actions (`.github/workflows/android.yml`) builds a release APK on every
change under `android/`. On `main` it also publishes a GitHub release
`android-v<version>` with the APK attached. The version lives in `android/VERSION`.

### Signing key (required for updates)

Without a signing key, CI signs with a temporary debug key that changes every
build, so a new APK cannot be installed over an older one. Create a keystore once
and add these repository secrets:

```bash
keytool -genkeypair -keystore nordicnode-release.jks -storetype PKCS12 \
  -alias nordicnode -keyalg RSA -keysize 4096 -validity 10000
base64 -w0 nordicnode-release.jks   # -> NN_ANDROID_KEYSTORE
```

* `NN_ANDROID_KEYSTORE` – the base64 output above
* `NN_ANDROID_KEYSTORE_PASSWORD` – keystore password
* `NN_ANDROID_KEY_ALIAS` – `nordicnode`
* `NN_ANDROID_KEY_PASSWORD` – key password

Keep a backup of the `.jks` file and passwords. If it is lost, users have to
uninstall the app before they can install a version signed with a new key.

Local build: `cd android && ./gradlew assembleDebug` (Android SDK 35, JDK 17).
