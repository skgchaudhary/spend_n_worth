<?php
    require __DIR__ . '/bootstrap.php';
    $user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <title><?= $user === null ? 'Login' : 'Spend Analyser' ?></title>
        <?php
            include __DIR__ . '/library.php';
        ?>
    </head>
    <body>
        <?php
            if ($user === null) {
                include __DIR__ . '/login.php';
            } else {
                include __DIR__ . '/display.php';
            }
        ?>
    </body>
</html>
