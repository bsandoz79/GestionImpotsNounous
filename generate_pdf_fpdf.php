<?php
require_once 'config.php';

// Téléchargez FPDF depuis http://www.fpdf.org/
// Copiez le fichier fpdf.php dans votre dossier de projet
require_once 'fpdf186/fpdf.php';

requireLogin();

$user = getCurrentUser();
$db = Database::getInstance()->getConnection();

$childId = (int)($_GET['child_id'] ?? 0);
$archiveId = (int)($_GET['archive_id'] ?? 0);

global $MONTHS;

// Si c'est une archive, récupérer les données archivées
if ($archiveId > 0) {
    // Récupérer l'archive
    $stmt = $db->prepare("
        SELECT a.*, c.name as child_name, c.age, c.hourly_rate, c.hours_per_week, c.weeks_per_year, c.days_per_week
        FROM tax_declarations_archive a
        JOIN children c ON a.child_id = c.id
        WHERE a.id = ? AND a.user_id = ?
    ");
    $stmt->execute([$archiveId, $user['id']]);
    $archive = $stmt->fetch();
    
    if (!$archive) {
        header('Location: dashboard.php?error=archive_non_trouve');
        exit;
    }
    
    $child = [
        'name' => $archive['child_name'],
        'age' => $archive['age'],
        'hourly_rate' => $archive['hourly_rate'],
        'hours_per_week' => $archive['hours_per_week'],
        'weeks_per_year' => $archive['weeks_per_year'],
        'days_per_week' => $archive['days_per_week']
    ];
    
    // Décoder les données mensuelles archivées
    $monthlyDataFromArchive = json_decode($archive['monthly_data'], true);
    
    // Organiser les données par mois pour la génération PDF
    $taxData = [];
    foreach ($MONTHS as $month) {
        if (isset($monthlyDataFromArchive[$month])) {
            $taxData[$month] = $monthlyDataFromArchive[$month];
        } else {
            $taxData[$month] = [
                'net_salary' => 0,
                'benefits' => 0,
                'days_8h' => 0,
                'hours_less_8h' => 0,
                'smic_rate' => SMIC_HOURLY * 3
            ];
        }
    }
    
    // Utiliser les totaux précalculés de l'archive
    $totalSalary = $archive['total_net_salary'];
    $totalBenefits = $archive['total_benefits'];
    $totalDays8h = $archive['total_days_8h'];
    $totalHoursLess8h = $archive['total_hours_less_8h'];
    $totalIncome = $archive['total_income'];
    $totalDeductions = $archive['total_deductions'];
    $taxableAmount = $archive['taxable_amount'];
    
    // Titre du PDF pour archive
    $pdfTitle = 'DÉCLARATION DE REVENUS ARCHIVÉE - ANNÉE ' . $archive['declaration_year'];
    $isArchive = true;
    
} else {
    // Code existant pour les données actuelles
    $stmt = $db->prepare("SELECT * FROM children WHERE id = ? AND user_id = ?");
    $stmt->execute([$childId, $user['id']]);
    $child = $stmt->fetch();
    
    if (!$child) {
        header('Location: dashboard.php?error=enfant_non_trouve');
        exit;
    }
    
    // Récupérer les données fiscales actuelles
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
    
    // Titre du PDF pour données actuelles
    $pdfTitle = 'DÉCLARATION DE REVENUS - ANNÉE ' . date('Y');
    $isArchive = false;
}

// Fonction pour convertir UTF-8 vers ISO-8859-1 pour FPDF
function utf8_to_iso($text) {
    return iconv('UTF-8', 'ISO-8859-1//IGNORE', $text);
}

// Créer le PDF
$pdf = new FPDF();
$pdf->AddPage();

// Titre
$pdf->SetFont('Arial', 'B', 18);
$pdf->Cell(0, 10, utf8_to_iso($pdfTitle), 0, 1, 'C');
$pdf->Ln(5);

// Si c'est une archive, ajouter les infos d'archivage
if ($isArchive) {
    $pdf->SetFont('Arial', 'I', 10);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 5, utf8_to_iso('Archive générée le: ' . date('d/m/Y à H:i', strtotime($archive['archived_at']))), 0, 1, 'C');
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(3);
}

