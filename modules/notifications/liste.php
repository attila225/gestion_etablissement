<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','COMPTABLE']);

$pdo = Database::getConnection();
$statut = clean($_GET['statut'] ?? '');

$where = '1=1'; $params = [];
if ($statut !== '') { $where = 'n.statut = ?'; $params[] = $statut; }

$stmt = $pdo->prepare(
    "SELECT n.*,
        CASE WHEN n.destinataire_type = 'TUTEUR' THEN (SELECT CONCAT(t.nom,' ',t.prenom) FROM tuteurs t WHERE t.id = n.destinataire_id)
             ELSE NULL END AS destinataire_nom,
        CASE WHEN n.destinataire_type = 'TUTEUR' THEN (SELECT t.telephone FROM tuteurs t WHERE t.id = n.destinataire_id)
             ELSE NULL END AS destinataire_tel
     FROM notifications n
     WHERE $where
     ORDER BY n.date_prevue DESC LIMIT 200"
);
$stmt->execute($params);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
include __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <form method="GET" class="filters-bar">
        <div class="form-group">
            <label>Statut</label>
            <select name="statut" onchange="this.form.submit()">
                <option value="">Tous</option>
                <?php foreach (['EN_ATTENTE','ENVOYE','ECHEC','LU'] as $s): ?>
                    <option value="<?= $s ?>" <?= $statut===$s?'selected':'' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<div class="table-wrap">
<table>
    <thead><tr><th>Type</th><th>Destinataire</th><th>Titre</th><th>Canal</th><th>Prévue le</th><th>Statut</th></tr></thead>
    <tbody>
    <?php if (empty($notifications)): ?>
        <tr><td colspan="6" class="empty-state">Aucune notification.</td></tr>
    <?php endif; ?>
    <?php foreach ($notifications as $n): ?>
        <tr>
            <td><span class="badge badge-gray"><?= e($n['type']) ?></span></td>
            <td><?= e($n['destinataire_nom'] ?? ('#'.$n['destinataire_id'])) ?><br><small style="color:var(--gray-500);"><?= e($n['destinataire_tel'] ?? '') ?></small></td>
            <td><?= e($n['titre']) ?></td>
            <td><?= e($n['canal']) ?></td>
            <td><?= fdate($n['date_prevue'], 'd/m/Y H:i') ?></td>
            <td>
                <?php $bc = ['EN_ATTENTE'=>'badge-amber','ENVOYE'=>'badge-green','ECHEC'=>'badge-red','LU'=>'badge-gray'][$n['statut']] ?? 'badge-gray'; ?>
                <span class="badge <?= $bc ?>"><?= e($n['statut']) ?></span>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
