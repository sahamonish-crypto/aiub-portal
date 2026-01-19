<?php
declare(strict_types=1);

require_once __DIR__ . '/../Model/db.php';
require_once __DIR__ . '/../core/Csrf.php';

class AlumniController
{
    public function dashboard(): void {
        $alumniId = (int)($_SESSION['user']['id'] ?? 0);

        $profile = DB::select(
            "SELECT department, linkedin_url, researchgate_url
             FROM alumni_profiles
             WHERE user_id = ? LIMIT 1",
            "i",
            [$alumniId]
        )[0] ?? [];

        $postsRow = DB::select(
            "SELECT COUNT(*) AS c FROM internship_posts WHERE alumni_id = ?",
            "i",
            [$alumniId]
        )[0] ?? ['c' => 0];

        $appsRow = DB::select(
            "SELECT COUNT(*) AS c
             FROM internship_applications ia
             JOIN internship_posts ip ON ia.internship_id = ip.id
             WHERE ip.alumni_id = ?",
            "i",
            [$alumniId]
        )[0] ?? ['c' => 0];

        $stats = [
            'internships_posted' => (int)($postsRow['c'] ?? 0),
            'applicants_total'   => (int)($appsRow['c'] ?? 0),
        ];

        $title = "Alumni Dashboard";
        require __DIR__ . '/../View/alumni/Dashboard.php';
    }

    public function createInternshipForm(): void {
        $title = "Post Internship";
        $errorsForView = [];
        require __DIR__ . '/../View/alumni/InternshipCreate.php';
    }

    public function storeInternship(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=alumni.internship.create");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
            require __DIR__ . '/../View/alumni/InternshipCreate.php';
            return;
        }

        $alumniId = (int)($_SESSION['user']['id'] ?? 0);

        $title = trim($_POST['title'] ?? '');
        $company = trim($_POST['company'] ?? '');
        $requirements = trim($_POST['requirements'] ?? '');
        $deadline = trim($_POST['deadline'] ?? '');
        $applyLink = trim($_POST['apply_link'] ?? '');

        $errors = [];
        if ($title === '' || mb_strlen($title) < 3) $errors[] = "Title is required.";
        if ($company === '' || mb_strlen($company) < 2) $errors[] = "Company is required.";
        if ($requirements === '' || mb_strlen($requirements) < 5) $errors[] = "Requirements is required.";
        if ($deadline === '') $errors[] = "Deadline is required.";

        if ($applyLink !== '' && !filter_var($applyLink, FILTER_VALIDATE_URL)) {
            $errors[] = "Apply link must be a valid URL (include https://).";
        }

        // Circular upload (optional)
        $circularRelPath = null;
        if (!empty($_FILES['circular_file']) && ($_FILES['circular_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['circular_file'];

            if (($file['size'] ?? 0) > (5 * 1024 * 1024)) $errors[] = "Circular must be <= 5MB.";

            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            if ($ext !== 'pdf') $errors[] = "Circular must be a PDF file.";

            if (!$errors) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                if ($mime !== 'application/pdf') $errors[] = "Invalid circular file type. Only PDF allowed.";
            }

            if (!$errors) {
                $rand = bin2hex(random_bytes(8));
                $safeName = "circular_alumni_{$alumniId}_" . time() . "_{$rand}.pdf";
                $targetDir = __DIR__ . '/../uploads/internship_circular/';
                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

                if (!move_uploaded_file($file['tmp_name'], $targetDir . $safeName)) {
                    $errors[] = "Failed to upload circular.";
                } else {
                    $circularRelPath = "uploads/internship_circular/" . $safeName;
                }
            }
        }

        if ($errors) {
            $errorsForView = $errors;
            require __DIR__ . '/../View/alumni/InternshipCreate.php';
            return;
        }

        // ✅ FIXED: bind types match values (7 values => "issssss")
        DB::exec(
            "INSERT INTO internship_posts
                (alumni_id, title, company, requirements, deadline, circular_path, apply_link, is_active, created_at)
             VALUES
                (?, ?, ?, ?, ?, ?, ?, 1, NOW())",
            "issssss",
            [
                $alumniId,
                $title,
                $company,
                $requirements,
                $deadline,
                $circularRelPath,
                ($applyLink !== '') ? $applyLink : null
            ]
        );

        header("Location: index.php?page=alumni.internship.list");
        exit;
    }

    public function internshipList(): void {
        $alumniId = (int)($_SESSION['user']['id'] ?? 0);

        $internships = DB::select(
            "SELECT id, title, company, deadline, is_active, created_at
             FROM internship_posts
             WHERE alumni_id = ?
             ORDER BY created_at DESC",
            "i",
            [$alumniId]
        );

        $title = "My Internships";
        require __DIR__ . '/../View/alumni/InternshipList.php';
    }

    public function applicants(): void
    {
        $alumniId = (int)($_SESSION['user']['id'] ?? 0);

        $apps = DB::select(
            "SELECT
                ia.id AS app_id,
                ia.status,
                ia.created_at,
                ip.title AS internship_title,
                u.name AS student_name,
                u.aiub_id AS student_aiub_id,
                sp.cv_path
             FROM internship_applications ia
             JOIN internship_posts ip ON ia.internship_id = ip.id
             JOIN users u ON ia.student_id = u.id
             LEFT JOIN student_profiles sp ON sp.user_id = ia.student_id
             WHERE ip.alumni_id = ?
             ORDER BY ia.created_at DESC",
            "i",
            [$alumniId]
        );

        $title = "Applicants";
        require __DIR__ . '/../View/alumni/Applicants.php';
    }

    public function editInternshipForm(): void
    {
        $alumniId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_GET['id'] ?? 0);

