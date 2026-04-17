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
    header('Location: dashboard.php?error=enfant_non_trouve');
    exit;
}

global $MONTHS;

// Créer la table d'archives si elle n'existe pas
try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS tax_declarations_archive (
            id INT AUTO_INCREMENT PRIMARY KEY,
            child_id INT NOT NULL,
            user_id INT NOT NULL,
            child_name VARCHAR(255) NOT NULL,
            declaration_year YEAR NOT NULL,
            archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            
            total_net_salary DECIMAL(10,2) DEFAULT 0,
            total_benefits DECIMAL(10,2) DEFAULT 0,
            total_days_8h DECIMAL(10,2) DEFAULT 0,
            total_hours_less_8h DECIMAL(10,2) DEFAULT 0,
            total_income DECIMAL(10,2) DEFAULT 0,
            total_deductions DECIMAL(10,2) DEFAULT 0,
            taxable_amount DECIMAL(10,2) DEFAULT 0,
            
            monthly_data TEXT,
            notes TEXT,
            
            INDEX idx_child_year (child_id, declaration_year),
            INDEX idx_user_archived (user_id, archived_at),
            FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
} catch (Exception $e) {
    error_log("Erreur création table archive: " . $e->getMessage());
}

$success = '';
$error = '';

// Traitement de l'archivage
if ($_POST['action'] ?? '' === 'save_declaration') {
    $year = (int)($_POST['year'] ?? date('Y'));
    $notes = sanitizeInput($_POST['notes'] ?? '');
    
    try {
        $db->beginTransaction();
        
        // Récupérer les données fiscales actuelles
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
        
        // Vérifier si une archive existe déjà pour cette année
        $stmt = $db->prepare("SELECT id FROM tax_declarations_archive WHERE child_id = ? AND declaration_year = ?");
        $stmt->execute([$childId, $year]);
        $existingArchive = $stmt->fetch();
        
        if ($existingArchive) {
            // Mettre à jour l'archive existante
            $stmt = $db->prepare("
                UPDATE tax_declarations_archive 
                SET total_net_salary = ?, total_benefits = ?, total_days_8h = ?, 
                    total_hours_less_8h = ?, total_income = ?, total_deductions = ?, 
                    taxable_amount = ?, monthly_data = ?, notes = ?, archived_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([
                $totalSalary, $totalBenefits, $totalDays8h, $totalHoursLess8h,
                $totalIncome, $totalDeductions, $taxableAmount,
                json_encode($taxData), $notes, $existingArchive['id']
            ]);
            $success = "Déclaration $year mise à jour dans les archives !";
        } else {
            // Créer une nouvelle archive
            $stmt = $db->prepare("
                INSERT INTO tax_declarations_archive 
                (child_id, user_id, child_name, declaration_year, total_net_salary, 
                 total_benefits, total_days_8h, total_hours_less_8h, total_income, 
                 total_deductions, taxable_amount, monthly_data, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $childId, $user['id'], $child['name'], $year, $totalSalary,
                $totalBenefits, $totalDays8h, $totalHoursLess8h, $totalIncome,
                $totalDeductions, $taxableAmount, json_encode($taxData), $notes
            ]);
            $success = "Déclaration $year archivée avec succès !";
        }
        
        $db->commit();
        
        // Rediriger vers les archives après 2 secondes
        header("refresh:2;url=archives.php?child_id=$childId");
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Erreur archivage déclaration: " . $e->getMessage());
        $error = 'Erreur lors de l\'archivage de la déclaration';
    }
}

// Récupérer les données fiscales actuelles pour l'aperçu
$stmt = $db->prepare("SELECT * FROM tax_data WHERE child_id = ? ORDER BY id");
$stmt->execute([$childId]);
$taxDataArray = $stmt->fetchAll(PDO::FETCH_ASSOC);

$taxData = [];
foreach ($taxDataArray as $data) {
    $taxData[$data['month_name']] = $data;
}

// Calculer les totaux actuels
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

// Vérifier les archives existantes
$stmt = $db->prepare("
    SELECT declaration_year, archived_at, taxable_amount 
    FROM tax_declarations_archive 
    WHERE child_id = ? 
    ORDER BY declaration_year DESC 
    LIMIT 5
");
$stmt->execute([$childId]);
$existingArchives = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Archiver la déclaration - <?= htmlspecialchars($child['name']) ?></title>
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

        .card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
        }

        .card-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 20px;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .summary-item {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
        }

        .summary-value {
            font-size: 24px;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 5px;
        }

        .summary-label {
            font-size: 14px;
            color: #64748b;
        }

        .taxable-highlight {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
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
        .form-select,
        .form-textarea {
            padding: 16px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #fafafa;
        }

        .form-textarea {
            resize: vertical;
            min-height: 100px;
            font-family: inherit;
        }

        .form-input:focus,
        .form-select:focus,
        .form-textarea:focus {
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

        .archive-list {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
        }

        .archive-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .archive-item:last-child {
            border-bottom: none;
        }

        .archive-year {
            font-weight: 600;
            color: #1a202c;
        }

        .archive-amount {
            color: #059669;
            font-weight: 600;
        }

        .archive-date {
            font-size: 13px;
            color: #64748b;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
            }
            
            .container {
                padding: 20px 15px;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .summary-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- En-tête -->
    <header class="header">
        <div class="header-content">
            <div class="logo">📁 Archiver Déclaration</div>
            <div class="header-actions">
                <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="back-btn">
                    ← Retour à la déclaration
                </a>
                <a href="archives.php?child_id=<?= $child['id'] ?>" class="back-btn" style="border-color: #10b981; color: #10b981;">
                    📚 Voir les archives
                </a>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- En-tête de page -->
        <div class="page-header">
            <h1 class="page-title">📁 Archiver la déclaration</h1>
            <p class="page-subtitle">Sauvegardez la déclaration fiscale de <?= htmlspecialchars($child['name']) ?></p>
        </div>

        <?php if ($success): ?>
            <div class="alert success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Résumé de la déclaration actuelle -->
        <div class="card">
            <div class="card-title">📊 Résumé de la déclaration actuelle</div>
            
            <div class="summary-grid">
                <div class="summary-item">
                    <div class="summary-value"><?= formatCurrency($totalSalary) ?></div>
                    <div class="summary-label">Salaires nets imposables</div>
                </div>
                <div class="summary-item">
                    <div class="summary-value"><?= formatCurrency($totalBenefits) ?></div>
                    <div class="summary-label">Avantages en nature</div>
                </div>
                <div class="summary-item">
                    <div class="summary-value"><?= formatCurrency($totalDeductions) ?></div>
                    <div class="summary-label">Total abattements</div>
                </div>
                <div class="summary-item taxable-highlight">
                    <div class="summary-value"><?= formatCurrency($taxableAmount) ?></div>
                    <div class="summary-label">Montant imposable</div>
                </div>
            </div>
        </div>

        <!-- Formulaire d'archivage -->
        <div class="card">
            <div class="card-title">💾 Paramètres d'archivage</div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="save_declaration">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">📅 Année de déclaration *</label>
                        <select name="year" class="form-select" required>
                            <?php for($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                                <option value="<?= $y ?>" <?= $y == date('Y') ? 'selected' : '' ?>>
                                    <?= $y ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">📝 Notes (optionnel)</label>
                        <textarea name="notes" class="form-textarea" 
                                  placeholder="Notes sur cette déclaration (ex: changements, particularités...)"></textarea>
                    </div>
                </div>
                
                <div style="text-align: center; margin-top: 30px;">
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Êtes-vous sûr de vouloir archiver cette déclaration ?')">
                        💾 Archiver la déclaration
                    </button>
                    <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="btn btn-success">
                        📊 Retour à la déclaration
                    </a>
                </div>
            </form>
        </div>

        <!-- Archives existantes -->
        <?php if (!empty($existingArchives)): ?>
        <div class="card">
            <div class="card-title">📚 Archives existantes</div>
            
            <div class="archive-list">
                <?php foreach ($existingArchives as $archive): ?>
                <div class="archive-item">
                    <div>
                        <div class="archive-year">Déclaration <?= $archive['declaration_year'] ?></div>
                        <div class="archive-date">Archivée le <?= date('d/m/Y à H:i', strtotime($archive['archived_at'])) ?></div>
                    </div>
                    <div class="archive-amount"><?= formatCurrency($archive['taxable_amount']) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div style="text-align: center; margin-top: 20px;">
                <a href="archives.php?child_id=<?= $child['id'] ?>" class="btn btn-success">
                    📚 Voir toutes les archives
                </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Information -->
        <div class="card" style="background: #fffbeb; border-left: 5px solid #f59e0b;">
            <div class="card-title" style="color: #92400e;">💡 Information importante</div>
            <div style="color: #92400e;">
                <strong>L'archivage permet de :</strong><br>
                • Conserver un historique de vos déclarations fiscales<br>
                • Comparer les années précédentes<br>
                • Générer des rapports annuels<br>
                • Sauvegarder les données avant modifications<br><br>
                
                <strong>Note :</strong> Si une archive existe déjà pour cette année, elle sera mise à jour avec les données actuelles.
            </div>
        </div>
    </div>
</body>
</html>