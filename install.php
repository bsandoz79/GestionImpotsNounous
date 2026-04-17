<?php
require_once 'config.php';

echo "Tentative de connexion au serveur MySQL sur 127.0.0.1:3307...<br>";

try {
    // Connexion sans spécifier de base de données pour la créer
    $pdo = new PDO("mysql:host=127.0.0.1;port=3307;charset=utf8mb4", "root", "", [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    echo "Connexion au serveur réussie !<br>";
    
    // Lire le fichier setup.md
    $sql = file_get_contents('setup.md');
    
    // Extraire uniquement les requêtes SQL (enlever le texte Markdown)
    preg_match_all('/```sql(.*?)```/is', $sql, $matches);
    
    if (!empty($matches[1])) {
        foreach ($matches[1] as $queries) {
            $pdo->exec($queries);
        }
        echo "<h2 style='color: green;'>Installation terminée avec succès !</h2>";
        echo "<p>La base de données et toutes les tables ont été créées sur le port 3307.</p>";
        echo "<a href='index.php'>Retourner à l'application</a>";
    } else {
        echo "<p style='color: red;'>Erreur : Impossible de lire les requêtes SQL depuis setup.md.</p>";
    }

} catch (PDOException $e) {
    echo "<h2 style='color: red;'>Erreur d'installation :</h2>";
    echo $e->getMessage();
}
?>
