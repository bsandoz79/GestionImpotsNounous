# Installation de la Base de Données

Voici toutes les requêtes SQL nécessaires pour initialiser la base de données de l'application "gestion-nounou".

## 1. Création de la base de données

```sql
CREATE DATABASE IF NOT EXISTS `gestion_nounou_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `gestion_nounou_db`;
```

## 2. Création des tables

```sql
-- Table des utilisateurs (assistantes maternelles)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table des enfants (contrats d'accueil)
CREATE TABLE IF NOT EXISTS children (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    age INT,
    age_in_months INT,
    hourly_rate DECIMAL(10,2) NOT NULL,
    hours_per_week INT NOT NULL,
    weeks_per_year INT NOT NULL,
    days_per_week INT NOT NULL,
    start_month INT NOT NULL,
    travel_expenses DECIMAL(10,2) DEFAULT 0,
    gross_annual_salary DECIMAL(10,2),
    net_annual_salary DECIMAL(10,2),
    contract_status VARCHAR(50) DEFAULT 'active',
    contract_end_date DATE NULL,
    termination_reason TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table des données fiscales mensuelles
CREATE TABLE IF NOT EXISTS tax_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    child_id INT NOT NULL,
    month_name VARCHAR(50) NOT NULL,
    smic_rate DECIMAL(10,2) NOT NULL,
    net_salary DECIMAL(10,2) DEFAULT 0,
    benefits DECIMAL(10,2) DEFAULT 0,
    days_8h DECIMAL(10,2) DEFAULT 0,
    hours_less_8h DECIMAL(10,2) DEFAULT 0,
    UNIQUE KEY unique_child_month (child_id, month_name),
    FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
);

-- Table des heures mensuelles travaillées
CREATE TABLE IF NOT EXISTS monthly_hours (
    id INT AUTO_INCREMENT PRIMARY KEY,
    child_id INT NOT NULL,
    user_id INT NOT NULL,
    `year_month` DATE NOT NULL,
    hours_worked INT DEFAULT 0,
    days_worked INT DEFAULT 0,
    km_traveled DECIMAL(10,2) DEFAULT 0,
    meals_provided INT DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_month (child_id, `year_month`),
    FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table d'historique des contrats terminés
CREATE TABLE IF NOT EXISTS contract_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    child_id INT NOT NULL,
    user_id INT NOT NULL,
    start_date DATE,
    end_date DATE,
    hourly_rate DECIMAL(10,2),
    hours_per_week INT,
    meal_allowance DECIMAL(10,2),
    maintenance_allowance DECIMAL(10,2),
    km_allowance_rate DECIMAL(10,3),
    status VARCHAR(50),
    termination_reason TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table des archives de déclarations fiscales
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
);
```
