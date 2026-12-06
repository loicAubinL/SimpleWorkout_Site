# Architecture de SimpleWorkout_Site

État : branche projet-final, 2026-12-06

## Table des matières

1. [Vue d'ensemble](#1-vue-densemble)
2. [Base de données](#2-base-de-données)
3. [Correspondance des fonctionnalités](#3-correspondance-des-fonctionnalités)
4. [Sécurité](#4-sécurité)
5. [Vues et composants](#5-vues-et-composants)
6. [Frontend](#6-frontend)
7. [Tests et CI](#7-tests-et-ci)
8. [Déploiement](#8-déploiement)
9. [Historique](#9-historique)
10. [Limites connues](#10-limites-connues)

## 1. Vue d'ensemble

SimpleWorkout_Site est une application Laravel 12 de gestion de programmes d'entraînement (cours 420-5H6-MO). Elle gère des workouts (splits), leurs jours et leurs exercices, l'enregistrement des séances et l'historique de progression, des workouts publics partageables, ainsi qu'une administration des comptes. Elle offre deux interfaces : des pages Blade servies avec la session web, et une SPA Vue sous `/app` qui consomme l'API `/api` protégée par Sanctum.

```mermaid
flowchart LR
    subgraph Local["Local (Docker Compose)"]
        APP["app : php:8.2-apache, port 8080"]
        DBL[("db : mysql:8.4, port hote 3307")]
        NODE["node : node:26-alpine, profil frontend, port 5173 (Vite)"]
        APP --> DBL
        NODE -. "assets de la SPA" .-> APP
    end

    subgraph Prod["Production"]
        RENDER["Render : service web simpleworkout, Dockerfile.prod"]
        FILESS[("MySQL filess.io")]
        RENDER --> FILESS
    end

    subgraph CI["CI"]
        GHA["GitHub Actions : ci.yml"]
    end

    GHA -- "autoDeployTrigger checksPass, branche main" --> RENDER

    NAV["Navigateur"]
    NAV -- "pages Blade (session web)" --> LARAVEL["Laravel"]
    NAV -- "SPA /app" --> SPA["Vue (resources/js/vue)"]
    SPA -- "API /api/* (Sanctum, session ou jeton)" --> LARAVEL
    LARAVEL -- "Eloquent" --> MYSQL[("MySQL")]
```

Le même code Laravel tourne en local (service `app`) et en production (Render) ; seule la base MySQL change (conteneur `db` en local, filess.io en production).

Arborescence des dossiers clés :

```text
app/
  Http/
    Controllers/          contrôleurs web (+ Concerns/DeplaceElements)
      Api/                SessionTokenController, WorkoutSplitController
      Admin/              UserController
    Requests/             4 Form Requests
    Middleware/           EnsureManager, SetLocale
    Resources/            WorkoutSplitResource
  Policies/               WorkoutSplitPolicy
  Models/                 User, WorkoutSplit, WorkoutDay, Exercise, LoggedSet, Profile, UserProgress
  Support/                ProgrammeJson, Formatage
  Providers/              AppServiceProvider
routes/                   web.php, api.php, console.php
database/                 migrations/, factories/, seeders/DatabaseSeeder.php
resources/
  views/                  gabarit layouts/app, pages Blade, components/, errors/
  js/                     spa.js, vue/ (App.vue, router.js, pages/, components/, services/)
  css/app.css             entrée Vite (non chargée par les vues)
public/
  css/app.css, js/        fichiers statiques des pages Blade
  fonts/                  police Barlow Condensed
lang/                     fr/, en/
tests/                    Feature/, Unit/, TestCase.php
docker/                   apache-vhost.conf, entrypoint-prod.sh
docs/                     captures/, demo/, recits.md, architecture.md
testpostman/              collection Postman de l'API
```

## 2. Base de données

### Schéma des tables métier

```mermaid
erDiagram
    users {
        bigint id PK
        string name
        string email UK
        string password
        string role "defaut member"
    }
    workout_splits {
        bigint id PK
        bigint user_id FK
        string name
        text description
        string program_path
        bool is_active
        bool is_public
        int current_position
        date override_date
        bigint override_day_id FK
    }
    workout_days {
        bigint id PK
        bigint user_id FK
        bigint workout_split_id FK "nullable"
        string name
        int day_of_week
        int position
        bool is_rest_day
    }
    exercises {
        bigint id PK
        bigint workout_day_id FK
        string name
        text notes
        int target_sets
        string target_reps
        decimal weight
        int rest_seconds
        int rir
        int position
        string sub1
        string sub2
        json subs
    }
    logged_sets {
        bigint id PK
        bigint exercise_id FK
        bigint user_id FK
        int set_number
        decimal weight
        int reps
        timestamp logged_at
    }
    saved_workouts {
        bigint id PK
        bigint user_id FK
        bigint workout_split_id FK
    }
    profiles {
        bigint id PK
        bigint user_id FK, UK
        string avatar_url
        string language
        string unit
    }
    user_progress {
        bigint id PK
        bigint user_id FK, UK
        int current_position
    }

    users ||--o{ workout_splits : "possede"
    users ||--o{ workout_days : "possede"
    users ||--o{ logged_sets : "enregistre"
    users ||--o{ saved_workouts : "sauvegarde"
    users ||--o| profiles : "a"
    users ||--o| user_progress : "a"
    workout_splits ||--o{ workout_days : "contient"
    workout_splits ||--o{ saved_workouts : "est sauvegarde"
    workout_days ||--o{ exercises : "contient"
    exercises ||--o{ logged_sets : "est enregistre"
    workout_days |o--o{ workout_splits : "override_day_id"
```

Cascades : toutes les clés étrangères sont en `ON DELETE CASCADE`, sauf `workout_splits.override_day_id` qui est en `SET NULL`. Supprimer un compte supprime donc ses workouts, jours, exercices, séries enregistrées, sauvegardes, profil et progression. La contrainte d'unicité `(user_id, workout_split_id)` sur `saved_workouts` empêche de sauvegarder deux fois le même workout.

### Tables métier

- **users** : comptes. Migration `0001_01_01_000000_create_users_table`, colonne `role` ajoutée par `2026_11_03_183148_add_role_to_users_table` (défaut `member`). Modèle `User` : constantes `ROLE_MEMBER` et `ROLE_MANAGER`, `isManager()`, relations `workoutSplits` (hasMany), `loggedSets` (hasMany), `activeSplit` (hasOne filtré sur `is_active`), `savedWorkouts` (belongsToMany via `saved_workouts`, avec horodatage). Utilise le trait `HasApiTokens` (Sanctum).
- **workout_splits** : un programme (workout) appartenant à un utilisateur. Migration `2026_10_06_141927_create_workout_splits_table`, puis `2026_10_06_142215_add_override_day_to_workout_splits_table` (`override_day_id`), `2026_10_29_193304_ajoute_chemin_programme_table_workout_splits` (`program_path`) et `2026_11_12_100000_add_is_public_to_workout_splits_table` (`description`, `is_public`). Modèle `WorkoutSplit` : `user` (belongsTo), `workoutDays` (hasMany, trié par `position` puis `id`), `exercises` (hasManyThrough), `savedBy` (belongsToMany). Méthodes :
    - `scopePublic` : filtre `is_public = true` ;
    - `currentDay()` : jour courant du cycle selon `current_position` (null si aucun jour) ;
    - `advance()` : passe au jour suivant du cycle ;
    - `duplicateFor(User)` : copie profonde (jours et exercices) dans une transaction ; la copie appartient à l'utilisateur, est privée et inactive.
- **workout_days** : jours d'un workout. Migration `2026_10_06_141936_create_workout_days_table`. Modèle `WorkoutDay` : `workoutSplit` et `user` (belongsTo), `exercises` (hasMany, trié par `position` puis `id`). Colonne `is_rest_day` pour les jours de repos.
- **exercises** : exercices d'un jour. Migration `2026_10_06_141940_create_exercises_table`, puis `2026_11_12_100100_add_weight_and_rest_to_exercises_table` (`weight`, `rest_seconds`). Modèle `Exercise` : `workoutDay` (belongsTo), `loggedSets` (hasMany).
- **logged_sets** : séries réellement effectuées (charge, répétitions, date). Migration `2026_10_06_141945_create_logged_sets_table`. Modèle `LoggedSet` : `exercise` et `user` (belongsTo).
- **saved_workouts** : table pivot des workouts sauvegardés. Migration `2026_11_12_100200_create_saved_workouts_table`. Pas de modèle dédié : accès par `User::savedWorkouts` et `WorkoutSplit::savedBy`.
- **profiles** : préférences prévues par utilisateur (avatar, langue, unité). Migration `2026_10_06_141849_create_profiles_table`. Modèle `Profile` (belongsTo `User`). Voir les limites connues.
- **user_progress** : position de progression par utilisateur. Migration `2026_10_06_141858_create_user_progress_table`. Modèle `UserProgress` (table `user_progress`, belongsTo `User`). Voir les limites connues.

### Assignation du rôle

`role` ne figure volontairement pas dans `User::$fillable` (seuls `name`, `email`, `password` y sont), ce qui empêche l'assignation de masse du rôle. Le rôle est donc toujours fixé explicitement :

- à l'inscription (`InscriptionController@store`), `User::create` ne reçoit pas de rôle : la valeur par défaut de la base (`member`) s'applique ;
- dans `Admin\UserController@store` et `@update`, le contrôleur valide `role` (`member` ou `manager`), remplit le modèle avec `name`, `email`, `password` seulement, puis affecte `$compte->role = $donnees['role']` avant `save()`.

Le contrôleur d'administration refuse en outre de retirer le rôle au dernier manager (`update`) et de supprimer le dernier manager ou son propre compte (`destroy`).

### Tables du framework

`password_reset_tokens` et `sessions` (migration des utilisateurs), `cache` et `cache_locks`, `jobs`, `job_batches` et `failed_jobs`, et `personal_access_tokens` (Sanctum, relation polymorphe `tokenable`, migration `2026_12_05_230834_create_personal_access_tokens_table`).

### Factories et seeder

Factories : `UserFactory`, `WorkoutSplitFactory`, `WorkoutDayFactory`, `ExerciseFactory`, `LoggedSetFactory`. Le mot de passe par défaut de `UserFactory` est `password`.

`DatabaseSeeder` crée trois comptes : « Utilisateur démo » (`demo@example.test`, member), « Responsable » (`responsable@example.test`, manager) et « Alex Tremblay » (`alex@example.test`, member). Il crée cinq workouts (dont « Push Pull Legs » actif et public pour le compte démo, « Upper / Lower » et « Bras express » publics pour Alex), fait sauvegarder « Upper / Lower » par le compte démo, puis génère pour le compte démo environ six semaines de séries enregistrées sur « Push Pull Legs ».

## 3. Correspondance des fonctionnalités

Légende : « validation inline » signifie que le contrôleur valide lui-même la requête (`$request->validate`). Les noms de contrôleurs sont donnés sans leur namespace complet. « Gate X » désigne `Gate::authorize('X', $workoutSplit)` sur la `WorkoutSplitPolicy`.

### Pages publiques

| Fonctionnalité               | Méthode et URL        | Nom de route     | Contrôleur@méthode                  | Form Request                            | Middleware / policy | Vue Blade ou page Vue  | Test                  |
| ---------------------------- | --------------------- | ---------------- | ----------------------------------- | --------------------------------------- | ------------------- | ---------------------- | --------------------- |
| Accueil                      | GET /                 | accueil          | AccueilController (invokable)       | aucune                                  | aucun               | accueil                | ExampleTest (Feature) |
| Workouts publics (recherche) | GET /workouts-publics | workouts.publics | WorkoutPublicController (invokable) | validation inline (`q`)                 | aucun               | workout-splits.publics | aucun                 |
| Récits                       | GET /recits           | recits           | Route::view                         | aucune                                  | aucun               | recits                 | aucun                 |
| Changement de langue         | POST /langue          | locale.update    | closure                             | validation inline (`locale` : fr ou en) | aucun               | redirection arrière    | aucun                 |

### Inscription et connexion

| Fonctionnalité           | Méthode et URL    | Nom de route   | Contrôleur@méthode           | Form Request                  | Middleware / policy | Vue Blade ou page Vue                | Test                   |
| ------------------------ | ----------------- | -------------- | ---------------------------- | ----------------------------- | ------------------- | ------------------------------------ | ---------------------- |
| Formulaire d'inscription | GET /inscription  | register       | InscriptionController@create | aucune                        | guest               | auth.register                        | aucun                  |
| Inscription              | POST /inscription | register.store | InscriptionController@store  | validation inline + reCAPTCHA | guest               | redirection vers l'accueil           | InscriptionCaptchaTest |
| Formulaire de connexion  | GET /connexion    | login          | AuthController@create        | aucune                        | guest               | auth.login                           | aucun                  |
| Connexion                | POST /connexion   | login.store    | AuthController@login         | validation inline             | guest, throttle:6,1 | redirection (page prévue ou accueil) | ConnexionTest          |
| Déconnexion              | POST /deconnexion | logout         | AuthController@logout        | aucune                        | auth                | redirection vers l'accueil           | aucun                  |

### Workouts

| Fonctionnalité             | Méthode et URL                               | Nom de route            | Contrôleur@méthode              | Form Request                   | Middleware / policy                | Vue Blade ou page Vue                                                 | Test                                           |
| -------------------------- | -------------------------------------------- | ----------------------- | ------------------------------- | ------------------------------ | ---------------------------------- | --------------------------------------------------------------------- | ---------------------------------------------- |
| Liste de mes workouts      | GET /workout-splits                          | workout-splits.index    | WorkoutSplitController@index    | aucune                         | auth                               | workout-splits.index                                                  | ListeWorkoutSplitTest                          |
| Formulaire de création     | GET /workout-splits/create                   | workout-splits.create   | WorkoutSplitController@create   | aucune                         | auth                               | workout-splits.create                                                 | aucun                                          |
| Création                   | POST /workout-splits                         | workout-splits.store    | WorkoutSplitController@store    | EnregistrerWorkoutSplitRequest | auth (pas de Gate create)          | redirection vers la fiche                                             | CreationWorkoutSplitTest, ProgrammeJsonTest    |
| Fiche d'un workout         | GET /workout-splits/{workout_split}          | workout-splits.show     | WorkoutSplitController@show     | aucune                         | Gate view (pas de middleware auth) | workout-splits.show                                                   | ConsultationWorkoutSplitTest                   |
| Formulaire de modification | GET /workout-splits/{workout_split}/edit     | workout-splits.edit     | WorkoutSplitController@edit     | aucune                         | auth, Gate update                  | workout-splits.edit                                                   | aucun                                          |
| Modification               | PUT/PATCH /workout-splits/{workout_split}    | workout-splits.update   | WorkoutSplitController@update   | EnregistrerWorkoutSplitRequest | auth, Gate update                  | redirection vers la fiche                                             | ModificationWorkoutSplitTest, AdminWorkoutTest |
| Suppression                | DELETE /workout-splits/{workout_split}       | workout-splits.destroy  | WorkoutSplitController@destroy  | aucune                         | auth, Gate delete                  | redirection (liste, ou compte du propriétaire si un manager supprime) | SuppressionWorkoutSplitTest, AdminWorkoutTest  |
| Activer un workout         | PATCH /workout-splits/{workoutSplit}/activer | workout-splits.activate | WorkoutSplitController@activate | aucune                         | auth, Gate update                  | redirection arrière                                                   | aucun                                          |

### Programme JSON

| Fonctionnalité                              | Méthode et URL                                         | Nom de route                   | Contrôleur@méthode                    | Form Request | Middleware / policy | Vue Blade ou page Vue                | Test  |
| ------------------------------------------- | ------------------------------------------------------ | ------------------------------ | ------------------------------------- | ------------ | ------------------- | ------------------------------------ | ----- |
| Retirer le fichier programme                | DELETE /workout-splits/{workoutSplit}/programme        | workout-splits.program.destroy | WorkoutSplitController@destroyProgram | aucune       | auth, Gate update   | redirection vers workout-splits.edit | aucun |
| Importer le programme en jours et exercices | POST /workout-splits/{workoutSplit}/programme/importer | workout-splits.program.import  | WorkoutSplitController@importProgram  | aucune       | auth, Gate update   | redirection vers la fiche            | aucun |

Le dépôt du fichier se fait à la création et à la modification du workout (champ `program` de `EnregistrerWorkoutSplitRequest`).

### Jours

Toutes les routes de jours sont sous `auth` ; l'autorisation est `Gate update` sur le workout parent du jour.

| Fonctionnalité               | Méthode et URL                                  | Nom de route               | Contrôleur@méthode           | Form Request                                 | Middleware / policy              | Vue Blade ou page Vue                     | Test  |
| ---------------------------- | ----------------------------------------------- | -------------------------- | ---------------------------- | -------------------------------------------- | -------------------------------- | ----------------------------------------- | ----- |
| Formulaire d'ajout d'un jour | GET /workout-splits/{workout_split}/days/create | workout-splits.days.create | WorkoutDayController@create  | aucune                                       | auth, Gate update (sur le split) | workout-days.create                       | aucun |
| Ajout d'un jour              | POST /workout-splits/{workout_split}/days       | workout-splits.days.store  | WorkoutDayController@store   | EnregistrerJourRequest                       | auth, Gate update                | redirection vers la fiche (ancre du jour) | aucun |
| Formulaire de modification   | GET /days/{day}/edit                            | days.edit                  | WorkoutDayController@edit    | aucune                                       | auth, Gate update                | workout-days.edit                         | aucun |
| Modification                 | PUT/PATCH /days/{day}                           | days.update                | WorkoutDayController@update  | EnregistrerJourRequest                       | auth, Gate update                | redirection vers la fiche                 | aucun |
| Suppression                  | DELETE /days/{day}                              | days.destroy               | WorkoutDayController@destroy | aucune                                       | auth, Gate update                | redirection vers la fiche                 | aucun |
| Déplacement                  | PATCH /days/{day}/deplacer                      | days.move                  | WorkoutDayController@move    | validation inline (`direction` : up ou down) | auth, Gate update                | redirection vers la fiche                 | aucun |

### Exercices

Toutes les routes d'exercices sont sous `auth` ; l'autorisation est `Gate update` sur le workout parent.

| Fonctionnalité             | Méthode et URL                       | Nom de route          | Contrôleur@méthode         | Form Request                                 | Middleware / policy | Vue Blade ou page Vue     | Test                           |
| -------------------------- | ------------------------------------ | --------------------- | -------------------------- | -------------------------------------------- | ------------------- | ------------------------- | ------------------------------ |
| Formulaire d'ajout         | GET /days/{day}/exercises/create     | days.exercises.create | ExerciseController@create  | aucune                                       | auth, Gate update   | exercises.create          | aucun                          |
| Ajout                      | POST /days/{day}/exercises           | days.exercises.store  | ExerciseController@store   | EnregistrerExerciceRequest                   | auth, Gate update   | redirection vers la fiche | ExerciceTest, AdminWorkoutTest |
| Formulaire de modification | GET /exercises/{exercise}/edit       | exercises.edit        | ExerciseController@edit    | aucune                                       | auth, Gate update   | exercises.edit            | aucun                          |
| Modification               | PUT/PATCH /exercises/{exercise}      | exercises.update      | ExerciseController@update  | EnregistrerExerciceRequest                   | auth, Gate update   | redirection vers la fiche | ExerciceTest                   |
| Suppression                | DELETE /exercises/{exercise}         | exercises.destroy     | ExerciseController@destroy | aucune                                       | auth, Gate update   | redirection vers la fiche | ExerciceTest                   |
| Déplacement                | PATCH /exercises/{exercise}/deplacer | exercises.move        | ExerciseController@move    | validation inline (`direction` : up ou down) | auth, Gate update   | redirection vers la fiche | aucun                          |

### Sauvegarde et copie

| Fonctionnalité         | Méthode et URL                                   | Nom de route        | Contrôleur@méthode                      | Form Request | Middleware / policy                                                     | Vue Blade ou page Vue     | Test  |
| ---------------------- | ------------------------------------------------ | ------------------- | --------------------------------------- | ------------ | ----------------------------------------------------------------------- | ------------------------- | ----- |
| Copier un workout      | POST /workout-splits/{workoutSplit}/copier       | workout-splits.copy | CopieWorkoutSplitController (invokable) | aucune       | auth, Gate copy                                                         | redirection vers la copie | aucun |
| Liste des sauvegardes  | GET /sauvegardes                                 | saved.index         | SavedWorkoutController@index            | aucune       | auth                                                                    | saved.index               | aucun |
| Sauvegarder un workout | POST /workout-splits/{workoutSplit}/sauvegarde   | saved.store         | SavedWorkoutController@store            | aucune       | auth, Gate save                                                         | redirection arrière       | aucun |
| Retirer une sauvegarde | DELETE /workout-splits/{workoutSplit}/sauvegarde | saved.destroy       | SavedWorkoutController@destroy          | aucune       | auth (aucune Gate : détache seulement le lien de l'utilisateur courant) | redirection arrière       | aucun |

### Séance et historique

| Fonctionnalité            | Méthode et URL                       | Nom de route         | Contrôleur@méthode            | Form Request                         | Middleware / policy                                             | Vue Blade ou page Vue          | Test  |
| ------------------------- | ------------------------------------ | -------------------- | ----------------------------- | ------------------------------------ | --------------------------------------------------------------- | ------------------------------ | ----- |
| Faire une séance          | GET /seance/{workoutSplit}           | session.show         | SeanceController@show         | validation inline (`jour`)           | auth, Gate train                                                | seance.show                    | aucun |
| Terminer la séance        | POST /seance/{workoutSplit}/terminer | session.finish       | SeanceController@finish       | validation inline (`jour`)           | auth, Gate train                                                | redirection vers history.index | aucun |
| Enregistrer une série     | POST /exercises/{exercise}/series    | session.sets.store   | SeanceController@storeSet     | validation inline (`weight`, `reps`) | auth, Gate train                                                | redirection vers la séance     | aucun |
| Supprimer une série       | DELETE /series/{loggedSet}           | session.sets.destroy | SeanceController@destroySet   | aucune                               | auth, `abort_unless` : propriétaire de la série (pas de policy) | redirection vers la séance     | aucun |
| Historique                | GET /historique                      | history.index        | HistoriqueController@index    | aucune                               | auth                                                            | history.index                  | aucun |
| Progression d'un exercice | GET /progression/{exercise}          | progress.show        | HistoriqueController@progress | aucune                               | auth, Gate train                                                | history.progress               | aucun |

### Recherche

| Fonctionnalité                   | Méthode et URL          | Nom de route       | Contrôleur@méthode                          | Form Request                               | Middleware / policy | Vue Blade ou page Vue                             | Test  |
| -------------------------------- | ----------------------- | ------------------ | ------------------------------------------- | ------------------------------------------ | ------------------- | ------------------------------------------------- | ----- |
| Recherche de mes workouts (JSON) | GET /recherche/workouts | recherche.workouts | RechercheWorkoutSplitController (invokable) | validation inline (`q`, 2 à 50 caractères) | auth                | réponse JSON (appelée par public/js/recherche.js) | aucun |

### Compte

| Fonctionnalité                             | Méthode et URL           | Nom de route     | Contrôleur@méthode              | Form Request      | Middleware / policy | Vue Blade ou page Vue         | Test       |
| ------------------------------------------ | ------------------------ | ---------------- | ------------------------------- | ----------------- | ------------------- | ----------------------------- | ---------- |
| Mon compte                                 | GET /compte              | account.show     | CompteController@show           | aucune            | auth                | account.show                  | aucun      |
| Modifier nom et courriel                   | PATCH /compte            | account.update   | CompteController@update         | validation inline | auth                | redirection vers account.show | CompteTest |
| Changer le mot de passe                    | PUT /compte/mot-de-passe | account.password | CompteController@updatePassword | validation inline | auth                | redirection vers account.show | aucun      |
| Supprimer mon compte (mot de passe requis) | DELETE /compte           | account.destroy  | CompteController@destroy        | validation inline | auth                | redirection vers l'accueil    | CompteTest |

### Administration

Toutes les routes ci-dessous sont sous `auth` et `EnsureManager`, avec le préfixe `/administration` et les noms `admin.*`. Les règles de validation de `Admin\UserController` sont dans sa méthode privée `regles()`.

| Fonctionnalité                                                           | Méthode et URL                                     | Nom de route              | Contrôleur@méthode                           | Form Request                    | Middleware / policy | Vue Blade ou page Vue                | Test             |
| ------------------------------------------------------------------------ | -------------------------------------------------- | ------------------------- | -------------------------------------------- | ------------------------------- | ------------------- | ------------------------------------ | ---------------- |
| Entrée de l'administration                                               | GET /administration                                | admin.index               | Route::redirect vers /administration/comptes | aucune                          | auth, EnsureManager | redirection                          | aucun            |
| Liste des comptes                                                        | GET /administration/comptes                        | admin.users.index         | Admin\UserController@index                   | validation inline (`q`, `role`) | auth, EnsureManager | admin.users.index                    | AdminCompteTest  |
| Formulaire de création de compte                                         | GET /administration/comptes/create                 | admin.users.create        | Admin\UserController@create                  | aucune                          | auth, EnsureManager | admin.users.create                   | aucun            |
| Création de compte                                                       | POST /administration/comptes                       | admin.users.store         | Admin\UserController@store                   | validation inline (`regles()`)  | auth, EnsureManager | redirection vers la fiche du compte  | AdminWorkoutTest |
| Fiche d'un compte                                                        | GET /administration/comptes/{user}                 | admin.users.show          | Admin\UserController@show                    | aucune                          | auth, EnsureManager | admin.users.show                     | AdminWorkoutTest |
| Formulaire de modification                                               | GET /administration/comptes/{user}/edit            | admin.users.edit          | Admin\UserController@edit                    | aucune                          | auth, EnsureManager | admin.users.edit                     | aucun            |
| Modification de compte                                                   | PUT/PATCH /administration/comptes/{user}           | admin.users.update        | Admin\UserController@update                  | validation inline (`regles()`)  | auth, EnsureManager | redirection vers la fiche du compte  | AdminCompteTest  |
| Suppression de compte (refusée pour soi-même et pour le dernier manager) | DELETE /administration/comptes/{user}              | admin.users.destroy       | Admin\UserController@destroy                 | aucune                          | auth, EnsureManager | redirection vers la liste            | AdminCompteTest  |
| Formulaire de workout pour un compte                                     | GET /administration/comptes/{user}/workouts/create | admin.users.splits.create | Admin\UserController@createSplit             | aucune                          | auth, EnsureManager | admin.users.create-split             | aucun            |
| Création d'un workout pour un compte                                     | POST /administration/comptes/{user}/workouts       | admin.users.splits.store  | Admin\UserController@storeSplit              | EnregistrerWorkoutSplitRequest  | auth, EnsureManager | redirection vers la fiche du workout | AdminWorkoutTest |

### Interface Vue

| Fonctionnalité                               | Méthode et URL   | Nom de route | Contrôleur@méthode | Form Request | Middleware / policy | Vue Blade ou page Vue                                | Test  |
| -------------------------------------------- | ---------------- | ------------ | ------------------ | ------------ | ------------------- | ---------------------------------------------------- | ----- |
| Coquille de la SPA (toute adresse sous /app) | GET /app/{path?} | spa          | Route::view        | aucune       | aucun               | spa ; pages Vue WorkoutList, WorkoutDetail, NotFound | aucun |

### API

Préfixe `/api` (fichier `routes/api.php`).

| Fonctionnalité                              | Méthode et URL                                | Nom de route               | Contrôleur@méthode                 | Form Request                                                | Middleware / policy                                         | Vue Blade ou page Vue                             | Test                |
| ------------------------------------------- | --------------------------------------------- | -------------------------- | ---------------------------------- | ----------------------------------------------------------- | ----------------------------------------------------------- | ------------------------------------------------- | ------------------- |
| Obtenir un jeton                            | POST /api/login                               | aucun                      | Api\SessionTokenController@store   | validation inline (`email`, `password`)                     | throttle:6,1                                                | aucune (JSON ; jeton `api` expirant après 1 jour) | aucun               |
| Utilisateur courant                         | GET /api/me                                   | aucun                      | closure                            | aucune                                                      | auth:sanctum                                                | SessionStatus.vue (JSON `user.name`)              | aucun               |
| Révoquer le jeton                           | POST /api/logout                              | aucun                      | Api\SessionTokenController@destroy | aucune                                                      | auth:sanctum                                                | aucune (204)                                      | aucun               |
| Liste des workouts publics (paginée par 10) | GET /api/workout-splits                       | api.workout-splits.index   | Api\WorkoutSplitController@index   | aucune                                                      | throttle:60,1                                               | WorkoutList.vue                                   | WorkoutSplitApiTest |
| Détail d'un workout public (404 si privé)   | GET /api/workout-splits/{workout_split}       | api.workout-splits.show    | Api\WorkoutSplitController@show    | aucune                                                      | throttle:60,1                                               | WorkoutDetail.vue                                 | WorkoutSplitApiTest |
| Création (201)                              | POST /api/workout-splits                      | api.workout-splits.store   | Api\WorkoutSplitController@store   | EnregistrerWorkoutSplitApiRequest (authorize : Gate create) | auth:sanctum, throttle:60,1                                 | aucune                                            | WorkoutSplitApiTest |
| Modification                                | PUT/PATCH /api/workout-splits/{workout_split} | api.workout-splits.update  | Api\WorkoutSplitController@update  | EnregistrerWorkoutSplitApiRequest (authorize : Gate update) | auth:sanctum, throttle:60,1                                 | aucune                                            | WorkoutSplitApiTest |
| Suppression (204)                           | DELETE /api/workout-splits/{workout_split}    | api.workout-splits.destroy | Api\WorkoutSplitController@destroy | aucune                                                      | auth:sanctum, throttle:60,1, Gate delete dans le contrôleur | aucune                                            | WorkoutSplitApiTest |

### Santé

| Fonctionnalité                             | Méthode et URL | Nom de route                             | Contrôleur@méthode          | Form Request | Middleware / policy | Vue Blade ou page Vue | Test  |
| ------------------------------------------ | -------------- | ---------------------------------------- | --------------------------- | ------------ | ------------------- | --------------------- | ----- |
| Point de contrôle (health check de Render) | GET /up        | aucun (déclaré dans `bootstrap/app.php`) | route de santé du framework | aucune       | aucun               | aucune                | aucun |

## 4. Sécurité

### Authentification

- **Web** : session Laravel avec le guard `web`, gérée par `AuthController` (connexion, déconnexion, régénération de la session). `Auth::attempt` accepte l'option « se souvenir de moi ».
- **API** : jeton Bearer Sanctum. `POST /api/login` vérifie les identifiants (`Auth::once`) puis crée un jeton nommé `api` avec toutes les capacités et une expiration à un jour (`createToken('api', ['*'], now()->addDay())`). `POST /api/logout` supprime le jeton courant.
- **SPA `/app`** : elle réutilise la session web existante. `bootstrap/app.php` appelle `$middleware->statefulApi()`, et `config/sanctum.php` lit la variable `SANCTUM_STATEFUL_DOMAINS` (guard `web`). `resources/js/vue/services/http.js` crée un client axios avec `baseURL` `/api` et l'en-tête `Accept: application/json` ; l'origine étant la même, le navigateur envoie les cookies de session.

### Rôles

Deux rôles, définis par les constantes `User::ROLE_MEMBER` et `User::ROLE_MANAGER` ; la valeur par défaut en base est `member`. Le middleware `EnsureManager` répond 403 si `role` n'est pas `manager`.

### Policy WorkoutSplitPolicy

Policy découverte automatiquement par Laravel. Elle est utilisée par `Gate::authorize` dans les contrôleurs et par `authorize()` de `EnregistrerWorkoutSplitApiRequest`.

| Méthode  | Règle                                                                                                        |
| -------- | ------------------------------------------------------------------------------------------------------------ |
| `before` | renvoie `true` pour un manager, seulement sur `view`, `update` et `delete` ; sinon laisse décider la méthode |
| `view`   | workout public, ou propriétaire (un visiteur non connecté est possible)                                      |
| `update` | propriétaire                                                                                                 |
| `delete` | identique à `update`                                                                                         |
| `save`   | workout public                                                                                               |
| `copy`   | identique à `view`                                                                                           |
| `train`  | propriétaire (aucun contournement pour le manager)                                                           |
| `create` | rôle `member` ou `manager`                                                                                   |

L'API publique ne montre que les workouts publics : `GET /api/workout-splits` filtre `is_public`, et `GET /api/workout-splits/{id}` répond 404 pour un workout privé, y compris à son propriétaire, pour ne pas révéler son existence. Les workouts privés se consultent dans l'interface web (policy `view`).

### Middlewares

| Middleware      | Rôle                                                             |
| --------------- | ---------------------------------------------------------------- |
| `auth`          | exige une session web                                            |
| `guest`         | réservé aux visiteurs (inscription, connexion)                   |
| `auth:sanctum`  | exige un jeton ou une session pour l'API                         |
| `EnsureManager` | réserve l'administration au rôle manager (403 sinon)             |
| `throttle:6,1`  | 6 requêtes par minute sur `POST /connexion` et `POST /api/login` |
| `throttle:60,1` | 60 requêtes par minute sur les routes API des workouts           |
| `SetLocale`     | ajouté au groupe `web`, fixe la langue depuis la session         |
| CSRF            | vérification du jeton CSRF du groupe `web`                       |

### Validation et échappement

- 4 Form Requests : `EnregistrerWorkoutSplitRequest` (nom requis ≤ 255, description ≤ 1000, `is_active`, `is_public`, fichier `program` `.json` de 512 Ko maximum, contenu JSON valide), `EnregistrerWorkoutSplitApiRequest` (nom requis à la création et `sometimes` à la modification, description ≤ 1000, `is_public`), `EnregistrerJourRequest` (nom ≤ 100, `is_rest_day`) et `EnregistrerExerciceRequest` (nom ≤ 100, séries 1 à 20, répétitions ≤ 20 caractères, charge 0 à 1000, repos 0 à 900 s, RIR 0 à 10, notes ≤ 500).
- Les autres contrôleurs valident en ligne (voir le tableau de la section 3).
- `app/Support/ProgrammeJson` relit un fichier programme : 14 jours au maximum, 30 exercices par jour, séries 1 à 20, RIR 0 à 10 ; un format non reconnu renvoie `null`.
- Les vues Blade utilisent l'échappement `{{ }}`.
- Pour l'API, le propriétaire d'un workout créé est toujours le compte du jeton (`$request->user()->workoutSplits()->create(...)`).
- `role` est hors de `$fillable` (voir la section 2).

### reCAPTCHA v2

Le widget est affiché dans `auth/register.blade.php`. `InscriptionController@store` valide d'abord nom, courriel et mot de passe, puis le champ `g-recaptcha-response`, puis envoie une requête POST à `https://www.google.com/recaptcha/api/siteverify` (délai de 5 s, secret lu dans `config('services.recaptcha.secret_key')`). Trois messages d'erreur : `captcha_required` (champ absent), `captcha_unavailable` (connexion impossible), `captcha_failed` (réponse négative). Le compte n'est créé qu'après succès, puis la session est ouverte. Les tests simulent Google avec `Http::fake`.

### Secrets et configuration

- `.env` est hors de Git ; `.env.example` ne contient pas de valeur secrète.
- Sur Render, les variables sensibles sont déclarées `sync: false` dans `render.yaml` (valeurs saisies dans le tableau de bord, jamais dans le dépôt).
- `.dockerignore` exclut `.env*` des images.
- `.claude/settings.json` interdit à l'agent IA la lecture de `.env` et de `secrets/`.
- `AppServiceProvider::boot` appelle `URL::forceScheme('https')` lorsque l'environnement est `production` et que `APP_URL` commence par `https://`.

## 5. Vues et composants

### Gabarit

Toutes les pages Blade étendent `resources/views/layouts/app.blade.php` : `@yield('content')` pour le contenu, `@stack('scripts')` dans l'en-tête, partiels `layouts/_nav-liens` et `layouts/_nav-compte` (inclus pour le menu principal et le menu mobile), messages de statut et d'erreur, sélecteur de langue en pied de page.

### Pages par dossier

| Dossier        | Pages                                            |
| -------------- | ------------------------------------------------ |
| (racine)       | accueil, recits, spa                             |
| auth           | login, register                                  |
| account        | show                                             |
| workout-splits | index, create, edit, show, publics, `_form`      |
| workout-days   | create, edit, `_form`                            |
| exercises      | create, edit, `_form`                            |
| saved          | index                                            |
| seance         | show                                             |
| history        | index, progress                                  |
| admin/users    | index, create, edit, show, create-split, `_form` |
| errors         | 403, 404                                         |
| layouts        | app, `_nav-liens`, `_nav-compte`                 |

### Composants Blade anonymes

Dossier `resources/views/components`. Les usages ont été vérifiés par recherche de `<x-nom`.

| Composant         | Props                                                             | Utilisé dans                                                                                                                                                                              |
| ----------------- | ----------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| champ             | `name`, `label`, `type` ('text'), `value`, `aide`, `id`           | formulaires : account/show, auth/login, auth/register, admin/users/\_form, exercises/\_form, workout-days/\_form, workout-splits/\_form                                                   |
| carte-split       | `split`, `avecAuteur` (faux par défaut)                           | accueil, admin/users/show, saved/index, workout-splits/index, workout-splits/publics                                                                                                      |
| icon              | `name`, `size` (20), `label` (null) ; icônes Lucide en SVG inline | pratiquement toutes les vues et plusieurs composants                                                                                                                                      |
| logo              | aucune                                                            | layouts/app                                                                                                                                                                               |
| logo-mark         | `size` (32)                                                       | auth/login, auth/register, composant logo                                                                                                                                                 |
| etat-vide         | `icone` ('dumbbell' par défaut)                                   | admin/users/index, admin/users/show, errors/403, errors/404, history/index, history/progress, saved/index, seance/show, workout-splits/index, workout-splits/publics, workout-splits/show |
| bouton-sauvegarde | `split`, `sauvegarde` (faux par défaut)                           | saved/index, workout-splits/publics, workout-splits/show                                                                                                                                  |
| exercice-chiffres | `exercice`                                                        | seance/show, workout-splits/show                                                                                                                                                          |

### Interface Vue

```text
resources/js/
  spa.js                      point d'entrée : createApp(App).use(router).mount("#app")
  vue/
    App.vue                   bandeau « Interface Vue », SessionStatus, RouterView
    router.js                 routes
    pages/
      WorkoutList.vue         liste des workouts publics
      WorkoutDetail.vue       détail d'un workout public
      NotFound.vue            page introuvable
    components/
      SessionStatus.vue       nom du compte connecté, ou lien « Connexion »
    services/
      http.js                 client axios (baseURL /api)
```

Routes Vue (`createWebHistory('/app/')`) :

| Chemin             | Nom      | Composant     |
| ------------------ | -------- | ------------- |
| `/`                | workouts | WorkoutList   |
| `/workouts/:id`    | workout  | WorkoutDetail |
| `/:pathMatch(.*)*` | aucun    | NotFound      |

Appels d'API :

| Composant         | Point d'API                                                                       |
| ----------------- | --------------------------------------------------------------------------------- |
| WorkoutList.vue   | GET /api/workout-splits                                                           |
| WorkoutDetail.vue | GET /api/workout-splits/{id}                                                      |
| SessionStatus.vue | GET /api/me (une réponse 401 est ignorée : le visiteur voit un lien de connexion) |

`spa.blade.php` étend le gabarit, charge `@vite('resources/js/spa.js')` dans la pile `scripts` et contient `<div id="app">`. Dans `workout-splits/publics.blade.php`, le bouton « Version Vue » mène à la route `spa` ; en sens inverse, `WorkoutList.vue` affiche un lien « Version classique » vers `/workouts-publics`.

### Langues

Traductions dans `lang/fr/interface.php` et `lang/en/interface.php`, ainsi que `lang/fr/validation.php` et `lang/fr/pagination.php` (pas d'équivalent anglais de ces deux derniers dans le dépôt). Le middleware `SetLocale` lit la clé `locale` de la session et n'accepte que `fr` ou `en` (repli sur `fr`). `POST /langue` enregistre le choix en session.

## 6. Frontend

### Pages Blade : fichiers statiques, sans compilation

- `public/css/app.css`, chargé par `asset()` avec un paramètre `?v=` égal à `filemtime` du fichier (invalidation du cache navigateur) ;
- `public/js/fichier.js` (formulaire de workout) et `public/js/recherche.js` (recherche dans la liste des workouts) ;
- police Barlow Condensed dans `public/fonts` ;
- icônes en SVG inline (composant `icon`).

### Vite

`vite.config.js` déclare trois entrées (`resources/css/app.css`, `resources/js/app.js`, `resources/js/spa.js`) et les plugins `laravel-vite-plugin`, `@tailwindcss/vite` et `@vitejs/plugin-vue`. Seule `spa.blade.php` utilise `@vite` : Vite ne sert que la SPA. `resources/css/app.css` et `resources/js/app.js` sont des entrées de compilation qu'aucune vue ne charge.

Le service `node` (profil `frontend`) lance Vite :

```bash
# Serveur de développement (port 5173)
docker compose run --rm --service-ports --user "$(id -u):$(id -g)" node npm run dev -- --host

# Compilation de production (génère public/build)
docker compose run --rm --user "$(id -u):$(id -g)" node npm run build
```

Le fichier `public/hot` existe pendant `npm run dev` (les pages chargent alors les assets depuis Vite) ; sinon `public/build/manifest.json` est lu. `public/hot` et `public/build` sont ignorés par Git.

### Dépendances (package.json)

| Paquet              | Version | Type          |
| ------------------- | ------- | ------------- |
| vue                 | ^3.5.47 | dépendance    |
| vue-router          | ^5.6.1  | dépendance    |
| axios               | ^1.22.0 | développement |
| vite                | ^7.0.7  | développement |
| @vitejs/plugin-vue  | ^6.1.1  | développement |
| laravel-vite-plugin | ^2.0.0  | développement |
| tailwindcss         | ^4.0.0  | développement |
| @tailwindcss/vite   | ^4.0.0  | développement |
| concurrently        | ^9.0.1  | développement |

## 7. Tests et CI

### Configuration

- `phpunit.xml` : deux suites, `Unit` (`tests/Unit`) et `Feature` (`tests/Feature`) ; base SQLite en mémoire (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`), cache et session en `array`.
- `tests/TestCase.php` : `Http::preventStrayRequests()` (bloque les appels HTTP réels non simulés), `Notification::fake()` et `Storage::fake('public')`.
- Les tests Feature utilisent `RefreshDatabase`.
- Total : 59 tests, 138 assertions.

### Fichiers de tests

| Fichier                              | Tests | Couverture                                                               | Auteur                     |
| ------------------------------------ | ----- | ------------------------------------------------------------------------ | -------------------------- |
| Feature/ExampleTest                  | 1     | accueil accessible (squelette Laravel adapté avec RefreshDatabase)       | Loïc                       |
| Feature/CreationWorkoutSplitTest     | 2     | création d'un workout (réussite, nom vide)                               | Loïc                       |
| Feature/ModificationWorkoutSplitTest | 3     | modification (propriétaire, autre compte, visiteur)                      | Loïc                       |
| Feature/InscriptionCaptchaTest       | 2     | inscription avec reCAPTCHA simulé (refusé, accepté)                      | Loïc                       |
| Feature/ProgrammeJsonTest            | 2     | dépôt du fichier programme (accepté, invalide)                           | Loïc                       |
| Feature/WorkoutSplitApiTest          | 8     | API des workouts (chapitre 11)                                           | Loïc                       |
| Unit/ExampleTest                     | 1     | squelette Laravel                                                        | squelette Laravel          |
| Feature/SuppressionWorkoutSplitTest  | 3     | suppression (propriétaire, autre compte, visiteur)                       | Claude Code, relu par Loïc |
| Feature/ConsultationWorkoutSplitTest | 3     | consultation (public, privé, inexistant)                                 | Claude Code, relu par Loïc |
| Feature/ListeWorkoutSplitTest        | 3     | liste (mes workouts, autre compte, visiteur)                             | Claude Code, relu par Loïc |
| Feature/ExerciceTest                 | 6     | ajout, modification, suppression d'exercices                             | Claude Code, relu par Loïc |
| Feature/AdminCompteTest              | 6     | liste, modification et suppression de comptes, accès refusé              | Claude Code, relu par Loïc |
| Feature/AdminWorkoutTest             | 7     | droits du manager (compte, fiche, workouts, exercice, membre refusé)     | Claude Code, relu par Loïc |
| Feature/ConnexionTest                | 2     | connexion (bons identifiants, mauvais mot de passe)                      | Claude Code, relu par Loïc |
| Feature/CompteTest                   | 4     | modification et suppression du compte, mauvais mot de passe, visiteur    | Claude Code, relu par Loïc |
| Unit/LectureProgrammeJsonTest        | 6     | lecture du programme JSON (valide, sans jours, 15 jours, séries limites) | Claude Code, relu par Loïc |

### Intégration continue

Fichier `.github/workflows/ci.yml`, workflow « Tester Laravel ». Déclencheurs : `push` et `pull_request`. Un job `tests` s'exécute sur `ubuntu-latest` avec une matrice sur les suites `[Unit, Feature]`. Étapes :

1. checkout du dépôt ;
2. compilation de Vue : `docker run` de `node:26-alpine` avec `npm ci && npm run build` ;
3. construction de l'image avec le `Dockerfile` ;
4. `docker run` de l'image avec `php artisan test --testsuite=<suite>`, avec `APP_ENV=testing`, une `APP_KEY` factice, SQLite en mémoire et `MAIL_MAILER=array`.

Render ne déploie la branche `main` que si ces vérifications passent (`autoDeployTrigger: checksPass`). Remarque : `public/build` figure dans `.dockerignore`, donc l'image de test n'embarque pas la compilation ; l'étape 2 vérifie que la compilation réussit.

## 8. Déploiement

### Images Docker

|                       | Dockerfile (développement et CI)                                        | Dockerfile.prod (production)                                                              |
| --------------------- | ----------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Image de base         | `php:8.2-apache`                                                        | étape `node:26-alpine` (nommée `frontend`), puis `php:8.2-apache`                         |
| Extensions et paquets | `pdo_mysql`, `pdo_sqlite`, `mbstring`, module Apache `rewrite`, `unzip` | idem, plus `ca-certificates` et `git`                                                     |
| Dépendances Composer  | `composer install` avec les dépendances de développement                | `composer install --no-dev`                                                               |
| Compilation de Vue    | non (faite à part : conteneur `node` ou étape de la CI)                 | oui : étape `node` (`npm ci`, `npm run build`), puis copie de `public/build` dans l'image |
| Commande de démarrage | `apache2-foreground`                                                    | `./docker/entrypoint-prod.sh`                                                             |

Dans les deux cas, `docker/apache-vhost.conf` est copié comme site par défaut : `DocumentRoot /var/www/html/public`, `AllowOverride All`.

En développement, `compose.yaml` monte le dépôt dans le conteneur `app` (volume `.:/var/www/html`).

### Script de démarrage de production

`docker/entrypoint-prod.sh` : applique le port `$PORT` fourni par Render (80 par défaut) à `ports.conf` et au VirtualHost d'Apache, exécute `php artisan migrate --force`, crée le lien `public/storage` s'il est absent (`storage:link`), puis lance `exec apache2-foreground`.

### render.yaml

Service web `simpleworkout`, runtime `docker`, plan `free`, branche `main`, `dockerfilePath: ./Dockerfile.prod`, `autoDeployTrigger: checksPass`, `healthCheckPath: /up`.

Variables d'environnement (noms seulement) :

- valeurs fixes dans le fichier : `APP_ENV`, `APP_DEBUG`, `LOG_LEVEL`, `LOG_CHANNEL`, `SESSION_SECURE_COOKIE`, `DB_CONNECTION` ;
- saisies sur Render (`sync: false`) : `APP_KEY`, `APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`.

### Hébergement

- Application : https://simpleworkout.onrender.com
- Base de données MySQL hébergée sur filess.io.
- `.dockerignore` exclut notamment `.git`, `.env*`, `.vscode`, `auth.json`, `vendor`, `node_modules`, les bases SQLite, les journaux, caches, sessions et vues compilées de `storage`, `public/storage`, `public/build`, `public/hot`, `storage/app/public/*` et `storage/app/private/*`.
- Contraintes du plan gratuit : mise en veille du service (environ 50 s au réveil) et disque éphémère (les fichiers JSON téléversés sont perdus à chaque redéploiement).

## 9. Historique

| Chapitre      | Branche / étiquette         | Période                 | Réalisation                                                                                                                                                                                                                                                                                                                                                                                                     | Ce qui en reste aujourd'hui                                                                                                |
| ------------- | --------------------------- | ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Ch. 01        | projet-chapitre-01          | 2026-09-04              | Projet chapitre 01 (2 commits) : `index.php`, `recits.php`, README et dossier `MySQL/` (schéma SQL, diagramme, modèle MySQL Workbench)                                                                                                                                                                                                                                                                          | Remplacé                                                                                                                   |
| Ch. 02        | projet-chapitre-02          | 2026-08-28 à 2026-09-11 | Premier commit et SQL, puis PHP organisé en Controleurs, Modeles et Vues (accueil, récits, exercices), `config/bd.php`, `database/schema.sql`, gabarit et CSS                                                                                                                                                                                                                                                   | Remplacé                                                                                                                   |
| Ch. 03        | projet-chapitre-03          | 2026-09-15 à 2026-09-18 | Routage, workout, jours, exercices ; routage frontal, CSRF, table `logged_sets`, formulaire d'ajout, suppression avec confirmation                                                                                                                                                                                                                                                                              | Table `logged_sets` conservée (schéma)                                                                                     |
| Ch. 04        | projet-chapitre-04          | 2026-09-29              | Conversion POO, MVC orienté objet, routeur, URL lisibles, authentification (PHP sans framework)                                                                                                                                                                                                                                                                                                                 | Remplacé par Laravel                                                                                                       |
| Ch. 05        | aucune branche ni étiquette | non applicable          | Installation de l'environnement (Docker), faite en même temps que le chapitre 6, sur la branche projet-chapitre-06                                                                                                                                                                                                                                                                                              | Voir chapitre 6                                                                                                            |
| Ch. 06        | projet-chapitre-06          | 2026-10-06 à 2026-10-09 | Application PHP remplacée par Laravel, Docker Compose et MySQL, migrations du schéma SimpleWorkout, premier CI Laravel, récits utilisateurs                                                                                                                                                                                                                                                                     | Base Docker, migrations `2026_10_06_*` et CI toujours en place                                                             |
| Ch. 07        | projet-chapitre-07          | 2026-10-16 à 2026-10-22 | Relations Eloquent, factories, seeder, CRUD des workouts (contrôleur ressource, Form Request, vues), transaction « un seul workout actif », `public/css/app.css`, page des récits                                                                                                                                                                                                                               | CRUD et Form Request toujours en place (CSS réécrit plus tard)                                                             |
| Ch. 08        | projet-chapitre-08          | 2026-10-29              | Colonne `program_path` et téléversement du programme JSON, page d'accueil avec workout actif, recherche JSON asynchrone (`RechercheWorkoutSplitController`, `public/js/recherche.js`), traductions fr/en et middleware `SetLocale`                                                                                                                                                                              | Tout est toujours en place (programme JSON restauré et étendu, voir test-claude-code)                                      |
| Ch. 09        | projet-chapitre-09          | 2026-10-30 à 2026-11-03 | Colonne `role`, inscription avec reCAPTCHA côté serveur, connexion et déconnexion, workouts publics, Mon compte, middleware `EnsureManager` et page d'administration, `WorkoutSplitPolicy` et page 403                                                                                                                                                                                                          | Authentification, reCAPTCHA et `EnsureManager` en place ; policy réécrite et administration remplacée sur test-claude-code |
| Hors chapitre | test-claude-code            | 2026-11-03 à 2026-12-04 | Essai personnel avec Claude Code, hors des travaux remis (détail ci-dessous)                                                                                                                                                                                                                                                                                                                                    | Fusionné dans main par le commit bec12bf, sans les tests écrits par Claude Code                                            |
| Ch. 10        | projet-final                | 2026-12-04 à 2026-12-05 | Tests et CI : `phpunit.xml` (SQLite isolée), `TestCase`, `ExampleTest`, CI Unit/Feature, tests écrits par Loïc (Création, Modification, InscriptionCaptcha, ProgrammeJson), tests produits avec Claude Code puis relus (Suppression bee3a9d, Consultation, Liste, Exercice, AdminCompte, AdminWorkout, Connexion, Compte, Unit/LectureProgrammeJson), `.claude/settings.json` (sandbox strict, secrets bloqués) | En place                                                                                                                   |
| Ch. 11        | projet-final                | 2026-12-05 à 2026-12-06 | API Sanctum : installation de Sanctum, `HasApiTokens`, `Api\WorkoutSplitController`, `WorkoutSplitResource`, `EnregistrerWorkoutSplitApiRequest`, `SessionTokenController` (connexion et déconnexion par jeton), collection Postman (`testpostman/`), `WorkoutSplitApiTest`, contrat dans le README                                                                                                             | En place                                                                                                                   |
| Ch. 12        | projet-final                | 2026-12-06              | Vue, service node, coquille Vue, routeur, client axios, route de repli `/app`, pages des workouts publics, compte connecté (`/api/me`, `statefulApi`), compilation de Vue dans le CI, intégration au gabarit et bouton « Version Vue »                                                                                                                                                                          | En place                                                                                                                   |
| Ch. 13        | projet-final                | 2026-12-06              | Déploiement : `Dockerfile.prod`, `entrypoint-prod.sh`, `.dockerignore`, `forceScheme` https, `render.yaml`, Render et MySQL filess.io                                                                                                                                                                                                                                                                           | En place                                                                                                                   |

Contenu de la branche test-claude-code (d'après la section « Réalisé avec Claude Code » du README au commit 85d5437) : thème sombre et `public/css/app.css` réécrit, mise en page responsive, logo SVG, icônes Lucide, police Barlow Condensed, composants Blade, vues refaites, pages 403 et 404 ; CRUD et réordonnancement des jours et des exercices ; workout actif et workout du jour ; workouts publics ou privés, sauvegarde et copie ; séance, historique et progression ; Mon compte modifiable et supprimable ; administration complète (`Admin\UserController` remplace `AdministrationController`) ; 3 migrations (`is_public` et `description`, `weight` et `rest_seconds`, `saved_workouts`) ; `WorkoutSplitPolicy` réécrite ; Form Requests ; traductions ; tests (non fusionnés) ; programme JSON du chapitre 8 restauré depuis le code de main puis amélioré (zone de dépôt, résumé lisible, import en jours et exercices via `app/Support/ProgrammeJson.php`).

### Utilisation de Claude Code

Claude Code a servi à deux endroits : la branche test-claude-code (liste ci-dessus), fusionnée dans main sans ses tests, et les 9 fichiers de tests du chapitre 10 (SuppressionWorkoutSplitTest, ConsultationWorkoutSplitTest, ListeWorkoutSplitTest, ExerciceTest, AdminCompteTest, AdminWorkoutTest, ConnexionTest, CompteTest, Unit/LectureProgrammeJsonTest), relus par Loïc. Le détail de l'exemple d'utilisation figure dans le README, section « Utilisation d'un agent IA ».

## 10. Limites connues

- Les tables `profiles` et `user_progress` ont leurs migrations, mais `User` n'a pas de relation vers elles (les modèles n'ont que la relation `user`) et aucun code ne les remplit.
- Les colonnes `exercises.sub1`, `sub2`, `subs` et `workout_splits.override_day_id` existent en base mais ne sont utilisées nulle part dans `app/` ni dans `resources/`.
- `POST /workout-splits` (web) n'appelle pas la Gate `create` (seulement `auth`) ; la méthode `create` de la policy n'est utilisée que par l'API.
- `DELETE /series/{loggedSet}` est contrôlé par `abort_unless` dans le contrôleur, pas par une policy.
- Routes sans test automatisé : séance, historique, progression, sauvegarde et copie, jours, déplacements, programme (import et retrait), recherche, langue, `/app`, `POST /api/login`, `GET /api/me`, `POST /api/logout`.
- Les entrées Vite `resources/css/app.css` et `resources/js/app.js` sont compilées, mais aucune vue ne les charge.
- Plan gratuit de Render : mise en veille du service et disque éphémère (les fichiers JSON téléversés disparaissent au redéploiement).
- Pas de tests navigateur ni de tests de la SPA.
