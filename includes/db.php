<?php
// ---------------------------------------------------------------
// Greengrove Pickleball - Settings, DB connection & auto-install
// ---------------------------------------------------------------

// MySQL credentials (XAMPP defaults)
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'greengrove');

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
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

    try {
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $ex) {
            // Database doesn't exist yet: create it on first run
            $server = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        }
        install_schema($pdo);
    } catch (PDOException $ex) {
        http_response_code(500);
        exit('<h2>Database connection failed</h2><p>Make sure MySQL is running in the XAMPP Control Panel and the credentials in <code>includes/db.php</code> are correct.</p><pre>'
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
        notes TEXT,
        status ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_slot (court_id, play_date, start_time, end_time),
        INDEX idx_date (play_date),
        FOREIGN KEY (court_id) REFERENCES courts(id)
    ) ENGINE=InnoDB");

    // Auto-migrate payment columns for existing installations
    $cols = array_column($pdo->query('SHOW COLUMNS FROM reservations')->fetchAll(), 'Field');
    if (!in_array('payment_method', $cols, true)) {
        $pdo->exec("ALTER TABLE reservations
            ADD COLUMN payment_method ENUM('gcash','cash') NOT NULL DEFAULT 'cash' AFTER total,
            ADD COLUMN payment_status ENUM('unpaid','for_verification','paid') NOT NULL DEFAULT 'unpaid' AFTER payment_method,
            ADD COLUMN payment_ref VARCHAR(60) NULL AFTER payment_status,
            ADD COLUMN payment_proof VARCHAR(255) NULL AFTER payment_ref");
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
