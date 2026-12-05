<?php
    // Only shown through index.php and networth.php.
    if (!defined('APP_BOOTSTRAPPED')) {
        header('Location: index.php');
        exit;
    }
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/css/bootstrap.min.css">
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
<script>
    // Sent with every change (save, discard, remove) so other sites can't forge them.
    var CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;

    // Run a background request; if the session has expired, go back to the login page.
    function appRequest(method, url, params, onSuccess) {
        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState != 4) {
                return;
            }
            if (this.status == 200) {
                onSuccess(this.responseText);
            } else if (this.status == 401 || this.status == 403) {
                window.location.href = "index.php";
            }
        };
        var body = null;
        if (method == "POST") {
            params.csrf_token = CSRF_TOKEN;
        }
        var query = Object.keys(params).map(function(k) {
            return encodeURIComponent(k) + "=" + encodeURIComponent(params[k]);
        }).join("&");
        if (method == "POST") {
            xhttp.open("POST", url, true);
            xhttp.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
            body = query;
        } else {
            xhttp.open("GET", url + (query ? "?" + query : ""), true);
        }
        xhttp.send(body);
    }
</script>
<style>
    body, input, button, a, h1, h2, h3, h4, h5, th, select, div  {
        background-color: black !important;
        color: white !important;
        text-align: center;
    }
    .signout {
        color: red !important;
        width: 20%;
    }
    .close {
        color: red !important;
    }
    h1, h2, h3, h4, h5 {
        display: flex;
        justify-content: center;
    }
</style>
