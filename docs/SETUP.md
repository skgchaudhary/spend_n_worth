# Spend n Worth — setup and maintenance

This guide is for whoever installs and runs the app. For how to use it, see the [user guide](README.md).

## Contents

- [Requirements](#requirements)
- [Installing on a web host](#installing-on-a-web-host)
- [Running it on your own computer](#running-it-on-your-own-computer)
- [Configuration](#configuration)
- [Managing accounts](#managing-accounts)
- [Managing spend types](#managing-spend-types)
- [Deploying updates](#deploying-updates)
- [Keeping the credentials out of git](#keeping-the-credentials-out-of-git)
- [Troubleshooting](#troubleshooting)
- [How it works](#how-it-works)

## Requirements

- **PHP 7.4 or newer** with the PDO MySQL extension (tested on PHP 8.3).
- **MySQL or MariaDB** (tested on MariaDB 10.11).
- **Apache** with `.htaccess` files enabled and mod_rewrite. With another web server, block the same files and force HTTPS yourself (see [.htaccess](#web-server-rules-htaccess)).
- **An HTTPS certificate** for the site's domain.
- **Internet access for the browser**: the pages load Bootstrap 3.4.1, jQuery 3.7.1 and Google Charts from public CDNs.

## Installing on a web host

These steps suit a typical shared host with phpMyAdmin and FTP.

1. **Create a database** and a database user in the hosting control panel. Note the server name, database name, user name and password. On many hosts the server isn't `localhost` but something like `sql123.example.com`.
2. **Create the tables.** In phpMyAdmin, open the database, choose **Import** and upload `spends.sql.txt`. From a command line instead:
   ```sh
   mysql -h <server> -u <user> -p <database> < spends.sql.txt
   ```
3. **Add the spend types** people will choose from:
   ```sql
   INSERT INTO spendtype(name) VALUES ('Grocery'), ('Restaurant'), ('Office Commute'), ('Medicine');
   ```
4. **Create your login** (see [Managing accounts](#managing-accounts)):
   ```sql
   INSERT INTO users(email, pwd) VALUES ('you@example.com', 'choose-a-long-password');
   ```
5. **Fill in the credentials.** Copy `.env.example` to `.env` and replace the `REPLACE_WITH_…` values with the details from step 1. See [The .env file](#the-env-file).
6. **Set your domain.** Line 4 of `.htaccess` redirects every visit to `https://mona.zya.me`. Change it to your own domain.
7. **Upload** these files to the site's web folder (`htdocs` or `public_html`), preferably over FTP with TLS (FTPS):
   ```
   .htaccess  .env  bootstrap.php  config.php  index.php  library.php
   login.php  login_process.php  logout.php  display.php  networth.php
   handle_networth.php  save_spend_record.php  discard_spend_record.php
   spendrecords.php  dailytotalspends.php  spends.sql.txt
   ```
   Don't upload `.git/`, `docs/`, `.env.example` or `.gitignore`: the site doesn't need them. Never upload `.git/`, which holds the whole history.
8. **Log in** at `https://<your-domain>/`. Your password is replaced with a secure hash on this first login.

## Running it on your own computer

1. Install PHP and MySQL or MariaDB, then do steps 1–5 above against your local database (`DB_HOST=127.0.0.1`).
2. From the project folder, start PHP's built-in web server:
   ```sh
   php -S 127.0.0.1:8000
   ```
3. Open <http://127.0.0.1:8000/>.

The built-in server ignores `.htaccess`, so it doesn't redirect to HTTPS or block private files. That's fine on your own computer, but never use it for a public site.

## Configuration

### The .env file

`.env` holds the database credentials. It is git-ignored, and `.htaccess` stops the web server from serving it.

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

Settings that aren't secret. This file is committed to git.

| Setting | Default | Meaning |
|---|---|---|
| `session_idle_timeout` | `7200` | Seconds without activity before automatic logout (2 hours). |
| `session_absolute_timeout` | `43200` | Seconds after login before automatic logout, even if active (12 hours). |
| `login_window_seconds` | `900` | Period over which failed logins are counted (15 minutes). |
| `login_max_attempts_per_ip` | `10` | Failed logins allowed from one IP address in that period. |
| `login_max_attempts_per_account` | `5` | Failed logins allowed for one email from one IP address in that period. |
| `debug` | `false` | `true` shows full error details in the browser. Turn it on only briefly to find a problem, never on a live site for long. |

## Managing accounts

There is no sign-up or change-password page, so accounts are managed in the database, for example in phpMyAdmin's **SQL** tab.

**Add an account.** Insert the email with a temporary password in plain text. The app replaces it with a secure hash the first time that person logs in, so ask them to log in soon.
```sql
INSERT INTO users(email, pwd) VALUES ('friend@example.com', 'a-long-temporary-password');
```

**Reset a password.** This works the same way: the plain text is hashed at the next login.
```sql
UPDATE users SET pwd = 'a-new-temporary-password' WHERE email = 'friend@example.com';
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

- **Code changes:** upload only the files you changed, to the same web folder.
- **`.env`:** it stays on the server between updates. Upload it again only when the database credentials change.
- **New tables:** if a change adds a table to `spends.sql.txt`, run that `CREATE TABLE` in phpMyAdmin too. The exception is `login_attempts`, which the app creates itself if it is missing.
- **Check afterwards:** open the site and log in. Then confirm that `https://<your-domain>/.env` and `https://<your-domain>/config.php` show an error page, not their contents.

## Keeping the credentials out of git

- `.gitignore` excludes `.env` and any other `.env.*` file. Only the `.env.example` template, which holds placeholders, is committed.
- Never force-add the file with `git add -f .env`.
- If a password ever reaches a commit that has been pushed, change the password. Removing it from history afterwards isn't enough, because copies may already exist.

To make git refuse such commits on your computer, save this as `.git/hooks/pre-commit` in your copy of the repository and make it executable (`chmod +x .git/hooks/pre-commit`). It blocks any commit that adds a `.env` file, or that contains the `DB_PASS` value from your `.env` anywhere:

```sh
#!/bin/sh
# Block commits that would put the database credentials into git.
fail=0
bad=$(git diff --cached --name-only --diff-filter=ACMR | grep -E '(^|/)\.env(\..*)?$' | grep -vE '(^|/)\.env\.example$')
if [ -n "$bad" ]; then
  echo "pre-commit: refusing to commit credential file(s):"; echo "$bad"; fail=1
fi
if [ -f .env ]; then
  pass=$(sed -n 's/^[[:space:]]*\(export[[:space:]]\{1,\}\)\{0,1\}DB_PASS[[:space:]]*=[[:space:]]*//p' .env | tail -n 1 | tr -d '\r' | sed "s/^[\"']//; s/[\"']\$//")
  if [ -n "$pass" ] && git grep --cached -q -F -e "$pass" -- .; then
    echo "pre-commit: the database password from .env appears in:"; git grep --cached -l -F -e "$pass" -- .; fail=1
  fi
fi
if [ "$fail" != 0 ]; then
  echo "Commit blocked. Unstage with: git restore --staged <file>"; exit 1
fi
```

Git hooks aren't pushed to GitHub, so set this up again on each computer you work from.

## Troubleshooting

| What you see | Likely cause and fix |
|---|---|
| **DB_HOST is not set. Copy .env.example to .env and fill in your database details.** (or DB_NAME, DB_USER, DB_PASS) | `.env` is missing from the server, still has the `REPLACE_WITH_…` placeholders, or has a misspelt setting name. |
| **Cannot reach the database right now. Please try again later.** | A wrong server, name, user or password in `.env`, or the database server is down. The PHP error log has the reason, on a line starting `[personal_expense] Database connection failed:`. |
| **config.php is missing.** | Upload `config.php`. |
| **Something went wrong. Please try again.** | An unexpected error. The PHP error log has the details on a line starting `[personal_expense]`. Or set `'debug' => true` in `config.php` briefly to see them in the browser. |
| The **Type of spend** list is empty | The `spendtype` table has no rows. See [Managing spend types](#managing-spend-types). |
| A new account can't log in | Check the email is exactly as inserted. If logins are paused, see [Unlock an account](#managing-accounts). |
| The page shows PHP code, or downloads a file | PHP isn't enabled for the folder. Check the hosting settings. |
| `.env` or `config.php` can be opened in a browser | `.htaccess` is missing, or the server ignores it. Upload `.htaccess`, or ask the host to enable `.htaccess` files (AllowOverride). |
| **This form has expired…** on every form | The browser is blocking the session cookie. Allow cookies for the site, and use the same address (`https://`, same domain) every time. |

## How it works

### Files

| File | Purpose |
|---|---|
| `index.php` | The front page. Shows the login form, or the Spendings page when logged in. |
| `login.php` | The login form, shown by `index.php`. |
| `login_process.php` | Checks a login: throttling, the password check, upgrading old plain-text passwords. |
| `logout.php` | Ends the session. Accepts only a form submission with a valid token. |
| `display.php` | The Spendings page, shown by `index.php`. |
| `networth.php` | The Net Worth page. |
| `library.php` | Shared page head: CDN styles and scripts, the dark theme, the form token and the helper for background requests. |
| `bootstrap.php` | Loaded first by every page. Reads the settings and `.env`, starts the session, sends security headers, and provides the database connection, login checks, form tokens, input checks and HTML escaping. |
| `config.php` | Settings that aren't secret. |
| `.env` / `.env.example` | The database credentials (git-ignored) and their template. |
| `save_spend_record.php` | Saves a new spend. |
| `discard_spend_record.php` | Discards a spend (a background request). |
| `spendrecords.php` | The Spend Summary, Spend Details and pie chart data for a date range. |
| `dailytotalspends.php` | The daily and weekday totals. |
| `handle_networth.php` | Lists, saves and deletes net worth entries. |
| `spends.sql.txt` | The database tables. |
| `.htaccess` | The HTTPS redirect and the blocking of private files. |
| `docs/` | This documentation. |

### Database tables

| Table | Holds |
|---|---|
| `users` | One row per account: email (the key) and password hash. |
| `spendtype` | The spend categories, shared by all accounts. |
| `spendrecords` | One row per spend: when, type, description, amount, account. A discarded spend has amount 0 and description "discarded". |
| `spendrecordsperiod` | Distribution days for a spend, stored only when 2 or more. |
| `networth` | One row per asset or debt: name, amount, account. |
| `networthyield` | The yield percent for each `networth` row. |
| `login_attempts` | Recent failed logins, for throttling. Rows older than a day are removed. The app creates this table if it is missing. |

Deleting an account deletes its spends and net worth rows. Deleting a spend type deletes its spends, and renaming one renames them.

### Security measures

- **Passwords** are hashed with PHP's `password_hash`. An old plain-text password is checked once and immediately replaced with a hash. Unknown emails take as long to check as real ones, so response times don't reveal which emails exist.
- **Login throttling** counts failed attempts per IP address and per email in `login_attempts`, with the limits in `config.php`.
- **Sessions** use a cookie (`PEXSESSID`) marked HttpOnly and SameSite=Lax, and Secure over HTTPS, limited to the app's folder. The session ID changes at login, and the idle and absolute time limits end sessions on the server.
- **Form tokens (CSRF):** every form and background change carries a per-session token. Logout, discarding a spend and deleting an asset accept only POST requests with a valid token.
- **Access control:** every query is limited to the logged-in account, and edits first check that the record belongs to it.
- **Output escaping:** everything a user typed is HTML-escaped before display. Values reach the page's scripts through `data-` attributes, never inside script code.
- **Input checks:** the server checks every field (lengths, numbers, dates, that the spend type exists), whatever the browser allowed.
- **Database access** uses prepared statements over a utf8mb4 connection.
- **Errors:** visitors see only a short message, and details go to the PHP error log. A failed database connection is logged without the password.
- **Security headers:**
  - `X-Frame-Options: DENY` and a `Content-Security-Policy` with `frame-ancestors 'none'`, so other sites can't frame the app;
  - `base-uri`, `form-action` and `object-src` restrictions;
  - `X-Content-Type-Options: nosniff`;
  - `Referrer-Policy: same-origin`;
  - `Cache-Control: no-store`, so pages with your data aren't cached.
- **HSTS is not sent.** It would make browsers refuse the site if the certificate ever lapsed, which can happen on free hosting. Add it in `bootstrap.php` once HTTPS is reliably in place.

### Web server rules (.htaccess)

- Every plain-HTTP request is redirected to `https://<domain>` (line 4).
- These files are never served: `.env` and any `.env.*`, `config.php`, `bootstrap.php`, `*.sql` and `*.sql.txt`, `*.md`, `*.pdf`, and `.git*` files.
- The rules use both Apache 2.4 and Apache 2.2 syntax, so they work on either.
