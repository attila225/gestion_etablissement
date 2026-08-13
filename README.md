# Gestion d'Établissement Scolaire — Application PHP

Application complète de gestion d'établissement scolaire en **PHP natif** (sans framework), avec **MySQL/MariaDB**.

## Fonctionnalités

- **Élèves** : inscription, fiche complète, tuteurs/parents, historique par année scolaire
- **Classes & Niveaux** : Primaire / Collège / Lycée, capacité, titulaire
- **Notes & Bulletins** : saisie par matière/période, calcul automatique des moyennes pondérées, rang de classe, mentions
- **Scolarité & Paiements** : grille tarifaire par niveau, facturation automatique, encaissement avec répartition sur plusieurs frais, historique des reçus
- **Reçus de paiement** : reçu officiel imprimable (référence, détail des frais couverts, montant en lettres, solde restant, signatures) accessible depuis chaque paiement
- **Dossier scolaire** : gestion des pièces administratives par élève (acte de naissance, certificat médical, photo d'identité, pièce d'identité du tuteur, certificat de transfert...) avec checklist des documents obligatoires manquants, upload sécurisé (PDF/image/Word, 5 Mo max)
- **Soldes & Impayés** : vue consolidée du reste à payer par élève/classe
- **Notifications** : rappels de paiement automatiques (via tâche planifiée) et manuels, journal d'envoi
- **Enseignants** : fiche, affectations, contrat (fixe ou horaire)
- **Paie enseignants** : génération mensuelle du bulletin, primes/retenues, suivi des versements
- **Rapports** : taux de recouvrement par classe, masse salariale, répartition des paiements
- **Utilisateurs & rôles** : Admin, Comptable, Enseignant, Surveillant — accès filtré par rôle
- Sécurité : mots de passe hashés (bcrypt), protection CSRF, requêtes préparées (PDO), journal d'audit

## Prérequis

- PHP 8.1 ou supérieur (extensions : `pdo_mysql`, `mbstring`)
- MySQL 8+ ou MariaDB 10.4+
- Un serveur web (Apache avec `mod_rewrite`/`.htaccess`, ou Nginx) — ou le serveur intégré PHP pour les tests

## Installation

### 1. Base de données

```bash
mysql -u root -p -e "CREATE DATABASE gestion_etablissement CHARACTER SET utf8mb4;"
mysql -u root -p gestion_etablissement < database/schema.sql
```

Le script `schema.sql` crée toutes les tables, la vue de calcul des soldes, et insère :
- les 4 rôles (Admin, Comptable, Enseignant, Surveillant)
- les cycles/niveaux (Crèche → Terminale, 19 niveaux)
- un compte administrateur par défaut

### 1bis. (Recommandé pour les tests) Jeu de données de démonstration

Pour tester l'application avec des données réalistes et complètes plutôt qu'une base vide :

```bash
mysql -u root -p gestion_etablissement < database/seed_demo_data.sql
```

Ce fichier ajoute (données cohérentes générées automatiquement) :
- **~420 élèves** répartis sur 22 classes (crèche à terminale), avec tuteurs et coordonnées
- **22 enseignants** (contrats fixe/vacataire, spécialités variées) avec affectations aux classes
- **~415 paiements** avec des statuts variés et réalistes : élèves à jour, en partiel, en impayé — idéal pour tester le module Soldes/Impayés et les rappels
- **~2400 notes** sur un échantillon de 8 classes, avec **moyennes et rangs déjà calculés** (bulletins consultables immédiatement)
- **44 bulletins de paie enseignants** (payés, partiels, en attente)
- **40 notifications de rappel** et **59 absences**

**Comptes de test supplémentaires** (mot de passe `Demo@2026`) :

| Rôle | Email |
|---|---|
| Comptable | comptable@etablissement.local |
| Surveillant | surveillant@etablissement.local |
| Enseignant | enseignant@etablissement.local |

*(Astuce : pour régénérer un jeu de données différent à tout moment, videz les tables concernées et relancez `php database/generate_demo_data.php` directement — le script est réutilisable et documenté en tête de fichier.)*

### 2. Configuration

Éditez `config/config.php` et renseignez vos identifiants de base de données :

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'gestion_etablissement');
define('DB_USER', 'votre_utilisateur');
define('DB_PASS', 'votre_mot_de_passe');
define('APP_URL', 'http://localhost/gestion_etablissement'); // adapter à votre environnement
```

### 3. Compte administrateur par défaut

| Email | Mot de passe |
|---|---|
| admin@etablissement.local | Admin@2026 |

**⚠️ Changez ce mot de passe immédiatement après la première connexion** (module Utilisateurs, ou directement en base avec `password_hash()`).

### 4. Lancer l'application

**Avec le serveur intégré PHP (test rapide) :**
```bash
cd gestion_etablissement
php -S localhost:8000
```
Puis ouvrez `http://localhost:8000`.

