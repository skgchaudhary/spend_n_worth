/* login.js: the login page. Logged-in visitors go straight to the Spendings page. */
"use strict";

(async function () {
    const form = document.getElementById("login_form");
    const message = document.getElementById("login_message");
    const submit = document.getElementById("login_submit");
    // Settles once the session (and its CSRF token) has loaded: true if logging in can go ahead.
    let setReady;
    const ready = new Promise((resolve) => { setReady = resolve; });

    // Handled here, never by the browser, so the password is only ever sent to the API.
    // A click made while the session is still loading waits for it instead of being lost.
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submit.disabled) {
            return;
        }
        submit.disabled = true;
        if (!(await ready)) {
            submit.disabled = false;
            return;
        }
        try {
            await api("POST", "login", {
                email: document.getElementById("email").value,
                password: document.getElementById("pwd").value
            }, { loginRedirect: false });
        } catch (e) {
            showFormMessage(message, e.message);
            document.getElementById("pwd").value = "";
            submit.disabled = false;
            return;
        }
        location.replace("./");
    });

    // A message passed on by another page, such as "Your session expired".
    const passedOn = sessionStorage.getItem("loginMessage");
    sessionStorage.removeItem("loginMessage");

    let s;
    try {
        s = await api("GET", "session");
    } catch (e) {
        showFormMessage(message, e.message);
        setReady(false);
        return;
    }
    if (s.loggedIn) {
        setReady(false);
        location.replace("./");
        return;
    }
    session.csrfToken = s.csrfToken;
    showFormMessage(message, s.message || passedOn || "");
    setReady(true);
})();
