<?php
    require __DIR__ . '/bootstrap.php';
    $user = require_login_api();
    $pdo = db();

    $from = input_date($_GET['from'] ?? null);
    $to = input_date($_GET['to'] ?? null);
    if ($from === null || $to === null) {
        app_fail(400, 'Pick a valid From and To date.');
    }

    $sql = "
        SELECT
            id,
            spendtimestamp,
            LEFT(DAYNAME(spendtimestamp), 3) AS 'weekday',
            spendtype,
            description,
            amount
                FROM
                    spendrecords
                        WHERE
                            user = :user
                            AND DATE(spendtimestamp) BETWEEN :from AND :to
                            AND amount > 0.00
                            AND id NOT IN (SELECT spendrecordsperiod.spendrecordsid FROM spendrecordsperiod)
                                ORDER BY spendtimestamp DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user' => $user, ':from' => $from, ':to' => $to]);
    $resultset = $stmt->fetchAll();
    echo "<br>";
    echo "<button class=\"form-control\" data-toggle=\"collapse\" data-target=\"#spend_detail\"><strong>Show Spend Details</strong></button>";
    echo "<table class=\"table table-bordered collapse\" id=\"spend_detail\">";
    echo "
        <tr>
            <th>When</th>
            <th>Spend Type</th>
            <th>Description</th>
            <th>Amount</th>
            <th></th>
        </tr>
    ";
    foreach($resultset as $row) {
        $id = (int) $row['id'];
        $weekday = e($row['weekday']);
        $when = e($row['spendtimestamp']);
        $spendtype = e($row['spendtype']);
        $description = e($row['description']);
        $amount = e($row['amount']);
        echo "
            <tr id=\"{$id}\">
                <td>{$weekday}<br>{$when}</td>
                <td>{$spendtype}</td>
                <td>{$description}</td>
                <td align=\"right\">{$amount}</td>
                <th><button type=\"button\" class=\"form-control close\" onclick=\"discardSpendRecord({$id});\">X</button></th>
            </tr>
        ";
    }
    echo "</table>";
    $sql = "
        SELECT
            spendtype,
            SUM(amount) AS 'amount'
                FROM
                    spendrecords
                        WHERE
                            user = :user
                            AND DATE(spendtimestamp) BETWEEN :from AND :to
                            AND id NOT IN (SELECT spendrecordsperiod.spendrecordsid FROM spendrecordsperiod)
                                GROUP BY spendtype
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user' => $user, ':from' => $from, ':to' => $to]);
    $resultset = $stmt->fetchAll();
    echo "<h3>Spend Summary</h3>";
    echo "<table class=\"table table-bordered\" id=\"spend_summary\">";
    echo "
        <tr>
            <th>Spend Type</th>
            <th>Amount</th>
        </tr>
    ";
    $total = 0;
    $chart_data = [];
    array_push($chart_data, array("Spend Type", "Amount"));
    foreach($resultset as $row) {
        $spendtype = e($row['spendtype']);
        $amount = money($row['amount']);
        echo "
            <tr id=\"{$spendtype}\">
                <td>{$spendtype}</td>
                <td align=\"right\">{$amount}</td>
            </tr>
        ";
        $total = $total + (float) $row['amount'];
        array_push($chart_data, array((string) $row['spendtype'], (int) $row['amount']));
    }
    $total = money($total);
    echo "
        <tr id=\"total\">
            <td><strong>Total</strong></td>
            <td align=\"right\"><strong>$total</strong></td>
        </tr>
    ";
    echo "</table>";
    echo "<chart_date/>" . json_encode($chart_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
