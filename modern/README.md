# e-Concordance : migration vers CodeIgniter 4

Application de préproduction indépendante de l'application CodeIgniter 2 située
dans les dossiers voisins `application/` et `public/`. Ne pas remplacer le site
en production par ce socle : l'accueil, l'index biblique et la lecture sont
disponibles, ainsi que la lecture, les index et la recherche des cantiques.
Les actualités et le contact sont également disponibles. La bascule publique
attend la validation des données, des partitions et de la configuration SMTP.

## Développement local

PHP 8.3 ou plus récent est recommandé, avec `intl`, `mbstring`, `mysqli`,
`mysqlnd`, `curl`, `dom`, `xml` et `zip`. Le framework exige au minimum PHP 8.2.
Les dépendances sont verrouillées dans `composer.lock`.

Depuis ce dossier :

```sh
composer install
cp .env.example .env
php spark serve --host 127.0.0.1 --port 8080
```

Ouvrir `http://localhost:8080/`. Le fichier `.env` reste ignoré par Git.
Le mode `production` est le défaut volontaire du modèle. Pour déboguer localement,
changer `CI_ENVIRONMENT` en `development` dans `.env`, jamais sur un site public.
L'accueil fonctionne sans connexion à une base.

La lecture, les index, les actualités et les recherches nécessitent une copie
MariaDB contenant les données et les vues décrites dans « Base existante ».
Renseigner `database.default.*` dans le `.env` local avec un compte limité à
cette copie. Un export contenant uniquement la structure ne suffit pas. Si le
compte utilise l'authentification `unix_socket`, PHP doit être lancé par
l'utilisateur Linux associé ; pour `localhost`, MySQLi utilise le socket local.
Ne pas réutiliser les identifiants de production.

Dans cette arborescence, CodeIgniter utilise `modern/writable/` pour le cache,
les journaux et les sessions. Ce dossier et ses sous-dossiers `cache/`, `logs/`
et `session/` doivent exister et être accessibles en écriture par l'utilisateur
qui exécute PHP. Sur le serveur, si l'application est installée dans
`src/ec/Config/` avec le répertoire public séparé, le chemin reste
`var/ec/writable/` à la racine de cette installation ; créer les mêmes
sous-dossiers et accorder les droits à l'utilisateur PHP, sans utiliser `777`.
Le choix dépend de l'emplacement de `spark`, pas de l'existence du dossier
writable : une configuration incorrecte ne bascule pas silencieusement vers
un autre emplacement.

```sh
vendor/bin/phpunit --no-coverage tests/feature/HomeTest.php tests/feature/ContactTest.php tests/unit/HealthTest.php
composer validate --strict
```

Les tests d'exemple fournis par le générateur ne valident pas le métier historique.
La lecture est testée sur MariaDB avec le schéma réel et des textes fictifs.
La recherche est testée sur le même schéma avec un dictionnaire de flexions fictif.

## Lecture de la Bible

Routes conservées : `/bible`, `/bible/index`, `/bible/read`,
`/bible/read/{livre}`, `/bible/read/{livre}/{chapitre}` et
`/bible/read/{livre}/{chapitre}/{verset}`. Le défaut reste Genèse 1.
L'index distingue les deux testaments ; la lecture conserve les paragraphes,
les lignes poétiques, les numéros de versets, les italiques et les notes OSIS.
Le titre d’un psaume (italiques en tête du verset 1, parfois sur des versets
entiers suivants, comme Ps 51:1-2) s’affiche sur une ligne séparée, avec son
numéro de verset. Le texte des versets reste identique : les annotations
existantes gardent leur position.
Les appels de note mènent aux notes en fin de chapitre, avec un lien de retour.
La navigation conserve
les liens par chapitre, et le ciblage d'un verset garde un lien canonique
vers le chapitre.

La lecture propose des boutons Précédent/Suivant en haut et en bas du texte.
Le choix direct d'un chapitre ou d'un cantique reste accessible dans « Choisir »,
sans JavaScript. Les boutons indisponibles aux extrémités ne sont pas des liens.
La pagination des recherches conserve les options sélectionnées.

### Carnet d’étude personnel

Le carnet est intégré au lecteur moderne : créer un compte puis se connecter
permet d’annoter une sélection de texte, de créer des sujets, de relier plusieurs
passages à un sujet et de rouvrir une note en cliquant sur son repère dans le
chapitre. Les comptes, notes et passages sont isolés par identifiant utilisateur.
Les notes et sujets liés au chapitre apparaissent sans clic, en petits caractères
dans la marge, à hauteur du passage. Les annotations proches s’empilent dans
l’ordre du texte, avec leur numéro de verset. La marge utilise la largeur
disponible et reste réservée même si le chapitre n’est pas annoté, pour que le
texte ne change pas de place d’un chapitre à l’autre. Elle ne fait pas partie
du texte biblique sélectionnable. Cliquer sur le passage annoté ou son titre en
marge déplie la note ; cliquer à nouveau sur le passage ou en dehors de la note
la referme. L’icône crayon ouvre directement son éditeur. Les actions du volet
utilisent des icônes avec leur nom accessible et une infobulle : fermer ou
annuler (croix), modifier (crayon), enregistrer (disquette), ajouter ou remplacer
une sélection (plus), et retirer (corbeille). Sur téléphone,
la marge reste à côté du texte pour lire ; seul l’éditeur passe en bas de l’écran
pour laisser de la place à la saisie.

L’interrupteur **Notes**, à droite de la barre de lecture (dans **Options** sur
mobile), masque la marge, le
soulignement des passages annotés et le bouton **Annoter** : le texte se recentre
comme dans une lecture sans carnet. Les surlignages et les flèches **↗** restent
visibles et ouvrent toujours la note ou le surlignage ; le texte se recentre à la
fermeture. Le choix est propre à l’appareil (cookie `reader_notes=off`, absent
quand les notes sont affichées) et appliqué dès le rendu de la page, sans
décalage. Basculer conserve le verset affiché en haut de l’écran et ne ferme pas
une note ou un éditeur ouvert.

Après une sélection, **Annoter** ouvre l’éditeur. Le titre est facultatif, y
compris pour les sujets : sans titre, l’index utilise le début du texte.
Pour sauvegarder sans quitter
le texte, utiliser **Enregistrer** ou `Ctrl+Entrée` (`Cmd+Entrée` sur Mac).
Le menu **Carnet** (**Options** sur mobile) donne accès aux sujets et aux sélections
inter-chapitres. Pour relier un passage à un sujet existant, ouvrir le sujet,
choisir **Modifier**, sélectionner le texte puis **Ajouter la sélection**.

Dans le texte d’une note ou d’un sujet, écrire par exemple `Mat 18:20`,
`Jean 1:1-10` ou `Mat 18:20;23`. Une fois la note enregistrée, la référence
devient un lien dans la marge et dans la note ouverte. Le dernier exemple vise
**seulement les versets 20 et 23**. Les noms complets et abrégés, les espaces,
les variantes comme `Mt. 18,20`, `Jn1.1–10` et les listes de versets du même
chapitre sont reconnus. Une référence inexistante dans l’édition lue reste
du texte. Cliquer sur un lien garde la note à côté du passage.

Une petite flèche **↗** près du numéro d’un verset indique qu’une de vos notes
le cite, même en arrivant par l’index de la Bible. Elle ouvre la note, ou permet
de choisir si plusieurs notes citent ce verset. Ce repère privé est distinct
d’un surlignage ; il disparaît si la citation est retirée ou la note mise à la
corbeille. Le texte saisi reste inchangé à l’édition et à l’export.

Pour marquer un passage sans écrire, sélectionner le texte, choisir une couleur
(jaune, vert, bleu, rose ou orange), puis cliquer sur **Surligner**. Pour le
modifier, cliquer sur le texte coloré. Choisir une autre couleur, ou sélectionner
un passage plus court ou plus long puis cliquer sur **Remplacer par la sélection**.
**Enregistrer** applique les changements au même surlignage ; **Annuler** laisse
l’original intact. **Retirer le surlignage** le déplace dans la corbeille.
En cas de chevauchement, le lecteur permet de choisir la note ou le surlignage.
Pour traverser un chapitre, marquer le début dans le menu de lecture, sélectionner la fin
puis choisir **Surligner jusqu’ici**. Si un surlignage est en cours de modification,
cette sélection en remplace l’étendue après enregistrement.

