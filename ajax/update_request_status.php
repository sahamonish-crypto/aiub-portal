<?php
declare(strict_types=1);

require_once __DIR__ . '/_csrf.php';
csrf_or_403();
header('Content-Type: application/json');

if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'teacher') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden']);
    exit;
}

require_once __DIR__ . '/../Model/applicationModel.php';

$id = (int)($_POST['request_id'] ?? 0);
$status = $_POST['status'] ?? '';

if ($id <= 0 || !in_array($status, ['accepted','rejected'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid input']);
    exit;
}

$teacherId = (int)$_SESSION['user']['id'];
$ok = (new ApplicationModel())->updateSupervisionRequestStatus($id, $teacherId, $status);
echo json_encode(['ok' => $ok]);
