# Cahier des charges de Masar / مسار — gestion d'auto-école

Version du document : 0.2 (cadrage, sans code) — statut : **à valider par le propriétaire**.
Les points marqués **[À CONFIRMER]** sont des hypothèses métier à faire vérifier (réglementation, usages locaux). Aucun prix ni offre n'est fixé ici : ils sont saisis par le propriétaire.

## 1. Objet et périmètre

Masar aide une auto-école algérienne (un gérant, une secrétaire, quelques moniteurs, quelques véhicules) à remplacer le cahier papier et le tableur : suivre chaque candidat de l'inscription jusqu'au permis, planifier cours et leçons de conduite sans conflit, préparer les examens, encaisser par tranches et relancer.

Hors périmètre de la v1 : comptabilité générale, paie des moniteurs, passage de l'examen officiel lui-même (géré par l'administration), paiement en ligne automatisé (voir §9), application iOS native.

Cadre technique (imposé par `docs/NOUVELLE-APPLICATION.md`) : PHP / MySQL, `https://masar.jawladev.com/`, publication FTPS, multisite (un client = ses tables), interface FR (source) / EN / AR (RTL), thème clair / sombre, PWA + Android (TWA).

## 2. Métiers de l'auto-école en Algérie

### 2.1 Parcours d'un candidat
1. **Inscription** : choix de la catégorie de permis, constitution du dossier, premier versement.
2. **Formation au code** : cours collectifs en salle (séances planifiées, présence), séries de questions / tests blancs.
3. **Examen du code** (organisé par l'administration, convocation par date).
4. **Formation à la conduite** : leçons individuelles (heures) avec un moniteur et un véhicule ; phase « créneau » (manœuvres) puis circulation.
5. **Examen de créneau** (manœuvres), puis **examen de conduite** (circulation) **[À CONFIRMER : ordre, nom exact et conditions de chaque épreuve selon la wilaya et la catégorie]**.
6. **Obtention** (ou échec et nouvelle présentation) ; clôture du dossier.

### 2.2 Catégories de permis
Catégories courantes à proposer en liste paramétrable par l'auto-école : A1/A (motos), B (voiture), C (poids lourd), D (transport de personnes), E (remorque) **[À CONFIRMER : liste officielle et volumes d'heures par catégorie]**. Chaque catégorie porte : nombre d'heures de code, nombre d'heures de conduite prévues, tarif (saisi par l'auto-école).

### 2.3 Dossier du candidat (pièces)
Pièces habituelles **[À CONFIRMER]** : copie de la pièce d'identité, extrait de naissance, certificat médical, photos d'identité, groupe sanguin, éventuellement attestation de résidence. Chaque pièce : fournie / manquante / expirée, avec fichier joint (photo ou PDF) et date de validité. Alerte « dossier incomplet » avant la date de dépôt. Candidat mineur (motos notamment) : autorisation du tuteur et coordonnées de celui-ci **[À CONFIRMER : âges minimaux par catégorie]**.

### 2.4 Cours de code
Séances collectives (salle, horaire, formateur, groupe de candidats), présence par séance, thèmes traités, historique de présence consultable par candidat. Suivi du niveau : notes aux tests blancs (saisie manuelle en v1).

### 2.5 Conduite et planning
Une leçon = un candidat + un moniteur + un véhicule + un créneau (durée par défaut paramétrable, ex. 1 h). Règles de non-conflit : un moniteur, un véhicule et un candidat ne peuvent pas être à deux endroits à la fois ; véhicule indisponible (panne, visite technique, assurance) bloque la planification ; absences et congés du moniteur. Suivi : heures réalisées / prévues, observation du moniteur après chaque leçon, absence du candidat (excusée ou non).

### 2.6 Examens
Convocation par candidat : type (code / créneau / conduite), date, heure, lieu, numéro de passage, résultat (admis / ajourné / absent), nombre de tentatives. Une session d'examen regroupe plusieurs candidats. Un échec ouvre une nouvelle tentative (et d'éventuelles heures complémentaires à facturer). Rappel avant l'examen.

