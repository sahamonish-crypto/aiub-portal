<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../core/Csrf.php';

function csrf_or_403(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
    if (!Csrf::verify($token)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
        exit;
    }
}
