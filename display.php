<?php
    // Only shown through index.php, once logged in.
    if (!defined('APP_BOOTSTRAPPED')) {
        header('Location: index.php');
        exit;
    }
    $user = require_login();
    $pdo = db();
?>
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
            <h3 style="background-color: green !important; display: flex; justify-content: center;">Spendings</h3>
        </div>
        <div class="col-xs-6">
            <a href="networth.php"><h3 style="display: flex; justify-content: center;">Net Worth</h3></a>
        </div>
    <div>
<div> 
<hr>
<div class="container">
    <button type="button" class="form-control" id="spend_recorder_header" data-toggle="collapse" data-target="#spend_recorder_form"><strong>Record a spend</strong></button>
    <form action="save_spend_record.php" method="post" id="spend_recorder_form" class="collapse" style="margin: 5%;">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="spendtimestamp"><i>When did you spend?:</i></label>
            <input type="datetime-local" class="form-control" id="spendtimestamp" autocomplete="off" placeholder="When did you spend?" name="spendtimestamp" required>
        </div>
        <div class="form-group">
            <label for="spendtype"><i>Type of spend:</i></label>
            <select class="form-control" id="spendtype" placeholder="Enter password" name="spendtype" required>
                <?php
                    $stmt = $pdo->query("SELECT name FROM spendtype ORDER BY name");
                    foreach($stmt->fetchAll() as $row) {
                        $name = e($row['name']);
                        echo "<option value=\"{$name}\">{$name}</option>";
                    }
                ?>
            </select>
        </div>
        <div class="form-group">
            <label for="description"><i>Describe a little:</i></label>
            <input type="text" class="form-control" id="description" placeholder="Describe a little" name="description" maxlength="100" required>
        </div>
        <div class="form-group">
            <label for="amount"><i>How much did you spend?:</i></label>
            <input type="text" class="form-control numerical_ops" id="amount" autocomplete="off" placeholder="Amount" name="amount" value="" required>
        </div>
        <script>
            // Amount box: digits, "." and "+" only ("+" adds amounts up, e.g. 120+35.50).
            // Filtered after each change rather than per key, so Backspace, Delete, arrows, Tab,
            // paste and the number pad all keep working.
            window.addEventListener("load", function() {
                var partPattern = /^(\d+\.?\d*|\.\d+)$/;
                function amountParts(value) {
                    var parts = value.split("+");
                    for (var i = 0; i < parts.length; i++) {
                        if (!partPattern.test(parts[i])) {
                            return null;
                        }
                    }
                    return parts;
                }
                Array.from(document.getElementsByClassName("numerical_ops")).forEach(function(box) {
                    box.addEventListener("input", function() {
                        var cleaned = box.value.replace(/[^0-9.+]/g, "");
                        if (cleaned !== box.value) {
                            var caret = Math.max(0, box.selectionStart - (box.value.length - cleaned.length));
                            box.value = cleaned;
                            box.setSelectionRange(caret, caret);
                        }
                        box.setCustomValidity(box.value === "" || amountParts(box.value) ? "" : "Enter an amount like 250 or 120+35.50");
                    });
                    box.addEventListener("blur", function() {
                        var parts = box.value === "" ? null : amountParts(box.value);
                        if (!parts) {
                            return;
                        }
                        var sum = 0;
                        for (var i = 0; i < parts.length; i++) {
                            sum += Number(parts[i]);
                        }
                        box.value = sum.toFixed(2);
                    });
                });
            });
        </script>
        <div class="form-group">
            <label for="days"><button type="button" class="form-control" id="days_header" onclick="toggleDays();"><i>Expense distribution days:</i></button></label>
            <input type="number" class="form-control" id="days" autocomplete="off" placeholder="No. of days" name="days" step="1" value="0" style="display: none;" required>
        </div>
        <script>
            function toggleDays() {
                if(document.getElementById("days").style.display == "none") {
                    document.getElementById("days").style.display = "";
                    document.getElementById("days").focus();
                } else {
                    document.getElementById("days").style.display = "none";
                }
            }
        </script>
        <button type="submit" class="btn btn-default">Submit</button>
    </form>
</div>
<hr>
<div class="container">
    <div id="spendrecordsfilter" class="row">
        <div class="col-xs-5">
            <label for="from">From:</label>
            <input type="date" id="from" class="form-control" />
        </div>
        <div class="col-xs-5">
            <label for="to">To:</label>
            <input type="date" id="to" class="form-control" />
        </div>
        <div class="col-xs-2">
            <label for="refresh">&nbsp;</label>
            <button type="button" class="form-control" onclick="getSpendRecords();" id="refresh">
                <span class="glyphicon glyphicon-refresh" style="display: flex; justify-content: center; valign: center; color: green;"></span>
            </button>            
        </div>
    </div>
