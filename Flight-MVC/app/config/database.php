<?php

$config = require __DIR__ . '/config.php';

try {
    $pdo = new PDO(
        $config['db_dsn'],
        $config['db_user'],
        $config['db_password']
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    return $pdo;

} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}