# Masar / مسار — gestion d'auto-école

Application JawlaDev : `https://masar.jawladev.com/` (PHP 8.1+ / MySQL, multisite : un client = ses tables). Interface française, anglaise et arabe.

| Dossier | Contenu |
|---|---|
| `web/` | le site publié : interface (`app.js`), API (`api.php`), console éditeur (`editeur.php`), route `/jawla-admin/v1/` |
| `docs/` | cahier des charges, plan Android, maquette |
| `outils/` | aide → `naim-kb.json`, kit commercial, configuration de publication |
| `kit/` | manuel, présentation, flyer, dépliant, e-mails (FR / EN / AR) |
| `tests/` | API, traductions, parcours des écrans |

## Tester (MariaDB, PHP, Node, Playwright)
```sh
tests/serveur.sh
node --test tests/traductions.test.js tests/api.test.js
tests/serveur.sh && node tests/ecrans.js   # repartir d'une base neuve
```

## Mettre en ligne (propriétaire)
1. Chez l'hébergeur : sous-domaine `masar`, certificat, base MySQL, boîte `masar@`.
2. Dans GitHub : les secrets et la variable listés en tête de `.github/workflows/hebergement.yml`.
3. Actions → « Publier masar.jawladev.com » → Run workflow.
4. Chez l'hébergeur, tâche planifiée chaque nuit : `php <dossier du site>/cron.php` (sauvegardes et démo).
5. Console : `https://masar.jawladev.com/editeur.php`. Coller la clé `JAWLA_ADMIN_KEY` dans la console JawlaDev.

La clé `BACKUP_KEY` est à conserver à part : sans elle, les sauvegardes sont illisibles.

## Livrer une version
Changer `web/version.json`, ajouter l'entrée en tête de `web/nouveautes.json`, lancer `python3 outils/aide.py` et `node outils/kit.js`, puis les tests.
