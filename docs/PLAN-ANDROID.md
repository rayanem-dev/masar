# Masar : plan Android (TWA)

Statut : plan seulement, rien n'est construit. À lancer après la PWA en ligne et l'accord du propriétaire.

## Choix
Trusted Web Activity : l'application Android affiche `https://masar.jawladev.com/`. Un seul code ; les mises à jour passent par le serveur.

| Élément | Valeur |
|---|---|
| Nom | Masar (مسار) |
| Identifiant | `com.jawladev.masar` |
| Adresse | `https://masar.jawladev.com/` |
| Outil | Bubblewrap |
| Icônes | tirées de `assets/logo-masar.webp` (192, 512, version « maskable ») |

## Préalables
1. PWA complète : `manifest.json`, `sw.js` avec gestionnaire `fetch`, `icon-512.png`, HTTPS.
2. Briques `basdepage` et `boutoninstaller` de `lib` en place.
3. `https://masar.jawladev.com/.well-known/assetlinks.json` avec l'empreinte SHA-256 de la clé de signature (et celle de Google Play si l'application y est publiée).
4. `.htaccess` : ne pas bloquer le dossier `.well-known`, et vérifier que la publication FTPS l'envoie bien.

## Étapes
1. Générer le projet avec Bubblewrap dans `android/`.
2. Le propriétaire crée et conserve la clé de signature ; ni la clé ni son mot de passe ne vont dans le dépôt (secrets GitHub).
3. Construire l'APK (essai) et l'AAB (Google Play) par GitHub Actions.
4. Essais sur téléphone : plein écran sans barre d'adresse, connexion conservée, liens `wa.me`, envoi d'une photo de pièce, impression d'un reçu, arabe de droite à gauche, coupure réseau.

## Hors ligne (v1)
Consultation en cache du planning du jour seulement ; toute écriture demande le réseau. Le cache est vidé à la déconnexion (données personnelles des candidats).

## Décisions du propriétaire
- Publication sur Google Play (compte à son nom) ou installation directe de l'APK ?
- Qui garde la copie de secours de la clé de signature ?
