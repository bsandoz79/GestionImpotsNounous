<?php
require_once 'config.php';
requireLogin();

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();
$error = '';
$success = '';

// Récupérer l'ID de l'enfant
$childId = (int)($_GET['id'] ?? 0);

// Vérifier que l'enfant appartient à l'utilisateur
$stmt = $db->prepare("SELECT * FROM children WHERE id = ? AND user_id = ?");
$stmt->execute([$childId, $user['id']]);
$child = $stmt->fetch();

if (!$child) {
    header('Location: dashboard.php?error=enfant_non_trouve');
    exit;
}

// Gestion de l'âge en mois pour l'affichage
$ageInMonths = $child['age_in_months'] ?? ($child['age'] * 12);
$currentYears = floor($ageInMonths / 12);
$currentMonths = $ageInMonths % 12;

global $MONTHS;

// Traitement du formulaire de modification
if ($_POST['action'] ?? '' === 'update_child') {
    $name = sanitizeInput($_POST['name'] ?? '');
    
    // Gestion de l'âge en mois
    $ageYears = (int)($_POST['age_years'] ?? 0);
    $ageMonths = (int)($_POST['age_months'] ?? 0);
    $totalMonths = $ageYears * 12 + $ageMonths;
    
    $hourlyRate = (float)($_POST['hourly_rate'] ?? 0);
    $hoursPerWeek = (int)($_POST['hours_per_week'] ?? 0);
    $weeksPerYear = (int)($_POST['weeks_per_year'] ?? 0);
    $daysPerWeek = (int)($_POST['days_per_week'] ?? 0);
    $startMonth = (int)($_POST['start_month'] ?? 0);
    $travelExpenses = (float)($_POST['travel_expenses'] ?? 0);
    $contractStatus = sanitizeInput($_POST['contract_status'] ?? 'active');
    
    // Validation
    if ($totalMonths <= 0 || $totalMonths > 216) { // 0 à 18 ans (216 mois)
        $error = "L'âge doit être entre 1 mois et 18 ans";
    } else if ($ageMonths > 11) {
        $error = "Les mois ne peuvent pas dépasser 11";
    } else if (!$name || !$hourlyRate || !$hoursPerWeek || !$weeksPerYear || !$daysPerWeek || !$startMonth) {
        $error = "Veuillez remplir tous les champs obligatoires";
    } else {
        // Recalculer les totaux
        $totalHoursPerYear = $hoursPerWeek * $weeksPerYear;
        $grossAnnualSalary = $totalHoursPerYear * $hourlyRate;
        $netAnnualSalary = $totalHoursPerYear * ($hourlyRate * NET_COEFFICIENT);
        $displayAge = $totalMonths < 12 ? 0 : floor($totalMonths / 12); // Pour compatibilité
        
        try {
            $db->beginTransaction();
            
            // Mettre à jour l'enfant
            $stmt = $db->prepare("
                UPDATE children SET
                    name = ?, age = ?, age_in_months = ?, hourly_rate = ?, hours_per_week = ?, 
                    weeks_per_year = ?, days_per_week = ?, start_month = ?, travel_expenses = ?,
                    gross_annual_salary = ?, net_annual_salary = ?, contract_status = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND user_id = ?
            ");
            
            $stmt->execute([
                $name, $displayAge, $totalMonths, $hourlyRate, $hoursPerWeek,
                $weeksPerYear, $daysPerWeek, $startMonth, $travelExpenses,
                $grossAnnualSalary, $netAnnualSalary, $contractStatus,
                $childId, $user['id']
            ]);
            
            $db->commit();
            $success = "Informations mises à jour avec succès !";
            
            // Recharger les données mises à jour
            $stmt = $db->prepare("SELECT * FROM children WHERE id = ? AND user_id = ?");
            $stmt->execute([$childId, $user['id']]);
            $child = $stmt->fetch();
            
            // Recalculer l'âge après mise à jour
            $ageInMonths = $child['age_in_months'] ?? ($child['age'] * 12);
            $currentYears = floor($ageInMonths / 12);
            $currentMonths = $ageInMonths % 12;
            
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Erreur modification enfant: " . $e->getMessage());
            $error = "Erreur lors de la mise à jour";
        }
    }
}

// Traitement de la suppression
if ($_POST['action'] ?? '' === 'delete_child') {
    $confirmDelete = $_POST['confirm_delete'] ?? '';
    
    if ($confirmDelete === 'SUPPRIMER') {
        try {
            $db->beginTransaction();
            
            // Supprimer les données fiscales associées
            $stmt = $db->prepare("DELETE FROM tax_data WHERE child_id = ?");
            $stmt->execute([$childId]);
            
            // Supprimer les heures mensuelles si elles existent
            $stmt = $db->prepare("DELETE FROM monthly_hours WHERE child_id = ?");
            $stmt->execute([$childId]);
            
            // Supprimer l'enfant
            $stmt = $db->prepare("DELETE FROM children WHERE id = ? AND user_id = ?");
            $stmt->execute([$childId, $user['id']]);
            
            $db->commit();
            header('Location: dashboard.php?success=enfant_supprime');
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Erreur suppression enfant: " . $e->getMessage());
            $error = "Erreur lors de la suppression";
        }
    } else {
        $error = "Veuillez taper \"SUPPRIMER\" pour confirmer la suppression";
    }
}

// Calculer quelques statistiques
$contractAge = 0;
if ($child['created_at']) {
    $startDate = new DateTime($child['created_at']);
    $now = new DateTime();
    $interval = $startDate->diff($now);
    $contractAge = $interval->y * 12 + $interval->m;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier <?= htmlspecialchars($child['name']) ?> - Gestion Assistante Maternelle</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: #1a202c;
            line-height: 1.6;
            min-height: 100vh;
        }

        .header {
            background: white;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 24px;
            font-weight: 700;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .header-actions {
            display: flex;
            gap: 15px;
        }

        .back-btn {
            background: transparent;
            color: #667eea;
            border: 2px solid #667eea;
            padding: 10px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn:hover {
            background: #667eea;
            color: white;
            transform: translateY(-2px);
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 40px 20px;
        }

        .page-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .page-title {
            font-size: 36px;
            font-weight: 700;
            margin-bottom: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .page-subtitle {
            font-size: 18px;
            color: #64748b;
        }

        .child-info-banner {
            background: linear-gradient(135deg, #e0f2fe 0%, #b3e5fc 100%);
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            border-left: 5px solid #0ea5e9;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            text-align: center;
        }

        .info-item {
            background: rgba(255, 255, 255, 0.7);
            border-radius: 12px;
            padding: 15px;
        }

        .info-value {
            font-size: 24px;
            font-weight: 700;
            color: #0c4a6e;
        }

        .info-label {
            font-size: 14px;
            color: #0369a1;
            margin-top: 5px;
        }

        .form-container {
            background: white;
            border-radius: 24px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .form-section {
            margin-bottom: 40px;
        }

        .section-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 20px;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 10px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-label {
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-input,
        .form-select {
            padding: 16px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #fafafa;
        }

        .form-input:focus,
        .form-select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }

        .btn {
            padding: 18px 36px;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 10px 10px 10px 0;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: white;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.2);
        }

        .alert {
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 30px;
            font-weight: 500;
        }

        .alert.error {
            background: #fef2f2;
            color: #dc2626;
            border: 2px solid #fecaca;
        }

        .alert.success {
            background: #ecfdf5;
            color: #047857;
            border: 2px solid #a7f3d0;
        }

        .calculation-preview {
            background: #f8fafc;
            border-radius: 16px;
            padding: 25px;
            margin-top: 20px;
            border: 2px dashed #cbd5e1;
        }

        .calculation-title {
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .calculation-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            padding: 5px 0;
        }

        .calculation-total {
            border-top: 2px solid #e2e8f0;
            padding-top: 15px;
            margin-top: 15px;
            font-weight: 700;
            font-size: 18px;
            color: #10b981;
        }

        .danger-zone {
            background: #fef2f2;
            border: 2px solid #fecaca;
            border-radius: 16px;
            padding: 30px;
            margin-top: 40px;
        }

        .danger-title {
            color: #dc2626;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .danger-text {
            color: #991b1b;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .confirm-input {
            background: white;
            border: 2px solid #dc2626;
            color: #dc2626;
            font-weight: 600;
            margin-bottom: 15px;
            text-align: center;
        }

        .confirm-input::placeholder {
            color: #fca5a5;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: #dcfce7;
            color: #166534;
        }

        .status-terminated {
            background: #fee2e2;
            color: #991b1b;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
            }
            
            .container {
                padding: 20px 15px;
            }
            
            .form-container {
                padding: 25px 20px;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .page-title {
                font-size: 28px;
            }

            .btn {
                width: 100%;
                justify-content: center;
                margin: 10px 0;
            }
        }
    </style>
</head>
<body>
    <!-- En-tête -->
    <header class="header">
        <div class="header-content">
            <div class="logo">🏠 Assistante Maternelle</div>
            <div class="header-actions">
                <a href="dashboard.php" class="back-btn">
                    ← Retour au tableau de bord
                </a>
                <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="back-btn" style="border-color: #10b981; color: #10b981;">
                    📊 Tableau fiscal
                </a>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- En-tête de page -->
        <div class="page-header">
            <h1 class="page-title">✏️ Modifier <?= htmlspecialchars($child['name']) ?></h1>
            <p class="page-subtitle">Modifiez les informations du contrat d'accueil</p>
        </div>

        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <!-- Informations actuelles -->
        <div class="child-info-banner">
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-value">
                        <?php if ($ageInMonths < 12): ?>
                            <?= $ageInMonths ?> mois
                        <?php else: ?>
                            <?= $currentYears ?> ans
                            <?php if ($currentMonths > 0): ?>
                                <?= $currentMonths ?> mois
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="info-label">Âge actuel</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= formatCurrency($child['net_annual_salary']) ?></div>
                    <div class="info-label">Revenus nets annuels</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= $contractAge ?> mois</div>
                    <div class="info-label">Âge du contrat</div>
                </div>
                <div class="info-item">
                    <div class="info-value">
                        <span class="status-badge status-<?= $child['contract_status'] ?>">
                            <?= $child['contract_status'] === 'active' ? 'Actif' : 'Terminé' ?>
                        </span>
                    </div>
                    <div class="info-label">Statut du contrat</div>
                </div>
            </div>
        </div>

        <!-- Formulaire de modification -->
        <div class="form-container">
            <form method="POST" action="" id="editForm">
                <input type="hidden" name="action" value="update_child">
                
                <!-- Informations de base -->
                <div class="form-section">
                    <div class="section-title">👶 Informations de base</div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Nom de l'enfant *</label>
                            <input type="text" name="name" class="form-input" 
                                   value="<?= htmlspecialchars($child['name']) ?>" 
                                   placeholder="Prénom Nom" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">🎂 Âge de l'enfant *</label>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <div style="flex: 1;">
                                    <input type="number" name="age_years" class="form-input" 
                                        value="<?= $currentYears ?>" min="0" max="18" style="text-align: center;"
                                        oninput="updateAgeCalculation()">
                                    <small style="color: #64748b; font-size: 11px; margin-top: 3px; display: block; text-align: center;">Années</small>
                                </div>
                                <div style="font-size: 16px; color: #64748b; font-weight: 600;">+</div>
                                <div style="flex: 1;">
                                    <input type="number" name="age_months" class="form-input" 
                                        value="<?= $currentMonths ?>" min="0" max="11" style="text-align: center;"
                                        oninput="updateAgeCalculation()">
                                    <small style="color: #64748b; font-size: 11px; margin-top: 3px; display: block; text-align: center;">Mois</small>
                                </div>
                                <div style="font-size: 16px; color: #64748b; font-weight: 600;">=</div>
                                <div style="flex: 0.8;">
                                    <input type="number" name="total_months" class="form-input" 
                                        value="<?= $ageInMonths ?>" readonly 
                                        style="background: #f1f5f9; text-align: center; font-weight: 600; font-size: 14px;">
                                    <small style="color: #64748b; font-size: 10px; margin-top: 3px; display: block; text-align: center;">Total</small>
                                </div>
                            </div>
                            
                            <!-- Version exemple plus compacte -->
                            <div style="margin-top: 8px; padding: 8px; background: #f0f9ff; border-radius: 6px; border-left: 3px solid #0ea5e9;">
                                <small style="color: #0c4a6e; font-size: 12px;">
                                    💡 <strong>Ex:</strong> 2 ans + 6 mois = 30 mois
                                </small>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Statut du contrat *</label>
                            <select name="contract_status" class="form-select" required>
                                <option value="active" <?= $child['contract_status'] === 'active' ? 'selected' : '' ?>>
                                    Actif
                                </option>
                                <option value="terminated" <?= $child['contract_status'] === 'terminated' ? 'selected' : '' ?>>
                                    Terminé
                                </option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Conditions de travail -->
                <div class="form-section">
                    <div class="section-title">💼 Conditions de travail</div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Tarif horaire brut (€) *</label>
                            <input type="number" name="hourly_rate" class="form-input" 
                                   value="<?= $child['hourly_rate'] ?>" 
                                   placeholder="4.50" step="0.01" min="0" required
                                   oninput="updateCalculations()">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Heures par semaine *</label>
                            <input type="number" name="hours_per_week" class="form-input" 
                                   value="<?= $child['hours_per_week'] ?>" 
                                   placeholder="40" min="1" required
                                   oninput="updateCalculations()">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Semaines par an *</label>
                            <input type="number" name="weeks_per_year" class="form-input" 
                                   value="<?= $child['weeks_per_year'] ?>" 
                                   placeholder="47" min="1" max="52" required
                                   oninput="updateCalculations()">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Jours par semaine *</label>
                            <input type="number" name="days_per_week" class="form-input" 
                                   value="<?= $child['days_per_week'] ?>" 
                                   placeholder="5" min="1" max="7" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Mois de début du contrat *</label>
                            <select name="start_month" class="form-select" required>
                                <option value="">Sélectionner un mois...</option>
                                <option value="1" <?= $child['start_month'] == 1 ? 'selected' : '' ?>>Janvier</option>
                                <option value="2" <?= $child['start_month'] == 2 ? 'selected' : '' ?>>Février</option>
                                <option value="3" <?= $child['start_month'] == 3 ? 'selected' : '' ?>>Mars</option>
                                <option value="4" <?= $child['start_month'] == 4 ? 'selected' : '' ?>>Avril</option>
                                <option value="5" <?= $child['start_month'] == 5 ? 'selected' : '' ?>>Mai</option>
                                <option value="6" <?= $child['start_month'] == 6 ? 'selected' : '' ?>>Juin</option>
                                <option value="7" <?= $child['start_month'] == 7 ? 'selected' : '' ?>>Juillet</option>
                                <option value="8" <?= $child['start_month'] == 8 ? 'selected' : '' ?>>Août</option>
                                <option value="9" <?= $child['start_month'] == 9 ? 'selected' : '' ?>>Septembre</option>
                                <option value="10" <?= $child['start_month'] == 10 ? 'selected' : '' ?>>Octobre</option>
                                <option value="11" <?= $child['start_month'] == 11 ? 'selected' : '' ?>>Novembre</option>
                                <option value="12" <?= $child['start_month'] == 12 ? 'selected' : '' ?>>Décembre</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Frais kilométriques (€/mois)</label>
                            <input type="number" name="travel_expenses" class="form-input" 
                                   value="<?= $child['travel_expenses'] ?>" 
                                   placeholder="50.00" step="0.01" min="0"
                                   oninput="updateCalculations()">
                        </div>
                    </div>
                </div>
                
                <!-- Aperçu des calculs -->
                <div class="calculation-preview" id="calculationPreview">
                    <div class="calculation-title">🧮 Aperçu des nouveaux calculs</div>
                    <div class="calculation-row">
                        <span>Total heures par an:</span>
                        <span id="totalHours"><?= $child['hours_per_week'] * $child['weeks_per_year'] ?>h</span>
                    </div>
                    <div class="calculation-row">
                        <span>Salaire brut annuel:</span>
                        <span id="grossSalary"><?= formatCurrency($child['gross_annual_salary']) ?></span>
                    </div>
                    <div class="calculation-row">
                        <span>Salaire net annuel (approx.):</span>
                        <span id="netSalary"><?= formatCurrency($child['net_annual_salary']) ?></span>
                    </div>
                    <div class="calculation-row">
                        <span>Frais kilométriques annuels:</span>
                        <span id="annualTravel"><?= formatCurrency($child['travel_expenses'] * 12) ?></span>
                    </div>
                    <div class="calculation-total calculation-row">
                        <span>Total revenus annuels:</span>
                        <span id="totalRevenue"><?= formatCurrency($child['net_annual_salary'] + ($child['travel_expenses'] * 12)) ?></span>
                    </div>
                </div>
                
                <div style="text-align: center; margin-top: 30px;">
                    <button type="submit" class="btn btn-primary">
                        💾 Sauvegarder les modifications
                    </button>
                    <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="btn btn-success">
                        📊 Voir le tableau fiscal
                    </a>
                </div>
            </form>
        </div>

        <!-- Zone de danger -->
        <div class="danger-zone">
            <div class="danger-title">⚠️ Zone de danger</div>
            <div class="danger-text">
                <strong>Attention :</strong> La suppression de cet enfant effacera définitivement toutes les données associées 
                (contrat, données fiscales, historique). Cette action est irréversible.
            </div>
            
            <form method="POST" action="" onsubmit="return confirmDelete()">
                <input type="hidden" name="action" value="delete_child">
                
                <div class="form-group">
                    <label class="form-label">Pour confirmer la suppression, tapez "SUPPRIMER" :</label>
                    <input type="text" name="confirm_delete" class="form-input confirm-input" 
                           placeholder="SUPPRIMER" autocomplete="off">
                </div>
                
                <button type="submit" class="btn btn-danger">
                    🗑️ Supprimer définitivement cet enfant
                </button>
            </form>
        </div>
    </div>

    <script>
        function formatCurrency(amount) {
            return new Intl.NumberFormat('fr-FR', {
                style: 'currency',
                currency: 'EUR'
            }).format(amount);
        }
        function updateAgeCalculation() {
            document.querySelector('[name="total_months"]').value = totalMonths;
        }
        function updateCalculations() {
            const hourlyRate = parseFloat(document.querySelector('[name="hourly_rate"]').value) || 0;
            const hoursPerWeek = parseInt(document.querySelector('[name="hours_per_week"]').value) || 0;
            const weeksPerYear = parseInt(document.querySelector('[name="weeks_per_year"]').value) || 0;
            const travelExpenses = parseFloat(document.querySelector('[name="travel_expenses"]').value) || 0;
            
            if (hourlyRate > 0 && hoursPerWeek > 0 && weeksPerYear > 0) {
                const totalHours = hoursPerWeek * weeksPerYear;
                const grossSalary = totalHours * hourlyRate;
                const netSalary = grossSalary * <?= NET_COEFFICIENT ?>;
                const annualTravel = travelExpenses * 12;
                const totalRevenue = netSalary + annualTravel;
                
                document.getElementById('totalHours').textContent = totalHours + 'h';
                document.getElementById('grossSalary').textContent = formatCurrency(grossSalary);
                document.getElementById('netSalary').textContent = formatCurrency(netSalary);
                document.getElementById('annualTravel').textContent = formatCurrency(annualTravel);
                document.getElementById('totalRevenue').textContent = formatCurrency(totalRevenue);
            }
        }

        function confirmDelete() {
            const confirmText = document.querySelector('[name="confirm_delete"]').value;
            if (confirmText !== 'SUPPRIMER') {
                alert('Vous devez taper exactement "SUPPRIMER" pour confirmer la suppression.');
                return false;
            }
            
            return confirm('Êtes-vous absolument certain de vouloir supprimer cet enfant et toutes ses données ? Cette action est irréversible.');
        }

        // Avertissement si l'utilisateur quitte sans sauvegarder
        let formChanged = false;
        
        document.getElementById('editForm').addEventListener('input', function() {
            formChanged = true;
        });

        window.addEventListener('beforeunload', function(e) {
            if (formChanged) {
                e.preventDefault();
                e.returnValue = 'Vous avez des modifications non sauvegardées. Êtes-vous sûr de vouloir quitter ?';
            }
        });

        document.getElementById('editForm').addEventListener('submit', function() {
            formChanged = false;
        });
        document.addEventListener('DOMContentLoaded', function() {
            updateAgeCalculation();
        });
    </script>
</body>
</html>