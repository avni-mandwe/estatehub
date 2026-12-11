<?php
declare(strict_types=1);

/**
 * Shared image upload rules for property listings.
 * Allowed: JPEG, PNG, WebP. Max 2 MB per image. Max 5 images per property.
 */
function property_uploads_dir(): string
{
    return dirname(__DIR__) . '/uploads/properties';
}

function property_image_max_bytes(): int
{
    return 2 * 1024 * 1024;
}

function property_image_max_count(): int
{
    return 5;
}

/**
 * Turn a multi-file <input name="images[]"> entry into a flat list of files.
 *
 * @return array<int, array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function normalize_uploaded_files(?array $entry): array
{
    if (!is_array($entry) || !isset($entry['name'])) {
        return [];
    }
    if (!is_array($entry['name'])) {
        return [$entry];
    }

    $files = [];
    foreach (array_keys($entry['name']) as $i) {
        if ((int) ($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name'     => (string) ($entry['name'][$i] ?? ''),
            'type'     => (string) ($entry['type'][$i] ?? ''),
            'tmp_name' => (string) ($entry['tmp_name'][$i] ?? ''),
            'error'    => (int) ($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size'     => (int) ($entry['size'][$i] ?? 0),
        ];
    }
    return $files;
}

/**
 * Validate one uploaded image and move it into uploads/properties with a random name.
 *
 * @return string relative path, e.g. "uploads/properties/9f3a...c1.jpg"
 * @throws RuntimeException with a message safe to show to the user
 */
function store_property_image(array $file, int $number): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image ' . $number . ': the upload failed. Please try again.');
    }

    $tmp  = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Image ' . $number . ': no valid file was received.');
    }
    if ($size <= 0 || $size > property_image_max_bytes()) {
        throw new RuntimeException('Image ' . $number . ': the file must be 2 MB or smaller.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmp);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Image ' . $number . ': only JPG, PNG and WebP files are allowed.');
    }
    if (@getimagesize($tmp) === false) {
        throw new RuntimeException('Image ' . $number . ': the file is not a readable image.');
    }

    $dir = property_uploads_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('The upload folder is not writable. Please contact the administrator.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($tmp, $dir . '/' . $fileName)) {
        throw new RuntimeException('Image ' . $number . ': the file could not be saved.');
    }

    return 'uploads/properties/' . $fileName;
}

/**
 * Collect image file paths of a property. Call this BEFORE deleting the property.
 *
 * @return array<int, string>
 */
function property_image_paths(PDO $pdo, int $propertyId): array
{
    $stmt = $pdo->prepare('SELECT file_path FROM property_images WHERE property_id = ?');
    $stmt->execute([$propertyId]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Remove uploaded image files that belong to this application.
 *
 * @param array<int, string> $paths
 */
function delete_uploaded_files(array $paths): void
{
    foreach ($paths as $path) {
        if (str_starts_with($path, 'uploads/properties/')) {
            $full = dirname(__DIR__) . '/' . $path;
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }
}
