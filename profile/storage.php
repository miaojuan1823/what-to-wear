<?php
/**
 * Profile pictures are stored OUTSIDE the public web directory.
 * For a typical XAMPP installation: C:\xampp\wtw_private_data\profile_photos
 */
function profilePhotoDirectory(): string
{
    $root = isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])
        ? realpath($_SERVER['DOCUMENT_ROOT'])
        : false;

    if ($root === false) {
        $root = dirname(__DIR__, 2);
    }

    return dirname($root)
        . DIRECTORY_SEPARATOR . 'wtw_private_data'
        . DIRECTORY_SEPARATOR . 'profile_photos';
}

function validProfilePhotoFilename($filename): bool
{
    return is_string($filename)
        && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/D', $filename) === 1;
}
