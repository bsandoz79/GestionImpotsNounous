<?php
// ===== FONCTIONS POUR LA GESTION DES CONTRATS =====

/**
 * Calcule le salaire net imposable mensuel pour un enfant
 */
function calculateMonthlyTaxableIncome($childId, $month, $year) {
    $db = Database::getInstance()->getConnection();
    
    // Récupérer les informations du contrat
    $stmt = $db->prepare("SELECT * FROM children WHERE id = ?");
    $stmt->execute([$childId]);
    $child = $stmt->fetch();
    
    if (!$child) return 0;
    
    // Récupérer les heures travaillées pour le mois
    $monthDate = sprintf('%04d-%02d-01', $year, $month);
    $stmt = $db->prepare("SELECT * FROM monthly_hours WHERE child_id = ? AND year_month = ?");
    $stmt->execute([$childId, $monthDate]);
    $monthlyData = $stmt->fetch();
    
    if (!$monthlyData) {
        // Estimer basé sur les heures par semaine si pas de données précises
        $weeksInMonth = 4.33; // Moyenne
        $hoursWorked = $child['hours_per_week'] * $weeksInMonth;
        $daysWorked = $hoursWorked / 8; // Estimation
    } else {
        $hoursWorked = $monthlyData['hours_worked'];
        $daysWorked = $monthlyData['days_worked'];
        $kmTraveled = $monthlyData['km_traveled'] ?? 0;
        $mealsProvided = $monthlyData['meals_provided'] ?? 0;
    }
    
    // Calculs selon la réglementation 2025
    $grossSalary = $hoursWorked * $child['hourly_rate'];
    $netSalary = $grossSalary * 0.78; // Approximation charges sociales -22%
    $maintenanceAllowance = $daysWorked * 3.56; // Indemnité d'entretien 2025
    $mealAllowance = ($mealsProvided ?? 0) * 5.00; // 5€ par repas fourni
    $kmAllowance = ($kmTraveled ?? 0) * 0.518; // Barème kilométrique 2025
    
    return round($netSalary + $maintenanceAllowance + $mealAllowance + $kmAllowance, 2);
}

/**
 * Pré-remplit automatiquement les données fiscales pour un enfant
 */
function preFillTaxData($childId, $year = null) {
    global $MONTHS;
    $db = Database::getInstance()->getConnection();
    
    if ($year === null) $year = date('Y');
    
    $smicRate = 11.88 * 3; // SMIC horaire 2025 x 3 = 35.64€
    
    foreach ($MONTHS as $monthIndex => $monthName) {
        $netTaxableIncome = calculateMonthlyTaxableIncome($childId, $monthIndex + 1, $year);
        
        if ($netTaxableIncome > 0) {
            // Insérer ou mettre à jour
            $stmt = $db->prepare("
                INSERT INTO tax_data (child_id, month_name, net_salary, benefits, days_8h, hours_less_8h, smic_rate) 
                VALUES (?, ?, ?, 0, 0, 0, ?)
                ON DUPLICATE KEY UPDATE 
                    net_salary = VALUES(net_salary),
                    smic_rate = VALUES(smic_rate)
            ");
            $stmt->execute([$childId, $monthName, $netTaxableIncome, $smicRate]);
        }
    }
}

/**
 * Termine un contrat et l'archive
 */
function terminateContract($childId, $endDate, $reason = '') {
    $db = Database::getInstance()->getConnection();
    
    try {
        $db->beginTransaction();
        
        // Récupérer les infos actuelles du contrat
        $stmt = $db->prepare("SELECT * FROM children WHERE id = ?");
        $stmt->execute([$childId]);
        $child = $stmt->fetch();
        
        if (!$child) {
            throw new Exception("Enfant non trouvé");
        }
        
        // Archiver dans l'historique
        $stmt = $db->prepare("
            INSERT INTO contract_history 
            (child_id, user_id, start_date, end_date, hourly_rate, hours_per_week, 
             meal_allowance, maintenance_allowance, km_allowance_rate, status, termination_reason)
            VALUES (?, ?, ?, ?, ?, ?, 0, 3.56, 0.518, 'terminated', ?)
        ");
        $stmt->execute([
            $childId,
            $child['user_id'],
            $child['created_at'] ?? date('Y-m-d'), // Date de début estimée
            $endDate,
            $child['hourly_rate'],
            $child['hours_per_week'],
            $reason
        ]);
        
        // Marquer le contrat comme terminé
        $stmt = $db->prepare("
            UPDATE children 
            SET contract_status = 'terminated', 
                contract_end_date = ?, 
                termination_reason = ?
            WHERE id = ?
        ");
        $stmt->execute([$endDate, $reason, $childId]);
        
        $db->commit();
        return true;
        
    } catch (Exception $e) {
        $db->rollback();
        return false;
    }
}

/**
 * Récupère les contrats actifs
 */
function getActiveContracts($userId) {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("
        SELECT * FROM children 
        WHERE user_id = ? AND contract_status = 'active'
        ORDER BY name ASC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * Récupère les anciens contrats (terminés)
 */
function getTerminatedContracts($userId, $limit = 10) {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("
        SELECT *, 
               DATEDIFF(contract_end_date, created_at) as contract_duration_days,
               DATE_FORMAT(contract_end_date, '%d/%m/%Y') as formatted_end_date
        FROM children 
        WHERE user_id = ? AND contract_status = 'terminated'
        ORDER BY contract_end_date DESC
        LIMIT ?
    ");
    $stmt->execute([$userId, $limit]);
    return $stmt->fetchAll();
}

/**
 * Enregistre les heures travaillées pour un mois
 */
function saveMonthlyHours($childId, $userId, $year, $month, $hoursWorked, $daysWorked, $kmTraveled = 0, $mealsProvided = 0) {
    $db = Database::getInstance()->getConnection();
    
    $monthDate = sprintf('%04d-%02d-01', $year, $month);
    
    $stmt = $db->prepare("
        INSERT INTO monthly_hours 
        (child_id, user_id, year_month, hours_worked, days_worked, km_traveled, meals_provided)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            hours_worked = VALUES(hours_worked),
            days_worked = VALUES(days_worked),
            km_traveled = VALUES(km_traveled),
            meals_provided = VALUES(meals_provided),
            updated_at = CURRENT_TIMESTAMP
    ");
    
    return $stmt->execute([$childId, $userId, $monthDate, $hoursWorked, $daysWorked, $kmTraveled, $mealsProvided]);
}

// ===== FONCTIONS UTILITAIRES =====

/**
 * Calcule l'âge d'un contrat en mois
 */
function getContractAge($startDate) {
    $start = new DateTime($startDate);
    $now = new DateTime();
    $interval = $start->diff($now);
    return $interval->y * 12 + $interval->m;
}

/**
 * Formate le montant en euros
 */
function formatEuro($amount) {
    return number_format($amount, 2, ',', ' ') . ' €';
}

/**
 * Calcule le total des revenus annuels pour un enfant
 */
function getAnnualIncome($childId, $year) {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("
        SELECT SUM(net_salary) as total_income,
               SUM(benefits) as total_benefits
        FROM tax_data 
        WHERE child_id = ?
    ");
    $stmt->execute([$childId]);
    $result = $stmt->fetch();
    
    return [
        'income' => $result['total_income'] ?? 0,
        'benefits' => $result['total_benefits'] ?? 0,
        'total' => ($result['total_income'] ?? 0) + ($result['total_benefits'] ?? 0)
    ];
}
?>