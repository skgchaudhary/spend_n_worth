/* networth.js: the Net Worth page (networth.html). */
"use strict";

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
 * Load the list. Until the password is entered the server sends only one id per asset, so the
 * names and numbers show as dots under a Show numbers button; once entered they show for a while.
 */
async function getNetWorth() {
    const container = document.getElementById("networthdiv");
    showLoading(container);
    let data;
    try {
        data = await api("GET", "networth");
    } catch (e) {
        showError(container, e.message);
        return;
    }

    scheduleRelock(data, getNetWorth);
    if (data.locked) {
        clearEditForm();
        showLockedNetWorth(container, data.assets);
    } else {
        showNetWorth(container, data);
    }
}

/** The list with the names and numbers: the edit and delete icons, and the button that hides them again. */
function showNetWorth(container, data) {
    const assetRows = data.assets.map((a) => assetRow(a.id,
        editIcon(a),
        a.name,
        h("td", { align: "right" }, money(a.amount), " ", h("br"), h("span", { class: "amortized" }, money(a.amortized))),
        h("td", { align: "right" }, a.percent),
        deleteIcon(a.id)
    ));
    container.replaceChildren(
        h("h3", { class: "form-control" }, "Net Worth Details"),
        numbersControl(false, getNetWorth),
        netWorthTable(assetRows, [
            totalRow("Total", money(data.total), false),
            totalRow("Amortization", money(data.amortization), true),
            totalRow("Profit", money(data.profit), true)
        ])
    );
}

/**
 * The list with every name and number hidden, and the button that shows them. The pencil and ✖
 * are left out too: editing needs the current values, and a hidden row can't be told apart.
 */
function showLockedNetWorth(container, assets) {
    const assetRows = assets.map((a) => assetRow(a.id, null, masked(), h("td", { align: "right" }, masked()), h("td", { align: "right" }, masked()), null));
    container.replaceChildren(
        h("h3", { class: "form-control" }, "Net Worth Details"),
        numbersControl(true, getNetWorth),
        netWorthTable(assetRows, [
            totalRow("Total", masked(), false),
            totalRow("Amortization", masked(), false),
            totalRow("Profit", masked(), false)
        ])
    );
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

/** One asset: the pencil (or nothing), its name, amount and yield, and ✖ (or nothing). */
function assetRow(id, edit, name, amountCell, yieldCell, remove) {
    return h("tr", { id: "asset_" + id },
        h("td", null, edit),
        h("td", null, name),
        amountCell,
        yieldCell,
        h("td", null, remove)
    );
}

function editIcon(asset) {
    return h("span", { class: "glyphicon glyphicon-pencil icon-button", role: "button", tabindex: 0, title: "Edit", onclick: () => setEditNetWorth(asset), onkeydown: (e) => onKeyActivate(e, () => setEditNetWorth(asset)) });
}

function deleteIcon(id) {
    return h("span", { class: "glyphicon glyphicon-remove icon-button", role: "button", tabindex: 0, title: "Delete", onclick: () => discardNetWorth(id), onkeydown: (e) => onKeyActivate(e, () => discardNetWorth(id)) });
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
