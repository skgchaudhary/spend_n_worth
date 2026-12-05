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