        $row = DB::select(
            "SELECT id, title, company, requirements, deadline, circular_path, apply_link
             FROM internship_posts
             WHERE id = ? AND alumni_id = ?
             LIMIT 1",
            "ii",
            [$id, $alumniId]
        )[0] ?? null;

        if (!$row) {
            require __DIR__ . '/../View/common/NotFound.php';
            return;
        }

        $internship = $row;
        $errorsForView = [];
        $title = "Edit Internship";
        require __DIR__ . '/../View/alumni/InternshipEdit.php';
    }

    public function updateInternship(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=alumni.internship.list");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
            $this->editInternshipForm();
            return;
        }

        $alumniId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        $title = trim($_POST['title'] ?? '');
        $company = trim($_POST['company'] ?? '');
        $requirements = trim($_POST['requirements'] ?? '');
        $deadline = trim($_POST['deadline'] ?? '');
        $applyLink = trim($_POST['apply_link'] ?? '');

        $errors = [];
        if ($title === '' || mb_strlen($title) < 3) $errors[] = "Title is required.";
        if ($company === '' || mb_strlen($company) < 2) $errors[] = "Company is required.";
        if ($requirements === '' || mb_strlen($requirements) < 5) $errors[] = "Requirements is required.";
        if ($deadline === '') $errors[] = "Deadline is required.";

        if ($applyLink !== '' && !filter_var($applyLink, FILTER_VALIDATE_URL)) {
            $errors[] = "Apply link must be a valid URL (include https://).";
        }

        $current = DB::select(
            "SELECT circular_path FROM internship_posts WHERE id = ? AND alumni_id = ? LIMIT 1",
            "ii",
            [$id, $alumniId]
        )[0] ?? null;

        if (!$current) {
            header("Location: index.php?page=alumni.internship.list");
            exit;
        }

        $circularRelPath = $current['circular_path'] ?? null;

        // optional new circular upload
        if (!empty($_FILES['circular_file']) && ($_FILES['circular_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['circular_file'];

            if (($file['size'] ?? 0) > (5 * 1024 * 1024)) $errors[] = "Circular must be <= 5MB.";

            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            if ($ext !== 'pdf') $errors[] = "Circular must be a PDF file.";

            if (!$errors) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                if ($mime !== 'application/pdf') $errors[] = "Invalid circular file type. Only PDF allowed.";
            }

            if (!$errors) {
                $rand = bin2hex(random_bytes(8));
                $safeName = "circular_alumni_{$alumniId}_" . time() . "_{$rand}.pdf";
                $targetDir = __DIR__ . '/../uploads/internship_circular/';
                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

                if (!move_uploaded_file($file['tmp_name'], $targetDir . $safeName)) {
                    $errors[] = "Failed to upload circular.";
                } else {
                    $circularRelPath = "uploads/internship_circular/" . $safeName;
                }
            }
        }

        if ($errors) {
            $errorsForView = $errors;
            $internship = DB::select(
                "SELECT id, title, company, requirements, deadline, circular_path, apply_link
                 FROM internship_posts
                 WHERE id = ? AND alumni_id = ?
                 LIMIT 1",
                "ii",
                [$id, $alumniId]
            )[0] ?? null;

            $title = "Edit Internship";
            require __DIR__ . '/../View/alumni/InternshipEdit.php';
            return;
        }

        DB::exec(
            "UPDATE internship_posts
             SET title=?, company=?, requirements=?, deadline=?, circular_path=?, apply_link=?
             WHERE id=? AND alumni_id=?",
            "ssssssii",
            [
                $title,
                $company,
                $requirements,
                $deadline,
                $circularRelPath,
                ($applyLink !== '') ? $applyLink : null,
                $id,
                $alumniId
            ]
        );

        header("Location: index.php?page=alumni.internship.list");
        exit;
    }

    public function deleteInternship(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=alumni.internship.list");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo "CSRF failed";
            exit;
        }

        $alumniId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        DB::exec(
            "DELETE FROM internship_posts WHERE id = ? AND alumni_id = ?",
            "ii",
            [$id, $alumniId]
        );

        header("Location: index.php?page=alumni.internship.list");
        exit;
    }

    // AJAX: shortlist/reject
    public function updateApplicantStatusAjax(): void {
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
            return;
        }

        $alumniId = (int)($_SESSION['user']['id'] ?? 0);
        $appId = (int)($_POST['app_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        if ($appId <= 0 || !in_array($status, ['shortlisted', 'rejected'], true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid input']);
            return;
        }

        $affected = DB::exec(
            "UPDATE internship_applications ia
             JOIN internship_posts ip ON ia.internship_id = ip.id
             SET ia.status = ?
             WHERE ia.id = ? AND ip.alumni_id = ?",
            "sii",
            [$status, $appId, $alumniId]
        );

        echo json_encode(['ok' => $affected > 0, 'status' => $status]);
    }

    public function updateInfoForm(): void {
        $title = "Update Information";
        $errorsForView = [];
        require __DIR__ . '/../View/alumni/UpdateInfo.php';
    }

    public function updateInfo(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=alumni.update");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Please refresh and try again."];
            require __DIR__ . '/../View/alumni/UpdateInfo.php';
            return;
        }

        $alumniId = (int)($_SESSION['user']['id'] ?? 0);

        $newPass = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $errors = [];
        if (strlen($newPass) < 8) $errors[] = "Password must be at least 8 characters.";
        if ($newPass !== $confirm) $errors[] = "Confirm password does not match.";

        if ($errors) {
            $errorsForView = $errors;
            $title = "Update Information";
            require __DIR__ . '/../View/alumni/UpdateInfo.php';
            return;
        }

        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        DB::exec("UPDATE users SET password_hash = ? WHERE id = ?", "si", [$hash, $alumniId]);

        header("Location: index.php?page=alumni.dashboard");
        exit;
    }
}
