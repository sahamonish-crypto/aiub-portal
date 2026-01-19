<?php
declare(strict_types=1);

require_once __DIR__ . '/../Model/studentModel.php';
require_once __DIR__ . '/../Model/db.php';
require_once __DIR__ . '/../core/Csrf.php';

class StudentController
{
    public function dashboard(): void
    {
        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $profile = DB::select(
            "SELECT department, major, cgpa, credits_completed, linkedin_url, researchgate_url
             FROM student_profiles
             WHERE user_id = ? LIMIT 1",
            "i",
            [$studentId]
        )[0] ?? [];

        $internCountRow = DB::select(
            "SELECT COUNT(*) AS c FROM internship_applications WHERE student_id = ?",
            "i",
            [$studentId]
        )[0] ?? ['c' => 0];

        $reqCountRow = DB::select(
            "SELECT COUNT(*) AS c FROM supervision_requests WHERE student_id = ?",
            "i",
            [$studentId]
        )[0] ?? ['c' => 0];

        $stats = [
            'internships_applied' => (int)($internCountRow['c'] ?? 0),
            'research_requests'   => (int)($reqCountRow['c'] ?? 0),
        ];

        $title = "Student Dashboard";
        require __DIR__ . '/../View/student/Dashboard.php';
    }

    public function profile(): void
    {
        $userId = (int)($_SESSION['user']['id'] ?? 0);

        $model = new StudentModel();
        $profile = $model->getProfile($userId);

        $u = $_SESSION['user'];
        $errorsForView = [];
        $successForView = '';

        require __DIR__ . '/../View/student/Profile.php';
    }

