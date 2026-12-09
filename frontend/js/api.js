/*
 * api.js: shared by every page. Talks to the backend API (backend/index.php) and holds the
 * small helpers the pages use. The backend's answers are always JSON; see docs/API.md.
 */
"use strict";

// The backend, relative to the page. Works both at the site root and under /frontend/.
const API_URL = "../backend/index.php";
const LOADING_GIF = "https://upload.wikimedia.org/wikipedia/commons/b/b9/Youtube_loading_symbol_1_(wobbly).gif";
const GENERIC_ERROR = "Something went wrong. Please try again.";

// Filled in by requireSession(): the logged-in email and the token sent with every change.
const session = { email: null, csrfToken: "" };

/** An error answer from the API: message is safe to show, status is the HTTP status (0 = no connection). */
class ApiError extends Error {
    constructor(message, status) {
        super(message);
        this.status = status;
    }
}

/**
 * Call an endpoint and resolve with its JSON data. GET sends data as the query string;
 * POST sends it as a JSON body with the CSRF token. A 401 (not logged in, or the session
 * expired) goes to the login page unless options.loginRedirect is false.
 */
async function api(method, route, data, options) {
    const loginRedirect = !options || options.loginRedirect !== false;
    let url = API_URL + "?route=" + encodeURIComponent(route);
    const init = { method: method, credentials: "same-origin", cache: "no-store", headers: { Accept: "application/json" } };
    if (method === "GET") {
        Object.entries(data || {}).forEach(([key, value]) => {
            url += "&" + encodeURIComponent(key) + "=" + encodeURIComponent(value);
        });
    } else {
        init.headers["Content-Type"] = "application/json";
        init.headers["X-CSRF-Token"] = session.csrfToken;
        init.body = JSON.stringify(data || {});
    }

    let response;
    try {
        response = await fetch(url, init);
    } catch (e) {
        throw new ApiError("Cannot reach the server. Check your connection and try again.", 0);
    }
    let body = null;
    try {
        body = await response.json();
    } catch (e) {
        body = null; // not JSON, e.g. a server error page
    }
    if (response.status === 401 && loginRedirect) {
        goToLogin(body && body.message);
        return new Promise(() => {}); // never settles: the page is being left
    }
    if (!response.ok || body === null || typeof body !== "object") {
        throw new ApiError((body && typeof body.error === "string" && body.error) || GENERIC_ERROR, response.status);
    }
    return body;
}

/** Go to the login page, which shows the message (if any) once. */
function goToLogin(message) {
    if (message) {
        sessionStorage.setItem("loginMessage", message);
    }
    location.replace("login.html");
}

/**
 * For the pages that need a login: load the session, or go to the login page. Once logged
 * in, shows the page with the user's email and wires up the log out button.
 */
async function requireSession() {
    const s = await api("GET", "session");
    if (!s.loggedIn) {
        goToLogin(s.message);
        return new Promise(() => {});
    }
    session.email = s.email;
    session.csrfToken = s.csrfToken;
    document.getElementById("user_email").textContent = s.email;
    document.getElementById("logout_form").addEventListener("submit", logout);
    document.body.hidden = false;
    return s;
}

async function logout(event) {
    event.preventDefault();
    try {
        await api("POST", "logout");
    } catch (e) {
        alert(e.message);
        return;
    }
    location.replace("login.html");
}

/** When the page can't start (for example the server is down): show why instead of a blank page. */
function showFatal(error) {
    document.body.hidden = false;
    document.body.replaceChildren(h("div", { class: "container" },
        h("p", { class: "error", role: "alert" }, error.message || GENERIC_ERROR),
        h("p", null, h("a", { href: "" }, "Reload"))));
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

/**
 * Make an element: h("td", {align: "right"}, "12.00"). Children are elements or text; text is
 * always added as text, never as HTML, so data from the server can't inject markup.
 * Attributes named on... with a function value become event listeners.
 */
function h(tag, attrs, ...children) {
    const node = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([name, value]) => {
        if (value === null || value === undefined || value === false) {
            return;
        }
        if (name.startsWith("on") && typeof value === "function") {
            node.addEventListener(name.slice(2), value);
        } else {
            node.setAttribute(name, value === true ? "" : String(value));
        }
    });
    children.flat().forEach((child) => {
        if (child !== null && child !== undefined && child !== false) {
            node.append(child instanceof Node ? child : String(child));
        }
    });
    return node;
}

