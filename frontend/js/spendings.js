/* spendings.js: the Spendings page (index.html). */
"use strict";

// Google Charts draws the pie chart. If its script didn't load, the page works without the chart.
const chartsReady = window.google && google.charts ? google.charts.load("current", { packages: ["corechart"] }) : null;

(async function () {
    try {
        await requireSession();
    } catch (e) {
        showFatal(e);
        return;
    }
    setUpSpendForm();
    setUpAmountBox(document.getElementById("amount"));
    setUpDateRange();
    document.getElementById("refresh").addEventListener("click", getSpendRecords);
    document.getElementById("refreshdailytotalspends").addEventListener("click", () => getDailyTotalSpends(true));
    loadSpendTypes();
    getSpendRecords();
})();

/* ------------------------------------------------------------------ */
/* Hidden numbers                                                      */
/* ------------------------------------------------------------------ */

// Whether the daily or weekday totals have been loaded, so showing or hiding the numbers reloads them too.
let totalsLoaded = false;

/** After the numbers are shown or hidden (or their time is up), reload every section that has amounts. */
function refreshNumbers() {
    getSpendRecords();
    if (totalsLoaded) {
        getDailyTotalSpends(false);
    }
}

/**
 * The Show numbers / Hide numbers button above the date range. Redrawn only when the state
 * changes, so it doesn't flicker or lose focus when a section reloads.
 */
function showNumbersControl(data) {
    scheduleRelock(data, refreshNumbers);
    const box = document.getElementById("numbers_lock");
    const state = data.locked ? "locked" : "shown";
    if (box.dataset.state !== state) {
        box.dataset.state = state;
        box.replaceChildren(numbersControl(data.locked, refreshNumbers));
    }
}

/* ------------------------------------------------------------------ */
/* Record a spend                                                      */
/* ------------------------------------------------------------------ */

async function loadSpendTypes() {
    const select = document.getElementById("spendtype");
    try {
        const data = await api("GET", "spend-types");
        select.replaceChildren(...data.types.map((name) => h("option", { value: name }, name)));
    } catch (e) {
        showFormMessage(document.getElementById("spend_message"), e.message);
    }
}

function setUpSpendForm() {
    const form = document.getElementById("spend_recorder_form");
    const message = document.getElementById("spend_message");
    const submit = document.getElementById("spend_submit");
    const days = document.getElementById("days");

    // The distribution days box is hidden until its button is clicked; hiding it keeps its value.
    document.getElementById("days_header").addEventListener("click", () => {
        if (days.style.display === "none") {
            days.style.display = "";
            days.focus();
        } else {
            days.style.display = "none";
        }
    });

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        showFormMessage(message, "");
        submit.disabled = true;
        try {
            await api("POST", "spends", {
                spendtimestamp: document.getElementById("spendtimestamp").value,
                spendtype: document.getElementById("spendtype").value,
                description: document.getElementById("description").value,
                amount: document.getElementById("amount").value,
                days: days.value
            });
        } catch (e) {
            showFormMessage(message, e.message);
            submit.disabled = false;
            return;
        }
        location.reload(); // like before: the form closes and the dates go back to today
    });
}

/*
 * Amount box: digits, "." and "+" only ("+" adds amounts up, e.g. 120+35.50).
 * Filtered after each change rather than per key, so Backspace, Delete, arrows, Tab,
 * paste and the number pad all keep working. On leaving the box it shows the total.
 */
function setUpAmountBox(box) {
    const partPattern = /^(\d+\.?\d*|\.\d+)$/;
    function amountParts(value) {
        const parts = value.split("+");
        return parts.every((part) => partPattern.test(part)) ? parts : null;
    }
    box.addEventListener("input", () => {
        const cleaned = box.value.replace(/[^0-9.+]/g, "");
        if (cleaned !== box.value) {
            const caret = Math.max(0, box.selectionStart - (box.value.length - cleaned.length));
            box.value = cleaned;
            box.setSelectionRange(caret, caret);
        }
        box.setCustomValidity(box.value === "" || amountParts(box.value) ? "" : "Enter an amount like 250 or 120+35.50");
    });
    box.addEventListener("blur", () => {
        const parts = box.value === "" ? null : amountParts(box.value);
        if (parts) {
            box.value = parts.reduce((sum, part) => sum + Number(part), 0).toFixed(2);
        }
    });
}

/* ------------------------------------------------------------------ */
/* Date range: summary, pie chart and spend details                    */
/* ------------------------------------------------------------------ */

function pad(num) {
    return num < 10 ? "0" + num : String(num);
}

/** The When box starts at the current time in India; From and To start at today there. */
function setUpDateRange() {
    const now = new Date(new Date().toLocaleString("en-US", { timeZone: "Asia/Kolkata" }));
    const today = now.getFullYear() + "-" + pad(now.getMonth() + 1) + "-" + pad(now.getDate());
    const from = document.getElementById("from");
    const to = document.getElementById("to");
    document.getElementById("spendtimestamp").value = today + "T" + pad(now.getHours()) + ":" + pad(now.getMinutes());
    from.value = today;
    to.value = today;
    to.min = today;
    // To can't be earlier than From: moving From past To moves To with it.
    from.addEventListener("change", () => {
        to.min = from.value;
        if (from.value && to.value < from.value) {
            to.value = from.value;
        }
    });
}

