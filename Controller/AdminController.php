<?php
declare(strict_types=1);

require_once __DIR__ . '/../Model/db.php';
require_once __DIR__ . '/../core/Csrf.php';

class AdminController
{
    // ---------- Dashboard ----------
    public function dashboard(): void
    {
        $totalUsers = (int)(DB::select("SELECT COUNT(*) AS c FROM users")[0]['c'] ?? 0);
        $activeUsers = (int)(DB::select("SELECT COUNT(*) AS c FROM users WHERE is_active = 1")[0]['c'] ?? 0);
        $disabledUsers = (int)(DB::select("SELECT COUNT(*) AS c FROM users WHERE is_active = 0")[0]['c'] ?? 0);
        $pendingRequests = (int)(DB::select("SELECT COUNT(*) AS c FROM registration_requests WHERE status = 'pending'")[0]['c'] ?? 0);

        $stats = [
            'total_users' => $totalUsers,
            'active_users' => $activeUsers,
            'disabled_users' => $disabledUsers,
            'pending_requests' => $pendingRequests,
        ];

        require __DIR__ . '/../View/admin/Dashboard.php';
    }

    // ---------- User Management ----------
    public function usersPage(): void
    {
        // ✅ search/filter inputs (from Users.php we will provide)
        $q = trim((string)($_GET['q'] ?? ''));            // searches name/email/aiub_id
        $role = trim((string)($_GET['role'] ?? ''));     // student/teacher/alumni/admin or empty
        $status = trim((string)($_GET['status'] ?? '')); // active/disabled or empty

        $where = [];
        $types = "";
        $params = [];

        if ($q !== '') {
            $where[] = "(name LIKE ? OR email LIKE ? OR aiub_id LIKE ?)";
            $types .= "sss";
            $like = "%" . $q . "%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($role !== '' && in_array($role, ['student', 'teacher', 'alumni', 'admin'], true)) {
            $where[] = "role = ?";
            $types .= "s";
            $params[] = $role;
        }

        if ($status === 'active') {
            $where[] = "is_active = 1";
        } elseif ($status === 'disabled') {
            $where[] = "is_active = 0";
        }

        $sql = "SELECT id, name, email, aiub_id, role, is_active, created_at FROM users";
        if ($where) $sql .= " WHERE " . implode(" AND ", $where);
        $sql .= " ORDER BY role ASC, name ASC";

        $users = DB::select($sql, $types, $params);

        $title = "User Management";
        require __DIR__ . '/../View/admin/Users.php';
    }

    public function toggleUserActive(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=admin.users");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo "CSRF failed";
            exit;
        }

        $targetId = (int)($_POST['user_id'] ?? 0);
        $me = (int)($_SESSION['user']['id'] ?? 0);

        if ($targetId <= 0 || $targetId === $me) {
            header("Location: index.php?page=admin.users");
            exit;
        }

        DB::exec(
            "UPDATE users SET is_active = IF(is_active=1, 0, 1) WHERE id = ?",
            "i",
            [$targetId]
        );

