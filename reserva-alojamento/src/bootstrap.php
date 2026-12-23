<?php
declare(strict_types=1);

// Configuração local: altere para o fuso da hospedagem, se necessário.
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'America/Sao_Paulo');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('reserva_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $dbPath = getenv('DB_PATH') ?: dirname(__DIR__) . '/data/reservas.sqlite';
    $directory = dirname($dbPath);
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível criar a pasta do banco de dados.');
    }

    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    initializeDatabase($pdo);
    return $pdo;
}

function initializeDatabase(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS rooms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    capacity INTEGER NOT NULL CHECK (capacity IN (4, 8, 12)),
    has_bathroom INTEGER NOT NULL CHECK (has_bathroom IN (0, 1)),
    description TEXT NOT NULL DEFAULT ''
);
CREATE TABLE IF NOT EXISTS beds (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    room_id INTEGER NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
    label TEXT NOT NULL,
    bed_type TEXT NOT NULL DEFAULT 'Cama simples',
    position TEXT NOT NULL DEFAULT 'Não se aplica',
    near_door INTEGER NOT NULL DEFAULT 0,
    near_window INTEGER NOT NULL DEFAULT 0,
    morning_sun INTEGER NOT NULL DEFAULT 0,
    no_direct_sun INTEGER NOT NULL DEFAULT 0,
    notes TEXT NOT NULL DEFAULT '',
    price_cents INTEGER NOT NULL DEFAULT 9500 CHECK (price_cents >= 0),
    UNIQUE(room_id, label)
);
CREATE TABLE IF NOT EXISTS reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    public_code TEXT NOT NULL UNIQUE,
    access_key_hash TEXT NOT NULL,
    guest_name TEXT NOT NULL,
    guest_email TEXT NOT NULL,
    starts_at INTEGER NOT NULL,
    ends_at INTEGER NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('AWAITING_PAYMENT', 'CONFIRMED', 'CANCELLED', 'EXPIRED')),
    payment_status TEXT NOT NULL DEFAULT 'NOT_CONFIGURED',
    expires_at INTEGER,
    created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS reservation_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL REFERENCES reservations(id) ON DELETE CASCADE,
    bed_id INTEGER NOT NULL REFERENCES beds(id),
    nightly_price_cents INTEGER NOT NULL,
    UNIQUE(reservation_id, bed_id)
);
CREATE INDEX IF NOT EXISTS idx_reservation_period ON reservations(starts_at, ends_at, status, expires_at);
CREATE INDEX IF NOT EXISTS idx_reservation_items_bed ON reservation_items(bed_id, reservation_id);
SQL);

    $count = (int)$pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
    if ($count > 0) return;

    $pdo->beginTransaction();
    try {
        $roomStmt = $pdo->prepare('INSERT INTO rooms(name, capacity, has_bathroom, description) VALUES (?, ?, ?, ?)');
        $bedStmt = $pdo->prepare('INSERT INTO beds(room_id, label, bed_type, position, near_door, near_window, morning_sun, no_direct_sun, notes, price_cents) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $rooms = [
            ['Quarto 01', 4, 1, 'Quarto para quatro pessoas, com banheiro privativo.'],
            ['Quarto 02', 8, 0, 'Quarto coletivo para oito pessoas, sem banheiro privativo.'],
            ['Quarto 03', 12, 1, 'Quarto coletivo para doze pessoas, com banheiro privativo.'],
        ];
        foreach ($rooms as [$name, $capacity, $bathroom, $description]) {
            $roomStmt->execute([$name, $capacity, $bathroom, $description]);
            $roomId = (int)$pdo->lastInsertId();
            for ($i = 1; $i <= $capacity; $i++) {
                $upper = $i % 2 === 0;
                $isBunk = $capacity !== 4 || $i > 2;
                $label = sprintf('V%02d', $i);
                $type = $isBunk ? 'Beliche' : 'Cama de solteiro';
                $position = $isBunk ? ($upper ? 'Em cima' : 'Em baixo') : 'Não se aplica';
                $nearDoor = in_array($i, [1, 2], true) ? 1 : 0;
                $nearWindow = in_array($i, [$capacity - 1, $capacity], true) ? 1 : 0;
                $morningSun = $nearWindow && $i % 2 === 0 ? 1 : 0;
                $noDirectSun = $nearDoor ? 1 : 0;
                $notes = $nearWindow ? 'Próxima à janela.' : ($nearDoor ? 'Próxima à porta.' : 'Área interna do quarto.');
                $bedStmt->execute([$roomId, $label, $type, $position, $nearDoor, $nearWindow, $morningSun, $noDirectSun, $notes, 9500]);
            }
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function textLength(string $value): int
{
    $matched = preg_match_all('/./us', $value, $characters);
    return $matched === false ? strlen($value) : $matched;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $sent = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals(csrfToken(), $sent)) {
        http_response_code(403);
        throw new RuntimeException('A sessão expirou ou o formulário não é válido. Atualize a página e tente novamente.');
    }
}

function parseStay(string $dateInput, string $daysInput): array
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateInput);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d') !== $dateInput) {
        throw new InvalidArgumentException('Informe uma data de entrada válida.');
    }
    if (!ctype_digit($daysInput)) throw new InvalidArgumentException('A quantidade de diárias deve ser um número inteiro.');
    $days = (int)$daysInput;
    if ($days < 1 || $days > 180) throw new InvalidArgumentException('A estadia deve ter entre 1 e 180 diárias.');
    $start = $date->setTime(12, 0, 0);
    $end = $start->modify('+' . $days . ' days');
    if ($start->getTimestamp() <= time()) throw new InvalidArgumentException('A entrada ao meio-dia precisa ser futura.');
    return [$start->getTimestamp(), $end->getTimestamp(), $days];
}

function availability(PDO $pdo, int $start, int $end, string $bath = 'any'): array
{
    $sql = "SELECT b.*, r.name AS room_name, r.capacity AS room_capacity, r.has_bathroom, r.description AS room_description
            FROM beds b JOIN rooms r ON r.id = b.room_id
            WHERE NOT EXISTS (
                SELECT 1 FROM reservation_items ri JOIN reservations res ON res.id = ri.reservation_id
                WHERE ri.bed_id = b.id
                  AND (res.status = 'CONFIRMED' OR (res.status = 'AWAITING_PAYMENT' AND res.expires_at > ?))
                  AND res.starts_at < ? AND res.ends_at > ?
            )";
    $params = [time(), $end, $start];
    if ($bath === 'yes' || $bath === 'no') {
        $sql .= ' AND r.has_bathroom = ?';
        $params[] = $bath === 'yes' ? 1 : 0;
    }
    $sql .= ' ORDER BY r.id, b.id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function money(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function dateLabel(int $timestamp, bool $time = false): string
{
    return date($time ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
}
