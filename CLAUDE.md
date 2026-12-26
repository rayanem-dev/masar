Lire d'abord docs/NOUVELLE-APPLICATION.md (règles du propriétaire, briques de `rayanem-dev/lib`, contrat avec la vitrine) puis docs/CAHIER-DES-CHARGES.md.

# Masar / مسار : gestion d'auto-école

Répondre et écrire les commits en français. Interface en français (source), anglais, arabe (de droite à gauche). Logo : `assets/logo-masar.webp` (bleu nuit et bleu, route sinueuse et coche).

## Cadre
- Application de l'écosystème JawlaDev, servie sur `https://masar.jawladev.com/` (sous-domaine, base et boîte `masar@` créés par le propriétaire chez l'hébergeur). Dépôt privé ; publication par FTPS (`hebergement.yml`), PHP / MySQL comme les autres applications (modèle : Mahd ou Sijil), multisite (un client = ses tables).
- **Vague 3** (après Jard, Nadi, Sila, Madar) : on commence par le cadrage et la maquette ; pas de développement lourd avant l'accord du propriétaire.
- La session « JawlaDev » (vitrine) supervise : elle active la fiche quand tu annonces « prête pour la vitrine ». Prix et offres : saisis par le propriétaire, jamais inventés. Aucune donnée réelle de candidat dans les captures ni la démo.

## Première tâche (cadrage, sans code)
Écris `docs/CAHIER-DES-CHARGES.md` : métiers de l'auto-école en Algérie (candidats, dossiers, cours de code et de conduite, planning moniteurs / véhicules, examens code / créneau / conduite, paiements par tranches, rappels, documents), profils (gérant, secrétaire, moniteur, candidat via lien / QR), écrans, modèle de données, ce qui se réutilise de `lib` et de Mahd (agenda, abonnements, rappels, paiements, QR), version Android (TWA). Puis envoie-moi un résumé en 15 lignes avec tes questions au propriétaire.

## État (26/12)
Développement autorisé par le propriétaire le 26/12. Application dans `web/` (voir `README.md`). Règles métier algériennes (catégories, heures, épreuves, pièces) encore à confirmer : elles restent modifiables dans les réglages. Aucun tarif par défaut.
Version unique `AAAA.MM.JJ.n` (`web/version.json`) ; tests avant chaque livraison : `tests/`.
