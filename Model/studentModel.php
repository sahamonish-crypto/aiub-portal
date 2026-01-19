<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

class StudentModel
{
    public function getProfile(int $userId): array
    {
        $row = DB::select(
            "SELECT user_id, department, major, cgpa, credits_completed, linkedin_url, researchgate_url,
                    cv_path, proposal_path, updated_at
             FROM student_profiles
             WHERE user_id = ?
             LIMIT 1",
            "i",
            [$userId]
        )[0] ?? null;

        // Always return safe array (prevents undefined index issues)
        if (!$row) {
            return [
                'user_id' => $userId,
                'department' => '',
                'major' => '',
                'cgpa' => null,
                'credits_completed' => null,
                'linkedin_url' => '',
                'researchgate_url' => '',
                'cv_path' => null,
                'proposal_path' => null,
                'updated_at' => null,
            ];
        }

        return $row;
    }

    /**
     * Keep your existing API name used by UploadController
     * ✅ UploadController calls upsertFiles(), so we implement it.
     */
    public function upsertFiles(int $userId, ?string $cvPath, ?string $proposalPath): void
{
    $exists = DB::select(
        "SELECT user_id FROM student_profiles WHERE user_id = ? LIMIT 1",
        "i",
        [$userId]
    );

    if ($exists) {
        DB::exec(
            "UPDATE student_profiles
             SET cv_path = COALESCE(?, cv_path),
                 proposal_path = COALESCE(?, proposal_path),
                 updated_at = NOW()
             WHERE user_id = ?",
            "ssi",
            [$cvPath, $proposalPath, $userId]
        );
    } else {
        DB::exec(
            "INSERT INTO student_profiles (user_id, cv_path, proposal_path, created_at)
             VALUES (?, ?, ?, NOW())",
            "iss",
            [$userId, $cvPath, $proposalPath]
        );
    }
}


    /**
     * ✅ Works whether student_profiles row exists or not.
     * Pass null for any file you did not upload.
     */
    public function upsertDocuments(int $userId, ?string $cvPath, ?string $proposalPath): void
    {
        DB::exec(
            "INSERT INTO student_profiles (user_id, cv_path, proposal_path, updated_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                cv_path = COALESCE(VALUES(cv_path), cv_path),
                proposal_path = COALESCE(VALUES(proposal_path), proposal_path),
                updated_at = NOW()",
            "iss",
            [$userId, $cvPath, $proposalPath]
        );
    }
}