**Avec Apache/XAMPP/WAMP :**
Placez le dossier dans `htdocs/` (ou `www/`), assurez-vous que `mod_rewrite` est activé, puis accédez à `http://localhost/gestion_etablissement`.

### 5. Paramétrage initial recommandé

Une fois connecté en tant qu'administrateur :
1. Créez les **classes** de l'année scolaire (module Classes & Niveaux)
2. Définissez la **grille tarifaire** (table `tarifs` — via phpMyAdmin ou une future interface d'administration) pour chaque niveau
3. Créez les **périodes** (trimestres/semestres) dans la table `periodes`
4. Ajoutez vos **enseignants** et leurs **affectations** (classe + matière)
5. Commencez les inscriptions des élèves

### 6. Automatisation des rappels de paiement

Configurez une tâche CRON quotidienne :
```
0 7 * * *  php /chemin/absolu/vers/gestion_etablissement/cron/rappels_paiement.php >> /var/log/rappels_ecole.log 2>&1
```
Ce script génère les rappels selon les règles de la table `regles_rappel` et envoie les notifications en attente.

**Important :** le script contient des points d'intégration (`envoyer_notification()` dans `cron/rappels_paiement.php`) à connecter à votre fournisseur SMS (Twilio, Orange SMS API, etc.) et/ou serveur SMTP pour les emails. En l'état, l'envoi est simulé pour les tests.

## Structure du projet

```
gestion_etablissement/
├── config/              Configuration (BDD, constantes globales)
├── includes/            Fonctions communes, authentification, layout (header/sidebar/footer)
├── modules/
│   ├── auth/            Connexion / déconnexion
│   ├── eleves/           Élèves (liste, ajout, fiche, modification)
│   ├── classes/          Classes & niveaux
│   ├── enseignants/      Enseignants + paie
│   ├── notes/            Saisie de notes + bulletins
│   ├── paiements/        Encaissement, historique, soldes/impayés
│   ├── notifications/    Rappels & journal d'envoi
│   ├── utilisateurs/     Comptes & rôles
│   └── rapports/         Statistiques
├── assets/               CSS / JS
├── database/             schema.sql
├── cron/                 Scripts planifiés (rappels automatiques)
├── uploads/              Photos élèves/enseignants, documents
└── index.php             Tableau de bord
```

## Modèle de données — points clés

- **Historisation multi-années** : `annees_scolaires` + `inscriptions` permettent de conserver le parcours complet d'un élève (classe par année), sans dupliquer sa fiche.
- **Facturation flexible** : `tarifs` (grille par niveau/année) → génère des `factures` par élève → les `paiements` sont répartis sur les factures via `paiement_details`, ce qui permet des règlements partiels ou multi-frais en un seul versement.
- **Vue `v_soldes_eleves`** : calcule en temps réel le solde restant par élève (total dû − total payé), utilisée par le tableau de bord, la fiche élève et le module Impayés.
- **Moyennes pondérées** : `notes` (pondérées par type d'évaluation) → `moyennes_matieres` (pondérées par coefficient de la matière) → `moyennes_generales` (avec rang de classe), recalculées à la demande via `includes/notes_calc.php`.
- **Paie enseignants** : `paies_enseignants` gère les bulletins mensuels (fixe ou horaire), avec primes/retenues et suivi des versements (total ou partiel).

## Sécurité

- Mots de passe : `password_hash()` / `password_verify()` (bcrypt)
- Connexions : requêtes préparées PDO partout (protection injection SQL)
- Formulaires : jeton CSRF obligatoire sur tous les POST
- Accès : contrôle par rôle (`require_role()`) sur chaque page sensible
- Audit : toutes les actions sensibles sont journalisées dans `logs_activite`
- Uploads : exécution PHP désactivée dans `/uploads` via `.htaccess`

## Évolutions possibles

- Interface d'administration des tarifs et périodes (actuellement via base de données)
- Génération de bulletins et reçus en PDF (ex: bibliothèque `dompdf` ou `tcpdf`)
- Emploi du temps complet (actuellement simplifié via `affectations_enseignants`)
- Gestion des présences/absences (table `absences` déjà prévue dans le schéma)
- API REST pour une application mobile
- Intégration réelle SMS/Email dans `cron/rappels_paiement.php`

---
Développé en PHP natif + PDO/MySQL — architecture modulaire, prête pour la production après configuration et durcissement (HTTPS, sauvegardes automatiques de la base, etc.).
