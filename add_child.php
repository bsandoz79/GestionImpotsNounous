<?php
require_once 'config.php';
requireLogin();

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();
$error = '';

global $MONTHS;

// Traitement du formulaire
if ($_POST['action'] ?? '' === 'add_child') {
    $name = sanitizeInput($_POST['name'] ?? '');
    
    // NOUVEAU : Gestion de l'âge en mois
    $ageYears = (int)($_POST['age_years'] ?? 0);
    $ageMonths = (int)($_POST['age_months'] ?? 0);
    $totalMonths = $ageYears * 12 + $ageMonths;
    
    $hourlyRate = (float)($_POST['hourly_rate'] ?? 0);
    $hoursPerWeek = (int)($_POST['hours_per_week'] ?? 0);
    $weeksPerYear = (int)($_POST['weeks_per_year'] ?? 0);
    $daysPerWeek = (int)($_POST['days_per_week'] ?? 0);
    $startMonth = (int)($_POST['start_month'] ?? 0);
    $travelExpenses = (float)($_POST['travel_expenses'] ?? 0);
    
    // NOUVELLE VALIDATION
    if ($totalMonths <= 0 || $totalMonths > 216) { // 0 à 18 ans (216 mois)
        $error = 'L\'âge doit être entre 1 mois et 18 ans';
    } else if ($ageMonths > 11) {
        $error = 'Les mois ne peuvent pas dépasser 11';
    } else if (!$name || !$hourlyRate || !$hoursPerWeek || !$weeksPerYear || !$daysPerWeek || !$startMonth) {
        $error = 'Veuillez remplir tous les champs obligatoires';
    } else {
        // Calculs
        $totalHoursPerYear = $hoursPerWeek * $weeksPerYear;
        $grossAnnualSalary = $totalHoursPerYear * $hourlyRate;
        $netAnnualSalary = $totalHoursPerYear * ($hourlyRate * NET_COEFFICIENT);
        $displayAge = $totalMonths < 12 ? 0 : floor($totalMonths / 12); // Pour compatibilité
        
        try {
            $db->beginTransaction();
            
            // MODIFIER LA REQUÊTE INSERT
            $stmt = $db->prepare("
                INSERT INTO children (
                    user_id, name, age, age_in_months, hourly_rate, hours_per_week, 
                    weeks_per_year, days_per_week, start_month, travel_expenses,
                    gross_annual_salary, net_annual_salary
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $user['id'], $name, $displayAge, $totalMonths, $hourlyRate, $hoursPerWeek,
                $weeksPerYear, $daysPerWeek, $startMonth, $travelExpenses,
                $grossAnnualSalary, $netAnnualSalary
            ]);
            
            $childId = $db->lastInsertId();
            
            // Initialiser les données fiscales mensuelles
            $stmt = $db->prepare("
                INSERT INTO tax_data (child_id, month_name, smic_rate) 
                VALUES (?, ?, ?)
            ");
            
            // Utiliser la fonction pour initialiser avec le bon SMIC
            initializeTaxDataWithSMIC($childId);
            
            $db->commit();
            header('Location: dashboard.php?success=1');
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = 'Erreur lors de l\'ajout de l\'enfant';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter un enfant - Gestion Assistante Maternelle</title>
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
            max-width: 800px;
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

        .form-container {
            background: white;
            border-radius: 24px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.08);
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 18px 36px;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 20px;
            width: 100%;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 40px rgba(102, 126, 234, 0.4);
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

        .info-box {
            background: linear-gradient(135deg, #e0f2fe 0%, #b3e5fc 100%);
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 30px;
            border-left: 5px solid #0ea5e9;
        }

        .info-title {
            font-weight: 700;
            color: #0c4a6e;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-text {
            color: #0c4a6e;
            line-height: 1.6;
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
        }
    </style>
</head>
<body>
    <!-- En-tête -->
    <header class="header">
        <div class="header-content">
            <div class="logo">🏠 Assistante Maternelle</div>
            <a href="dashboard.php" class="back-btn">
                ← Retour au tableau de bord
            </a>
        </div>
    </header>

    <div class="container">
        <!-- En-tête de page -->
        <div class="page-header">
            <h1 class="page-title">➕ Ajouter un enfant</h1>
            <p class="page-subtitle">Créez un nouveau contrat d'accueil</p>
        </div>

        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Information -->
        <div class="info-box">
            <div class="info-title">💡 Information</div>
            <div class="info-text">
                Remplissez toutes les informations du contrat. Les calculs fiscaux seront automatiquement générés 
                et vous pourrez ensuite saisir les données mensuelles dans le tableau fiscal.
            </div>
        </div>

<!-- Formulaire -->
        <div class="form-container">
            <form method="POST" action="" id="childForm">
                <input type="hidden" name="action" value="add_child">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">👶 Nom de l'enfant *</label>
                        <input type="text" name="name" class="form-input" 
                               placeholder="Prénom Nom" required>
                    </div>
                    
                    <!-- REMPLACER UNIQUEMENT CETTE PARTIE -->
                    <div class="form-group">
                        <label class="form-label">🎂 Âge de l'enfant *</label>
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <div style="flex: 1;">
                                <input type="number" name="age_years" class="form-input" 
                                       placeholder="0" min="0" max="18" style="text-align: center;"
                                       oninput="updateAgeCalculation()">
                                <small style="color: #64748b; font-size: 12px; margin-top: 5px; display: block; text-align: center;">Années</small>
                            </div>
                            <div style="font-size: 16px; color: #64748b; font-weight: 600;">+</div>
                            <div style="flex: 1;">
                                <input type="number" name="age_months" class="form-input" 
                                       placeholder="0" min="0" max="11" style="text-align: center;"
                                       oninput="updateAgeCalculation()">
                                <small style="color: #64748b; font-size: 12px; margin-top: 5px; display: block; text-align: center;">Mois</small>
                            </div>
                            <div style="font-size: 16px; color: #64748b; font-weight: 600;">=</div>
                            <div style="flex: 0.8;">
                                <input type="number" name="total_months" class="form-input" 
                                       placeholder="0" readonly 
                                       style="background: #f1f5f9; text-align: center; font-weight: 600; font-size: 14px;">
                                <small style="color: #64748b; font-size: 10px; margin-top: 3px; display: block; text-align: center;">Total</small>
                            </div>
                        </div>
                        
                        <!-- Affichage dynamique de l'âge -->
                        <div style="margin-top: 8px; padding: 8px; background: #f0f9ff; border-radius: 6px; border-left: 3px solid #0ea5e9; text-align: center;">
                            <small style="color: #0c4a6e; font-size: 12px;">
                                <span id="age_display">Saisissez l'âge de l'enfant</span>
                            </small>
                        </div>
                        
                        <div style="margin-top: 8px; padding: 8px; background: #f0f9ff; border-radius: 6px; border-left: 3px solid #0ea5e9;">
                            <small style="color: #0c4a6e; font-size: 12px;">
                                💡 <strong>Exemples :</strong> 
                                • Bébé de 8 mois : 0 année + 8 mois
                                • Enfant de 2 ans et demi : 2 années + 6 mois
                            </small>
                        </div>
                    </div>
                    <!-- FIN DU REMPLACEMENT -->
                    
                    <div class="form-group">
                        <label class="form-label">💰 Tarif horaire brut (€) *</label>
                        <input type="number" name="hourly_rate" class="form-input" 
                               placeholder="4.50" step="0.01" min="0" required
                               oninput="updateCalculations()">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">⏰ Heures par semaine *</label>
                        <input type="number" name="hours_per_week" class="form-input" 
                               placeholder="40" min="1" required
                               oninput="updateCalculations()">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">📅 Semaines par an *</label>
                        <input type="number" name="weeks_per_year" class="form-input" 
                               placeholder="47" min="1" max="52" required
                               oninput="updateCalculations()">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">📆 Jours par semaine *</label>
                        <input type="number" name="days_per_week" class="form-input" 
                               placeholder="5" min="1" max="7" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">🗓️ Mois de début du contrat *</label>
                        <select name="start_month" class="form-select" required>
                            <option value="">Sélectionner un mois...</option>
                            <option value="1">Janvier</option>
                            <option value="2">Février</option>
                            <option value="3">Mars</option>
                            <option value="4">Avril</option>
                            <option value="5">Mai</option>
                            <option value="6">Juin</option>
                            <option value="7">Juillet</option>
                            <option value="8">Août</option>
                            <option value="9">Septembre</option>
                            <option value="10">Octobre</option>
                            <option value="11">Novembre</option>
                            <option value="12">Décembre</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">🚗 Frais kilométriques (€/mois)</label>
                        <input type="number" name="travel_expenses" class="form-input" 
                               placeholder="50.00" step="0.01" min="0"
                               oninput="updateCalculations()">
                    </div>
                </div>
                
                <!-- Aperçu des calculs -->
                <div class="calculation-preview" id="calculationPreview" style="display: none;">
                    <div class="calculation-title">🧮 Aperçu des calculs</div>
                    <div class="calculation-row">
                        <span>Total heures par an:</span>
                        <span id="totalHours">-</span>
                    </div>
                    <div class="calculation-row">
                        <span>Salaire brut annuel:</span>
                        <span id="grossSalary">-</span>
                    </div>
                    <div class="calculation-row">
                        <span>Salaire net annuel (approx.):</span>
                        <span id="netSalary">-</span>
                    </div>
                    <div class="calculation-row">
                        <span>Frais kilométriques annuels:</span>
                        <span id="annualTravel">-</span>
                    </div>
                    <div class="calculation-total calculation-row">
                        <span>Total revenus annuels:</span>
                        <span id="totalRevenue">-</span>
                    </div>
                </div>
                
                <button type="submit" class="btn">
                    ✅ Créer le contrat
                </button>
            </form>
        </div>
    </div>

    <script>
        // NOUVELLE FONCTION À AJOUTER
        function updateAgeCalculation() {
            const years = parseInt(document.querySelector('[name="age_years"]').value) || 0;
            const months = parseInt(document.querySelector('[name="age_months"]').value) || 0;
            
            // Vérifier que les mois ne dépassent pas 11
            if (months > 11) {
                document.querySelector('[name="age_months"]').value = 11;
                months = 11;
            }
            
            const totalMonths = (years * 12) + months;
            document.querySelector('[name="total_months"]').value = totalMonths;
            
            // Mettre à jour l'affichage textuel
            const ageDisplay = document.getElementById('age_display');
            if (ageDisplay) {
                if (totalMonths === 0) {
                    ageDisplay.textContent = "Saisissez l'âge de l'enfant";
                    ageDisplay.style.color = "#64748b";
                } else if (totalMonths < 12) {
                    ageDisplay.textContent = `👶 ${totalMonths} mois`;
                    ageDisplay.style.color = "#f59e0b";
                    ageDisplay.style.fontWeight = "600";
                } else {
                    let display = `👦 ${years} an${years > 1 ? 's' : ''}`;
                    if (months > 0) {
                        display += ` et ${months} mois`;
                    }
                    ageDisplay.textContent = display;
                    ageDisplay.style.color = "#10b981";
                    ageDisplay.style.fontWeight = "600";
                }
            }
            
            // Mettre à jour les calculs financiers aussi
            updateCalculations();
        }

        // VOS FONCTIONS EXISTANTES (GARDEZ-LES)
        function formatCurrency(amount) {
            return new Intl.NumberFormat('fr-FR', {
                style: 'currency',
                currency: 'EUR'
            }).format(amount);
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
                
                document.getElementById('calculationPreview').style.display = 'block';
            } else {
                document.getElementById('calculationPreview').style.display = 'none';
            }
        }

        // NOUVELLE INITIALISATION À AJOUTER
        document.addEventListener('DOMContentLoaded', function() {
            updateAgeCalculation();
        });
    </script>
</body>
</html>