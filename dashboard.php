<?php
require_once 'config.php';
require_once 'contract_functions.php';
requireLogin();

$user = getCurrentUser();
if (!$user) {
    // Rediriger si l'utilisateur n'existe pas
    header('Location: index.php?error=user_not_found');
    exit;
}

$db = Database::getInstance()->getConnection();
$success = '';
$error = '';

// Fonction pour calculer le salaire net non imposable
function calculateNetNonTaxableIncome($childId) {
    $db = Database::getInstance()->getConnection();
    
    // Récupérer les données fiscales de l'enfant
    $stmt = $db->prepare("
        SELECT SUM(days_8h * smic_rate) as total_days_deduction,
               SUM((hours_less_8h * smic_rate) / 8) as total_hours_deduction
        FROM tax_data 
        WHERE child_id = ?
    ");
    $stmt->execute([$childId]);
    $deductions = $stmt->fetch();
    
    $totalDeductions = ($deductions['total_days_deduction'] ?? 0) + ($deductions['total_hours_deduction'] ?? 0);
    
    return max(0, $totalDeductions); // Le montant non imposable (abattements)
}

// Traitement de la mise à jour du profil
if ($_POST['action'] ?? '' === 'update_profile') {
    $agreementNumber = sanitizeInput($_POST['agreement_number'] ?? '');
    $carPower = (int)($_POST['car_power'] ?? 0);
    
    try {
        $stmt = $db->prepare("UPDATE users SET agreement_number = ?, car_power = ? WHERE id = ?");
        if ($stmt->execute([$agreementNumber, $carPower, $user['id']])) {
            $success = 'Profil mis à jour avec succès !';
            $user = getCurrentUser(); // Recharger les données
        } else {
            $error = 'Erreur lors de la mise à jour du profil';
        }
    } catch (Exception $e) {
        error_log("Erreur update_profile: " . $e->getMessage());
        $error = 'Erreur lors de la mise à jour du profil';
    }
}

// Récupérer les enfants de l'utilisateur
try {
    $stmt = $db->prepare("SELECT * FROM children WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user['id']]);
    $children = $stmt->fetchAll();
    
    // Si pas d'enfants, initialiser un tableau vide
    if (!$children) {
        $children = [];
    }
} catch (Exception $e) {
    error_log("Erreur récupération enfants: " . $e->getMessage());
    $children = [];
}

// Calculer le résumé fiscal total
$totalTaxable = 0;
$totalHours = 0;
foreach ($children as $child) {
    $totalTaxable += calculateTaxableAmount($child['id']);
    $totalHours += ($child['hours_per_week'] ?? 0) * ($child['weeks_per_year'] ?? 0);
}
// Calculer le récapitulatif financier total
$totalBrutAnnuel = 0;
$totalNetAnnuel = 0;
$totalTaxableAmount = 0;
$totalHoursPerYear = 0;
$nombreEnfants = count($children);

foreach ($children as $child) {
    $totalBrutAnnuel += $child['gross_annual_salary'];
    $totalNetAnnuel += $child['net_annual_salary'];
    $totalTaxableAmount += calculateTaxableAmount($child['id']);
    $totalHoursPerYear += ($child['hours_per_week'] ?? 0) * ($child['weeks_per_year'] ?? 0);
}

// Calculs mensuels
$totalBrutMensuel = $totalBrutAnnuel / 12;
$totalNetMensuel = $totalNetAnnuel / 12;

// Règles spécifiques aux assistantes maternelles selon le nombre d'enfants
$statusMessage = '';
$statusColor = '';
$recommendations = [];

if ($nombreEnfants == 0) {
    $statusMessage = "Aucun contrat en cours";
    $statusColor = "#64748b";
    $recommendations[] = "Recherchez de nouveaux contrats d'accueil";
} elseif ($nombreEnfants == 1) {
    $statusMessage = "Activité débutante - 1 enfant accueilli";
    $statusColor = "#f59e0b";
    $recommendations[] = "Vous pouvez accueillir jusqu'à 4 enfants simultanément";
    $recommendations[] = "Pensez à déclarer vos revenus mensuellement";
} elseif ($nombreEnfants <= 4) {
    $statusMessage = "Activité normale - $nombreEnfants enfants accueillis";
    $statusColor = "#10b981";
    $recommendations[] = "Capacité d'accueil optimale respectée";
    $recommendations[] = "Vérifiez votre assurance responsabilité civile";
} else {
    $statusMessage = "Attention - Capacité d'accueil dépassée !";
    $statusColor = "#dc2626";
    $recommendations[] = "Maximum autorisé : 4 enfants simultanément";
    $recommendations[] = "Contactez votre service PMI pour régularisation";
}

// Seuils fiscaux importants pour 2025
$seuilMicroBNC = 77700; // Seuil micro-BNC 2025
$seuilDeclarationObligatoire = 12000; // Seuil déclaration obligatoire

// Déterminer le régime fiscal recommandé
$regimeFiscal = '';
$regimeColor = '';
if ($totalBrutAnnuel <= $seuilMicroBNC) {
    $regimeFiscal = "Régime micro-BNC recommandé";
    $regimeColor = "#10b981";
    $recommendations[] = "Abattement automatique de 34% sur vos revenus";
} else {
    $regimeFiscal = "Régime réel d'imposition obligatoire";
    $regimeColor = "#f59e0b";
    $recommendations[] = "Tenez une comptabilité détaillée de vos charges";
}

// Calcul de l'impact social
$cotisationsSociales = $totalBrutAnnuel * 0.22; // Environ 22% de cotisations
$revenusApresCotisations = $totalBrutAnnuel - $cotisationsSociales;
?>


<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - Gestion Assistante Maternelle</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
            color: #0f172a;
            line-height: 1.6;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            position: sticky;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid rgba(148, 163, 184, 0.1);
        }

        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 16px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 20px;
            font-weight: 700;
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 14px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 24px;
        }

        .welcome-section {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            padding: 32px;
            margin-bottom: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
            border: 1px solid rgba(148, 163, 184, 0.1);
        }

        .welcome-title {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
            color: #0f172a;
        }

        .welcome-subtitle {
            font-size: 16px;
            color: #64748b;
            margin-bottom: 24px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            padding: 24px;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
            border: 1px solid rgba(148, 163, 184, 0.1);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
            border-color: rgba(59, 130, 246, 0.2);
        }

        .stat-icon {
            font-size: 36px;
            margin-bottom: 12px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 6px;
        }

        .stat-label {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }

        .section {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            padding: 32px;
            margin-bottom: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
            border: 1px solid rgba(148, 163, 184, 0.1);
        }

        .section-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 20px;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-label {
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
            font-size: 13px;
        }

        .form-input {
            padding: 12px 16px;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.9);
        }

        .form-input:focus {
            outline: none;
            border-color: #3b82f6;
            background: white;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .btn {
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid transparent;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 20px rgba(59, 130, 246, 0.3);
        }

        .btn-secondary {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            border-color: rgba(5, 150, 105, 0.2);
        }

        .btn-secondary:hover {
            box-shadow: 0 4px 20px rgba(5, 150, 105, 0.3);
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            border-color: rgba(220, 38, 38, 0.2);
        }

        .btn-danger:hover {
            box-shadow: 0 4px 20px rgba(220, 38, 38, 0.3);
        }

        /* === CARTES ENFANTS MODIFIÉES === */
        .children-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 24px;
        }

        .child-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
            border: 1px solid rgba(148, 163, 184, 0.1);
            transition: all 0.3s ease;
        }

        .child-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            border-color: rgba(59, 130, 246, 0.2);
        }

        .child-name {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .age-badge {
            background: #fef3c7;
            color: #92400e;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }

        .child-details {
            background: rgba(248, 250, 252, 0.8);
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 16px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            font-size: 13px;
        }

        .detail-label {
            color: #64748b;
            font-weight: 500;
        }

        .detail-value {
            color: #0f172a;
            font-weight: 600;
        }

        /* === NOUVELLE SECTION FISCALE CÔTE À CÔTE === */
        .fiscal-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 16px;
        }

        .tax-highlight {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border: 2px solid #e2e8f0;
            color: #0f172a;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .tax-highlight::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
        }

        .tax-amount {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 4px;
            color: #3b82f6;
        }

        .tax-label {
            font-size: 11px;
            color: #64748b;
            font-weight: 500;
        }

        .non-taxable-highlight {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
            border: 2px solid #a7f3d0;
            color: #0f172a;
            padding: 16px;
            border-radius: 12px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .non-taxable-highlight::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
        }

        .non-taxable-amount {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 4px;
            color: #059669;
        }

        .non-taxable-label {
            font-size: 11px;
            color: #064e3b;
            font-weight: 500;
        }

        .child-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .child-actions .btn {
            font-size: 13px;
            padding: 8px 16px;
            flex: 1;
            min-width: 120px;
            justify-content: center;
        }

        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 500;
            font-size: 14px;
        }

        .alert.success {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        .alert.error {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .logout-btn {
            background: transparent;
            color: #64748b;
            border: 1px solid #e2e8f0;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 13px;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .logout-btn:hover {
            background: #f8fafc;
            color: #dc2626;
            border-color: #fecaca;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 12px;
                text-align: center;
                padding: 12px 16px;
            }
            
            .container {
                padding: 16px;
            }
            
            .welcome-section,
            .section {
                padding: 20px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
                gap: 12px;
            }
            
            .children-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            .child-actions {
                justify-content: center;
            }

            .child-actions .btn {
                min-width: 100px;
            }

            .fiscal-section {
                grid-template-columns: 1fr;
                gap: 8px;
            }
        }

        .empty-state {
            text-align: center;
            padding: 48px 16px;
            color: #64748b;
        }

        .empty-icon {
            font-size: 48px;
            margin-bottom: 16px;
        }

        /* === ANIMATIONS SUBTILES === */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .child-card {
            animation: fadeIn 0.5s ease-out;
        }

        .child-card:nth-child(1) { animation-delay: 0.1s; }
        .child-card:nth-child(2) { animation-delay: 0.2s; }
        .child-card:nth-child(3) { animation-delay: 0.3s; }
        .child-card:nth-child(4) { animation-delay: 0.4s; }

        /* === SCROLLBAR PERSONNALISÉE === */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 12px !important;
            }
            
            .stat-card {
                padding: 18px 15px !important;
            }
            
            .stat-value {
                font-size: 20px !important;
            }
            
            .stat-icon {
                font-size: 28px !important;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr !important;
            }
        }
    </style>
