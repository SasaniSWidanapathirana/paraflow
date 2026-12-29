<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/profileModels.php';
function profileResponse(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
if (!current_user()) profileResponse(401, ['success'=>false,'message'=>'Please sign in.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') profileResponse(405, ['success'=>false,'message'=>'Method not allowed.']);
$expected = $_SESSION['csrf_token'] ?? '';
$provided = $_POST['csrf_token'] ?? '';
if (!is_string($expected) || $expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
    profileResponse(403, ['success'=>false,'message'=>'Invalid security token. Reload and try again.']);
}
try {
    $uid = (int)$_SESSION['user_id'];
    $model = new Profile((new Database())->connect());
    if (!$model->find($uid)) profileResponse(404, ['success'=>false,'message'=>'Account not found.']);
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'update') {
        $data = [];
        // Email, position, department and managers are managed by the Administrator, so only these are accepted
        foreach (['first_name','last_name','date_of_birth','sex','mobile_phone','work_phone'] as $key) {
            $data[$key] = trim((string)($_POST[$key] ?? ''));
        }
        if (!preg_match("/^[\\p{L} .'-]{1,50}$/u", $data['first_name']) || !preg_match("/^[\\p{L} .'-]{1,50}$/u", $data['last_name'])) {
            profileResponse(422, ['success'=>false,'message'=>'Enter valid first and last names.']);
        }
        if ($data['date_of_birth'] !== '') {
            $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $data['date_of_birth']);
            if (!$dob || $dob->format('Y-m-d') !== $data['date_of_birth'] || $dob > new DateTimeImmutable('today')) {
                profileResponse(422, ['success'=>false,'message'=>'Enter a valid date of birth.']);
            }
        }
        if ($data['sex'] !== '' && !in_array($data['sex'], ['Male','Female','Other'], true)) {
            profileResponse(422, ['success'=>false,'message'=>'Choose a valid sex option.']);
        }
        foreach (['mobile_phone','work_phone'] as $key) {
            if ($data[$key] !== '' && !preg_match('/^\\+?[0-9 ()-]{7,20}$/', $data[$key])) {
                profileResponse(422, ['success'=>false,'message'=>'Enter valid phone numbers.']);
            }
        }
        $data['date_of_birth'] = $data['date_of_birth'] ?: null;
        $data['sex'] = $data['sex'] ?: null;
        $data['mobile_phone'] = $data['mobile_phone'] ?: null;
        $data['work_phone'] = $data['work_phone'] ?: null;
        $model->update($uid, $data);
        profileResponse(200, ['success'=>true,'message'=>'Profile updated.']);
    }
    if ($action === 'photo') {
        $file = $_FILES['photo'] ?? null;
        if (!is_array($file) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            profileResponse(422, ['success'=>false,'message'=>'Photo upload failed.']);
        }
        if ($file['size'] <= 0 || $file['size'] > 2 * 1024 * 1024) {
            profileResponse(422, ['success'=>false,'message'=>'Photo must be 2 MB or less.']);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!isset($allowed[$mime]) || !@getimagesize($file['tmp_name'])) {
            profileResponse(422, ['success'=>false,'message'=>'Upload a valid JPG, PNG or WebP image.']);
        }
        $dir = __DIR__ . '/../public/uploads/avatars/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create avatar directory.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
            throw new RuntimeException('Failed to store uploaded photo.');
        }
        $old = $model->find($uid)['photo'] ?? null;
        try { $model->setPhoto($uid, $filename); }
        catch (Throwable $e) { @unlink($dir . $filename); throw $e; }
        if ($old && $old !== $filename && is_file($dir . basename($old))) @unlink($dir . basename($old));
        profileResponse(200, ['success'=>true,'message'=>'Photo updated.','url'=>'/paraflow/public/uploads/avatars/'.$filename]);
    }
    if ($action === 'remove_photo') {
        $old = $model->find($uid)['photo'] ?? null;
        if (!$old) profileResponse(422, ['success'=>false,'message'=>'You have no profile photo to remove.']);
        $model->setPhoto($uid, null);
        $file = __DIR__ . '/../public/uploads/avatars/' . basename($old);
        if (is_file($file)) @unlink($file);
        profileResponse(200, ['success'=>true,'message'=>'Photo removed.']);
    }
    if ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $next    = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $hash = $model->passwordHash($uid);
        if ($current === '' || !$hash || !password_verify($current, $hash)) {
            profileResponse(422, ['success'=>false,'message'=>'Your current password is incorrect.']);
        }
        if (strlen($next) < 8 || strlen($next) > 72 || !preg_match('/[a-z]/', $next) || !preg_match('/[A-Z]/', $next) || !preg_match('/\d/', $next)) {
            profileResponse(422, ['success'=>false,'message'=>'Use 8 to 72 characters with upper and lower case letters and a number.']);
        }
        if ($next === $current) {
            profileResponse(422, ['success'=>false,'message'=>'The new password must be different from the current one.']);
        }
        if ($next !== $confirm) {
            profileResponse(422, ['success'=>false,'message'=>'The new passwords do not match.']);
        }
        $model->setPassword($uid, $next);
        session_regenerate_id(true);
        refresh_password_mark($uid); // other devices are signed out, this one stays
        log_auth_event($uid, 'PASSWORD_CHANGED', 'Changed own password from the profile page');
        profileResponse(200, ['success'=>true,'message'=>'Password updated.']);
    }
    profileResponse(400, ['success'=>false,'message'=>'Unknown action.']);
} catch (PDOException $e) {
    error_log('Profile database error: ' . $e->getMessage());
    profileResponse(500, ['success'=>false,'message'=>'Unable to save profile. Check database schema and server logs.']);
} catch (Throwable $e) {
    error_log('Profile error: ' . $e->getMessage());
    profileResponse(500, ['success'=>false,'message'=>'Unable to process profile request.']);
}
