<?php
declare(strict_types=1);

class UploadValidation
{
    public const MAX_BYTES = 5242880; // 5MB

    public static function validatePdf(array $file, string $label): array
    {
        $errors = [];
        if (!isset($file['error']) || is_array($file['error'])) return ["Invalid $label upload data."];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = self::friendlyUploadError($file['error'], $label);
            return $errors;
        }

        if (($file['size'] ?? 0) <= 0) $errors[] = "$label file is empty.";
        elseif ($file['size'] > self::MAX_BYTES) $errors[] = "$label must be 5MB or less.";

        $ext = strtolower(pathinfo(($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'pdf') $errors[] = "$label must be a PDF (.pdf).";

        $tmp = $file['tmp_name'] ?? '';
        if ($tmp && is_uploaded_file($tmp)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmp);
            if ($mime !== 'application/pdf') $errors[] = "$label must be a valid PDF file.";
        } else {
            $errors[] = "Upload failed for $label.";
        }
        return $errors;
    }

    private static function friendlyUploadError(int $code, string $label): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "$label exceeds allowed size.",
            UPLOAD_ERR_PARTIAL => "$label upload was interrupted.",
            UPLOAD_ERR_NO_FILE => "No $label file selected.",
            UPLOAD_ERR_NO_TMP_DIR => "Server error: missing temp folder.",
            UPLOAD_ERR_CANT_WRITE => "Server error: failed to write $label.",
            UPLOAD_ERR_EXTENSION => "Server blocked $label upload.",
            default => "Unknown upload error for $label.",
        };
    }
}
