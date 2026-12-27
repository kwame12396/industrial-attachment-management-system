<?php

declare(strict_types=1);

/*
 * php bin/install.php                          create the database and tables
 * php bin/install.php --coordinator=you@x.com  also create a coordinator (asks for their name)
 * php bin/install.php --demo                   also add invented demo data (local only)
 * php bin/install.php --reset --demo           wipe the tables first (local only)
 */

use App\App;
use App\Core\Config;
use App\Core\Db;
use App\Core\PasswordPolicy;
use App\Core\Schema;
use App\Core\Session;
use App\Domain\Role;
use App\Services\DemoData;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/src/autoload.php';
date_default_timezone_set('Africa/Gaborone');

$options = getopt('', ['demo', 'reset', 'coordinator:', 'name:']) ?: [];
// getopt returns a list when an option is given twice; only plain text is used.
$text = static fn (string $key): string => is_string($options[$key] ?? null) ? $options[$key] : '';
$config = Config::load($root . '/.env');
$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

if ((isset($options['demo']) || isset($options['reset'])) && $config->isProduction()) {
    $fail('--demo and --reset only work when APP_ENV=local.');
}

try {
    Schema::createDatabase($config);
    $db = Db::connect($config);
    if (isset($options['reset'])) {
        Schema::drop($db);
    }
    if (Schema::tables($db) === []) {
        Schema::load($db, $root . '/database/schema.sql');
        echo 'Tables created.' . PHP_EOL;
    } else {
        echo 'Tables already exist, so they were left as they are.' . PHP_EOL;
    }

    $store = [];
    $app = new App($config, $db, new Session($store), $root);

    if (isset($options['demo'])) {
        if ($db->int('SELECT COUNT(*) FROM users') > 0) {
            $fail('Demo data needs an empty database. Add --reset to wipe this one.');
        }
        $password = getenv('DEMO_PASSWORD') ?: 'demo-' . bin2hex(random_bytes(5));
        (new DemoData($db, $app->placements))->load($password);
        echo 'Demo data added. Sign in as coordinator@, student@, supervisor@ or lecturer@example.com' . PHP_EOL;
        echo "Password for all of them: {$password}" . PHP_EOL;
    }

    if (isset($options['coordinator'])) {
        $email = mb_strtolower($text('coordinator'));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $fail('That is not a valid email address.');
        }
        $name = $text('name') ?: (string) readline('Full name: ');
        // The account starts with a password nobody knows. The link below sets the real one.
        $id = $db->insert('users', [
            'email' => $email, 'password_hash' => PasswordPolicy::hash(bin2hex(random_bytes(20))),
            'role' => Role::COORDINATOR, 'full_name' => $name === '' ? 'Coordinator' : $name, 'status' => 'active',
        ]);
        echo 'Open this link within an hour to choose a password:' . PHP_EOL . $app->auth->issueLink($id, 60) . PHP_EOL;
    }
} catch (PDOException $e) {
    $fail(Db::isDuplicate($e) ? 'That email already has an account.' : 'Database problem: ' . $e->getMessage());
} catch (RuntimeException $e) {
    $fail($e->getMessage());
}