Les surlignages ne figurent pas dans l’index ni dans les résultats de recherche
du carnet. L’export et l’import JSON conservent leur couleur et leurs limites
(type `highlight`, champ `color`). Les anciennes marques et les anciens fichiers
sans couleur utilisent le jaune. Pour mettre à jour une installation existante,
sauvegarder le carnet puis appliquer la migration `AddHighlightColor` avant
de servir cette version du lecteur.

La barre de lecture permet de choisir directement le livre, le chapitre et la
version. Sur mobile, seuls le livre, le chapitre et les flèches restent visibles ;
le menu **Options** regroupe la version et, si l’utilisateur est connecté, les
outils du carnet. Un choix à la souris ou au toucher charge aussitôt le
passage (un nouveau livre s’ouvre au chapitre 1). Au clavier, les flèches et la
saisie de lettres ne chargent rien ; Entrée ou la sortie du champ valide le
choix. Si le chargement échoue, les listes reviennent au passage affiché. Le
changement de version conserve les versets ciblés. Quand le volet est ouvert,
ces changements et les liens vers les passages associés conservent le
brouillon en mémoire. Fermer un
brouillon modifié ou le remplacer demande confirmation ; ce n’est pas une
sauvegarde hors ligne. Sans JavaScript, l’index et les formulaires du carnet
restent disponibles en pages classiques, et la version se change avec le
bouton « Afficher ».

La requête privée du chapitre charge les aperçus (jusqu’à 240 caractères affichés)
avec leurs ancres, sans requête par note. Le texte intégral est demandé à
l’ouverture. Le placement des notes est isolé dans un module JavaScript natif :
il suit les lignes de texte, le redimensionnement et les changements de chapitre.
Ce besoin de mise en page ne nécessite pas Angular ni une compilation du front.
Si le carnet évolue vers plusieurs espaces de travail avec un état partagé
complexe (par exemple édition hors ligne, synchronisation et conflits), évaluer
un composant Angular limité au lecteur avant d’envisager une migration du site.

Les coordonnées de passage utilisent le livre, le chapitre, les versets, les
positions de caractères UTF-16 du texte rendu et l’identifiant d’édition ; elles ne
dépendent pas des identifiants auto-incrémentés du corpus.

Appliquer les migrations dans l’ordre avant d’ouvrir les routes du carnet :

```sh
php spark migrate
```

Utiliser un compte de migration après sauvegarde. Le compte SQL du site
peut rester en lecture seule sur le corpus biblique et les cantiques. En plus
de la lecture, le carnet nécessite `INSERT, UPDATE` sur `study_users` et
`study_notes`, et `INSERT, DELETE` sur `study_account_tokens`,
`study_note_passages` et `study_note_citations`. La migration `AddStudyNoteCitations`
indexe aussi les notes existantes (y compris celles restaurables), sans les
modifier. Elle s’applique après l’import des éditions bibliques. Les éditions
et versets sont vérifiés à l’indexation ; la lecture d’un chapitre interroge
l’index de l’utilisateur, sans reparcourir le carnet.
Aucun droit de modification du schéma n'est nécessaire
au fonctionnement du site.

Le carnet offre un index des sujets, l’export JSON versionné
`e-concordance-study-notes` et un export Markdown. Réimporter le même JSON
n’ajoute pas de doublons ; les notes déjà présentes sont ignorées. Chaque requête
de notes vérifie la session authentifiée et filtre les accès par propriétaire.
Les formulaires de modification, création, suppression, connexion et import
utilisent CSRF ; les mots de passe sont hachés et les tentatives de connexion et
d’inscription sont limitées.

La connexion exige la confirmation de l’adresse e-mail. Pour envoyer les liens
de confirmation et de récupération, renseigner dans le [fichier `.env` local](./.env)
les paramètres `email.protocol` (`smtp`), `email.SMTPHost`, `email.SMTPPort`,
`email.SMTPCrypto`, `email.SMTPUser`, `email.SMTPPass`, `email.fromEmail`
et `email.fromName` du [modèle](./.env.example). Utiliser un expéditeur autorisé
par le fournisseur SMTP. `email.recipients` sert au formulaire de contact, pas
aux inscriptions. Si l’envoi échoue, le compte reste en attente : après
configuration, utiliser « Renvoyer le lien de confirmation » sur la page de
connexion, sans recréer de compte. Les liens sont temporaires et à usage unique.
L’import présente les ajouts, doublons,
conflits et références dont l’édition n’est pas disponible, puis demande une
confirmation ; les conflits peuvent être conservés ou remplacés. L’index est
recherchable et paginé. Les suppressions vont dans une corbeille restaurable,
et les références de notes supprimées ne sont plus affichées dans le lecteur.
Les passages peuvent traverser plusieurs chapitres d’un même livre ; la
sélection du début est conservée pendant la navigation jusqu’au chapitre de fin.
Une PWA permet d’enregistrer jusqu’à 200 chapitres bibliques par appareil.
Le cache hors ligne ne contient que des pages de lecture publiques, sans
annotations ni notes privées ; les notes ne sont pas modifiables ou synchronisées
hors ligne. Le numéro de révision prépare une future synchronisation, qui n’est
pas encore fournie.

Déployer uniquement avec HTTPS, une configuration de session sécurisée et un
SMTP fonctionnel ; exécuter `php spark concordance:preflight` pour contrôler
la présence des migrations. L’application CI2 historique n’est pas modifiée et
ne donne pas accès à ces fonctions. Effectuer un export JSON avant toute
opération de maintenance sur les tables `study_users`, `study_account_tokens`,
`study_notes`, `study_note_passages` et `study_note_citations`.

Seules les balises HTML produites par le lecteur OSIS sont rendues ; les textes
et les attributs sont échappés. Les accents et crochets sont conservés. La mise en évidence
et le défilement du verset utilisent du JavaScript natif, sans jQuery.
Les livres, chapitres ou versets invalides renvoient une 404.
Un index vide ou un chapitre déclaré mais sans données renvoie une 503 journalisée,
au lieu d'une page de lecture vide présentée comme un succès. Les erreurs de
connexion restent des erreurs serveur, journalisées par le framework.

### Versions OSIS et import

La version par défaut est **Darby**, édition 2024 (OSIS 2.0). Le sélecteur permet
aussi de lire **Darby révisée**, édition 2026 (OSIS 2.3). Le paramètre GET
`version=darby` ou `version=darby-revisee` choisit le corpus pour la lecture,
l'index et la recherche ; la navigation, les résultats et la pagination gardent
ce choix. Une version inconnue renvoie une 404 ; une version configurée mais
non importée renvoie une 503, sans repli sur l'ancien texte.

