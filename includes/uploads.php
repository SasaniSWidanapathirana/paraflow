<?php
declare(strict_types=1);

/** Thrown for user-fixable input problems; the message is safe to show. */
final class ValidationError extends RuntimeException {}

const UPLOAD_DIR       = __DIR__ . '/../uploads/requests/';   // blocked from direct web access by .htaccess
const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const UPLOAD_TYPES     = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
];

/**
 * Validate one uploaded file from $_FILES. Returns null when no file was sent.
 * The file's real type is checked from its contents, not its name.
 */
function inspect_upload(?array $file): ?array
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new ValidationError('The file could not be uploaded. Please try again.');
    }
    if ($file['size'] <= 0 || $file['size'] > UPLOAD_MAX_BYTES) {
        throw new ValidationError('File must be 5 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime])) {
        throw new ValidationError('Only PDF, JPG, PNG or WebP files are allowed.');
    }
    return [
        'tmp_name'      => $file['tmp_name'],
        'original_name' => mb_substr(basename((string)$file['name']), 0, 255),
        'stored_name'   => bin2hex(random_bytes(16)) . '.' . UPLOAD_TYPES[$mime],
        'mime_type'     => $mime,
        'file_size'     => (int)$file['size'],
    ];
}

/** Move an inspected upload into private storage. */
function store_upload(array $upload): void
{
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('Upload folder is missing.');
    }
    if (!move_uploaded_file($upload['tmp_name'], UPLOAD_DIR . $upload['stored_name'])) {
        throw new RuntimeException('Could not store the uploaded file.');
    }
}

/** Insert the attachment row for a stored upload (first revision of its document group). */
function insert_attachment(PDO $db, int $requestId, string $group, string $type, array $upload, bool $sensitive, int $userId): void
{
    $db->prepare(
        'INSERT INTO attachments (request_id, document_group, revision_no, attachment_type, original_name, stored_name,
                                  mime_type, file_size, is_sensitive, cycle_no, uploaded_by)
         VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, 1, ?)'
    )->execute([
        $requestId, $group, $type, $upload['original_name'], $upload['stored_name'],
        $upload['mime_type'], $upload['file_size'], $sensitive ? 1 : 0, $userId,
    ]);
}
