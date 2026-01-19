<?php
declare(strict_types=1);

require_once __DIR__ . '/../Model/userModel.php';
require_once __DIR__ . '/../Model/db.php';
require_once __DIR__ . '/../core/Csrf.php';

class AuthController {

    // ---------- Pages ----------
    public function loginForm(): void {
        $errors = $errors ?? [];
        $msg = $_GET['msg'] ?? '';
        require __DIR__ . '/../View/common/Login.php';
    }

    public function rolePage(): void {
        $title = "Select Role";
        require __DIR__ . '/../View/common/Role.php';
    }

    public function registerStudentForm(): void {
        $title = "Student Registration";
        $errors = [];
        require __DIR__ . '/../View/common/RegisterStudent.php';
    }

    public function registerTeacherForm(): void {
        $title = "Teacher Registration";
        $errors = [];
        require __DIR__ . '/../View/common/RegisterTeacher.php';
    }

    public function registerAlumniForm(): void {
        $title = "Alumni Registration";
        $errors = [];
        require __DIR__ . '/../View/common/RegisterAlumni.php';
    }

    // ---------- Validation ----------
    private function validateCommon(string $role): array {
        $name = trim($_POST['name'] ?? '');
        $aiub_id = trim($_POST['aiub_id'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $linkedin = trim($_POST['linkedin_url'] ?? '');
        $researchgate = trim($_POST['researchgate_url'] ?? '');

        $major = trim($_POST['major'] ?? '');
        $cgpa = trim($_POST['cgpa'] ?? '');
        $credits = trim($_POST['credits_completed'] ?? '');

        $errors = [];

        if ($name === '' || mb_strlen($name) < 3) $errors[] = "Name is required (min 3 chars).";
        if ($aiub_id === '' || mb_strlen($aiub_id) < 5) $errors[] = "AIUB ID is required.";
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required.";
        if (mb_strlen($password) < 6) $errors[] = "Password must be at least 6 characters.";
        if ($password !== $confirm) $errors[] = "Confirm password must match password.";
        if ($department === '' || mb_strlen($department) < 2) $errors[] = "Department is required.";

        if ($linkedin !== '' && !filter_var($linkedin, FILTER_VALIDATE_URL)) $errors[] = "LinkedIn URL is invalid.";
        if ($researchgate !== '' && !filter_var($researchgate, FILTER_VALIDATE_URL)) $errors[] = "ResearchGate URL is invalid.";

        if ($role === 'student') {
            if ($major === '' || mb_strlen($major) < 2) $errors[] = "Major is required.";
            if ($cgpa === '' || !is_numeric($cgpa) || (float)$cgpa < 0 || (float)$cgpa > 4) $errors[] = "CGPA must be 0.00 to 4.00.";
            if ($credits === '' || !ctype_digit($credits)) $errors[] = "Credits completed must be a number.";
        }

        return [
            'errors' => $errors,
            'data' => [
                'role' => $role,
                'name' => $name,
                'aiub_id' => $aiub_id,
                'email' => $email,
                'password' => $password,
                'department' => $department,
                'major' => $major,
                'cgpa' => $cgpa,
                'credits_completed' => $credits,
                'linkedin_url' => $linkedin,
                'researchgate_url' => $researchgate,
            ]
        ];
    }

    // ---------- Registration submit (Admin approval flow) ----------
    private function submitRegistration(string $role, string $viewFile): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=role");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errors = ["Security check failed (CSRF). Please refresh and try again."];
            $title = "Registration";
            require __DIR__ . "/../View/common/{$viewFile}.php";
            return;
        }

        $val = $this->validateCommon($role);
        $errors = $val['errors'];
        $d = $val['data'];

        if ($errors) {
            $title = "Registration";
            require __DIR__ . "/../View/common/{$viewFile}.php";
            return;
        }

        // 1) Prevent duplicates in users
        $u1 = DB::select("SELECT id FROM users WHERE email=? LIMIT 1", "s", [$d['email']]);
        if ($u1) {
            $errors = ["This email is already registered. Please login."];
            $title = "Registration";
            require __DIR__ . "/../View/common/{$viewFile}.php";
            return;
        }

        $u2 = DB::select("SELECT id FROM users WHERE aiub_id=? LIMIT 1", "s", [$d['aiub_id']]);
        if ($u2) {
            $errors = ["This AIUB ID is already registered. Please login."];
            $title = "Registration";
            require __DIR__ . "/../View/common/{$viewFile}.php";
            return;
        }

        // 2) ✅ Fix your Duplicate AIUB crash: check registration_requests by AIUB ID
        $existingAiub = DB::select(
            "SELECT id, status FROM registration_requests WHERE aiub_id = ? LIMIT 1",
            "s",
            [$d['aiub_id']]
        );

        if ($existingAiub) {
            if (($existingAiub[0]['status'] ?? '') === 'pending') {
                $errors = ["A registration request with this AIUB ID is already pending."];
            } else {
                $errors = ["This AIUB ID was already processed. Please contact admin."];
            }
            $title = "Registration";
            require __DIR__ . "/../View/common/{$viewFile}.php";
            return;
        }

        // 3) check registration_requests by email too
        $existingEmail = DB::select(
            "SELECT id, status FROM registration_requests WHERE email = ? LIMIT 1",
            "s",
            [$d['email']]
        );

        if ($existingEmail) {
            if (($existingEmail[0]['status'] ?? '') === 'pending') {
                $errors = ["A registration request with this email is already pending."];
            } else {
                $errors = ["This email was already processed. Please contact admin."];
            }
            $title = "Registration";
            require __DIR__ . "/../View/common/{$viewFile}.php";
            return;
        }

        // ✅ Safe insert
        $hash = password_hash($d['password'], PASSWORD_DEFAULT);

        DB::exec(
            "INSERT INTO registration_requests
             (role, name, aiub_id, email, password_hash, department, major, cgpa, credits_completed, linkedin_url, researchgate_url, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())",
            "sssssssssss",
            [
                $role,
                $d['name'],
                $d['aiub_id'],
                $d['email'],
                $hash,
                $d['department'],
                ($role === 'student') ? ($d['major'] ?: null) : null,
                ($role === 'student') ? ($d['cgpa'] ?: null) : null,
                ($role === 'student') ? ($d['credits_completed'] ?: null) : null,
                ($d['linkedin_url'] !== '' ? $d['linkedin_url'] : null),
                ($d['researchgate_url'] !== '' ? $d['researchgate_url'] : null),
            ]
        );

        header("Location: index.php?page=login&msg=reg_pending");
        exit;
    }

