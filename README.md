# TrésoFlow – Plateforme de trésorerie prévisionnelle multi-comptes

**Projet 8 – DESCAF 1 · École Supérieure Polytechnique de Dakar**  
Stack : XAMPP (Apache + MySQL + PHP 8+) · Bootstrap 5 · Chart.js

---

## Prérequis

- XAMPP ≥ 8.0 (PHP 8.0+, MySQL 8.0+, Apache)
- Navigateur moderne (Chrome, Firefox, Edge)

---

## Installation en 4 étapes

### 1. Copier les fichiers
```
htdocs/
└── tresorerie/       ← coller le dossier ici
```

### 2. Créer la base de données
1. Ouvrir `http://localhost/phpmyadmin`
2. Onglet **SQL** → coller le contenu de `database.sql` → **Exécuter**

### 3. Configurer la connexion
Éditer `config/db.php` si nécessaire :
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'tresorerie_db');
define('DB_USER', 'root');
define('DB_PASS', '');        // votre mot de passe XAMPP
```

### 4. Lancer l'application
```
http://localhost/tresorerie/dashboard_tresorerie.php
```

---

## Structure des dossiers

```
tresorerie/
├── assets/
│   └── css/style.css          Feuille de style principale
├── config/
│   └── db.php                 Connexion PDO
├── includes/
│   ├── header.php             En-tête commune (sidebar)
│   └── footer.php             Pied de page commun
├── dashboard_tresorerie.php   Tableau de bord principal
├── flux_create.php            Formulaire + API AJAX flux
├── database.sql               Script SQL (tables + données démo)
└── README.md
```

---

## Fonctionnalités implémentées

| Fichier | Fonctionnalité |
|---|---|
| `dashboard_tresorerie.php` | Position consolidée multi-comptes |
| | Courbe prévisionnelle 90 jours (Chart.js) |
| | KPI : solde J0, enc/déc 30j, jours débiteurs |
| | Alertes de découvert par date |
| | Tableau détaillé par compte avec prévisionnel J+30 |
| `flux_create.php` | Formulaire Bootstrap 5 complet |
| | Calcul en temps réel du montant pondéré (JS) |
| | Mini-tableau AJAX des flux du mois |
| | Insertion PDO avec transaction |
| | Validation client (JS) + serveur (PHP) |
| | Protection XSS (htmlspecialchars) + injections SQL (PDO préparé) |

---

## Sécurité

- ✅ Requêtes préparées PDO (`bindParam` / `:param`) → anti-injection SQL
- ✅ `htmlspecialchars()` sur toutes les sorties HTML → anti-XSS
- ✅ Validation côté serveur (type, montant, probabilité, date)
- ✅ Transactions PDO pour l'intégrité des données
- ✅ Clés étrangères MySQL avec `ON DELETE CASCADE`

---

## Auteur

Projet réalisé dans le cadre du module **Projets Web / XAMPP**  
DESCAF 1 · M. Ousmane LY · Année 2025–2026
