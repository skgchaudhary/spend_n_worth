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

    const assetRows = data.assets.map((a) => h("tr", { id: "asset_" + a.id },
        h("td", null, h("span", { class: "glyphicon glyphicon-pencil icon-button", role: "button", tabindex: 0, title: "Edit", onclick: () => setEditNetWorth(a), onkeydown: (e) => onKeyActivate(e, () => setEditNetWorth(a)) })),
        h("td", null, a.name),
        h("td", { align: "right" }, money(a.amount), " ", h("br"), h("span", { class: "amortized" }, money(a.amortized))),
        h("td", { align: "right" }, a.percent),
        h("td", null, h("span", { class: "glyphicon glyphicon-remove icon-button", role: "button", tabindex: 0, title: "Delete", onclick: () => discardNetWorth(a.id), onkeydown: (e) => onKeyActivate(e, () => discardNetWorth(a.id)) }))
    ));
    const totalRow = (label, value, green) => h("tr", { class: "total-row" },
        h("td"),
        h("td", null, h("strong", null, label)),
        h("td", { align: "right" }, h("strong", null, green ? h("span", { class: "amortized" }, money(value)) : money(value))),
        h("td"),
        h("td")
    );
    container.replaceChildren(
        h("h3", { class: "form-control" }, "Net Worth Details"),
        h("table", { class: "table table-bordered", id: "networth_details" }, h("tbody", null,
            h("tr", null, h("th", { width: "5%" }), h("th", null, "Asset"), h("th", null, "Amount"), h("th", null, "Yield"), h("th", { width: "5%" })),
            assetRows,
            totalRow("Total", data.total, false),
            totalRow("Amortization", data.amortization, true),
            totalRow("Profit", data.profit, true)
        ))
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