// Informations de l'assistante maternelle
$pdf->SetFont('Arial', 'B', 14);
$pdf->Cell(0, 8, utf8_to_iso('Informations de l\'assistante maternelle'), 0, 1);
$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 6, utf8_to_iso('Nom : ' . $user['name']), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('Profession : Assistante maternelle'), 0, 1);
if (!empty($user['agreement_number'])) {
    $pdf->Cell(0, 6, utf8_to_iso('N° d\'agrément : ' . $user['agreement_number']), 0, 1);
}
$pdf->Ln(5);

// Informations de l'enfant
$pdf->SetFont('Arial', 'B', 14);
$pdf->Cell(0, 8, utf8_to_iso('Informations du contrat'), 0, 1);
$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 6, utf8_to_iso('Enfant : ' . $child['name']), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('Âge : ' . $child['age'] . ' ans'), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('Taux horaire brut : ' . number_format($child['hourly_rate'], 2, ',', ' ') . ' €'), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('Heures par semaine : ' . $child['hours_per_week'] . 'h'), 0, 1);
$pdf->Ln(10);

// Tableau des données mensuelles
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 8, utf8_to_iso('Détail mensuel des revenus et abattements'), 0, 1);
$pdf->Ln(3);

// En-têtes du tableau
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetFillColor(240, 240, 240);
$pdf->Cell(35, 8, utf8_to_iso('Mois'), 1, 0, 'C', true);
$pdf->Cell(30, 8, utf8_to_iso('Salaire net (€)'), 1, 0, 'C', true);
$pdf->Cell(30, 8, utf8_to_iso('Avantages (€)'), 1, 0, 'C', true);
$pdf->Cell(25, 8, utf8_to_iso('Jours ≥8h'), 1, 0, 'C', true);
$pdf->Cell(25, 8, utf8_to_iso('Heures <8h'), 1, 0, 'C', true);
$pdf->Cell(25, 8, utf8_to_iso('SMIC x3 (€)'), 1, 1, 'C', true);

// Données du tableau
$pdf->SetFont('Arial', '', 8);
$pdf->SetFillColor(255, 255, 255);

foreach ($MONTHS as $month) {
    $monthData = $taxData[$month] ?? ['net_salary' => 0, 'benefits' => 0, 'days_8h' => 0, 'hours_less_8h' => 0, 'smic_rate' => SMIC_HOURLY * 3];
    
    $pdf->Cell(35, 6, utf8_to_iso($month), 1, 0, 'L');
    $pdf->Cell(30, 6, number_format($monthData['net_salary'], 2, ',', ' '), 1, 0, 'R');
    $pdf->Cell(30, 6, number_format($monthData['benefits'], 2, ',', ' '), 1, 0, 'R');
    $pdf->Cell(25, 6, $monthData['days_8h'], 1, 0, 'C');
    $pdf->Cell(25, 6, number_format($monthData['hours_less_8h'], 1, ',', ' '), 1, 0, 'C');
    $pdf->Cell(25, 6, number_format($monthData['smic_rate'], 2, ',', ' '), 1, 1, 'R');
}

$pdf->Ln(10);

// Récapitulatif des calculs
$pdf->SetFont('Arial', 'B', 14);
$pdf->Cell(0, 8, utf8_to_iso('RÉCAPITULATIF DES CALCULS'), 0, 1);
$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);
$pdf->Cell(100, 8, utf8_to_iso('Total des salaires nets imposables :'), 0, 0);
$pdf->Cell(50, 8, number_format($totalSalary, 2, ',', ' ') . ' ' . utf8_to_iso('€'), 0, 1, 'R');

$pdf->Cell(100, 8, utf8_to_iso('Total des avantages en nature :'), 0, 0);
$pdf->Cell(50, 8, number_format($totalBenefits, 2, ',', ' ') . ' ' . utf8_to_iso('€'), 0, 1, 'R');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(100, 8, utf8_to_iso('TOTAL DES REVENUS :'), 0, 0);
$pdf->Cell(50, 8, number_format($totalIncome, 2, ',', ' ') . ' ' . utf8_to_iso('€'), 0, 1, 'R');

$pdf->Ln(5);

$pdf->SetFont('Arial', '', 12);
$pdf->Cell(100, 8, utf8_to_iso('Abattement jours ≥8h :'), 0, 0);
$pdf->Cell(50, 8, number_format($totalDays8h, 2, ',', ' ') . ' ' . utf8_to_iso('€'), 0, 1, 'R');

