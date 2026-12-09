/* networth.js: the Net Worth page (networth.html). */
"use strict";

// Hides the numbers again when the time the server gave them is up.
let relockTimer = null;

(async function () {
    try {
        await requireSession();
    } catch (e) {
        showFatal(e);
        return;
    }
    setUpNetWorthForm();
    getNetWorth();
})();

function setUpNetWorthForm() {
    const form = document.getElementById("networth_form");
    const message = document.getElementById("networth_message");
    const submit = document.getElementById("networth_submit");

    // Opens and closes the form. Like before, it stays tied to an asset picked with the pencil until the page reloads.
    document.getElementById("networth_header").addEventListener("click", () => {
        form.style.display = form.style.display === "none" ? "" : "none";
    });

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        showFormMessage(message, "");
        submit.disabled = true;
        try {
            await api("POST", "networth", {
                id: document.getElementById("networthid").value,
                name: document.getElementById("name").value,
                amount: document.getElementById("amount").value,
                percent: document.getElementById("percent").value
            });
        } catch (e) {
            showFormMessage(message, e.message);
            submit.disabled = false;
            return;
        }
        location.reload(); // like before: the page reloads with the new or changed row
    });
}

/**
 * Load the list. Until the password is entered the server sends only the asset names, so the
 * numbers show as dots and a password box asks for them; once entered they show for a while.
 */
async function getNetWorth() {
    const container = document.getElementById("networthdiv");
    clearTimeout(relockTimer);
    showLoading(container);
    let data;
    try {
        data = await api("GET", "networth");
    } catch (e) {
        showError(container, e.message);
        return;
    }

    if (data.locked) {
        clearEditForm();
        showLockedNetWorth(container, data.assets);
    } else {
        showNetWorth(container, data);
        relockTimer = setTimeout(getNetWorth, data.unlockedFor * 1000);
    }
}

/** The list with the numbers: the edit and delete icons, and a button to hide the numbers again. */
function showNetWorth(container, data) {
    const assetRows = data.assets.map((a) => assetRow(a,
        h("td", { align: "right" }, money(a.amount), " ", h("br"), h("span", { class: "amortized" }, money(a.amortized))),
        h("td", { align: "right" }, a.percent),
        editIcon(a)
    ));
    container.replaceChildren(
        h("h3", { class: "form-control" }, "Net Worth Details"),
        h("button", { type: "button", class: "btn btn-default networth-hide", onclick: lockNetWorth },
            h("span", { class: "glyphicon glyphicon-eye-close" }), " Hide numbers"),
        netWorthTable(assetRows, [
            totalRow("Total", money(data.total), false),
            totalRow("Amortization", money(data.amortization), true),
            totalRow("Profit", money(data.profit), true)
        ])
    );
}

/** The list without numbers, and the password box that shows them. */
function showLockedNetWorth(container, assets) {
    const password = h("input", { type: "password", id: "networth_password", class: "form-control", autocomplete: "current-password", placeholder: "Your password", required: true });
    const message = h("p", { class: "error", role: "alert", hidden: true });
    const submit = h("button", { type: "submit", class: "btn btn-default" }, h("span", { class: "glyphicon glyphicon-eye-open" }), " Show");
    const form = h("form", { class: "networth-unlock", onsubmit: (e) => unlockNetWorth(e, password, message, submit) },
        // For password managers: the account the password belongs to.
        h("input", { type: "text", name: "username", autocomplete: "username", value: session.email, hidden: true, tabindex: -1 }),
        h("label", { for: "networth_password" }, "Enter your password to see the numbers"),
        h("div", { class: "networth-unlock-row" }, password, submit),
        message
    );

    const assetRows = assets.map((a) => assetRow(a, h("td", { align: "right" }, masked()), h("td", { align: "right" }, masked()), null));
    container.replaceChildren(
        h("h3", { class: "form-control" }, "Net Worth Details"),
        form,
        netWorthTable(assetRows, [
            totalRow("Total", masked(), false),
            totalRow("Amortization", masked(), false),
            totalRow("Profit", masked(), false)
        ])
    );
    password.focus({ preventScroll: true });
}

async function unlockNetWorth(event, password, message, submit) {
    event.preventDefault();
    showFormMessage(message, "");
    submit.disabled = true;
    try {
        await api("POST", "networth/unlock", { password: password.value });
    } catch (e) {
        showFormMessage(message, e.message);
        submit.disabled = false;
        password.select();
        return;
    }
    getNetWorth();
}

async function lockNetWorth() {
    try {
        await api("POST", "networth/lock");
    } catch (e) {
        alert(e.message);
        return;
    }
    getNetWorth();
}

/** When the numbers hide, an asset picked with the pencil must not stay in the form with its amount. */
function clearEditForm() {
    const id = document.getElementById("networthid");
    if (id.value === "") {
        return;
    }
    const form = document.getElementById("networth_form");
    form.reset();
    id.value = "";
    form.style.display = "none";
}

function netWorthTable(assetRows, totalRows) {
    return h("table", { class: "table table-bordered", id: "networth_details" }, h("tbody", null,
        h("tr", null, h("th", { width: "5%" }), h("th", null, "Asset"), h("th", null, "Amount"), h("th", null, "Yield"), h("th", { width: "5%" })),
        assetRows,
        totalRows
    ));
}

function assetRow(asset, amountCell, yieldCell, edit) {
    return h("tr", { id: "asset_" + asset.id },
        h("td", null, edit),
        h("td", null, asset.name),
        amountCell,
        yieldCell,
        h("td", null, h("span", { class: "glyphicon glyphicon-remove icon-button", role: "button", tabindex: 0, title: "Delete", onclick: () => discardNetWorth(asset.id), onkeydown: (e) => onKeyActivate(e, () => discardNetWorth(asset.id)) }))
    );
}

function editIcon(asset) {
    return h("span", { class: "glyphicon glyphicon-pencil icon-button", role: "button", tabindex: 0, title: "Edit", onclick: () => setEditNetWorth(asset), onkeydown: (e) => onKeyActivate(e, () => setEditNetWorth(asset)) });
}

function totalRow(label, value, green) {
    return h("tr", { class: "total-row" },
        h("td"),
        h("td", null, h("strong", null, label)),
        h("td", { align: "right" }, h("strong", null, green ? h("span", { class: "amortized" }, value) : value)),
        h("td"),
        h("td")
    );
}

/** A hidden number. */
function masked() {
    return h("span", { class: "masked", title: "Hidden: enter your password to see it" }, "••••••");
}

/** The pencil: fill the form with the asset's values and open it. */
function setEditNetWorth(asset) {
    document.getElementById("networthid").value = asset.id;
    document.getElementById("name").value = asset.name;
    document.getElementById("amount").value = asset.amount;
    document.getElementById("percent").value = asset.percent;
    document.getElementById("networth_form").style.display = "";
}

async function discardNetWorth(id) {
    if (!confirm("Are you sure you want to discard this net worth entry?\nEither OK or Cancel.")) {
        return;
    }
    try {
        await api("POST", "networth/delete", { id: id });
    } catch (e) {
        alert(e.message);
        return;
    }
    getNetWorth();
}

/** Enter or Space on a focused icon works like a click. */
function onKeyActivate(event, action) {
    if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        action();
    }
}
