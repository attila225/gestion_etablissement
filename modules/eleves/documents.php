<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role(['ADMIN','SURVEILLANT']);

$pdo = Database::getConnection();
$eleveId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM eleves WHERE id = ?");
$stmt->execute([$eleveId]);
$eleve = $stmt->fetch();
if (!$eleve) { set_flash('error','Élève introuvable.'); redirect(APP_URL.'/modules/eleves/liste.php'); }

$errors = [];

$typesDocuments = [
    'ACTE_NAISSANCE' => 'Acte / Extrait de naissance',
    'CERTIFICAT_MEDICAL' => 'Certificat médical',
    'CERTIFICAT_TRANSFERT' => 'Certificat de transfert',
    'BULLETIN_ANTERIEUR' => 'Bulletin antérieur',
    'PHOTO_IDENTITE' => "Photo d'identité",
    'PIECE_IDENTITE_TUTEUR' => "Pièce d'identité du tuteur",
    'CONTRAT_SCOLARITE' => 'Contrat de scolarité',
    'AUTRE' => 'Autre document',
];

$extensionsAutorisees = ['pdf','jpg','jpeg','png','doc','docx'];
$tailleMaxOctets = 5 * 1024 * 1024; // 5 Mo

// --- Upload d'un document ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    verify_csrf();
    $typeDoc = clean($_POST['type_document'] ?? '');
    $libelle = clean($_POST['libelle'] ?? '') ?: ($typesDocuments[$typeDoc] ?? 'Document');

    if (!array_key_exists($typeDoc, $typesDocuments)) {
        $errors[] = "Type de document invalide.";
    } elseif (empty($_FILES['fichier']['name'])) {
        $errors[] = "Veuillez sélectionner un fichier.";
    } else {
        $file = $_FILES['fichier'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Erreur lors du téléversement du fichier.";
        } elseif (!in_array($ext, $extensionsAutorisees, true)) {
            $errors[] = "Format non autorisé. Formats acceptés : " . implode(', ', $extensionsAutorisees);
        } elseif ($file['size'] > $tailleMaxOctets) {
            $errors[] = "Le fichier dépasse la taille maximale autorisée (5 Mo).";
        } else {
            $nomStocke = 'doc_' . $eleveId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $cheminDestination = UPLOAD_PATH . '/documents/' . $nomStocke;

            if (move_uploaded_file($file['tmp_name'], $cheminDestination)) {
                $stmt = $pdo->prepare(
                    "INSERT INTO documents_eleves (eleve_id, type_document, libelle, nom_fichier, nom_original, taille_octets, ajoute_par)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([$eleveId, $typeDoc, $libelle, $nomStocke, $file['name'], $file['size'], $_SESSION['user_id']]);
                log_activity($pdo, $_SESSION['user_id'], 'AJOUT_DOCUMENT', "Document '$libelle' ajouté pour élève #$eleveId");
                set_flash('success', "Document '$libelle' ajouté au dossier.");
                redirect(APP_URL . '/modules/eleves/documents.php?id=' . $eleveId);
            } else {
                $errors[] = "Impossible d'enregistrer le fichier sur le serveur.";
            }
        }
    }
}

// --- Suppression d'un document ---
if (isset($_GET['delete'])) {
    $docId = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT * FROM documents_eleves WHERE id = ? AND eleve_id = ?");
    $stmt->execute([$docId, $eleveId]);
    $doc = $stmt->fetch();
    if ($doc) {
        @unlink(UPLOAD_PATH . '/documents/' . $doc['nom_fichier']);
        $pdo->prepare("DELETE FROM documents_eleves WHERE id = ?")->execute([$docId]);
        set_flash('success', 'Document supprimé.');
    }
    redirect(APP_URL . '/modules/eleves/documents.php?id=' . $eleveId);
}

// Liste des documents existants
$stmt = $pdo->prepare("SELECT * FROM documents_eleves WHERE eleve_id = ? ORDER BY created_at DESC");
$stmt->execute([$eleveId]);
$documents = $stmt->fetchAll();
$typesPresents = array_column($documents, 'type_document');

// Pièces requises (checklist)
$piecesRequises = $pdo->query("SELECT * FROM pieces_requises ORDER BY obligatoire DESC, libelle")->fetchAll();

$pageTitle = 'Dossier scolaire — ' . $eleve['nom'] . ' ' . $eleve['prenom'];
include __DIR__ . '/../../includes/header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<div class="card">
    <div class="flex-between">
        <div>
            <h2 style="margin:0;"><?= e($eleve['nom'] . ' ' . $eleve['prenom']) ?></h2>
            <p style="margin:2px 0;color:var(--gray-500);font-size:13px;">Dossier scolaire &middot; Matricule <span class="text-mono"><?= e($eleve['matricule']) ?></span></p>
        </div>
        <a href="fiche.php?id=<?= $eleveId ?>" class="btn btn-outline">&larr; Retour à la fiche</a>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Checklist des pièces administratives</h3></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Pièce</th><th>Statut</th></tr></thead>
            <tbody>
            <?php foreach ($piecesRequises as $pr): $present = in_array($pr['type_document'], $typesPresents, true); ?>
                <tr>
                    <td><?= e($pr['libelle']) ?> <?= $pr['obligatoire'] ? '<span style="color:var(--red-600);">*</span>' : '' ?></td>
                    <td>
                        <?php if ($present): ?>
                            <span class="badge badge-green"><i class="fa-solid fa-check"></i> Fourni</span>
                        <?php elseif ($pr['obligatoire']): ?>
                            <span class="badge badge-red">Manquant</span>
                        <?php else: ?>
                            <span class="badge badge-gray">Optionnel — non fourni</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Ajouter un document</h3></div>
    <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <div class="form-row">
            <div class="form-group">
                <label>Type de document *</label>
                <select name="type_document" required>
                    <option value="">-- Choisir --</option>
                    <?php foreach ($typesDocuments as $code => $lib): ?>
                        <option value="<?= e($code) ?>"><?= e($lib) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Libellé (optionnel)</label>
                <input type="text" name="libelle" placeholder="ex: Acte de naissance n°123">
            </div>
            <div class="form-group">
                <label>Fichier * (PDF, image ou Word — 5 Mo max)</label>
                <input type="file" name="fichier" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
            </div>
        </div>
        <button type="submit" class="btn btn-amber">Téléverser le document</button>
    </form>
</div>

<div class="card">
    <div class="card-header"><h3>Documents du dossier (<?= count($documents) ?>)</h3></div>
    <?php if (empty($documents)): ?>
        <p class="empty-state">Aucun document n'a encore été ajouté au dossier de cet élève.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Type</th><th>Libellé</th><th>Fichier</th><th>Ajouté le</th><th>Taille</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($documents as $doc): ?>
                    <tr>
                        <td><span class="badge badge-gray"><?= e($typesDocuments[$doc['type_document']] ?? $doc['type_document']) ?></span></td>
                        <td><?= e($doc['libelle']) ?></td>
                        <td><?= e($doc['nom_original']) ?></td>
                        <td><?= fdate($doc['created_at'], 'd/m/Y H:i') ?></td>
                        <td><?= round($doc['taille_octets'] / 1024) ?> Ko</td>
                        <td>
                            <a href="<?= UPLOAD_URL ?>/documents/<?= e($doc['nom_fichier']) ?>" target="_blank" class="btn btn-outline btn-sm">Voir</a>
                            <a href="?id=<?= $eleveId ?>&delete=<?= $doc['id'] ?>" class="btn btn-danger btn-sm" data-confirm="Supprimer ce document définitivement ?">Supprimer</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
