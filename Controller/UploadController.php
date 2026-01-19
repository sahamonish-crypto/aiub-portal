<?php
declare(strict_types=1);

require_once __DIR__ . '/../Model/studentModel.php';
require_once __DIR__ . '/../Model/db.php';
require_once __DIR__ . '/../core/Csrf.php';

class UploadController
{
    public function uploadStudentFiles(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?page=student.profile");
            exit;
        }

        $user = $_SESSION['user'] ?? null;
        if (!$user || ($user['role'] ?? '') !== 'student') {
            require __DIR__ . '/../View/common/Unauthorized.php';
            exit;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!Csrf::verify($token)) {
            $model = new StudentModel();
            $profile = $model->getProfile((int)$user['id']);
            $errorsForView = ["Security check failed (CSRF). Please refresh and try again."];
            require __DIR__ . '/../View/student/Profile.php';
            return;
        }

        $userId = (int)$user['id'];

        // ✅ ensure profile row exists (prevents later missing row issues)
        DB::exec(
            "INSERT INTO student_profiles (user_id, updated_at)
             VALUES (?, NOW())
             ON DUPLICATE KEY UPDATE updated_at = NOW()",
            "i",
            [$userId]
        );

        $errors = [];
        $savedCv = null;
        $savedProposal = null;

        // folders
        $baseUploadDir = __DIR__ . '/../uploads';
        $cvDir = $baseUploadDir . '/cv';
        $propDir = $baseUploadDir . '/proposal';
        if (!is_dir($cvDir)) mkdir($cvDir, 0755, true);
        if (!is_dir($propDir)) mkdir($propDir, 0755, true);

        // ✅ MUST match your form names: cv_file & proposal_file
        if (!empty($_FILES['cv_file']) && ($_FILES['cv_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $cvErrors = $this->validatePdf($_FILES['cv_file'], 'CV');
            $errors = array_merge($errors, $cvErrors);
            if (!$cvErrors) {
                $savedCv = $this->movePdf($_FILES['cv_file'], $cvDir, "cv", $userId);
                if ($savedCv === null) $errors[] = "Could not save CV file.";
            }
        }

        if (!empty($_FILES['proposal_file']) && ($_FILES['proposal_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $pErrors = $this->validatePdf($_FILES['proposal_file'], 'Proposal');
            $errors = array_merge($errors, $pErrors);
            if (!$pErrors) {
                $savedProposal = $this->movePdf($_FILES['proposal_file'], $propDir, "proposal", $userId);
                if ($savedProposal === null) $errors[] = "Could not save Proposal file.";
            }
        }

        if ($errors) {
            $model = new StudentModel();
            $profile = $model->getProfile($userId);
            $errorsForView = $errors;
            require __DIR__ . '/../View/student/Profile.php';
            return;
        }

        // ✅ Now works (method exists)
        (new StudentModel())->upsertFiles($userId, $savedCv, $savedProposal);

        Csrf::rotate();
        header("Location: index.php?page=student.profile&success=1");
        exit;
    }

    private function validatePdf(array $file, string $label): array
    {
        $errors = [];

        if (($file['size'] ?? 0) > (5 * 1024 * 1024)) {
            $errors[] = "$label must be <= 5MB.";
            return $errors;
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $errors[] = "$label must be a PDF file.";
            return $errors;
        }

        $tmp = $file['tmp_name'] ?? '';
        if (!$tmp || !is_uploaded_file($tmp)) {
            $errors[] = "$label upload failed.";
            return $errors;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp);
        if ($mime !== 'application/pdf') {
            $errors[] = "$label must be a valid PDF.";
            return $errors;
        }

        return $errors;
    }

    private function movePdf(array $file, string $targetDir, string $prefix, int $userId): ?string
    {
        $tmp = $file['tmp_name'] ?? '';
        if (!$tmp || !is_uploaded_file($tmp)) return null;

        $safeName = $prefix . "_" . $userId . "_" . date('Ymd_His') . "_" . bin2hex(random_bytes(4)) . ".pdf";
        $targetPath = rtrim($targetDir, '/') . "/" . $safeName;

        if (!move_uploaded_file($tmp, $targetPath)) return null;

        // relative path used by download.php
        $relativeDir = str_contains($targetDir, '/proposal') ? 'uploads/proposal' : 'uploads/cv';
        return $relativeDir . "/" . $safeName;
    }
}
