<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/Model/db.php';

if (empty($_SESSION['user'])) {
    header("Location: index.php?page=login");
    exit;
}

$user   = $_SESSION['user'];
$role   = $user['role'] ?? '';
$userId = (int)($user['id'] ?? 0);

$type = $_GET['type'] ?? '';
if (!in_array($type, ['cv', 'proposal', 'circular'], true)) {
    http_response_code(400);
    exit("Invalid type");
}

$relPath = null;
$downloadName = "document.pdf";

/* =======================
   CV DOWNLOAD (Internship)
   Alumni OR Teacher (owner only)
   download.php?type=cv&app=55
======================= */
if (in_array($role, ['alumni', 'teacher'], true) && !empty($_GET['app'])) {

    $appId = (int)$_GET['app'];
    if ($type !== 'cv') {
        http_response_code(403);
        exit("Forbidden");
    }

    $sql = "
        SELECT sp.cv_path, u.aiub_id
        FROM internship_applications ia
        JOIN users u ON ia.student_id = u.id
        LEFT JOIN student_profiles sp ON sp.user_id = ia.student_id
        JOIN internship_posts ip ON ia.internship_id = ip.id
        WHERE ia.id = ?
    ";

    if ($role === 'alumni') {
        $sql .= " AND ip.alumni_id = ?";
    } else {
        $sql .= " AND ip.teacher_id = ?";
    }

    $row = DB::select($sql, "ii", [$appId, $userId])[0] ?? null;
    if (!$row) {
        http_response_code(403);
        exit("Forbidden");
    }

    $relPath = $row['cv_path'] ?? null;
    $downloadName = "AIUB_CV_" . ($row['aiub_id'] ?? 'student') . ".pdf";
}

/* =======================
   SUPERVISION DOCS (Teacher only)
   download.php?type=cv&req=123
   download.php?type=proposal&req=123
======================= */
if ($role === 'teacher' && !empty($_GET['req'])) {

    $reqId = (int)$_GET['req'];

    $row = DB::select(
        "SELECT sr.cv_path, sr.proposal_path, u.aiub_id
         FROM supervision_requests sr
         JOIN users u ON sr.student_id = u.id
         WHERE sr.id = ? AND sr.teacher_id = ?",
        "ii",
        [$reqId, $userId]
    )[0] ?? null;

    if (!$row) {
        http_response_code(403);
        exit("Forbidden");
    }

    if ($type === 'cv') {
        $relPath = $row['cv_path'] ?? null;
        $downloadName = "AIUB_CV_" . ($row['aiub_id'] ?? 'student') . ".pdf";
    } elseif ($type === 'proposal') {
        $relPath = $row['proposal_path'] ?? null;
        $downloadName = "AIUB_Proposal_" . ($row['aiub_id'] ?? 'student') . ".pdf";
    } else {
        http_response_code(403);
        exit("Forbidden");
    }
}

/* =======================
   INTERNSHIP CIRCULAR
   - Student: only if is_active = 1
   - Alumni: owner can download even if inactive
   - Teacher: owner can download even if inactive
   download.php?type=circular&internship=ID
======================= */
if ($type === 'circular' && !empty($_GET['internship'])) {

    $internshipId = (int)$_GET['internship'];
    $row = null;

    if ($role === 'alumni') {
        // owner-only (no is_active restriction)
        $row = DB::select(
            "SELECT circular_path, title
             FROM internship_posts
             WHERE id = ? AND alumni_id = ?
             LIMIT 1",
            "ii",
            [$internshipId, $userId]
        )[0] ?? null;

    } elseif ($role === 'teacher') {
        // owner-only (no is_active restriction)
        $row = DB::select(
            "SELECT circular_path, title
             FROM internship_posts
             WHERE id = ? AND teacher_id = ?
             LIMIT 1",
            "ii",
            [$internshipId, $userId]
        )[0] ?? null;

    } else {
        // student (or others): only active internships
        $row = DB::select(
            "SELECT circular_path, title
             FROM internship_posts
             WHERE id = ? AND is_active = 1
             LIMIT 1",
            "i",
            [$internshipId]
        )[0] ?? null;
    }

    if (!$row || empty($row['circular_path'])) {
        http_response_code(404);
        exit("Not found");
    }

    $relPath = $row['circular_path'];
    $safeTitle = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', (string)($row['title'] ?? 'internship'));
    $downloadName = "AIUB_Internship_Circular_{$safeTitle}.pdf";
}

/* =======================
   FILE DELIVERY
======================= */
if (!$relPath) {
    http_response_code(404);
    exit("File not found");
}

// Resolve absolute path safely
$base = realpath(__DIR__ . '/uploads');
$full = realpath(__DIR__ . '/' . $relPath);

if (!$base || !$full || strncmp($full, $base, strlen($base)) !== 0) {
    http_response_code(403);
    exit("Invalid path");
}

if (!is_file($full)) {
    http_response_code(404);
    exit("Missing file");
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($full));
header('X-Content-Type-Options: nosniff');

readfile($full);
exit;