    public function saveProfileFiles(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=student.profile");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Please refresh and try again."];
            $this->profile();
            return;
        }

        $userId = (int)($_SESSION['user']['id'] ?? 0);
        $errors = [];

        $cvRelPath = null;
        $proposalRelPath = null;

        if (!empty($_FILES['cv_file']) && ($_FILES['cv_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['cv_file'];

            if (($file['size'] ?? 0) > (5 * 1024 * 1024)) $errors[] = "CV must be <= 5MB.";

            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            if ($ext !== 'pdf') $errors[] = "CV must be a PDF file.";

            if (!$errors) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                if ($mime !== 'application/pdf') $errors[] = "Invalid CV file type. Only PDF allowed.";
            }

            if (!$errors) {
                $rand = bin2hex(random_bytes(8));
                $safeName = "cv_{$userId}_" . time() . "_{$rand}.pdf";
                $targetDir = __DIR__ . '/../uploads/cv/';
                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

                if (!move_uploaded_file($file['tmp_name'], $targetDir . $safeName)) {
                    $errors[] = "Failed to upload CV.";
                } else {
                    $cvRelPath = "uploads/cv/" . $safeName;
                }
            }
        }

        if (!empty($_FILES['proposal_file']) && ($_FILES['proposal_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['proposal_file'];

            if (($file['size'] ?? 0) > (5 * 1024 * 1024)) $errors[] = "Proposal must be <= 5MB.";

            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            if ($ext !== 'pdf') $errors[] = "Proposal must be a PDF file.";

            if (!$errors) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                if ($mime !== 'application/pdf') $errors[] = "Invalid Proposal file type. Only PDF allowed.";
            }

            if (!$errors) {
                $rand = bin2hex(random_bytes(8));
                $safeName = "proposal_{$userId}_" . time() . "_{$rand}.pdf";
                $targetDir = __DIR__ . '/../uploads/proposal/';
                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

                if (!move_uploaded_file($file['tmp_name'], $targetDir . $safeName)) {
                    $errors[] = "Failed to upload Proposal.";
                } else {
                    $proposalRelPath = "uploads/proposal/" . $safeName;
                }
            }
        }

        if ($errors) {
            $errorsForView = $errors;
            $this->profile();
            return;
        }

        (new StudentModel())->upsertDocuments($userId, $cvRelPath, $proposalRelPath);

        header("Location: index.php?page=student.profile&saved=1");
        exit;
    }

    // ---------- Internship ----------
    public function internshipList(): void
    {
        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $internships = DB::select(
            "SELECT ip.id, ip.title, ip.company, ip.deadline, ip.requirements, ip.circular_path, ip.apply_link,
                    COALESCE(ua.name, ut.name) AS poster_name,
                    COALESCE(ua.aiub_id, ut.aiub_id) AS poster_aiub_id,
                    CASE
                        WHEN ip.alumni_id IS NOT NULL THEN 'alumni'
                        WHEN ip.teacher_id IS NOT NULL THEN 'teacher'
                        ELSE 'unknown'
                    END AS poster_role,
                    ia.id AS applied_id, ia.status AS applied_status
             FROM internship_posts ip
             LEFT JOIN users ua ON ua.id = ip.alumni_id
             LEFT JOIN users ut ON ut.id = ip.teacher_id
             LEFT JOIN internship_applications ia
                    ON ia.internship_id = ip.id AND ia.student_id = ?
             WHERE ip.is_active = 1
             ORDER BY ip.created_at DESC",
            "i",
            [$studentId]
        );

        $title = "Browse Internships";
        require __DIR__ . '/../View/student/Internships.php';
    }

    /**
     * ✅ NEW METHOD (does not change old features)
     * Dynamic search + filter for internships
     */
    public function internshipsSearchAjax(): void
    {
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
            return;
        }

        $studentId = (int)($_SESSION['user']['id'] ?? 0);
        $q = trim((string)($_POST['q'] ?? ''));
        $filter = (string)($_POST['filter'] ?? 'all'); // all|applied|not_applied

        $sql = "SELECT ip.id, ip.title, ip.company, ip.deadline, ip.requirements, ip.circular_path, ip.apply_link,
                       COALESCE(ua.name, ut.name) AS poster_name,
                       COALESCE(ua.aiub_id, ut.aiub_id) AS poster_aiub_id,
                       CASE
                           WHEN ip.alumni_id IS NOT NULL THEN 'alumni'
                           WHEN ip.teacher_id IS NOT NULL THEN 'teacher'
                           ELSE 'unknown'
                       END AS poster_role,
                       ia.id AS applied_id, ia.status AS applied_status
                FROM internship_posts ip
                LEFT JOIN users ua ON ua.id = ip.alumni_id
                LEFT JOIN users ut ON ut.id = ip.teacher_id
                LEFT JOIN internship_applications ia
                       ON ia.internship_id = ip.id AND ia.student_id = ?
                WHERE ip.is_active = 1";

        $types = "i";
        $params = [$studentId];

        if ($q !== '') {
            $like = '%' . $q . '%';
            $sql .= " AND (ip.title LIKE ? OR ip.company LIKE ? OR ip.requirements LIKE ?)";
            $types .= "sss";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($filter === 'applied') {
            $sql .= " AND ia.id IS NOT NULL";
        } elseif ($filter === 'not_applied') {
            $sql .= " AND ia.id IS NULL";
        }

        $sql .= " ORDER BY ip.created_at DESC";

        $rows = DB::select($sql, $types, $params);

        $html = $this->renderInternshipRows($rows);

        echo json_encode(['ok' => true, 'html' => $html, 'count' => count($rows)]);
    }

    private function renderInternshipRows(array $internships): string
    {
        if (empty($internships)) {
            return '<tr><td colspan="8" class="muted" style="padding:12px;">No internships found.</td></tr>';
        }

        $out = '';
        foreach ($internships as $i) {
            $id = (int)($i['id'] ?? 0);
            $applied = !empty($i['applied_id']);
            $applyLink = trim((string)($i['apply_link'] ?? ''));

            $out .= '<tr id="row-' . $id . '">';

            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">' . htmlspecialchars((string)($i['title'] ?? '')) . '</td>';
            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">' . htmlspecialchars((string)($i['company'] ?? '')) . '</td>';
            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">' . htmlspecialchars((string)($i['deadline'] ?? '')) . '</td>';

            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">'
                  . htmlspecialchars((string)($i['poster_name'] ?? ''))
                  . ' <span class="muted">(' . htmlspecialchars((string)($i['poster_aiub_id'] ?? '')) . ')</span>'
                  . '<div class="muted" style="font-size:12px;">' . htmlspecialchars(strtoupper((string)($i['poster_role'] ?? ''))) . '</div>'
                  . '</td>';

            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">'
                  . '<div style="max-width:420px; white-space:pre-wrap; line-height:1.4;">'
                  . htmlspecialchars((string)($i['requirements'] ?? ''))
                  . '</div></td>';

            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">';
            if (!empty($i['circular_path'])) {
                $out .= '<a class="btn" style="background:#6b7280;" href="download.php?type=circular&internship=' . $id . '">Download</a>';
            } else {
                $out .= '<span class="muted">N/A</span>';
            }
            $out .= '</td>';

            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);">';
            if ($applyLink !== '' && filter_var($applyLink, FILTER_VALIDATE_URL)) {
                $out .= '<a class="btn" target="_blank" rel="noopener noreferrer" href="' . htmlspecialchars($applyLink) . '">Open</a>';
            } else {
                $out .= '<span class="muted">N/A</span>';
            }
            $out .= '</td>';

            $out .= '<td style="padding:10px;border-bottom:1px solid var(--border);" class="actionCell">';
            if ($applied) {
                $out .= '<span class="muted">Applied ✅</span>';
            } else {
                $out .= '<button class="btn" onclick="applyInternship(' . $id . ')">Apply</button>';
            }
            $out .= '</td>';

            $out .= '</tr>';
        }

        return $out;
    }

    public function applyInternshipAjax(): void
    {
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
            return;
        }

        $studentId = (int)($_SESSION['user']['id'] ?? 0);
        $internshipId = (int)($_POST['internship_id'] ?? 0);

        if ($internshipId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid internship id']);
            return;
        }

        $exists = DB::select(
            "SELECT id FROM internship_applications WHERE student_id = ? AND internship_id = ? LIMIT 1",
            "ii",
            [$studentId, $internshipId]
        );
        if ($exists) {
            echo json_encode(['ok' => false, 'error' => 'Already applied']);
            return;
        }

        $active = DB::select(
            "SELECT id FROM internship_posts WHERE id = ? AND is_active = 1 LIMIT 1",
            "i",
            [$internshipId]
        );
        if (!$active) {
            echo json_encode(['ok' => false, 'error' => 'Internship not available']);
            return;
        }

        DB::exec(
            "INSERT INTO internship_applications (student_id, internship_id, status, created_at)
             VALUES (?, ?, 'pending', NOW())",
            "ii",
            [$studentId, $internshipId]
        );

        echo json_encode(['ok' => true]);
    }

    // ---------- Research ----------
    public function browseResearch(): void
    {
        $topics = DB::select(
            "SELECT rp.id, rp.title, rp.domain, rp.description, rp.created_at,
                    u.name AS teacher_name, u.aiub_id AS teacher_aiub_id
             FROM research_posts rp
             JOIN users u ON rp.teacher_id = u.id
             WHERE rp.is_active = 1
             ORDER BY rp.created_at DESC"
        );

        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $p = DB::select(
            "SELECT cv_path FROM student_profiles WHERE user_id = ? LIMIT 1",
            "i",
            [$studentId]
        )[0] ?? null;

        $hasCv = !empty($p['cv_path']);

        $reqRows = DB::select(
            "SELECT research_post_id, status
             FROM supervision_requests
             WHERE student_id = ?",
            "i",
            [$studentId]
        );

        $requestMap = [];
        foreach ($reqRows as $r) {
            $requestMap[(int)$r['research_post_id']] = $r['status'];
        }

        $title = "Browse Research Topics";
        require __DIR__ . '/../View/student/ResearchBrowse.php';
    }

    /**
     * ✅ NEW METHOD (does not change old features)
     * Dynamic search + filter for research topics
     */
    public function researchSearchAjax(): void
    {
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
            return;
        }

        $studentId = (int)($_SESSION['user']['id'] ?? 0);
        $q = trim((string)($_POST['q'] ?? ''));
        $filter = (string)($_POST['filter'] ?? 'all'); // all|not_requested

        $p = DB::select(
            "SELECT cv_path FROM student_profiles WHERE user_id = ? LIMIT 1",
            "i",
            [$studentId]
        )[0] ?? null;
        $hasCv = !empty($p['cv_path']);

        $sql = "SELECT rp.id, rp.title, rp.domain, rp.description,
                       u.name AS teacher_name, u.aiub_id AS teacher_aiub_id,
                       sr.status AS my_status
                FROM research_posts rp
                JOIN users u ON rp.teacher_id = u.id
                LEFT JOIN supervision_requests sr
                       ON sr.research_post_id = rp.id AND sr.student_id = ?
                WHERE rp.is_active = 1";

        $types = "i";
        $params = [$studentId];

        if ($q !== '') {
            $like = '%' . $q . '%';
            $sql .= " AND (rp.title LIKE ? OR rp.domain LIKE ?)";
            $types .= "ss";
            $params[] = $like;
            $params[] = $like;
        }

        if ($filter === 'not_requested') {
            $sql .= " AND sr.id IS NULL";
        }

        $sql .= " ORDER BY rp.created_at DESC";

        $rows = DB::select($sql, $types, $params);

        $html = $this->renderResearchCards($rows, $hasCv);

        echo json_encode(['ok' => true, 'html' => $html, 'count' => count($rows)]);
    }

    private function renderResearchCards(array $topics, bool $hasCv): string
    {
        if (empty($topics)) {
            return '<div class="card"><p class="muted">No research topics found.</p></div>';
        }

        $out = '';
        foreach ($topics as $t) {
            $id = (int)$t['id'];
            $status = $t['my_status'] ?? null;

            $out .= '<div class="card" style="margin-bottom:12px;">';
            $out .= '<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;">';

            $out .= '<div>';
            $out .= '<h3 style="margin:0;">' . htmlspecialchars((string)$t['title']) . '</h3>';
            $out .= '<div class="muted" style="margin-top:6px;">Domain: <b>' . htmlspecialchars((string)$t['domain']) . '</b> • Teacher: '
                 . htmlspecialchars((string)$t['teacher_name']) . ' (' . htmlspecialchars((string)$t['teacher_aiub_id']) . ')</div>';
            $out .= '</div>';

            $out .= '<div class="actionCell" id="action-' . $id . '" style="min-width:280px;">';

            if ($status) {
                $out .= '<span class="muted">Requested: ' . htmlspecialchars((string)$status) . '</span>';
            } else {
                $disabled = $hasCv ? '' : 'disabled';

                $out .= '<div style="display:flex; flex-direction:column; gap:8px;">';
                $out .= '<button class="btn" type="button" onclick="openProposalPicker(' . $id . ')" ' . $disabled . '>Upload Proposal (PDF)</button>';
                $out .= '<input type="file" id="proposalFile-' . $id . '" accept="application/pdf" style="display:none" onchange="onProposalSelected(' . $id . ')" />';

                $out .= '<div id="info-' . $id . '" class="muted" style="font-size:12px; line-height:1.4;">'
                     . 'Upload proposal for this topic (max 5MB). Your CV will be taken from Profile.'
                     . '</div>';

                $out .= '<button class="btn" id="reqBtn-' . $id . '" type="button" style="display:none" onclick="sendRequest(' . $id . ')" ' . $disabled . '>Request Supervisor</button>';
                $out .= '</div>';
            }

            $out .= '</div>'; // action cell
            $out .= '</div>'; // top row

            $out .= '<div style="margin-top:12px;background:#fff;border:1px solid var(--border);border-radius:10px;padding:12px;">';
            $out .= '<div style="font-weight:700;margin-bottom:6px;">Description</div>';
            $out .= '<div style="white-space:pre-wrap; line-height:1.5;">' . htmlspecialchars((string)$t['description']) . '</div>';
            $out .= '</div>';

            $out .= '</div>'; // card
        }

        return $out;
    }

    public function requestSupervisorAjax(): void
    {
        header('Content-Type: application/json');

        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Csrf::verify($token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'CSRF failed']);
            return;
        }

        $studentId = (int)($_SESSION['user']['id'] ?? 0);
        $postId = (int)($_POST['research_post_id'] ?? 0);

        if ($postId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid topic']);
            return;
        }

        $profile = DB::select(
            "SELECT cv_path, proposal_path FROM student_profiles WHERE user_id = ? LIMIT 1",
            "i",
            [$studentId]
        )[0] ?? null;

        $cvPath = $profile['cv_path'] ?? null;
        $proposalPath = $profile['proposal_path'] ?? null;

        if (!$cvPath || !$proposalPath) {
            echo json_encode(['ok' => false, 'error' => 'Upload your CV and Proposal first (Profile page).']);
            return;
        }

        $post = DB::select(
            "SELECT teacher_id FROM research_posts WHERE id = ? AND is_active = 1 LIMIT 1",
            "i",
            [$postId]
        );

        if (!$post) {
            echo json_encode(['ok' => false, 'error' => 'Topic not available']);
            return;
        }

        $teacherId = (int)$post[0]['teacher_id'];

        $exists = DB::select(
            "SELECT id FROM supervision_requests
             WHERE student_id = ? AND research_post_id = ? LIMIT 1",
            "ii",
            [$studentId, $postId]
        );

        if ($exists) {
            echo json_encode(['ok' => false, 'error' => 'Already requested']);
            return;
        }

        DB::exec(
            "INSERT INTO supervision_requests (student_id, teacher_id, research_post_id, status, cv_path, proposal_path, created_at)
             VALUES (?, ?, ?, 'pending', ?, ?, NOW())",
            "iiiss",
            [$studentId, $teacherId, $postId, $cvPath, $proposalPath]
        );

        echo json_encode(['ok' => true, 'status' => 'pending']);
    }

    public function myInternshipApplications(): void
    {
        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $apps = DB::select(
            "SELECT ia.id AS app_id, ia.status, ia.created_at,
                    ip.id AS internship_id, ip.title, ip.company, ip.deadline,
                    u.name AS alumni_name, u.aiub_id AS alumni_aiub_id
             FROM internship_applications ia
             JOIN internship_posts ip ON ia.internship_id = ip.id
             JOIN users u ON ip.alumni_id = u.id
             WHERE ia.student_id = ?
             ORDER BY ia.created_at DESC",
            "i",
            [$studentId]
        );

        $title = "My Internship Applications";
        require __DIR__ . '/../View/student/MyInternshipApplications.php';
    }

    public function myResearchRequests(): void
    {
        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $requests = DB::select(
            "SELECT sr.id, sr.status, sr.teacher_comment, sr.created_at,
                    rp.title, rp.domain,
                    u.name AS teacher_name, u.aiub_id AS teacher_aiub_id
             FROM supervision_requests sr
             JOIN research_posts rp ON sr.research_post_id = rp.id
             JOIN users u ON sr.teacher_id = u.id
             WHERE sr.student_id = ?
             ORDER BY sr.created_at DESC",
            "i",
            [$studentId]
        );

        $title = "My Research Requests";
        require __DIR__ . '/../View/student/ResearchRequests.php';
    }

    public function updateInfoForm(): void
    {
        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $profile = DB::select(
            "SELECT major, cgpa, credits_completed
             FROM student_profiles
             WHERE user_id = ? LIMIT 1",
            "i",
            [$studentId]
        )[0] ?? ['major' => '', 'cgpa' => '', 'credits_completed' => ''];

        $title = "Update Information";
        $errorsForView = [];
        $successForView = '';
        require __DIR__ . '/../View/student/UpdateInfo.php';
    }

    public function updateInfo(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=student.update");
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $errorsForView = ["Security check failed (CSRF). Please refresh and try again."];
            $this->updateInfoForm();
            return;
        }

        $studentId = (int)($_SESSION['user']['id'] ?? 0);

        $major = trim($_POST['major'] ?? '');
        $cgpa  = trim($_POST['cgpa'] ?? '');
        $credits = trim($_POST['credits_completed'] ?? '');

        $newPass = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $errors = [];

        if ($major === '' || mb_strlen($major) < 2 || mb_strlen($major) > 120) $errors[] = "Major must be 2–120 characters.";

        if ($cgpa === '' || !is_numeric($cgpa)) {
            $errors[] = "CGPA must be a number (e.g., 3.75).";
        } else {
            $cg = (float)$cgpa;
            if ($cg < 0.0 || $cg > 4.0) $errors[] = "CGPA must be between 0.00 and 4.00.";
        }

        if ($credits === '' || !ctype_digit($credits)) {
            $errors[] = "Credits completed must be a whole number.";
        } else {
            $cr = (int)$credits;
            if ($cr < 0 || $cr > 200) $errors[] = "Credits completed must be between 0 and 200.";
        }

        $updatePassword = false;
        if ($newPass !== '' || $confirm !== '') {
            if (strlen($newPass) < 8) $errors[] = "Password must be at least 8 characters.";
            if ($newPass !== $confirm) $errors[] = "Confirm password does not match.";
            $updatePassword = empty($errors);
        }

        if ($errors) {
            $errorsForView = $errors;
            $profile = ['major' => $major, 'cgpa' => $cgpa, 'credits_completed' => $credits];
            $title = "Update Information";
            $successForView = '';
            require __DIR__ . '/../View/student/UpdateInfo.php';
            return;
        }

        DB::exec(
            "UPDATE student_profiles SET major = ?, cgpa = ?, credits_completed = ?, updated_at = NOW()
             WHERE user_id = ?",
            "sdii",
            [$major, (float)$cgpa, (int)$credits, $studentId]
        );

        if ($updatePassword) {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            DB::exec(
                "UPDATE users SET password_hash = ? WHERE id = ?",
                "si",
                [$hash, $studentId]
            );
        }

        header("Location: index.php?page=student.dashboard");
        exit;
    }
    // ===============================
