<?php
declare(strict_types=1);

require_once __DIR__ . '/../Model/researchModel.php';
require_once __DIR__ . '/../Model/db.php';
require_once __DIR__ . '/../core/Csrf.php';

class TeacherController
{
    // ---------------- Dashboard ----------------
    public function dashboard(): void {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);

        $profile = DB::select(
            "SELECT department, linkedin_url, researchgate_url
             FROM teacher_profiles
             WHERE user_id = ? LIMIT 1",
            "i",
            [$teacherId]
        )[0] ?? [];

        $topicsRow = DB::select(
            "SELECT COUNT(*) AS c FROM research_posts WHERE teacher_id = ?",
            "i",
            [$teacherId]
        )[0] ?? ['c' => 0];

        $pendingRow = DB::select(
            "SELECT COUNT(*) AS c
             FROM supervision_requests
             WHERE teacher_id = ? AND status = 'pending'",
            "i",
            [$teacherId]
        )[0] ?? ['c' => 0];

        // internship stats
        $postsRow = DB::select(
            "SELECT COUNT(*) AS c FROM internship_posts WHERE teacher_id = ?",
            "i",
            [$teacherId]
        )[0] ?? ['c' => 0];

        $appsRow = DB::select(
            "SELECT COUNT(*) AS c
             FROM internship_applications ia
             JOIN internship_posts ip ON ia.internship_id = ip.id
             WHERE ip.teacher_id = ?",
            "i",
            [$teacherId]
        )[0] ?? ['c' => 0];

        $stats = [
            'topics_posted'     => (int)($topicsRow['c'] ?? 0),
            'pending_requests'  => (int)($pendingRow['c'] ?? 0),
            'internships_posted'=> (int)($postsRow['c'] ?? 0),
            'applicants_total'  => (int)($appsRow['c'] ?? 0),
        ];

          // ✅ NEW — internships posted by teacher
    $internshipsPosted = DB::select(
        "SELECT COUNT(*) AS c 
         FROM internship_posts 
         WHERE teacher_id = ?",
        "i",
        [$teacherId]
    )[0]['c'] ?? 0;

    // ✅ NEW — pending internship applicants
    $pendingInternshipApplicants = DB::select(
        "SELECT COUNT(*) AS c
         FROM internship_applications ia
         JOIN internship_posts ip ON ia.internship_id = ip.id
         WHERE ip.teacher_id = ? AND ia.status = 'pending'",
        "i",
        [$teacherId]
    )[0]['c'] ?? 0;

