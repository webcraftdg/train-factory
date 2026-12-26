# TrainFactory — suite de tests Symfony

Source analysée : archive src(20261226-083818).zip (état du 26 décembre 2026).
Cette livraison ajoute exclusivement des tests et une configuration PHPUnit distincte.
Aucun fichier métier de src/, aucune migration, aucun fichier Angular et aucune
configuration de production ne sont remplacés.

## 1. Installation

Extraire cette archive à la racine du projet train-factory (au même niveau que
composer.json), en fusionnant le dossier tests avec l'existant :

    train-factory/
    ├── src/
    ├── tests/
    │   └── TrainFactory/
    │       ├── Unit/
    │       ├── Integration/
    │       ├── Functional/
    │       ├── Support/
    │       └── bootstrap.php
    └── phpunit.trainfactory.xml

La configuration est volontairement distincte du phpunit.xml déjà éventuellement
présent. Les tests utilisent PHPUnit 10+ (attributs DataProvider et Group),
Symfony FrameworkBundle, BrowserKit, DomCrawler, Validator, Form et Doctrine.
Certaines intégrations s'appuient également sur LexikJWTAuthenticationBundle,
GesdinetJWTRefreshTokenBundle, PhpSpreadsheet et ton package DataPipeline.

Dans le projet complet, vérifier d'abord :

    php -v
    composer show phpunit/phpunit
    composer show symfony/browser-kit
    composer show symfony/dom-crawler

Si PHPUnit et les composants de test manquent, installer le pack de test Symfony
dans les dépendances de développement (vérifier les contraintes Composer du projet) :

    composer require --dev symfony/test-pack

Ne pas remplacer les fichiers existants de configuration de test sans les comparer.

## 2. Commencer sans base de données (tests unitaires)

    vendor/bin/phpunit -c phpunit.trainfactory.xml --testsuite unit --list-tests
    vendor/bin/phpunit -c phpunit.trainfactory.xml --testsuite unit --exclude-group regression

