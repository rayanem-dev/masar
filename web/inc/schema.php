<?php
declare(strict_types=1);
/* Tables centrales, tables d'une auto-école, création d'un client. */
const SCHEMA_VERSION = 1;
const CENTRALES = [
    'm_clients' => "nom VARCHAR(150) NOT NULL, contact_email VARCHAR(150), type VARCHAR(10) NOT NULL DEFAULT 'essai', debut DATE, fin DATE, suspendu TINYINT NOT NULL DEFAULT 0, limite_utilisateurs INT, demo TINYINT NOT NULL DEFAULT 0, demo_jour DATE, cree DATETIME NOT NULL, derniere_connexion DATETIME",
    'm_logins' => "identifiant VARCHAR(150) NOT NULL UNIQUE, client_id INT NOT NULL, utilisateur_id INT NOT NULL",
    'm_editeurs' => "identifiant VARCHAR(100) NOT NULL UNIQUE, hash VARCHAR(255) NOT NULL",
    'm_invitations' => "jeton CHAR(64) NOT NULL UNIQUE, client_id INT NOT NULL, utilisateur_id INT NOT NULL, expire DATETIME NOT NULL",
    'm_essais' => "cle CHAR(64) NOT NULL, quand INT NOT NULL, INDEX(cle,quand)",
    'm_nonces' => "nonce VARCHAR(64) NOT NULL UNIQUE, quand INT NOT NULL",
    'm_idem' => "idem VARCHAR(64) NOT NULL UNIQUE, code INT NOT NULL, reponse MEDIUMTEXT NOT NULL, quand DATETIME NOT NULL",
    'm_journal' => "action VARCHAR(60) NOT NULL, detail VARCHAR(250), client_id INT, quand DATETIME NOT NULL",
];
const TABLES = [
    'reglages' => "cle VARCHAR(60) NOT NULL UNIQUE, valeur TEXT",
    'utilisateurs' => "nom VARCHAR(120) NOT NULL, identifiant VARCHAR(150) NOT NULL, hash VARCHAR(255) NOT NULL, role VARCHAR(12) NOT NULL, actif TINYINT NOT NULL DEFAULT 1, telephone VARCHAR(30), categories VARCHAR(60), autorisation_fin DATE",
    'categories' => "code VARCHAR(10) NOT NULL, nom_fr VARCHAR(80) NOT NULL, nom_en VARCHAR(80), nom_ar VARCHAR(80), h_code INT NOT NULL DEFAULT 0, h_conduite INT NOT NULL DEFAULT 0, tarif BIGINT NOT NULL DEFAULT 0, actif TINYINT NOT NULL DEFAULT 1",
    'candidats' => "nom VARCHAR(80) NOT NULL, prenom VARCHAR(80) NOT NULL, nom_ar VARCHAR(160), naissance DATE, telephone VARCHAR(30), email VARCHAR(150), adresse VARCHAR(250), tuteur VARCHAR(200), categorie_id INT NOT NULL, moniteur_id INT, statut VARCHAR(12) NOT NULL DEFAULT 'inscrit', inscrit_le DATE NOT NULL, prix BIGINT NOT NULL DEFAULT 0, h_code_reprise INT NOT NULL DEFAULT 0, h_conduite_reprise INT NOT NULL DEFAULT 0, notes TEXT, archive TINYINT NOT NULL DEFAULT 0, jeton CHAR(64)",
    'pieces' => "candidat_id INT NOT NULL, type VARCHAR(80) NOT NULL, statut VARCHAR(12) NOT NULL DEFAULT 'manquante', validite DATE, fichier VARCHAR(80), mime VARCHAR(60), INDEX(candidat_id)",
    'vehicules' => "immatriculation VARCHAR(40) NOT NULL, modele VARCHAR(80), categorie_id INT, actif TINYINT NOT NULL DEFAULT 1, assurance_fin DATE, visite_fin DATE, vidange_le DATE",
    'indispos' => "moniteur_id INT, vehicule_id INT, debut DATETIME NOT NULL, fin DATETIME NOT NULL, motif VARCHAR(150)",
    'lecons' => "candidat_id INT NOT NULL, moniteur_id INT NOT NULL, vehicule_id INT NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, statut VARCHAR(10) NOT NULL DEFAULT 'planifiee', observation TEXT, INDEX(debut), INDEX(candidat_id)",
    'groupes' => "nom VARCHAR(80) NOT NULL, categorie_id INT, actif TINYINT NOT NULL DEFAULT 1",
    'membres' => "groupe_id INT NOT NULL, candidat_id INT NOT NULL, UNIQUE(groupe_id,candidat_id)",
    'seances' => "groupe_id INT NOT NULL, formateur_id INT, salle VARCHAR(60), theme VARCHAR(150), debut DATETIME NOT NULL, fin DATETIME NOT NULL, INDEX(debut)",
    'presences' => "seance_id INT NOT NULL, candidat_id INT NOT NULL, etat VARCHAR(10) NOT NULL, UNIQUE(seance_id,candidat_id)",
    'examens' => "candidat_id INT NOT NULL, type VARCHAR(10) NOT NULL, date_examen DATE NOT NULL, heure VARCHAR(5), lieu VARCHAR(150), numero VARCHAR(30), resultat VARCHAR(10) NOT NULL DEFAULT 'attente', remarque VARCHAR(250), INDEX(candidat_id)",
    'echeances' => "candidat_id INT NOT NULL, montant BIGINT NOT NULL, prevue_le DATE NOT NULL, INDEX(candidat_id)",
    'frais' => "candidat_id INT NOT NULL, libelle VARCHAR(150) NOT NULL, montant BIGINT NOT NULL, date_frais DATE NOT NULL, INDEX(candidat_id)",
    'paiements' => "numero INT NOT NULL UNIQUE, candidat_id INT NOT NULL, montant BIGINT NOT NULL, date_paiement DATE NOT NULL, mode VARCHAR(10) NOT NULL, note VARCHAR(250), utilisateur_id INT, annule_le DATETIME, annule_motif VARCHAR(250), annule_par INT, INDEX(candidat_id)",
    'journal' => "utilisateur_id INT, action VARCHAR(60) NOT NULL, detail VARCHAR(250), quand DATETIME NOT NULL",
];

