<?php
// Database steps for the Railway entrypoint, run as the domainmod user.
//   check    -> 0 connected (prints "installed VERSION", "empty" or "partial"),
//               2 credentials or database refused, 3 unreachable
//   clear    -> drops the tables of an install that was cut off before it finished
//   install  -> walks DomainMOD's own installer over loopback (RAILWAY_INSTALL_URL)
//   password -> gives ADMIN_USERNAME the ADMIN_PASSWORD when the variable has changed
$env = fn(string $k): string => (string) getenv($k);
$fail = function (string $m, int $code = 1): never { echo $m, "\n"; exit($code); };

try {
    $db = new PDO('mysql:host=' . $env('DOMAINMOD_DATABASE_HOST') . ';dbname=' . $env('DOMAINMOD_DATABASE') . ';charset=utf8mb4',
        $env('DOMAINMOD_USER'), $env('DOMAINMOD_PASSWORD'), [PDO::ATTR_TIMEOUT => 5, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    $code = $e->errorInfo[1] ?? 0;
    // 1044/1045/1698: the server refused these credentials; 1049: no such database.
    $fail(preg_replace('/^SQLSTATE\[\w+\] (\[\d+\] )?/', '', $e->getMessage()), in_array($code, [1044, 1045, 1049, 1698], true) ? 2 : 3);
}
$tables = fn(): array => $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN);
// The installer writes the settings row last, so a database without it never finished.
$state = function () use ($db, $tables): string {
    $t = $tables();
    if (!$t) return 'empty';
    $v = in_array('settings', $t, true) ? $db->query('SELECT db_version FROM settings LIMIT 1')->fetchColumn() : false;
    return $v ? "installed $v" : 'partial';
};
$applied = '/data/railway/admin-password';
$remember = function () use ($applied, $env): void {
    file_put_contents("$applied.new", password_hash($env('ADMIN_PASSWORD'), PASSWORD_DEFAULT));
    chmod("$applied.new", 0600);
    rename("$applied.new", $applied);
};

switch ($argv[1] ?? '') {
case 'check':
    echo $state(), "\n";
    exit(0);

case 'clear':
    // Only what a cut-off install left: nobody can have signed in, since the site never opened.
    if ($state() !== 'partial') $fail('nothing to clear');
    $t = $tables();
    if (!in_array('creation_types', $t, true)) $fail('The database holds tables that are not DomainMOD\'s: ' . implode(', ', array_slice($t, 0, 5)));
    if (in_array('users', $t, true) && $db->query('SELECT COUNT(*) FROM users WHERE number_of_logins > 0')->fetchColumn() > 0) {
        $fail('The settings table is empty, but accounts in it have been used. Restore the database from a backup.');
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($t as $name) $db->exec('DROP TABLE `' . str_replace('`', '``', $name) . '`');
    exit(0);

case 'install':
    $base = $env('RAILWAY_INSTALL_URL');
    $host = $env('RAILWAY_PUBLIC_DOMAIN') ?: 'localhost';
    $cookies = [];
    $request = function (string $path, ?array $post = null) use (&$cookies, $base, $host): array {
        $c = curl_init($base . $path);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 240, CURLOPT_HTTPHEADER => [
            "Host: $host", 'X-Forwarded-Proto: https', "Referer: https://$host/install/ready/",
            'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($cookies), $cookies)),
        ], CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$cookies, &$location) {
            if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;\r\n]*)/i', $line, $m)) $cookies[$m[1]] = $m[2];
            if (preg_match('/^Location:\s*(\S+)/i', $line, $m)) $location = $m[1];
            return strlen($line);
        }]);
        $location = '';
        if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
        $body = curl_exec($c);
        if ($body === false) throw new RuntimeException("$path: " . curl_error($c));
        return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $body, $location];
    };
    $steps = [
        'language' => ['new_language' => 'en_US.UTF-8'],
        'currency' => ['new_currency' => $env('DEFAULT_CURRENCY')],
        'timezone' => ['new_timezone' => $env('DEFAULT_TIME_ZONE')],
        'administrator' => ['new_admin_first_name' => 'DomainMOD', 'new_admin_last_name' => 'Administrator',
            'new_admin_username' => $env('ADMIN_USERNAME'), 'new_admin_email' => $env('ADMIN_EMAIL'),
            'new_admin_password' => $env('ADMIN_PASSWORD'), 'new_admin_password_confirmation' => $env('ADMIN_PASSWORD')],
        'email-system' => ['new_system_email' => $env('ADMIN_EMAIL')],
    ];
    $token = null;
    foreach ($steps as $step => $fields) {
        [$status, $body] = $request("/install/$step/");
        if ($status !== 200 || !preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $body, $m)) $fail("The installer's $step step answered $status without its form.");
        $token = $m[1];
        // A dropdown takes only its own options.
        foreach (['new_currency', 'new_timezone'] as $select) {
            if (isset($fields[$select]) && !preg_match('/<option value="' . preg_quote(htmlspecialchars($fields[$select]), '/') . '"/', $body)) {
                $fail("\"{$fields[$select]}\" is not one of the installer's choices for its $step step.", 4);
            }
        }
        [$status, $body] = $request("/install/$step/", $fields + ['csrf_token' => $token]);
        if ($status !== 302) {
            preg_match_all('/<[^>]*(?:invalid-feedback|field-error)[^>]*>(.*?)<\//s', $body, $e);
            $fail("The installer refused its $step step. " . trim(strip_tags(implode(' ', $e[1]))));
        }
    }
    $request('/install/ready/');
    [$status, , $location] = $request('/install/go.php', ['csrf_token' => $token]);
    if (!str_starts_with($state(), 'installed')) $fail("The installer's last step answered $status and left the database unfinished.");
    $remember();
    exit(0);

case 'password':
    $old = is_file($applied) ? trim((string) file_get_contents($applied)) : '';
    if ($old !== '' && password_verify($env('ADMIN_PASSWORD'), $old)) exit(0);
    $q = $db->prepare('SELECT id, password FROM users WHERE username = ?');
    $q->execute([$env('ADMIN_USERNAME')]);
    $user = $q->fetch(PDO::FETCH_ASSOC);
    if (!$user) $fail('There is no account named ' . $env('ADMIN_USERNAME') . ', so ADMIN_PASSWORD was not applied.');
    // Without the volume's record there is no telling whether the variable changed: leave the account alone.
    if ($old !== '') {
        $db->beginTransaction();
        $db->prepare('UPDATE users SET password = ?, new_password = 0, password_sign_in = 1, active = 1, update_time = UTC_TIMESTAMP() WHERE id = ?')
            ->execute([password_hash($env('ADMIN_PASSWORD'), PASSWORD_DEFAULT), $user['id']]);
        $db->exec("DELETE FROM sign_in_limits WHERE kind IN ('name', 'address')");
        $db->commit();
        echo 'ADMIN_PASSWORD changed: the account ' . $env('ADMIN_USERNAME') . " has the new password\n";
    }
    $remember();
    exit(0);
}
exit(64);
