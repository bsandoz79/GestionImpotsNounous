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

$error = '';
$success = '';

// Traitement de la suppression d'archive
if ($_POST['action'] ?? '' === 'delete_archive') {
    $archiveId = (int)($_POST['archive_id'] ?? 0);
    
    try {
        $stmt = $db->prepare("DELETE FROM tax_declarations_archive WHERE id = ? AND child_id = ? AND user_id = ?");
        if ($stmt->execute([$archiveId, $childId, $user['id']])) {
            $success = 'Archive supprimée avec succès !';
        } else {
            $error = 'Archive non trouvée ou accès non autorisé';
        }
    } catch (Exception $e) {
        error_log("Erreur suppression archive: " . $e->getMessage());
        $error = 'Erreur lors de la suppression de l\'archive';
    }
}

// Récupérer toutes les archives pour cet enfant
$stmt = $db->prepare("
    SELECT * FROM tax_declarations_archive 
    WHERE child_id = ? AND user_id = ? 
    ORDER BY declaration_year DESC, archived_at DESC
");
$stmt->execute([$childId, $user['id']]);
$archives = $stmt->fetchAll();

// Récupérer les statistiques
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_archives,
        MIN(declaration_year) as first_year,
        MAX(declaration_year) as last_year,
        AVG(taxable_amount) as avg_taxable,
        MAX(taxable_amount) as max_taxable,
        MIN(taxable_amount) as min_taxable
    FROM tax_declarations_archive 
    WHERE child_id = ? AND user_id = ?
");
$stmt->execute([$childId, $user['id']]);
$stats = $stmt->fetch();

global $MONTHS;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Archives - <?= htmlspecialchars($child['name']) ?></title>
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stat-icon {
            font-size: 40px;
            margin-bottom: 15px;
        }

        .stat-title {
            font-size: 16px;
            font-weight: 600;
            color: #64748b;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1a202c;
        }

        .archives-container {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.05);
        }

        .archives-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
        }

        .archives-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .archives-subtitle {
            opacity: 0.9;
            font-size: 16px;
        }

        .archives-list {
            padding: 0;
        }

        .archive-item {
            border-bottom: 1px solid #f1f5f9;
            padding: 30px;
            transition: all 0.3s ease;
            position: relative;
        }

        .archive-item:hover {
            background: #f8fafc;
        }

        .archive-item:last-child {
            border-bottom: none;
        }

        .archive-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        .archive-year {
            font-size: 28px;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .archive-date {
            text-align: right;
            color: #64748b;
            font-size: 14px;
        }

        .archive-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .summary-box {
            background: #f8fafc;
            border-radius: 12px;
            padding: 15px;
            text-align: center;
        }

        .summary-amount {
            font-size: 20px;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 5px;
        }

        .summary-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 500;
        }

        .taxable-box {
            background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
            color: white;
        }

        .archive-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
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
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .notes-section {
            margin-top: 15px;
            padding: 15px;
            background: #fffbeb;
            border-radius: 10px;
            border-left: 4px solid #f59e0b;
        }

        .notes-title {
            font-weight: 600;
            color: #92400e;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .notes-content {
            color: #92400e;
            font-size: 14px;
            line-height: 1.5;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }

        .empty-icon {
            font-size: 64px;
            margin-bottom: 20px;
        }

        .empty-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 10px;
            color: #1a202c;
        }

        .empty-subtitle {
            font-size: 16px;
            margin-bottom: 30px;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
        }

        .modal-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }

        .modal-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 20px;
            color: #1a202c;
        }

        .monthly-data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .monthly-data-table th,
        .monthly-data-table td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
            font-size: 13px;
        }

        .monthly-data-table th {
            background: #f8fafc;
            font-weight: 600;
            color: #374151;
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

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
            }
            
            .container {
                padding: 20px 15px;
            }
            
            .archive-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .archive-summary {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .archive-actions {
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- En-tête -->
    <header class="header">
        <div class="header-content">
            <div class="logo">📚 Archives Fiscales</div>
            <div class="header-actions">
                <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="back-btn">
                    ← Retour à la déclaration
                </a>
                <a href="dashboard.php" class="back-btn" style="border-color: #10b981; color: #10b981;">
                    🏠 Tableau de bord
                </a>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- En-tête de page -->
        <div class="page-header">
            <h1 class="page-title">📚 Archives fiscales - <?= htmlspecialchars($child['name']) ?></h1>
            
            <div class="child-info">
                <div class="info-item">
                    <div class="info-value"><?= $child['age'] ?> ans</div>
                    <div class="info-label">Âge</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= formatCurrency($child['net_annual_salary']) ?></div>
                    <div class="info-label">Revenus annuels</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= $child['hours_per_week'] ?>h</div>
                    <div class="info-label">Heures/semaine</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= date('m/Y', strtotime($child['created_at'])) ?></div>
                    <div class="info-label">Contrat depuis</div>
                </div>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Statistiques -->
        <?php if ($stats['total_archives'] > 0): ?>
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">📊</div>
                <div class="stat-title">Total archives</div>
                <div class="stat-value"><?= $stats['total_archives'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📅</div>
                <div class="stat-title">Période couverte</div>
                <div class="stat-value"><?= $stats['first_year'] ?> - <?= $stats['last_year'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">💰</div>
                <div class="stat-title">Moyenne imposable</div>
                <div class="stat-value"><?= formatCurrency($stats['avg_taxable']) ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📈</div>
                <div class="stat-title">Maximum imposable</div>
                <div class="stat-value"><?= formatCurrency($stats['max_taxable']) ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Liste des archives -->
        <div class="archives-container">
            <div class="archives-header">
                <div class="archives-title">📋 Historique des déclarations</div>
                <div class="archives-subtitle">Consultez et gérez vos déclarations fiscales archivées</div>
            </div>
            
            <div class="archives-list">
                <?php if (empty($archives)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">📁</div>
                        <div class="empty-title">Aucune archive trouvée</div>
                        <div class="empty-subtitle">Commencez par archiver votre première déclaration fiscale</div>
                        <a href="save_declaration.php?child_id=<?= $child['id'] ?>" class="btn btn-primary" style="margin-top: 20px;">
                            📁 Archiver la déclaration actuelle
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($archives as $archive): ?>
                        <div class="archive-item">
                            <div class="archive-header">
                                <div class="archive-year">
                                    📋 Déclaration <?= $archive['declaration_year'] ?>
                                </div>
                                <div class="archive-date">
                                    Archivée le <?= date('d/m/Y à H:i', strtotime($archive['archived_at'])) ?>
                                </div>
                            </div>
                            
                            <div class="archive-summary">
                                <div class="summary-box">
                                    <div class="summary-amount"><?= formatCurrency($archive['total_net_salary']) ?></div>
                                    <div class="summary-label">Salaires nets</div>
                                </div>
                                <div class="summary-box">
                                    <div class="summary-amount"><?= formatCurrency($archive['total_benefits']) ?></div>
                                    <div class="summary-label">Avantages</div>
                                </div>
                                <div class="summary-box">
                                    <div class="summary-amount"><?= formatCurrency($archive['total_deductions']) ?></div>
                                    <div class="summary-label">Abattements</div>
                                </div>
                                <div class="summary-box taxable-box">
                                    <div class="summary-amount"><?= formatCurrency($archive['taxable_amount']) ?></div>
                                    <div class="summary-label">Montant imposable</div>
                                </div>
                            </div>
                            
                            <?php if (!empty($archive['notes'])): ?>
                            <div class="notes-section">
                                <div class="notes-title">📝 Notes</div>
                                <div class="notes-content"><?= nl2br(htmlspecialchars($archive['notes'])) ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="archive-actions">
                                <button onclick="showDetails(<?= $archive['id'] ?>, <?= htmlspecialchars(json_encode($archive['monthly_data']), ENT_QUOTES, 'UTF-8') ?>)" class="btn btn-primary">
                                    👁️ Voir détails
                                </button>
                                <a href="generate_pdf_fpdf.php?child_id=<?= $child['id'] ?>&archive_id=<?= $archive['id'] ?>" class="btn btn-success" target="_blank">
                                    📄 Télécharger PDF
                                </a>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette archive ?')">
                                    <input type="hidden" name="action" value="delete_archive">
                                    <input type="hidden" name="archive_id" value="<?= $archive['id'] ?>">
                                    <button type="submit" class="btn btn-danger">
                                        🗑️ Supprimer
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Actions générales -->
        <?php if (!empty($archives)): ?>
        <div style="text-align: center; margin-top: 30px;">
            <a href="save_declaration.php?child_id=<?= $child['id'] ?>" class="btn btn-primary" style="padding: 15px 30px; font-size: 16px;">
                📁 Archiver la déclaration actuelle
            </a>
            <a href="tax_declaration.php?child_id=<?= $child['id'] ?>" class="btn btn-success" style="padding: 15px 30px; font-size: 16px;">
                📊 Retour à la déclaration
            </a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal pour les détails -->
    <div id="detailsModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 class="modal-title">📋 Détails de la déclaration</h3>
                <button onclick="closeModal()" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
            </div>
            <div id="modalContent">
                <!-- Contenu chargé dynamiquement -->
            </div>
        </div>
    </div>

    <script>
        function showDetails(archiveId, monthlyData) {
            try {
                const data = JSON.parse(monthlyData);
                let content = '<table class="monthly-data-table">';
                content += '<thead><tr><th>Mois</th><th>Salaire net</th><th>Avantages</th><th>Jours ≥8h</th><th>Heures <8h</th><th>SMIC x3</th></tr></thead>';
                content += '<tbody>';
                
                const months = <?= json_encode($MONTHS) ?>;
                
                months.forEach(month => {
                    if (data[month]) {
                        const monthData = data[month];
                        content += `<tr>
                            <td><strong>${month}</strong></td>
                            <td>${formatCurrency(parseFloat(monthData.net_salary || 0))}</td>
                            <td>${formatCurrency(parseFloat(monthData.benefits || 0))}</td>
                            <td>${monthData.days_8h || 0}</td>
                            <td>${monthData.hours_less_8h || 0}</td>
                            <td>${formatCurrency(parseFloat(monthData.smic_rate || 0))}</td>
                        </tr>`;
                    }
                });
                
                content += '</tbody></table>';
                
                // Ajouter les totaux en bas
                content += '<div style="margin-top: 20px; padding: 15px; background: #f8fafc; border-radius: 10px;">';
                content += '<h4 style="margin-bottom: 10px;">📊 Résumé</h4>';
                
                let totalSalary = 0, totalBenefits = 0, totalDays8h = 0, totalHoursLess8h = 0;
                
                months.forEach(month => {
                    if (data[month]) {
                        const monthData = data[month];
                        totalSalary += parseFloat(monthData.net_salary || 0);
                        totalBenefits += parseFloat(monthData.benefits || 0);
                        totalDays8h += parseFloat(monthData.days_8h || 0) * parseFloat(monthData.smic_rate || 0);
                        totalHoursLess8h += (parseFloat(monthData.hours_less_8h || 0) * parseFloat(monthData.smic_rate || 0)) / 8;
                    }
                });
                
                const totalIncome = totalSalary + totalBenefits;
                const totalDeductions = totalDays8h + totalHoursLess8h;
                const taxableAmount = Math.max(0, totalIncome - totalDeductions);
                
                content += `<div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">`;
                content += `<div><strong>Total revenus:</strong> ${formatCurrency(totalIncome)}</div>`;
                content += `<div><strong>Total abattements:</strong> ${formatCurrency(totalDeductions)}</div>`;
                content += `</div>`;
                content += `<div style="margin-top: 10px; padding: 10px; background: #8b5cf6; color: white; border-radius: 8px; text-align: center;">`;
                content += `<strong>Montant imposable: ${formatCurrency(taxableAmount)}</strong>`;
                content += `</div>`;
                content += '</div>';
                
                document.getElementById('modalContent').innerHTML = content;
                document.getElementById('detailsModal').style.display = 'block';
                
            } catch (e) {
                alert('Erreur lors du chargement des détails: ' + e.message);
                console.error('Erreur parsing JSON:', e);
                console.log('Données reçues:', monthlyData);
            }
        }

        function closeModal() {
            document.getElementById('detailsModal').style.display = 'none';
        }

        function formatCurrency(amount) {
            return new Intl.NumberFormat('fr-FR', {
                style: 'currency',
                currency: 'EUR'
            }).format(amount);
        }

        // Fermer la modal en cliquant à l'extérieur
        window.onclick = function(event) {
            const modal = document.getElementById('detailsModal');
            if (event.target === modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>