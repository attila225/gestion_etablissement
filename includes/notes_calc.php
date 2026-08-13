<?php
/**
 * Calcul et mise en cache des moyennes par matière et générale.
 * Appelé depuis le module bulletin (à la demande) ou par une tâche planifiée.
 */

/**
 * Calcule la moyenne d'un élève dans une matière pour une période donnée,
 * pondérée par le "poids" (ponderation) de chaque type d'évaluation.
 */
function calculer_moyenne_matiere(PDO $pdo, int $inscriptionId, int $matiereId, int $periodeId): ?float
{
    $stmt = $pdo->prepare(
        "SELECT n.note, n.note_sur, te.ponderation
         FROM notes n
         JOIN types_evaluations te ON te.id = n.type_evaluation_id
         WHERE n.inscription_id = ? AND n.matiere_id = ? AND n.periode_id = ?"
    );
    $stmt->execute([$inscriptionId, $matiereId, $periodeId]);
    $notes = $stmt->fetchAll();

    if (empty($notes)) return null;

    $sommePonderee = 0; $sommePoids = 0;
    foreach ($notes as $n) {
        $noteSur20 = ((float)$n['note'] / (float)$n['note_sur']) * 20;
        $sommePonderee += $noteSur20 * (float)$n['ponderation'];
        $sommePoids += (float)$n['ponderation'];
    }
    return $sommePoids > 0 ? round($sommePonderee / $sommePoids, 2) : null;
}

/**
 * Recalcule et sauvegarde toutes les moyennes (matières + générale + rang)
 * pour TOUS les élèves d'une classe, pour une période donnée.
 */
function recalculer_moyennes_classe(PDO $pdo, int $classeId, int $periodeId): void
{
    // Récupère le niveau de la classe pour les coefficients
    $stmt = $pdo->prepare("SELECT niveau_id FROM classes WHERE id = ?");
    $stmt->execute([$classeId]);
    $niveauId = $stmt->fetchColumn();

    // Toutes les inscriptions de la classe
    $stmt = $pdo->prepare("SELECT id FROM inscriptions WHERE classe_id = ?");
    $stmt->execute([$classeId]);
    $inscriptions = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Toutes les matières enseignées dans cette classe (déduites des notes existantes)
    $stmt = $pdo->prepare(
        "SELECT DISTINCT matiere_id FROM notes WHERE periode_id = ? AND inscription_id IN (" .
        implode(',', array_fill(0, max(1, count($inscriptions)), '?')) . ")"
    );
    if (empty($inscriptions)) return;
    $stmt->execute(array_merge([$periodeId], $inscriptions));
    $matiereIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $resultatsGeneraux = []; // inscription_id => moyenne generale

    foreach ($inscriptions as $inscriptionId) {
        $sommePonderee = 0; $sommeCoeff = 0;

        foreach ($matiereIds as $matiereId) {
            $moyMatiere = calculer_moyenne_matiere($pdo, (int)$inscriptionId, (int)$matiereId, $periodeId);
            if ($moyMatiere === null) continue;

            // Coefficient de la matière pour ce niveau (défaut 1)
            $coefStmt = $pdo->prepare(
                "SELECT coefficient FROM matieres_niveaux WHERE matiere_id = ? AND niveau_id = ?"
            );
            $coefStmt->execute([$matiereId, $niveauId]);
            $coef = $coefStmt->fetchColumn();
            if ($coef === false) {
                $coefStmt2 = $pdo->prepare("SELECT coefficient_defaut FROM matieres WHERE id = ?");
                $coefStmt2->execute([$matiereId]);
                $coef = $coefStmt2->fetchColumn() ?: 1;
            }
            $coef = (float)$coef;

            // Sauvegarde de la moyenne matière
            $upsert = $pdo->prepare(
                "INSERT INTO moyennes_matieres (inscription_id, matiere_id, periode_id, moyenne, coefficient, appreciation)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE moyenne = VALUES(moyenne), coefficient = VALUES(coefficient), appreciation = VALUES(appreciation)"
            );
            $upsert->execute([$inscriptionId, $matiereId, $periodeId, $moyMatiere, $coef, get_mention($moyMatiere)]);

            $sommePonderee += $moyMatiere * $coef;
            $sommeCoeff += $coef;
        }

        if ($sommeCoeff > 0) {
            $resultatsGeneraux[$inscriptionId] = round($sommePonderee / $sommeCoeff, 2);
        }
    }

    // Classement (rang) au sein de la classe
    arsort($resultatsGeneraux);
    $rang = 1;
    $effectif = count($resultatsGeneraux);
    foreach ($resultatsGeneraux as $inscriptionId => $moyenne) {
        $upsert = $pdo->prepare(
            "INSERT INTO moyennes_generales (inscription_id, periode_id, moyenne_generale, rang_classe, effectif_classe, mention)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE moyenne_generale = VALUES(moyenne_generale), rang_classe = VALUES(rang_classe),
                effectif_classe = VALUES(effectif_classe), mention = VALUES(mention)"
        );
        $upsert->execute([$inscriptionId, $periodeId, $moyenne, $rang, $effectif, get_mention($moyenne)]);
        $rang++;
    }
}
