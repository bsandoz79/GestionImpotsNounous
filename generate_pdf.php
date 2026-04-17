<?php
require_once 'config.php';
require_once 'vendor/autoload.php'; // Pour TCPDF ou FPDF

use TCPDF;

requireLogin();

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();

$childId = (int) ($_GET['child_id'] ?? 0);

// Vérifier que l'enfant appartient à l'utilisateur
$stmt = $db->prepare("SELECT * FROM children WHERE id = ? AND user_id = ?");
$stmt->execute([$childId, $user['id']]);
$child = $stmt->fetch();

if (!$child) {
    header('Location: dashboard.php');
    exit;
}

global $MONTHS;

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

// Créer le PDF
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// Information du document
$pdf->SetCreator('Gestion Assistante Maternelle');
$pdf->SetAuthor($user['name']);
$pdf->SetTitle('Déclaration fiscale - ' . $child['name']);

// Supprimer l'en-tête et le pied de page par défaut
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

// Ajouter une page
$pdf->AddPage();

// Police
$pdf->SetFont('helvetica', '', 12);

// Titre
$pdf->SetFont('helvetica', 'B', 18);
$pdf->Cell(0, 10, 'DÉCLARATION DE REVENUS - ANNÉE ' . date('Y'), 0, 1, 'C');
$pdf->Ln(5);

// Informations de l'assistante maternelle
$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 8, 'Informations de l\'assistante maternelle', 0, 1);
$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(0, 6, 'Nom : ' . $user['name'], 0, 1);
$pdf->Cell(0, 6, 'Profession : Assistante maternelle', 0, 1);
if (!empty($user['agreement_number'])) {
    $pdf->Cell(0, 6, 'N° d\'agrément : ' . $user['agreement_number'], 0, 1);
}
$pdf->Ln(5);

// Informations de l'enfant
$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 8, 'Informations du contrat', 0, 1);
$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(0, 6, 'Enfant : ' . $child['name'], 0, 1);
$pdf->Cell(0, 6, 'Âge : ' . $child['age'] . ' ans', 0, 1);
$pdf->Cell(0, 6, 'Taux horaire brut : ' . number_format($child['hourly_rate'], 2, ',', ' ') . ' €', 0, 1);
$pdf->Cell(0, 6, 'Heures par semaine : ' . $child['hours_per_week'] . 'h', 0, 1);
$pdf->Ln(10);

// Tableau des données mensuelles
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'Détail mensuel des revenus et abattements', 0, 1);
$pdf->Ln(3);

// En-têtes du tableau
$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetFillColor(240, 240, 240);
$pdf->Cell(35, 8, 'Mois', 1, 0, 'C', true);
$pdf->Cell(30, 8, 'Salaire net (€)', 1, 0, 'C', true);
$pdf->Cell(30, 8, 'Avantages (€)', 1, 0, 'C', true);
$pdf->Cell(25, 8, 'Jours ≥8h', 1, 0, 'C', true);
$pdf->Cell(25, 8, 'Heures <8h', 1, 0, 'C', true);
$pdf->Cell(25, 8, 'SMIC x3 (€)', 1, 1, 'C', true);

// Données du tableau
$pdf->SetFont('helvetica', '', 8);
$pdf->SetFillColor(255, 255, 255);

foreach ($MONTHS as $month) {
    $monthData = $taxData[$month] ?? ['net_salary' => 0, 'benefits' => 0, 'days_8h' => 0, 'hours_less_8h' => 0, 'smic_rate' => SMIC_HOURLY * 3];

    $pdf->Cell(35, 6, $month, 1, 0, 'L');
    $pdf->Cell(30, 6, number_format($monthData['net_salary'], 2, ',', ' '), 1, 0, 'R');
    $pdf->Cell(30, 6, number_format($monthData['benefits'], 2, ',', ' '), 1, 0, 'R');
    $pdf->Cell(25, 6, $monthData['days_8h'], 1, 0, 'C');
    $pdf->Cell(25, 6, number_format($monthData['hours_less_8h'], 1, ',', ' '), 1, 0, 'C');
    $pdf->Cell(25, 6, number_format($monthData['smic_rate'], 2, ',', ' '), 1, 1, 'R');
}

