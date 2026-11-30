<?php

/**
 * Runs before Laravel on every API request.
 */
$basePath = dirname(__DIR__);

if (! ob_get_level()) {
    ob_start();
}

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');

$uploadDirectory = $basePath.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'products';
if (! is_dir($uploadDirectory)) {
    @mkdir($uploadDirectory, 0777, true);
}

$tmpDirectory = $basePath.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'tmp';
if (! is_dir($tmpDirectory)) {
    @mkdir($tmpDirectory, 0777, true);
}

@ini_set('upload_tmp_dir', $tmpDirectory);
