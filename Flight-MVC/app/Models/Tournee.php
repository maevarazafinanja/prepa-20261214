<?php

namespace App\Models;

use PDO;

class Tournee
{
    public static function enregistrer($debut, $fin, $recette, $carburant, $id_moto, $id_livreur, $id_depot, $id_zone)
    {
        $pdo = require __DIR__ . '/../config/database.php';

        if (strtotime($fin) <= strtotime($debut)) {
            throw new \Exception("La date de fin doit être postérieure à la date de début.");
        }

        if ($recette < 0 || $carburant < 0) {
            throw new \Exception("Les montants ne peuvent pas être négatifs.");
        }

        $sql = "INSERT INTO tournee 
                (debut, fin, recette, carburant, id_moto, id_livreur, id_depot, id_zone)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $pdo->prepare($sql);

        return $stmt->execute([
            $debut,
            $fin,
            $recette,
            $carburant,
            $id_moto,
            $id_livreur,
            $id_depot,
            $id_zone
        ]);
    }
}