        $title = "Teacher Dashboard";
        require __DIR__ . '/../View/teacher/Dashboard.php';
    }

    // ---------------- Research ----------------
    public function createResearchForm(): void {
        $title = "Post Research - AIUB Portal";
        $errorsForView = [];
        require __DIR__ . '/../View/teacher/ResearchPost.php';
    }

    public function storeResearch(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.research.create");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
            require __DIR__ . '/../View/teacher/ResearchPost.php';
            return;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $rTitle = trim($_POST['title'] ?? '');
        $domain = trim($_POST['domain'] ?? '');
        $desc   = trim($_POST['description'] ?? '');

        $wordCount = str_word_count($desc);

        $errors = [];
        if ($rTitle === '' || mb_strlen($rTitle) < 5) $errors[] = "Title must be at least 5 characters.";
        if ($domain === '' || mb_strlen($domain) < 2) $errors[] = "Domain is required.";
        if ($desc === '') $errors[] = "Description is required.";
        elseif ($wordCount > 100) $errors[] = "Description must not exceed 100 words.";
        elseif (mb_strlen($desc) < 10) $errors[] = "Description must be at least 10 characters.";

        if ($errors) {
            $errorsForView = $errors;
            require __DIR__ . '/../View/teacher/ResearchPost.php';
            return;
        }

        (new ResearchModel())->create($teacherId, $rTitle, $domain, $desc);
        header("Location: index.php?page=teacher.research.mine");
        exit;
    }

    public function myResearchPosts(): void {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $posts = (new ResearchModel())->getByTeacher($teacherId);
        $title = "My Research Topics";
        require __DIR__ . '/../View/teacher/ResearchList.php';
    }

    public function editResearchForm(): void {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_GET['id'] ?? 0);

        $post = (new ResearchModel())->getOneByTeacher($id, $teacherId);
        if (!$post) {
            require __DIR__ . '/../View/common/NotFound.php';
            return;
        }

        $errorsForView = [];
        $title = "Edit Research Topic";
        require __DIR__ . '/../View/teacher/ResearchEdit.php';
    }

    public function updateResearch(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.research.mine");
            exit;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
            $post = (new ResearchModel())->getOneByTeacher($id, $teacherId);
            $title = "Edit Research Topic";
            require __DIR__ . '/../View/teacher/ResearchEdit.php';
            return;
        }

        $rTitle = trim($_POST['title'] ?? '');
        $domain = trim($_POST['domain'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        $wordCount = str_word_count($desc);

        $errors = [];
        if ($rTitle === '' || mb_strlen($rTitle) < 5) $errors[] = "Title must be at least 5 characters.";
        if ($domain === '' || mb_strlen($domain) < 2) $errors[] = "Domain is required.";
        if ($desc === '') $errors[] = "Description is required.";
        elseif ($wordCount > 100) $errors[] = "Description must not exceed 100 words.";
        elseif (mb_strlen($desc) < 10) $errors[] = "Description must be at least 10 characters.";

        $model = new ResearchModel();
        $post = $model->getOneByTeacher($id, $teacherId);
        if (!$post) {
            require __DIR__ . '/../View/common/NotFound.php';
            return;
        }

        if ($errors) {
            $errorsForView = $errors;
            $title = "Edit Research Topic";
            $post['title'] = $rTitle;
            $post['domain'] = $domain;
            $post['description'] = $desc;
            require __DIR__ . '/../View/teacher/ResearchEdit.php';
            return;
        }

        $model->updateByTeacher($id, $teacherId, $rTitle, $domain, $desc);
        header("Location: index.php?page=teacher.research.mine&updated=1");
        exit;
    }

    public function deleteResearch(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.research.mine");
            exit;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            header("Location: index.php?page=teacher.research.mine&err=csrf");
            exit;
        }

        (new ResearchModel())->deleteByTeacher($id, $teacherId);
        header("Location: index.php?page=teacher.research.mine&deleted=1");
        exit;
    }

    // ---------------- Supervision Requests ----------------
    public function requestsPage(): void
    {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);

        $requests = DB::select(
            "SELECT sr.id, sr.status, sr.created_at, sr.cv_path, sr.proposal_path,
                    rp.title, rp.domain,
                    u.name AS student_name, u.aiub_id AS student_aiub_id
             FROM supervision_requests sr
             JOIN research_posts rp ON sr.research_post_id = rp.id
             JOIN users u ON sr.student_id = u.id
             WHERE sr.teacher_id = ?
             ORDER BY sr.created_at DESC",
            "i",
            [$teacherId]
        );

        $title = "Research Requests";
        require __DIR__ . '/../View/teacher/Requests.php';
    }

   public function updateRequestAjax(): void
{
    header('Content-Type: application/json; charset=utf-8');

    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!Csrf::verify($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
        exit;
    }

    $teacherId = (int)($_SESSION['user']['id'] ?? 0);
    $reqId     = (int)($_POST['req_id'] ?? 0);
    $status    = (string)($_POST['status'] ?? '');
    $comment   = trim((string)($_POST['comment'] ?? ''));

    if ($reqId <= 0 || !in_array($status, ['accepted', 'rejected'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid input']);
        exit;
    }

    // limit comment length
    if (mb_strlen($comment) > 255) {
        $comment = mb_substr($comment, 0, 255);
    }

    // ✅ First confirm ownership (so we can return ok:true even if affected_rows becomes 0)
    $exists = DB::select(
        "SELECT id FROM supervision_requests WHERE id = ? AND teacher_id = ? LIMIT 1",
        "ii",
        [$reqId, $teacherId]
    );

    if (!$exists) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }

    // ✅ Perform update
    DB::exec(
        "UPDATE supervision_requests
         SET status = ?, teacher_comment = ?
         WHERE id = ? AND teacher_id = ?",
        "ssii",
        [$status, $comment, $reqId, $teacherId]
    );

    // ✅ Always return ok:true (because request is valid and belongs to teacher)
    echo json_encode([
        'ok' => true,
        'status' => $status,
        'comment' => $comment
    ]);
    exit;
}


    // ---------------- Teacher Update Info ----------------
    public function updateInfoForm(): void {
        $title = "Update Information";
        $errorsForView = [];
        require __DIR__ . '/../View/teacher/UpdateInfo.php';
    }

    public function updateInfo(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.update");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Please refresh and try again."];
            require __DIR__ . '/../View/teacher/UpdateInfo.php';
            return;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);

        $newPass = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $errors = [];
        if (strlen($newPass) < 8) $errors[] = "Password must be at least 8 characters.";
        if ($newPass !== $confirm) $errors[] = "Confirm password does not match.";

        if ($errors) {
            $errorsForView = $errors;
            $title = "Update Information";
            require __DIR__ . '/../View/teacher/UpdateInfo.php';
            return;
        }

        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        DB::exec("UPDATE users SET password_hash = ? WHERE id = ?", "si", [$hash, $teacherId]);

        header("Location: index.php?page=teacher.dashboard");
        exit;
    }

    // ==========================================================
    // ================= Teacher Internship Module ===============
    // ==========================================================

    public function createInternshipForm(): void {
        $title = "Post Internship";
        $errorsForView = [];
        require __DIR__ . '/../View/teacher/InternshipCreate.php';
    }

    public function storeInternship(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.internship.create");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
            require __DIR__ . '/../View/teacher/InternshipCreate.php';
            return;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);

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
                $safeName = "circular_teacher_{$teacherId}_" . time() . "_{$rand}.pdf";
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
            require __DIR__ . '/../View/teacher/InternshipCreate.php';
            return;
        }

        // ✅ FIXED: no NULL bind, and 7 values => "issssss"
        DB::exec(
            "INSERT INTO internship_posts
                (teacher_id, title, company, requirements, deadline, circular_path, apply_link, is_active, created_at)
             VALUES
                (?, ?, ?, ?, ?, ?, ?, 1, NOW())",
            "issssss",
            [
                $teacherId,
                $title,
                $company,
                $requirements,
                $deadline,
                $circularRelPath,
                ($applyLink !== '') ? $applyLink : null
            ]
        );

        header("Location: index.php?page=teacher.internship.list");
        exit;
    }

    public function internshipList(): void
    {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);

        $internships = DB::select(
            "SELECT id, title, company, deadline, is_active, created_at
             FROM internship_posts
             WHERE teacher_id = ?
             ORDER BY created_at DESC",
            "i",
            [$teacherId]
        );

        $title = "My Internships";
        require __DIR__ . '/../View/teacher/InternshipList.php';
    }

    public function applicants(): void
    {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);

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
             WHERE ip.teacher_id = ?
             ORDER BY ia.created_at DESC",
            "i",
            [$teacherId]
        );

        $title = "Applicants";
        require __DIR__ . '/../View/teacher/Applicants.php';
    }

    public function updateApplicantStatusAjax(): void
    {
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
            return;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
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
             WHERE ia.id = ? AND ip.teacher_id = ?",
            "sii",
            [$status, $appId, $teacherId]
        );

        echo json_encode(['ok' => $affected > 0, 'status' => $status]);
    }

    public function editInternshipForm(): void
    {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_GET['id'] ?? 0);

        $row = DB::select(
            "SELECT id, title, company, requirements, deadline, circular_path, apply_link
             FROM internship_posts
             WHERE id = ? AND teacher_id = ?
             LIMIT 1",
            "ii",
            [$id, $teacherId]
        )[0] ?? null;

        if (!$row) {
            require __DIR__ . '/../View/common/NotFound.php';
            return;
        }

        $internship = $row;
        $errorsForView = [];
        $title = "Edit Internship";
        require __DIR__ . '/../View/teacher/InternshipEdit.php';
    }

    public function updateInternship(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.internship.list");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
            $this->editInternshipForm();
            return;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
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
            "SELECT circular_path FROM internship_posts WHERE id = ? AND teacher_id = ? LIMIT 1",
            "ii",
            [$id, $teacherId]
        )[0] ?? null;

        if (!$current) {
            header("Location: index.php?page=teacher.internship.list");
            exit;
        }

        $circularRelPath = $current['circular_path'] ?? null;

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
                $safeName = "circular_teacher_{$teacherId}_" . time() . "_{$rand}.pdf";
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
                 WHERE id = ? AND teacher_id = ?
                 LIMIT 1",
                "ii",
                [$id, $teacherId]
            )[0] ?? null;

            $title = "Edit Internship";
            require __DIR__ . '/../View/teacher/InternshipEdit.php';
            return;
        }

        DB::exec(
            "UPDATE internship_posts
             SET title=?, company=?, requirements=?, deadline=?, circular_path=?, apply_link=?
             WHERE id=? AND teacher_id=?",
            "ssssssii",
            [
                $title,
                $company,
                $requirements,
                $deadline,
                $circularRelPath,
                ($applyLink !== '') ? $applyLink : null,
                $id,
                $teacherId
            ]
        );

        header("Location: index.php?page=teacher.internship.list");
        exit;
    }

    public function deleteInternship(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=teacher.internship.list");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo "CSRF failed";
            exit;
        }

        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);

        DB::exec(
            "DELETE FROM internship_posts WHERE id = ? AND teacher_id = ?",
            "ii",
            [$id, $teacherId]
        );

        header("Location: index.php?page=teacher.internship.list");
        exit;
    }
    // ===============================