Les sources sont proposées par [Bibles et Publications Chrétiennes](https://editeurbpc.com/telechargements).
Darby est dans le domaine public. Darby révisée est sous **CC BY-NC-ND** :
attribution obligatoire, texte inchangé et usage non commercial. L'utilisation
non commerciale a été confirmée pour cette intégration. Les crédits, la licence
et le lien vers la source sont affichés avec chaque version.

Après import du schéma historique et des métadonnées des 66 livres, appliquer
la migration puis importer les fichiers officiels, depuis `modern/` :

```sh
php spark migrate
curl --fail --location --proto '=https' \
  https://cdn.editeurbpc.com/bible/osis/JND/bible_jnd_2_0.xml -o /tmp/bible-darby.xml
curl --fail --location --proto '=https' \
  https://cdn.editeurbpc.com/bible/osis/DBR/bible_dbr_2_3.xml -o /tmp/bible-darby-revisee.xml
php spark bible:import darby /tmp/bible-darby.xml
php spark bible:import darby-revisee /tmp/bible-darby-revisee.xml
```

Exécuter migration et imports avec un compte limité à la base cible disposant
des droits de création et d'écriture nécessaires, puis rétablir le compte
applicatif en lecture seule. Ne pas élargir ses droits permanents.
Les imports créent les tables InnoDB `bible_editions`, `bible_edition_books`,
`bible_edition_chapters` et `bible_edition_verses`. Les anciennes tables ne sont
ni supprimées ni réécrites ; elles ne fournissent plus le texte lu ou recherché.

Chaque source est vérifiée avant remplacement (identité OSIS, chapitres,
milestones et volumes attendus : 66 livres, 1189 chapitres, 31166 versets
numérotés par version). Un import incomplet est refusé ; le remplacement d'une
version est transactionnel et réexécutable sans doublons. Le XML de chaque
chapitre est conservé en base ; l'original complet est archivé, avec son SHA-256,
dans `writable/bibles/`, ignoré par Git. Sauvegarder cette archive et les quatre
tables. Retirer les fichiers temporaires téléchargés après import.

Vérification locale du 30 novembre 2026 : les 2378 chapitres stockés correspondent
aux XML officiels ; le rendu conserve les 6340 notes de Darby et les 9026 notes
de Darby révisée, ainsi que tous leurs paragraphes et lignes poétiques.
Le choix de version, les liens de notes et la pagination ont été testés dans
le navigateur ; les tests ciblés de Bible, recherche et navigation passent.

Pour ajouter une version, déclarer sa source, son identité OSIS, ses crédits,
sa licence et ses volumes attendus dans [BibleEditions.php](app/Config/BibleEditions.php),
puis utiliser la même commande d'import. Elle apparaît dans le sélecteur après
import. Le lecteur accepte actuellement le canon de 66 livres et les chapitres
OSIS à milestones utilisés par BPC (`p`, `lg`, `l`, `m`, `title`, `verse`, `note`,
`reference`, et `hi` italique/petites capitales/exposant). Un autre balisage est
refusé explicitement : étendre le lecteur avec des tests avant son import.

### Tests MariaDB

L'export fourni contient uniquement la structure, sans `INSERT` de données.
Ne pas en déduire que les textes réels ont été validés.
Importer cette structure dans une base **jetable** nommée
`econcordance_read_tests`, en adaptant le `DEFINER` des vues.
Appliquer aussi les migrations des versions bibliques et du carnet à cette base
jetable. Le test d'ouverture d'une note utilise deux comptes fictifs ayant le
même identifiant de note pour vérifier que leurs passages restent séparés.
Les tests effacent et repeuplent les tables bibliques historiques et les quatre
tables de versions avec des textes OSIS fictifs ;
un garde-fou refuse tout autre nom de base et tout préfixe.
Ne jamais utiliser une base contenant des données à conserver.

Configurer le groupe `database.tests.*` par variables d'environnement (ou dans
le `.env` local ignoré), puis lancer depuis ce dossier :

```sh
env 'database.tests.DBDriver=MySQLi' \
    'database.tests.hostname=localhost' \
    'database.tests.database=econcordance_read_tests' \
    'database.tests.username=UTILISATEUR_LOCAL' \
    'database.tests.DBPrefix=' \
    vendor/bin/phpunit --no-coverage \
    tests/feature/HomeTest.php tests/feature/BibleReadingTest.php \
    tests/feature/SongReadingTest.php tests/feature/SongIndexesTest.php \
    tests/feature/SearchTest.php tests/feature/NewsTest.php \
    tests/feature/ContactTest.php tests/unit/HealthTest.php
```

Tests ciblés pour les versions et OSIS, avec le même groupe de tests :

```sh
vendor/bin/phpunit --no-coverage tests/feature/BibleReadingTest.php \
  tests/feature/SearchTest.php tests/unit/OsisChapterTest.php tests/unit/NavigationTest.php
```

Fournir le mot de passe éventuel via la configuration locale, pas dans une
commande partagée ou versionnée. Le groupe de tests est choisi automatiquement
par le framework en environnement `testing` ; les paramètres `default` ne sont
pas utilisés.

## Recueils, éditions et import des cantiques

`/songs` liste les éditions importées, avec leurs identifiants propres. Le menu
des index est construit depuis la base : ajouter un recueil ne nécessite pas
de modifier les routes ni les vues. `collection_identifier` regroupe ses éditions.
Les anciens liens vers un recueil supprimé retournent une 404 ; ses numéros ne
sont jamais réaffectés silencieusement à un autre recueil.

Catalogues Cantiquest identifiés le 30 novembre 2026 :

| Édition | Source | Références |
| --- | --- | ---: |
| Hymnes et Cantiques, date non indiquée | <https://www.cantiquest.org/HeC.htm> | 271 |
| Hymnes et Cantiques, 2022 | <https://www.cantiquest.org/HeC_Ed2022.htm> | 304 |
| Venez à moi, EBLC, date non indiquée | <https://www.cantiquest.org/VAM.htm> | 263 |

Il s'agit de **838 titres et références externes**, pas de paroles ni de
partitions recopiées. Les catalogues ne fournissent pas d'attributions fiables :
les auteurs/compositeurs restent non renseignés. Leurs liens PDF/MIDI/MP3 sont
conservés sans télécharger ces fichiers. La mélodie bis du n° 200 HEC reste une
ressource du même numéro. Le catalogue VAM va de 1 à 281, avec 18 absences :
18, 44, 80, 157, 171, 191, 193, 197, 203, 211, 214, 236, 245, 252, 253, 254, 271, 272.
Cela ne garantit ni un recueil complet ni toutes les éditions historiques.

Remplacement local vérifié le 30 novembre 2026 : les 370 anciens cantiques et
3426 strophes ont été sauvegardés avant remplacement par ces trois catalogues
(838 références, 3056 liens externes, zéro strophe). Les sommes de contrôle
des tables bibliques, langues et actualités sont restées identiques. Les 838
fiches HTTP et recherches par titre, les lectures intégrales, index et exports
ont été vérifiés. La pagination et le choix d'édition ont également été
contrôlés dans le navigateur, sans téléchargement des ressources protégées.
Aucune modification n'a été déployée sur l'hébergement distant.

Les autorisations de republication des paroles et partitions n'étant pas
établies, l'import initial est **uniquement référentiel**, avec zéro strophe.
La recherche porte sur les titres et métadonnées disponibles, jamais sur des
paroles protégées cachées. Les fichiers sources ne doivent pas être considérés
comme libres du seul fait de leur disponibilité sur Internet.

Depuis `modern/`, avec un compte d'administration limité à la base cible :

```sh
php spark migrate --all
php spark songs:catalogue
# Remplacer SHA256 par le nom du manifeste indiqué par la commande :
php spark songs:import writable/song-imports/catalogue-SHA256.json
# Seulement après validation et autorisation de remplacer tous les cantiques :
php spark songs:import writable/song-imports/catalogue-SHA256.json --replace-all
```

Sans `--replace-all`, seule la validation est effectuée. Les chemins relatifs
de ces commandes partent de `modern/`. Les catalogues attendus et leurs comptes
sont déclarés dans `app/Config/SongCatalogues.php` ; un changement de structure
ou de nombre fait échouer la collecte plutôt que de tronquer l'import.

La migration ajoute les métadonnées d'édition et les droits, crée
`song_resources`, et convertit les tables de cantiques en InnoDB. Faire une
sauvegarde préalable à cette migration, car les changements de schéma MySQL ne
sont pas transactionnels. Le remplacement valide le manifeste entier, sauvegarde
et relit toutes les lignes des huit tables de cantiques dans un JSON privé
`writable/song-backups/songs-*.json` (mode 0600), puis effectue suppression et
réinsertion dans une transaction. Une erreur annule la transaction et conserve
la sauvegarde. Les tables bibliques, langues et actualités ne sont pas modifiées.
Les manifestes et sauvegardes sont ignorés par Git ; conserver une copie privée
hors du serveur. Aucun de ces dossiers ne doit être exposé par le serveur HTTP.
La commande refuse une sauvegarde dans `public/`.

Restauration d'une sauvegarde produite par l'importeur, dans la même base et avec
le même schéma migré :

```sh
php spark songs:restore writable/song-backups/songs-DATE-ALEA.json --replace-all
```

Elle sauvegarde d'abord l'état courant, vérifie tables et colonnes, puis restaure
transactionnellement. Elle ne modifie pas les textes bibliques et ne restaure pas
les fichiers PDF, qui doivent être sauvegardés séparément.

### Ajouter un recueil ou des paroles autorisées

Un manifeste JSON indépendant n'a pas besoin d'être enregistré dans
`SongCatalogues.php`. Il contient `format: 1` et une liste `editions` :

