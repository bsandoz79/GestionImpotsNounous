<?php
require_once 'config.php';

echo "Tentative de mise à jour de la base de données...<br>";

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    // Ajouter les colonnes manquantes
    $sql = "
    ALTER TABLE users 
    ADD COLUMN IF NOT EXISTS agreement_number VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS car_power VARCHAR(50) DEFAULT NULL;
    ";
    
    $pdo->exec($sql);
    
    echo "<h2 style='color: green;'>Mise à jour terminée avec succès !</h2>";
    echo "<p>Les colonnes manquantes ont été ajoutées à la table users.</p>";
    echo "<a href='index.php'>Retourner à l'application</a>";

} catch (PDOException $e) {
    echo "<h2 style='color: red;'>Erreur de mise à jour :</h2>";
    echo $e->getMessage();
}
?>