$pdf->Cell(100, 8, utf8_to_iso('Abattement heures <8h :'), 0, 0);
$pdf->Cell(50, 8, number_format($totalHoursLess8h, 2, ',', ' ') . ' ' . utf8_to_iso('€'), 0, 1, 'R');

$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(100, 8, utf8_to_iso('TOTAL DES ABATTEMENTS :'), 0, 0);
$pdf->Cell(50, 8, number_format($totalDeductions, 2, ',', ' ') . ' ' . utf8_to_iso('€'), 0, 1, 'R');

$pdf->Ln(10);

// Montant final à déclarer
$pdf->SetFont('Arial', 'B', 16);
$pdf->SetFillColor(200, 255, 200);
$pdf->Cell(0, 12, utf8_to_iso('MONTANT À DÉCLARER AUX IMPÔTS : ' . number_format($taxableAmount, 2, ',', ' ') . ' €'), 1, 1, 'C', true);

$pdf->Ln(5);

// Calcul détaillé
$pdf->SetFont('Arial', 'I', 10);
$pdf->Cell(0, 6, utf8_to_iso('Calcul : (' . number_format($totalIncome, 2, ',', ' ') . ' € - ' . number_format($totalDeductions, 2, ',', ' ') . ' €) = ' . number_format($taxableAmount, 2, ',', ' ') . ' €'), 0, 1, 'C');

$pdf->Ln(10);

// Notes pour les archives
if ($isArchive && !empty($archive['notes'])) {
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 8, utf8_to_iso('NOTES DE L\'ARCHIVE'), 0, 1);
    $pdf->SetFont('Arial', '', 10);
    $pdf->MultiCell(0, 5, utf8_to_iso($archive['notes']));
    $pdf->Ln(5);
}

// Notes explicatives
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(0, 8, utf8_to_iso('NOTES EXPLICATIVES'), 0, 1);
$pdf->SetFont('Arial', '', 10);

if ($isArchive) {
    $pdf->Cell(0, 6, utf8_to_iso('• Document généré à partir des données archivées'), 0, 1);
    $pdf->Cell(0, 6, utf8_to_iso('• Année de déclaration : ' . $archive['declaration_year']), 0, 1);
} else {
    $pdf->Cell(0, 6, utf8_to_iso('• Le SMIC horaire brut pour ' . date('Y') . ' est de ' . number_format(SMIC_HOURLY, 2, ',', ' ') . ' €'), 0, 1);
}

$pdf->Cell(0, 6, utf8_to_iso('• L\'abattement est calculé sur la base de SMIC x3 = ' . number_format(SMIC_HOURLY * 3, 2, ',', ' ') . ' €'), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('• Les jours d\'accueil ≥8h sont multipliés par ce montant'), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('• Les heures d\'accueil <8h sont multipliées par ce montant puis divisées par 8'), 0, 1);
$pdf->Cell(0, 6, utf8_to_iso('• L\'abattement fiscal permet de réduire le montant imposable'), 0, 1);

$pdf->Ln(10);

// Pied de page
$pdf->SetFont('Arial', 'I', 9);
if ($isArchive) {
    $pdf->Cell(0, 6, utf8_to_iso('Document PDF généré le ' . date('d/m/Y à H:i')), 0, 1, 'C');
    $pdf->Cell(0, 6, utf8_to_iso('à partir de l\'archive du ' . date('d/m/Y', strtotime($archive['archived_at']))), 0, 1, 'C');
} else {
    $pdf->Cell(0, 6, utf8_to_iso('Document généré le ' . date('d/m/Y à H:i')), 0, 1, 'C');
}
$pdf->Cell(0, 6, utf8_to_iso('par l\'application Gestion Assistante Maternelle'), 0, 1, 'C');

// Sortie du PDF
if ($isArchive) {
    $filename = 'Declaration_Archive_' . str_replace(' ', '_', $child['name']) . '_' . $archive['declaration_year'] . '.pdf';
} else {
    $filename = 'Declaration_' . str_replace(' ', '_', $child['name']) . '_' . date('Y') . '.pdf';
}

$pdf->Output('D', $filename);
?>