```json
{
  "format": 1,
  "editions": [{
    "identifier": "nouveau-recueil-2026",
    "collection_identifier": "nouveau-recueil",
    "name": "Nouveau recueil — 2026",
    "edition_label": "Édition 2026",
    "source_url": "https://example.org/catalogue",
    "expected_count": 1,
    "songs": [{
      "number": 1,
      "title": "Titre du cantique",
      "source_url": "https://example.org/catalogue",
      "lyrics_status": "reference",
      "verses": [],
      "resources": [{
        "label": "Partition sur le site source",
        "url": "https://example.org/partition.pdf",
        "kind": "score"
      }]
    }]
  }]
}
```

**Le manifeste remplace la totalité des recueils**, pas uniquement celui ajouté :
inclure toutes les éditions à conserver. Les identifiants et noms d'édition,
numéros dans chaque édition et numéros de strophe doivent être uniques.
Limites actuelles du schéma historique : 255 éditions, 20 000 cantiques par import,
numéros de cantiques 1–65535 et strophes 0–255.

Pour des paroles dont la réutilisation est autorisée, utiliser `lyrics_status`
`public-domain` ou `licensed`, fournir `lyrics_licence`, `lyrics_credit`,
`rights_evidence_url` et une liste `verses` de `{ "number": 1, "text": "..." }`.
La strophe 1 est obligatoire ; 0 désigne le refrain. Ces déclarations doivent
correspondre à des droits réellement vérifiés par l'opérateur. `reference` impose
une liste vide. Les paroles autorisées et leurs métadonnées sont recherchées.

Champs optionnels : `authors` (au plus deux auteurs, avec `last_name`,
`first_name`, `birth_year`, `death_year`), `melody` (`name`, `alternative_name`,
`author`, `remarks`), `meter` (par exemple `8.8.8.8`), `remarks`,
`catalogue_note` au niveau de l'édition, et `resources` de type `score`, `audio`
ou `source`. Les URL doivent être HTTPS, sans identifiants. Les personnes
inconnues restent absentes, sans reprendre les attributions d'une autre édition.

Une partition locale exige séparément `score` avec `filename`, `licence`,
`credit`, `evidence_url`, et le PDF déjà présent dans `public/pdf/`. Une permission
sur les paroles ne vaut pas permission sur l'arrangement musical ou la partition.

Tests ciblés : `SongImportTest` (remplacement, sauvegarde/restauration,
annulation sur erreur, droits, recherche et absence de fuite), et
`SongCatalogueReaderTest` (comptes, doublons et URL). Ils utilisent uniquement
la base jetable décrite ci-dessous.

## Lecture des cantiques

Routes conservées : `/songs/read/{recueil}/{numéro?}/{strophe?}` et
`/songs/readall/{recueil}/{numéro?}/{strophe?}`, avec l'alias historique `readAll`.
Le cantique individuel par défaut reste le numéro 1 ; la lecture intégrale sans
numéro affiche le recueil sans ciblage. La strophe zéro désigne le refrain,
placé après la première strophe et avant la deuxième.

La navigation utilise les numéros réellement présents, sans supposer un total
de 271 ni des numéros contigus. La lecture intégrale possède des ancres uniques
par cantique et strophe, et des liens de navigation natifs. Les métadonnées des
deux auteurs des paroles, de la musique, des mètres, des mélodies et des remarques
sont affichées en texte échappé et reliées aux index correspondants.
Le titre utilise la première ligne de la première strophe, ou le titre du
catalogue pour une référence sans paroles. Les deux modes filtrent les textes
français comme l'application initiale.

Les fichiers PDF ne sont pas dans le dépôt disponible. Après vérification des
droits de republication propres aux partitions, copier les fichiers autorisés dans
`public/pdf/`, en conservant les noms présents dans `songs.pdf_file`. Un lien
« Partition (PDF) » apparaît automatiquement sur la page individuelle seulement
si le fichier est lisible et reste dans ce dossier après résolution des liens
symboliques. Sinon, la partition est signalée comme restant à transférer, sans
proposer de lien cassé. Les noms simples ASCII terminant par `.pdf` (casse
indifférente) sont acceptés, sans sous-dossier ni `..`, comme pour les redirections
historiques. Les références invalides sont journalisées. Le contrôle
`concordance:preflight` utilise la même vérification.
Cette vérification ne valide pas le contenu PDF ; transférer uniquement des
partitions de confiance, vérifier leur ouverture et leur accès HTTP sur alwaysdata.
Leur transfert et la validation des liens sont un préalable à la bascule publique.
Un recueil connu mais vide, ou des textes français manquants pour un cantique
déclaré lisible, provoquent une 503 journalisée. Les références sans paroles
affichent un avertissement et les liens externes ; une ancienne cible de strophe
est redirigée vers leur fiche. Les cibles inexistantes provoquent une 404.

`SongReadingTest` utilise le même schéma MariaDB réel et la même base jetable
que les tests bibliques. Ses fixtures effacent les tables `song_verses`, `songs`,
`hymn_books`, `languages`, `persons`, `song_meters` et `song_melodies`.
Ne pas lancer ces tests sur des données à conserver.
Les tests PDF créent et retirent uniquement leurs fichiers fictifs temporaires ;
ils vérifient le lien en HTTPS et sous-dossier, le transfert puis la suppression,
les références absentes ou invalides et les liens symboliques hors du dossier.

```sh
# Avec le groupe database.tests configuré sur la base jetable :
vendor/bin/phpunit --no-coverage tests/feature/SongReadingTest.php \
    tests/feature/LegacyTest.php tests/unit/PartitionsTest.php
```

## Index des cantiques et export

Les routes historiques `songs/index`, `songs/index_authors_lyrics`,
`songs/index_authors_melodies`, `songs/index_melodies`, `songs/index_meters`
et `songs/index_csv` sont disponibles avec leur identifiant de recueil.
Les valeurs par défaut restent la lettre `a` et quatre chiffres pour les mètres.
Les liens ciblant un auteur, une mélodie ou un mètre conservent leurs ancres,
la mise en évidence et une URL canonique sans le ciblage.
Une sélection valide sans résultat affiche un état vide explicite ; un identifiant
ou une cible inexistante retourne une 404.

Le tri et le filtrage alphabétique restent insensibles aux accents et à la casse
via MariaDB, avec conversion de comparaison vers `utf8mb4` sans modifier les
tables. Les débuts de strophes entre guillemets doubles sont inclus, les refrains
et les langues autres que le français sont exclus. La première ligne est
conservée même sans retour à la ligne. Les liens portent vers la bonne strophe.
Toutes les lettres sont accessibles, et les choix de mètres reflètent les données.
Les références sans paroles utilisent uniquement leur titre dans l'index et
le CSV ; leur numéro de strophe de compatibilité est 1 et le lien redirige
vers la fiche sans paroles. Des attributions absentes donnent un index vide.

Les index de métadonnées regroupent les deux auteurs des paroles et les différentes
mélodies d'un même auteur, sans dupliquer les numéros de cantiques. Ils utilisent
des requêtes groupées plutôt qu'une requête par ligne. Les liens vers les index
sont disponibles depuis les pages de lecture.

Le CSV conserve trois colonnes sans en-tête : texte suivi de `...`, numéro de
cantique, numéro de strophe ; séparateur `;`, guillemets doublés et encodage UTF-8.
Il est généré lettre par lettre dans l'ordre historique. Les cellules textuelles
commençant par un opérateur de formule de tableur sont préfixées d'une apostrophe.
Les textes restent fictifs dans `SongIndexesTest` : la comparaison sur les données
réelles et le rendu visuel restent à valider avant la bascule.

## Recherche biblique et des cantiques

Routes : `/bible/search` et `/songs/search/{recueil}`.
Paramètres GET conservés : `query`, `mode` (`and`, `literal`, `verb` et, pour la Bible, `semantic`),
`cs=on`, `as=on` et `page`. L'accueil et les pages de lecture/index y donnent accès.
Une recherche vide affiche le formulaire et l'aide sans interroger les textes.
Les résultats bibliques recherchent le texte des versets importés de la version
choisie, sans les appels ni le contenu des notes. Les en-têtes non numérotés
sont indexés séparément sous le numéro zéro et liés au chapitre.
Les cantiques recherchent les strophes autorisées en français (refrains inclus)
et, pour les imports nouveaux, une entrée distincte de métadonnées par cantique
(titre, auteurs, mélodie, mètre). Les résultats de métadonnées sont signalés
« référence uniquement » et liés à la fiche, sans fausse strophe.
Le corpus est isolé par édition. Les références protégées n'indexent aucune parole.