    public function submitStudentRegistration(): void {
        $this->submitRegistration('student', 'RegisterStudent');
    }

    public function submitTeacherRegistration(): void {
        $this->submitRegistration('teacher', 'RegisterTeacher');
    }

    public function submitAlumniRegistration(): void {
        $this->submitRegistration('alumni', 'RegisterAlumni');
    }

    // ---------- Login ----------
    public function login(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=login");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errors = ["Security check failed (CSRF). Please refresh and try again."];
            require __DIR__ . '/../View/common/Login.php';
            return;
        }

        $email = trim($_POST['email'] ?? '');
        $pass  = (string)($_POST['password'] ?? '');

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required.";
        if ($pass === '' || strlen($pass) < 6) $errors[] = "Password must be at least 6 characters.";

        if ($errors) {
            require __DIR__ . '/../View/common/Login.php';
            return;
        }

        $model = new UserModel();
        $user = $model->findByEmail($email);

        if (!$user || ($user['status'] ?? '') !== 'active') {
            $errors = ["Invalid credentials or inactive account."];
            require __DIR__ . '/../View/common/Login.php';
            return;
        }

        // ✅ Disabled by admin
        if (array_key_exists('is_active', $user) && (int)$user['is_active'] !== 1) {
            $errors = ["Your account is disabled. Please contact the admin."];
            require __DIR__ . '/../View/common/Login.php';
            return;
        }

        if (!password_verify($pass, (string)($user['password_hash'] ?? ''))) {
            $errors = ["Invalid credentials or inactive account."];
            require __DIR__ . '/../View/common/Login.php';
            return;
        }

        session_regenerate_id(true);
        Csrf::rotate();

        $_SESSION['user'] = [
            'id'      => (int)$user['id'],
            'aiub_id' => (string)$user['aiub_id'],
            'name'    => (string)$user['name'],
            'email'   => (string)$user['email'],
            'role'    => (string)$user['role'],
        ];

        $map = [
            'student' => 'student.dashboard',
            'teacher' => 'teacher.dashboard',
            'alumni'  => 'alumni.dashboard',
            'admin'   => 'admin.dashboard',
        ];
        $dest = $map[$_SESSION['user']['role']] ?? 'home';

        header("Location: index.php?page={$dest}");
        exit;
    }

    // ---------- Logout ----------
    public function logout(): void {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
        header("Location: index.php?page=login");
        exit;
    }
}