// Teacher: Groups + Messaging
// ========================= GROUP CHAT (Teacher) =========================

public function groupsPage(): void
{
    $teacherId = (int)($_SESSION['user']['id'] ?? 0);

    $rows = DB::select(
        "SELECT
            sr.student_id,
            u.name AS student_name,
            u.aiub_id AS student_aiub_id,
            sr.research_post_id,
            rp.title AS research_title
         FROM supervision_requests sr
         JOIN users u ON u.id = sr.student_id
         LEFT JOIN research_posts rp ON rp.id = sr.research_post_id
         WHERE sr.teacher_id = ? AND sr.status = 'accepted'
         ORDER BY rp.title ASC, u.name ASC",
        "i",
        [$teacherId]
    );

    $title = "Create Research Groups";
    $students = $rows;
    $errorsForView = [];
    require __DIR__ . '/../View/teacher/Groups.php';
}

public function createGroup(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header("Location: index.php?page=teacher.groups");
        exit;
    }

    $token = $_POST['csrf_token'] ?? null;
    if (!Csrf::verify($token)) {
        $teacherId = (int)($_SESSION['user']['id'] ?? 0);
        $students = [];
        $errorsForView = ["Security check failed (CSRF). Refresh and try again."];
        $title = "Create Research Groups";
        require __DIR__ . '/../View/teacher/Groups.php';
        return;
    }

    $teacherId = (int)($_SESSION['user']['id'] ?? 0);
    $groupName = trim((string)($_POST['group_name'] ?? ''));
    $selected  = $_POST['student_keys'] ?? [];

    $errors = [];
    if ($groupName === '' || mb_strlen($groupName) < 3 || mb_strlen($groupName) > 120) {
        $errors[] = "Group name must be 3–120 characters.";
    }
    if (!is_array($selected) || count($selected) < 1) {
        $errors[] = "Select at least one accepted student.";
    }

    $members = [];
    foreach ($selected as $key) {
        $key = (string)$key;
        $parts = explode(':', $key);
        $sid = (int)($parts[0] ?? 0);
        $rid = (int)($parts[1] ?? 0);
        if ($sid > 0) {
            $members[] = ['student_id' => $sid, 'research_post_id' => ($rid > 0 ? $rid : null)];
        }
    }

    if (empty($members)) {
        $errors[] = "Invalid selected students.";
    }

    if (!$errors) {
        foreach ($members as $m) {
            $ok = DB::select(
                "SELECT id FROM supervision_requests
                 WHERE teacher_id = ? AND student_id = ? AND status = 'accepted'
                 LIMIT 1",
                "ii",
                [$teacherId, (int)$m['student_id']]
            );
            if (!$ok) {
                $errors[] = "One of the selected students is not accepted by you.";
                break;
            }
        }
    }

    if ($errors) {
        $rows = DB::select(
            "SELECT
                sr.student_id,
                u.name AS student_name,
                u.aiub_id AS student_aiub_id,
                sr.research_post_id,
                rp.title AS research_title
             FROM supervision_requests sr
             JOIN users u ON u.id = sr.student_id
             LEFT JOIN research_posts rp ON rp.id = sr.research_post_id
             WHERE sr.teacher_id = ? AND sr.status = 'accepted'
             ORDER BY rp.title ASC, u.name ASC",
            "i",
            [$teacherId]
        );
        $title = "Create Research Groups";
        $students = $rows;
        $errorsForView = $errors;
        require __DIR__ . '/../View/teacher/Groups.php';
        return;
    }

    DB::exec(
        "INSERT INTO chat_groups (teacher_id, group_name, created_at)
         VALUES (?, ?, NOW())",
        "is",
        [$teacherId, $groupName]
    );

    $gidRow = DB::select("SELECT LAST_INSERT_ID() AS id");
    $groupId = (int)($gidRow[0]['id'] ?? 0);

    foreach ($members as $m) {
        // store NULL properly if your column allows NULL
        if ($m['research_post_id'] === null) {
            DB::exec(
                "INSERT IGNORE INTO chat_group_members (group_id, student_id, research_post_id, created_at)
                 VALUES (?, ?, NULL, NOW())",
                "ii",
                [$groupId, (int)$m['student_id']]
            );
        } else {
            DB::exec(
                "INSERT IGNORE INTO chat_group_members (group_id, student_id, research_post_id, created_at)
                 VALUES (?, ?, ?, NOW())",
                "iii",
                [$groupId, (int)$m['student_id'], (int)$m['research_post_id']]
            );
        }
    }

    header("Location: index.php?page=teacher.messages");
    exit;
}

