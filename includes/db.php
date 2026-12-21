<?php
// ---------------------------------------------------------------
// Greengrove Pickleball - Settings, DB connection & auto-install
// ---------------------------------------------------------------

// Helper to read environment variables reliably across Apache/PHP configs
function env_val(string $key, string $default = ''): string
{
    $v = getenv($key);
    if ($v === false && isset($_ENV[$key]))    $v = $_ENV[$key];
    if ($v === false && isset($_SERVER[$key])) $v = $_SERVER[$key];
    if ($v === false || $v === null) return $default;
    return trim((string)$v);
}

// Support either a single DATABASE_URL (mysql://user:pass@host:port/dbname)
// OR separate DB_HOST / DB_PORT / DB_USER / DB_PASS / DB_NAME env vars.
$dbUrl = env_val('DATABASE_URL', '');
$parsed = $dbUrl !== '' ? parse_url($dbUrl) : false;

define('DB_HOST', env_val('DB_HOST', ($parsed['host'] ?? '') ?: '127.0.0.1'));
define('DB_PORT', env_val('DB_PORT', isset($parsed['port']) ? (string)$parsed['port'] : '3306'));
define('DB_USER', env_val('DB_USER', isset($parsed['user']) ? urldecode($parsed['user']) : 'root'));
define('DB_PASS', env_val('DB_PASS', isset($parsed['pass']) ? urldecode($parsed['pass']) : ''));
$urlDb = isset($parsed['path']) ? ltrim($parsed['path'], '/') : '';
define('DB_NAME', env_val('DB_NAME', $urlDb !== '' ? $urlDb : 'greengrove'));
define('DB_SSL',  filter_var(env_val('DB_SSL', 'false'), FILTER_VALIDATE_BOOLEAN)
    || stripos(DB_HOST, 'tidbcloud.com') !== false
    || stripos($dbUrl, 'ssl') !== false);

// Court operating settings
define('OPEN_HOUR', 6);             // 6:00 AM  - earliest start time
define('CLOSE_HOUR', 24);           // 12:00 AM (midnight) - cut-off / closing time
define('MIN_BOOKING_MINUTES', 30);  // shortest allowed booking
define('MAX_BOOKING_HOURS', 0);     // longest allowed booking in hours (0 = no limit)
define('BOOK_AHEAD_DAYS', 30);      // how far ahead customers can book
define('MAX_PLAYERS', 8);

date_default_timezone_set('Asia/Manila');

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (DB_SSL) {
        $ca = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
        if (defined('PDO::MYSQL_ATTR_SSL_CA') && is_file($ca)) {
            $opts[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        }
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
    }

    $baseDsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    $dsn     = $baseDsn . ';dbname=' . DB_NAME;

    try {
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $ex) {
            // Database doesn't exist yet (e.g. local XAMPP first run): create it
            $server = new PDO($baseDsn, DB_USER, DB_PASS, $opts);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        }
        install_schema($pdo);
    } catch (PDOException $ex) {
        http_response_code(500);
        exit('<h2>Database connection failed</h2><p>Attempting to connect to <code>'
            . htmlspecialchars(DB_HOST . ':' . DB_PORT) . '</code> (database: <code>' . htmlspecialchars(DB_NAME) . '</code>).</p>'
            . '<p>Make sure MySQL is running (XAMPP locally, or set <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_USER</code>, <code>DB_PASS</code>, <code>DB_NAME</code> in your Render Environment Variables for <strong>greengrove-1</strong>).</p><pre>'
            . htmlspecialchars($ex->getMessage()) . '</pre>');
    }
    return $pdo;
}

function install_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS courts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        surface VARCHAR(60) NOT NULL DEFAULT 'Outdoor',
        description VARCHAR(255),
        price_per_hour DECIMAL(10,2) NOT NULL DEFAULT 0,
        color VARCHAR(7) NOT NULL DEFAULT '#2e7d32',
        sort_order INT NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reservations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reference VARCHAR(20) NOT NULL UNIQUE,
        court_id INT NOT NULL,
        player_name VARCHAR(120) NOT NULL,
        email VARCHAR(120) NOT NULL,
        phone VARCHAR(30) NOT NULL,
        players INT NOT NULL DEFAULT 4,
        play_date DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        total DECIMAL(10,2) NOT NULL DEFAULT 0,
        payment_method ENUM('gcash','cash') NOT NULL DEFAULT 'cash',
        payment_status ENUM('unpaid','for_verification','paid') NOT NULL DEFAULT 'unpaid',
        payment_ref VARCHAR(60) NULL,
        payment_proof VARCHAR(255) NULL,
        notes TEXT,
        status ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_slot (court_id, play_date, start_time, end_time),
        INDEX idx_date (play_date),
        FOREIGN KEY (court_id) REFERENCES courts(id)
    ) ENGINE=InnoDB");

    // Auto-migrate payment columns one by one (compatible with both MySQL and TiDB)
    $cols = array_column($pdo->query('SHOW COLUMNS FROM reservations')->fetchAll(), 'Field');
    if (!in_array('payment_method', $cols, true)) {
        $pdo->exec("ALTER TABLE reservations ADD COLUMN payment_method ENUM('gcash','cash') NOT NULL DEFAULT 'cash'");
    }
    if (!in_array('payment_status', $cols, true)) {
        $pdo->exec("ALTER TABLE reservations ADD COLUMN payment_status ENUM('unpaid','for_verification','paid') NOT NULL DEFAULT 'unpaid'");
    }
    if (!in_array('payment_ref', $cols, true)) {
        $pdo->exec("ALTER TABLE reservations ADD COLUMN payment_ref VARCHAR(60) NULL");
    }
    if (!in_array('payment_proof', $cols, true)) {
        $pdo->exec("ALTER TABLE reservations ADD COLUMN payment_proof VARCHAR(255) NULL");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(60) PRIMARY KEY,
        v TEXT
    ) ENGINE=InnoDB");

    $defSettings = [
        'gcash_name'   => 'Greengrove Pickleball Club',
        'gcash_number' => '0917 000 0000',
        'gcash_qr'     => '',
    ];
    $insSet = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)');
    foreach ($defSettings as $k => $v) {
        $insSet->execute([$k, $v]);
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB");

    // Sample courts
    if ((int)$pdo->query('SELECT COUNT(*) FROM courts')->fetchColumn() === 0) {
        $seed = $pdo->prepare('INSERT INTO courts (name, surface, description, price_per_hour, color, sort_order) VALUES (?,?,?,?,?,?)');
        $seed->execute(['Court 1', 'Indoor',  'Covered court with LED lighting.', 400, '#2e7d32', 1]);
        $seed->execute(['Court 2', 'Indoor',  'Covered court with LED lighting.', 400, '#1565c0', 2]);
        $seed->execute(['Court 3', 'Outdoor', 'Open-air court, lights after 6 PM.', 250, '#ef6c00', 3]);
        $seed->execute(['Court 4', 'Outdoor', 'Open-air court, lights after 6 PM.', 250, '#6a1b9a', 4]);
    }

    // Default admin account: admin / admin123  (CHANGE THIS after first login)
    if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)')
            ->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT)]);
    }
}
