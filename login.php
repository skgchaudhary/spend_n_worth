<?php
    // Only shown through index.php.
    if (!defined('APP_BOOTSTRAPPED')) {
        header('Location: index.php');
        exit;
    }
    $flash = flash_take();
?>
<div class="container">
    <h2>Login</h2>
    <?php if ($flash !== null) { ?>
        <p role="alert" style="color: #ff6b6b !important;"><?= e($flash) ?></p>
    <?php } ?>
    <form action="login_process.php" method="post">
    <?= csrf_field() ?>
    <div class="form-group">
        <label for="email">Email:</label>
        <input type="email" class="form-control" id="email" autocomplete="username" placeholder="Enter email" name="email" maxlength="100" required autofocus>
    </div>
    <div class="form-group">
        <label for="pwd">Password:</label>
        <input type="password" class="form-control" id="pwd" autocomplete="current-password" placeholder="Enter password" name="pwd" required>
    </div>
    <button type="submit" class="btn btn-default">Submit</button>
    </form>
</div>