// Student: Messages + Chat
// ========================= GROUP CHAT (Student) =========================

public function messagesPage(): void
{
    $studentId = (int)($_SESSION['user']['id'] ?? 0);

    $groups = DB::select(
        "SELECT g.id, g.group_name, g.created_at,
                u.name AS teacher_name, u.aiub_id AS teacher_aiub_id
         FROM chat_group_members m
         JOIN chat_groups g ON g.id = m.group_id
         JOIN users u ON u.id = g.teacher_id
         WHERE m.student_id = ?
         ORDER BY g.created_at DESC",
        "i",
        [$studentId]
    );

    $title = "Messages";
    require __DIR__ . '/../View/student/Messages.php';
}

public function chatPage(): void
{
    $studentId = (int)($_SESSION['user']['id'] ?? 0);
    $groupId   = (int)($_GET['group_id'] ?? 0);

    $g = DB::select(
        "SELECT g.id, g.group_name, g.teacher_id
         FROM chat_groups g
         JOIN chat_group_members m ON m.group_id = g.id
         WHERE g.id = ? AND m.student_id = ?
         LIMIT 1",
        "ii",
        [$groupId, $studentId]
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
    $messages = array_reverse($rows);

    $title = "Chat - " . (string)$g['group_name'];
    $group = $g;

    require __DIR__ . '/../View/student/Chat.php';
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

    $studentId = (int)($_SESSION['user']['id'] ?? 0);
    $groupId   = (int)($_POST['group_id'] ?? 0);
    $message   = trim((string)($_POST['message'] ?? ''));

    if ($groupId <= 0 || $message === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid input']);
        return;
    }

    $m = DB::select(
        "SELECT id FROM chat_group_members WHERE group_id = ? AND student_id = ? LIMIT 1",
        "ii",
        [$groupId, $studentId]
    );
    if (!$m) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        return;
    }

    if (mb_strlen($message) > 1000) $message = mb_substr($message, 0, 1000);

    DB::exec(
        "INSERT INTO chat_messages (group_id, sender_id, sender_role, message, created_at)
         VALUES (?, ?, 'student', ?, NOW())",
        "iis",
        [$groupId, $studentId, $message]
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

    $studentId = (int)($_SESSION['user']['id'] ?? 0);
    $groupId   = (int)($_POST['group_id'] ?? 0);
    $afterId   = (int)($_POST['after_id'] ?? 0);

    if ($groupId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid group']);
        return;
    }

    $mem = DB::select(
        "SELECT id FROM chat_group_members WHERE group_id = ? AND student_id = ? LIMIT 1",
        "ii",
        [$groupId, $studentId]
    );
    if (!$mem) {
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