</head>
<body>
    <!-- En-tête -->
    <header class="header">
        <div class="header-content">
            <div class="logo">🏠 Assistante Maternelle</div>
            <div class="user-info">
                <div class="user-avatar">
                    <?= isset($user['name']) ? strtoupper(substr($user['name'], 0, 1)) : 'U' ?>
                </div>
                <div>
                    <div style="font-weight: 600;"><?= isset($user['name']) ? htmlspecialchars($user['name']) : 'Utilisateur' ?></div>
                    <a href="logout.php" class="logout-btn" onclick="return confirm('Êtes-vous sûr de vouloir vous déconnecter ?')">
                        Déconnexion
                    </a>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Message de succès/erreur -->
        <?php if ($success): ?>
            <div class="alert success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if (isset($_GET['success']) && $_GET['success'] == '1'): ?>
            <div class="alert success">Enfant ajouté avec succès !</div>
        <?php endif; ?>

        <?php if (isset($_GET['success']) && $_GET['success'] == 'enfant_supprime'): ?>
            <div class="alert success">Enfant supprimé avec succès !</div>
        <?php endif; ?>

        <!-- Section de bienvenue -->
        <div class="welcome-section">
            <h1 class="welcome-title">Bonjour, <?= isset($user['name']) ? htmlspecialchars($user['name']) : 'Utilisateur' ?> !</h1>
            <p class="welcome-subtitle">Gérez facilement vos contrats et déclarations fiscales</p>
            
            <!-- Statistiques -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">👶</div>
                    <div class="stat-value"><?= count($children) ?></div>
                    <div class="stat-label">Enfants accueillis</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">⏰</div>
                    <div class="stat-value"><?= $totalHours ?>h</div>
                    <div class="stat-label">Heures annuelles</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">💰</div>
                    <div class="stat-value"><?= formatCurrency($totalTaxable) ?></div>
                    <div class="stat-label">Revenus imposables</div>
                </div>
            </div>
        </div>

        <!-- Profil -->
        <div class="section">
            <h2 class="section-title">👤 Mon Profil</h2>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_profile">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">N° d'agrément d'assistante maternelle</label>
                        <input type="text" name="agreement_number" class="form-input" 
                               value="<?= htmlspecialchars($user['agreement_number'] ?? '') ?>" 
                               placeholder="Numéro d'agrément">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Puissance du véhicule (CV)</label>
                        <input type="number" name="car_power" class="form-input" 
                               value="<?= $user['car_power'] ?? '' ?>" 
                               placeholder="6" min="1">
                    </div>
                </div>
                
                <button type="submit" class="btn">💾 Sauvegarder le profil</button>
            </form>
        </div>

        <!-- Ajouter un enfant -->
        <div class="section">
            <h2 class="section-title">➕ Ajouter un enfant</h2>
            <a href="add_child.php" class="btn btn-secondary">Nouveau contrat</a>
        </div>

        <!-- Liste des enfants -->
        <div class="section">
            <h2 class="section-title">👶 Mes enfants</h2>
            
            <?php if (empty($children)): ?>
                <div class="empty-state">
                    <div class="empty-icon">👶</div>
                    <h3>Aucun enfant ajouté</h3>
                    <p>Commencez par ajouter votre premier contrat d'accueil</p>
                    <a href="add_child.php" class="btn" style="margin-top: 20px;">Ajouter un enfant</a>
                </div>
            <?php else: ?>
                <div class="children-grid">
                    <?php foreach ($children as $child): ?>
                        <?php 
                        $taxableAmount = calculateTaxableAmount($child['id']); 
                        $nonTaxableAmount = calculateNetNonTaxableIncome($child['id']);
                        
                        // Gestion de l'âge en mois si disponible
                        $ageInMonths = $child['age_in_months'] ?? ($child['age'] * 12);
                        ?>
                        <div class="child-card">
                            <div class="child-name">
                                👶 <?= htmlspecialchars($child['name']) ?>
                                <?php if ($ageInMonths < 12): ?>
                                    <span class="age-badge"><?= $ageInMonths ?> mois</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="child-details">
                                <div class="detail-row">
                                    <span class="detail-label">Âge</span>
                                    <span class="detail-value">
                                        <?php if ($ageInMonths < 12): ?>
                                            <?= $ageInMonths ?> mois
                                        <?php else: ?>
                                            <?= floor($ageInMonths / 12) ?> ans
                                            <?php if ($ageInMonths % 12 > 0): ?>
                                                <?= $ageInMonths % 12 ?> mois
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="detail-row">
                                    <span class="detail-label">Heures/semaine</span>
                                    <span class="detail-value"><?= $child['hours_per_week'] ?>h</span>
                                </div>
                                <div class="detail-row">
                                    <span class="detail-label">Taux horaire net</span>
                                    <span class="detail-value"><?= formatCurrency($child['hourly_rate'] * NET_COEFFICIENT) ?></span>
                                </div>
                                <div class="detail-row">
                                    <span class="detail-label">Revenus annuels nets</span>
                                    <span class="detail-value"><?= formatCurrency($child['net_annual_salary']) ?></span>
                                </div>
                                <div class="detail-row">
                                    <span class="detail-label">Frais kilométriques</span>
                                    <span class="detail-value"><?= formatCurrency($child['travel_expenses']) ?>/mois</span>
                                </div>
                            </div>
                            
                            <!-- Section fiscale côte à côte -->
                            <div class="fiscal-section">
                                <!-- Montant imposable -->
                                <div class="tax-highlight">
                                    <div class="tax-amount"><?= formatCurrency($taxableAmount) ?></div>
                                    <div class="tax-label">Montant imposable</div>
                                </div>
                                
                                <!-- Montant non imposable -->
                                <div class="non-taxable-highlight">
                                    <div class="non-taxable-amount"><?= formatCurrency($nonTaxableAmount) ?></div>
                                    <div class="non-taxable-label">Salaire net (non imposable)</div>
                                </div>
                            </div>
                            
                            <div class="child-actions">
                                <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="btn">
                                    📊 Tableau fiscal
                                </a>
                                <a href="edit_child.php?id=<?= $child['id'] ?>" class="btn btn-secondary">
                                    ✏️ Modifier
                                </a>
                                <a href="delete_child.php?id=<?= $child['id'] ?>" class="btn btn-danger" 
                                   onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet enfant ?')">
                                    🗑️ Supprimer
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="section" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h2 class="section-title" style="color: white;">
                    💰 Récapitulatif financier global
                </h2>
                
                <!-- Statut d'activité -->
                <div style="background: rgba(255, 255, 255, 0.1); border-radius: 12px; padding: 20px; margin-bottom: 25px; backdrop-filter: blur(10px);">
                    <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
                        <div style="width: 12px; height: 12px; border-radius: 50%; background: <?= $statusColor ?>; box-shadow: 0 0 10px rgba(255, 255, 255, 0.3);"></div>
                        <h3 style="font-size: 18px; font-weight: 700; margin: 0;"><?= $statusMessage ?></h3>
                    </div>
                    
                    <!-- Recommandations -->
                    <?php if (!empty($recommendations)): ?>
                    <div style="background: rgba(255, 255, 255, 0.05); border-radius: 8px; padding: 15px;">
                        <div style="font-size: 14px; font-weight: 600; margin-bottom: 8px; opacity: 0.9;">💡 Recommandations :</div>
                        <?php foreach ($recommendations as $recommendation): ?>
                            <div style="font-size: 13px; margin-bottom: 4px; opacity: 0.85;">• <?= $recommendation ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Grille des revenus -->
                <div class="stats-grid" style="margin-bottom: 25px;">
                    <!-- Revenus annuels bruts -->
                    <div class="stat-card" style="background: rgba(255, 255, 255, 0.95); color: #1a202c;">
                        <div class="stat-icon">💵</div>
                        <div class="stat-value"><?= formatCurrency($totalBrutAnnuel) ?></div>
                        <div class="stat-label">Revenus bruts annuels</div>
                    </div>
                    
                    <!-- Revenus annuels nets -->
                    <div class="stat-card" style="background: rgba(255, 255, 255, 0.95); color: #1a202c;">
                        <div class="stat-icon">💰</div>
                        <div class="stat-value"><?= formatCurrency($totalNetAnnuel) ?></div>
                        <div class="stat-label">Revenus nets annuels</div>
                    </div>
                    
                    <!-- Revenus mensuels bruts -->
                    <div class="stat-card" style="background: rgba(255, 255, 255, 0.95); color: #1a202c;">
                        <div class="stat-icon">📅</div>
                        <div class="stat-value"><?= formatCurrency($totalBrutMensuel) ?></div>
                        <div class="stat-label">Revenus bruts mensuels</div>
                    </div>
                    
                    <!-- Revenus mensuels nets -->
                    <div class="stat-card" style="background: rgba(255, 255, 255, 0.95); color: #1a202c;">
                        <div class="stat-icon">🏦</div>
                        <div class="stat-value"><?= formatCurrency($totalNetMensuel) ?></div>
                        <div class="stat-label">Revenus nets mensuels</div>
                    </div>
                    
                    <!-- Montant imposable total -->
                    <div class="stat-card" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%); color: white;">
                        <div class="stat-icon">🧾</div>
                        <div class="stat-value"><?= formatCurrency($totalTaxableAmount) ?></div>
                        <div class="stat-label">Montant imposable cumulé</div>
                    </div>
                    
                    <!-- Heures totales -->
                    <div class="stat-card" style="background: rgba(255, 255, 255, 0.95); color: #1a202c;">
                        <div class="stat-icon">⏱️</div>
                        <div class="stat-value"><?= number_format($totalHoursPerYear, 0, ',', ' ') ?>h</div>
                        <div class="stat-label">Heures travaillées/an</div>
                    </div>
                </div>
                
                <!-- Informations fiscales et sociales -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <!-- Régime fiscal -->
                    <div style="background: rgba(255, 255, 255, 0.1); border-radius: 12px; padding: 20px; backdrop-filter: blur(10px);">
                        <h4 style="font-size: 16px; font-weight: 700; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                            📋 Régime fiscal
                        </h4>
                        <div style="font-size: 14px; margin-bottom: 10px; padding: 8px 12px; background: <?= $regimeColor ?>; border-radius: 6px; color: white; text-align: center; font-weight: 600;">
                            <?= $regimeFiscal ?>
                        </div>
                        <div style="font-size: 13px; opacity: 0.9; line-height: 1.4;">
                            <?php if ($totalBrutAnnuel <= $seuilMicroBNC): ?>
                                Vos revenus sont inférieurs à <?= formatCurrency($seuilMicroBNC) ?>. Le régime micro-BNC avec abattement de 34% est avantageux.
                            <?php else: ?>
                                Vos revenus dépassent <?= formatCurrency($seuilMicroBNC) ?>. Le régime réel permet de déduire vos charges réelles.
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Cotisations sociales -->
                    <div style="background: rgba(255, 255, 255, 0.1); border-radius: 12px; padding: 20px; backdrop-filter: blur(10px);">
                        <h4 style="font-size: 16px; font-weight: 700; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                            🏥 Cotisations sociales (estimation)
                        </h4>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 14px;">
                            <span>Cotisations estimées (22%) :</span>
                            <strong><?= formatCurrency($cotisationsSociales) ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 14px;">
                            <span>Revenus après cotisations :</span>
                            <strong><?= formatCurrency($revenusApresCotisations) ?></strong>
                        </div>
                        <div style="font-size: 12px; opacity: 0.8; margin-top: 10px;">
                            * Estimation basée sur un taux moyen. Consultez votre URSSAF pour les taux exacts.
                        </div>
                    </div>
                    
                    <!-- Situation par rapport aux seuils -->
                    <div style="background: rgba(255, 255, 255, 0.1); border-radius: 12px; padding: 20px; backdrop-filter: blur(10px);">
                        <h4 style="font-size: 16px; font-weight: 700; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                            📊 Seuils fiscaux 2025
                        </h4>
                        
                        <!-- Seuil micro-BNC -->
                        <div style="margin-bottom: 12px;">
                            <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px;">
                                <span>Seuil micro-BNC</span>
                                <span><?= formatCurrency($seuilMicroBNC) ?></span>
                            </div>
                            <div style="background: rgba(255, 255, 255, 0.2); border-radius: 10px; height: 6px; overflow: hidden;">
                                <div style="background: <?= $totalBrutAnnuel <= $seuilMicroBNC ? '#10b981' : '#f59e0b' ?>; height: 100%; width: <?= min(100, ($totalBrutAnnuel / $seuilMicroBNC) * 100) ?>%; transition: width 0.3s ease;"></div>
                            </div>
                            <div style="font-size: 11px; opacity: 0.8; margin-top: 2px;">
                                <?= number_format(($totalBrutAnnuel / $seuilMicroBNC) * 100, 1) ?>% du seuil
                            </div>
                        </div>
                        
                        <!-- Seuil déclaration -->
                        <div>
                            <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px;">
                                <span>Seuil déclaration obligatoire</span>
                                <span><?= formatCurrency($seuilDeclarationObligatoire) ?></span>
                            </div>
                            <div style="background: rgba(255, 255, 255, 0.2); border-radius: 10px; height: 6px; overflow: hidden;">
                                <div style="background: <?= $totalBrutAnnuel >= $seuilDeclarationObligatoire ? '#10b981' : '#dc2626' ?>; height: 100%; width: <?= min(100, ($totalBrutAnnuel / $seuilDeclarationObligatoire) * 100) ?>%; transition: width 0.3s ease;"></div>
                            </div>
                            <div style="font-size: 11px; opacity: 0.8; margin-top: 2px;">
                                <?php if ($totalBrutAnnuel >= $seuilDeclarationObligatoire): ?>
                                    ✅ Déclaration obligatoire
                                <?php else: ?>
                                    ⚠️ Sous le seuil obligatoire
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Alertes importantes -->
                <?php if ($nombreEnfants > 4): ?>
                <div style="background: rgba(220, 38, 38, 0.2); border: 2px solid rgba(220, 38, 38, 0.4); border-radius: 12px; padding: 20px; margin-top: 20px;">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                        <div style="font-size: 24px;">⚠️</div>
                        <h4 style="font-size: 16px; font-weight: 700; margin: 0;">Capacité d'accueil dépassée</h4>
                    </div>
                    <div style="font-size: 14px; opacity: 0.9;">
                        Vous accueillez actuellement <?= $nombreEnfants ?> enfants. La réglementation limite l'accueil simultané à 4 enfants maximum. 
                        Contactez votre service de PMI pour régulariser votre situation.
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($totalBrutAnnuel > $seuilMicroBNC): ?>
                <div style="background: rgba(245, 158, 11, 0.2); border: 2px solid rgba(245, 158, 11, 0.4); border-radius: 12px; padding: 20px; margin-top: 20px;">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                        <div style="font-size: 24px;">💼</div>
                        <h4 style="font-size: 16px; font-weight: 700; margin: 0;">Changement de régime fiscal requis</h4>
                    </div>
                    <div style="font-size: 14px; opacity: 0.9;">
                        Vos revenus dépassent le seuil du régime micro-BNC. Vous devez passer au régime réel d'imposition 
                        et tenir une comptabilité détaillée de vos charges professionnelles.
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>