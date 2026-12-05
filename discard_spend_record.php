<?php
    require __DIR__ . '/bootstrap.php';
    $user = require_login_api();
    require_post();
    csrf_verify();

    $id = input_int($_POST['id'] ?? null, 1, 4294967295);
    if ($id === null) {
        app_fail(400, 'Invalid record.');
    }

    // Only the owner's record can be discarded.
    $sql = "UPDATE spendrecords SET description = 'discarded', amount = 0.00 WHERE id = :id AND user = :user";
    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $id, ':user' => $user]);
    echo "OK";
