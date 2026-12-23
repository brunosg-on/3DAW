<?php
declare(strict_types=1);

require_once __DIR__ . '/storage.php';

$forwardedProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => $isHttps ? 'None' : 'Lax',
    'path' => '/',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

date_default_timezone_set('America/Sao_Paulo');
$dataDirectory = dirname(__DIR__) . '/data';
$questionsStore = new TextStore($dataDirectory . '/perguntas.txt');
$usersStore = new TextStore($dataDirectory . '/usuarios.txt');

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_field(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['_csrf']) . '">';
}

function verify_csrf(): void
{
    $received = (string)($_POST['_csrf'] ?? '');
    $expected = (string)($_SESSION['_csrf'] ?? '');
    if ($expected === '' || !hash_equals($expected, $received)) {
        throw new InvalidArgumentException('Sua sessão expirou. Atualize a página e tente novamente.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consume_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function make_id(): string
{
    return bin2hex(random_bytes(6));
}