public function messagesPage(): void
{
    $teacherId = (int)($_SESSION['user']['id'] ?? 0);

    $groups = DB::select(
        "SELECT g.id, g.group_name, g.created_at,
                (SELECT COUNT(*) FROM chat_group_members m WHERE m.group_id = g.id) AS member_count
         FROM chat_groups g
         WHERE g.teacher_id = ?
         ORDER BY g.created_at DESC",
        "i",
        [$teacherId]
    );

    $title = "Messages";
    require __DIR__ . '/../View/teacher/Messages.php';
}

public function chatPage(): void
{
    $teacherId = (int)($_SESSION['user']['id'] ?? 0);
    $groupId   = (int)($_GET['group_id'] ?? 0);

    $g = DB::select(
        "SELECT id, group_name FROM chat_groups WHERE id = ? AND teacher_id = ? LIMIT 1",
        "ii",
        [$groupId, $teacherId]
    )[0] ?? null;

    if (!$g) {
        require __DIR__ . '/../View/common/NotFound.php';
        return;
    }

    // load last 50 messages for initial render
    $rows = DB::select(
        "SELECT m.id, m.sender_id, u.name AS sender_name, m.sender_role, m.message, m.created_at
         FROM chat_messages m
         JOIN users u ON u.id = m.sender_id
         WHERE m.group_id = ?
         ORDER BY m.id DESC
         LIMIT 50",
        "i",
        [$groupId]
    );
    $messages = array_reverse($rows); // show oldest -> newest

    $title = "Chat - " . (string)$g['group_name'];
    $group = $g;

    require __DIR__ . '/../View/teacher/Chat.php';
}

