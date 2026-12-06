# SimpleWorkout_Site

Application Laravel 12 de gestion de programmes d'entraînement : workouts (splits), jours, exercices,
séances avec séries enregistrées, historique, workouts publics et administration des comptes.
Projet du cours 420-5H6-MO (Collège Montmorency).
En local, l'application tourne dans Docker Compose (PHP 8.2, Apache, MySQL 8.4). Elle expose une API REST
protégée par Sanctum et une interface Vue sur `/app`.
En production : https://simpleworkout.onrender.com

Architecture détaillée : [docs/architecture.md](docs/architecture.md)

## Prérequis et installation

Prérequis :

- Git
- Docker Desktop (démarré)
- Sous Windows : WSL2

### Installation sur un nouveau poste

```powershell
git clone https://github.com/loicAubinL/SimpleWorkout_Site.git
cd SimpleWorkout_Site
Copy-Item .env.example .env
```

> Sur macOS ou Linux : `cp .env.example .env`

Vérifier les valeurs de `.env` (base de données, identifiants, clés reCAPTCHA), puis :

```powershell
docker compose config --quiet
docker compose up --build -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan storage:link
```

> `key:generate` seulement à la première installation.
> `storage:link` rend accessibles les fichiers programme JSON téléversés.
> `SANCTUM_STATEFUL_DOMAINS` doit contenir le domaine de la page (en local : `localhost:8080`, valeur de
> `.env.example`) pour que l'interface Vue utilise la session Sanctum.

Compiler l'interface Vue (`public/build/` n'est pas dans Git : sans cette étape, `/app` ne s'affiche pas) :

```bash
docker compose run --rm --user "$(id -u):$(id -g)" node npm ci
docker compose run --rm --user "$(id -u):$(id -g)" node npm run build
```

> Sous PowerShell, retirer l'option `--user "$(id -u):$(id -g)"`.

#### Sous WSL : erreur de permissions sur storage/

Si Laravel ne peut pas écrire dans `storage/` ou `bootstrap/cache/` :

