<?php
declare(strict_types=1);

final class Profile
{
    public function __construct(private PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare(
            'SELECT u.user_id, u.email, r.role_name AS role,
                    u.first_name, u.last_name, u.position,
                    d.department_name AS department,
                    u.date_of_birth, u.sex, u.mobile_phone, u.work_phone,
                    u.head_of_department, u.supervisor, u.photo
             FROM users u
             JOIN roles r       ON r.role_id = u.role_id
             JOIN departments d ON d.department_id = u.department_id
             WHERE u.user_id = :id
             LIMIT 1'
        );
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Employee-editable fields only. Email, position, department and managers are admin-managed. */
    public function update(int $id, array $d): void
    {
        $st = $this->db->prepare(
            'UPDATE users
             SET first_name = :fn, last_name = :ln,
                 full_name = CONCAT(:fn2, " ", :ln2),
                 date_of_birth = :dob, sex = :sex,
                 mobile_phone = :mob, work_phone = :work
             WHERE user_id = :id'
        );
        $st->execute([
            ':fn'  => $d['first_name'], ':ln'  => $d['last_name'],
            ':fn2' => $d['first_name'], ':ln2' => $d['last_name'],
            ':dob' => $d['date_of_birth'], ':sex' => $d['sex'],
            ':mob' => $d['mobile_phone'],  ':work' => $d['work_phone'],
            ':id'  => $id,
        ]);
    }

    public function setPhoto(int $id, ?string $filename): void
    {
        $this->db->prepare('UPDATE users SET photo = :photo WHERE user_id = :id')
                 ->execute([':photo' => $filename, ':id' => $id]);
    }

    public function passwordHash(int $id): ?string
    {
        $st = $this->db->prepare('SELECT password_hash FROM users WHERE user_id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $hash = $st->fetchColumn();
        return is_string($hash) ? $hash : null;
    }

    public function setPassword(int $id, string $plain): void
    {
        $this->db->prepare('UPDATE users SET password_hash = :h WHERE user_id = :id')
                 ->execute([':h' => password_hash($plain, PASSWORD_DEFAULT), ':id' => $id]);
    }
}
