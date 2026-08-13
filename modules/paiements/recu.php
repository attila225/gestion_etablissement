<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$paiementId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT p.*, e.nom, e.prenom, e.matricule, c.nom AS classe_nom, n.nom AS niveau_nom,
            CONCAT(u.nom,' ',u.prenom) AS caissier
     FROM paiements p
     JOIN inscriptions i ON i.id = p.inscription_id
     JOIN eleves e ON e.id = i.eleve_id
     JOIN classes c ON c.id = i.classe_id
     JOIN niveaux n ON n.id = c.niveau_id
     LEFT JOIN utilisateurs u ON u.id = p.encaisse_par
     WHERE p.id = ?"
);
$stmt->execute([$paiementId]);
$paiement = $stmt->fetch();
if (!$paiement) { set_flash('error','Paiement introuvable.'); redirect(APP_URL.'/modules/paiements/liste.php'); }

// Détail des frais couverts par ce paiement
$stmt = $pdo->prepare(
    "SELECT pd.montant_affecte, tf.nom AS type_frais_nom FROM paiement_details pd
     JOIN factures f ON f.id = pd.facture_id
     JOIN types_frais tf ON tf.id = f.type_frais_id
     WHERE pd.paiement_id = ?"
);
$stmt->execute([$paiementId]);
$details = $stmt->fetchAll();

// Solde restant après ce paiement
$stmt = $pdo->prepare("SELECT * FROM v_soldes_eleves WHERE inscription_id = ?");
$stmt->execute([$paiement['inscription_id']]);
$solde = $stmt->fetch();

