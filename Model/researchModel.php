<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

class ResearchModel
{
    public function create(int $teacherId, string $title, string $domain, string $description): void {
        DB::exec(
            "INSERT INTO research_posts (teacher_id, title, domain, description, created_at, is_active)
             VALUES (?, ?, ?, ?, NOW(), 1)",
            "isss",
            [$teacherId, $title, $domain, $description]
        );
    }

    public function getByTeacher(int $teacherId): array {
        return DB::select(
            "SELECT id, title, domain, description, created_at, is_active
             FROM research_posts
             WHERE teacher_id = ?
             ORDER BY created_at DESC",
            "i",
            [$teacherId]
        );
    }

    public function getOneByTeacher(int $postId, int $teacherId): ?array {
        $rows = DB::select(
            "SELECT id, title, domain, description, is_active
             FROM research_posts
             WHERE id = ? AND teacher_id = ?
             LIMIT 1",
            "ii",
            [$postId, $teacherId]
        );
        return $rows[0] ?? null;
    }

    public function updateByTeacher(int $postId, int $teacherId, string $title, string $domain, string $description): bool {
        $affected = DB::exec(
            "UPDATE research_posts
             SET title = ?, domain = ?, description = ?
             WHERE id = ? AND teacher_id = ?",
            "sssii",
            [$title, $domain, $description, $postId, $teacherId]
        );
        return $affected > 0;
    }

    // Delete in a way that also removes it from Student Browse + My Requests
    public function deleteByTeacher(int $postId, int $teacherId): void {
        // 1) delete related supervision requests
        DB::exec(
            "DELETE FROM supervision_requests
             WHERE research_post_id = ? AND teacher_id = ?",
            "ii",
            [$postId, $teacherId]
        );

        // 2) delete the post itself
        DB::exec(
            "DELETE FROM research_posts
             WHERE id = ? AND teacher_id = ?",
            "ii",
            [$postId, $teacherId]
        );
    }
}
