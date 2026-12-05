<?php
    require __DIR__ . '/bootstrap.php';
    $user = require_login();
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <title>Net Worth</title>
        <?php
            include __DIR__ . '/library.php';
        ?>
    </head>
    <body>
        <div class="container" style="padding-top: 10px;">
            <span>Hello! <?= e($user) ?></span>
            <form action="logout.php" method="post" style="display: inline;">
                <?= csrf_field() ?>
                <button type="submit" class="form-control signout" style="float: right; color: red;" title="Log out">
                    <span class="glyphicon glyphicon-off"></span>
                </button>
            </form>
        </div>
        <hr>
        <div class="container">
            <div class="row">
                <div class="col-xs-6">
                    <a href="index.php"><h3 style="display: flex; justify-content: center;">Spendings</h3></a>
                </div>
                <div class="col-xs-6">
                    <h3 style="background-color: green !important; display: flex; justify-content: center;">Net Worth</h3>
                </div>        
            <div>
        <div>
        <hr>
        <div class="container">
            <button type="button" class="form-control" id="networth_header" onclick="toggleNetWorthForm();">Add An Asset</button>
            <br>
            <form action="handle_networth.php" method="post" id="networth_form" style="display: none;">
                <?= csrf_field() ?>
                <input type="hidden" name="save" />
                <input type="hidden" id="networthid" name="networthid" value="" />
                <div class="form-group">
                    <label for="name">Asset Name</label>
                    <input type="text" class="form-control" id="name" placeholder="Describe a little" name="name" maxlength="100" required>
                </div>
                <div class="form-group">
                    <label for="amount">Amount</label>
                    <input type="number" class="form-control" id="amount" autocomplete="off" placeholder="0.00" name="amount" step="0.01" value="" required>
                </div>
                <div class="form-group">
                    <label for="percent">Yield (%)</label>
                    <input type="number" class="form-control" id="percent" autocomplete="off" placeholder="0.00" name="percent" step="0.01" value="0.00" required>
                </div>
                <button type="submit" class="btn btn-default">Submit</button>
            </form>
        </div>
        <hr>
        <div id="networthdiv" class="container">
        </div>
        <script>
            function getNetWorth() {
                document.getElementById("networthdiv").innerHTML = "<img src=\"https://upload.wikimedia.org/wikipedia/commons/b/b9/Youtube_loading_symbol_1_(wobbly).gif\" />";
                appRequest("GET", "handle_networth.php", {display: 1}, function(responseText) {
                    document.getElementById("networthdiv").innerHTML = responseText;
                });
            }
            function discardNetWorth(id) {
                let text = "Are you sure you want to discard this net worth entry?\nEither OK or Cancel.";
                if (confirm(text) == true) {
                    appRequest("POST", "handle_networth.php", {remove: 1, id: id}, function() {
                        getNetWorth();
                    });
                }
            }
            function toggleNetWorthForm() {
                if(document.getElementById("networth_form").style.display == "none") {
                    document.getElementById("networth_form").style.display = "";
                } else {
                    document.getElementById("networth_form").style.display = "none";
                }
            }
            function setEditNetWorth(el) {
                document.getElementById("networthid").value = el.dataset.id;
                document.getElementById("name").value = el.dataset.name;
                document.getElementById("amount").value = el.dataset.amount;
                document.getElementById("percent").value = el.dataset.percent;
                document.getElementById("networth_form").style.display = "";
            }
        </script>
        <script>
            window.addEventListener("load", e => {                
                getNetWorth();
            });
        </script>
    </body>
</html>