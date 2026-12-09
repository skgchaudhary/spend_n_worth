<p align="center"><img src="images/logo-banner.png" alt="Spend n Worth" width="640"></p>

# Spend n Worth — user guide

Spend n Worth is a personal web app for two things:

- **Spendings** — record what you spend, then see it by date range, by type, by day and by weekday.
- **Net Worth** — list what you own and owe, with the yield you expect on each.

Every account sees only its own data. To install the app or add an account, see the [setup guide](SETUP.md).

> The screenshots use made-up demo data. Amounts have no currency symbol, so use whatever currency you like.

## Contents

1. [Logging in](#1-logging-in)
2. [The Spendings page](#2-the-spendings-page)
3. [Recording a spend](#3-recording-a-spend)
4. [Viewing spends for a date range](#4-viewing-spends-for-a-date-range)
5. [Spend details and discarding a spend](#5-spend-details-and-discarding-a-spend)
6. [Daily and weekday totals](#6-daily-and-weekday-totals)
7. [Net Worth](#7-net-worth)
8. [Logging out and sessions](#8-logging-out-and-sessions)
9. [Messages and what they mean](#9-messages-and-what-they-mean)
10. [How your data is protected](#10-how-your-data-is-protected)

---

## 1. Logging in

Open the site. Until you log in, it shows the login page. Enter your email and password, then click **Submit** or press Enter. The cursor starts in the Email box, and your browser can save and fill in your password. If you're already logged in, the site goes straight to the Spendings page.

There is no sign-up page or change-password page: whoever runs the site creates accounts and resets passwords (see [Managing accounts](SETUP.md#managing-accounts) in the setup guide).

![Login page](images/login.png)

- If either the email or the password is wrong, you see **Invalid email or password.** For safety, the message doesn't say which one was wrong.
- After **5 failed attempts on one account**, or **10 on any accounts**, from the same network within 15 minutes, logins from that network are paused, even with the right password:

![Login paused after too many failed attempts](images/login-throttled.png)

Wait for the number of minutes shown, then try again. A successful login clears the earlier failed attempts made on that account from your network.

## 2. The Spendings page

After logging in you land on **Spendings**. From top to bottom:

- **Header** — the Spend n Worth logo on the left (click it to come back to Spendings), "Hello!" with your email in the middle, and the red power button that logs you out on the right.
- **Tabs** — **Spendings** (green, the current page) and **Net Worth**. Click a tab to switch pages.
- **Record a spend** — opens the form for adding a spend.
- **Show numbers** — until you click it and enter your password, the amounts show as dots. See [Showing the numbers](#showing-the-numbers).
- **From / To** — the date range for the summary, the pie chart and the spend details.
- **Spend Summary** and the **My Spendings** pie chart for that range. They load as soon as the page opens, showing today.
- **Daily / Week Day Total Spends** — further down the page.

![Spendings page](images/spendings-page.png)

Whenever the page reloads (after logging in or saving a spend), the date range goes back to today. While a section is fetching, a small loading animation shows in its place.

### Showing the numbers

Both pages keep your amounts private from anyone who sees your screen or uses your device while you are logged in. Until you enter your password, every amount and total shows as dots (••••••), and so does every asset name on Net Worth; the pie chart isn't drawn. Everything else still shows: dates, types, descriptions, and the number of spends and assets.

1. Click **Show numbers**, the full-width button with an eye. On Spendings it is above **From / To**; on Net Worth it is above the table.
2. In the popup that opens, type your password, the one you log in with, and click **Show** or press Enter. To close the popup without showing anything, click **Cancel**, press Esc, or click outside it.

The amounts then show on **both pages** for **5 minutes**, after which they hide again by themselves. To hide them sooner, click **Hide numbers** on either page: the same button, now with the eye crossed out. Logging out hides them too, and every new login starts with them hidden.

A wrong password shows **Wrong password.** in the popup. Wrong passwords count as failed logins, so after 5 of them both showing the numbers and logging in are paused for 15 minutes (see [Logging in](#1-logging-in)).

## 3. Recording a spend

Click **Record a spend** to open the form, and click it again to close it. Fill the form in and click **Submit**.

![Recording a spend, with two amounts added together](images/record-spend.png)

| Field | What to enter |
|---|---|
| **When did you spend?** | Starts at the current date and time in India (IST), whatever your device's time zone. Change it if you are recording an older spend. |
| **Type of spend** | A category from the list, such as Grocery or Restaurant. The list is in alphabetical order, and whoever runs the site sets it up. |
| **Describe a little** | A short note. The box stops at 100 characters. |
| **How much did you spend?** | The amount. See the rules below. |
| **Expense distribution days** | Optional, and hidden until you click the button. See below. |

All fields except distribution days are required: the form won't submit with one empty.

### The amount box

- **Allowed characters.** Only digits, `.` and `+` can be typed. Anything else is dropped as you type or paste: pasting `1,250.75` gives `1250.75`.
- **Adding amounts up.** Join amounts with `+`, such as `450+120.50` for a bill and a tip. When you leave the box it shows the total, `570.50`.
- **Two decimals.** When you leave the box, a single amount is written with two decimals: `16` becomes `16.00`.
- **Mistakes.** If the amount doesn't make sense, such as `1.2.3` or `100+`, it is left as typed and the form won't submit. It asks for an amount like `250` or `120+35.50`.
- **Limit.** The largest amount is 99,999,999.99.

![The total worked out, with the distribution days box open](images/record-spend-days.png)

### Expense distribution days

This is for a cost that covers a period, such as 30 days of gym membership. Click **Expense distribution days** to show the box, then enter the number of days, a whole number from 0 to 36,500.

With **2 or more** days, the spend:

- is **left out of** the Spend Summary, the pie chart and Spend Details;
- **still counts** in Daily and Week Day Total Spends.

0 or 1 means an ordinary spend.

> **Note:** clicking the button again hides the box but keeps the number in it, and that number is still saved. To go back to an ordinary spend, set the box to 0 before hiding it.

### After Submit

The spend is saved and the Spendings page reloads with the form closed. A spend dated today appears in the summary straight away. For an older date, pick a range that includes it (see the next section).

If something is wrong with what you entered, a red message appears just above **Submit**. The form keeps what you typed, so you can correct it and submit again:

![A message under the form: the description was left blank](images/record-spend-message.png)

See [Messages and what they mean](#9-messages-and-what-they-mean).

## 4. Viewing spends for a date range

Pick **From** and **To** dates, then click the green refresh button next to them.

- **To** can't be earlier than **From**. If you move **From** past **To**, **To** moves forward to match.
- Both dates are included in the range.

![Spend Summary and pie chart for a 30-day range](images/spend-summary.png)

- **Spend Summary** — the total for each type of spend in the range, and the overall **Total**. Only types you spent on in the range are listed.
- **My Spendings** — a 3D pie chart of each type's share of the total, labelled with percentages. Hover over a slice to see its amount.

The amounts, and the chart, appear once you [show the numbers](#showing-the-numbers).

## 5. Spend details and discarding a spend

The **Show Spend Details** bar shows how many spends the range has and their total, even while the list is closed. Click it to list every spend in the range, newest first; the bar then reads **Hide Spend Details**, and clicking it again closes the list. Each row shows:

- the weekday (Mon, Tue, …), date and time;
- the type, the description and the amount;
- a red trash icon for discarding it.

![Spend details with discard buttons](images/spend-details.png)

To remove a spend you recorded by mistake, click its trash icon. The browser asks "Are you sure you want to discard this spending entry?"; click **OK** to go ahead, or **Cancel** to keep it. The list then refreshes by itself and stays open.

A discarded spend:

- disappears from Spend Details;
- counts as 0 in every total. A type or day that only had discarded spends still shows, as 0.00;
- is kept in the database with its description changed to "discarded".

There is no undo and no way to edit a spend. To correct one, discard it and record it again.

## 6. Daily and weekday totals

At the bottom of the Spendings page, pick a view and a period, then click the refresh button next to the period. The list stays empty until you click it, and once loaded the page scrolls to it.

### Daily Total Spends

One row per day on which you spent, newest first, with the date and that day's total.

- **Last 30 days** shows the 30 most recent days that have spends. Days with no spends are skipped, so this can reach further back than a month.
- **All** shows every day.
- **Total** is the sum of the rows. **Overall Average** is the average per day shown, so days with no spends don't pull it down.
- Spends with distribution days are included here, in full, on their spend date.

![Daily Total Spends](images/daily-totals.png)

### Week Day Total Spends

How much you spend on each day of the week, Sunday first, across all your spends. **Total** is the sum and **Overall Average** is the average per weekday. The "Last 30 days" / "All" choice makes no difference in this view.

![Week Day Total Spends](images/weekday-totals.png)

## 7. Net Worth

Click **Net Worth** in the tabs; **Spendings**, or the logo, takes you back. The list of assets loads by itself, with the asset names and numbers hidden until you enter your password (see [Showing the numbers](#showing-the-numbers)).

![Net Worth page](images/networth.png)

Each row is one asset or debt:

- **Amount** — what it is worth now. Under it, in green, is the amount plus its yield. For example, 500,000 at 7.10% shows 535,500.
- **Yield** — the return you expect, in percent, up to two decimals.
- Enter a **debt** (a loan, a credit card balance) as a negative amount. Its yield is then the interest you pay: −280,000 at 9% shows −305,200.
- Use a **negative yield** for something that loses value, such as a car at −15%.

At the bottom of the table:

| Row | Meaning |
|---|---|
| **Total** | Your net worth: everything you own minus everything you owe. |
| **Amortization** | The total of the green values, which is what your net worth becomes after the yields. |
| **Profit** | Amortization minus Total, which is how much the yields add (or cost). |

### Hidden numbers on this page

The asset names, amounts, yields and totals show as dots until you enter your password, as described in [Showing the numbers](#showing-the-numbers). While they are hidden, the pencil and ✖ are not shown: editing needs the current values, and the hidden rows can't be told apart. You can still add an asset.

### Adding an asset

Click **Add An Asset** to open the form, and click it again to close it. Enter:

- **Asset Name** — up to 100 characters;
- **Amount** — up to two decimals, negative for a debt;
- **Yield (%)** — 0 if none.

Then click **Submit**. The page reloads with the new row. The largest amount is 99,999,999.99. If a value is wrong, a red message appears above **Submit**, as on the spend form.

### Editing an asset

[Show the numbers](#showing-the-numbers) first, then click the pencil next to the asset. The form opens with its current values. Change them and click **Submit**. If the numbers hide again before you submit, the form is cleared and closed, so its amount doesn't stay on screen.

![Editing an asset](images/networth-edit.png)

> **Note:** once you click a pencil, the form stays tied to that asset until the page reloads, even if you close and reopen it with **Add An Asset**. To add a new asset instead, reload the page first, or Submit will overwrite the asset you picked.

### Deleting an asset

Click the ✖ next to it. The browser asks "Are you sure you want to discard this net worth entry?"; click **OK** to delete it or **Cancel** to keep it. Deleting is permanent, and the list refreshes by itself.

## 8. Logging out and sessions

Click the red power button at the top right of either page. This ends your session on the server, not just in the browser, and takes you back to the login page.

For safety, you are also logged out automatically:

- after **2 hours** without using the app;
- **12 hours** after logging in, even if you are still using it.

When that happens, the login page says **Your session expired. Please log in again.** If a page was already open, your next click that fetches or saves something (a refresh button, **Submit**, a discard) takes you to the login page with that message.

## 9. Messages and what they mean

Messages show in red where the problem is:

- **Login problems** show above the login form.
- **Problems with a form** (a spend or an asset) show just above its **Submit** button. What you typed stays in the form.
- **A section that can't load** (the summary, the totals, the net worth list) shows the message in its place. Click the section's refresh button, or reload the page, to try again.
- **A discard or delete that fails** shows the message in a pop-up.

| Message | What to do |
|---|---|
| Invalid email or password. | Check both and try again. |
| Too many failed attempts. Try again in N minutes. | Wait that long. See [Logging in](#1-logging-in). |
| Your session expired. Please log in again. | Log in again. See [Logging out and sessions](#8-logging-out-and-sessions). |
| This page has expired. Refresh the page and try again. | The page is out of date, for example because you logged out and in again in another tab. Refresh the page and do it again. |
| Enter when you spent. | Fill in **When did you spend?** |
| Pick a type of spend from the list. | Choose a **Type of spend**. If the list is empty, ask whoever runs the site to add types. |
| Enter a description of up to 100 characters. | Fill in **Describe a little**. A description of only spaces counts as empty. |
| Enter the amount as a number, e.g. 250 or 120.50. | Fix **How much did you spend?** |
| Expense distribution days must be a whole number from 0 to 36500. | Fix the number in the distribution days box, or set it to 0. |
| Pick a valid From and To date. | Fill in both dates. |
| Enter an asset name of up to 100 characters. | Fill in **Asset Name**. |
| Amount and yield must be numbers. | Fix **Amount** or **Yield (%)**. |
| Asset not found. | The asset was deleted, perhaps in another tab. Reload the page. |
| Enter your password. | Type your password in the popup before clicking **Show**. |
| Wrong password. | Type the password you log in with. See [Showing the numbers](#showing-the-numbers). |
| Cannot reach the server. Check your connection and try again. | Your device is offline, or the site is down. Check your connection and try again. |
| Cannot reach the database right now. Please try again later. | A problem on the server. Try again later, or tell whoever runs the site. |
| Something went wrong. Please try again. | An unexpected error. Try again; if it keeps happening, tell whoever runs the site. |

## 10. How your data is protected

- **Your password** is stored only as a secure hash, never as readable text.
- **Connections** are always HTTPS, so your password and data are encrypted on the way.
- **Other accounts** can't see or change your spends or net worth, even by editing the page's address or requests.
- **Amounts** on both pages, and the asset names on Net Worth, are sent to your browser only after you enter your password, and only for 5 minutes at a time. See [Showing the numbers](#showing-the-numbers).
- **Password guessing** is slowed by pausing logins after repeated failures, as described in [Logging in](#1-logging-in).
- **Forms** carry a one-time token, so another website can't submit them while you are logged in.
- **Logging out** and the automatic time limits end the session on the server, so an old session can't be reused.

<p align="center"><img src="images/made-in-india.png" alt="Made in India" width="178"></p>
