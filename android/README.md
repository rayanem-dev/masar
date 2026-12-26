# Application Android (TWA) — com.jawladev.masar

À faire après la mise en ligne de masar.jawladev.com. Voir `docs/PLAN-ANDROID.md`.

1. Créer la clé (à conserver hors du dépôt, avec une copie de secours) :
   `keytool -genkeypair -v -keystore masar-android.keystore -alias masar -keyalg RSA -keysize 2048 -validity 10000`
2. Secrets GitHub : `ANDROID_KEYSTORE_B64` (`base64 -w0 masar-android.keystore`), `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS` (`masar`), `ANDROID_KEY_PASSWORD`.
3. Lancer l'action « Android (paquet signé) » : elle produit l'APK et l'AAB.
4. Publier `web/.well-known/assetlinks.json` avec l'empreinte SHA-256 de la clé (`keytool -list -v -keystore masar-android.keystore`), puis republier le site.