Les recherches bibliques lexicales affichent un histogramme horizontal par livre,
dans l'ordre biblique, avec les nombres lisibles sans JavaScript. Le comptage
porte sur tous les résultats de l'édition choisie, pas uniquement la page courante,
et respecte le mode et les sensibilités sélectionnés. Il compte les résultats
(en-têtes inclus), pas les occurrences d'un mot. Les livres sans résultat sont
omis ; aucun histogramme n'est affiché pour une recherche vide, sans correspondance
dans toute la Bible,
par sens ou dans les cantiques. Le regroupement SQL remplace le comptage global :
pas de balayage supplémentaire des textes pour produire le graphique.

Le sélecteur **Livre biblique** limite les résultats à un livre et conserve
l'édition et les options lors de la pagination ou du passage à la recherche
par sens. Les noms de livres dans l'histogramme sont cliquables et repartent
à la première page. La répartition reste celle de toute la Bible, même avec
un filtre actif : on peut ainsi choisir un autre livre. Le total des résultats
et la pagination concernent uniquement le livre sélectionné. Le lien
« Rechercher dans toute la Bible » retire le filtre.
Les filtres inconnus ou composites sont rejetés avec une 422 explicite.
Pour la recherche par sens, le service applique le filtre au classement complet
avant le seuil et les lots, pas aux seuls résultats déjà affichés. Le classement
de la dernière requête est réutilisé lorsqu'on change de livre. Redémarrer le
service Python après déploiement de cette évolution ; les index existants
n'ont pas besoin d'être reconstruits.

Une référence saisie dans le champ ouvre directement la lecture :
`Jean 3:16`, `Jn 3.16`, `Genèse 1,2`, `1 Jn 2:3`, ou `Ps 23` pour un chapitre.
Les noms, identifiants, abréviations importées, codes OSIS et abréviations
françaises usuelles sont reconnus sans sensibilité à la casse ni aux accents.
Le passage doit exister dans l'édition choisie, sinon une erreur 422 est affichée.
Une référence explicite prime sur le filtre de livre ; l'édition reste conservée.
Les plages de versets et les références multiples ne sont pas interprétées.

Chaque résultat biblique numéroté propose **Voir le contexte**, dans les deux
modes de recherche. À l'ouverture seulement, une requête charge au plus
deux versets avant et deux après dans le même chapitre et la même édition.
Le verset trouvé est distingué dans cet extrait. Le contenu est conservé
jusqu'au changement de page, y compris pour les résultats ajoutés par sens ;
aucune prélecture ni requête par résultat à l'affichage initial.
En cas d'échec, un message et un bouton de nouvelle tentative apparaissent.
Sans JavaScript, le lien « Lire le chapitre » reste disponible.
La route `bible/context/<livre>/<chapitre>/<verset>` ne retourne que cet
extrait échappé et rejette les passages absents avec une 404.

- Par mots : mots entiers, ordre indifférent, ponctuation courante ignorée.
  Les guillemets droits regroupent une expression contiguë :
  `amour "vie éternelle"` exige le mot `amour` et l'expression `vie éternelle`
  dans le même verset. Les espaces internes et la ponctuation cités sont conservés,
  les sensibilités choisies restent applicables. Une expression vide ou des
  guillemets non fermés provoquent une erreur explicite.
- Chaîne de caractères : portion contiguë de texte.
  Les guillemets y restent des caractères littéraux.
- Verbe : un infinitif accentué, puis ses flexions via `verbs_flections_v`.
  Les homographes restent indiscernables ; les flexions conservent leurs accents
  même si l'option d'accentuation insensible est sélectionnée.

L'interface regroupe ces trois modes sous **Recherche textuelle**, et nomme
leurs résultats **correspondances textuelles** (éléments trouvés surlignés).
La **Recherche par sens** affiche des **suggestions par sens**, pas des
correspondances textuelles garanties. Les en-têtes de résultats sont identifiés
par ces libellés, une explication et des couleurs distinctes (bleu / violet),
sans dépendre de la couleur seule.

Le formulaire biblique affiche d'abord le champ et le bouton de recherche.
L'édition, le livre, le mode et les sensibilités sont regroupés sous
**Options avancées**, repliées avec les réglages par défaut. Elles s'ouvrent
si un réglage non standard est actif ou si une erreur doit être corrigée.
Ce fonctionnement utilise `<details>` et reste disponible sans JavaScript.
La page initiale propose des exemples cliquables en recherche par mots ou
référence, sans lancer automatiquement de recherche par sens.
Sans correspondance textuelle, l'interface propose de vérifier/réduire les mots,
de relâcher explicitement les sensibilités actives, de retirer le filtre
de livre ou d'utiliser le bouton de recherche par sens. Les liens préservent
l'édition et les réglages qui ne sont pas explicitement modifiés.
En mode verbe, les accents restent nécessaires.

L'option **Pertinence textuelle** change uniquement l'ordre des correspondances :
les termes réunis dans l'ordre saisi passent d'abord, puis les versets les plus
courts ; les égalités suivent l'ordre biblique. Ce classement simple ne repose
ni sur une IA ni sur une probabilité. L'ordre biblique reste le défaut.
Le réglage est conservé dans les filtres et la pagination ; il ne modifie pas
le classement des suggestions par sens.

Le bouton **Copier le verset** copie le texte, sa référence et le nom/révision de
l'édition, sans les contrôles ni l'extrait de contexte. Il est disponible pour
les versets numérotés dans les deux modes, y compris les lots ajoutés par sens.
Si le navigateur refuse le presse-papiers, un champ sélectionné permet une copie
manuelle avec un message explicite. Sans JavaScript, les boutons sont masqués
et le texte reste sélectionnable normalement.

#### Index inversé textuel local

Après chaque import ou mise à jour biblique :

```sh
php spark bible:word-index darby
php spark bible:word-index darby-revisee
```

Les index générés dans `writable/lexical/<édition>/` sont ignorés par Git.
Les inclure dans le déploiement, sans les exposer sur le Web, ou les construire
sur l'hébergement. Compter environ **5,2 Mo par édition** (hors allocation du
système de fichiers), répartis en 256 fragments JSON lus à la demande.
La construction utilise environ 60 Mo de mémoire sur le corpus complet ;
ce coût n'est pas payé à chaque recherche. Aucune dépendance ni service ajouté.

L'index fournit des références candidates pour le mode mots, expressions citées
comprises. Les regex SQL existantes vérifient toujours les correspondances finales :
casse, accents, limites de mots et ponctuation gardent leurs critères.
Les références livre/chapitre/verset ne dépendent pas des identifiants SQL d'import.
Un index absent, de source différente ou en cours de reconstruction laisse
fonctionner la recherche SQL habituelle. Les fragments incohérents ou corrompus
déclenchent un avertissement journalisé et ce même repli. Une génération est
publiée avec son manifeste en dernier et les constructions concurrentes sont
verrouillées. Une intersection dépassant 2 000 candidats utilise aussi le SQL
habituel pour éviter de gros paramètres SQL ; ce n'est pas une limite de résultats.
Les modes chaîne, verbe et par sens ne sont pas accélérés par cet index.

#### Cache de comptage et mesures

Seuls les comptages par livre des recherches bibliques textuelles sont mis en
cache : ni les pages HTML, ni les versets, ni les erreurs. La pagination et les
changements de filtre de livre peuvent réutiliser cette répartition globale.
Le cache CodeIgniter configuré (fichiers par défaut) garde **une seule recherche
par édition pendant cinq minutes**. Une nouvelle recherche remplace la précédente :
le stockage ne croît pas avec le nombre de demandes. Deux recherches différentes
alternées peuvent donc provoquer un nouveau comptage ; ce n'est pas un cache
général de toutes les requêtes.

L'empreinte comprend la source importée, l'édition, le mode et les critères SQL
effectifs (sensibilités et flexions comprises). Un changement de source invalide
immédiatement l'entrée. Le texte saisi n'est pas conservé en clair dans le cache,
seulement une empreinte et les comptages. Les environnements sont isolés et les
tests utilisent un cache simulé en mémoire. Si l'écriture du cache échoue,
un avertissement est journalisé ; la recherche utilise le comptage SQL calculé.
Les cantiques et le service par sens ne sont pas modifiés par ce cache.

