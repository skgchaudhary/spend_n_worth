<?php
    require __DIR__ . '/bootstrap.php';

    if(isset($_POST['save'])) {
        $user = require_login();
        csrf_verify();
        $pdo = db();

        $name = input_text($_POST['name'] ?? null, 100);
        $amount = input_amount($_POST['amount'] ?? null, true);
        $percent = input_amount($_POST['percent'] ?? '0', true);
        if ($name === null) {
            app_fail(400, 'Enter an asset name of up to 100 characters.');
        }
        if ($amount === null || $percent === null) {
            app_fail(400, 'Amount and yield must be numbers.');
        }

        $pdo->beginTransaction();
        if(($_POST['networthid'] ?? '') === "") {
            $sql = "INSERT INTO networth(name, amount, user) VALUES(:name, :amount, :user)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':name' => $name, ':amount' => $amount, ':user' => $user]);
            $networthid = (int) $pdo->lastInsertId();
        } else {
            $networthid = input_int($_POST['networthid'], 1, 4294967295);
            // Only the owner can edit an asset.
            $stmt = $pdo->prepare("SELECT id FROM networth WHERE id = :id AND user = :user FOR UPDATE");
            $stmt->execute([':id' => (int) $networthid, ':user' => $user]);
            if ($networthid === null || !$stmt->fetchColumn()) {
                $pdo->rollBack();
                app_fail(404, 'Asset not found.');
            }
            $sql = "UPDATE networth SET name = :name, amount = :amount WHERE id = :id AND user = :user";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':name' => $name, ':amount' => $amount, ':id' => $networthid, ':user' => $user]);
        }
        $sql = "INSERT INTO networthyield(networthid, percent) VALUES (:networthid, :percent) ON DUPLICATE KEY UPDATE percent = :percentupdate";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':networthid' => $networthid, ':percent' => $percent, ':percentupdate' => $percent]);
        $pdo->commit();
        redirect('networth.php');
    }
    if(isset($_POST['remove'])) {
        $user = require_login_api();
        csrf_verify();
        $id = input_int($_POST['id'] ?? null, 1, 4294967295);
        if ($id === null) {
            app_fail(400, 'Invalid asset.');
        }
        // Only the owner can remove an asset.
        $stmt = db()->prepare("DELETE FROM networth WHERE id = :id AND user = :user");
        $stmt->execute([':id' => $id, ':user' => $user]);
        echo "OK";
        exit;
    }
    if(isset($_GET['display'])) {
        $user = require_login_api();
        $sql = "
            SELECT
                networth.id,
                networth.name,
                networth.amount,
                networthyield.percent
                    FROM
                        networth
                            LEFT JOIN networthyield ON networthyield.networthid = networth.id
                                WHERE
                                    networth.user = :user
        ";
        $stmt = db()->prepare($sql);
        $stmt->execute([':user' => $user]);
        $resultset = $stmt->fetchAll();
        echo "<h3 class=\"form-control\">Net Worth Details</h3>";
        echo "<table class=\"table table-bordered\" id=\"networth_details\">";
        echo "
            <tr>
                <th width=\"5%\"></th>
                <th>Asset</th>
                <th>Amount</th>
                <th>Yield</th>
                <th width=\"5%\"></th>
            </tr>
        ";
        $total = 0;
        $totalamortization = 0;
        foreach($resultset as $row) {
            $id = (int) $row['id'];
            $name = e($row['name']);
            $rawamount = e($row['amount']);
            $percent = e($row['percent'] ?? '0.00');
            $amount = money($row['amount']);
            $amortizedvalue = (float)$row['amount'] + ((float)$row['amount'] * ((float)$row['percent'] / 100));
            $amortized = money($amortizedvalue);
            // Values go in data-* attributes (escaped), never into JavaScript code.
            echo "
                <tr id=\"{$id}\">
                    <td>
                        <span class=\"glyphicon glyphicon-pencil\" data-id=\"{$id}\" data-name=\"{$name}\" data-amount=\"{$rawamount}\" data-percent=\"{$percent}\" onclick=\"setEditNetWorth(this);\"></span>
                    </td>
                    <td>{$name}</td>
                    <td align=\"right\">{$amount} <br><span style=\"color: green;\">{$amortized}</span></td>
                    <td align=\"right\">{$percent}</td>
                    <td>
                        <span class=\"glyphicon glyphicon-remove\" onclick=\"discardNetWorth({$id});\"></span>
                    </td>
                </tr>
            ";
            $total = $total + (float) $row['amount'];
            $totalamortization = $totalamortization + $amortizedvalue;
        }
        $total_display = money($total);
        $totalamortization_display = money($totalamortization);
        $profit = money($totalamortization - $total);
        echo "
            <tr id=\"total\" style=\"font-size: 16px;\">
                <td></td>
                <td><strong>Total</strong></td>
                <td align=\"right\"><strong>{$total_display}</strong></td>
                <td></td>
                <td></td>
            </tr>
            <tr id=\"total\" style=\"font-size: 16px;\">
                <td></td>
                <td><strong>Amortization</strong></td>
                <td align=\"right\"><strong><span style=\"color: green;\">{$totalamortization_display}</span></strong></td>
                <td></td>
                <td></td>
            </tr>
            <tr id=\"total\" style=\"font-size: 16px;\">
                <td></td>
                <td><strong>Profit</strong></td>
                <td align=\"right\"><strong><span style=\"color: green;\">{$profit}</span></strong></td>
                <td></td>
                <td></td>
            </tr>
        ";
        echo "</table>";
    }
