<?php

/** Préflight LWS en lecture seule : php bin/deploy/verifier-stockage.php */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$racine = realpath(dirname(__DIR__, 2));
if ($racine === false) {
    fwrite(STDERR, "STORAGE_ROOT_INVALID\n");
    exit(1);
}
$attendu = $racine.'/storage/app/public';
$lien = $racine.'/public/storage';

// Ne jamais valider un stockage qui sort du répertoire physique du tenant.
if (!is_dir($attendu) || realpath($attendu) !== $attendu || !is_readable($attendu)) {
    fwrite(STDERR, "STORAGE_TARGET_INVALID\n");
    exit(1);
}
if (!is_link($lien)) {
    fwrite(STDERR, "STORAGE_LINK_MISSING_OR_NOT_SYMLINK\n");
    exit(1);
}
$destination = realpath($lien);
if ($destination === false || !is_dir($lien)) {
    fwrite(STDERR, "STORAGE_LINK_BROKEN\n");
    exit(1);
}
if ($destination !== $attendu) {
    fwrite(STDERR, "STORAGE_LINK_WRONG_TARGET\n");
    exit(1);
}
if (readlink($lien) !== '../storage/app/public') {
    // Un ancien lien absolu valide n'est pas un incident ; il est fragile au déplacement.
    fwrite(STDOUT, "STORAGE_LINK_NON_CANONICAL\n");
}
fwrite(STDOUT, "STORAGE_OK\n");
