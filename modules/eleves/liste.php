<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT','COMPTABLE']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$anneeId = $annee['id'] ?? 0;

// --- Filtres ---
$search   = clean($_GET['q'] ?? '');
$classeId = (int)($_GET['classe_id'] ?? 0);
$statut   = clean($_GET['statut'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 25;

$where  = ['i.annee_scolaire_id = ?'];
$params = [$anneeId];

if ($search !== '') {
    $where[] = '(e.nom LIKE ? OR e.prenom LIKE ? OR e.matricule LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if ($classeId > 0) { $where[] = 'i.classe_id = ?'; $params[] = $classeId; }
if ($statut !== '') { $where[] = 'e.statut = ?'; $params[] = $statut; }

$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) AS nb FROM inscriptions i JOIN eleves e ON e.id = i.eleve_id WHERE $whereSql"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetch()['nb'];
$totalPages = max(1, ceil($total / $perPage));
$offset = get_pagination_offset($page, $perPage);

$sql = "SELECT e.*, i.id AS inscription_id, c.nom AS classe_nom,
               COALESCE(vs.solde_restant, 0) AS solde_restant
        FROM inscriptions i
        JOIN eleves e ON e.id = i.eleve_id
        JOIN classes c ON c.id = i.classe_id
        LEFT JOIN v_soldes_eleves vs ON vs.inscription_id = i.id
        WHERE $whereSql
        ORDER BY e.nom, e.prenom
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eleves = $stmt->fetchAll();

// Liste des classes pour le filtre
$classes = $pdo->prepare("SELECT c.id, c.nom FROM classes c WHERE c.annee_scolaire_id = ? ORDER BY c.nom");
$classes->execute([$anneeId]);
$classes = $classes->fetchAll();

$pageTitle = 'Gestion des élèves';
include __DIR__ . '/../../includes/header.php';
?>

<div class="flex-between" style="margin-bottom:18px;">
    <p style="color:var(--gray-500); margin:0; font-size:13px;"><?= $total ?> élève(s) trouvé(s)</p>
    <a href="ajouter.php" class="btn btn-amber"><i class="fa-solid fa-plus"></i> Nouvel élève</a>
</div>

<div class="card">
    <form method="GET" class="filters-bar">
        <div class="form-group">
            <label>Recherche</label>
            <input type="text" name="q" placeholder="Nom, prénom, matricule..." value="<?= e($search) ?>">
        </div>
        <div class="form-group">
            <label>Classe</label>
            <select name="classe_id">
                <option value="">Toutes les classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $classeId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Statut</label>
            <select name="statut">
                <option value="">Tous</option>
                <?php foreach (['ACTIF','TRANSFERE','EXCLU','DIPLOME','ABANDON'] as $s): ?>
                    <option value="<?= $s ?>" <?= $statut === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Filtrer</button>
        <a href="liste.php" class="btn btn-outline">Réinitialiser</a>
    </form>
</div>

<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>Matricule</th><th>Photo</th><th>Nom & Prénoms</th><th>Sexe</th>
            <th>Classe</th><th>Âge</th><th>Statut</th><th>Solde</th><th>Actions</th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($eleves)): ?>
        <tr><td colspan="9" class="empty-state">Aucun élève ne correspond aux critères.</td></tr>
    <?php endif; ?>
    <?php foreach ($eleves as $el): ?>
        <tr>
            <td class="text-mono"><?= e($el['matricule']) ?></td>
            <td>
                <?php if (!empty($el['photo'])): ?>
                    <img src="<?= UPLOAD_URL ?>/photos_eleves/<?= e($el['photo']) ?>" style="width:34px;height:34px;border-radius:50%;object-fit:cover;">
                <?php else: ?>
                    <div style="width:34px;height:34px;border-radius:50%;background:var(--paper-200);display:flex;align-items:center;justify-content:center;font-weight:600;color:var(--ink-700);">
                        <?= e(strtoupper(substr($el['prenom'],0,1))) ?>
                    </div>
                <?php endif; ?>
            </td>
            <td><strong><?= e($el['nom'] . ' ' . $el['prenom']) ?></strong></td>
            <td><?= e($el['sexe']) ?></td>
            <td><?= e($el['classe_nom']) ?></td>
            <td><?= calc_age($el['date_naissance']) ?? '-' ?> ans</td>
            <td>
                <?php
                $badgeClass = $el['statut'] === 'ACTIF' ? 'badge-green' : ($el['statut'] === 'EXCLU' || $el['statut'] === 'ABANDON' ? 'badge-red' : 'badge-gray');
                ?>
                <span class="badge <?= $badgeClass ?>"><?= e($el['statut']) ?></span>
            </td>
            <td>
                <?php if ((float)$el['solde_restant'] > 0): ?>
                    <span class="badge badge-red"><?= money((float)$el['solde_restant']) ?></span>
                <?php else: ?>
                    <span class="badge badge-green">À jour</span>
                <?php endif; ?>
            </td>
            <td>
                <a href="fiche.php?id=<?= $el['id'] ?>" class="btn btn-outline btn-sm">Fiche</a>
                <a href="modifier.php?id=<?= $el['id'] ?>" class="btn btn-outline btn-sm">Modifier</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?= render_pagination($page, $totalPages, 'liste.php?' . http_build_query(['q'=>$search,'classe_id'=>$classeId,'statut'=>$statut])) ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
