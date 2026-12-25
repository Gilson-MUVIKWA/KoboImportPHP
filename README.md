# KoboImport PHP — importateur Excel/CSV vers KoboToolbox

Application PHP installable sous WAMP/XAMPP pour importer des données Excel/CSV dans un projet KoboToolbox existant. L'application est générique : connexion par token, sélection du projet, chargement du schéma du formulaire, mapping des colonnes, simulation puis import.

## Fonctionnalités réelles (version corrigée)

- Connexion à KoboToolbox via token API (`/me/?format=json` pour validation).
- Serveurs pris en charge : `https://kf.kobotoolbox.org` (Global) et `https://eu.kobotoolbox.org` (EU).
- Liste des projets/formulaires accessibles (`/api/v2/assets/?asset_type=survey`) avec pagination.
- Récupération du schéma réel du formulaire depuis `content.survey` / `content.choices` (fallback `form.json`).
- Import de fichiers `.xlsx`, `.xls`, `.csv` (UTF-8, séparateur CSV auto-détecté).
- Mapping automatique + manuel des colonnes Excel vers les champs Kobo (nom technique / chemin de groupe).
- Prévisualisation des données avant import.
- Simulation (dry-run) sans envoi à Kobo.
- Import test (1 ligne) et import complet.
- Rapport par ligne (succès / erreurs) avec numéro de ligne Excel.
- Reprise possible via "ligne de départ".
- Normalisation de base : dates, entiers, décimaux, choix multiple (`select_multiple` séparé par espace/`;`), géopoint texte.
- **Médias (image/audio/video/fichier)** : supporté si le fichier local existe. La valeur Excel doit être le chemin complet du fichier (recommandé) ou le nom du fichier + dossier média renseigné dans l'UI. L'importeur envoie la soumission via OpenRosa et joint le fichier.

## Prérequis

- WAMP/XAMPP avec PHP 8.1+ (testé avec PHP 8.3).
- Extensions PHP : `curl`, `mbstring`, `json`, `xml`, `zip`.
- Composer.
- Accès réseau HTTPS vers le serveur KoboToolbox.

## Installation (WAMP)

1. Copier le dossier du projet dans `C:\wamp64\www\KoboImportPHP` (ou renommer le dossier en `KoboImport` si vous préférez).
2. Ouvrir un terminal dans le dossier du projet.
3. Installer les dépendances :
   - `composer install`
4. Vérifier que les extensions PHP sont activées dans le PHP CLI et Apache utilisés par WAMP.
5. Démarrer WAMP.
6. Ouvrir dans le navigateur :
   - `http://localhost/KoboImportPHP/` (ou `http://localhost/KoboImport/` selon le nom du dossier)

## Utilisation

1. Choisir le serveur (Global ou EU).
2. Coller le token API KoboToolbox (compte Kobo > sécurité / API key).
3. Cliquer sur **Connecter** pour charger les projets.
4. Sélectionner un projet puis cliquer sur **Charger les questions**.
5. Charger un fichier Excel/CSV puis cliquer sur **Lire et prévisualiser**.
6. Vérifier/corriger le mapping des colonnes.
7. Cliquer sur **Simuler (sans envoi)** pour vérifier les payloads.
8. Cliquer sur **Importer 1 ligne test**.
9. Vérifier la soumission dans KoboToolbox.
10. Lancer **Importer toutes les lignes** si le test est correct.

### Format Excel pour les champs image/média

- Recommandé : mettre le **chemin complet** du fichier dans la cellule.
  - Exemple : `C:\Users\gilso\OneDrive\Desktop\local_send\Print\IMG_20241027_160210.jpg`
