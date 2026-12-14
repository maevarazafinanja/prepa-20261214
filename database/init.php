<?php
// Crée la base SQLite et quelques données : php database/init.php
$pdo = new PDO('sqlite:' . __DIR__ . '/app.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP TABLE IF EXISTS etudiant');
$pdo->exec('CREATE TABLE etudiant (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    prenom TEXT NOT NULL,
    email TEXT NOT NULL,
    promo TEXT NOT NULL
)');
$st = $pdo->prepare('INSERT INTO etudiant (nom, prenom, email, promo) VALUES (?,?,?,?)');
foreach ([
    ['Rakoto', 'Andry', 'andry@example.mg', 'Promo 6'],
    ['Rabe', 'Mialy', 'mialy@example.mg', 'Promo 6'],
    ['Randria', 'Tiana', 'tiana@example.mg', 'Promo 5'],
    ['Razafy', 'Hery', 'hery@example.mg', 'Promo 6'],
] as $row) { $st->execute($row); }
echo "Base créée : database/app.sqlite\n";
x