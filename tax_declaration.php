<?php
require_once 'config.php';
requireLogin();

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();

$childId = (int)($_GET['child_id'] ?? 0);

// Vérifier que l'enfant appartient à l'utilisateur
$stmt = $db->prepare("SELECT * FROM children WHERE id = ? AND user_id = ?");
$stmt->execute([$childId, $user['id']]);
$child = $stmt->fetch();

if (!$child) {
    header('Location: dashboard.php');
    exit;
}

global $MONTHS;

// Traitement de la mise à jour des données fiscales
if ($_POST['action'] ?? '' === 'update_tax_data') {
    try {
        $db->beginTransaction();
        
        foreach ($MONTHS as $month) {
            $netSalary = (float)($_POST['net_salary'][$month] ?? 0);
            $benefits = (float)($_POST['benefits'][$month] ?? 0);
            $days8h = (int)($_POST['days_8h'][$month] ?? 0);
            $hoursLess8h = (float)($_POST['hours_less_8h'][$month] ?? 0);
            
            $stmt = $db->prepare("
                UPDATE tax_data 
                SET net_salary = ?, benefits = ?, days_8h = ?, hours_less_8h = ?
                WHERE child_id = ? AND month_name = ?
            ");
            $stmt->execute([$netSalary, $benefits, $days8h, $hoursLess8h, $childId, $month]);
        }
        
        $db->commit();
        $success = 'Données fiscales mises à jour avec succès !';
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = 'Erreur lors de la mise à jour';
    }
}
// Traitement de la mise à jour du SMIC
if ($_POST['action'] ?? '' === 'update_smic_rates') {
    $result = processSMICUpdate($childId, $_POST);
    
    if ($result['success']) {
        $success = $result['message'];
    } else {
        $error = $result['message'];
    }
}
// Récupérer les données fiscales
$stmt = $db->prepare("SELECT * FROM tax_data WHERE child_id = ? ORDER BY id");
$stmt->execute([$childId]);
$taxDataArray = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Organiser les données par mois
$taxData = [];
foreach ($taxDataArray as $data) {
    $taxData[$data['month_name']] = $data;
}

// Calculer les totaux
$totalSalary = 0;
$totalBenefits = 0;
$totalDays8h = 0;
$totalHoursLess8h = 0;

foreach ($taxData as $monthData) {
    $totalSalary += $monthData['net_salary'];
    $totalBenefits += $monthData['benefits'];
    $totalDays8h += ($monthData['days_8h'] * $monthData['smic_rate']);
    $totalHoursLess8h += (($monthData['hours_less_8h'] * $monthData['smic_rate']) / 8);
}

$totalIncome = $totalSalary + $totalBenefits;
$totalDeductions = $totalDays8h + $totalHoursLess8h;
$taxableAmount = max(0, $totalIncome - $totalDeductions);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Déclaration fiscale - <?= htmlspecialchars($child['name']) ?></title>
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
            max-width: 1400px;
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
            align-items: center;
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
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-header {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
        }

        .page-title {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .child-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .info-item {
            text-align: center;
        }

        .info-value {
            font-size: 24px;
            font-weight: 700;
            color: #1a202c;
        }

        .info-label {
            font-size: 14px;
            color: #64748b;
            margin-top: 5px;
        }

        .form-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }

        .form-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
        }

        .form-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .form-subtitle {
            opacity: 0.9;
            font-size: 16px;
        }

        .table-container {
            overflow-x: auto;
            padding: 30px;
        }

        .tax-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .tax-table th {
            background: #f8fafc;
            padding: 15px 12px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
            position: sticky;
            top: 0;
        }

        .tax-table td {
            padding: 12px;
            border-bottom: 1px solid #f1f5f9;
        }

        .tax-table tr:hover {
            background: #f8fafc;
        }

        .month-cell {
            font-weight: 600;
            color: #1a202c;
            min-width: 120px;
        }

        .input-cell {
            padding: 6px;
        }

        .table-input {
            width: 100%;
            padding: 8px 12px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            text-align: right;
            transition: all 0.3s ease;
        }

        .table-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .smic-cell {
            background: #f0f9ff;
            color: #0369a1;
            font-weight: 600;
            text-align: right;
        }

        .summary-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-top: 30px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
        }

        .summary-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 25px;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .summary-card {
            background: #f8fafc;
            border-radius: 16px;
            padding: 25px;
        }

        .summary-card.income {
            border-left: 5px solid #10b981;
        }

        .summary-card.deductions {
            border-left: 5px solid #f59e0b;
        }

        .summary-card.final {
            border-left: 5px solid #8b5cf6;
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
        }

        .card-title {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 15px;
        }

        .card-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding: 5px 0;
        }

        .card-total {
            border-top: 2px solid rgba(255, 255, 255, 0.2);
            padding-top: 15px;
            margin-top: 15px;
            font-size: 20px;
            font-weight: 700;
        }

        .final-amount {
            font-size: 36px;
            font-weight: 700;
            text-align: center;
            margin: 20px 0;
        }

        .actions-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-top: 30px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
            text-align: center;
        }

        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 30px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 0 10px 10px 0;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 40px rgba(102, 126, 234, 0.4);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        }

        .btn-info {
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
        }

        .alert {
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            font-weight: 500;
        }

        .alert.success {
            background: #ecfdf5;
            color: #047857;
            border: 2px solid #a7f3d0;
        }

        .alert.error {
            background: #fef2f2;
            color: #dc2626;
            border: 2px solid #fecaca;
        }

        .explanation {
            background: #fffbeb;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            border-left: 5px solid #f59e0b;
        }

        .explanation-title {
            font-weight: 700;
            color: #92400e;
            margin-bottom: 10px;
        }

        .explanation-text {
            color: #92400e;
            font-size: 14px;
            line-height: 1.6;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
            }
            
            .container {
                padding: 20px 15px;
            }
            
            .page-header {
                padding: 20px;
            }
            
            .table-container {
                padding: 20px 15px;
            }
            
            .tax-table {
                font-size: 12px;
            }
            
            .tax-table th,
            .tax-table td {
                padding: 8px 6px;
            }
            
            .summary-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .final-amount {
                font-size: 28px;
            }
        }
    </style>
