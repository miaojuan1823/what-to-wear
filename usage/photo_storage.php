<?php
/**
 * Wear photos are private user images. Keep them OUTSIDE Apache's document root.
 * In a standard XAMPP installation this resolves to C:\xampp\wtw_private_data\wear_photos.
 */
function wearPhotoDirectory(): string
{
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])
        ? realpath($_SERVER['DOCUMENT_ROOT'])
        : false;

    if ($docRoot === false) {
        // For a standard .../htdocs/CAPSTONEPROJECT/usage layout.
        $docRoot = dirname(__DIR__, 2);
    }

    return dirname($docRoot) . DIRECTORY_SEPARATOR . 'wtw_private_data'
        . DIRECTORY_SEPARATOR . 'wear_photos';
}
