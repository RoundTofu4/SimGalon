<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_DIR', __DIR__ . '/data');
define('DB_PATH', DB_DIR . '/simgalon.db');

/**
 * Get singleton PDO connection to SQLite and initialize schema if needed.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    if (!is_dir(DB_DIR)) {
        mkdir(DB_DIR, 0775, true);
    }

    $isNewDb = !file_exists(DB_PATH);
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    initSchema($pdo, $isNewDb);

    return $pdo;
}

/**
 * Initialize database tables and seed starter data on first run.
 */
function initSchema(PDO $pdo, bool $seedDemo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS groups (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS people (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            group_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS stock (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            filled_count INTEGER NOT NULL DEFAULT 0,
            empty_count INTEGER NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS gallon_replacements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            group_id INTEGER NOT NULL,
            group_name TEXT NOT NULL,
            person_id INTEGER NOT NULL,
            person_name TEXT NOT NULL,
            qty INTEGER NOT NULL DEFAULT 1,
            notes TEXT DEFAULT '',
            replaced_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS restock_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL,
            qty INTEGER NOT NULL,
            empty_used INTEGER NOT NULL DEFAULT 0,
            notes TEXT DEFAULT '',
            restocked_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT ''
        );

        CREATE TABLE IF NOT EXISTS notification_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone TEXT NOT NULL,
            message TEXT NOT NULL,
            status TEXT NOT NULL,
            response TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
    ");

    // Ensure singleton stock row exists
    $stockCount = (int) $pdo->query("SELECT COUNT(*) FROM stock WHERE id = 1")->fetchColumn();
    if ($stockCount === 0) {
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("INSERT INTO stock (id, filled_count, empty_count, updated_at) VALUES (1, ?, ?, ?)");
        $stmt->execute([$seedDemo ? 6 : 0, $seedDemo ? 2 : 0, $now]);
    }

    // Seed starter groups & people only when DB file was just created
    if ($seedDemo) {
        $groupCount = (int) $pdo->query("SELECT COUNT(*) FROM groups")->fetchColumn();
        if ($groupCount === 0) {
            $stmtGroup = $pdo->prepare("INSERT INTO groups (name) VALUES (?)");
            $stmtPerson = $pdo->prepare("INSERT INTO people (group_id, name) VALUES (?, ?)");

            $stmtGroup->execute(['Lantai 1']);
            $g1 = (int) $pdo->lastInsertId();
            foreach (['Andi', 'Budi', 'Citra'] as $person) {
                $stmtPerson->execute([$g1, $person]);
            }

            $stmtGroup->execute(['Lantai 2']);
            $g2 = (int) $pdo->lastInsertId();
            foreach (['Dewi', 'Eko', 'Fajar', 'Gita'] as $person) {
                $stmtPerson->execute([$g2, $person]);
            }
        }
    }
}

function getStock(PDO $pdo): array
{
    $row = $pdo->query("SELECT filled_count, empty_count, updated_at FROM stock WHERE id = 1")->fetch();
    return $row ?: ['filled_count' => 0, 'empty_count' => 0, 'updated_at' => date('Y-m-d H:i:s')];
}

function getGroupsWithPeople(PDO $pdo): array
{
    $groups = $pdo->query("SELECT id, name FROM groups ORDER BY name ASC")->fetchAll();
    $people = $pdo->query("SELECT id, group_id, name FROM people ORDER BY name ASC")->fetchAll();

    $byGroup = [];
    foreach ($people as $p) {
        $byGroup[(int) $p['group_id']][] = $p;
    }

    foreach ($groups as &$g) {
        $g['people'] = $byGroup[(int) $g['id']] ?? [];
    }
    unset($g);

    return $groups;
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function formatDateTime(string $dt): string
{
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    return date('d M Y, H:i', $ts);
}

/**
 * Get application settings with defaults.
 */
function getSettings(PDO $pdo): array
{
    $defaults = [
        'whapi_enabled' => '0',
        'whapi_url' => '',
        'whapi_api_key' => '',
        'whapi_phone' => '',
        'warning_threshold' => '1',
    ];

    $rows = $pdo->query("SELECT key, value FROM settings")->fetchAll();
    foreach ($rows as $row) {
        $defaults[$row['key']] = $row['value'];
    }

    return $defaults;
}

/**
 * Save key-value settings into SQLite.
 */
function saveSettings(PDO $pdo, array $values): void
{
    $stmt = $pdo->prepare("INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value");
    foreach ($values as $key => $val) {
        $stmt->execute([(string) $key, (string) $val]);
    }
}
