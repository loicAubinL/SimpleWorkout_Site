# SimpleWorkout_Site

Application de suivi d'entraînement faite avec Laravel 12 dans Docker (PHP 8.2, Apache, MySQL 8.4) :
splits → jours → exercices, séances avec séries enregistrées, historique et progression,
workouts publics à sauvegarder ou copier, et administration des comptes.

## Réalisé avec Claude Code

> [!NOTE]
> Une grande partie de l'application a été réalisée avec **Claude Code** (assistant de
> programmation IA d'Anthropic), sur la branche `test-claude-code`, puis fusionnée dans `main`.

### Travaux du cours : faits sans Claude Code

**Tous les travaux remis dans le cadre du cours 420-5H6-MO ont été faits sans Claude Code.**
Les projets des chapitres 1 à 9, conservés sur les branches et étiquettes `projet-chapitre-XX`,
ont été réalisés entièrement par moi. Ces branches et étiquettes n'ont pas été modifiées.

Claude Code a été utilisé **après coup, en dehors du cours**, sur la branche `test-claude-code` :
un essai personnel entre les sessions de cours pour terminer l'application, fusionné ensuite
dans `main`.

### Pourquoi

Je voulais terminer l'application rapidement et qu'elle soit **100 % fonctionnelle** avant
de passer à une étape de tests plus poussée et à un déploiement plus complet.

### Ce qui a été fait avec Claude Code

- **Visuel** : thème sombre sportif (`public/css/app.css` réécrit), mise en page responsive
  avec menu mobile, logo SVG et favicon, icônes Lucide, police Barlow Condensed,
  composants Blade (`champ`, `carte-split`, `icon`, `logo`, `etat-vide`, `bouton-sauvegarde`…),
  toutes les vues refaites, pages d'erreur 403 et 404.