```bash
sudo chgrp -R 33 storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

(33 correspond au groupe www-data d'Apache dans le conteneur.)

### Migrations et données de démonstration

| Commande                                                   | Effet                                                 |
| ---------------------------------------------------------- | ----------------------------------------------------- |
| `docker compose exec app php artisan migrate`              | Applique les nouvelles migrations (garde les données) |
| `docker compose exec app php artisan db:seed`              | Ajoute les données de démo (sur une base vide)        |
| `docker compose exec app php artisan migrate:fresh --seed` | **Efface toute la base**, puis recrée tables et démo  |
| `docker compose exec app php artisan migrate:status`       | État des migrations                                   |

Le seeder crée trois comptes, des splits réalistes (Push Pull Legs, Upper / Lower, Full Body, etc.)
avec leurs jours et exercices, un workout sauvegardé et six semaines d'historique de séances pour le compte démo.

## Comptes de test

Après le seeder (mot de passe : `password`) :

| Courriel                   | Rôle      | Contenu                                                                        |
| -------------------------- | --------- | ------------------------------------------------------------------------------ |
| `demo@example.test`        | `member`  | Split actif PPL (public), Full Body débutant (privé), historique, 1 sauvegarde |
| `alex@example.test`        | `member`  | Upper / Lower et Bras express (publics), un workout privé                      |
| `responsable@example.test` | `manager` | Accès à `/administration`                                                      |

Ces comptes n'existent qu'en local (seeder). Aucun compte de production n'est documenté ici.

## Utilisation

- Site : http://localhost:8080
- MySQL (Workbench) : `127.0.0.1:3307`, identifiants de `.env`
    > Dans `.env`, garder `DB_HOST=db` et `DB_PORT=3306` : c'est le port interne au réseau Docker.
    > Le port `3307` sert seulement à se connecter depuis l'hôte (Workbench).

## Frontend Vue

Le service `node` de `compose.yaml` (image `node:26-alpine`, port 5173) est dans le profil `frontend` :
il n'est pas lancé par `docker compose up`.

L'option `--user` évite que les fichiers créés appartiennent à root sous WSL.
Les dépendances sont installées avec `npm ci` (voir Installation), selon `package-lock.json`.

Développement (Vite, rechargement à chaud) :

```bash
docker compose run --rm --service-ports --user "$(id -u):$(id -g)" node npm run dev -- --host
```

Pendant que Vite tourne, le fichier `public/hot` existe et la directive `@vite` charge les fichiers depuis
le serveur Vite (port 5173). Si le serveur est arrêté brutalement et que `public/hot` reste, le supprimer :
sinon les pages cherchent un serveur Vite absent. `public/hot` est ignoré par Git.

Compilation :

```bash
docker compose run --rm --user "$(id -u):$(id -g)" node npm run build
```

Produit `public/build/` (manifest lu par `@vite` quand `public/hot` est absent).

Page : http://localhost:8080/app (route `spa`, vue `resources/views/spa.blade.php`, entrée
`resources/js/spa.js`, Vue Router dans `resources/js/vue/router.js`, sur `/app/`).
Accès par le bouton « Version Vue » dans l'en-tête de la page `/workouts-publics`.
Elle affiche les workouts publics (API) et le compte connecté (`GET /api/me`, session Sanctum).

## Tests et CI

```powershell
docker compose exec app php artisan test
```

Les tests utilisent une base SQLite en mémoire (`phpunit.xml`) : la base MySQL n'est pas touchée.
Résultat actuel : 59 tests, 138 assertions (7 Unit, 52 Feature).

| Fichier                              | Tests | Ce qui est vérifié                                                                  |
| ------------------------------------ | ----- | ----------------------------------------------------------------------------------- |
| Unit/ExampleTest                     | 1     | exemple Laravel                                                                     |
| Unit/LectureProgrammeJsonTest        | 6     | validation de la structure d'un programme JSON (14 jours max, séries 1 à 20)        |
| Feature/AdminCompteTest              | 6     | gestion des comptes par un manager ; refus pour membre et visiteur                  |
| Feature/AdminWorkoutTest             | 7     | un manager crée, voit, modifie, supprime le workout ou l'exercice d'un autre compte |
| Feature/CompteTest                   | 4     | modification et suppression de son compte (mot de passe requis)                     |
| Feature/ConnexionTest                | 2     | connexion, mauvais mot de passe refusé                                              |
| Feature/ConsultationWorkoutSplitTest | 3     | workout public visible, privé refusé, 404                                           |
| Feature/CreationWorkoutSplitTest     | 2     | création, nom vide refusé                                                           |
| Feature/ExampleTest                  | 1     | la page d'accueil répond                                                            |
| Feature/ExerciceTest                 | 6     | ajout, modification, suppression d'exercice ; refus pour un autre compte            |
| Feature/InscriptionCaptchaTest       | 2     | inscription avec reCAPTCHA refusé / accepté (HTTP simulé)                           |
| Feature/ListeWorkoutSplitTest        | 3     | liste de mes workouts seulement ; visiteur refusé                                   |
| Feature/ModificationWorkoutSplitTest | 3     | propriétaire, autre compte (403), visiteur                                          |
| Feature/ProgrammeJsonTest            | 2     | téléversement d'un programme JSON valide / invalide                                 |
| Feature/SuppressionWorkoutSplitTest  | 3     | propriétaire, autre compte (403), visiteur                                          |
| Feature/WorkoutSplitApiTest          | 8     | API : liste publique, 404, 401/403, création, modification, suppression, 422        |

Lancer un seul fichier :

```powershell
docker compose exec app php artisan test tests/Feature/SuppressionWorkoutSplitTest.php
```

CI : `.github/workflows/ci.yml` (« Tester Laravel »), à chaque push et pull request. Matrice Unit / Feature
sur ubuntu-latest : compile Vue (`npm ci && npm run build` dans `node:26-alpine`), construit l'image Docker,
puis lance `php artisan test --testsuite=<suite>` sur SQLite en mémoire avec une `APP_KEY` factice.

## Déploiement

URL : https://simpleworkout.onrender.com

- **Render**, Blueprint `render.yaml` : service web `simpleworkout`, runtime `docker`, plan `free`,
  branche `main`, `dockerfilePath: ./Dockerfile.prod`, `autoDeployTrigger: checksPass` (déploiement
  seulement si la CI passe), `healthCheckPath: /up` (route de santé Laravel, `bootstrap/app.php`).
- **`Dockerfile.prod`** multiétape : une étape `node:26-alpine` fait `npm ci` et `npm run build`
  (compile Vue), puis l'image `php:8.2-apache` copie `public/build` et fait `composer install --no-dev`.
- **`docker/entrypoint-prod.sh`** au démarrage : adapte Apache au port `PORT` fourni par Render,
  `php artisan migrate --force`, `php artisan storage:link` (si le lien n'existe pas), puis lance Apache.
- **Base de données** : MySQL hébergée sur filess.io.
- **Variables fixes** (`render.yaml`) : `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`,
  `LOG_CHANNEL=stderr`, `SESSION_SECURE_COOKIE=true`, `DB_CONNECTION=mysql`.
- **Secrets** : déclarés `sync: false` dans `render.yaml` et saisis seulement dans le tableau de bord
  Render, jamais dans Git : `APP_KEY`, `APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, `DB_HOST`, `DB_PORT`,
  `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`.