async function getSpendRecords() {
    const container = document.getElementById("spendrecordsdiv");
    showLoading(container);
    let data;
    try {
        data = await api("GET", "spends", {
            from: document.getElementById("from").value,
            to: document.getElementById("to").value
        });
    } catch (e) {
        showError(container, e.message);
        return;
    }
    showNumbersControl(data);

    const summaryRows = data.summary.map((r) => h("tr", null,
        h("td", null, r.type),
        h("td", { align: "right" }, moneyOrMasked(r.amount))
    ));
    container.replaceChildren(
        spendDetails(data),
        h("h3", null, "Spend Summary"),
        h("table", { class: "table table-bordered", id: "spend_summary" }, h("tbody", null,
            h("tr", null, h("th", null, "Spend Type"), h("th", null, "Amount")),
            summaryRows,
            h("tr", { id: "total" }, h("td", null, h("strong", null, "Total")), h("td", { align: "right" }, h("strong", null, moneyOrMasked(data.total))))
        ))
    );
    if (data.locked) {
        clearChart(); // the slices would show how the hidden amounts compare
    } else {
        drawChart(data.summary);
    }
}

// Whether Spend Details is open. Kept across refreshes, so discarding a spend doesn't close the list.
let spendDetailsOpen = false;

/**
 * Spend Details: a header button with the number of spends and their total, which opens and
 * closes the list of spends under it.
 */
function spendDetails(data) {
    const count = data.details.length;
    const label = h("strong");
    const toggle = h("button", { type: "button", class: "spend-toggle", "aria-controls": "spend_detail" },
        icon("receipt"),
        h("span", { class: "spend-toggle-text" },
            label,
            h("span", { class: "spend-toggle-count" }, count + (count === 1 ? " transaction" : " transactions"))
        ),
        h("strong", { class: "spend-toggle-total" }, data.locked ? masked() : "₹" + money(data.total)),
        icon("chevron")
    );
    const rows = data.details.map((r) => {
        const [date, time] = r.when.split(" "); // "2026-12-08 15:33:00"
        return h("tr", { id: "spend_" + r.id },
            h("td", { class: "spend-when" }, r.weekday, h("br"), date, h("br"), (time || "").slice(0, 5)),
            h("td", null, r.type),
            h("td", null, r.description),
            h("td", { class: "spend-amount" }, r.amount === undefined ? masked() : r.amount),
            h("td", { class: "spend-discard-cell" }, h("button", {
                type: "button",
                class: "spend-discard",
                title: "Discard",
                "aria-label": "Discard " + r.description,
                onclick: () => discardSpendRecord(r.id)
            }, icon("trash")))
        );
    });
    const panel = h("div", { class: "spend-details-panel", id: "spend_detail" }, h("div", null,
        h("table", { class: "table spend-details-table" },
            h("thead", null, h("tr", null,
                h("th", null, "When"), h("th", null, "Spend Type"), h("th", null, "Description"),
                h("th", { class: "spend-amount" }, "Amount"), h("th", null, h("span", { class: "sr-only" }, "Discard"))
            )),
            h("tbody", null, rows)
        )
    ));

    function setOpen(open) {
        spendDetailsOpen = open;
        label.textContent = (open ? "Hide" : "Show") + " Spend Details";
        toggle.setAttribute("aria-expanded", String(open));
        panel.classList.toggle("open", open);
    }
    toggle.addEventListener("click", () => setOpen(!spendDetailsOpen));
    setOpen(spendDetailsOpen);
    return h("div", { class: "spend-details" }, toggle, panel);
}

// Counts the charts asked for, so a chart that finishes loading after the numbers were hidden isn't drawn.
let chartRequest = 0;

function drawChart(summary) {
    const request = ++chartRequest;
    if (!chartsReady) {
        return;
    }
    chartsReady.then(() => {
        if (request !== chartRequest) {
            return;
        }
        const rows = [["Spend Type", "Amount"]].concat(summary.map((r) => [r.type, r.amount]));
        const chart = new google.visualization.PieChart(document.getElementById("piechart"));
        chart.draw(google.visualization.arrayToDataTable(rows), {
            title: "My Spendings",
            backgroundColor: "transparent",
            legend: { position: "labeled", textStyle: { color: "white" } },
            chartArea: { width: "90%", height: "auto" },
            is3D: true
        });
    });
}

function clearChart() {
    chartRequest++;
    document.getElementById("piechart").replaceChildren();
}

async function discardSpendRecord(id) {
    if (!confirm("Are you sure you want to discard this spending entry?\nEither OK or Cancel.")) {
        return;
    }
    try {
        await api("POST", "spends/discard", { id: id });
    } catch (e) {
        alert(e.message);
        return;
    }
    getSpendRecords();
}

/* ------------------------------------------------------------------ */
/* Daily and weekday totals                                            */
/* ------------------------------------------------------------------ */

/** Load the daily or weekday totals; scroll to them when the user asked for them. */
async function getDailyTotalSpends(scroll) {
    const container = document.getElementById("dailytotalspends");
    showLoading(container);
    const route = document.getElementById("weekday_total_spends").checked ? "totals/weekday" : "totals/daily";
    let data;
    try {
        data = await api("GET", route, { limit: document.getElementById("limit").value });
    } catch (e) {
        showError(container, e.message);
        return;
    }
    totalsLoaded = true;
    showNumbersControl(data);
    container.replaceChildren(h("table", { class: "table table-bordered", id: "totals_table" }, h("tbody", null,
        h("tr", null, h("th", null, "Date"), h("th", null, "Amount")),
        data.rows.map((r) => h("tr", null, h("td", null, r.label), h("td", { align: "right" }, moneyOrMasked(r.amount)))),
        h("tr", { class: "total-row" }, h("td", null, h("strong", null, "Total")), h("td", { align: "right" }, h("strong", null, moneyOrMasked(data.total)))),
        h("tr", { class: "total-row" }, h("td", null, h("strong", null, "Overall Average")), h("td", { align: "right" }, h("strong", null, moneyOrMasked(data.average))))
    )));
    if (scroll) {
        container.scrollIntoView();
    }
}
