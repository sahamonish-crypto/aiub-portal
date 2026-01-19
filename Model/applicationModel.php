<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

class ApplicationModel
{
    public function updateSupervisionRequestStatus(int $requestId, int $teacherId, string $status): bool {
        $affected = DB::exec(
            "UPDATE supervision_requests
             SET status = ?
             WHERE id = ? AND teacher_id = ?",
            "sii",
            [$status, $requestId, $teacherId]
        );
        return $affected > 0;
    }

    public function updateInternshipAppStatus(int $appId, int $alumniId, string $status): bool {
        $affected = DB::exec(
            "UPDATE internship_applications ia
             JOIN internship_posts ip ON ia.internship_id = ip.id
             SET ia.status = ?
             WHERE ia.id = ? AND ip.alumni_id = ?",
            "sii",
            [$status, $appId, $alumniId]
        );
        return $affected > 0;
    }
}