function montant_en_lettres_fr(float $nombre): string
{
    // Conversion simplifiée FR pour montants scolaires courants
    $unites = ['', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
    $dizaines = ['', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante-dix', 'quatre-vingt', 'quatre-vingt-dix'];

    $convertirTrois = function (int $n) use ($unites, $dizaines): string {
        $res = '';
        $c = intdiv($n, 100); $r = $n % 100;
        if ($c > 0) $res .= ($c > 1 ? $unites[$c] . ' cent' : 'cent') . ($r === 0 && $c > 1 ? 's' : '') . ' ';
        if ($r < 20) { $res .= $unites[$r]; }
        else {
            $d = intdiv($r, 10); $u = $r % 10;
            $res .= $dizaines[$d];
            if ($u > 0) $res .= ($d === 7 || $d === 9) ? '-' . $unites[10 + $u] : '-' . $unites[$u];
        }
        return trim($res);
    };

    $n = (int)round($nombre);
    if ($n === 0) return 'zéro';
    $millions = intdiv($n, 1000000); $n %= 1000000;
    $milliers = intdiv($n, 1000); $n %= 1000;
    $reste = $n;

    $parts = [];
    if ($millions > 0) $parts[] = $convertirTrois($millions) . ' million' . ($millions > 1 ? 's' : '');
    if ($milliers > 0) $parts[] = ($milliers === 1 ? 'mille' : $convertirTrois($milliers) . ' mille');
    if ($reste > 0) $parts[] = $convertirTrois($reste);

    return implode(' ', $parts);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Reçu <?= e($paiement['reference']) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<style>
    body { font-family: 'Inter', Arial, sans-serif; color: #101a2e; margin: 0; padding: 30px; background:#fff; }
    .recu { max-width: 700px; margin: 0 auto; border: 2px solid #101a2e; border-radius: 8px; padding: 30px; }
    .recu-header { display:flex; justify-content:space-between; align-items:start; border-bottom: 2px solid #101a2e; padding-bottom: 16px; margin-bottom: 20px; }
    .recu-header h1 { font-size: 20px; margin:0; }
    .recu-header p { margin: 2px 0; font-size: 12px; color: #555; }
    .recu-ref { text-align:right; }
    .recu-ref .num { font-size: 18px; font-weight: 700; font-family: monospace; }
    .infos-grid { display:grid; grid-template-columns: 1fr 1fr; gap: 10px 30px; margin-bottom: 20px; font-size: 13.5px; }
    .infos-grid .label { color:#666; font-size:11px; text-transform:uppercase; }
    table.detail { width:100%; border-collapse: collapse; margin: 16px 0; }
    table.detail th, table.detail td { border: 1px solid #ccc; padding: 8px 10px; font-size: 13px; text-align:left; }
    table.detail th { background: #f3efe3; }
    .montant-total { font-size: 22px; font-weight: 700; text-align: right; margin: 16px 0 4px; }
    .montant-lettres { font-style: italic; font-size: 12.5px; color: #555; text-align:right; }
    .signatures { display:flex; justify-content:space-between; margin-top: 50px; }
    .signatures div { text-align:center; font-size: 12px; width: 200px; }
    .signatures .line { border-top: 1px solid #101a2e; margin-top: 40px; padding-top: 6px; }
    .print-actions { max-width:700px; margin: 16px auto; text-align:right; }
    .print-actions button { padding: 8px 18px; border-radius:6px; border:none; background:#101a2e; color:#fff; cursor:pointer; font-size:13px; }
    @media print {
        .print-actions { display:none; }
        body { padding: 0; }
        .recu { border: none; }
    }
</style>
</head>
<body>

<div class="print-actions"><button onclick="window.print()"><i class="fa-solid fa-print"></i> Imprimer le reçu</button></div>

<div class="recu">
    <div class="recu-header">
        <div>
            <h1><?= e(APP_NAME) ?></h1>
            <p>Reçu officiel de paiement de scolarité</p>
        </div>
        <div class="recu-ref">
            <div class="label" style="font-size:11px;color:#666;">Référence</div>
            <div class="num"><?= e($paiement['reference']) ?></div>
            <p><?= fdate($paiement['date_paiement']) ?></p>
        </div>
    </div>

    <div class="infos-grid">
        <div>
            <div class="label">Élève</div>
            <strong><?= e($paiement['nom'] . ' ' . $paiement['prenom']) ?></strong>
        </div>
        <div>
            <div class="label">Matricule</div>
            <strong><?= e($paiement['matricule']) ?></strong>
        </div>
        <div>
            <div class="label">Classe</div>
            <strong><?= e($paiement['niveau_nom'] . ' — ' . $paiement['classe_nom']) ?></strong>
        </div>
        <div>
            <div class="label">Mode de paiement</div>
            <strong><?= e($paiement['mode_paiement']) ?></strong>
        </div>
    </div>

    <table class="detail">
        <thead><tr><th>Nature du versement</th><th style="text-align:right;">Montant</th></tr></thead>
        <tbody>
        <?php if (empty($details)): ?>
            <tr><td>Versement scolarité</td><td style="text-align:right;"><?= money((float)$paiement['montant']) ?></td></tr>
        <?php else: foreach ($details as $d): ?>
            <tr><td><?= e($d['type_frais_nom']) ?></td><td style="text-align:right;"><?= money((float)$d['montant_affecte']) ?></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    <div class="montant-total">Total payé : <?= money((float)$paiement['montant']) ?></div>
    <div class="montant-lettres">Arrêté la présente somme à : <?= e(montant_en_lettres_fr((float)$paiement['montant'])) ?> francs CFA</div>

    <?php if ($solde): ?>
    <p style="font-size:12.5px; margin-top:16px; color:#555;">
        Solde restant à payer après ce versement : <strong><?= money((float)$solde['solde_restant']) ?></strong>
    </p>
    <?php endif; ?>

    <?php if (!empty($paiement['observation'])): ?>
        <p style="font-size:12.5px; color:#555;">Observation : <?= e($paiement['observation']) ?></p>
    <?php endif; ?>

    <div class="signatures">
        <div>
            <div class="line">Le caissier<br><?= e($paiement['caissier'] ?? '') ?></div>
        </div>
        <div>
            <div class="line">Cachet de l'établissement</div>
        </div>
    </div>
</div>

</body>
</html>