Limites du plan gratuit : mise en veille après inactivité (environ 50 s au réveil) ; disque éphémère :
les fichiers programme JSON téléversés (`storage`) peuvent disparaître à un redéploiement ou redémarrage.

## Fonctionnalités

- **Visiteur** : accueil, workouts publics (avec recherche), détail d'un workout **public**, récits, connexion, inscription.
- **Membre** (`member`, rôle par défaut) :
    - CRUD de ses workouts (splits), de leurs jours et de leurs exercices (séries, répétitions, charge, repos, RIR, notes), avec réordonnancement ;
    - un workout actif à la fois : il donne le **workout du jour** à l'accueil ;
    - un workout est **privé** par défaut, et peut être rendu **public** ;
    - **sauvegarder / retirer** un workout public, et le **copier** dans ses workouts pour le modifier ;
    - **séance** : enregistrer ses séries, puis « Terminer » fait passer le cycle au jour suivant ;
    - **historique** des séances et **progression** par exercice ;
    - **Mon compte** : modifier son nom, son courriel et son mot de passe, ou supprimer son compte ;
    - **programme JSON** : joindre un fichier `.json` (512 Ko max) à un workout, voir son résumé et l'importer en jours et exercices.
- **Manager** (`manager`) : en plus, `/administration` : consulter, créer, modifier (rôle compris) et supprimer
  tous les comptes ; consulter, modifier et supprimer leurs workouts, jours et exercices ; créer un workout pour un compte.
  Garde-fous : impossible de supprimer son propre compte depuis l'administration ou de retirer le dernier manager.

Sécurité : validation serveur (FormRequests), jeton CSRF sur chaque formulaire, autorisation par la policy
`WorkoutSplitPolicy` (propriétaire, public/privé, manager) et le middleware `EnsureManager`,
valeurs échappées par Blade.

## Routes

