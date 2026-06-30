-- ============================================================
--  Plateforme Trésorerie Prévisionnelle – Script SQL complet
--  Compatible MySQL 8+ / MariaDB 10.4+
-- ============================================================

CREATE DATABASE IF NOT EXISTS tresorerie_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tresorerie_db;

-- ----------------------------------------------------------
-- Table comptes
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS comptes (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    nom_compte    VARCHAR(100) NOT NULL,
    type          ENUM('banque','mobile_money','caisse') NOT NULL DEFAULT 'banque',
    numero_compte VARCHAR(50),
    solde_initial DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    devise        VARCHAR(10) NOT NULL DEFAULT 'FCFA',
    actif         TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- Table flux_previsionnels
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS flux_previsionnels (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    id_compte   INT NOT NULL,
    libelle     VARCHAR(255) NOT NULL,
    type_flux   ENUM('encaissement','decaissement') NOT NULL,
    categorie   ENUM('clients','fournisseurs','salaires','impots','banque','autre') NOT NULL DEFAULT 'autre',
    montant     DECIMAL(15,2) NOT NULL,
    date_prevue DATE NOT NULL,
    probabilite TINYINT UNSIGNED NOT NULL DEFAULT 100
                  CHECK (probabilite BETWEEN 0 AND 100),
    statut      ENUM('prévu','réalisé','annulé') NOT NULL DEFAULT 'prévu',
    commentaire TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_flux_compte FOREIGN KEY (id_compte) REFERENCES comptes(id)
      ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- Table realisations
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS realisations (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    id_flux     INT NOT NULL,
    date_reelle DATE NOT NULL,
    montant_reel DECIMAL(15,2) NOT NULL,
    ecart        DECIMAL(15,2) GENERATED ALWAYS AS (montant_reel - (
                   SELECT montant FROM flux_previsionnels WHERE id = id_flux
                 )) VIRTUAL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_real_flux FOREIGN KEY (id_flux) REFERENCES flux_previsionnels(id)
      ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- Table placements
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS placements (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    id_compte_source INT NOT NULL,
    type_placement   ENUM('DAT','OPCVM','SICAV') NOT NULL,
    montant          DECIMAL(15,2) NOT NULL,
    taux_interet     DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
    date_debut       DATE NOT NULL,
    date_echeance    DATE NOT NULL,
    gain_attendu     DECIMAL(15,2) GENERATED ALWAYS AS (
                       montant * taux_interet *
                       DATEDIFF(date_echeance, date_debut) / 360
                     ) VIRTUAL,
    statut           ENUM('actif','échu','annulé') NOT NULL DEFAULT 'actif',
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_place_compte FOREIGN KEY (id_compte_source) REFERENCES comptes(id)
      ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- Table virements_internes
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS virements_internes (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    id_compte_source      INT NOT NULL,
    id_compte_destination INT NOT NULL,
    montant               DECIMAL(15,2) NOT NULL,
    date_virement         DATE NOT NULL,
    motif                 VARCHAR(255),
    statut                ENUM('en_attente','validé','rejeté') NOT NULL DEFAULT 'en_attente',
    created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vir_source FOREIGN KEY (id_compte_source) REFERENCES comptes(id),
    CONSTRAINT fk_vir_dest   FOREIGN KEY (id_compte_destination) REFERENCES comptes(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- Données de démonstration
-- ----------------------------------------------------------
INSERT INTO comptes (nom_compte, type, numero_compte, solde_initial, devise) VALUES
  ('CBAO Compte Principal',  'banque',       'SN021-00123-45678901234-56', 12500000.00, 'FCFA'),
  ('Ecobank Exploitation',   'banque',       'SN014-00456-78901234567-89', 3800000.00,  'FCFA'),
  ('Wave Business',          'mobile_money', 'WAVE-221771234567',           950000.00,  'FCFA'),
  ('Orange Money Marchand',  'mobile_money', 'OM-221771234568',             620000.00,  'FCFA'),
  ('Caisse Siège',           'caisse',       NULL,                          250000.00,  'FCFA');

-- Flux prévisionnels (mois courant + 90 jours)
INSERT INTO flux_previsionnels (id_compte, libelle, type_flux, categorie, montant, date_prevue, probabilite, statut) VALUES
  (1, 'Règlement client Dakar Textile', 'encaissement', 'clients',      4500000, DATE_ADD(CURDATE(), INTERVAL 3  DAY), 90, 'prévu'),
  (1, 'Loyer bureaux janvier',          'decaissement', 'fournisseurs', 850000,  DATE_ADD(CURDATE(), INTERVAL 5  DAY), 100,'prévu'),
  (1, 'Masse salariale janvier',        'decaissement', 'salaires',     3200000, DATE_ADD(CURDATE(), INTERVAL 28 DAY), 100,'prévu'),
  (1, 'TVA mensuelle DGI',              'decaissement', 'impots',       720000,  DATE_ADD(CURDATE(), INTERVAL 15 DAY), 100,'prévu'),
  (2, 'Encaissement ventes en ligne',   'encaissement', 'clients',      1800000, DATE_ADD(CURDATE(), INTERVAL 7  DAY), 75, 'prévu'),
  (2, 'Remboursement prêt Ecobank',     'decaissement', 'banque',       980000,  DATE_ADD(CURDATE(), INTERVAL 20 DAY), 100,'prévu'),
  (3, 'Collecte Wave marchands',        'encaissement', 'clients',      650000,  DATE_ADD(CURDATE(), INTERVAL 2  DAY), 85, 'prévu'),
  (1, 'Acompte client Sonacos',         'encaissement', 'clients',      2200000, DATE_ADD(CURDATE(), INTERVAL 45 DAY), 60, 'prévu'),
  (1, 'Facture fournisseur matières',   'decaissement', 'fournisseurs', 1350000, DATE_ADD(CURDATE(), INTERVAL 12 DAY), 95, 'prévu'),
  (4, 'Orange Money clients B2C',       'encaissement', 'clients',      420000,  DATE_ADD(CURDATE(), INTERVAL 1  DAY), 90, 'prévu'),
  (1, 'Subvention projet DER',          'encaissement', 'autre',        5000000, DATE_ADD(CURDATE(), INTERVAL 60 DAY), 40, 'prévu'),
  (1, 'IS acompte Q1',                  'decaissement', 'impots',       450000,  DATE_ADD(CURDATE(), INTERVAL 35 DAY), 100,'prévu');

-- ============================================================
-- Table utilisateurs (authentification + rôles)
-- ============================================================
CREATE TABLE IF NOT EXISTS utilisateurs (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    nom        VARCHAR(100) NOT NULL,
    prenom     VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    role       ENUM('admin','tresorier','consultant') NOT NULL DEFAULT 'tresorier',
    actif      TINYINT(1) NOT NULL DEFAULT 1,
    derniere_connexion DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Table journal d'audit
CREATE TABLE IF NOT EXISTS audit_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    id_user    INT,
    action     VARCHAR(100) NOT NULL,
    table_cible VARCHAR(50),
    id_cible   INT,
    details    TEXT,
    ip         VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_user FOREIGN KEY (id_user) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Utilisateurs de démonstration
-- Mot de passe pour tous : Tresoflow2025!
INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, role) VALUES
('Diallo',  'Mamadou',  'admin@tresoflow.sn',      '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uDutXO/TW', 'admin'),
('Ndiaye',  'Fatou',    'tresorier@tresoflow.sn',  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uDutXO/TW', 'tresorier'),
('Sow',     'Ibrahima', 'consultant@tresoflow.sn', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uDutXO/TW', 'consultant');
