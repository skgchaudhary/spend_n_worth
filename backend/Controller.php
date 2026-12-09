<?php
/**
 * Controller.php: every API endpoint the frontend calls, one public method each.
 *
 * index.php picks the method from the request's route (see the table there), checks the
 * login and the CSRF token, and sends back what the method returns as JSON. Each method
 * validates its own input and stops with a JSON error (api_error) when it is wrong.
 */

declare(strict_types=1);

final class Controller
{
    private const LOGIN_FAILED = 'Invalid email or password.';
    private const MAX_ID = 4294967295; // INTEGER UNSIGNED

    /** @var string|null the logged-in user's email, or null on the endpoints that don't need a login */
    private $user;

    public function __construct(?string $user)
    {
        $this->user = $user;
    }

    /* -------------------------------------------------------------- */
    /* Session and login                                               */
    /* -------------------------------------------------------------- */

    /**
     * GET session: who is logged in, the CSRF token the frontend must send with every change,
     * and a one-time message for the login page (such as "Your session expired").
     */
    public function session(array $in): array
    {
        return [
            'loggedIn'  => $this->user !== null,
            'email'     => $this->user,
            'csrfToken' => csrf_token(),
            'message'   => flash_take(),
        ];
    }

    /**
     * POST login {email, password}. Passwords are stored only as password_hash() hashes; a user
     * row holding anything else, such as a plain-text password, can't log in (checkPassword).
     * Failed attempts are counted per network address to slow down password guessing.
     */
    public function login(array $in): array
    {
        if ($this->user !== null) {
            return ['email' => $this->user, 'csrfToken' => csrf_token()];
        }

        $email    = trim(input_string($in['email'] ?? null) ?? '');
        $password = $in['password'] ?? '';
        if (!is_string($password) || $password === '' || strlen($password) > 1024
            || strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            api_error(401, self::LOGIN_FAILED);
        }

        $pdo = db();
        $ip  = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        $this->loginAttemptsTable($pdo);
        if ($this->loginThrottled($pdo, $ip, $email)) {
            api_error(429, $this->throttledMessage());
        }

        $stmt = $pdo->prepare('SELECT email, pwd FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();

        $ok = false;
        if ($row) {
            $ok = $this->checkPassword($pdo, (string) $row['email'], (string) $row['pwd'], $password);
        } else {
            // Spend the same time as a real check, so response time doesn't reveal which emails exist.
            password_hash($password, PASSWORD_DEFAULT);
        }

        if (!$ok) {
            $this->loginRecordFailure($pdo, $ip, $email);
            api_error(401, self::LOGIN_FAILED);
        }

        $this->loginClearFailures($pdo, $ip, $email);
        login_user((string) $row['email']);
        return ['email' => (string) $row['email'], 'csrfToken' => csrf_token()];
    }

    /** POST logout: ends the session on the server. */
    public function logout(array $in): array
    {
        logout_user();
        return ['ok' => true];
    }

    /* -------------------------------------------------------------- */
    /* Spends                                                          */
    /* -------------------------------------------------------------- */

    /** GET spend-types: the types for the "Type of spend" list, in alphabetical order. */
    public function spendTypes(array $in): array
    {
        $types = db()->query('SELECT name FROM spendtype ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        return ['types' => array_map('strval', $types)];
    }

    /**
     * GET spends?from=Y-m-d&to=Y-m-d: for the date range (both days included), the spends
     * newest first and the total per type. Spends spread over 2 or more days are left out,
     * and discarded spends (amount 0) are left out of the details.
     * The amounts and the total are sent only while the numbers are shown (POST unlock).
     */
    public function listSpends(array $in): array
    {
        $from = input_date($in['from'] ?? null);
        $to   = input_date($in['to'] ?? null);
        if ($from === null || $to === null) {
            api_error(400, 'Pick a valid From and To date.');
        }
        $unlockedFor = $this->numbersUnlockedFor();
        $pdo    = db();
        $params = [':user' => $this->user, ':from' => $from, ':to' => $to];

        $stmt = $pdo->prepare("
            SELECT id, spendtimestamp, LEFT(DAYNAME(spendtimestamp), 3) AS weekday, spendtype, description, amount
                FROM spendrecords
                    WHERE user = :user
                        AND DATE(spendtimestamp) BETWEEN :from AND :to
                        AND amount > 0.00
                        AND id NOT IN (SELECT spendrecordsid FROM spendrecordsperiod)
                            ORDER BY spendtimestamp DESC, id DESC
        ");
        $stmt->execute($params);
        $details = [];
        foreach ($stmt->fetchAll() as $row) {
            $detail = [
                'id'          => (int) $row['id'],
                'weekday'     => (string) $row['weekday'],
                'when'        => (string) $row['spendtimestamp'],
                'type'        => (string) $row['spendtype'],
                'description' => (string) $row['description'],
            ];
            if ($unlockedFor > 0) {
                $detail['amount'] = (string) $row['amount'];
            }
            $details[] = $detail;
        }

        $stmt = $pdo->prepare('
            SELECT spendtype, SUM(amount) AS amount
                FROM spendrecords
                    WHERE user = :user
                        AND DATE(spendtimestamp) BETWEEN :from AND :to
                        AND id NOT IN (SELECT spendrecordsid FROM spendrecordsperiod)
                            GROUP BY spendtype
                                ORDER BY spendtype
        ');
        $stmt->execute($params);
        $summary = [];
        $total   = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $item = ['type' => (string) $row['spendtype']];
            if ($unlockedFor > 0) {
                $item['amount'] = money_value($row['amount']);
            }
            $summary[] = $item;
            $total += (float) $row['amount'];
        }

        return $this->withNumbers(
            ['from' => $from, 'to' => $to, 'details' => $details, 'summary' => $summary],
            $unlockedFor,
            ['total' => money_value($total)]
        );
    }

    /**
     * POST spends {spendtimestamp, spendtype, description, amount, days}. The amount may be a
     * sum such as "120+35.50". With 2 or more distribution days the spend is also recorded in
     * spendrecordsperiod.
     */
    public function createSpend(array $in): array
    {
        $spendtimestamp = input_datetime($in['spendtimestamp'] ?? null);
        $spendtype      = input_text($in['spendtype'] ?? null, 100);
        $description    = input_text($in['description'] ?? null, 100);
        $amount         = input_amount($in['amount'] ?? null);
        $days           = input_int($in['days'] ?? '0', 0, 36500);

        if ($spendtimestamp === null) {
            api_error(400, 'Enter when you spent.');
        }
        if ($description === null) {
            api_error(400, 'Enter a description of up to 100 characters.');
        }
        if ($amount === null) {
            api_error(400, 'Enter the amount as a number, e.g. 250 or 120.50.');
        }
        if ($days === null) {
            api_error(400, 'Expense distribution days must be a whole number from 0 to 36500.');
        }
        $pdo  = db();
        $stmt = $pdo->prepare('SELECT 1 FROM spendtype WHERE name = :name');
        $stmt->execute([':name' => (string) $spendtype]);
        if ($spendtype === null || !$stmt->fetchColumn()) {
            api_error(400, 'Pick a type of spend from the list.');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            INSERT INTO spendrecords(spendtimestamp, spendtype, description, amount, user)
                VALUES(:spendtimestamp, :spendtype, :description, :amount, :user)
        ');
        $stmt->execute([
            ':spendtimestamp' => $spendtimestamp,
            ':spendtype'      => $spendtype,
            ':description'    => $description,
            ':amount'         => $amount,
            ':user'           => $this->user,
        ]);
        $id = (int) $pdo->lastInsertId();
        if ($days > 1) {
            $stmt = $pdo->prepare('INSERT INTO spendrecordsperiod(spendrecordsid, days) VALUES(:id, :days)');
            $stmt->execute([':id' => $id, ':days' => $days]);
        }
        $pdo->commit();
        return ['id' => $id];
    }

    /**
     * POST spends/discard {id}: sets the spend's amount to 0 and its description to "discarded".
     * Only the owner's spend changes; any other id changes nothing.
     */
    public function discardSpend(array $in): array
    {
        $id = input_int($in['id'] ?? null, 1, self::MAX_ID);
        if ($id === null) {
            api_error(400, 'Invalid record.');
        }
        $stmt = db()->prepare("UPDATE spendrecords SET description = 'discarded', amount = 0.00 WHERE id = :id AND user = :user");
        $stmt->execute([':id' => $id, ':user' => $this->user]);
        return ['ok' => true];
    }

    /* -------------------------------------------------------------- */
    /* Totals                                                          */
    /* -------------------------------------------------------------- */

    /**
     * GET totals/daily?limit=30|all: the total per day that has spends, newest first, with the
     * sum and the average per day shown. Every spend counts, including spread ones.
     */
    public function dailyTotals(array $in): array
    {
        return $this->totals("
            SELECT DATE(spendtimestamp) AS label, SUM(amount) AS amount
                FROM spendrecords
                    WHERE user = :user
                        GROUP BY DATE(spendtimestamp)
                            ORDER BY DATE(spendtimestamp) DESC
        ", $in);
    }

    /** GET totals/weekday?limit=30|all: the total per day of the week, Sunday first. */
    public function weekdayTotals(array $in): array
    {
        // Grouped by WEEKDAY() as well, so MySQL's ONLY_FULL_GROUP_BY mode accepts the ORDER BY.
        return $this->totals("
            SELECT DAYNAME(spendtimestamp) AS label, SUM(amount) AS amount
                FROM spendrecords
                    WHERE user = :user
                        GROUP BY WEEKDAY(spendtimestamp), DAYNAME(spendtimestamp)
                            ORDER BY WEEKDAY(spendtimestamp) DESC
        ", $in);
    }

    private function totals(string $sql, array $in): array
    {
        // "all", or the number of rows (days or weekdays) to return.
        $limit = null;
        if (($in['limit'] ?? '') !== 'all') {
            $limit = input_int($in['limit'] ?? null, 1, 36500);
            if ($limit === null) {
                api_error(400, 'Invalid limit.');
            }
            $sql .= ' LIMIT :limit';
        }
        $stmt = db()->prepare($sql);
        $stmt->bindValue(':user', $this->user);
        if ($limit !== null) {
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }
        $stmt->execute();

        // The amounts, total and average are sent only while the numbers are shown (POST unlock).
        $unlockedFor = $this->numbersUnlockedFor();
        $rows  = [];
        $total = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $item = ['label' => (string) $row['label']];
            if ($unlockedFor > 0) {
                $item['amount'] = money_value($row['amount']);
            }
            $rows[] = $item;
            $total += (float) $row['amount'];
        }
        $average = $rows ? $total / count($rows) : 0;
        return $this->withNumbers(['rows' => $rows], $unlockedFor, ['total' => money_value($total), 'average' => money_value($average)]);
    }

    /* -------------------------------------------------------------- */
    /* Net worth                                                       */
    /* -------------------------------------------------------------- */

    /**
     * GET networth: every asset or debt with its yield and its value after the yield
     * ("amortized"), plus the total, the total after yields (amortization) and the difference (profit).
     *
     * The names and numbers are sent only while they are shown (POST unlock). While hidden the
     * answer holds the assets' ids only, so the page can show one hidden row per asset:
     * {"locked": true, "assets": [{"id": 2}, {"id": 5}]}.
     */
    public function listNetWorth(array $in): array
    {
        $unlockedFor = $this->numbersUnlockedFor();
        if ($unlockedFor === 0) {
            $stmt = db()->prepare('SELECT id FROM networth WHERE user = :user ORDER BY id');
            $stmt->execute([':user' => $this->user]);
            $assets = array_map(fn ($id) => ['id' => (int) $id], $stmt->fetchAll(PDO::FETCH_COLUMN));
            return $this->withNumbers(['assets' => $assets], 0, []);
        }

        $stmt = db()->prepare('
            SELECT networth.id, networth.name, networth.amount, networthyield.percent
                FROM networth
                    LEFT JOIN networthyield ON networthyield.networthid = networth.id
                        WHERE networth.user = :user
                            ORDER BY networth.id
        ');
        $stmt->execute([':user' => $this->user]);

        $assets       = [];
        $total        = 0.0;
        $amortization = 0.0;
        foreach ($stmt->fetchAll() as $row) {
            $amount    = (float) $row['amount'];
            $amortized = $amount + ($amount * ((float) $row['percent'] / 100));
            $assets[] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'amount'    => (string) $row['amount'],
                'percent'   => (string) ($row['percent'] ?? '0.00'),
                'amortized' => money_value($amortized),
            ];
            $total        += $amount;
            $amortization += $amortized;
        }
        return $this->withNumbers(['assets' => $assets], $unlockedFor, [
            'total'        => money_value($total),
            'amortization' => money_value($amortization),
            'profit'       => money_value($amortization - $total),
        ]);
    }

    /**
     * POST networth {id, name, amount, percent}: adds an asset when id is empty, otherwise
     * changes the owner's asset with that id. Negative amounts (debts) and yields are allowed.
     */
    public function saveNetWorth(array $in): array
    {
        $name    = input_text($in['name'] ?? null, 100);
        $amount  = input_amount($in['amount'] ?? null, true);
        $percent = input_amount($in['percent'] ?? '0', true);
        if ($name === null) {
            api_error(400, 'Enter an asset name of up to 100 characters.');
        }
        if ($amount === null || $percent === null) {
            api_error(400, 'Amount and yield must be numbers.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        $rawId = input_string($in['id'] ?? '') ?? '';
        if ($rawId === '') {
            $stmt = $pdo->prepare('INSERT INTO networth(name, amount, user) VALUES(:name, :amount, :user)');
            $stmt->execute([':name' => $name, ':amount' => $amount, ':user' => $this->user]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $id = input_int($rawId, 1, self::MAX_ID);
            // Only the owner can change an asset.
            $stmt = $pdo->prepare('SELECT id FROM networth WHERE id = :id AND user = :user FOR UPDATE');
            $stmt->execute([':id' => (int) $id, ':user' => $this->user]);
            if ($id === null || !$stmt->fetchColumn()) {
                $pdo->rollBack();
                api_error(404, 'Asset not found.');
            }
            $stmt = $pdo->prepare('UPDATE networth SET name = :name, amount = :amount WHERE id = :id AND user = :user');
            $stmt->execute([':name' => $name, ':amount' => $amount, ':id' => $id, ':user' => $this->user]);
        }
        $stmt = $pdo->prepare('
            INSERT INTO networthyield(networthid, percent) VALUES (:id, :percent)
                ON DUPLICATE KEY UPDATE percent = :percentupdate
        ');
        $stmt->execute([':id' => $id, ':percent' => $percent, ':percentupdate' => $percent]);
        $pdo->commit();
        return ['id' => $id];
    }

    /** POST networth/delete {id}: deletes the owner's asset (and its yield). Any other id changes nothing. */
    public function deleteNetWorth(array $in): array
    {
        $id = input_int($in['id'] ?? null, 1, self::MAX_ID);
        if ($id === null) {
            api_error(400, 'Invalid asset.');
        }
        $stmt = db()->prepare('DELETE FROM networth WHERE id = :id AND user = :user');
        $stmt->execute([':id' => $id, ':user' => $this->user]);
        return ['ok' => true];
    }

    /* -------------------------------------------------------------- */
    /* Hidden numbers                                                  */
    /* -------------------------------------------------------------- */

    /**
     * POST unlock {password}: the user's login password shows the numbers (spend amounts, totals,
     * and the net worth list with its asset names) for unlock_seconds (config.php), in this session only. A wrong password
     * counts as a failed login, so guessing it is paused the same way.
     */
    public function unlockNumbers(array $in): array
    {
        $password = $in['password'] ?? '';
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            api_error(400, 'Enter your password.');
        }

        $pdo   = db();
        $ip    = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $email = (string) $this->user;

        $this->loginAttemptsTable($pdo);
        if ($this->loginThrottled($pdo, $ip, $email)) {
            api_error(429, $this->throttledMessage());
        }

        $stmt = $pdo->prepare('SELECT email, pwd FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
        if (!$row || !$this->checkPassword($pdo, (string) $row['email'], (string) $row['pwd'], $password)) {
            $this->loginRecordFailure($pdo, $ip, $email);
            api_error(400, 'Wrong password.');
        }

        $this->loginClearFailures($pdo, $ip, $email);
        $seconds = $this->unlockSeconds();
        $_SESSION['numbers_unlocked_until'] = time() + $seconds;
        return ['ok' => true, 'unlockedFor' => $seconds];
    }

    /** POST lock: hides the numbers again before their time is up. */
    public function lockNumbers(array $in): array
    {
        unset($_SESSION['numbers_unlocked_until']);
        return ['ok' => true];
    }

    /** Seconds the numbers stay shown in this session; 0 while they are hidden. */
    private function numbersUnlockedFor(): int
    {
        $until = $_SESSION['numbers_unlocked_until'] ?? 0;
        if (!is_int($until)) {
            return 0;
        }
        return min(max(0, $until - time()), $this->unlockSeconds());
    }

    private function unlockSeconds(): int
    {
        return max(1, (int) (app_config()['unlock_seconds'] ?? 300));
    }

    /**
     * An answer with "locked", and while the numbers are shown also "unlockedFor" (the seconds
     * left) and $numbers, the totals that are left out while they are hidden.
     */
    private function withNumbers(array $answer, int $unlockedFor, array $numbers): array
    {
        if ($unlockedFor === 0) {
            return ['locked' => true] + $answer;
        }
        return ['locked' => false, 'unlockedFor' => $unlockedFor] + $answer + $numbers;
    }

    /* -------------------------------------------------------------- */
    /* Login helpers                                                   */
    /* -------------------------------------------------------------- */

    /**
     * Whether $password is the user's password. Only a password_hash() hash is accepted: a stored
     * value that isn't one, such as a password typed into the database as plain text, never
     * matches. A hash made with older settings is replaced with a fresh one once it matches.
     */
    private function checkPassword(PDO $pdo, string $email, string $stored, string $password): bool
    {
        if (password_get_info($stored)['algoName'] === 'unknown') {
            error_log("[spend_n_worth] The password stored for $email is not a hash, so it can't log in."
                . ' Reset it with a hash from tools/hash-password.php (docs/SETUP.md, "Managing accounts").');
            password_hash($password, PASSWORD_DEFAULT); // same time as a real check
            return false;
        }
        if (!password_verify($password, $stored)) {
            return false;
        }
        if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            $this->savePasswordHash($pdo, $email, $password);
        }
        return true;
    }

    private function throttledMessage(): string
    {
        $minutes = (int) ceil(((int) (app_config()['login_window_seconds'] ?? 900)) / 60);
        return "Too many failed attempts. Try again in $minutes minutes.";
    }

    private function savePasswordHash(PDO $pdo, string $email, string $password): void
    {
        $stmt = $pdo->prepare('UPDATE users SET pwd = :pwd WHERE email = :email');
        $stmt->execute([':pwd' => password_hash($password, PASSWORD_DEFAULT), ':email' => $email]);
    }

    /** Failed logins are kept in the database, so clearing cookies doesn't reset the count. */
    private function loginAttemptsTable(PDO $pdo): void
    {
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS login_attempts (
                id INTEGER UNSIGNED NOT NULL AUTO_INCREMENT,
                ip VARCHAR(45) NOT NULL,
                email VARCHAR(100) NOT NULL,
                attempted_at DATETIME NOT NULL,
                PRIMARY KEY(id),
                INDEX idx_ip_time (ip, attempted_at),
                INDEX idx_email_time (email, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ');
    }

    private function loginThrottled(PDO $pdo, string $ip, string $email): bool
    {
        $cfg    = app_config();
        $window = (int) ($cfg['login_window_seconds'] ?? 900);

        $stmt = $pdo->prepare('
            SELECT COUNT(*) AS from_ip, COALESCE(SUM(email = :email), 0) AS for_account
                FROM login_attempts
                    WHERE ip = :ip AND attempted_at > NOW() - INTERVAL :window SECOND
        ');
        $stmt->bindValue(':email', $email);
        $stmt->bindValue(':ip', $ip);
        $stmt->bindValue(':window', $window, PDO::PARAM_INT);
        $stmt->execute();
        $counts = $stmt->fetch();

        return (int) $counts['from_ip'] >= (int) ($cfg['login_max_attempts_per_ip'] ?? 10)
            || (int) $counts['for_account'] >= (int) ($cfg['login_max_attempts_per_account'] ?? 5);
    }

    private function loginRecordFailure(PDO $pdo, string $ip, string $email): void
    {
        $stmt = $pdo->prepare('INSERT INTO login_attempts(ip, email, attempted_at) VALUES(:ip, :email, NOW())');
        $stmt->execute([':ip' => $ip, ':email' => $email]);
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }

    private function loginClearFailures(PDO $pdo, string $ip, string $email): void
    {
        $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip = :ip AND email = :email');
        $stmt->execute([':ip' => $ip, ':email' => $email]);
    }
}