| Méthode              | Adresse                                                                     | Action                                         | Accès                    |
| -------------------- | --------------------------------------------------------------------------- | ---------------------------------------------- | ------------------------ |
| GET                  | `/`                                                                         | Accueil (workout du jour si connecté)          | Public                   |
| GET                  | `/workouts-publics?q=`                                                      | Workouts publics avec recherche                | Public                   |
| GET                  | `/recits`                                                                   | Récits                                         | Public                   |
| POST                 | `/langue`                                                                   | Changer la langue (fr / en)                    | Public                   |
| GET                  | `/app/{path?}`                                                              | Interface Vue (SPA)                            | Public                   |
| GET                  | `/api/me`                                                                   | Compte connecté (utilisé par Vue)              | Session ou jeton Sanctum |
| GET / POST           | `/inscription`, `/connexion`                                                | Inscription (reCAPTCHA), connexion             | Non connecté             |
| POST                 | `/deconnexion`                                                              | Déconnexion                                    | Connecté                 |
| resource             | `/workout-splits`                                                           | CRUD des workouts (détail : policy view)       | Connecté / propriétaire  |
| PATCH                | `/workout-splits/{id}/activer`                                              | Définir comme actif                            | Propriétaire             |
| POST/DELETE          | `/workout-splits/{id}/programme/importer`, `/workout-splits/{id}/programme` | Importer le programme JSON, retirer le fichier | Propriétaire             |
| POST                 | `/workout-splits/{id}/copier`                                               | Copier dans mes workouts                       | Connecté (policy copy)   |
| POST/DELETE          | `/workout-splits/{id}/sauvegarde`                                           | Sauvegarder / retirer                          | Connecté (policy save)   |
| GET                  | `/sauvegardes`                                                              | Mes workouts sauvegardés                       | Connecté                 |
| resource             | `/workout-splits/{id}/days`, `/days/{id}`                                   | CRUD des jours (+ `/deplacer`)                 | Propriétaire             |
| resource             | `/days/{id}/exercises`, `/exercises/{id}`                                   | CRUD des exercices (+ `/deplacer`)             | Propriétaire             |
| GET                  | `/seance/{id}?jour=`                                                        | Séance du jour                                 | Propriétaire             |
| POST                 | `/exercises/{id}/series`, `/seance/{id}/terminer`                           | Enregistrer une série, terminer                | Propriétaire             |
| DELETE               | `/series/{id}`                                                              | Supprimer une série                            | Auteur de la série       |
| GET                  | `/historique`, `/progression/{exercice}`                                    | Historique et progression                      | Connecté / propriétaire  |
| GET                  | `/recherche/workouts?q=`                                                    | Recherche JSON dans mes workouts               | Connecté                 |
| GET/PATCH/PUT/DELETE | `/compte`, `/compte/mot-de-passe`                                           | Mon compte                                     | Connecté                 |
| resource             | `/administration/comptes`                                                   | CRUD des comptes                               | Manager                  |
| GET / POST           | `/administration/comptes/{id}/workouts`                                     | Créer un workout pour un compte                | Manager                  |

Vérifier la liste réelle : `docker compose exec app php artisan route:list --except-vendor`

## API

Toutes les requêtes envoient `Accept: application/json`.
Les écritures exigent `Authorization: Bearer <jeton>`.

| Méthode et chemin                    | Paramètres                                       | Accès                           | Réponses                         |
| ------------------------------------ | ------------------------------------------------ | ------------------------------- | -------------------------------- |
| `POST /api/login`                    | `email`, `password`                              | Public (6 essais/min)           | 200 + `token`, 422               |
| `POST /api/logout`                   | aucun                                            | Jeton                           | 204, 401                         |
| `GET /api/me`                        | aucun                                            | Jeton ou session Sanctum        | 200 avec `user.name`, 401        |
| `GET /api/workout-splits`            | `page` facultatif                                | Public, workouts publics        | 200 avec `data`, `links`, `meta` |
| `GET /api/workout-splits/{id}`       | id dans l'URL                                    | Public, workout public          | 200, 404                         |
| `POST /api/workout-splits`           | `name`; `description`, `is_public` facultatifs   | Jeton + permission de création  | 201, 401, 403, 422, 429          |
| `PUT/PATCH /api/workout-splits/{id}` | `name`, `description`, `is_public` (au moins un) | Jeton + propriétaire ou manager | 200, 401, 403, 404, 422          |
| `DELETE /api/workout-splits/{id}`    | aucun                                            | Jeton + propriétaire ou manager | 204, 401, 403, 404               |

Le propriétaire est toujours le compte du jeton : un `user_id` envoyé est ignoré.
Un workout privé répond 404 dans l'API publique.

### Exemple de réponse (`GET /api/workout-splits/15`)

```json
{
    "data": {
        "id": 15,
        "name": "Test",
        "description": null,
        "created_at": "2026-11-12T18:42:14.000000Z",
        "author": { "id": 2, "name": "Responsable" }
    }
}
```

La collection Postman se trouve dans `testpostman/`.

## Utilisation d'un agent IA

Agent : Claude Code (modèle Claude Opus 5.5), dans WSL2, sandbox strict.

Historique : Claude Code a aussi servi plus tôt (branche `test-claude-code`) à des améliorations et à
restaurer et améliorer l'import du programme JSON du chapitre 8. Ce README ne documente qu'un exemple.

### Exemple : tests de suppression d'un workout

Tâche : écrire `tests/Feature/SuppressionWorkoutSplitTest.php`, 3 cas :

1. le propriétaire supprime son workout (redirection + `assertDatabaseMissing`) ;
2. un autre compte reçoit 403 et le workout est toujours en base ;
3. un visiteur est redirigé vers la connexion (route `login`) et le workout est toujours en base.