Le second appel exécute les comportements nominaux et les comportements d'erreur
déjà attendus du code (y compris les refus d'accès). Les tests du groupe
regression portent sur des corrections à effectuer ou des hypothèses à valider.

Pour examiner uniquement les régressions unitaires :

    vendor/bin/phpunit -c phpunit.trainfactory.xml --testsuite unit --group regression

Commencer par cette étape et corriger les éventuelles incompatibilités de
version avant de préparer la base.

## 3. Base MariaDB/MySQL exclusivement dédiée aux tests

L'archive reçue contient uniquement src/ ; elle ne permet pas de confirmer
composer.lock, config/packages/test, security.yaml, les migrations, les clés JWT
du projet, les templates Twig ni la configuration exacte de Doctrine.

Utiliser une instance locale et un utilisateur SQL de test, jamais la base OVH
de production, ni la base de développement contenant les vraies séances.

Exemple à ADAPTER dans .env.test.local (ne pas commiter les identifiants) :

    DATABASE_URL="mysql://trainfactory_test:mot_de_passe_local@127.0.0.1:3306/train_factory?charset=utf8mb4"
    MAILER_DSN="null://null"
    MAILER_DNS="null://null"

Attention : Symfony/Doctrine ajoute souvent automatiquement le suffixe _test
dans config/packages/doctrine.yaml pour APP_ENV=test. Si cette règle existe,
l'URL ci-dessus doit viser train_factory pour produire train_factory_test.
Si elle n'existe pas, utiliser train_factory_test directement. Vérifier le nom
réel avant toute commande. Le garde-fou de DatabaseTestCase exige un nom se
terminant par _test, éventuellement suivi d'un numéro de processus. Il vérifie
également SELECT DATABASE() avant de commencer une transaction.

Préparer la base de test neuve :

    APP_ENV=test php bin/console doctrine:database:create --if-not-exists
    APP_ENV=test php bin/console doctrine:migrations:migrate --no-interaction
    APP_ENV=test php bin/console doctrine:schema:validate

S'assurer que framework.test est activé pour l'environnement test et que les
clés JWT sont accessibles localement. Utiliser une paire de clés JWT réservée
aux tests si possible, jamais les clés privées de production. Vérifier également
que les templates Twig sont présents, notamment notification/cancel.html.twig,
notification/cancelled.html.twig et bo/notification/index.html.twig.

Les deux orthographes MAILER_DSN et MAILER_DNS sont forcées à null://null dans
la configuration PHPUnit par précaution. Les tests du processeur injectent un
MailerInterface simulé. Si la configuration Mailer de ton projet utilise une
autre variable ou une autre stratégie de transport, vérifier que les emails
sont effectivement neutralisés avant le premier test fonctionnel.

Pour les tests de base, chaque cas ouvre une transaction extérieure et effectue
un rollback au tearDown ; les API sont testées via de vrais JWT, pas loginUser()
sur les routes stateless. Le BO utilise loginUser avec le contexte du firewall
déterminé par la configuration Symfony. Sans TRAINFACTORY_TEST_DB=1, les tests
base/HTTP concernés sont ignorés (pas réussis). Un contrôle de transaction
signale un éventuel reset Doctrine incompatible. Exécuter séquentiellement ; ne
pas activer une extension transactionnelle supplémentaire sans adapter le
support, ni lancer le vrai worker de notifications sur cette base durant les tests.

## 4. Tests intégration et fonctionnels

    TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml --testsuite integration --exclude-group regression
    TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml --testsuite functional --exclude-group regression

Pour commencer spécifiquement par les notifications :

    TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml --filter AccountDeletionIntegrationTest --exclude-group regression

Pour contrôler le cycle HTTP de demande d'effacement après raccordement :

    TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml --filter AccountDeletionApiTest

Pour afficher seulement les régressions :

    TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml --group regression

Enfin, tous les tests, sans exception :

    TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml

Il est normal que certains tests de régression révèlent des erreurs sur cette
version du code. Ils ne sont pas marqués comme réussis artificiellement. La
suite nominale peut elle aussi révéler d'autres anomalies ou une différence de
configuration. Ne pas dégrader les assertions pour obtenir artificiellement
une suite verte.

## 5. Couverture réelle : Xdebug

Si Xdebug est installé avec la prise en charge de coverage :

    XDEBUG_MODE=coverage TRAINFACTORY_TEST_DB=1 vendor/bin/phpunit -c phpunit.trainfactory.xml --exclude-group regression --coverage-text --coverage-html var/coverage/trainfactory

Ouvrir ensuite var/coverage/trainfactory/index.html. Relancer sans exclusion
lorsque les régressions sont corrigées. Le pourcentage de couverture ne peut
être donné qu'après l'exécution dans le projet complet.

## 6. Inventaire de la suite

| Niveau | Classes | Méthodes test | Objectif |
|---|---:|---:|---|
| Unitaire | 11 | 63 | Règles métier, contrôles, resolvers, transitions, erreurs |
| Intégration | 4 | 10 | Doctrine, SQL JSON, transactions, sérialisation, XLSX |
| Fonctionnel | 7 | 38 | Requêtes HTTP, JWT, permissions, CRUD, planning, BO |
| Total | 22 | 111 | Hors déclinaisons supplémentaires des fournisseurs de données |

18 méthodes portent l'attribut Group('regression'). Les fournisseurs de données
déclinent les 55 couples permissions/visibilité (11 cas × 5 permissions) ainsi
que les rôles utilisateurs, les durées, les demandes de suppression et les
types/statuts de notifications. Utiliser --list-tests pour obtenir le nombre
effectivement découvert par la version PHPUnit installée.

### Unitaire

- EntityTest : durée simple et rounds, hydratation, relation ActivityExercise,
  ordre indépendant par activité, suppression des relations, tableaux
  réindexés, durée bloc/séance, export sous forme de lignes, ordre explicite
  des blocs/activités, état utilisateur, propriété du planning, enums et dates.
- PayloadTest : conversion tableau/JSON/modèle, champs facultatifs.
- SecurityTest : matrice ResourceVoter, UserVoter, UserChecker et validation
  des droits d'accès, profils inactifs et inconnus.
- ResourceVisibilityTest : création globale refusée, réutilisation autorisée
  des exercices globaux existants, pas de promotion privée en globale.
- ResolverTest : création, mise à jour, accès en lecture seule, erreurs
  imbriquées, synchronisation des relations, clonage avec réutilisation des
  exercices privés, durée et validation de l'arbre.
- UtilityTest : formatage des erreurs Angular, filtres paramétrés, résolution
  d'organisation et normalisation canEdit/createdBy.
- AccountDeletionRequestServiceTest : routage vers l'administrateur ou
  super-admin, demande unique, validation des options, désactivation,
  révocation, token au bon format, annulation et cas d'erreur.
- NotificationServiceTest : création sans flush prématuré, validation,
  retry, annulation technique, rétention/purge.
- NotificationProcessorTest : emails simulés, échec SMTP, retry partiel,
  absence de renvoi du premier email, token haché, récupération des tâches
  bloquées et sélection des templates.
- RefreshTokenServiceTest : révocation du cookie et cookie absent.
- NotificationCommandTest : limite invalide, retour d'erreur partielle et purge.

### Intégration

- NotificationRepositoryTest : requêtes SQL JSON réelles, statut, date, tentatives,
  recherche par token et protection contre purge des demandes non résolues.
- AccountDeletionIntegrationTest : persistance du cycle de demande et annulation,
  suppression sélective des refresh tokens, résolution du destinataire,
  rollback d'une erreur simulée après flush.
- NotificationSerializationTest : vrai Serializer Symfony et FormFactory,
  protection du hash, confirmation obligatoire.
- ExportIntegrationTest : création d'un véritable fichier XLSX, lecture avec
  PhpSpreadsheet, vérification des cellules, nettoyage du fichier temporaire.

### Fonctionnel

- SessionApiTest : création imbriquée, durée et JSON, PATCH partiel, ordre
  d'exercices après reload, clonage et propriétaire des ressources, listes
  visibles, refus d'accès, modification invalide sans écriture.
- ExerciseAndPlanningApiTest : CRUD exercice/planning, visibilité,
  date immuable, distinction supprimer une planification/supprimer sa séance,
  cascade en base, lecture admin et isolation des clubs.
- BlockActivityExportApiTest : CRUD et listes des blocs/activités, statistiques,
  autorisation de l'export.
- UserApiTest : inscription, mot de passe, création admin local, listes et
  profil, recherche organisation, droits de modification/suppression.
- AuthenticationApiTest : login, mauvais mot de passe, compte désactivé,
  ancien JWT après une demande, logout et révocation du refresh token.
- AccountDeletionApiTest : nouveau contrat HTTP, utilisateur seul autorisé,
  confirmation, annulation publique, protection CSRF et lien à usage unique.
- BoNotificationTest : accès au BO, CSRF relance/annulation, filtres indépendants.

## 7. Analyse statique du code reçu : corrections prioritaires

Ces constats proviennent de la lecture du source, PAS d'une campagne de tests
exécutée. Les symptômes exacts et codes HTTP restent à confirmer localement.

| Priorité | Fichier / méthode | Constat |
|---|---|---|
| P0 sécurité | Controller/Api/UserController.php::update / Form/Api/ApiUserFormType.php | Le champ role est fourni même à un utilisateur qui édite son propre profil. UserVoter EDIT permet l'autoédition. Risque d'élévation vers CREATOR. Restreindre les champs selon la capacité métier, côté serveur. |
| P0 confidentialité | Controller/Api/ExportController.php::excel | Contrôle du rôle TRAINEE mais aucun ResourceVoter::VIEW sur la séance ciblée. Un utilisateur pourrait exporter une séance non visible dont il connaît l'id. |
| P0 confidentialité | Controller/Api/SessionPlanningController.php, Form/Api/ApiSessionPlanningType.php | EntityType peut sélectionner une séance d'une autre organisation ; le contrôleur ne contrôle pas explicitement ResourceVoter::VIEW sur la séance associée. Vérifier aussi lors du PATCH. |
| P0 droits | Controller/Api/UserController.php::delete et Security/Voter/UserVoter.php | Le super-admin a tous les droits sur les sujets User ; le DELETE supprime sans règle spécifique pour un compte super-admin. Cela contredit la règle adoptée. |
| P0 données | Repository/NotificationRepository.php::purge | Filtre seulement les statuts techniques ; une notification COMPLETED dont actionStatus reste PENDING peut être supprimée. Le compte resterait désactivé sans demande ni possibilité de traitement. |
| P1 blocage | Controller/Api/UserController.php::requestDeletion | Route POST /api/users/{id} au lieu de /api/users/{id}/request-deletion. Instancie une notification vide ; n'appelle pas AccountDeletionRequestService::create. UserVoter EDIT ne garantit pas la demande pour soi-même. |
| P1 blocage | Form/Api/ApiAccountDeletionRequestFormType.php | Checkbox required ne garantit pas une confirmation true côté serveur. Ajouter une contrainte métier explicite (p. ex. IsTrue), et vérifier les valeurs/règles du payload. |
| P1 blocage | Service/NotificationProcessor.php | L'email construit /account/deletion/cancel/{token} alors que Controller/NotificationController.php expose /notification/cancel/{token}. Générer via le routeur, ou aligner les chemins. |
| P1 blocage | Entity/Notification.php | getDateCreate(), getDateUpdate(), getDateSent() déclarent ?DateTime alors que les propriétés et setters utilisent DateTimeImmutable. TypeError dès l'appel avec une valeur non nulle. |
| P1 données | Entity/Notification.php | actionStatus est optionnel dans le modèle mais ORM Column ne précise pas nullable:true. À confirmer avec le schéma/migration ; les notifications sans action métier doivent être possibles. |
| P1 droits | Validator/ResourceVisibilityValidator.php | Retourne immédiatement pour une valeur non-array. Le formulaire direct ExerciseController reçoit une entité Exercise ; le contrôle global peut être contourné. Tester le POST direct ainsi que les usages imbriqués. |
| P1 fonctionnel | Controller/Api/ActivityController.php::manageActivity et Service/ExerciseResolver.php | Le contrôleur transmet le contenu transformé du formulaire. EnumType peut fournir un objet Visibility, mais ExerciseResolver appelle Visibility::tryFrom sur cette valeur. Le contrôleur Session transmet, lui, le JSON brut. Harmoniser le contrat. |
| P1 fonctionnel | Controller/Api/UserController.php::update | Le code cherche password dans le JSON, mais ApiUserFormType collecte plainPassword. Le hachage utilise getPassword() au lieu de getPlainPassword(). Test de changement réel du mot de passe. |
| P1 fonctionnel | Service/NotificationProcessor.php / AccountDeletionRequestService.php::cancel | Annuler l'action ne neutralise pas nécessairement les envois techniques en attente. Un retry pourrait envoyer un nouveau lien de suppression après annulation. |
| P2 validation | Entity/User.php et Controller/Api/RegistrationController.php | Length(min:8) n'inclut pas le groupe user:registration. La restriction Angular ne suffit pas pour l'API publique. |
| P2 BO | Controller/Bo/NotificationController.php::index | actionStatus est lu à partir du paramètre status, et non du filtre actionStatus. Les deux états deviennent indissociables. |

### Autres sujets à vérifier avant publication

- Annulation : réactiver automatiquement l'utilisateur est risqué si le compte
  ou l'organisation a également été désactivé pour une autre raison. Il faut
  distinguer l'origine de la désactivation. La confirmation d'annulation et
  la confirmation de suppression effective ne sont pas encore raccordées.
- Le délai de réflexion doit être opposable lors du traitement final ; le
  service le calcule, mais aucun service de suppression définitive n'est
  présent dans l'archive. L'attribution/transfert des contenus, la suppression
  des comptes et des organisations et l'anonymisation éventuelle ne sont donc
  pas encore testables comme fonctionnalités implémentées.
- Le hash de token doit rester absent de toute sérialisation publique et des
  logs. Générer l'URL à partir du nom de la route évite les divergences.
- Le stockage de dateArchived de Session utilise DATE_IMMUTABLE avec une
  propriété DateTime mutable. Vérifier le parcours archivage.
- Les filtres des repositories Session/SessionPlanning répètent parfois les
  conditions ajoutées par ParamsQueryResolver avec des noms de champs non
  préfixés. Leurs parcours filtrés méritent des tests supplémentaires.
- L'ordre des blocs/activités est encore géré différemment des exercices :
  getSerializedBlocks / getSerializedActivities réindexent mais n'appliquent
  pas toujours getOrderedBlocks / getOrderedActivities. Décider si leur ordre
  est contractuel et migrer les tables de relations si nécessaire.
- Les tests actuels simulent le transport email, pas la réception réelle ni le
  comportement d'OVH/Mailjet. Ils ne vérifient pas le cron, les courses entre
  deux processus, la configuration exacte du refresh endpoint, tous les écrans
  Twig, le navigateur Angular ou le stockage WebView Android.
- Les tests BO et JWT utilisent le code du projet complet ; les templates et
  la configuration ne sont pas dans l'archive et leurs détails restent à
  vérifier lors de l'exécution.

## 8. Bilan et limites de la livraison

L'architecture est déjà favorable aux tests : services bien identifiés, logique
de visibilité centralisée, resolver distinct pour chaque niveau et payload
structuré. Le point faible actuel est l'application de ces règles dans tous les
points d'entrée HTTP, plutôt que leur seule présence dans les services.

Les sources des tests ont été comparées aux signatures du code transmis.
Le XML a été parsé, les délimiteurs PHP contrôlés lexicalement et le ZIP vérifié.
Cet environnement ne dispose ni du binaire PHP ni de Composer et le projet
fourni ne contient pas vendor/, config/, migrations/, templates/ ou la base.
Je n'ai donc pas exécuté php -l, PHPUnit, ni mesuré la couverture. Les tests
sont une première suite à valider sur ton poste, non une garantie de succès
immédiat. Les tests de régression expriment les règles voulues, pas les bugs
existants comme comportements acceptables.
