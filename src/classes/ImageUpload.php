<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * ImageUpload
 * Checks an uploaded product photo and saves it in the images table.
 * The real file type is read from the file's bytes (not its name), the size
 * is limited to 1 MB, and only JPEG, PNG and WebP are accepted.
 */

declare(strict_types=1);

final class ImageUpload
{
    public const MAX_BYTES = 1048576;
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Returns [imageId|null, error|null]. [null, null] means no file was chosen.
     */
    public static function store(?array $file): array
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }
        if (is_array($file['error'])) {
            return [null, 'Upload one photo at a time.'];
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > self::MAX_BYTES) {
            return [null, 'The photo is too big. Use one under 1 MB.'];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [null, 'The photo did not upload. Please try again.'];
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, self::TYPES, true) || @getimagesize($file['tmp_name']) === false) {
            return [null, 'Only JPG, PNG or WebP photos are allowed.'];
        }
        Database::run('INSERT INTO images (mime, data) VALUES (?, ?)', [$mime, file_get_contents($file['tmp_name'])]);
        return [(int) Database::pdo()->lastInsertId(), null];
    }

    /**
     * Delete a stored photo only when no product uses it any more. Products of the same
     * brand share the brand photo, so replacing one product's photo must not take it
     * away from the others.
     */
    public static function deleteIfUnused(?int $imageId): void
    {
        if ($imageId !== null && !Database::value('SELECT 1 FROM products WHERE image_id = ? LIMIT 1', [$imageId])) {
            Database::run('DELETE FROM images WHERE id = ?', [$imageId]);
        }
    }
}
