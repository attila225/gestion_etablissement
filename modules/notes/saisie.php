<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','ENSEIGNANT']);

$pdo = Database::getConnection();
$annee = get_annee_active($pdo);
$errors = [];

// Restreindre les classes/matières selon les affectations si ENSEIGNANT
$isEnseignant = has_role('ENSEIGNANT');
$enseignantId = null;
if ($isEnseignant) {
    $stmt = $pdo->prepare("SELECT id FROM enseignants WHERE utilisateur_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $enseignantId = $stmt->fetchColumn();
}

// --- Enregistrement des notes (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $matiereId = (int)$_POST['matiere_id'];
    $periodeId = (int)$_POST['periode_id'];
    $typeEvalId = (int)$_POST['type_evaluation_id'];
    $dateEval = clean($_POST['date_evaluation']);
    $noteSur = (float)($_POST['note_sur'] ?? 20);
    $notesData = $_POST['notes'] ?? []; // [inscription_id => note]

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "INSERT INTO notes (inscription_id, matiere_id, periode_id, type_evaluation_id, enseignant_id, note, note_sur, date_evaluation, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $count = 0;
        foreach ($notesData as $inscriptionId => $note) {
            if ($note === '' || $note === null) continue;
            $noteVal = (float)$note;
            if ($noteVal < 0 || $noteVal > $noteSur) {
                throw new Exception("Note invalide pour l'inscription #$inscriptionId (doit être entre 0 et $noteSur).");
            }
            $stmt->execute([(int)$inscriptionId, $matiereId, $periodeId, $typeEvalId, $enseignantId, $noteVal, $noteSur, $dateEval, $_SESSION['user_id']]);
            $count++;
        }
        $pdo->commit();
        set_flash('success', "$count note(s) enregistrée(s) avec succès.");
        redirect(APP_URL . '/modules/notes/saisie.php?classe_id=' . (int)$_POST['classe_id'] . '&matiere_id=' . $matiereId . '&periode_id=' . $periodeId);
    } catch (Exception $e) {
        $pdo->rollBack();
        $errors[] = $e->getMessage();
    }
}

// --- Sélections courantes ---
$classeId = (int)($_GET['classe_id'] ?? 0);
$matiereId = (int)($_GET['matiere_id'] ?? 0);
$periodeId = (int)($_GET['periode_id'] ?? 0);

$classesQuery = "SELECT c.id, c.nom, n.nom AS niveau_nom FROM classes c JOIN niveaux n ON n.id=c.niveau_id WHERE c.annee_scolaire_id = ?";
$classesParams = [$annee['id'] ?? 0];
if ($isEnseignant && $enseignantId) {
    $classesQuery = "SELECT DISTINCT c.id, c.nom, n.nom AS niveau_nom FROM classes c
        JOIN niveaux n ON n.id=c.niveau_id
        JOIN affectations_enseignants af ON af.classe_id = c.id
        WHERE c.annee_scolaire_id = ? AND af.enseignant_id = ?";
    $classesParams[] = $enseignantId;
}
$stmt = $pdo->prepare($classesQuery . " ORDER BY n.ordre, c.nom");
$stmt->execute($classesParams);
$classes = $stmt->fetchAll();

$matieres = [];
if ($classeId) {
    if ($isEnseignant && $enseignantId) {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT m.* FROM matieres m
             JOIN affectations_enseignants af ON af.matiere_id = m.id
             WHERE af.classe_id = ? AND af.enseignant_id = ?"
        );
        $stmt->execute([$classeId, $enseignantId]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM matieres ORDER BY nom");
        $stmt->execute();
    }
    $matieres = $stmt->fetchAll();
}

$periodes = [];
if ($annee) {
    $stmt = $pdo->prepare("SELECT * FROM periodes WHERE annee_scolaire_id = ? ORDER BY ordre");
    $stmt->execute([$annee['id']]);
    $periodes = $stmt->fetchAll();
}

$typesEval = $pdo->query("SELECT * FROM types_evaluations ORDER BY id")->fetchAll();

// Liste des élèves de la classe avec leur dernière note pour cette matière/période/type (si déjà saisie)
$elevesClasse = [];
if ($classeId && $matiereId && $periodeId) {
    $stmt = $pdo->prepare(
        "SELECT i.id AS inscription_id, e.nom, e.prenom, e.matricule
         FROM inscriptions i JOIN eleves e ON e.id = i.eleve_id
         WHERE i.classe_id = ? ORDER BY e.nom, e.prenom"
    );
    $stmt->execute([$classeId]);
    $elevesClasse = $stmt->fetchAll();
}

$pageTitle = 'Saisie des notes';
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
    <form method="GET" class="filters-bar">
        <div class="form-group">
            <label>Classe</label>
            <select name="classe_id" onchange="this.form.submit()">
                <option value="">-- Choisir --</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $classeId===(int)$c['id']?'selected':'' ?>><?= e($c['niveau_nom'].' — '.$c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Matière</label>
            <select name="matiere_id" onchange="this.form.submit()" <?= empty($matieres)?'disabled':'' ?>>
                <option value="">-- Choisir --</option>
                <?php foreach ($matieres as $m): ?>
                    <option value="<?= $m['id'] ?>" <?= $matiereId===(int)$m['id']?'selected':'' ?>><?= e($m['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Période</label>
            <select name="periode_id" onchange="this.form.submit()">
                <option value="">-- Choisir --</option>
                <?php foreach ($periodes as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $periodeId===(int)$p['id']?'selected':'' ?>><?= e($p['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<?php if ($classeId && $matiereId && $periodeId && !empty($elevesClasse)): ?>
<form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="classe_id" value="<?= $classeId ?>">
    <input type="hidden" name="matiere_id" value="<?= $matiereId ?>">
    <input type="hidden" name="periode_id" value="<?= $periodeId ?>">

    <div class="card">
        <div class="card-header"><h3>Saisir les notes</h3></div>
        <div class="form-row">
            <div class="form-group">
                <label>Type d'évaluation</label>
                <select name="type_evaluation_id" required>
                    <?php foreach ($typesEval as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= e($t['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Note sur</label><input type="number" name="note_sur" value="20" required></div>
            <div class="form-group"><label>Date de l'évaluation</label><input type="date" name="date_evaluation" value="<?= date('Y-m-d') ?>" required></div>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Matricule</th><th>Élève</th><th style="width:140px;">Note</th></tr></thead>
            <tbody>
            <?php foreach ($elevesClasse as $el): ?>
                <tr>
                    <td class="text-mono"><?= e($el['matricule']) ?></td>
                    <td><?= e($el['nom'] . ' ' . $el['prenom']) ?></td>
                    <td><input type="number" step="0.25" min="0" name="notes[<?= $el['inscription_id'] ?>]" style="width:100px;"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <br>
    <button type="submit" class="btn btn-amber"><i class="fa-solid fa-floppy-disk"></i> Enregistrer les notes</button>
</form>
<?php elseif ($classeId && $matiereId && $periodeId): ?>
    <div class="empty-state"><p>Aucun élève trouvé dans cette classe.</p></div>
<?php else: ?>
    <div class="empty-state">
        <div class="icon"><i class="fa-solid fa-pen-to-square"></i></div>
        <p>Sélectionnez une classe, une matière et une période pour commencer la saisie.</p>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