function creer_table(string $nom, string $colonnes): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS $nom (id INT AUTO_INCREMENT PRIMARY KEY, $colonnes) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function installer_central(): void { foreach (CENTRALES as $t => $c) creer_table($t, $c); }
function installer_espace(int $id): void { foreach (TABLES as $t => $c) creer_table("c{$id}_$t", $c); }

/** Réglages et listes de départ : modifiables par le gérant (règles métier à confirmer), aucun tarif. */
function valeurs_depart(string $nom): void
{
    $r = ['ecole_nom' => $nom, 'ecole_adresse' => '', 'ecole_telephone' => '', 'duree_lecon' => '60',
        'pieces' => "Pièce d'identité / وثيقة الهوية\nExtrait de naissance / شهادة الميلاد\nCertificat médical / الشهادة الطبية\nPhotos d'identité / صور شمسية\nCarte de groupe sanguin / بطاقة فصيلة الدم",
        'msg_lecon' => "Bonjour {nom}, rappel : leçon de conduite le {date}.\nمرحبا {nom}، تذكير بدرس السياقة يوم {date}.\n{ecole}",
        'msg_examen' => "Bonjour {nom}, rappel : examen le {date}.\nمرحبا {nom}، تذكير بالامتحان يوم {date}.\n{ecole}",
        'msg_echeance' => "Bonjour {nom}, une échéance de {montant} est en retard.\nمرحبا {nom}، لديك قسط متأخر بمبلغ {montant}.\n{ecole}",
        'msg_piece' => "Bonjour {nom}, il manque à votre dossier : {piece}.\nمرحبا {nom}، ينقص ملفك: {piece}.\n{ecole}"];
    foreach ($r as $k => $v) inserer('reglages', ['cle' => $k, 'valeur' => $v]);
    foreach ([['A', 'Moto', 'Motorcycle', 'دراجة نارية', 0], ['B', 'Voiture', 'Car', 'سيارة', 1], ['C', 'Poids lourd', 'Truck', 'شاحنة', 0],
        ['D', 'Transport de personnes', 'Bus', 'نقل الأشخاص', 0], ['E', 'Remorque', 'Trailer', 'مقطورة', 0]] as [$code, $fr, $en, $ar, $actif])
        inserer('categories', ['code' => $code, 'nom_fr' => $fr, 'nom_en' => $en, 'nom_ar' => $ar, 'actif' => $actif]);
}

/** Crée l'auto-école, ses tables et son gérant. Laisse l'espace courant positionné dessus. */
function creer_client(string $nom, string $identifiant, string $motDePasse, array $licence, ?string $email = null, bool $demo = false, string $gerant = ''): array
{
    $identifiant = mb_strtolower(trim($identifiant));
    if (trim($nom) === '' || $identifiant === '') throw new Refus('champ_requis', 422);
    if (val('SELECT COUNT(*) FROM m_logins WHERE identifiant=?', [$identifiant])) throw new Refus('identifiant_pris', 409);
    $cid = inserer('m_clients', ['nom' => trim($nom), 'contact_email' => $email, 'demo' => (int)$demo, 'cree' => date('Y-m-d H:i:s'), 'debut' => date('Y-m-d')] + $licence);
    installer_espace($cid);
    espace($cid);
    valeurs_depart(trim($nom));
    $uid = inserer('utilisateurs', ['nom' => $gerant ?: trim($nom), 'identifiant' => $identifiant, 'hash' => password_hash($motDePasse, PASSWORD_DEFAULT), 'role' => 'gerant']);
    q('INSERT INTO m_logins (identifiant,client_id,utilisateur_id) VALUES (?,?,?)', [$identifiant, $cid, $uid]);
    return [$cid, $uid];
}
