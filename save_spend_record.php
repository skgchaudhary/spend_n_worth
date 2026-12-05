<?php
    require __DIR__ . '/bootstrap.php';
    $user = require_login();
    require_post();
    csrf_verify();
    $pdo = db();

    $spendtimestamp = input_datetime($_POST['spendtimestamp'] ?? null);
    $spendtype = input_text($_POST['spendtype'] ?? null, 100);
    $description = input_text($_POST['description'] ?? null, 100);
    $amount = input_amount($_POST['amount'] ?? null);
    $days = input_int($_POST['days'] ?? '0', 0, 36500);

    if ($spendtimestamp === null) {
        app_fail(400, 'Enter when you spent.');
    }
    if ($description === null) {
        app_fail(400, 'Enter a description of up to 100 characters.');
    }
    if ($amount === null) {
        app_fail(400, 'Enter the amount as a number, e.g. 250 or 120.50.');
    }
    if ($days === null) {
        app_fail(400, 'Expense distribution days must be a whole number.');
    }
    $stmt = $pdo->prepare("SELECT 1 FROM spendtype WHERE name = :name");
    $stmt->execute([':name' => (string) $spendtype]);
    if ($spendtype === null || !$stmt->fetchColumn()) {
        app_fail(400, 'Pick a type of spend from the list.');
    }

    $pdo->beginTransaction();
    $sql = "INSERT INTO spendrecords(spendtimestamp, spendtype, description, amount, user) VALUES(:spendtimestamp, :spendtype, :description, :amount, :user)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':spendtimestamp' => $spendtimestamp,
        ':spendtype' => $spendtype,
        ':description' => $description,
        ':amount' => $amount,
        ':user' => $user,
    ]);
    $spendrecordsid = $pdo->lastInsertId();
    if($days > 1) {
        $sql = "INSERT INTO spendrecordsperiod(spendrecordsid, days) VALUES(:spendrecordsid, :days)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':spendrecordsid' => $spendrecordsid, ':days' => $days]);
    }
    $pdo->commit();
    redirect('index.php');