public function sendChatAjax(): void
{
    header('Content-Type: application/json; charset=utf-8');

    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!Csrf::verify($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
        return;
    }

    $teacherId = (int)($_SESSION['user']['id'] ?? 0);
    $groupId   = (int)($_POST['group_id'] ?? 0);
    $message   = trim((string)($_POST['message'] ?? ''));

    if ($groupId <= 0 || $message === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid input']);
        return;
    }

    $g = DB::select(
        "SELECT id FROM chat_groups WHERE id = ? AND teacher_id = ? LIMIT 1",
        "ii",
        [$groupId, $teacherId]
    );
    if (!$g) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        return;
    }

    if (mb_strlen($message) > 1000) $message = mb_substr($message, 0, 1000);

    DB::exec(
        "INSERT INTO chat_messages (group_id, sender_id, sender_role, message, created_at)
         VALUES (?, ?, 'teacher', ?, NOW())",
        "iis",
        [$groupId, $teacherId, $message]
    );

    echo json_encode(['ok' => true]);
}

public function fetchChatAjax(): void
{
    header('Content-Type: application/json; charset=utf-8');

    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!Csrf::verify($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
        return;
    }

    $teacherId = (int)($_SESSION['user']['id'] ?? 0);
    $groupId   = (int)($_POST['group_id'] ?? 0);
    $afterId   = (int)($_POST['after_id'] ?? 0);

    if ($groupId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid group']);
        return;
    }

    $own = DB::select(
        "SELECT id FROM chat_groups WHERE id = ? AND teacher_id = ? LIMIT 1",
        "ii",
        [$groupId, $teacherId]
    );
    if (!$own) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        return;
    }

    $rows = DB::select(
        "SELECT m.id, m.sender_id, u.name AS sender_name, m.sender_role, m.message, m.created_at
         FROM chat_messages m
         JOIN users u ON u.id = m.sender_id
         WHERE m.group_id = ? AND m.id > ?
         ORDER BY m.id ASC",
        "ii",
        [$groupId, $afterId]
    );

    echo json_encode(['ok' => true, 'messages' => $rows]);
}


}
