<?php
// Déclarez les routes de votre application ici.

Flight::route('GET /', function () {
    Flight::render('accueil.php');
});