</div>
<div id="spendrecordsdiv" class="container">
</div>
<script>
    function getSpendRecords() {
        document.getElementById("spendrecordsdiv").innerHTML = "<img src=\"https://upload.wikimedia.org/wikipedia/commons/b/b9/Youtube_loading_symbol_1_(wobbly).gif\" />";
        var params = {
            from: document.getElementById("from").value,
            to: document.getElementById("to").value
        };
        appRequest("GET", "spendrecords.php", params, function(responseText) {
            document.getElementById("spendrecordsdiv").innerHTML = responseText.split("<chart_date/>")[0];
            drawChart(JSON.parse(responseText.split("<chart_date/>")[1]));
        });
    }
    function discardSpendRecord(id) {
        let text = "Are you sure you want to discard this spending entry?\nEither OK or Cancel.";
        if (confirm(text) == true) {
            appRequest("POST", "discard_spend_record.php", {id: id}, function() {
                getSpendRecords();
            });
        }
    }
</script>
<script>
    function convertTZ(date, tzString) {
        return new Date((typeof date === "string" ? new Date(date) : date).toLocaleString("en-US", {timeZone: tzString}));   
    }
    function getDoubleDigit(num) {
        if(num < 10) {
            return "0" + num;
        } else {
            return num;
        }
    }
    function setDefaultDateTime() {
        var datevar = convertTZ(new Date(), "Asia/Kolkata");
        document.getElementById("spendtimestamp").value = datevar.getFullYear() 
            + "-" + getDoubleDigit(datevar.getMonth() + 1) 
            + "-" + getDoubleDigit(datevar.getDate())
            + "T" + getDoubleDigit(datevar.getHours())
            + ":" + getDoubleDigit(datevar.getMinutes());
        document.getElementById("from").value = datevar.getFullYear() 
            + "-" + getDoubleDigit(datevar.getMonth() + 1) 
            + "-" + getDoubleDigit(datevar.getDate());
        document.getElementById("to").value = document.getElementById("from").value;
        document.getElementById("to").min = document.getElementById("from").value;
    }    
    window.addEventListener("load", e => {
        document.title = "Spend Analyser";
        setDefaultDateTime();        
        document.getElementById("from").addEventListener('change', e => {
            var day = new Date(document.getElementById("from").value);            
            document.getElementById("to").min = day.getFullYear() 
            + "-" + getDoubleDigit(day.getMonth() + 1) 
            + "-" + getDoubleDigit(day.getDate());
            if(document.getElementById("to").value < document.getElementById("from").value) {
                document.getElementById("to").value = day.getFullYear() 
                + "-" + getDoubleDigit(day.getMonth() + 1) 
                + "-" + getDoubleDigit(day.getDate());
            }           
        });
        getSpendRecords();
    });    
</script>
<script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>
<script type="text/javascript">    
    google.charts.load('current', {'packages':['corechart']});
    function drawChart(chart_date) {
        var data = google.visualization.arrayToDataTable(chart_date);
        var options = {
            title: 'My Spendings',
            backgroundColor: 'transparent',
            legend: {position: 'labeled', textStyle: {color: 'white'}},
            chartArea: {width: '90%', height: 'auto'},
            is3D: true
        };
        var chart = new google.visualization.PieChart(document.getElementById('piechart'));
        chart.draw(data, options);
    }
</script>
<div id="piechart"></div>
<hr>
<div class="container">
    <div id="dailytotalspendsfilter" class="row">
        <div class="col-xs-6">
            <input type="radio" name="summary" id="daily_total_spends" checked> Daily Total Spends
        </div>
        <div class="col-xs-6">
            <input type="radio" name="summary" id="weekday_total_spends"> Week Day Total Spends
        </div>        
    </div>
    <br>
    <div id="dailytotalspendsdiv">
        <div id="dailytotalspendsfilter" class="row">
            <div class="col-xs-10">
                <select type="date" id="limit" class="form-control">
                    <option value="30" selected>Last 30 days</option>
                    <option value="all">All</option>
                </select>
            </div>
            <div class="col-xs-2">
                <button type="button" class="form-control" onclick="getDailyTotalSpends();" id="refreshdailytotalspends">
                    <span class="glyphicon glyphicon-refresh" style="display: flex; justify-content: center; valign: center; color: green;"></span>
                </button>
            </div>
        </div>
        <div id="dailytotalspends" style="margin-top: 10px;"></div>
    </div>
</div>
<script>
    function getDailyTotalSpends() {
        document.getElementById("dailytotalspends").innerHTML = "<img src=\"https://upload.wikimedia.org/wikipedia/commons/b/b9/Youtube_loading_symbol_1_(wobbly).gif\" />";
        var params = {limit: document.getElementById("limit").value};
        if(document.getElementById("weekday_total_spends").checked) {
            params.weekdaywise = 1;
        } else {
            params.dailywise = 1;
        }
        appRequest("GET", "dailytotalspends.php", params, function(responseText) {
            document.getElementById("dailytotalspends").innerHTML = responseText;
            document.getElementById("dailytotalspends").scrollIntoView();
        });
    }
</script>
<hr>