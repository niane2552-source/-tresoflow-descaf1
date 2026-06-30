<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/auth/auth.php';
requireLogin();

$pdo = getPDO();

// Filtres GET
$f_compte    = filter_input(INPUT_GET,'compte',FILTER_VALIDATE_INT) ?: 0;
$f_type      = $_GET['type']   ?? '';
$f_statut    = $_GET['statut'] ?? '';
$f_date_du   = $_GET['date_du'] ?? '';
$f_date_au   = $_GET['date_au'] ?? '';

$where  = ['1=1']; $params = [];
if ($f_compte)  { $where[]='f.id_compte=:compte';    $params[':compte']  =$f_compte; }
if ($f_type)    { $where[]='f.type_flux=:type';      $params[':type']    =$f_type; }
if ($f_statut)  { $where[]='f.statut=:statut';       $params[':statut']  =$f_statut; }
if ($f_date_du) { $where[]='f.date_prevue>=:date_du';$params[':date_du'] =$f_date_du; }
if ($f_date_au) { $where[]='f.date_prevue<=:date_au';$params[':date_au'] =$f_date_au; }

$sql = "SELECT f.id, c.nom_compte, f.libelle, f.type_flux, f.categorie,
               f.montant, f.probabilite,
               ROUND(f.montant*f.probabilite/100,2) AS montant_pondere,
               f.date_prevue, f.statut, f.commentaire
          FROM flux_previsionnels f
          JOIN comptes c ON c.id=f.id_compte
         WHERE ".implode(' AND ',$where)."
         ORDER BY f.date_prevue DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Journaliser
auditLog('EXPORT_CSV','flux_previsionnels',null,'Export CSV '.count($rows).' lignes');

// Headers CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="flux_tresorerie_'.date('Ymd_His').'.csv"');
header('Pragma: no-cache');

$out = fopen('php://output','w');
// BOM UTF-8 pour Excel
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

// Entête
fputcsv($out, [
    'ID','Compte','Libellé','Type','Catégorie',
    'Montant brut (FCFA)','Probabilité (%)','Montant pondéré (FCFA)',
    'Date prévue','Statut','Commentaire'
], ';');

foreach ($rows as $r) {
    fputcsv($out, [
        $r['id'], $r['nom_compte'], $r['libelle'],
        $r['type_flux'], $r['categorie'],
        $r['montant'], $r['probabilite'], $r['montant_pondere'],
        $r['date_prevue'], $r['statut'], $r['commentaire']
    ], ';');
}
fclose($out);
exit;