### 2.7 Paiements par tranches
Prix de la formation saisi par l'auto-école ; échéancier en tranches (nombre, montants, dates) ; encaissement partiel, reçu numéroté (imprimable / PDF), solde restant, retard. Modes : espèces, virement, CCP / Baridimob, chèque **[À CONFIRMER]** — enregistrés manuellement. Heures supplémentaires et frais de nouvelle présentation facturables en plus. Monnaie : dinar algérien (DA). Un reçu n'est jamais supprimé ni son numéro réutilisé : il s'annule avec motif, et l'annulation est journalisée. Abandon ou transfert d'un candidat : solde arrêté et remboursement éventuel enregistré, selon les conditions de l'auto-école.

### 2.8 Rappels
Rappels de leçon (la veille), de cours, d'examen (J-3 et J-1), d'échéance de paiement, de pièce manquante / expirée, d'entretien véhicule. Canaux : notification dans l'application, e-mail ; message prérédigé à envoyer par WhatsApp ou SMS depuis le téléphone de la secrétaire (lien `wa.me` — pas d'envoi automatique en v1, pas de service payant à inventer).

### 2.9 Reprise de l'existant
Une auto-école arrive avec des candidats en cours de formation : saisie ou import CSV des candidats, avec heures déjà faites, épreuves déjà réussies et solde restant dû.

## 3. Profils et droits

| Profil | Accès |
|---|---|
| **Gérant** | Tout : tableau de bord, finances, réglages, utilisateurs, catégories, tarifs, véhicules, exports. |
| **Secrétaire** | Candidats, dossiers, planning, examens, encaissements et reçus ; pas de réglages financiers ni de gestion des utilisateurs. |
| **Moniteur** | Son planning, la liste de ses candidats, présence et observations ; aucune donnée financière. |
| **Candidat** (lien personnel / QR, sans mot de passe) | Lecture seule : prochaines leçons, examens, solde et échéances, pièces manquantes. Lien révocable, sans donnée des autres candidats. |

Un compte « éditeur » (console JawlaDev) est séparé et ne fait pas partie de ces profils (§8).

## 4. Écrans

**Gérant / secrétaire**
- Connexion (seule page publique, avec le lien discret « Pas encore client ? Essayer gratuitement » → `https://jawladev.com/#masar/essai`).
- Tableau de bord : leçons du jour, examens à venir, échéances en retard, dossiers incomplets, taux de réussite.
- Candidats : liste filtrable (catégorie, statut, solde), recherche, fiche candidat (identité, dossier / pièces, progression code et conduite, leçons, examens, paiements, notes, lien / QR candidat).
- Nouveau candidat (assistant : identité → catégorie → pièces → échéancier).
- Planning : vues jour / semaine par moniteur, par véhicule, par salle ; création par glisser-déposer ; détection de conflits.
- Cours de code : séances, groupes, feuille de présence.
- Examens : sessions, convocations, saisie des résultats, nouvelle tentative.
- Paiements : encaissements, reçus, échéances en retard, état de caisse du jour.
- Moniteurs et véhicules : fiches, disponibilités, documents (assurance, visite technique, autorisation d'enseigner du moniteur **[À CONFIRMER]**, échéances).
- Rappels : file des rappels, modèles de messages FR / EN / AR.
- Statistiques et exports (CSV / PDF).
- Réglages : auto-école (nom, logo, adresse, téléphone), catégories et tarifs, durée des leçons, modèles de messages, utilisateurs et rôles, sauvegarde.
- Aide (Naïm), nouveautés, langue / thème.

**Moniteur** : mon planning (jour / semaine), fiche leçon (présent / absent, observation, heures), mes candidats.

**Candidat (lien / QR)** : page unique, mobile d'abord : prochains rendez-vous, examens, solde et prochaine échéance, pièces à fournir, coordonnées de l'auto-école.

**Éditeur** : console distincte (clients, évaluations, licences) via la route signée `/jawla-admin/v1/…`.

## 5. Modèle de données (préfixe par client)

Toutes les tables ci-dessous sont propres au client (préfixe ou base dédiée selon le modèle multisite de Mahd / Sijil).

- `ecole` : paramètres de l'auto-école (nom, logo, devise, durée de leçon, langue par défaut).
- `utilisateurs` : id, nom, rôle (gerant / secretaire / moniteur), identifiant, mot de passe haché, actif, langue.
- `categories` : code (A1, A, B, C, D, E…), libellé FR / EN / AR, heures de code et de conduite prévues, tarif.
- `candidats` : id, nom, prénom (+ forme arabe), date de naissance, téléphone, e-mail, adresse, catégorie, statut (inscrit / code / conduite / examen / obtenu / abandon), date d'inscription, moniteur référent, jeton du lien / QR (hash, expiration), notes.
- `pieces` : id, candidat, type, statut, date de validité, fichier.
- `vehicules` : id, immatriculation, modèle, catégorie, boîte, actif, échéances (assurance, visite technique, vidange).
- `moniteurs` : utilisateur, téléphone, catégories enseignées, échéance de l'autorisation d'enseigner.
- `salles` (option) : id, nom.
- `groupes` / `groupes_candidats` : groupe de code (nom, catégorie, période) et ses membres.
- `disponibilites` : id, ressource (moniteur / véhicule), début, fin, motif (congé, panne…).
- `seances_code` : id, date, début, fin, salle, formateur, thème, groupe.
- `presences_code` : séance, candidat, présent / absent / excusé.
- `lecons` : id, candidat, moniteur, véhicule, début, fin, statut (planifiée / faite / absent / annulée), observation, heures décomptées.
- `sessions_examen` : id, type (code / créneau / conduite), date, lieu.
- `examens` : id, session, candidat, numéro de tentative, heure / numéro de passage, résultat, remarque.
- `contrats` : id, candidat, catégorie, prix total (saisi), remise, date.
- `echeances` : id, contrat, rang, montant, date prévue, statut.
- `frais` : id, contrat, type (heure supplémentaire / nouvelle présentation / autre), montant, date ; s'ajoute au solde.
- `paiements` : id, contrat, échéance (option), montant (négatif pour un remboursement), date, mode, numéro de reçu, utilisateur, annulé (date, motif, auteur).
- `rappels` : id, type, cible, échéance d'envoi, canal, statut, modèle.
- `modeles_messages` : clé, FR / EN / AR.
- `journal` : qui a fait quoi, quand (traçabilité des encaissements et modifications de résultats).
- Tables techniques : `sessions`, `migrations`, `abonnement` (licence, plan, limites).

Règles : suppression logique des candidats (archivage) ; montants en entiers (centimes) ; heures en UTC côté base, affichées en heure d'Algérie ; données personnelles minimales, accès au dossier journalisé.

## 6. Réutilisations

Je n'ai accès ici qu'au dépôt Masar : ce qui suit est la liste de ce qui **doit** être repris, à vérifier par lecture de `lib` et de Mahd au démarrage du développement, sans recoder.

**De `rayanem-dev/lib` (copie telle quelle)** : `basdepage`, `boutoninstaller`, `manifest.json` / `sw.js`, `naim` (+ `naim-kb.json` FR / EN / AR), `themedynamique`, gabarit `hebergement/` (FTPS, `.htaccess`, en-têtes), sauvegardes multisites.

**De Mahd (adapter) [À VÉRIFIER dans le dépôt]** : agenda / planning avec détection de conflits (leçons, séances), abonnements et licences (limites par plan, route `/jawla-admin/v1/`), moteur de rappels, suivi des paiements et reçus, génération et lecture de QR (lien candidat), authentification multisite.

**De Sijil** : modèle PHP / MySQL multisite de référence si Mahd diverge.

**Propre à Masar (à écrire)** : parcours candidat et statuts, dossier de pièces, règles code / créneau / conduite, planification moniteur + véhicule + candidat, sessions d'examen, échéancier par tranches.

## 7. Version Android (TWA)

PWA complète (manifest, `sw.js`, `icon-512.png`) puis habillage **Trusted Web Activity** : package Android pointant vers `https://masar.jawladev.com/`, fichier `assetlinks.json` à la racine, icônes et écran de démarrage depuis le logo. Mode hors-ligne limité : planning du jour et fiche candidat consultables en cache, les écritures nécessitent le réseau. Notifications : web push si disponible, sinon rappels dans l'application et par e-mail. Aucune clé de signature dans le dépôt : le propriétaire la crée et la conserve. Publication sur Google Play : décision du propriétaire.

## 8. Contrat avec la vitrine et règles transverses

- Fichiers racine : `version.json`, `icon-512.png`, `nouveautes.json`, `naim-kb.json` ; version `AAAA.MM.JJ.n`.
- `.htaccess` : HTTPS, `no-cache` ciblé, CORS limité à `https://jawladev.com`, en-têtes de sécurité.
- Pas d'accès démo public ; démo `demo` / `demo`, société fictive, remise à zéro chaque nuit, envoyée seulement après inscription via la vitrine.
- Route `/jawla-admin/v1/…` signée (lecture des clients, évaluations et licences idempotentes), une clé propre à Masar, aucune donnée métier ni mot de passe dans les réponses.
- Boutons flottants sans aucun chevauchement (Naïm bas gauche, WhatsApp au-dessus, pied de page bas droite), contrôle par mesure à chaque livraison.
- Aucune donnée réelle de candidat dans la démo, les captures et le kit : jeu d'essai fictif uniquement.
- Kit commercial : manuel, présentation, flyer, dépliant, e-mails FR / EN / AR avec QR.
- Secrets (`FTP_*`, `DB_*`, `INSTALL_KEY`) uniquement dans GitHub ; jamais dans le dépôt.

## 9. Protection des données et sécurité

Données personnelles sensibles (identité, certificat médical, photos) : accès par rôle, fichiers hors dossier public (servis par script contrôlé), liens candidat à jeton aléatoire révocable, journal d'accès, sauvegarde quotidienne, export et suppression sur demande de l'auto-école. Reçus et documents imprimables en arabe : rendu de droite à gauche et police arabe à vérifier dès la maquette. Conformité à la loi algérienne de protection des données personnelles **[À CONFIRMER auprès du propriétaire]**.

## 10. Plan de réalisation (après accord)

1. **Maquette** FR / EN / AR (écrans §4 : tableau de bord, fiche candidat, planning, paiements, page candidat).
2. **Socle** : multisite, connexion, rôles, réglages, briques `lib`.
3. **Candidats, dossiers, paiements par tranches, reçus.**
4. **Planning** (leçons, séances, conflits), moniteurs et véhicules.
5. **Examens** et statistiques.
6. **Rappels**, page candidat / QR.
7. **Contrat vitrine**, tests complets (§8 de `NOUVELLE-APPLICATION`), kit, TWA.

Aucun développement lourd avant l'accord du propriétaire sur ce cahier et la maquette.

## 11. Questions au propriétaire

1. Catégories de permis à couvrir en v1 (B seul, ou A / C / D aussi) ? Volumes d'heures de code et de conduite par catégorie ?
2. Épreuves exactes à suivre : code, créneau, conduite — ordre, noms officiels, et la réalité locale (qui convoque, comment) ?
3. Pièces du dossier : liste exacte à exiger, avec ou sans fichiers joints ?
4. Taille cible d'une auto-école cliente (nombre de moniteurs, véhicules, candidats actifs) et plans / limites d'abonnement ? (prix : à vous)
5. Rappels : e-mail + messages WhatsApp prérédigés suffisent-ils, ou souhaitez-vous des SMS (service payant, fournisseur à choisir par vous) ?
6. Accès candidat par lien / QR en lecture seule suffit-il, ou faut-il aussi des tests de code en ligne (banque de questions à fournir : droits d'auteur) ?
7. Paiement en ligne (CIB / Edahabia / Baridimob) : hors v1, enregistrement manuel seulement ?
8. Android : TWA seule, publication sur Google Play (compte développeur à votre nom) ou installation directe ?
9. Autoriser-vous la lecture de `lib` et de Mahd dans cette session pour confirmer les briques réutilisables (§6) ?
10. Ordre de passage : démarrer par la maquette dès Jard, Nadi, Sila et Madar livrées, ou plus tôt ?
11. Une auto-école cliente peut-elle avoir plusieurs agences (succursales) à gérer dans un même compte ?
12. Reprise de l'existant : la saisie manuelle suffit-elle, ou faut-il un import CSV dès la v1 ?
