<?php
require_once 'config.php';
requireLogin();

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();

$childId = (int)($_GET['id'] ?? 0);

// Vérifier que l'enfant appartient à l'utilisateur
$stmt = $db->prepare("SELECT * FROM children WHERE id = ? AND user_id = ?");
$stmt->execute([$childId, $user['id']]);
$child = $stmt->fetch();

if (!$child) {
    header('Location: dashboard.php?error=child_not_found');
    exit;
}

// Supprimer l'enfant (les données fiscales et déclarations seront supprimées automatiquement par CASCADE)
try {
    $stmt = $db->prepare("DELETE FROM children WHERE id = ? AND user_id = ?");
    $stmt->execute([$childId, $user['id']]);
    
    header('Location: dashboard.php?success=child_deleted');
    exit;
    
} catch (Exception $e) {
    header('Location: dashboard.php?error=delete_failed');
    exit;
}
?>