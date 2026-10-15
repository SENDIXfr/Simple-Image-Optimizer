# Simple Image Optimizer

Plugin WordPress développé pour SENDIX : redimensionnement local de JPEG, PNG et WebP, file AJAX persistante, simulation, mise à jour des métadonnées et optimisation facultative des uploads.

Le plugin installable est contenu dans `simple-image-optimizer/`. Le ZIP de distribution est généré dans `dist/simple-image-optimizer-1.0.0.zip`.

Documentation complète : [simple-image-optimizer/readme.txt](simple-image-optimizer/readme.txt). Analyse de la référence : [ANALYSE-V3.md](ANALYSE-V3.md). Résultats et limites de validation : [VALIDATION.md](VALIDATION.md).

## Installation

Extensions → Ajouter une extension → Téléverser une extension → sélectionner le ZIP → activer. L’outil apparaît dans **Outils → Simple Image Optimizer**.

## Développement et tests

PHP 8.1+, WordPress 6.5+. GD ou Imagick pour modifier les images ; OpenSSL pour les sauvegardes. Aucune dépendance d’exécution supplémentaire du plugin.

`tests/install.php` et `tests/integration.php` ciblent exclusivement un site WordPress jetable sous `.dev/wordpress/`. L’intégration SQLite officielle est utilisée uniquement dans cet environnement de test et n’est pas livrée dans le plugin. Le test d’intégration réinitialise les pièces jointes et tables opérationnelles de ce site jetable.

Sur Windows, activer explicitement les extensions disponibles :

```powershell
php -d extension=gd -d extension=exif -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl -d memory_limit=512M tests/install.php
php -d extension=gd -d extension=exif -d extension=mbstring -d extension=pdo_sqlite -d extension=mysqli -d extension=openssl -d memory_limit=512M tests/integration.php
```

Les vérifications `is_readable()` et `is_writable()` de PHP nécessitent un jeton Windows qui peut réellement lire/écrire le dossier ; une isolation par ACL peut renvoyer faux même si un autre outil accède aux fichiers. Les tests ont été exécutés avec les permissions natives du compte utilisateur.

Le script autonome à la racine est conservé comme référence historique. Ne le déployez pas avec le plugin.