Commit : `bee3a9d` : « [Add] Tests de suppression d'un workout (propriétaire, autre compte, visiteur) ».

Prompt utilisé :

```text
Contexte : projet Laravel 12 (cours 420-5H6). Les tests existent déjà dans tests/Feature (CreationWorkoutSplitTest, ModificationWorkoutSplitTest). Respecte EXACTEMENT leur style : RefreshDatabase, factories, actingAs(), structure Préparer/Agir/Vérifier, noms de méthodes en français commençant par test_, sans accents.

Tâche : crée tests/Feature/SuppressionWorkoutSplitTest.php avec ces cas :
1. le propriétaire peut supprimer son workout (redirection + assertDatabaseMissing)
2. un autre compte connecté reçoit 403 ET le workout est toujours en base
3. un visiteur est redirigé vers route('login') ET le workout est toujours en base

Règles :
- Commence par lire la route, le contrôleur et WorkoutSplitPolicy, puis propose-moi un court plan. N'écris rien avant mon OK.
- Ne modifie AUCUN fichier de l'application (app/, routes/, database/). Si un test révèle un comportement différent de ce que j'attends, arrête et explique-moi, ne change pas le code.
- Utilise seulement des assertions déjà vues : assertRedirect, assertForbidden, assertDatabaseHas, assertDatabaseMissing, assertDatabaseCount, assertOk, assertNotFound.
- Lance seulement ce fichier : docker compose exec app php artisan test tests/Feature/SuppressionWorkoutSplitTest.php
- Quand c'est vert, propose le commit avec le message : [Add] Tests de suppression d'un workout
```

### Limites imposées (`.claude/settings.json`)

- sandbox activé et strict (`allowUnsandboxedCommands: false`) ;
- `denyRead` sur `.env` et `secrets/` ;
- règles deny : `Read(./.env)`, `Read(./secrets/**)`, `Bash(cat .env*)`, `Bash(cat secrets/*)` ;
- `git push` interdit (deny) ; `git commit` demande permission (ask) ;
- seule la commande de test `docker compose exec app php artisan test` est autorisée et exclue du sandbox ;
- plugins tiers désactivés (`enabledPlugins` à false).

### Preuves (captures dans `docs/captures/`)

- `01-refus-read-faux-secret.png` : lecture d'un faux secret refusée
- `02-refus-cat-faux-secret.png` : cat d'un faux secret refusé
- `03-refus-read-env.png` : lecture de `.env` refusée
- `04-refus-cat-env.png` : cat de `.env` refusé
- `05-ask-git-commit.png` : `git commit` demande la permission
- `06-ask-docker.png` : une commande docker demande la permission

### Vérifications humaines

- plan relu et approuvé avant l'écriture ;
- rôle par défaut (`member`) vérifié dans la migration `database/migrations/2026_11_03_183148_add_role_to_users_table.php` ;
- 3 tests verts ;
- aucun fichier de `app/`, `routes/` ou `database/` modifié ;
- test relu et expliqué ;
- commit approuvé et push faits par l'étudiant.

## reCAPTCHA

Créer une paire de clés reCAPTCHA v2 (case « Je ne suis pas un robot », domaine `localhost`),
puis les placer dans `.env` (jamais dans Git) :

```dotenv
RECAPTCHA_SITE_KEY=
RECAPTCHA_SECRET_KEY=
```

Puis : `docker compose exec app php artisan config:clear`

En production, une paire de clés distincte autorise le domaine `simpleworkout.onrender.com`.
Ses valeurs sont saisies seulement dans Render.

## Arrêt

```powershell
docker compose down     # arrêter les conteneurs
docker compose up -d    # les redémarrer
```

`docker compose down -v` supprime aussi les données MySQL : à éviter sauf pour repartir d'une base vide.

## Crédits

- Logo SimpleWorkout : SVG fait maison (`resources/views/components/logo-mark.blade.php`, `public/favicon.svg`).
- Icônes : [Lucide](https://lucide.dev) v0.460.0, licence ISC (`public/vendor/lucide/LICENSE`), intégrées en SVG.
- Police des titres : Barlow Condensed, SIL Open Font License (`public/fonts/OFL.txt`), hébergée localement.
