<?php
/**
 * CampusVote - Admin Helper Functions
 *
 * Centralizes election status rules, date validation, lock checks,
 * and secure candidate image upload handling.
 */

declare(strict_types=1);

const ELECTION_STATUSES = ['draft', 'scheduled', 'active', 'completed', 'published'];

/**
 * Returns allowed next statuses given the current election status.
 *
 * @return string[]
 */
function getAllowedStatusTransitions(string $currentStatus): array
{
    $map = [
        'draft'     => ['draft', 'scheduled', 'active'],
        'scheduled' => ['draft', 'scheduled', 'active'],
        'active'    => ['active', 'completed'],
        'completed' => ['completed', 'published'],
        'published' => ['published'],
    ];

    return $map[$currentStatus] ?? ['draft'];
}

/**
 * Determines whether an election's configuration, candidates, and
 * pre-vote eligibility are locked (voting has started or votes exist).
 */
function isElectionLocked(array $election, int $voteCount = 0): bool
{
    if ($voteCount > 0) {
        return true;
    }

    return in_array($election['status'] ?? '', ['active', 'completed', 'published'], true);
}

/**
 * Converts HTML5 datetime-local input (Y-m-d\TH:i) to MySQL DATETIME (Y-m-d H:i:s).
 */
function parseDateTimeLocal(string $input): ?DateTimeImmutable
{
    $trimmed = trim($input);
    if ($trimmed === '') {
        return null;
    }

    $formats = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'];
    foreach ($formats as $format) {
        $dt = DateTimeImmutable::createFromFormat($format, $trimmed);
        $errors = DateTimeImmutable::getLastErrors();
        if ($dt !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $dt;
        }
    }

    return null;
}

/**
 * Formats a MySQL DATETIME string for HTML5 datetime-local input.
 */
function formatForDateTimeLocal(?string $mysqlDateTime): string
{
    if ($mysqlDateTime === null || $mysqlDateTime === '') {
        return '';
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $mysqlDateTime);
    return $dt !== false ? $dt->format('Y-m-d\TH:i') : '';
}

/**
 * Returns CSS badge class for an election status.
 */
function getStatusBadgeClass(string $status): string
{
    return match ($status) {
        'draft'     => 'badge-slate',
        'scheduled' => 'badge-amber',
        'active'    => 'badge-green',
        'completed' => 'badge-blue',
        'published' => 'badge-navy',
        default     => 'badge-slate',
    };
}

/**
 * Validates an image file on disk using size, finfo MIME type, and getimagesize().
 * Never trusts client-supplied filenames or extensions.
 *
 * @return array{valid: bool, ext: ?string, image_type: ?int, error: ?string}
 */