- Alternative : mettre seulement le nom du fichier (ex: `IMG_20241027_160210.jpg`) et renseigner le **Dossier média** dans l'écran d'import.
- `[Image 1]` ne fonctionne pas (ce n'est pas un fichier réel). Utilisez le vrai chemin ou le vrai nom de fichier.
- Le fichier doit exister sur la machine qui exécute l'import (serveur WAMP local).
- Formats courants acceptés : jpg/jpeg/png/gif/webp/mp3/mp4/pdf, etc.

## Endpoint Kobo utilisé pour les soumissions

- Endpoint principal (KPI v2, JSON) : `POST /api/v2/assets/{uid}/data/?format=json`
- Repli automatique (OpenRosa) en cas d'échec du endpoint principal : `POST https://kc.../submission` (XML multipart)

Le code vérifie la réponse HTTP/JSON de l'API avant de compter une soumission comme réussie.

## Formats et limites

- Fichiers supportés : `.xlsx`, `.xls`, `.csv`.
- Taille max upload applicative : 15 Mo (peut aussi être limitée par `php.ini`).
- Limite de lecture UI : 5000 lignes utiles max (sécurité mémoire).
- Les valeurs vides ne sont pas envoyées.
- `select_multiple` : valeurs séparées par espace, `;`, `,` ou `|` (normalisées en espaces).
- Dates Excel : converties en `YYYY-MM-DD` ou ISO datetime selon la valeur.

## Limites connues / points à vérifier selon formulaire

- **Groupes répétitifs (`repeat`)** : support partiel uniquement (pas d'import complet de structures répétées imbriquées). L'UI affiche un avertissement.
- **Médias (photo/audio/video/fichier)** : téléversement supporté via endpoint OpenRosa (`/submission`) quand un chemin/nom de fichier valide est fourni. Le fichier doit être accessible localement par le serveur WAMP. Le nom de fichier est assaini avant envoi.
- **Types complexes** (géoshape/geotrace, contraintes avancées, calculs, logique de pertinence) : l'import envoie les valeurs mappées, mais la validation finale dépend du formulaire Kobo/XLSForm.
- **Contraintes serveur/formulaire** : certaines versions déployées peuvent exiger des champs spécifiques.
- **Doublons** : l'outil n'a pas de déduplication distante côté Kobo (uniquement reprise locale par ligne de départ). Tester avant import massif.
- **Pas d'annulation automatique** : une soumission envoyée doit être supprimée/corrigée dans Kobo si nécessaire.

## Sécurité

- Le token Kobo est stocké uniquement en session PHP côté serveur (pas en fichier, pas en base, pas en URL).
- Protection CSRF sur les actions POST.
- Validation basique des entrées (serveur autorisé, UID, fichier).
- Échappement HTML côté interface.
- `.htaccess` fourni pour désactiver l'indexation et limiter l'accès aux dossiers internes (Apache/WAMP).

Recommandations supplémentaires pour un usage partagé/public :
- ajouter une authentification applicative,
- placer l'app derrière HTTPS,
- limiter l'accès réseau,
- configurer des logs serveur sans données sensibles.

## Tests

Une suite de tests locale est fournie (`tests/run.php`) :

- vérification syntaxe PHP (`php -l`)
- tests de normalisation/mapping
- tests de lecture Excel/CSV (XLSX/CSV, accents, dates, lignes vides, en-têtes dupliqués)
- tests du client Kobo (validation serveur/token, construction XML OpenRosa)
- test d'intégration local avec serveur mock Kobo (auth, liste assets, soumission)

### Exécuter les tests (Windows / WAMP)

Dans le dossier du projet :

```powershell
C:\wamp64\bin\php\php8.3.14\php.exe -l index.php
C:\wamp64\bin\php\php8.3.14\php.exe -l api.php
C:\wamp64\bin\php\php8.3.14\php.exe tests/run.php
```

(Adaptez le chemin PHP selon votre version WAMP.)

## Dépannage

- **Erreur cURL/SSL** : vérifier que l'extension `curl` est active et que le poste a accès HTTPS.
- **Fichier non lu** : vérifier extensions `zip`/`xml` et format du fichier.
- **401/403 Kobo** : token invalide ou permissions insuffisantes.
- **400 Kobo lors de l'import** : champ requis manquant, type invalide, choix non conforme au formulaire.
- **Le projet n'apparaît pas** : vérifier le serveur (Global/EU), le token, et que le compte a accès au formulaire.

## Structure du projet

- `index.php` : interface web
- `api.php` : endpoint AJAX (connexion, schéma, prévisualisation, simulation/import)
- `src/KoboClient.php` : client API KoboToolbox
- `src/ExcelReader.php` : lecture Excel/CSV
- `src/helpers.php` : utilitaires / CSRF / validation
- `tests/run.php` : tests automatisés locaux
- `tests/mock_kobo_router.php` : mock API Kobo pour tests d'intégration locaux
