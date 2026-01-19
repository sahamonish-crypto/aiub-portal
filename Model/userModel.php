<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

class UserModel {
    public function findByEmail(string $email): ?array
    {
        $rows = DB::select(
            "SELECT id, aiub_id, name, email, role, password_hash, status, is_active
             FROM users
             WHERE email = ?
             LIMIT 1",
            "s",
            [$email]
        );

        return $rows[0] ?? null;
    }
}