/** 1234.5 -> "1,234.50" */
function money(value) {
    return Number(value).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Line icons on a 24x24 grid, drawn in the text colour.
const ICON_PATHS = {
    receipt: ["M6 3h12v18l-2-1.5-2 1.5-2-1.5-2 1.5-2-1.5-2 1.5z", "M9 8h6", "M9 12h6", "M9 16h3"],
    chevron: ["M6 9l6 6 6-6"],
    trash: ["M4 7h16", "M9 7V4h6v3", "M6 7l1 13h10l1-13", "M10 11v6", "M14 11v6"],
    eye: ["M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z", "M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z"],
    "eye-off": [
        "M3 3l18 18",
        "M10.6 5.1C11 5 11.5 5 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-2.6 3.6",
        "M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7c2 0 3.8-.7 5.4-1.6",
        "M9.9 9.9a3 3 0 0 0 4.2 4.2"
    ]
};

/** An SVG icon. h() can't make it: SVG elements need their own namespace. */
function icon(name) {
    const ns = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("class", "line-icon " + name);
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("aria-hidden", "true");
    svg.setAttribute("focusable", "false");
    ICON_PATHS[name].forEach((d) => {
        const path = document.createElementNS(ns, "path");
        path.setAttribute("d", d);
        svg.append(path);
    });
    return svg;
}

/* ------------------------------------------------------------------ */
/* Hidden numbers                                                      */
/* ------------------------------------------------------------------ */

/*
 * Until the password is entered, the server leaves the amounts and totals (and the asset names)
 * out of its answers ("locked": true), so the pages show dots in their place. Entering the
 * password shows them on every page for a while; the answers then say for how many seconds
 * ("unlockedFor").
 */

/** A hidden number. */
function masked() {
    return h("span", { class: "masked", title: "Hidden: click Show numbers to see it" }, "••••••");
}

/** An amount, or dots when the server left it out because the numbers are hidden. */
function moneyOrMasked(value) {
    return value === undefined ? masked() : money(value);
}

/**
 * The full-width toggle above the numbers: "Show numbers" (an eye) while they are hidden, which
 * asks for the password in a popup, and "Hide numbers" (the eye crossed out) while they are
 * shown. After either works, onChange() reloads the page's numbers.
 */
function numbersControl(locked, onChange) {
    return h("button", {
        type: "button",
        class: "numbers-toggle",
        onclick: async () => {
            if (locked) {
                askPasswordToShowNumbers(onChange);
                return;
            }
            try {
                await api("POST", "lock");
            } catch (e) {
                alert(e.message);
                return;
            }
            onChange();
        }
    }, icon(locked ? "eye" : "eye-off"), h("span", null, locked ? "Show numbers" : "Hide numbers"));
}

let numbersDialog = null;  // the password popup, made the first time it's needed
let onNumbersShown = null; // what to run once the password in it is right

/** Ask for the password in a popup; once it's right, the numbers are shown and onShown() runs. */
function askPasswordToShowNumbers(onShown) {
    onNumbersShown = onShown;
    if (!numbersDialog) {
        numbersDialog = makeNumbersDialog();
        document.body.append(numbersDialog);
    }
    numbersDialog.showModal();
    numbersDialog.querySelector("#numbers_password").focus();
}

function makeNumbersDialog() {
    const password = h("input", { type: "password", id: "numbers_password", class: "form-control", autocomplete: "current-password", placeholder: "Your password", required: true });
    const message = h("p", { class: "error", role: "alert", hidden: true });
    const submit = h("button", { type: "submit", class: "btn btn-default" }, icon("eye"), " Show");
    const dialog = h("dialog", { class: "numbers-dialog", "aria-labelledby": "numbers_dialog_title" }, h("form", {
        onsubmit: async (event) => {
            event.preventDefault();
            showFormMessage(message, "");
            submit.disabled = true;
            try {
                await api("POST", "unlock", { password: password.value });
            } catch (e) {
                showFormMessage(message, e.message);
                submit.disabled = false;
                password.select();
                return;
            }
            dialog.close();
            onNumbersShown();
        }
    },
        h("p", { class: "numbers-dialog-title", id: "numbers_dialog_title" }, icon("eye"), "Show numbers"),
        // For password managers: the account the password belongs to.
        h("input", { type: "text", name: "username", autocomplete: "username", value: session.email, hidden: true, tabindex: -1 }),
        h("label", { for: "numbers_password" }, "Enter your password"),
        password,
        message,
        h("p", { class: "numbers-dialog-buttons" },
            h("button", { type: "button", class: "btn btn-default", onclick: () => dialog.close() }, "Cancel"),
            submit
        )
    ));
    // A click on the dimmed page around the popup closes it, like Cancel and Esc.
    dialog.addEventListener("click", (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    // However it closes, nothing typed is kept.
    dialog.addEventListener("close", () => {
        password.value = "";
        showFormMessage(message, "");
        submit.disabled = false;
    });
    return dialog;
}

let relockTimer = null;

/** When an answer's numbers are shown, run onRelock once their time is up, so the page hides them again. */
function scheduleRelock(data, onRelock) {
    clearTimeout(relockTimer);
    if (!data.locked) {
        relockTimer = setTimeout(onRelock, data.unlockedFor * 1000);
    }
}

/** Show the loading animation in a section while it fetches. */
function showLoading(container) {
    container.replaceChildren(h("img", { src: LOADING_GIF, alt: "Loading" }));
}

/** Show a message in red in place of a section, or in a form's message line. */
function showError(container, message) {
    container.replaceChildren(h("p", { class: "error", role: "alert" }, message));
}

function showFormMessage(element, message) {
    element.textContent = message;
    element.hidden = !message;
}
