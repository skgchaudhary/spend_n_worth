<?php
    require __DIR__ . '/bootstrap.php';
    $user = require_login_api();
    $pdo = db();

    // "all", or a number of rows (days / weekdays) to show.
    $limit = null;
    if (($_GET['limit'] ?? '') !== 'all') {
        $limit = input_int($_GET['limit'] ?? null, 1, 36500);
        if ($limit === null) {
            app_fail(400, 'Invalid limit.');
        }
    }
    $limitclause = $limit === null ? "" : "LIMIT :limit";

    if(isset($_GET['dailywise'])) {
        $sql = "
            SELECT
                DATE(spendrecords.spendtimestamp) AS 'date',
                SUM(spendrecords.amount) AS 'amount'
                    FROM
                        spendrecords
                            WHERE
                                spendrecords.user = :user
                                    GROUP BY DATE(spendrecords.spendtimestamp)
                                        ORDER BY DATE(spendrecords.spendtimestamp) DESC
                                            $limitclause
        ";
    } else {
        $sql = "
            SELECT
            DAYNAME(spendrecords.spendtimestamp) AS 'date',
            SUM(spendrecords.amount) AS 'amount'
                FROM
                    spendrecords
                        WHERE
                            spendrecords.user = :user
                                GROUP BY DAYNAME(spendrecords.spendtimestamp)
                                    ORDER BY WEEKDAY(spendrecords.spendtimestamp) DESC
                                            $limitclause
        ";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(":user", $user);
    if ($limit !== null) {
        $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
    }
    $stmt->execute();
    $resultset = $stmt->fetchAll();
    echo "<table class=\"table table-bordered\" id=\"spend_detail\">";
    echo "
        <tr>
            <th>Date</th>
            <th>Amount</th>
        </tr>
    ";
    $total = 0;
    $count = 0;
    foreach($resultset as $row) {
        $date = e($row['date']);
        $amount = money($row['amount']);
        echo "
            <tr id=\"{$date}\">
                <td>{$date}</td>
                <td align=\"right\">{$amount}</td>
            </tr>
        ";
        $total = $total + (float) $row['amount'];
        $count++;
    }
    $average = $count > 0 ? $total / $count : 0;
    $total = money($total);
    $average = money($average);
    echo "
        <tr id=\"total\" style=\"font-size: 16px;\">
            <td><strong>Total</strong></td>
            <td align=\"right\"><strong>{$total}</strong></td>
        </tr>
        <tr id=\"average\" style=\"font-size: 16px;\">
            <td><strong>Overall Average</strong></td>
            <td align=\"right\"><strong>{$average}</strong></td>
        </tr>
    ";
    echo "</table>";
