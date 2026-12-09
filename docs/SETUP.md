<p align="center"><img src="images/logo-banner.png" alt="Spend n Worth" width="640"></p>

# Spend n Worth — setup and maintenance

This guide is for whoever installs and runs the app. For how to use it, see the [user guide](README.md). For the backend's endpoints, see the [API reference](API.md).

## Contents

- [How the app is built](#how-the-app-is-built)
- [Requirements](#requirements)
- [Installing on a web host](#installing-on-a-web-host)
- [Running it on your own computer](#running-it-on-your-own-computer)
- [Configuration](#configuration)
- [Managing accounts](#managing-accounts)
- [Managing spend types](#managing-spend-types)
- [Deploying updates](#deploying-updates)
- [Testing](#testing)
- [Keeping the credentials out of git](#keeping-the-credentials-out-of-git)
- [Troubleshooting](#troubleshooting)
- [How it works](#how-it-works)

## How the app is built

The app has two parts, in two folders:

- **`frontend/`** is the part that runs in the browser: plain HTML pages, one CSS file and a few JavaScript files. There is no PHP in it, and it holds no data. Each page asks the backend for what it shows, and sends the backend what you save.
- **`backend/`** is the API, written in PHP. Its only public file, `backend/index.php`, takes every request and hands it to one method of the controller (`backend/Controller.php`). It always answers in JSON. It is also the only part that talks to the database.

The `.htaccess` file at the top of the project makes the site's root address serve the frontend, so the pages are at `https://<your-domain>/`, `/login.html` and `/networth.html`. The API is at `https://<your-domain>/backend/index.php`.

## Requirements

- **PHP 7.4 or newer** with the PDO MySQL extension (tested on PHP 8.3).
- **MySQL or MariaDB** (tested on MariaDB 10.11, including MySQL's strict `ONLY_FULL_GROUP_BY` mode).
- **Apache** with `.htaccess` files enabled and:
  - **mod_rewrite**, required: it serves the frontend at the site root and forces HTTPS;
  - **mod_headers**, optional: it adds the security headers to the pages (the API sends its own).

  With another web server, set up the same rules yourself (see [Web server rules](#web-server-rules-htaccess)).
- **An HTTPS certificate** for the site's domain.
- **Internet access for the browser**: the pages load Bootstrap 3.4.1, jQuery 3.7.1 and Google Charts from public CDNs.

## Installing on a web host

These steps suit a typical shared host with phpMyAdmin and FTP.

1. **Create a database** and a database user in the hosting control panel. Note the server name, database name, user name and password. On many hosts the server isn't `localhost` but something like `sql123.example.com`.
2. **Create the tables.** In phpMyAdmin, open the database, choose **Import** and upload `backend/schema.sql`. From a command line instead:
   ```sh
   mysql -h <server> -u <user> -p <database> < backend/schema.sql
   ```
3. **Add the spend types** people will choose from:
   ```sql
   INSERT INTO spendtype(name) VALUES ('Grocery'), ('Restaurant'), ('Office Commute'), ('Medicine');
   ```
4. **Create your login.** The database stores only a hash of your password, never the password itself. Make the hash on your own computer, then insert your email with it (see [Managing accounts](#managing-accounts)):
   ```sh
   php tools/hash-password.php
   ```
   ```sql
   INSERT INTO users(email, pwd) VALUES ('you@example.com', '<the hash>');
   ```
5. **Fill in the credentials.** Copy `backend/.env.example` to `backend/.env` and replace the `REPLACE_WITH_…` values with the details from step 1. See [The .env file](#the-env-file).
6. **Set your domain.** Line 5 of `.htaccess` redirects every plain-HTTP visit to `https://mona.zya.me`. Change it to your own domain.
7. **Upload** to the site's web folder (`htdocs` or `public_html`), preferably over FTP with TLS (FTPS), keeping the folders:
   ```
   .htaccess
   frontend/   index.html  login.html  networth.html  favicon.ico
               css/app.css
               js/api.js  js/login.js  js/spendings.js  js/networth.js
               images/logo.png  images/icon-192.png  images/apple-touch-icon.png
   backend/    .htaccess  .env  index.php  Controller.php  bootstrap.php  config.php
   ```
   Don't upload `docs/`, `tests/`, `tools/`, `dev-router.php`, `backend/.env.example`, `backend/schema.sql` or `.gitignore`: the site doesn't need them. Never upload `.git/`, which holds the whole history.
8. **Log in** at `https://<your-domain>/`.

## Running it on your own computer

1. Install PHP and MySQL or MariaDB, then do steps 1–5 above against your local database (`DB_HOST=127.0.0.1`).
2. From the project folder, start PHP's built-in web server with the development router:
   ```sh
   php -S 127.0.0.1:8000 dev-router.php
   ```
3. Open <http://127.0.0.1:8000/>.

PHP's built-in server ignores `.htaccess`, so `dev-router.php` does its job: the site root serves `frontend/`, the API runs from `backend/index.php`, the old `/index.php` and `/networth.php` addresses redirect, and nothing else is served (not even `backend/.env`). It doesn't use HTTPS, so use it only on your own computer, never for a public site.

## Configuration

### The .env file

`backend/.env` holds the database credentials. It is git-ignored, and `backend/.htaccess` stops the web server from serving it.

| Setting | Meaning |
|---|---|
| `DB_HOST` | Database server name or IP address. |
| `DB_PORT` | Database port. Defaults to `3306`. |
| `DB_NAME` | Database name. |
| `DB_USER` | Database user. |
| `DB_PASS` | Database password. May be empty for a local database with no password. |

The format rules:

- One `KEY=value` per line. Everything after the first `=` is the value, so a password may contain `=`, `#` or spaces.
- Lines starting with `#` are comments.
- Quotes around a value are removed, and an `export ` prefix is allowed.
- Files saved in Windows Notepad (with a byte-order mark or Windows line endings) work too.

Real environment variables with the same names win over `.env`, for hosts that let you set them.

### config.php

`backend/config.php` holds the settings that aren't secret. It is committed to git.

| Setting | Default | Meaning |
|---|---|---|
| `session_idle_timeout` | `7200` | Seconds without activity before automatic logout (2 hours). |
| `session_absolute_timeout` | `43200` | Seconds after login before automatic logout, even if active (12 hours). |
| `login_window_seconds` | `900` | Period over which failed logins are counted (15 minutes). |
| `login_max_attempts_per_ip` | `10` | Failed logins allowed from one IP address in that period. |
| `login_max_attempts_per_account` | `5` | Failed logins allowed for one email from one IP address in that period. |
| `unlock_seconds` | `300` | Seconds the amounts on the Spendings and Net Worth pages stay shown after the password is entered (5 minutes). |
| `debug` | `false` | `true` adds the full error details to the API's error answers (a `detail` field, visible in the browser's developer tools). Turn it on only briefly to find a problem, never on a live site for long. |

## Managing accounts

There is no sign-up or change-password page, so accounts are managed in the database, for example in phpMyAdmin's **SQL** tab.

**Passwords are stored only as hashes.** The `pwd` column must hold a hash, never the password itself: an account whose `pwd` isn't a hash can't log in. Make the hash on your own computer with PHP, from the project folder (on Windows, PHP in WSL works):
```sh
php tools/hash-password.php
```
Type the password twice; it doesn't show as you type. The script prints a hash starting with `$2y$`. Put it in the SQL below in place of `<hash>`. Only the hash reaches the database; the password itself is never stored anywhere.

**Add an account.** Choose a temporary password, make its hash, and insert the email with the hash. Give the person the password itself separately.
```sql
INSERT INTO users(email, pwd) VALUES ('friend@example.com', '<hash>');
```

**Reset a password.** Make the hash of a new password, then:
```sql
UPDATE users SET pwd = '<hash>' WHERE email = 'friend@example.com';
```

**Find passwords stored as plain text.** Every email this lists can't log in until its password is reset as above:
```sql
SELECT email FROM users WHERE pwd NOT LIKE '$2y$%';
```

**Unlock an account** paused after too many failed logins, instead of waiting 15 minutes:
```sql
DELETE FROM login_attempts WHERE email = 'friend@example.com';
```

**Change an account's email.** Their spends and net worth move with it. They need to log out and back in afterwards.
```sql
UPDATE users SET email = 'new@example.com' WHERE email = 'old@example.com';
```

**Remove an account.** ⚠ This also deletes all of that account's spends and net worth entries.
```sql
DELETE FROM users WHERE email = 'friend@example.com';
```

## Managing spend types

Spend types are shared by every account. The **Type of spend** list shows them in alphabetical order.

**Add a type:**
```sql
INSERT INTO spendtype(name) VALUES ('Fuel');
```

**Rename a type.** Existing spends follow the new name.
```sql
UPDATE spendtype SET name = 'Groceries' WHERE name = 'Grocery';
```

**Delete a type.** ⚠ Deleting a type also deletes every spend of that type, for every account. Move those spends to another type first:
```sql
UPDATE spendrecords SET spendtype = 'Miscellaneous' WHERE spendtype = 'Random';
DELETE FROM spendtype WHERE name = 'Random';
```

## Deploying updates

- **Code changes:** upload the files you changed to the same place, keeping the folders. A change to an endpoint usually touches both `backend/` and `frontend/js/`, so upload both together.
- **`backend/.env`:** it stays on the server between updates. Upload it again only when the database credentials change.
- **New tables:** if a change adds a table to `backend/schema.sql`, run that `CREATE TABLE` in phpMyAdmin too. The exception is `login_attempts`, which the app creates itself if it is missing.
- **Updating from a version that accepted plain-text passwords** (before December 2026): those versions replaced a plain-text password with a hash at that person's next login. This one refuses it instead. Before uploading, run the plain-text check in [Managing accounts](#managing-accounts) and reset every password it lists.
- **Updating from a version with expense distribution days** (before December 2026): spends that had 2 or more distribution days become ordinary spends, so they now show in the Spend Summary, the pie chart and Spend Details on their date. After uploading the new files (not before, or the old pages fail), remove the old table:
  ```sql
  DROP TABLE IF EXISTS spendrecordsperiod;
  ```
- **Browsers pick up changes straight away:** `.htaccess` tells them to check for a newer copy of the pages, styles and scripts on every visit.
- **Check afterwards:** open the site and log in. Then confirm that `https://<your-domain>/backend/.env` and `https://<your-domain>/backend/config.php` show an error, not their contents.

### Moving from the single-folder version

Before the frontend/backend split, every PHP file sat at the top of the web folder. To move a site over:

1. Upload `frontend/` and `backend/` first (with `backend/.env`). The old site keeps working meanwhile.
2. Upload the new top-level `.htaccess`. From now on the site serves the new frontend.
3. Delete the old files from the top of the web folder: `.env`, `bootstrap.php`, `config.php`, `index.php`, `library.php`, `login.php`, `login_process.php`, `logout.php`, `display.php`, `networth.php`, `handle_networth.php`, `save_spend_record.php`, `discard_spend_record.php`, `spendrecords.php`, `dailytotalspends.php` and `spends.sql.txt`.

Bookmarks to the old `/index.php` and `/networth.php` still work: they redirect to the new pages. People who were logged in stay logged in.

## Testing

`tests/api-test.sh` checks the whole backend and the site rules from the outside, with about 230 checks. It covers:

- every endpoint;
- login, password hashes (a plain-text password never works) and login throttling;
- `tools/hash-password.php`;
- the password that shows the amounts;
- sessions and their time limits;
- CSRF tokens;
- input validation and every error message;
- that no account can see or change another's data;
- which files the web server will and won't serve.

It needs bash, curl, jq and the `mariadb` (or `mysql`) command-line client, plus PHP to test `tools/hash-password.php` (skipped without it), plus a running copy of the app, for example with `dev-router.php`. That copy must use a **throwaway database**: the script empties the database and loads `backend/schema.sql` into it. For that reason it refuses to run unless the database name contains `test`.

```sh
BASE_URL=http://127.0.0.1:8000 \
DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=spend_test DB_USER=me DB_PASS=secret \
SESSION_DIR=/path/to/php/sessions \
tests/api-test.sh
```

`SESSION_DIR`, PHP's session folder, is optional. With it, the script also tests that sessions expire. Add `INSECURE=1` to test a local HTTPS server with a self-signed certificate. The script prints `PASS` or `FAIL` for each check, and it exits with status 0 only when everything passes.

## Keeping the credentials out of git

- `.gitignore` excludes `.env` and any other `.env.*` file, in any folder. Only the `backend/.env.example` template, which holds placeholders, is committed.
- Never force-add the file with `git add -f backend/.env`.
- If a password ever reaches a commit that has been pushed, change the password. Removing it from history afterwards isn't enough, because copies may already exist.

To make git refuse such commits on your computer, save this as `.git/hooks/pre-commit` in your copy of the repository and make it executable (`chmod +x .git/hooks/pre-commit`). It blocks any commit that adds a `.env` file, or that contains the `DB_PASS` value from your `backend/.env` anywhere:

```sh
#!/bin/sh
# Block commits that would put the database credentials into git.
fail=0
bad=$(git diff --cached --name-only --diff-filter=ACMR | grep -E '(^|/)\.env(\..*)?$' | grep -vE '(^|/)\.env\.example$')
if [ -n "$bad" ]; then
  echo "pre-commit: refusing to commit credential file(s):"; echo "$bad"; fail=1
fi
for env in backend/.env .env; do
  [ -f "$env" ] || continue
  pass=$(sed -n 's/^[[:space:]]*\(export[[:space:]]\{1,\}\)\{0,1\}DB_PASS[[:space:]]*=[[:space:]]*//p' "$env" | tail -n 1 | tr -d '\r' | sed "s/^[\"']//; s/[\"']\$//")
  if [ -n "$pass" ] && git grep --cached -q -F -e "$pass" -- .; then
    echo "pre-commit: the database password from $env appears in:"; git grep --cached -l -F -e "$pass" -- .; fail=1
  fi
done
if [ "$fail" != 0 ]; then
  echo "Commit blocked. Unstage with: git restore --staged <file>"; exit 1
fi
```

Git hooks aren't pushed to GitHub, so set this up again on each computer you work from.

## Troubleshooting

| What you see | Likely cause and fix |
|---|---|
| **DB_HOST is not set. Copy backend/.env.example to backend/.env and fill in your database details.** (or DB_NAME, DB_USER, DB_PASS) | `backend/.env` is missing from the server, still has the `REPLACE_WITH_…` placeholders, or has a misspelt setting name. |
| **Cannot reach the database right now. Please try again later.** | A wrong server, name, user or password in `backend/.env`, or the database server is down. The PHP error log has the reason, on a line starting `[spend_n_worth] Database connection failed:`. |
| **config.php is missing.** | Upload `backend/config.php`. |
| **Something went wrong. Please try again.** | An unexpected error. The PHP error log has the details on a line starting `[spend_n_worth]`. Or set `'debug' => true` in `backend/config.php` briefly and read the `detail` field of the failing request in the browser's developer tools (Network tab). |
| **Cannot reach the server. Check your connection and try again.** | The browser couldn't reach the API at all: the device is offline, or the site is down. |
| **Unknown endpoint.** | The frontend and backend are from different versions. Upload both folders again. |
| The site root shows **Not Found**, but `/frontend/` works | The top-level `.htaccess` is missing, or the host doesn't allow mod_rewrite in `.htaccess` files. |
| A page stays blank | JavaScript is turned off, or a script didn't load. Check the browser's developer tools (Console tab). |
| The **Type of spend** list is empty | The `spendtype` table has no rows. See [Managing spend types](#managing-spend-types). |
| A new account can't log in | Its `pwd` must be a hash from `tools/hash-password.php`, not the password itself. If it isn't, the PHP error log has a line starting `[spend_n_worth] The password stored for`: reset the password as in [Managing accounts](#managing-accounts). Also check the email is exactly as inserted. If logins are paused, see [Unlock an account](#managing-accounts). |
| A page shows PHP code, or downloads a file | PHP isn't enabled for the folder. Check the hosting settings. |
| `backend/.env` or `backend/config.php` can be opened in a browser | `backend/.htaccess` is missing, or the server ignores it. Upload it, or ask the host to enable `.htaccess` files (AllowOverride). |
| **This page has expired. Refresh the page and try again.** on every change | The browser is blocking the session cookie. Allow cookies for the site, and use the same address (`https://`, same domain) every time. |

## How it works

### Files

| File | Purpose |
|---|---|
| `.htaccess` | The HTTPS redirect, serving the frontend at the site root, redirecting the old page addresses, blocking private files, and the pages' security headers. |
| `frontend/index.html` | The Spendings page. |
| `frontend/login.html` | The login page. |
| `frontend/networth.html` | The Net Worth page. |
| `frontend/css/app.css` | The dark theme, on top of Bootstrap 3. |
| `frontend/images/logo.png` | The Spend n Worth logo at the top left of the Spendings and Net Worth pages. Its lettering is light, for a dark background. |
| `frontend/favicon.ico`, `frontend/images/icon-192.png`, `frontend/images/apple-touch-icon.png` | The श्री icon: in browser tabs and bookmarks, and on a phone's home screen. |
| `frontend/js/api.js` | Shared by every page: calls the API, sends the CSRF token, goes to the login page when the session ends, and small helpers for building tables safely and formatting amounts, and the Show numbers / Hide numbers button, with its password popup, used on both pages. |
| `frontend/js/login.js` | The login page's script. |
| `frontend/js/spendings.js` | The Spendings page's script: the spend form and the amount box, the date range, the summary and pie chart, the details and discarding, and the daily and weekday totals. |
| `frontend/js/networth.js` | The Net Worth page's script: the list, adding, editing and deleting. |
| `backend/index.php` | The API's only public file. Matches each request to a route, checks the login and the CSRF token, calls the controller and sends back JSON. |
| `backend/Controller.php` | One method per endpoint: login, logout, spends, totals and net worth. See the [API reference](API.md). |
| `backend/bootstrap.php` | Shared by the backend: reads the settings and `.env`, sends JSON and the security headers, starts the session, and provides the database connection, login checks, CSRF tokens and input checks. |
| `backend/config.php` | Settings that aren't secret. |
| `backend/.env` / `backend/.env.example` | The database credentials (git-ignored) and their template. |
| `backend/.htaccess` | Lets the web server serve only `backend/index.php` from that folder. |
| `backend/schema.sql` | The database tables. |
| `dev-router.php` | For running the app with PHP's built-in server on your own computer. Never uploaded. |
| `tests/api-test.sh` | The API and site tests. See [Testing](#testing). |
| `tools/hash-password.php` | Prints the hash of a password, for adding an account or resetting a password. See [Managing accounts](#managing-accounts). Run on your own computer, never uploaded. |
| `docs/` | This documentation: the Markdown files, and the same pages with a dark theme (`index.html`, `setup.html`, `api.html`) to open in any browser. After editing the Markdown, rebuild them with `node docs/build-html.js`. `docs/images/` holds the screenshots, the logo (`logo.png`, and `logo-banner.png`, the logo on a dark panel so it reads on GitHub's light theme too) and the favicon. |

### How a page works

1. The browser loads a page from `frontend/`, for example `/` (the Spendings page). The page starts hidden.
2. Its script asks the API for the session (`GET session`). If nobody is logged in, it goes to the login page. Otherwise it shows the page with your email, and keeps the session's CSRF token.
3. The page loads its data with `GET` requests, such as the spend types and the summary for today, and builds the tables from the JSON answers.
4. Saving, discarding, deleting and logging out are `POST` requests with a JSON body and the token in an `X-CSRF-Token` header.
5. If any request answers 401 (not logged in, or the session expired), the page goes to the login page, which shows the reason once.

### Database tables

| Table | Holds |
|---|---|
| `users` | One row per account: email (the key) and password hash. |
| `spendtype` | The spend categories, shared by all accounts. |
| `spendrecords` | One row per spend: when, type, description, amount, account. A discarded spend has amount 0 and description "discarded". |
| `networth` | One row per asset or debt: name, amount, account. |
| `networthyield` | The yield percent for each `networth` row. |
| `login_attempts` | Recent failed logins, for throttling. Rows older than a day are removed. The app creates this table if it is missing. |

Deleting an account deletes its spends and net worth rows. Deleting a spend type deletes its spends, and renaming one renames them.

### Security measures

- **Passwords** are stored only as hashes made with PHP's `password_hash` (bcrypt). A `pwd` value that isn't a hash never matches, so a password typed into the database as plain text can't be used to log in. A hash made with older settings is replaced at the next login. Unknown emails, and accounts without a hash, take as long to check as real ones, so response times don't reveal which emails exist.
- **Login throttling** counts failed attempts per IP address and per email in `login_attempts`, with the limits in `config.php`.
- **Amounts** (spends, totals and net worth) are sent only after the password is entered again on either page (`unlock`), and only for `unlock_seconds`. The unlock is kept in the session, so a new login starts with them hidden. Wrong passwords count in `login_attempts` like failed logins.
- **Sessions** use a cookie (`PEXSESSID`) marked HttpOnly and SameSite=Lax, and Secure over HTTPS. It is sent only to `/backend/`, so the pages themselves never receive it. The session ID changes at login, and the idle and absolute time limits end sessions on the server.
- **CSRF tokens:** every change (`POST`) must carry the session's token in the `X-CSRF-Token` header, and its body must be JSON. Another site can't send either, so it can't make changes in your name. Logout needs the token too.
- **Access control:** every query is limited to the logged-in account, and edits first check that the record belongs to it.
- **No markup injection:** the frontend adds everything from the server as text, never as HTML, so a description such as `<script>…` shows as typed and never runs. The API's JSON also escapes `<`, `>`, `&` and quotes.
- **Input checks:** the backend checks every field (lengths, numbers, dates, that the spend type exists), whatever the browser allowed.
- **Database access** uses prepared statements over a utf8mb4 connection.
- **Errors:** visitors see only a short message, and details go to the PHP error log. A failed database connection is logged without the password.
- **Security headers:**
  - on the pages: `X-Frame-Options: DENY` and a `Content-Security-Policy` with `frame-ancestors 'none'`, so other sites can't frame the app, plus `base-uri`, `form-action` and `object-src` restrictions and `Referrer-Policy: same-origin`;
  - on the API: `Content-Security-Policy: default-src 'none'`, and `Cache-Control: no-store` so answers holding your data aren't cached;
  - on both: `X-Content-Type-Options: nosniff`.
- **HSTS is not sent.** It would make browsers refuse the site if the certificate ever lapsed, which can happen on free hosting. Add it in `.htaccess` once HTTPS is reliably in place.

### Web server rules (.htaccess)

The top-level `.htaccess`:

- redirects every plain-HTTP request to `https://<domain>` (lines 3–10). It also trusts the `X-Forwarded-Proto` and `CF-Visitor` headers, so a host or Cloudflare proxy that handles HTTPS in front of the server doesn't cause a redirect loop;
- redirects the old `/index.php` and `/networth.php` addresses to `/` and `/networth.html`;
- serves the `frontend/` folder at the site root, while `/backend/` stays as it is;
- never serves `.env` and any `.env.*`, `*.sql` and `*.sql.txt`, `*.md`, `*.pdf`, or `.git*` files, in any folder;
- adds the pages' security headers, and tells browsers to check for newer pages, styles and scripts on every visit.

`backend/.htaccess` refuses every file in `backend/` except `index.php`.

Both use Apache 2.4 and Apache 2.2 syntax, so they work on either.

<p align="center"><img src="images/made-in-india.png" alt="Made in India" width="178"></p>