function validateCandidateImageFile(string $filePath, ?int $reportedSize = null): array
{
    $maxBytes = 2 * 1024 * 1024; // 2 MB

    if (!is_file($filePath)) {
        return ['valid' => false, 'ext' => null, 'image_type' => null, 'error' => 'Invalid uploaded file.'];
    }

    $actualSize = filesize($filePath);
    if (
        $actualSize === false ||
        $actualSize <= 0 ||
        $actualSize > $maxBytes ||
        ($reportedSize !== null && ($reportedSize <= 0 || $reportedSize > $maxBytes))
    ) {
        return ['valid' => false, 'ext' => null, 'image_type' => null, 'error' => 'Candidate photo must be smaller than 2 MB.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo !== false ? finfo_file($finfo, $filePath) : false;
    if ($finfo !== false) {
        finfo_close($finfo);
    }

    $allowedMimes = [
        'image/jpeg' => ['ext' => 'jpg',  'type' => IMAGETYPE_JPEG],
        'image/png'  => ['ext' => 'png',  'type' => IMAGETYPE_PNG],
        'image/webp' => ['ext' => 'webp', 'type' => IMAGETYPE_WEBP],
    ];

    if (!is_string($mimeType) || !isset($allowedMimes[$mimeType])) {
        return ['valid' => false, 'ext' => null, 'image_type' => null, 'error' => 'Only valid JPG, PNG, and WEBP images are allowed.'];
    }

    $imageInfo = @getimagesize($filePath);
    if (
        $imageInfo === false ||
        ($imageInfo[0] ?? 0) <= 0 ||
        ($imageInfo[1] ?? 0) <= 0 ||
        ($imageInfo[0] ?? 0) > 4096 ||
        ($imageInfo[1] ?? 0) > 4096 ||
        ($imageInfo[2] ?? null) !== $allowedMimes[$mimeType]['type']
    ) {
        return ['valid' => false, 'ext' => null, 'image_type' => null, 'error' => 'Uploaded file could not be verified as a valid image.'];
    }

    return [
        'valid'      => true,
        'ext'        => $allowedMimes[$mimeType]['ext'],
        'image_type' => $allowedMimes[$mimeType]['type'],
        'error'      => null,
    ];
}

/**
 * Re-encodes a verified image via GD to strip metadata/polyglot payloads when available.
 */
function reencodeCandidateImage(string $sourcePath, string $destPath, int $imageType): bool
{
    if (!extension_loaded('gd')) {
        return false;
    }

    $image = match ($imageType) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
        IMAGETYPE_PNG  => @imagecreatefrompng($sourcePath),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
        default        => false,
    };

    if ($image === false) {
        return false;
    }

    if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }

    $saved = match ($imageType) {
        IMAGETYPE_JPEG => @imagejpeg($image, $destPath, 88),
        IMAGETYPE_PNG  => @imagepng($image, $destPath, 6),
        IMAGETYPE_WEBP => function_exists('imagewebp') ? @imagewebp($image, $destPath, 88) : false,
        default        => false,
    };

    imagedestroy($image);
    return $saved;
}

/**
 * Validates and stores an uploaded candidate image in uploads/candidates/.
 *
 * @return array{path: ?string, error: ?string}
 */
function handleCandidatePhotoUpload(array $file, string $projectRoot): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => null, 'error' => 'File upload failed. Please try again with a valid image.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['path' => null, 'error' => 'Invalid uploaded file.'];
    }

    $reportedSize = isset($file['size']) ? (int) $file['size'] : null;
    $validation   = validateCandidateImageFile($tmpPath, $reportedSize);
    if (!$validation['valid'] || $validation['ext'] === null || $validation['image_type'] === null) {
        return ['path' => null, 'error' => $validation['error'] ?? 'Invalid image file.'];
    }

    $uploadDir = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'candidates';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['path' => null, 'error' => 'Server could not prepare the upload directory.'];
    }

    $safeFilename = bin2hex(random_bytes(16)) . '.' . $validation['ext'];
    $destination  = $uploadDir . DIRECTORY_SEPARATOR . $safeFilename;

    // Prefer GD re-encoding to strip embedded payloads; fall back to move_uploaded_file
    if (!reencodeCandidateImage($tmpPath, $destination, $validation['image_type'])) {
        if (!move_uploaded_file($tmpPath, $destination)) {
            return ['path' => null, 'error' => 'Failed to save uploaded candidate photo.'];
        }
    }

    @chmod($destination, 0644);

    return ['path' => 'uploads/candidates/' . $safeFilename, 'error' => null];
}

/**
 * Safely deletes a previously uploaded candidate photo inside uploads/candidates/.
 * Prevents path traversal by enforcing canonical directory containment and filename format.
 */
function deleteCandidatePhotoFile(?string $relativePath, string $projectRoot): void
{
    if ($relativePath === null || $relativePath === '') {
        return;
    }

    $normalized = str_replace('\\', '/', $relativePath);
    if (!str_starts_with($normalized, 'uploads/candidates/') || str_contains($normalized, '..')) {
        return;
    }

    $filename = substr($normalized, strlen('uploads/candidates/'));
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp)$/', $filename)) {
        return;
    }

    $uploadDir = realpath(rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'candidates');
    if ($uploadDir === false) {
        return;
    }

    $fullPath = realpath($uploadDir . DIRECTORY_SEPARATOR . $filename);
    if ($fullPath === false || !str_starts_with($fullPath, $uploadDir . DIRECTORY_SEPARATOR)) {
        return;
    }

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}
