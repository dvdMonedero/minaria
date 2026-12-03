<?php
session_start();
$configPath = __DIR__ . '/../config/config.php';
if (!file_exists($configPath)) {
    http_response_code(500);
    exit('Falta config/config.php. Copia config.example.php y configura las credenciales.');
}
$config = require $configPath;
try {
    $db = new PDO(
        'mysql:host=' . $config['db']['host'] . ';port=' . $config['db']['port'] . ';dbname=' . $config['db']['name'] . ';charset=' . $config['db']['charset'],
        $config['db']['user'], $config['db']['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    http_response_code(500); exit('No se pudo conectar a MySQL. Revisa config/config.php.');
}
function jsonOut($data, int $status=200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function input(): array { $raw=file_get_contents('php://input'); $data=json_decode($raw,true); return is_array($data)?$data:$_POST; }
function currentUser(): ?array { return $_SESSION['user'] ?? null; }
function requireUser(): array { $u=currentUser(); if(!$u) jsonOut(['error'=>'Debes iniciar sesión con LOGIN.'],401); return $u; }
function verifiedUser(): array { $u=requireUser(); if(empty($u['verified'])) jsonOut(['error'=>'Debes confirmar tu correo. Usa VERIFY para reenviar el mensaje.'],403); return $u; }
function mailVerification(string $email,string $token): bool { global $config; $url=rtrim($config['app_url'],'/') . '/?verify=' . urlencode($token); $subject='Confirma tu correo - DOS Web'; $message="Confirma tu correo para continuar usando DOS Web:\n\n$url\n\nEl enlace caduca en 24 horas."; $headers='From: '.($config['mail']['from_name']??'DOS Web').' <'.($config['mail']['from']??'no-reply@example.com').'>'; return @mail($email,$subject,$message,$headers); }
function minariaId(): int { $u=requireUser(); return (int)$u['id']; }