$pdf->Ln(10);

// Récapitulatif des calculs
$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 8, 'RÉCAPITULATIF DES CALCULS', 0, 1);
$pdf->Ln(5);

$pdf->SetFont('helvetica', '', 12);
$pdf->Cell(100, 8, 'Total des salaires nets imposables :', 0, 0);
$pdf->Cell(50, 8, number_format($totalSalary, 2, ',', ' ') . ' €', 0, 1, 'R');

$pdf->Cell(100, 8, 'Total des avantages en nature :', 0, 0);
$pdf->Cell(50, 8, number_format($totalBenefits, 2, ',', ' ') . ' €', 0, 1, 'R');

$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(100, 8, 'TOTAL DES REVENUS :', 0, 0);
$pdf->Cell(50, 8, number_format($totalIncome, 2, ',', ' ') . ' €', 0, 1, 'R');

$pdf->Ln(5);

$pdf->SetFont('helvetica', '', 12);
$pdf->Cell(100, 8, 'Abattement jours ≥8h :', 0, 0);
$pdf->Cell(50, 8, number_format($totalDays8h, 2, ',', ' ') . ' €', 0, 1, 'R');

$pdf->Cell(100, 8, 'Abattement heures <8h :', 0, 0);
$pdf->Cell(50, 8, number_format($totalHoursLess8h, 2, ',', ' ') . ' €', 0, 1, 'R');

$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(100, 8, 'TOTAL DES ABATTEMENTS :', 0, 0);
$pdf->Cell(50, 8, number_format($totalDeductions, 2, ',', ' ') . ' €', 0, 1, 'R');

$pdf->Ln(10);

// Montant final à déclarer
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetFillColor(200, 255, 200);
$pdf->Cell(0, 12, 'MONTANT À DÉCLARER AUX IMPÔTS : ' . number_format($taxableAmount, 2, ',', ' ') . ' €', 1, 1, 'C', true);

$pdf->Ln(5);

// Calcul détaillé
$pdf->SetFont('helvetica', 'I', 10);
$pdf->Cell(0, 6, 'Calcul : (' . number_format($totalIncome, 2, ',', ' ') . ' € - ' . number_format($totalDeductions, 2, ',', ' ') . ' €) = ' . number_format($taxableAmount, 2, ',', ' ') . ' €', 0, 1, 'C');

$pdf->Ln(10);

// Notes explicatives
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'NOTES EXPLICATIVES', 0, 1);
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(0, 6, '• Le SMIC horaire brut pour ' . date('Y') . ' est de ' . number_format(SMIC_HOURLY, 2, ',', ' ') . ' €', 0, 1);
$pdf->Cell(0, 6, '• L\'abattement est calculé sur la base de SMIC x3 = ' . number_format(SMIC_HOURLY * 3, 2, ',', ' ') . ' €', 0, 1);
$pdf->Cell(0, 6, '• Les jours d\'accueil ≥8h sont multipliés par ce montant', 0, 1);
$pdf->Cell(0, 6, '• Les heures d\'accueil <8h sont multipliées par ce montant puis divisées par 8', 0, 1);
$pdf->Cell(0, 6, '• L\'abattement fiscal permet de réduire le montant imposable', 0, 1);

$pdf->Ln(10);

// Pied de page
$pdf->SetFont('helvetica', 'I', 9);
$pdf->Cell(0, 6, 'Document généré le ' . date('d/m/Y à H:i'), 0, 1, 'C');
$pdf->Cell(0, 6, 'par l\'application Gestion Assistante Maternelle', 0, 1, 'C');

// Sortie du PDF
$filename = 'Declaration_' . str_replace(' ', '_', $child['name']) . '_' . date('Y') . '.pdf';
$pdf->Output($filename, 'D');
?>