Pour mesurer sur l'hébergement cible, sans modifier les données SQL :

```sh
php spark bible:search-benchmark darby "abraham"
php spark bible:search-benchmark darby "amour prochain"
php spark bible:search-benchmark darby "vie éternelle" literal
```

La commande mesure trois parcours : SQL original, index facultatif sans cache,
puis index facultatif avec comptage préchargé, avec trois mesures chacun.
Elle vérifie l'égalité de la première page, du total et de l'histogramme, et
affiche le temps moyen du moteur PHP/SQL et le nombre de requêtes SQL.
Elle utilise/remplace l'entrée de cache de l'édition.
Ce n'est pas une mesure du temps HTTP complet, ni un démarrage à froid de MariaDB.
Mesures locales indicatives sur les 31 166 versets Darby :

| Recherche | SQL original | Index sans cache | Index + comptage en cache | SQL par recherche |
|---|---:|---:|---:|---:|
| `abraham` | 722 ms | 152 ms | 73 ms | 2 → 2 → 1 |
| `amour prochain` | 905 ms | 123 ms | 54 ms | 2 → 2 → 1 |

Ces gains sont indicatifs et dépendent de la charge de la machine et de la
sélectivité des mots. La dernière colonne réduit le comptage uniquement pour
une entrée réutilisée. Les regex restent présentes pour vérifier les candidats.

#### Autocomplétion biblique

Le champ de recherche biblique suggère au plus huit mots de l'édition choisie,
dès deux lettres du mot en cours. Les mots les plus fréquents sont proposés
en premier ; la casse et les accents suivent les options du formulaire.
Le choix remplace uniquement le mot au curseur, sans lancer la recherche.
Utiliser les flèches puis Entrée, ou cliquer ; Échap ferme les suggestions.
Les cantiques ne sont pas concernés et la recherche reste utilisable sans JavaScript.

Après chaque import ou mise à jour biblique, générer les vocabulaires :

```sh
php spark bible:vocabulary darby
php spark bible:vocabulary darby-revisee
```

Cette commande lit les versets numérotés une seule fois et publie atomiquement
un fichier JSON par édition dans `public/bible-vocabulary/` (généré, ignoré par Git).
Inclure ces fichiers dans le déploiement, avec accès HTTP en lecture.
Le navigateur charge le vocabulaire à la première saisie utile, le conserve
pour la page et filtre localement : aucun SQL ni appel IA par frappe.
L'empreinte de la source versionne l'URL et permet de refuser un vocabulaire
périmé. Un échec est signalé sans empêcher la recherche manuelle.

Après une recherche par mots sans résultat, **Vouliez-vous dire… ?** peut proposer
jusqu'à trois corrections d'un seul mot, sans lancer de recherche automatiquement.
Les mots connus ne sont pas corrigés ; la distance d'édition autorise une faute
pour 3–5 lettres, deux au-delà, transpositions comprises. Au plus trois mots
inconnus sont examinés et les mots de plus de 24 lettres sont ignorés.
Les liens préservent expressions citées, édition, livre, sensibilités et tri.
Les suggestions sont calculées dans le navigateur, par petits lots, à partir
du même vocabulaire que l'autocomplétion : un seul chargement partagé par
édition/source sur la page, aucun SQL ni appel IA supplémentaire.
Une indisponibilité du vocabulaire est signalée ; la saisie manuelle reste possible.

Les options de casse et d'accents sont indépendantes en mode mots. La combinaison
casse sensible / accents insensibles du mode chaîne reste rejetée explicitement,
comme dans l'ancienne application. Les comparaisons utilisent MariaDB avec du
texte UTF-8, sans conversion destructive vers latin1. La recherche est actuellement
validée sur MariaDB 10.11 ; la compatibilité REGEXP avec MySQL 8 n'est pas affirmée.

Les limites sont explicites : 500 caractères UTF-8, 32 termes en mode mots,
page entre 1 et 1000000 et existante dans les résultats. Les paramètres composites,
les options inconnues, les verbes inconnus et les requêtes invalides retournent
une 422 avec message dans le formulaire et journalisation sans texte utilisateur.
Les pannes de base restent des erreurs serveur, pas des résultats vides.
La pagination reste de 25 versets bibliques ou 10 strophes, avec les mêmes critères
de tri et des liens conservant toutes les options. Un nombre entier positif
correspondant à un cantique du recueil redirige vers sa lecture.

Corrections intentionnelles des défauts historiques, couvertes par les tests :
les termes ne sont plus exécutés comme des expressions régulières, `%` et `_`
ne sont plus des jokers en mode chaîne, les majuscules sont correctement traitées
en recherche insensible à la casse, et les mots séparés par des retours à la ligne
peuvent correspondre. Le surlignage échappe le texte avant de produire les marques
HTML et respecte les termes, accents et limites de mots. Le comptage utilise
`COUNT(*)` au lieu de `SQL_CALC_FOUND_ROWS`/`FOUND_ROWS`.

`SearchTest` couvre les options de sensibilité, les trois modes, les flexions,
les frontières de mots, le surlignage, la pagination, les références directes,
les filtres et les rejets. `BibleReferenceTest` vérifie les formats de références ;
`BibleReadingTest` couvre aussi les limites, l'édition et l'échappement du contexte.
`semantic/test_engine.py` vérifie le filtrage avant le seuil et la pagination,
sans réencoder une requête lorsqu'on change de livre. `SearchTest` compare
aussi une recherche ordinaire à la requête SQL historique. Les fixtures effacent
les tables des fixtures de lecture ainsi que `verbs_flections` et `verbs_infinitive`,
uniquement dans la base jetable imposée. La comparaison SQL historique utilise
des fixtures identiques ; les nouveaux corpus ne sont pas supposés identiques
à l'ancien texte. Mesurer aussi les performances sur l'hébergement cible.

### Recherche biblique par sens

Le mode « Par sens » est distinct des modes classiques et ne concerne que la
Bible. Il classe les versets de l'édition choisie, même sans mots communs,
et ne génère pas de réponse. Ce sont des suggestions, pas une garantie de
pertinence ; vérifier leur contexte. Les notes et en-têtes sont exclus, et les
options de casse et d'accents ne s'appliquent pas. La recherche classique ne
dépend pas du service local. Les formulations courantes telles que « trouve-moi
les versets qui parlent de ... » sont réduites à leur sujet avant encodage ;
les autres questions sont transmises telles quelles au modèle.

La recherche par défaut reste textuelle (« Par mots »). Après les résultats
bibliques d'un mode classique, y compris si aucun verset n'est trouvé, le bouton
« Étendre la recherche par sens » relance la même demande en mode sémantique
en conservant l'édition et en repartant du premier lot. Aucun appel au modèle
n'est effectué avant ce choix (ou la sélection explicite du mode « Par sens »).