</head>
<body>
    <!-- En-tête -->
    <header class="header">
        <div class="header-content">
            <div class="logo">📊 Déclaration Fiscale</div>
            <div class="header-actions">
                <a href="dashboard.php" class="back-btn">
                    ← Retour au tableau de bord
                </a>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- En-tête de page -->
        <div class="page-header">
            <h1 class="page-title">Déclaration fiscale - <?= htmlspecialchars($child['name']) ?></h1>
            
            <div class="child-info">
                <div class="info-item">
                    <div class="info-value"><?= $child['age'] ?> ans</div>
                    <div class="info-label">Âge</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= formatCurrency($child['hourly_rate']) ?></div>
                    <div class="info-label">Taux horaire brut</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= $child['hours_per_week'] ?>h</div>
                    <div class="info-label">Heures/semaine</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= formatCurrency($child['net_annual_salary']) ?></div>
                    <div class="info-label">Revenus annuels nets</div>
                </div>
            </div>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <!-- Section de gestion du SMIC -->
        <div class="smic-management-section" style="background: white; border-radius:20px; padding: 25px; margin-bottom: 30px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);">
            <h3 style="font-size: 20px; font-weight: 700; margin-bottom: 20px; color: #1a202c; display: flex; align-items: center; gap: 10px;">
                ⚙️ Gestion du SMIC
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <div>
                    <strong>SMIC 2024:</strong> <?= formatCurrency(getSMICByYear(2024)) ?>/h
                </div>
                <div>
                    <strong>SMIC 2025:</strong> <?= formatCurrency(getSMICByYear(2025)) ?>/h
                </div>
                <div>
                    <strong>SMIC × 3 actuel:</strong> <?= formatCurrency(getSMICByYear(date('Y')) * 3) ?>
                </div>
            </div>
            
            <form method="POST" action="" style="display: flex; gap: 15px; align-items: end; flex-wrap: wrap;">
                <input type="hidden" name="action" value="update_smic_rates">
                
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #374151; font-size: 14px;">
                        Année
                    </label>
                    <select name="year" style="padding: 10px 15px; border: 2px solid #e5e7eb; border-radius: 8px; font-size: 14px;">
                        <option value="2024">2024</option>
                        <option value="2025" selected>2025</option>
                        <option value="2026">2026</option>
                    </select>
                </div>
                
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #374151; font-size: 14px;">
                        Nouveau SMIC × 3 (€)
                    </label>
                    <input type="number" name="smic_rate" step="0.01" min="0" 
                        value="<?= getSMICByYear(date('Y')) * 3 ?>"
                        style="padding: 10px 15px; border: 2px solid #e5e7eb; border-radius: 8px; font-size: 14px; width: 120px;">
                </div>
                
                <button type="submit" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; padding: 10px 20px; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.3s ease;">
                    🔄 Mettre à jour
                </button>
            </form>
            
            <div style="background: #fffbeb; border-radius: 10px; padding: 15px; margin-top: 15px; border-left: 4px solid #f59e0b;">
                <div style="font-weight: 600; color: #92400e; margin-bottom: 5px;">💡 Information</div>
                <div style="color: #92400e; font-size: 13px;">
                    Le SMIC est automatiquement mis à jour selon l'année, mais vous pouvez le modifier manuellement si nécessaire (changement en cours d'année, etc.).
                </div>
            </div>
        </div>
        <!-- Section de gestion du SMIC -->
        <div class="smic-management-section" style="background: white; border-radius:20px; padding: 25px; margin-bottom: 30px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);">
            <h3 style="font-size: 20px; font-weight: 700; margin-bottom: 20px; color: #1a202c; display: flex; align-items: center; gap: 10px;">
                ⚙️ Gestion du SMIC
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 20px; padding: 15px; background: #f8fafc; border-radius: 12px;">
                <?php foreach (getAvailableSMICYears() as $year): ?>
                    <?php $smicDisplay = formatSMICDisplay($year); ?>
                    <div>
                        <strong>SMIC <?= $year ?>:</strong> <?= $smicDisplay['hourly'] ?><br>
                        <small style="color: #64748b;">× 3 = <?= $smicDisplay['x3'] ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <form method="POST" action="" style="display: flex; gap: 15px; align-items: end; flex-wrap: wrap;">
                <input type="hidden" name="action" value="update_smic_rates">
                
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #374151; font-size: 14px;">
                        Année
                    </label>
                    <select name="year" id="smicYear" style="padding: 10px 15px; border: 2px solid #e5e7eb; border-radius: 8px; font-size: 14px;">
                        <?= generateYearOptions(date('Y')) ?>
                    </select>
                </div>
                
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #374151; font-size: 14px;">
                        Nouveau SMIC × 3 (€)
                    </label>
                    <input type="number" name="smic_rate" id="smicRate" step="0.01" min="0" 
                        value="<?= getSMICx3ByYear(date('Y')) ?>"
                        style="padding: 10px 15px; border: 2px solid #e5e7eb; border-radius: 8px; font-size: 14px; width: 120px;">
                </div>
                
                <button type="submit" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; padding: 10px 20px; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.3s ease;">
                    🔄 Mettre à jour
                </button>
            </form>
            
            <div style="background: #fffbeb; border-radius: 10px; padding: 15px; margin-top: 15px; border-left: 4px solid #f59e0b;">
                <div style="font-weight: 600; color: #92400e; margin-bottom: 5px;">💡 Information</div>
                <div style="color: #92400e; font-size: 13px;">
                    Le SMIC est automatiquement sélectionné selon l'année, mais vous pouvez le modifier manuellement si nécessaire (changement en cours d'année, etc.).
                </div>
            </div>
        </div>
        <!-- Formulaire fiscal -->
        <div class="form-container">
            <div class="form-header">
                <div class="form-title">📋 Tableau fiscal mensuel</div>
                <div class="form-subtitle">Saisissez vos données mensuelles pour calculer le montant imposable</div>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_tax_data">
                
                <div class="table-container">
                    <table class="tax-table">
                        <thead>
                            <tr>
                                <th>Mois</th>
                                <th>Salaire net imposable (€)</th>
                                <th>Avantages en nature (€)</th>
                                <th>Jours ≥8h (abattement)</th>
                                <th>Heures <8h (abattement)</th>
                                <th>SMIC x3 (€)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($MONTHS as $month): ?>
                                <?php $monthData = $taxData[$month] ?? ['net_salary' => 0, 'benefits' => 0, 'days_8h' => 0, 'hours_less_8h' => 0, 'smic_rate' => SMIC_HOURLY * 3]; ?>
                                <tr>
                                    <td class="month-cell"><?= htmlspecialchars($month) ?></td>
                                    <td class="input-cell">
                                        <input type="number" 
                                               name="net_salary[<?= $month ?>]" 
                                               class="table-input" 
                                               value="<?= $monthData['net_salary'] ?>" 
                                               step="0.01" min="0"
                                               oninput="updateCalculations()">
                                    </td>
                                    <td class="input-cell">
                                        <input type="number" 
                                               name="benefits[<?= $month ?>]" 
                                               class="table-input" 
                                               value="<?= $monthData['benefits'] ?>" 
                                               step="0.01" min="0"
                                               oninput="updateCalculations()">
                                    </td>
                                    <td class="input-cell">
                                        <input type="number" 
                                               name="days_8h[<?= $month ?>]" 
                                               class="table-input" 
                                               value="<?= $monthData['days_8h'] ?>" 
                                               min="0"
                                               oninput="updateCalculations()">
                                    </td>
                                    <td class="input-cell">
                                        <input type="number" 
                                               name="hours_less_8h[<?= $month ?>]" 
                                               class="table-input" 
                                               value="<?= $monthData['hours_less_8h'] ?>" 
                                               step="0.1" min="0"
                                               oninput="updateCalculations()">
                                    </td>
                                    <td class="smic-cell"><?= formatCurrency($monthData['smic_rate']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div style="padding: 30px; text-align: center;">
                    <button type="submit" class="btn btn-success">
                        💾 Sauvegarder les données
                    </button>
                </div>
            </form>
        </div>

        <!-- Résumé des calculs -->
        <div class="summary-section">
            <h2 class="summary-title">🧮 Récapitulatif des calculs</h2>
            
            <div class="summary-grid">
                <div class="summary-card income">
                    <div class="card-title">📈 Revenus</div>
                    <div class="card-item">
                        <span>Salaires nets imposables:</span>
                        <strong id="totalSalaryDisplay"><?= formatCurrency($totalSalary) ?></strong>
                    </div>
                    <div class="card-item">
                        <span>Avantages en nature:</span>
                        <strong id="totalBenefitsDisplay"><?= formatCurrency($totalBenefits) ?></strong>
                    </div>
                    <div class="card-total">
                        <div class="card-item">
                            <span>Total revenus:</span>
                            <strong id="totalIncomeDisplay"><?= formatCurrency($totalIncome) ?></strong>
                        </div>
                    </div>
                </div>
                
                <div class="summary-card deductions">
                    <div class="card-title">📉 Abattements</div>
                    <div class="card-item">
                        <span>Jours ≥8h:</span>
                        <strong id="totalDays8hDisplay"><?= formatCurrency($totalDays8h) ?></strong>
                    </div>
                    <div class="card-item">
                        <span>Heures <8h:</span>
                        <strong id="totalHoursLess8hDisplay"><?= formatCurrency($totalHoursLess8h) ?></strong>
                    </div>
                    <div class="card-total">
                        <div class="card-item">
                            <span>Total abattements:</span>
                            <strong id="totalDeductionsDisplay"><?= formatCurrency($totalDeductions) ?></strong>
                        </div>
                    </div>
                </div>
                
                <div class="summary-card final">
                    <div class="card-title">💰 Montant imposable</div>
                    <div class="final-amount" id="taxableAmountDisplay">
                        <?= formatCurrency($taxableAmount) ?>
                    </div>
                    <div style="text-align: center; opacity: 0.9;">
                        Montant à déclarer aux impôts
                    </div>
                </div>
            </div>
            
            <div class="explanation">
                <div class="explanation-title">💡 Explication des calculs</div>
                <div class="explanation-text">
                    <strong>Calcul:</strong> (Total revenus - Total abattements) = Montant imposable<br>
                    <strong>SMIC x3:</strong> Le SMIC horaire brut (<?= formatCurrency(SMIC_HOURLY) ?>) multiplié par 3 = <?= formatCurrency(SMIC_HOURLY * 3) ?><br>
                    <strong>Jours ≥8h:</strong> Nombre de jours d'accueil de 8h ou plus × <?= formatCurrency(SMIC_HOURLY * 3) ?><br>
                    <strong>Heures <8h:</strong> Nombre d'heures d'accueil de moins de 8h × <?= formatCurrency(SMIC_HOURLY * 3) ?> ÷ 8
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="actions-section">
            <a href="generate_pdf_fpdf.php?child_id=<?= $child['id'] ?>" class="btn">
                📄 Télécharger PDF
            </a>
            <button onclick="saveDeclaration()" class="btn btn-info">
                📁 Archiver la déclaration
            </button>
            <a href="archives.php?child_id=<?= $child['id'] ?>" class="btn btn-success">
                📚 Voir les archives
            </a>
        </div>
    </div>

    <script>
        function formatCurrency(amount) {
            return new Intl.NumberFormat('fr-FR', {
                style: 'currency',
                currency: 'EUR'
            }).format(amount);
        }

        function updateCalculations() {
            let totalSalary = 0;
            let totalBenefits = 0;
            let totalDays8h = 0;
            let totalHoursLess8h = 0;
            
            const smicRate = <?= SMIC_HOURLY * 3 ?>;
            
            // Calculer les totaux
            document.querySelectorAll('input[name^="net_salary"]').forEach(input => {
                totalSalary += parseFloat(input.value) || 0;
            });
            
            document.querySelectorAll('input[name^="benefits"]').forEach(input => {
                totalBenefits += parseFloat(input.value) || 0;
            });
            
            document.querySelectorAll('input[name^="days_8h"]').forEach(input => {
                totalDays8h += (parseFloat(input.value) || 0) * smicRate;
            });
            
            document.querySelectorAll('input[name^="hours_less_8h"]').forEach(input => {
                totalHoursLess8h += ((parseFloat(input.value) || 0) * smicRate) / 8;
            });
            
            const totalIncome = totalSalary + totalBenefits;
            const totalDeductions = totalDays8h + totalHoursLess8h;
            const taxableAmount = Math.max(0, totalIncome - totalDeductions);
            
            // Mettre à jour l'affichage
            document.getElementById('totalSalaryDisplay').textContent = formatCurrency(totalSalary);
            document.getElementById('totalBenefitsDisplay').textContent = formatCurrency(totalBenefits);
            document.getElementById('totalIncomeDisplay').textContent = formatCurrency(totalIncome);
            document.getElementById('totalDays8hDisplay').textContent = formatCurrency(totalDays8h);
            document.getElementById('totalHoursLess8hDisplay').textContent = formatCurrency(totalHoursLess8h);
            document.getElementById('totalDeductionsDisplay').textContent = formatCurrency(totalDeductions);
            document.getElementById('taxableAmountDisplay').textContent = formatCurrency(taxableAmount);
        }

        function saveDeclaration() {
            if (confirm('Voulez-vous archiver cette déclaration ?')) {
                window.location.href = 'save_declaration.php?child_id=<?= $child['id'] ?>';
            }
        }
        // Auto-update du taux SMIC selon l'année sélectionnée
        document.getElementById('smicYear').addEventListener('change', function() {
            const year = this.value;
            const smicRates = {
                <?php foreach (getAvailableSMICYears() as $year): ?>
                <?= $year ?>: <?= getSMICx3ByYear($year) ?>,
                <?php endforeach; ?>
            };
            
            document.getElementById('smicRate').value = smicRates[year] || smicRates[<?= date('Y') ?>];
        });
    </script>
</body>
</html>