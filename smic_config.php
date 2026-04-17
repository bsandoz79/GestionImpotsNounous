<?php
/**
 * Configuration et gestion du SMIC
 * Fichier: smic_config.php
 */

/**
 * Taux SMIC horaire par année
 */
function getSMICRates() {
    return [
        2024 => 11.65,
        2025 => 11.88,
        2026 => 12.10, // Estimation - à ajuster avec les vrais taux
        2027 => 12.35, // Estimation - à ajuster avec les vrais taux
        2028 => 12.60, // Estimation - à ajuster avec les vrais taux
        // Ajouter les années futures au fur et à mesure
    ];
}

/**
 * Retourne le SMIC horaire selon l'année
 */
function getSMICByYear($year = null) {
    $smicRates = getSMICRates();
    
    if ($year === null) {
        $year = date('Y');
    }
    
    // Si l'année n'est pas définie, prendre la plus récente
    if (!isset($smicRates[$year])) {
        $year = max(array_keys($smicRates));
    }
    
    return $smicRates[$year];
}

/**
 * Retourne le SMIC × 3 selon l'année (pour les calculs fiscaux)
 */
function getSMICx3ByYear($year = null) {
    return getSMICByYear($year) * 3;
}

/**
 * Met à jour automatiquement les taux SMIC dans tax_data selon l'année
 */
function updateSMICRatesForChild($childId, $year = null) {
    if ($year === null) {
        $year = date('Y');
    }
    
    $db = Database::getInstance()->getConnection();
    $smicRate = getSMICx3ByYear($year);
    
    try {
        // Mettre à jour tous les mois pour cet enfant
        $stmt = $db->prepare("UPDATE tax_data SET smic_rate = ? WHERE child_id = ?");
        $stmt->execute([$smicRate, $childId]);
        
        return true;
    } catch (Exception $e) {
        error_log("Erreur mise à jour SMIC: " . $e->getMessage());
        return false;
    }
}

/**
 * Met à jour le SMIC pour un enfant et une année spécifique
 */
function updateSMICForChildAndYear($childId, $year, $customRate = null) {
    $db = Database::getInstance()->getConnection();
    
    // Utiliser le taux personnalisé ou le taux officiel
    $smicRate = $customRate ?: getSMICx3ByYear($year);
    
    try {
        $db->beginTransaction();
        
        // Mettre à jour tous les mois pour cet enfant
        $stmt = $db->prepare("UPDATE tax_data SET smic_rate = ? WHERE child_id = ?");
        $stmt->execute([$smicRate, $childId]);
        
        $db->commit();
        return true;
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Erreur mise à jour SMIC personnalisé: " . $e->getMessage());
        return false;
    }
}

/**
 * Initialise les données fiscales avec le bon SMIC selon l'année
 */
function initializeTaxDataWithSMIC($childId, $startMonth = null) {
    global $MONTHS;
    $db = Database::getInstance()->getConnection();
    
    $currentYear = date('Y');
    $smicRate = getSMICx3ByYear($currentYear);
    
    try {
        $stmt = $db->prepare("
            INSERT INTO tax_data (child_id, month_name, smic_rate, net_salary, benefits, days_8h, hours_less_8h) 
            VALUES (?, ?, ?, 0, 0, 0, 0)
            ON DUPLICATE KEY UPDATE smic_rate = VALUES(smic_rate)
        ");
        
        foreach ($MONTHS as $month) {
            $stmt->execute([$childId, $month, $smicRate]);
        }
        
        return true;
        
    } catch (Exception $e) {
        error_log("Erreur initialisation tax_data: " . $e->getMessage());
        return false;
    }
}

/**
 * Obtient les années disponibles pour les taux SMIC
 */
function getAvailableSMICYears() {
    return array_keys(getSMICRates());
}

/**
 * Vérifie si une mise à jour du SMIC est nécessaire (changement d'année)
 */
function checkSMICUpdateNeeded() {
    $currentYear = date('Y');
    $lastCheck = $_SESSION['last_smic_check'] ?? null;
    
    if ($lastCheck !== $currentYear) {
        $_SESSION['last_smic_check'] = $currentYear;
        return true;
    }
    
    return false;
}

/**
 * Formate l'affichage du SMIC
 */
function formatSMICDisplay($year) {
    $smicHoraire = getSMICByYear($year);
    $smicx3 = getSMICx3ByYear($year);
    
    return [
        'hourly' => number_format($smicHoraire, 2, ',', ' ') . ' €/h',
        'x3' => number_format($smicx3, 2, ',', ' ') . ' €',
        'year' => $year
    ];
}

/**
 * Génère les options HTML pour le select des années
 */
function generateYearOptions($selectedYear = null) {
    $years = getAvailableSMICYears();
    $currentYear = $selectedYear ?: date('Y');
    $options = '';
    
    foreach ($years as $year) {
        $selected = ($year == $currentYear) ? 'selected' : '';
        $smicDisplay = formatSMICDisplay($year);
        $options .= "<option value=\"$year\" $selected>$year - {$smicDisplay['hourly']}</option>\n";
    }
    
    return $options;
}

/**
 * Traite la mise à jour du SMIC depuis le formulaire
 */
function processSMICUpdate($childId, $postData) {
    $year = (int)($postData['year'] ?? date('Y'));
    $newSmicRate = (float)($postData['smic_rate'] ?? 0);
    
    if ($newSmicRate <= 0) {
        return ['success' => false, 'message' => 'Veuillez saisir un taux SMIC valide'];
    }
    
    if (updateSMICForChildAndYear($childId, $year, $newSmicRate)) {
        $smicHourly = number_format($newSmicRate / 3, 2, ',', ' ');
        return [
            'success' => true, 
            'message' => "SMIC mis à jour pour l'année $year : {$smicHourly} €/h (soit " . number_format($newSmicRate, 2, ',', ' ') . " € × 3)"
        ];
    } else {
        return ['success' => false, 'message' => 'Erreur lors de la mise à jour du SMIC'];
    }
}
?>