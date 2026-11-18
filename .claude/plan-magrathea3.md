# Plan: Upgrade to MagratheaPHP 3.0

Agreed with Paulo on 2026-11-15, on branch `update/magratheaphp3`. **Status: planned, no step started.**

Guides (self-contained, followed section by section):
- `/mnt/Rincewind/MagratheaPHP3/docs/mds/migrations/migrate-2.4.0.md` (hop 1)
- `/mnt/Rincewind/MagratheaPHP3/docs/mds/migrations/migrate-3.0.md` (hop 2; ships in `vendor/platypustechnology/magratheaphp/docs/mds/migrations/` after the swap)
- 2.3.x changelog: `/mnt/Rincewind/MagratheaPHP2/src/changelog.md` (`### 2.3.0` … `### 2.3.5`)

---

## 0. Starting point

- Installed: **MagratheaPHP2 2.2.1**. `composer.json` asks for `dev-master`, but the lock file is stuck on an old commit. The 3.0 guide only covers upgrades from 2.3/2.4, so the project inherits every 2.3.x and 2.4.0 change too.
- Bootstrap: `src/api/_inc.php`. AppPath is `src/api`, so configs are expected in `src/configs` (its parent's `configs/`), which matches.
- 7 models, all generated `Base` classes (`Apikey`, `Cronlogs`, `Email`, `Mailpromises`, `Smtp`, `Source`, `Templates`), plus `User`/`UsersControl`, which extend the framework's `AdminUser`/`AdminUserControl`.
- Every field type is valid in 3.0. `dbAlias`, `$autoload` joins and `lazyload` relations still exist in 3.0 (checked in the source).
- `database/contacts.sql` already follows the 3.0 timestamp contract (`TIMESTAMP DEFAULT CURRENT_TIMESTAMP`, plus `ON UPDATE` on `updated_at`).
- Already on this branch but not in `src/changelog.md` and with no version bump (Paulo's call 2026-11-18: log them in the migration release, version decided then):
  - **fix:** template placeholders with hyphens (`{{presunto-01}}`) were skipped, so they were missing from the var map and sent literally. Names now accept letters, digits, `_` and `-` (`Templates::VAR_PATTERN` + admin `TEMPLATE_VAR_REGEX`).
  - **security:** removed `src/api/config_test.php` (it showed the full config, including the DB password, JWT key and cron secret, to any visitor).
  - **cleanup:** removed the dead `src/api/setup.php` (it started with `die;`).

## 1. Decisions

| Question | Decision |
|---|---|
| One hop or two? | **Two hops**: 2.2.1 → 2.4, test, then 2.4 → 3.0. |
| API errors now return real 4xx/5xx statuses (2.4 #16), and external callers are unknown | **Accept and document.** Don't force the old always-200 behavior back in. Known callers: turbopod, recriandomagia and guia.lol already handle it. The Caprese WP theme (`file_get_contents`) gets an empty body on a 4xx. Optional fix in its repo: `'ignore_errors' => true`. |
| MySQL session timezone sync (2.4 #34) | **Keep it on everywhere.** Never set `db_sync_timezone = false`. `TIMESTAMP` columns read back in America/Sao_Paulo, which fixes the clock mismatch with the `DATETIME` columns PHP writes. No data changes. Paulo checks each instance. |
| `$strictTypes` (M9) | **Strict, the 3.0 default: no `false` pin.** Paulo handles external consumers. In this repo, PHP and Angular already accept native types, and `openapi.yaml` already documents int/boolean. |
| Inactive admin users locked out (M1) | No check needed. Recovery: `UPDATE _magrathea_users SET active = 1 WHERE email = '…'`. |
| Magrathea admin custom pages | Delete the dead and duplicated pages, migrate only the ones that exist nowhere else (see 2.5, 2.6 and 3.6). |
| `config_test.php` / `setup.php` | **Deleted.** `config_test.php` printed the whole config (db password, jwt key, cron secret) to any visitor. It's removed in commit `d0ab306` on `fix/remove-config-test` (from `master`, **not pushed yet**). After merging: check the access logs per instance, and change the secrets wherever it was hit. `setup.php` (dead, `die;` first line) is deleted and staged here. |
| Backups / staging / API snapshots | **Paulo does them** on every instance update. |
| Composer | Pin `magratheaphp2: ^2.4` (hop 1), then `magratheaphp: ^3.0` (hop 2). Remove `codeception/codeception` (unused). |
| Merge the Base classes into single classes? | **No**, not in this migration. |

## 2. Hop 1: 2.2.1 → 2.4

### 2.1 Composer
- `src/composer.json`: `platypustechnology/magratheaphp2` from `dev-master` to `^2.4`; remove `codeception/codeception`.
- Update inside Docker; confirm `vendor/platypustechnology/magratheaphp2/src/version` says `2.4.x`.

### 2.2 Bootstrap and entry points
- `src/api/_inc.php`:
  - `require __DIR__."/../vendor/autoload.php"` (today it's relative to the current folder, so it breaks outside `src/api`);
  - remove the `try/catch` + `p_r($ex)`: the bootstrap neither prints nor catches;
  - keep the `debug` config key that chooses `Debug()`/`Prod()`.
- `src/api/magrathea.php` and `src/api/index.php`: catch `\Throwable`, `error_log()` it, answer a plain 500. Never print the exception.
- `process_email.php` forces `->Dev()`: check whether that's intended in production.

### 2.3 Config (`src/configs/magrathea.conf.sample`; each instance's real config by hand)
- `use_environment = "default"` names a section that doesn't exist: change it to `"dev"`.
- Remove `time_zone` from `[general]` (it's ignored; `timezone` in each section is the real key).
- `backup_path` → `backups_path`.
- `[production]`: fill in `logs_path`, add `cache_path` and `backups_path`.
- No `db_sync_timezone` anywhere.

### 2.4 Removed / unsafe query helpers
- `CronlogsControl.php:42`: `Query::Clean($before)` → `Database::Instance()->Escape($before)`.
- `TemplatesControl.php:24`: drop `Query::Clean()`. It's inside an array `Where()`, which already escapes, so names containing `'` or `\` currently never match.

### 2.5 Admin pruning
- Delete `features/Users/UsersAdmin.php` and `features/Users/admin/*.php` (not loaded). Keep `User` and `UsersControl`.
- Delete `features/version/VersionAdmin.php` (not loaded). Keep `VersionApi`.
- Delete `magrathea-admin/CronlogsAdmin.php` and `magrathea-admin/cronlogs/` (the Angular admin covers them). Remove the feature and its menu item from `ContactsAdmin`.
- `ApikeyAdmin`: drop its custom `List`/`Form`/`Create` views and `features/Apikey/admin/*.php`, and keep it as a plain `AdminCrudObject`.
- Clean up the commented-out code in `ContactsAdmin` that points at the removed features.

### 2.6 Audit the remaining custom admin pages (2.4 #46, #48)
For `EmailAdmin` (+ `features/Email/admin/*.php`), `DebugAdmin` (+ `magrathea-admin/debug/`) and `CrontabAdmin` (+ `magrathea-admin/cron/`):
- **#46:** `Table()` and the form elements now escape their values. Move any HTML in row values (links, buttons) into callable columns, and stop escaping values before passing them in.
- **#48:** admin URLs only reach the feature's own actions. Every action that writes (`AddMail`, `SendMail`, `AbortMail`, `ChangeStatus`, `SendSMTP`, `Send`, `Save`, `Delete`, debug sends) must refuse GET, and its callers must send POST.
- `CorsAdmin` stays as it is until 3.5.

### 2.7 The 2.3.x and 2.4.0 items without their own step
- **2.3.1:** a custom `HasPermission()` also runs for feature actions and subpages. Check the overrides in `SourceAdmin`, `ApikeyAdmin` and `UsersAdmin` (`HasEditPermission`).
- **2.3.5 / 2.4 #17:** an expired or invalid JWT answers 401 (code `4010` when expired); a missing token is 401. Check how the Angular admin handles 401.
- **#23** (`Update()` writes only changed fields): check that code doesn't use `LoadObjectFromTableRow()` for input, and that nothing relies on plain assignments made after `Set()` (see the dirtyValues memory).
- **#25:** an empty string sent to an int/boolean field writes `NULL`. Watch the `tinyint NOT NULL` flags: `apikey.simulate`/`active`, `smtp.tls_encrypt`, `templates.active`, `mail_promises.processed`. Test unticking each checkbox in the Magrathea CRUD forms.
- **#27/#28:** failed writes throw `MagratheaDBException`. Remove any `if(!$obj->Insert())`-style checks.
- **#35:** check for duplicate class basenames across the code folders.

### 2.8 Verify and document
- Live tests: `docker exec -w /var/www/html/api magrathea-contacts php tests/test_templates.php` (also `test_promises.php`, `test_add_api.php`).
- Click through `magrathea.php`: login, each CRUD list/form/save, Email/Debug/Crontab pages.
- Angular admin: main screens; trigger one 4xx and confirm the toast shows.
- `src/changelog.md` entry: errors return real HTTP statuses. Update the error contract in `src/openapi.yaml` (and its copies in `app-admin/public/` and `src/api/admin/`) and in `~/.claude/skills/magrathea-contacts-api/SKILL.md`.
- Commit hop 1 (with the staged `setup.php` deletion).

## 3. Hop 2: 2.4 → 3.0

### 3.1 Composer (section 2 of the guide)
- `composer require "platypustechnology/magratheaphp:^3.0"`, then `composer remove platypustechnology/magratheaphp2`.
- Add `"extra": { "magrathea": { "bootstrap": "api/_inc.php" } }` to `src/composer.json` (M24), so `vendor/bin/magrathea` finds the bootstrap.

### 3.2 Rename (M2)
- `Magrathea2` → `Magrathea` in all PHP files (≈93), with a plain text substitution.
- Review the non-PHP hits one by one: `src/openapi.yaml`, `app-admin/public/openapi.yaml`, `src/api/admin/openapi.yaml` (`app-admin/dist` is build output and gets regenerated).
- `docker-compose.yml:27`: the commented dev mount points at `vendor/platypustechnology/magratheaphp2`.
- `composer dump-autoload`; both searches (`Magrathea2`, `magratheaphp2`) come back empty.

### 3.3 Generator leftovers (M3, M6)
- Delete `src/configs/magrathea_objects.conf` and `magrathea_objects.conf2`.
- Strip the 3-line `FILE GENERATED BY MAGRATHEA` header from the 14 Base files.
- Remove `implements iMagratheaModel` and its `use` line from the 7 Base models.
- Remove the commented `GetItem("objects")` line in `ContactsAdmin`.

### 3.4 Bootstrap on 3.0 (M5)
- `_inc.php`:
  - `MinVersion("3.0.0")`;
  - `AddCodeFolder(__DIR__."/…")` → `AddRootCodeFolder("api", "api/controls", "features/Authorization", "features/Users", "magrathea-admin", "features/version")`;
  - add `->Connect()` after `Load()`. It doesn't open a connection until the first query, so `cron.php` still touches no database when nothing is due.
- Remove every `StartDB()` call: `cron.php`, `process_email.php`, `process_promises.php`, `tests/*.php` (5).

### 3.5 CORS (M29)
- `api/api.php`: replace the hand-rolled reader of `configs/cors-origins.txt` with `$this->AllowFromFile()`.
- `ContactsAdmin`: replace `CorsAdmin` with `$this->LoadCors()`; delete `magrathea-admin/CorsAdmin.php` and `magrathea-admin/cors/`.

### 3.6 CSRF on the custom admin pages
- 3.0 rejects any authenticated admin POST without a CSRF token. In `EmailAdmin`, `DebugAdmin` and `CrontabAdmin`, every raw `<form>` and every AJAX call that skips `ajax()`/`callAction()`/`callFeature()` needs `AdminCsrf::Instance()->GetToken()` (hidden `magrathea_csrf_token` field or `X-Magrathea-CSRF-Token` header).

### 3.7 Admin class
- `ContactsAdmin::Auth()` returns `!empty($user->id)` instead of `parent::Auth($user)`. Check it still makes sense with 3.0's login (inactive users, session keeping only the user id).
- `SetFeatures()` calls `parent::SetFeatures()` first ✓; `BuildMenu()` ends with `GetLogoutMenuItem()` ✓.

### 3.8 Verify and document
- `vendor/bin/magrathea check` and `vendor/bin/magrathea models:verify`: no ERROR.
- Live tests, a `magrathea.php` pass (login, CRUD, Database section), an Angular admin pass, `GET /health-check`.
- Create a record through the API, wait over 1s, update it: `created_at` stays and `updated_at` changes.
- Logs show no `Unknown field type`, `Call to undefined method`, `Class … not found`, `Access level`.
- `src/changelog.md` entry: native JSON types (`"42"` → `42`, `"1"` → `true`); `created_at`/`updated_at` are `null` in responses right after create/update unless reloaded.
- `CLAUDE.md`: point at `vendor/platypustechnology/magratheaphp/skills.MD` and `docs/mds/index.md`, and replace the "MagratheaPHP2" mentions.

## 4. Per-instance checklist (Paulo, on every deploy)

1. Back up the database.
2. Merge and pull `fix/remove-config-test` first (independent of the migration); check the access logs for `/config_test.php`, and change `db_pass`/`jwt_key`/`cron_secret` if it was hit.
3. Update `magrathea.conf` by hand (2.3): `backups_path`, production paths, no `time_zone`, no `bootstrap_unlocked` outside `[dev]`.
4. After deploying hop 1: `SELECT NOW(), @@session.time_zone` matches PHP's time.
5. After deploying hop 2: `vendor/bin/magrathea check` + `models:verify`. Apply the ALTERs it suggests for timestamp drift (they're shown, never run).
6. Optional: `SHOW CREATE TABLE _magrathea_users`; if `last_login` has `ON UPDATE CURRENT_TIMESTAMP`, `ALTER TABLE _magrathea_users MODIFY last_login TIMESTAMP NULL DEFAULT NULL;`. Delete the `_magrathea_config` rows `code_path`, `code_structure`, `code_namespace`.
7. Expect every admin to log in again, and `created_at` values to look shifted by the server/Sao_Paulo offset (a correction, not a data change).
