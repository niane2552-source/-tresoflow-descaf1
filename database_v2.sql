-- ============================================================
-- Script SQL V2 – Ajout tables auth + audit
-- À exécuter dans phpMyAdmin sur tresorerie_db
-- ============================================================
USE tresorerie_db;

-- Table utilisateurs
CREATE TABLE IF NOT EXISTS utilisateurs (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    nom        VARCHAR(100) NOT NULL,
    prenom     VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('admin','utilisateur') NOT NULL DEFAULT 'utilisateur',
    actif      TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL
) ENGINE=InnoDB;

-- Table journal d'audit
CREATE TABLE IF NOT EXISTS audit_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    id_user     INT,
    action      VARCHAR(100) NOT NULL,
    table_cible VARCHAR(50),
    id_cible    INT,
    details     TEXT,
    ip          VARCHAR(45),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_user FOREIGN KEY (id_user) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Utilisateur admin par défaut (mot de passe : Admin@2025)
INSERT INTO utilisateurs (nom, prenom, email, password, role) VALUES
('LY', 'Ousmane', 'admin@tresoflow.sn', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uUnkz/STs', 'admin'),
('DIALLO', 'Fatou', 'utilisateur@tresoflow.sn', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uUnkz/STs', 'utilisateur');

-- Note: le hash correspond au mot de passe "password" pour la démo
-- En production, changer via la page admin
