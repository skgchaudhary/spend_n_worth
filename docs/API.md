<p align="center"><img src="images/logo-banner.png" alt="Spend n Worth" width="640"></p>

# Spend n Worth — API reference

The backend is a small JSON API that the frontend's pages call. This page describes every endpoint, for anyone changing the app or writing another client. For how the app is put together, see [How the app is built](SETUP.md#how-the-app-is-built) in the setup guide.

## Contents

- [Calling the API](#calling-the-api)
- [Errors](#errors)
- [Session and login](#session-and-login): `session`, `login`, `logout`
- [Spends](#spends): `spend-types`, `spends` (list and record), `spends/discard`
- [Totals](#totals): `totals/daily`, `totals/weekday`
- [Net worth](#net-worth): `networth` (list and save), `networth/delete`
- [Hidden numbers](#hidden-numbers): `unlock`, `lock`
- [Summary table](#summary-table)

## Calling the API

Every endpoint is reached through one address, with the endpoint's name in `route`:

```
GET  /backend/index.php?route=<route>&<parameters>
POST /backend/index.php?route=<route>
```

- **GET** requests read data. Their parameters go in the query string.
- **POST** requests change data. They need:
  - a JSON object as the body, with `Content-Type: application/json`;
  - the session's CSRF token in an `X-CSRF-Token` header (get it from [`session`](#get-session)).
- **Every answer is JSON**, sent with `Cache-Control: no-store`.
- **The session** is a cookie, `PEXSESSID`, set by the backend and limited to `/backend/`. Browsers send it by themselves; other clients must keep it between requests.
- **Endpoints marked "login needed"** answer `401` when nobody is logged in.

For example, recording a spend with `curl`, using a cookie jar and the token from `session`:

```sh
curl -c jar -b jar 'https://<domain>/backend/index.php?route=session'
# → {"loggedIn":false,"email":null,"csrfToken":"9f2c…","message":null}

curl -c jar -b jar -H 'Content-Type: application/json' -H 'X-CSRF-Token: 9f2c…' \
     -d '{"email":"you@example.com","password":"…"}' \
     'https://<domain>/backend/index.php?route=login'
# → {"email":"you@example.com","csrfToken":"41ab…"}   (a new token after login)

curl -c jar -b jar -H 'Content-Type: application/json' -H 'X-CSRF-Token: 41ab…' \
     -d '{"spendtimestamp":"2026-12-05T13:10","spendtype":"Restaurant","description":"Lunch","amount":"450+120.50","days":"0"}' \
     'https://<domain>/backend/index.php?route=spends'
# → {"id":42}
```

## Errors

An error answers with an HTTP error status and a message that is safe to show to the user:

```json
{"error": "Pick a valid From and To date."}
```

| Status | When |
|---|---|
| `400` | A parameter or field is missing or wrong. The message says which, in the words the app shows under its forms. |
| `401` | Not logged in, the session expired, or a failed login. When a session has just expired, the answer also has `"message": "Your session expired. Please log in again."` for the login page. |
| `403` | The `X-CSRF-Token` header is missing or doesn't match the session: "This page has expired. Refresh the page and try again." |
| `404` | An unknown route ("Unknown endpoint."), or an asset that isn't the user's ("Asset not found."). |
| `405` | The route exists, but not with this method. The `Allow` header lists the methods it takes. |
| `415` | A POST whose body isn't sent as JSON. |
| `429` | Logins from this network are paused after too many failures. So is [`unlock`](#post-unlock), whose wrong passwords count as failed logins. |
| `500` | An unexpected error: "Something went wrong. Please try again." With `debug` on in `config.php`, the answer also has a `detail` field. |
| `503` | The database can't be reached: "Cannot reach the database right now. Please try again later." |

The order of checks is: route, then login (`401`), then CSRF token (`403`), then body format (`415`, `400`), then the endpoint's own checks.

## Session and login

### GET session

Who is logged in, and the CSRF token for changes. Every page calls this first. No login needed.

```json
{"loggedIn": true, "email": "you@example.com", "csrfToken": "41ab…", "message": null}
```

- `csrfToken`: 64 hexadecimal characters. It stays the same for the whole session and changes at login.
- `message`: a one-time message for the login page, such as "Your session expired. Please log in again.", or `null`. It is returned once, then cleared.

### POST login

Body: `{"email": "you@example.com", "password": "…"}`. No login needed, but the token from `session` is.

- **200:** `{"email": "you@example.com", "csrfToken": "…"}`. The session ID and the token are new. Use the new token from now on.
- **401** "Invalid email or password." for a wrong password, an unknown email or a malformed email: the message never says which.
- **429** "Too many failed attempts. Try again in 15 minutes." after 5 failures for that email, or 10 for any emails, from the same IP address within 15 minutes. The limits are in `config.php`.

Only a password stored as a hash can log in: an account whose stored password isn't one, such as plain text typed into the database, gets the same 401. A successful login clears that email's failed attempts from that IP address. When someone is already logged in, `login` changes nothing and returns the current email.

### POST logout

Body: `{}`. Login needed. Ends the session on the server and clears the cookie. **200:** `{"ok": true}`.

## Spends

### GET spend-types

The types for the **Type of spend** list, in alphabetical order. Login needed.

```json
{"types": ["Apparels", "Grocery", "Gym Commute", "Restaurant"]}
```

### GET spends

Parameters: `from` and `to`, both dates as `YYYY-MM-DD`. Both days are included. Login needed.

```json
{
  "from": "2026-11-06",
  "to": "2026-12-05",
  "details": [
    {"id": 41, "weekday": "Sat", "when": "2026-12-05 18:30:00", "type": "Supplement",
     "description": "Whey protein 1 kg", "amount": "1899.00"}
  ],
  "summary": [{"type": "Apparels", "amount": 4298}, {"type": "Grocery", "amount": 7036.9}],
  "total": 39173.9,
  "locked": false, "unlockedFor": 287
}
```

- `details`: the spends in the range, newest first. Discarded spends (amount 0) are left out, and so are spends with 2 or more distribution days. `amount` is a string with two decimals, exactly as stored.
- `summary`: the total per type, in alphabetical order. Spends with 2 or more distribution days are left out. A type whose only spends in the range were discarded is listed with `0`.
- `total`: the sum of the summary.
- `locked`, `unlockedFor`: see [Hidden numbers](#hidden-numbers). While the numbers are hidden, every `amount` and the `total` are left out; the rest is the same.
- **400** "Pick a valid From and To date." when either date is missing or isn't a real date.

### POST spends

Records a spend. Login needed.

| Field | Rules | Message when wrong |
|---|---|---|
| `spendtimestamp` | `YYYY-MM-DDTHH:MM`, as a `datetime-local` box sends it. `YYYY-MM-DD HH:MM[:SS]` works too. | Enter when you spent. |
| `description` | 1 to 100 characters after trimming spaces. | Enter a description of up to 100 characters. |
| `amount` | A number with up to 99,999,999.99, or a sum such as `"120+35.50"`, which is added up. Commas and spaces are ignored. No negative amounts. | Enter the amount as a number, e.g. 250 or 120.50. |
| `days` | Optional, default 0. A whole number from 0 to 36500. With 2 or more, the spend is also stored in `spendrecordsperiod`. | Expense distribution days must be a whole number from 0 to 36500. |
| `spendtype` | One of the names from `spend-types`. | Pick a type of spend from the list. |

The fields are checked in that order, and the first problem is reported. Numbers may be sent as JSON numbers or as text. **200:** `{"id": 42}`.

### POST spends/discard

Body: `{"id": 42}`. Login needed. Sets the spend's amount to 0 and its description to "discarded". The row is kept.

- **200:** `{"ok": true}`, also when the id isn't one of the user's spends. Another account's spend never changes.
- **400** "Invalid record." when `id` isn't a positive whole number.

## Totals

### GET totals/daily

Parameter: `limit`, either a number of days from 1 to 36500 or `all`. Login needed.

```json
{"rows": [{"label": "2026-12-05", "amount": 3169.5}, {"label": "2026-12-04", "amount": 1490.75}],
 "total": 4660.25, "average": 2330.13, "locked": false, "unlockedFor": 287}
```

While the numbers are [hidden](#hidden-numbers), the rows have only their `label`, and `total` and `average` are left out: `{"locked": true, "rows": [{"label": "2026-12-05"}, {"label": "2026-12-04"}]}`.

- `rows`: one per day that has spends, newest first, at most `limit` rows.
- **Every spend counts**, including spends with distribution days (in full, on their date) and discarded spends (as 0).
- `average` is the total divided by the number of rows, so days with no spends don't lower it.
- **400** "Invalid limit." for any other `limit`.

### GET totals/weekday

Parameter: `limit`, as above. With at most seven rows, it makes no difference in practice. Login needed.

```json
{"rows": [{"label": "Sunday", "amount": 8989}, {"label": "Saturday", "amount": 5608.5}],
 "total": 39173.9, "average": 5596.27}
```

One row per day of the week that has spends, ordered Sunday, Saturday, Friday … Monday, over every spend the user has. The amounts are hidden in the same way as in `totals/daily`.

## Net worth

### GET networth

Every asset and debt of the user, in the order they were added. Login needed.

The numbers are sent only while they are shown ([Hidden numbers](#hidden-numbers)). Until then the answer has one id per asset (so the page can show a hidden row for each), and no names or totals:

```json
{"locked": true, "assets": [{"id": 2}, {"id": 5}]}
```

Once shown:

```json
{
  "locked": false, "unlockedFor": 287,
  "assets": [
    {"id": 2, "name": "Fixed deposit", "amount": "500000.00", "percent": "7.10", "amortized": 535500},
    {"id": 5, "name": "Car loan", "amount": "-280000.00", "percent": "9.00", "amortized": -305200}
  ],
  "total": 940000, "amortization": 1009450, "profit": 69450
}
```

- `amount` and `percent` are strings with two decimals, exactly as stored. `percent` is `"0.00"` when no yield was saved.
- `amortized` is the amount plus its yield: `amount × (1 + percent / 100)`.
- `total` is the sum of the amounts, `amortization` the sum of the `amortized` values, and `profit` is `amortization − total`.

### POST networth

Adds an asset, or changes one. Login needed.

| Field | Rules | Message when wrong |
|---|---|---|
| `id` | Empty or left out to add. The asset's id to change it. | Asset not found. (404, when the id isn't one of the user's assets) |
| `name` | 1 to 100 characters after trimming spaces. | Enter an asset name of up to 100 characters. |
| `amount` | A number, negative for a debt, up to 99,999,999.99 either way. A sum such as `"500+20"` is added up. | Amount and yield must be numbers. |
| `percent` | The yield, a number that may be negative. Default 0. | Amount and yield must be numbers. |

**200:** `{"id": 7}`, the new or changed asset's id.

### POST networth/delete

Body: `{"id": 7}`. Login needed. Deletes the asset and its yield, permanently.

- **200:** `{"ok": true}`, also when the id isn't one of the user's assets. Another account's asset never changes.
- **400** "Invalid asset." when `id` isn't a positive whole number.

## Hidden numbers

Until the user enters their password, the amounts and totals (and on `networth` the asset names) are left out of [`spends`](#get-spends), [`totals/daily`](#get-totalsdaily), [`totals/weekday`](#get-totalsweekday) and [`networth`](#get-networth), so they can't be read from the pages or their requests. Every one of those answers has:

- `locked`: `true` while the numbers are hidden, `false` while they are shown;
- `unlockedFor`, only while they are shown: the seconds before they are hidden again.

One unlock shows the numbers in all four, for this session only. A new login always starts hidden.

### POST unlock

Body: `{"password": "…"}`, the user's login password. Login needed. Shows the numbers for `unlock_seconds` (5 minutes by default; see [config.php](SETUP.md#configphp)).

- **200:** `{"ok": true, "unlockedFor": 300}`.
- **400** "Enter your password." when `password` is missing, empty, or not text. This isn't counted as a failed attempt.
- **400** "Wrong password." A wrong password counts as a failed login for this email and network, and a correct one clears those failures.
- **429** "Too many failed attempts. Try again in N minutes." when logins are paused (see [Errors](#errors)).

### POST lock

No body needed. Login needed. Hides the numbers again before their time is up.

- **200:** `{"ok": true}`.

## Summary table

| Method | Route | Login | Body or parameters | Answer |
|---|---|---|---|---|
| GET | `session` | no | | `loggedIn`, `email`, `csrfToken`, `message` |
| POST | `login` | no | `email`, `password` | `email`, `csrfToken` |
| POST | `logout` | yes | | `ok` |
| GET | `spend-types` | yes | | `types` |
| GET | `spends` | yes | `from`, `to` | `locked`, `details`, `summary`; while shown also `unlockedFor`, `total` |
| POST | `spends` | yes | `spendtimestamp`, `spendtype`, `description`, `amount`, `days` | `id` |
| POST | `spends/discard` | yes | `id` | `ok` |
| GET | `totals/daily` | yes | `limit` | `locked`, `rows`; while shown also `unlockedFor`, `total`, `average` |
| GET | `totals/weekday` | yes | `limit` | `locked`, `rows`; while shown also `unlockedFor`, `total`, `average` |
| GET | `networth` | yes | | `locked`, `assets`; while shown also `unlockedFor`, `total`, `amortization`, `profit` |
| POST | `networth` | yes | `id`, `name`, `amount`, `percent` | `id` |
| POST | `networth/delete` | yes | `id` | `ok` |
| POST | `unlock` | yes | `password` | `ok`, `unlockedFor` |
| POST | `lock` | yes | | `ok` |

The route table is at the top of `backend/index.php`, and each route's code is the matching method in `backend/Controller.php`.

<p align="center"><img src="images/made-in-india.png" alt="Made in India" width="178"></p>
