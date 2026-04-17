
<?php
require_once 'smic_config.php';
// Configuration de la base de données
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3307');
define('DB_NAME', 'gestion_nounou_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// Constantes de calcul
define('NET_COEFFICIENT', 0.78); // Approximation du coefficient net
define('SMIC_HOURLY', 11.88); // SMIC 2025

// Mois de l'année
$MONTHS = [
    'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
    'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
];

// Classe Database (Singleton)
class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        try {
            $this->connection = new PDO(
                "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch (PDOException $e) {
            die('Erreur de connexion à la base de données : ' . $e->getMessage());
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
}

// Démarrer la session une seule fois
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Fonctions utilitaires
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: index.php');
        exit;
    }
}

function getCurrentUser() {
    if (!isLoggedIn()) {
        return false;
    }
    
    try {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if (!$user) {
            // L'utilisateur n'existe plus en base, déconnecter
            session_destroy();
            header('Location: index.php');
            exit;
        }
        
        return $user;
    } catch (Exception $e) {
        error_log("Erreur getCurrentUser: " . $e->getMessage());
        return false;
    }
}

function formatCurrency($amount) {
    return number_format($amount, 2, ',', ' ') . ' €';
}

function calculateTaxableAmount($childId) {
    try {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT * FROM tax_data WHERE child_id = ?");
        $stmt->execute([$childId]);
        $taxDataArray = $stmt->fetchAll();
        
        if (!$taxDataArray) {
            return 0;
        }
        
        $totalSalary = 0;
        $totalBenefits = 0;
        $totalDays8h = 0;
        $totalHoursLess8h = 0;
        
        foreach ($taxDataArray as $data) {
            $totalSalary += $data['net_salary'];
            $totalBenefits += $data['benefits'];
            $totalDays8h += ($data['days_8h'] * $data['smic_rate']);
            $totalHoursLess8h += (($data['hours_less_8h'] * $data['smic_rate']) / 8);
        }
        
        $totalIncome = $totalSalary + $totalBenefits;
        $totalDeductions = $totalDays8h + $totalHoursLess8h;
        
        return max(0, $totalIncome - $totalDeductions);
    } catch (Exception $e) {
        error_log("Erreur calculateTaxableAmount: " . $e->getMessage());
        return 0;
    }
}

?>