- **Fonctionnalités** :
    - jours et exercices d'un workout : création, modification, suppression, réordonnancement ;
    - workout actif et « workout du jour » à l'accueil ;
    - workouts privés / publics, sauvegarde et copie d'un workout ;
    - séance avec séries enregistrées, historique et progression par exercice ;
    - Mon compte modifiable et supprimable ;
    - administration complète des comptes (remplace l'ancienne page en lecture seule).
- **Base de données** : 3 migrations (`is_public` sur les workouts, charge et repos des
  exercices, table `saved_workouts`), nouvelles relations dans les modèles, factories
  et seeder réaliste avec six semaines d'historique.
- **Sécurité et autorisation** : `WorkoutSplitPolicy` réécrite (propriétaire, public/privé,
  responsable), nouvelles FormRequests, routes réorganisées (`routes/web.php`).
- **Traductions** : interface fr / en mise à jour, messages de validation en français.
- **Tests** : tests automatisés, gardés seulement sur la branche `test-claude-code`
  (voir la section [Tests](#tests)).
- **Documentation** : ce README et la page `/recits` (récits marqués complétés).

### Programme JSON du chapitre 8 : restauré et amélioré

Le téléversement d'un fichier programme JSON (mon travail du chapitre 8) avait d'abord été retiré
sur la branche. Il a été **restauré à partir de mon code de `main`** (même validation : `.json`,
512 Ko max, contenu JSON valide ; nom de fichier aléatoire ; nettoyage du fichier si l'écriture
en base échoue ; l'ancien fichier supprimé au remplacement ; route `DELETE /workout-splits/{id}/programme`),
puis amélioré avec Claude Code :

- zone de dépôt (clic ou glisser-déposer) dans le formulaire du workout ;
- résumé lisible du programme sur la fiche (jours, jours de repos, « 4 × 6-8, RIR 2 ») ;
  un JSON d'une autre structure reste affiché formaté, dans un bloc repliable ;
- bouton **« Importer dans ce workout »** (propriétaire ou responsable) : crée les jours et
  exercices du fichier en une transaction (`app/Support/ProgrammeJson.php`) ; un format non
  reconnu est refusé sans rien créer ;
- la copie d'un workout n'emporte pas le fichier (supprimer la copie ne touche pas l'original).

Les fichiers de `docs/demo/` suivent ce format (`programme-invalide.json` sert à tester le refus).

### Ce qui a été retiré

- L'ancien `AdministrationController` (remplacé par `Admin/UserController`).
- Le `APP_LOCALE=en` en double dans `.env.example`.

### Après la fusion, sur un poste déjà installé

```powershell
docker compose exec app php artisan migrate
```

Applique les 3 nouvelles migrations (les données existantes sont gardées). Sur une base jetable,
`migrate:fresh --seed` donne les nouvelles données de démo.

## Prérequis

- Git
- Docker Desktop (démarré)

## Installation sur un nouveau poste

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
> Aucun build front-end n'est nécessaire : le CSS (`public/css/app.css`), la police et les icônes sont servis tels quels.

### Migrations et données de démonstration

| Commande                                                   | Effet                                                 |
| ---------------------------------------------------------- | ----------------------------------------------------- |
| `docker compose exec app php artisan migrate`              | Applique les nouvelles migrations (garde les données) |
| `docker compose exec app php artisan db:seed`              | Ajoute les données de démo (sur une base vide)        |
| `docker compose exec app php artisan migrate:fresh --seed` | **Efface toute la base**, puis recrée tables et démo  |
| `docker compose exec app php artisan migrate:status`       | État des migrations                                   |

Le seeder crée trois comptes, des splits réalistes (Push Pull Legs, Upper / Lower, Full Body, etc.)
avec leurs jours et exercices, un workout sauvegardé et six semaines d'historique de séances pour le compte démo.

> **Base séparée pour tester sans toucher à la vôtre** : créer une base vide
> (ex. `simpleworkout_claude`) dans MySQL, mettre `DB_DATABASE=simpleworkout_claude` dans `.env`,
> puis `php artisan config:clear` et `php artisan migrate --seed`.

## Comptes de test

Après le seeder (mot de passe : `password`) :

| Courriel                   | Rôle        | Contenu                                                               |
| -------------------------- | ----------- | --------------------------------------------------------------------- |
| `demo@example.test`        | Membre      | Split actif PPL (public), Full Body (privé), historique, 1 sauvegarde |
| `alex@example.test`        | Membre      | Upper / Lower et Bras express (publics), un workout privé             |
| `responsable@example.test` | Responsable | Accès à `/administration`                                             |

## Utilisation

- Site : http://localhost:8080
- MySQL (Workbench) : `127.0.0.1:3307`, identifiants de `.env`
    > Dans `.env`, garder `DB_HOST=db` et `DB_PORT=3306` : c'est le port interne au réseau Docker.
    > Le port `3307` sert seulement à se connecter depuis l'hôte (Workbench).

## Tests

```powershell
docker compose exec app php artisan test
```

> [!IMPORTANT]
> **Les tests écrits par Claude Code ne sont pas dans `main`.** Ils restent seulement sur la branche
> `test-claude-code`. Les tests du chapitre 10 (tests et intégration continue) sont faits par moi,
> sans Claude Code, directement sur `main`.

Sur la branche `test-claude-code` : 50 tests (49 Feature, 1 Unit), sur SQLite en mémoire, sans toucher
aux données MySQL. Ils couvrent le comportement serveur :

| Fichier               | Ce qui est testé                                                                                                                                                                                                                  |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `AuthTest`            | Inscription avec reCAPTCHA (valide et refusé), rôle non modifiable à l'inscription, connexion et déconnexion, redirection du visiteur                                                                                             |
| `WorkoutTest`         | CRUD de ses workouts, validation, un seul workout actif, 403 pour un autre membre, workout privé invisible, page publique et recherche, valeurs échappées, recherche JSON                                                         |
| `JourExerciceTest`    | CRUD des jours et des exercices, validation, aucun accès pour un autre membre                                                                                                                                                     |
| `SauvegardeCopieTest` | Sauvegarder / retirer, refus pour le workout privé d'un autre, workout redevenu privé retiré des sauvegardes, copie complète, privée et modifiable                                                                                |
| `SeanceTest`          | Workout du jour, enregistrer et supprimer une série, validation, avancement du cycle, aucun accès aux séances et séries d'un autre, historique et progression                                                                     |
| `CompteAdminTest`     | Modifier son profil et son mot de passe, supprimer son compte, administration interdite aux membres, CRUD des comptes, garde-fous du responsable, gestion des workouts de tous                                                    |
| `ProgrammeTest`       | Téléverser, remplacer et retirer le fichier JSON, refus d'un JSON invalide ou d'un `.txt`, 403 pour un autre membre, copie sans fichier, import des jours et exercices (positions, refus d'un format non reconnu ou sans fichier) |

Ils ne remplacent pas la phase de tests prévue ensuite : il n'y a pas encore de tests dans le
navigateur ou sur mobile, pas de tests de charge, et le code généré n'a pas été relu en détail.

## Arrêter et redémarrer

```powershell
docker compose down
docker compose up -d
```

`docker compose down -v` supprime aussi les données MySQL : à éviter sauf pour repartir d'une base vide.

## reCAPTCHA

Créer une paire de clés reCAPTCHA v2 (case « Je ne suis pas un robot », domaine `localhost`),
puis les placer dans `.env` (jamais dans Git) :

```dotenv
RECAPTCHA_SITE_KEY=
RECAPTCHA_SECRET_KEY=
```

Puis : `docker compose exec app php artisan config:clear`

## Fonctionnalités et accès

- **Visiteur** : accueil, workouts publics (avec recherche), détail d'un workout **public**, récits, connexion, inscription.
- **Membre** :
    - CRUD complet de ses workouts (splits), de leurs jours et de leurs exercices (séries, répétitions, charge, repos, RIR, notes), avec réordonnancement ;
    - un workout actif à la fois : il donne le **workout du jour** à l'accueil ;
    - un workout est **privé** par défaut, et peut être rendu **public** ;
    - **sauvegarder / retirer** un workout public (le sien ou celui d'un autre), et le **copier** dans ses workouts pour le modifier ;
    - **séance** : enregistrer ses séries, puis « Terminer » fait passer le cycle au jour suivant ;
    - **historique** des séances et **progression** par exercice (meilleure charge, volume, 1RM estimé, graphique) ;
    - **Mon compte** : modifier son nom, son courriel et son mot de passe, ou supprimer son compte ;
    - **programme JSON** : joindre un fichier à un workout, voir son résumé et l'importer en jours et exercices.
- **Responsable** : en plus, `/administration` : consulter, créer, modifier (rôle compris) et supprimer
  tous les comptes ; consulter, modifier et supprimer leurs workouts, jours et exercices ; créer un workout pour un compte.
  Garde-fous : impossible de supprimer son propre compte depuis l'administration ou de retirer le dernier responsable.

Sécurité : validation serveur (FormRequests), jeton CSRF sur chaque formulaire, autorisation par la policy
`WorkoutSplitPolicy` (propriétaire, public/privé, responsable) et le middleware `EnsureManager`,
valeurs échappées par Blade.

## Routes principales

| Méthode              | Adresse                                                                     | Action                                         | Accès                   |
| -------------------- | --------------------------------------------------------------------------- | ---------------------------------------------- | ----------------------- |
| GET                  | `/`                                                                         | Accueil (workout du jour si connecté)          | Public                  |
| GET                  | `/workouts-publics?q=`                                                      | Workouts publics avec recherche                | Public                  |
| GET                  | `/recits`                                                                   | Récits                                         | Public                  |
| POST                 | `/langue`                                                                   | Changer la langue (fr / en)                    | Public                  |
| GET / POST           | `/inscription`, `/connexion`                                                | Inscription (reCAPTCHA), connexion             | Non connecté            |
| POST                 | `/deconnexion`                                                              | Déconnexion                                    | Connecté                |
| resource             | `/workout-splits`                                                           | CRUD des workouts (détail : policy view)       | Connecté / propriétaire |
| PATCH                | `/workout-splits/{id}/activer`                                              | Définir comme actif                            | Propriétaire            |
| POST/DELETE          | `/workout-splits/{id}/programme/importer`, `/workout-splits/{id}/programme` | Importer le programme JSON, retirer le fichier | Propriétaire            |
| POST                 | `/workout-splits/{id}/copier`                                               | Copier dans mes workouts                       | Connecté (policy copy)  |
| POST/DELETE          | `/workout-splits/{id}/sauvegarde`                                           | Sauvegarder / retirer                          | Connecté (policy save)  |
| GET                  | `/sauvegardes`                                                              | Mes workouts sauvegardés                       | Connecté                |
| resource             | `/workout-splits/{id}/days`, `/days/{id}`                                   | CRUD des jours (+ `/deplacer`)                 | Propriétaire            |
| resource             | `/days/{id}/exercises`, `/exercises/{id}`                                   | CRUD des exercices (+ `/deplacer`)             | Propriétaire            |
| GET                  | `/seance/{id}?jour=`                                                        | Séance du jour                                 | Propriétaire            |
| POST                 | `/exercises/{id}/series`, `/seance/{id}/terminer`                           | Enregistrer une série, terminer                | Propriétaire            |
| DELETE               | `/series/{id}`                                                              | Supprimer une série                            | Auteur de la série      |
| GET                  | `/historique`, `/progression/{exercice}`                                    | Historique et progression                      | Connecté / propriétaire |
| GET                  | `/recherche/workouts?q=`                                                    | Recherche JSON dans mes workouts               | Connecté                |
| GET/PATCH/PUT/DELETE | `/compte`, `/compte/mot-de-passe`                                           | Mon compte                                     | Connecté                |
| resource             | `/administration/comptes`                                                   | CRUD des comptes                               | Responsable             |
| GET / POST           | `/administration/comptes/{id}/workouts`                                     | Créer un workout pour un compte                | Responsable             |

Vérifier la liste réelle : `docker compose exec app php artisan route:list --except-vendor`

## API

Toutes les requêtes envoient `Accept: application/json`.
Les écritures exigent `Authorization: Bearer <jeton>`.

| Méthode et chemin                    | Paramètres                                       | Accès                           | Réponses                         |
| ------------------------------------ | ------------------------------------------------ | ------------------------------- | -------------------------------- |
| `POST /api/login`                    | `email`, `password`                              | Public (6 essais/min)           | 200 + `token`, 422               |
| `POST /api/logout`                   | aucun                                            | Jeton                           | 204, 401                         |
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

## Crédits

- Logo SimpleWorkout : SVG fait maison (`resources/views/components/logo-mark.blade.php`, `public/favicon.svg`).
- Icônes : [Lucide](https://lucide.dev) v0.460.0, licence ISC (`public/vendor/lucide/LICENSE`), intégrées en SVG.
- Police des titres : Barlow Condensed, SIL Open Font License (`public/fonts/OFL.txt`), hébergée localement.
