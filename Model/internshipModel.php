<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

class InternshipModel {
    public function create(int $alumniId, string $title, string $company, string $req, string $deadline): void {
        DB::exec(
            "INSERT INTO internship_posts (alumni_id, title, company, requirements, deadline, created_at, is_active)
             VALUES (?, ?, ?, ?, ?, NOW(), 1)",
            "issss",
            [$alumniId, $title, $company, $req, $deadline]
        );
    }

    public function getByAlumni(int $alumniId): array {
        return DB::select(
            "SELECT id, title, company, deadline, created_at, is_active
             FROM internship_posts
             WHERE alumni_id = ?
             ORDER BY created_at DESC",
            "i",
            [$alumniId]
        );
    }
}
