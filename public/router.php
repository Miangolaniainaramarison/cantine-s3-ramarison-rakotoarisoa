<?php

declare(strict_types=1);

// Routeur du serveur PHP intégré : les routes Flight ne correspondent pas à des fichiers physiques.
$chemin = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$fichier = __DIR__ . ($chemin === false ? '/' : $chemin);

if (is_file($fichier)) {
    return false;
}

require __DIR__ . '/index.php';