Les scores sont des similarités cosinus, normalisées après quantification
(pas des probabilités). Par défaut, seules les suggestions dont le score est
au moins `max(0.82, meilleur_score - 0.015)` sont affichées, dans la limite de
dix versets pour garder une sélection initiale courte. Le bouton
« Afficher quelques versets supplémentaires », en fin de liste, ajoute cinq
versets à chaque clic, de proximité décroissante, jusqu'à épuisement du corpus.
Il n'y a plus de plafond de 100 ni de total annoncé comme pertinent.
Le paramètre `page` identifie le lot suivant ; sans JavaScript, le lien ouvre
ce lot dans une nouvelle page. Avec JavaScript, les versets sont ajoutés à la
liste existante et les erreurs de chargement sont signalées sans perdre la liste.
L'ancienne option `more=on` n'élargit plus les résultats.
Ce seuil initial a été mesuré sur cinq recherches bibliques françaises
(Christ glorifié, séparation d'Abraham et Lot, amour de Dieu, prière, pardon)
et deux hors sujet. Il réduit la longue traîne et masque la recherche
d'imprimante, mais une recette peut encore rapprocher des prescriptions
alimentaires bibliques : il ne garantit pas la pertinence ni le rejet des
sujets hors Bible. Aucun nouvel index n'est nécessaire ; redémarrer le service
Python lors du déploiement de cette évolution du protocole (lots progressifs).
Le service ne renvoie que le lot demandé et garde uniquement le dernier
classement en mémoire pour éviter de réencoder la même question à chaque clic.

Le modèle quantifié [multilingual-e5-small](https://huggingface.co/intfloat/multilingual-e5-small)
(MIT, export ONNX de Xenova) utilise CPU et représentation à 384 dimensions. Le
service Python ne reçoit que les questions et l'identifiant de l'édition depuis
PHP sur `127.0.0.1` ; aucune question ni texte biblique n'est transmis à une API.
Comme pour la recherche classique, la question est un paramètre GET et peut
figurer dans l'historique du navigateur et les journaux du serveur web.
L'index stocke des vecteurs int8 et des références, pas les textes. Les exports
temporaires contiennent les textes : les garder hors du répertoire public,
restreindre leurs permissions et les supprimer après indexation. Respecter les
conditions de licence de chaque édition et du modèle.

Installation depuis `modern/` (Python 3 avec `venv`, accès Internet uniquement
pour installer les dépendances et télécharger le modèle) :

```sh
python3 -m venv semantic/.venv
semantic/.venv/bin/pip install -r semantic/requirements.txt
mkdir -p writable/semantic/model
curl --fail --location --proto '=https' \
  https://huggingface.co/Xenova/multilingual-e5-small/resolve/761b726dd34fb83930e26aab4e9ac3899aa1fa78/onnx/model_quantized.onnx \
  -o writable/semantic/model/model_quantized.onnx
curl --fail --location --proto '=https' \
  https://huggingface.co/Xenova/multilingual-e5-small/resolve/761b726dd34fb83930e26aab4e9ac3899aa1fa78/tokenizer.json \
  -o writable/semantic/model/tokenizer.json
sha256sum -c <<'EOF'
f80102d3f2a1229f387d3c81909990d8945513e347b0eab049f7de3c6f98c193  writable/semantic/model/model_quantized.onnx
0b44a9d7b51c3c62626640cda0e2c2f70fdacdc25bbbd68038369d14ebdf4c39  writable/semantic/model/tokenizer.json
EOF
```

Pour chaque édition importée, hors des heures de forte charge :

```sh
php spark bible:semantic-export darby
semantic/.venv/bin/python semantic/engine.py --model-dir writable/semantic/model \
  --index-dir writable/semantic build writable/semantic/darby.json
rm writable/semantic/darby.json
```

Répéter avec `darby-revisee` si cette édition est utilisée. Le calcul est
volontairement limité à un fil et à des lots de huit versets ; il peut prendre
longtemps. Sur la machine de développement, chaque édition a demandé environ
16 minutes de CPU et 1 h 37 en priorité basse ; le temps réel dépend de la
charge. Les versets de longueur similaire sont regroupés pour réduire le calcul
inutile dû au remplissage des lots. L'index est publié atomiquement ; le service vérifie le
SHA-256 de la source importée et l'identité des deux fichiers du modèle. Après
un nouvel import ou changement de modèle, reconstruire l'index de chaque édition
concernée. Un index absent ou périmé produit une erreur explicite, pas de faux
résultats.

Exécuter le service de manière persistante avec le superviseur de l'hébergement,
en tant qu'utilisateur non privilégié ayant accès en lecture aux modèles et aux
index :

```sh
semantic/.venv/bin/python semantic/engine.py --model-dir writable/semantic/model \
  --index-dir writable/semantic serve --port 8765
```

Ne pas exposer ce port sur Internet : le service écoute uniquement sur l'interface
locale, sans authentification. Sur une machine partagée, les autres utilisateurs
locaux peuvent s'y connecter ; isoler le service si nécessaire. PHP utilise
`http://127.0.0.1:8765/search` par défaut ; `semantic.url` dans `.env` permet
de choisir un autre port local. Prévoir un redémarrage automatique et contrôler
les journaux du service sans y inscrire les questions. Le service traite une
requête à la fois pour limiter la consommation ; appliquer également une limite
de débit aux recherches publiques au niveau du serveur HTTP. Le modèle quantifié occupe
environ 130 Mo sur disque avec son tokenizer, et un index de 31 166 versets
environ 12 Mo. Sur la machine de développement, le service a utilisé environ
500 Mo de mémoire résidente et l'indexation environ 600 Mo ; ces chiffres
varient selon la machine et ne comprennent ni PHP ni MariaDB. Indexer hors
production ou arrêter temporairement le service limite le pic de mémoire.
Mesurer les ressources réelles sur le serveur avant déploiement.
Un hébergement mutualisé sans processus persistant ou avec une limite mémoire
trop basse peut être incompatible.

Tests ciblés : `semantic/.venv/bin/python -m unittest discover -s semantic`
et `vendor/bin/phpunit --no-coverage tests/feature/SearchTest.php`, avec la base
MariaDB jetable décrite plus haut. Évaluer également les résultats sur des
questions et passages de référence avant déploiement.

## Actualités et contact

`/index/news` conserve le tri décroissant et les dates françaises. Les versions
sont facultatives et les actualités vides ont un état explicite. La recette réelle
a identifié des listes et liens HTML dans quatre actualités. `NewsContent` conserve
les listes, paragraphes, emphases et liens HTTP(S) ou relatifs ; il supprime les
scripts, les attributs événementiels et les URL dangereuses. Les autres textes
sont échappés. `NewsTest` efface uniquement `news` dans la base jetable imposée.

`/index/contact` accepte GET et POST et conserve les noms historiques des champs :
`firstname` (nom), `lastname` (prénom), `email`, `email2`, `message`, `nickname`.
Le champ `nickname`, invisible pour les visiteurs, reste un piège antispam.
Les coordonnées refusent les retours à la ligne ; les e-mails doivent être valides
et identiques. Limites : 100 caractères pour les noms, 254 pour l'adresse,
10000 pour le message. Une validation refusée renvoie une 422 avec erreurs.
Le formulaire et ses soumissions sont protégés par le filtre CSRF du framework ;
un jeton absent ou invalide renvoie une 403, sans redirection silencieuse.

Configurer les paramètres `email.*` du modèle `.env.example` dans le `.env`
non versionné : serveur, port, chiffrement, compte SMTP renouvelé, expéditeur
du domaine et destinataire unique. Aucun secret historique n'est repris.
Le visiteur est placé dans `Reply-To`, jamais dans l'expéditeur SMTP.
Les messages sont envoyés en texte brut. Configuration incomplète ou envoi refusé :
réponse 503, erreur visible et journalisation sans contenu ni coordonnées du visiteur.
La confirmation de succès apparaît seulement après un retour positif du transport ;
cela confirme la soumission SMTP, pas la réception finale dans la boîte destinataire.

`ContactTest` teste les envois par doublure de la bibliothèque Email, sans SMTP réel,
avec les scénarios de succès, échec, configuration absente, validation, antispam,
échappement et CSRF. Tester ensuite un envoi manuel avec le SMTP de préproduction,
ainsi que SPF/DKIM/DMARC et la réception, avant d'ouvrir le formulaire au public.
Une protection antispam et des limites de débit supplémentaires pourront être
ajoutées selon l'exposition réelle ; le piège et CSRF ne remplacent pas un
contrôle d'accès sur la préproduction.

## Base existante : inventaire initial

L'export fourni provient de MariaDB 10.11.18. Il contient les vues utilisées
par l'application :

- `bible_books_v`, `bible_verses_v` ;
- `songs_v`, `song_verses_v` ;
- `lyrics_authors_v`, `melodies_authors_v` ;
- `song_melodies_v`, `song_meters_v` ;
- `verbs_flections_v`.

Les principales tables consultées directement sont `hymn_books`, `songs` et
`news`. Le dump contient aussi les tables sous-jacentes aux vues.
Ne pas versionner cet export et ne pas l'importer dans la base de production.

Avant la migration des modèles :

1. Créer une base de préproduction dédiée, avec un utilisateur limité à cette base.
2. Importer une copie vérifiée de l'export. Les vues portent un `DEFINER` propre
   à l'ancien compte : adapter leur propriétaire au compte cible, en vérifiant
   les droits et le choix de `SQL SECURITY`. Ne pas modifier l'export original.
3. Vérifier que les neuf objets ci-dessus sont bien des vues après l'import :
   le dump contient aussi leurs tables temporaires de remplacement.
4. Comparer les nombres de lignes et les textes entre la source et la copie.
5. Renseigner uniquement la copie dans les paramètres `database.default.*`
   du fichier `.env`.

Conserver les jeux de caractères et collations des données importées dans cette
première étape. Une conversion éventuelle vers `utf8mb4` doit être validée
séparément, notamment pour les accents, la casse et les tris.

## Préproduction sur alwaysdata Small

La cible retenue est un site PHP, sans Node.js ni processus applicatif permanent.
Les paramètres du compte et de l'offre doivent être vérifiés dans le panneau
alwaysdata ; aucun déploiement distant n'a encore été effectué.

1. Choisir PHP 8.3 ou plus récent, compatible avec le framework verrouillé,
   et vérifier les extensions nécessaires.
2. Installer les dépendances depuis le verrou :
   `composer install --no-dev --prefer-dist --optimize-autoloader`.
   À défaut de Composer sur l'hébergement, construire le paquet localement
   avec une version PHP compatible et transférer également `vendor/`.
3. Configurer la racine documentaire du site vers **`modern/public/`**, jamais
   vers la racine du dépôt ou `modern/`.
4. Créer `.env` hors de `public/` avec `CI_ENVIRONMENT = production`,
   l'URL HTTPS de préproduction et les paramètres de la base dédiée.
5. Donner au processus PHP les droits d'écriture sur `writable/`, sans droits
   universels `777`. Vérifier les règles de réécriture Apache de `public/.htaccess`.
6. Protéger le site de préproduction par un contrôle d'accès côté hébergeur.
   L'accueil porte aussi `noindex, nofollow`, ce qui n'est pas un contrôle d'accès.
7. Tester l'accueil et les réponses 404 ; vérifier que `.env`, `app/`, `vendor/`
   et l'export SQL ne sont pas accessibles par HTTP.

Ne pas copier les secrets de l'ancienne application. Renouveler le secret SMTP
historique avant la migration du contact.

## Prochain lot

Valider toutes les fonctionnalités sur une copie contenant les textes réels,
les actualités, les flexions et les partitions ; configurer et vérifier SMTP.
Préserver les URL historiques.
Le moteur migré utilise `REGEXP`, des comparaisons UTF-8 et les flexions verbales :
ne pas le remplacer par `FULLTEXT` sans tests d'équivalence.
La bascule publique attendra la validation de toutes ces fonctionnalités.

## Recette locale sur les données réelles

Le 31 octobre 2026, l'export complet fourni a été importé dans une instance
MariaDB privée sans écoute réseau. L'export original n'a pas été modifié ni
versionné. Les propriétaires des vues ont été adaptés dans le flux d'import.
La base de recette est séparée de la base des fixtures destructives.

Volumes historiques avant remplacement : 66 livres, 31229 lignes bibliques (en-têtes inclus),
370 cantiques, 3426 strophes dans les vues, 359466 lignes de flexions et
5 actualités. Les textes bibliques et de cantiques ne contiennent pas de balises HTML.

La suite en lecture seule `acceptance/RealDataTest.php` vérifie tous les chapitres
déclarés et les pages initiales de livres de chaque version importée, toutes les lectures individuelles,
les recueils complets, les principales pages d'index et exports, et des recherches
de référence comparées au corpus sélectionné, y compris les flexions de `jaillir`.
Elle impose le nom `econcordance_acceptance` et un préfixe vide.

Pour la reproduire, importer une copie complète dans une base privée portant ce
nom, appliquer les migrations et importer les deux versions OSIS et le manifeste
de cantiques dans cette copie,
configurer le groupe `database.tests.*` vers cette copie, puis lancer :

```sh
env 'database.tests.database=econcordance_acceptance' \
    'database.tests.DBDriver=MySQLi' 'database.tests.DBPrefix=' \
    vendor/bin/phpunit --no-coverage acceptance/RealDataTest.php
```

Renseigner aussi l'hôte et l'utilisateur locaux du groupe de tests. Ne pas lancer
les tests de fixtures sur cette copie : ils exigent une autre base.
Le serveur temporaire utilisé pour la recette est arrêté et sa base supprimée
après validation ; aucune connexion à alwaysdata n'a été effectuée.

Mesures ponctuelles locales (comptage et première page compris) :
`sentinelle nuit` par mots : 2 résultats, environ 271 ms ;
`continuel` en chaîne : 112 résultats, environ 244 ms ;
`jaillir` en verbes : 14 résultats, environ 261 ms.
Le mode verbe était à environ 2463 ms avant de regrouper les flexions dans une
seule expression régulière ; les résultats restent vérifiés par comparaison.
Ce ne sont ni des mesures sous charge ni une garantie sur le mutualisé.

Restent à valider : toutes les combinaisons de recherche sur le corpus réel,
les performances sur alwaysdata, la recette visuelle, les redirections sur l'hébergement,
les partitions PDF et la réception SMTP. Le domaine de production ne doit pas
encore être basculé.

## Redirections historiques

Les chemins de l'ancien `.htaccess` sont pris en charge par des routes explicites :
`bible/index.php`, `contact.php`, `hymnes-et-cantiques[/index.php]`,
`cantiques-enfants[/index.php]` et leurs `partitions_pdf/{fichier.pdf}`.
Les anciens chemins `old_urls_redirect/{bible,hetc,cpe}.php` sont également repris.
Les paramètres historiques `page`, `lettre`, `no`, `chiffres` et `partition`
produisent une redirection 301 vers l'URL moderne, construite avec `app.baseURL`.
Aucun préfixe `/e-concordance/`, hôte ou protocole HTTP n'est codé en dur.
Si le déploiement est dans un sous-dossier, celui-ci doit figurer dans `app.baseURL`.

Les lettres majuscules deviennent minuscules ; les numéros sont validés selon
les limites du schéma. Les paramètres composites et chemins de partition invalides
retournent une 404 au lieu de construire une destination arbitraire.
Les noms PDF historiques acceptés sont simples, sans sous-dossier ni `..`.
Les redirections PDF sont prêtes, mais leurs destinations restent indisponibles
jusqu'au transfert des partitions. La page de lecture continue à signaler ce manque.
`LegacyTest` valide les destinations et statuts sans base ni envoi de courriel.

## Contrôle avant déploiement

Depuis le dossier de l'application configurée pour la préproduction :

```sh
php spark concordance:preflight
```

La commande vérifie l'environnement, l'URL HTTPS, les extensions, les répertoires
inscriptibles, la présence de la configuration SMTP, les principales vues et données,
et les fichiers PDF référencés. Elle ne modifie aucune table et n'envoie aucun message.
Elle consulte la base configurée : ne l'exécuter qu'avec la configuration de
préproduction voulue. Une condition manquante produit un code de sortie non nul.
Aucun paramètre secret ni contenu de la base n'est affiché.

Ce contrôle ne garantit pas la réception SMTP, la validité du document PDF,
la conformité de toutes les vues ni l'accessibilité HTTP. Il ne constitue pas une
autorisation de basculer le domaine. Vérifier manuellement sur alwaysdata :

1. Créer un site PHP de préproduction et une base séparés, avec accès restreint.
2. Choisir une version PHP compatible ; installer depuis `composer.lock` sans
   dépendances de développement.
3. Pointer le site vers `modern/public/` ; aucun export SQL ne doit être dans ce dossier.
4. Fournir les paramètres de base et SMTP dans `.env`, avec URL HTTPS correcte.
5. Importer la copie SQL adaptée, transférer les partitions, puis exécuter le contrôle.
6. Tester les redirections 301 et leurs destinations, les fichiers privés inaccessibles,
   la recherche et le contact avec CSRF. Vérifier la réception d'un message réel.
7. Faire la recette visuelle desktop/mobile et mesurer les temps sur le mutualisé.
8. Avant la bascule, sauvegarder le site et la base, préparer le retour arrière.

Les instructions alwaysdata décrivent les actions à effectuer dans le compte :
aucun site, base ni configuration distante n'a été créé automatiquement.

Le contrôle local sur la copie réelle a confirmé la présence des principales vues
et données et détecté **367 partitions référencées mais absentes**, ainsi que la
configuration SMTP manquante. Il a retourné un code de sortie 1, comme attendu.