        header("Location: index.php?page=admin.users");
        exit;
    }

    public function deleteUser(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=admin.users");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo "CSRF failed";
            exit;
        }

        $targetId = (int)($_POST['user_id'] ?? 0);
        $me = (int)($_SESSION['user']['id'] ?? 0);

        if ($targetId <= 0 || $targetId === $me) {
            header("Location: index.php?page=admin.users");
            exit;
        }

        // Delete role profiles
        DB::exec("DELETE FROM student_profiles WHERE user_id = ?", "i", [$targetId]);
        DB::exec("DELETE FROM teacher_profiles WHERE user_id = ?", "i", [$targetId]);
        DB::exec("DELETE FROM alumni_profiles WHERE user_id = ?", "i", [$targetId]);

        // Delete supervision requests (if your project uses them)
        DB::exec("DELETE FROM supervision_requests WHERE student_id = ?", "i", [$targetId]);
        DB::exec("DELETE FROM supervision_requests WHERE teacher_id = ?", "i", [$targetId]);

        // Internship applications by student
        DB::exec("DELETE FROM internship_applications WHERE student_id = ?", "i", [$targetId]);

        // Internship posts by alumni or teacher
        DB::exec("DELETE FROM internship_posts WHERE alumni_id = ?", "i", [$targetId]);
        DB::exec("DELETE FROM internship_posts WHERE teacher_id = ?", "i", [$targetId]);

        // Finally delete the user
        DB::exec("DELETE FROM users WHERE id = ?", "i", [$targetId]);

        header("Location: index.php?page=admin.users");
        exit;
    }

    // ---------- Registration Requests ----------
    public function registrationRequests(): void
    {
        $requests = DB::select(
            "SELECT id, role, name, aiub_id, email, department, major, cgpa, credits_completed,
                    linkedin_url, researchgate_url, status, created_at
             FROM registration_requests
             WHERE status = 'pending'
             ORDER BY created_at DESC"
        );

        $title = "Registration Requests";
        require __DIR__ . '/../View/admin/RegistrationRequests.php';
    }

    public function approveRegistration(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=admin.reg.requests");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo "CSRF failed";
            exit;
        }

        $reqId = (int)($_POST['req_id'] ?? 0);
        if ($reqId <= 0) {
            header("Location: index.php?page=admin.reg.requests");
            exit;
        }

        $req = DB::select(
            "SELECT * FROM registration_requests WHERE id = ? AND status = 'pending' LIMIT 1",
            "i",
            [$reqId]
        )[0] ?? null;

        if (!$req) {
            header("Location: index.php?page=admin.reg.requests");
            exit;
        }

        // Prevent duplicates
        $existsEmail = DB::select("SELECT id FROM users WHERE email=? LIMIT 1", "s", [$req['email']]);
        $existsAiub  = DB::select("SELECT id FROM users WHERE aiub_id=? LIMIT 1", "s", [$req['aiub_id']]);

        if ($existsEmail || $existsAiub) {
            DB::exec(
                "UPDATE registration_requests
                 SET status='denied', admin_note='Duplicate email/AIUB ID already exists in users.', decided_at=NOW()
                 WHERE id=?",
                "i",
                [$reqId]
            );
            header("Location: index.php?page=admin.reg.requests");
            exit;
        }

        // Create user
        DB::exec(
            "INSERT INTO users (aiub_id, name, email, password_hash, role, status, is_active, created_at)
             VALUES (?, ?, ?, ?, ?, 'active', 1, NOW())",
            "sssss",
            [$req['aiub_id'], $req['name'], $req['email'], $req['password_hash'], $req['role']]
        );

        $newUser = DB::select("SELECT id FROM users WHERE email=? LIMIT 1", "s", [$req['email']])[0] ?? null;
        $newUserId = (int)($newUser['id'] ?? 0);

        // Create role profile row (NO updated_at column to avoid your previous error)
        if ($newUserId > 0) {
            if ($req['role'] === 'student') {
                DB::exec(
                    "INSERT INTO student_profiles
                        (user_id, department, major, cgpa, credits_completed, linkedin_url, researchgate_url)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        department = VALUES(department),
                        major = VALUES(major),
                        cgpa = VALUES(cgpa),
                        credits_completed = VALUES(credits_completed),
                        linkedin_url = VALUES(linkedin_url),
                        researchgate_url = VALUES(researchgate_url)",
                    "issdiss",
                    [
                        $newUserId,
                        (string)($req['department'] ?? ''),
                        (string)($req['major'] ?? ''),
                        (float)($req['cgpa'] ?? 0),
                        (int)($req['credits_completed'] ?? 0),
                        (string)($req['linkedin_url'] ?? ''),
                        (string)($req['researchgate_url'] ?? ''),
                    ]
                );
            } elseif ($req['role'] === 'teacher') {
                DB::exec(
                    "INSERT INTO teacher_profiles (user_id, department, linkedin_url, researchgate_url)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        department = VALUES(department),
                        linkedin_url = VALUES(linkedin_url),
                        researchgate_url = VALUES(researchgate_url)",
                    "isss",
                    [
                        $newUserId,
                        (string)($req['department'] ?? ''),
                        (string)($req['linkedin_url'] ?? ''),
                        (string)($req['researchgate_url'] ?? ''),
                    ]
                );
            } elseif ($req['role'] === 'alumni') {
                DB::exec(
                    "INSERT INTO alumni_profiles (user_id, department, linkedin_url, researchgate_url)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        department = VALUES(department),
                        linkedin_url = VALUES(linkedin_url),
                        researchgate_url = VALUES(researchgate_url)",
                    "isss",
                    [
                        $newUserId,
                        (string)($req['department'] ?? ''),
                        (string)($req['linkedin_url'] ?? ''),
                        (string)($req['researchgate_url'] ?? ''),
                    ]
                );
            }
        }

        DB::exec(
            "UPDATE registration_requests
             SET status='approved', decided_at=NOW()
             WHERE id=?",
            "i",
            [$reqId]
        );

        header("Location: index.php?page=admin.reg.requests");
        exit;
    }

    public function denyRegistration(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=admin.reg.requests");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo "CSRF failed";
            exit;
        }

        $reqId = (int)($_POST['req_id'] ?? 0);
        $note  = trim((string)($_POST['admin_note'] ?? ''));

        if ($reqId <= 0) {
            header("Location: index.php?page=admin.reg.requests");
            exit;
        }

        if (mb_strlen($note) > 255) $note = mb_substr($note, 0, 255);

        DB::exec(
            "UPDATE registration_requests
             SET status='denied', admin_note=?, decided_at=NOW()
             WHERE id=? AND status='pending'",
            "si",
            [$note !== '' ? $note : null, $reqId]
        );

        header("Location: index.php?page=admin.reg.requests");
        exit;
    }
}
