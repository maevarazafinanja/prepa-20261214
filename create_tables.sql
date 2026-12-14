CREATE DATABASE moto;
USE moto;

CREATE TABLE moto (
    id_moto INT AUTO_INCREMENT PRIMARY KEY,
    immatriculation VARCHAR(20) UNIQUE
);

CREATE TABLE livreur (
    id_livreur INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL
);

CREATE TABLE depot (
    id_depot INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    adresse VARCHAR(255)
);

CREATE TABLE zone (
    id_zone INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL
);

CREATE TABLE distance_depot_zone (
    id_depot INT NOT NULL,
    id_zone INT NOT NULL,
    distance_km DECIMAL(8,2) NOT NULL,

    PRIMARY KEY (id_depot, id_zone),

    FOREIGN KEY (id_depot) REFERENCES depot(id_depot),
    FOREIGN KEY (id_zone) REFERENCES zone(id_zone)
);


CREATE TABLE tournee (
    id_tournee INT AUTO_INCREMENT PRIMARY KEY,
    debut DATETIME NOT NULL,
    fin DATETIME,
    recette DECIMAL(10,2),
    carburant DECIMAL(10,2),

    id_moto INT NOT NULL,
    id_livreur INT NOT NULL,
    id_depot INT NOT NULL,
    id_zone INT NOT NULL,

    FOREIGN KEY (id_moto) REFERENCES moto(id_moto),
    FOREIGN KEY (id_livreur) REFERENCES livreur(id_livreur),
    FOREIGN KEY (id_depot) REFERENCES depot(id_depot),
    FOREIGN KEY (id_zone) REFERENCES zone(id_zone)
);