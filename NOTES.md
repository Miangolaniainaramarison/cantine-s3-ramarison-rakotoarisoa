# NOTES du binôme

## Le binôme

| | Nom et prénom | Numéro d'étudiant | Identifiant GitHub ou GitLab |
|---|---|---|---|
| Étudiant A | RAKOTOARISOA Diarilaza Idealy Miora | ETU4951 | kiwi-didi |
| Étudiant B | RAMARISON Stephanie Miangolaniaina | ETU004656 | miangolaniainaramarison |

Adresse du dépôt public : https://github.com/Miangolaniainaramarison/cantine-s3-ramarison-rakotoarisoa.git

---

## Aide-mémoire

### Flight : lire un formulaire et réafficher la page

```php
Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();   // tableau : nom du champ => valeur
    $client = $donnees['client'] ?? '';              // '' si le champ est absent

    // ... contrôles, enregistrement ...

    Flight::render('accueil', [
        // mêmes clés que dans la route GET / : reservations, menus, message, type, saisie, dateJour
    ]);
});

Flight::route('POST /annuler/@id', function (string $id) {
    // $id vient de l'adresse : /annuler/6 donne '6'
});
```

### PDO : requête préparée

```php
$pdo = Database::connexion();

$stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
$stmt->execute([':code' => $menu]);
$prix = $stmt->fetchColumn();        // false si aucune ligne

$stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
$stmt->execute([':id' => $id]);
$ligne = $stmt->fetch();             // tableau, ou false si aucune ligne
```

- `INSERT` et `UPDATE` : même principe, avec `execute([...])`. `$pdo->lastInsertId()` donne le numéro créé.
- `SUM(colonne)` additionne, `COALESCE(SUM(colonne), 0)` donne 0 quand il n'y a aucune ligne.
- Les dates `AAAA-MM-JJ` se comparent comme du texte : `'2026-03-10' <= '2026-03-12'` est vrai, en PHP comme en SQL.

### Dates en PHP

```php
// Écart en jours entre deux dates (négatif si la seconde est avant la première)
$a = new DateTime('2026-03-02');
$b = new DateTime('2026-03-10');
$ecart = (int) $a->diff($b)->format('%r%a');      // 8

// Vérifier qu'une date existe vraiment
$d = DateTime::createFromFormat('!Y-m-d', $texte);
$valide = $d !== false && $d->format('Y-m-d') === $texte;   // 2026-02-30 : faux

// Passer au jour suivant
$jour = new DateTime('2026-03-10');
$jour->modify('+1 day');                           // 2026-03-11
```

### Argent : entiers seulement

```php
$dixPourCent = intdiv($montant * 10, 100);   // division entière : pas de virgule
```

Pour l'arrondi à la centaine supérieure, les résultats à obtenir sont : 4 950 → 5 000, 5 000 → 5 000, 5 001 → 5 100.
Cherchez une méthode avec `intdiv` ou avec `%` (le reste de la division), puis vérifiez-la sur ces trois valeurs.

---

## Nos décisions

- **T1–T4 — niveau 1 :** les routes et contrôles de réservation sont dans `public/index.php`. R1 vérifie le nom, les couverts entiers et le menu ; R2 vérifie les dates et la durée ; R3 utilise la date du formulaire ; R4 contrôle chaque journée à partir des seules réservations confirmées.
- **T5–T7 — niveau 2 :** `src/ReglesGestion.php` regroupe la validation des dates, les calculs des prix et remboursements et le test de chevauchement. Le montant suit l’ordre base, majoration, remise, arrondi. L’annulation conserve la ligne et met à jour son statut.
- **Bonus B1 :** appliqué après R4, en ignorant la casse et les réservations annulées.
- Les formulaires utilisent des chemins relatifs au dossier public afin que le site fonctionne aussi lorsqu’il est installé dans un sous-dossier. `public/router.php` sert de routeur au serveur PHP intégré et `public/.htaccess` transmet les chemins à Flight sous Apache avec `mod_rewrite` actif.
- Les requêtes modifiant ou cherchant une réservation utilisent PDO préparé. Les sommes R4 filtrent `statut = 'confirmee'`.
- Le script `php bin/test-regles.php` vérifie les règles pures : ses 15 assertions passent sous PHP 8.3. Les fichiers PHP du projet (hors dépendances) passent aussi le contrôle de syntaxe sous PHP 8.3.
- **Vérification HTTP effectuée sous PHP 8.3 :** GET de l’accueil, refus R1/R2/R3/R4/B1, limite exacte R4 à 120 couverts, réservations annulées exclues de R4, réservation valide avec montant affiché, annulation avec remboursement et statut mis à jour en base. La base a ensuite été réinitialisée avec les données de démo.
- **Limite restante :** le XAMPP/Apache local utilise encore PHP 7.3, qui ne satisfait ni le prérequis PHP 8.1 du projet ni le prérequis PHP 7.4 de Flight. Les cas officiels N1/N2 n’ont pas tous été rejoués un à un. Utiliser PHP 8.1+ pour le serveur, puis terminer cette campagne avant la remise.
- Les commits dédiés T1 à T8, les tags `niveau-1`/`niveau-2` et les relectures croisées restent à effectuer ou à consigner par les étudiants. Aucun hash ni contrôle croisé n’est inventé ici.

### Suivi séparé des tâches

| Tâche | État du travail | Vérification / reste à faire |
|---|---|---|
| T1 | Route de réservation et insertion SQL préparée présentes dans `public/index.php`. | Parcours HTTP valide vérifié sous PHP 8.3 ; commit T1 à créer par A. |
| T2 | Validations R1 et R2 implémentées. | Refus R1 et validations de dates testés ; exécuter toute la série N1-01 à N1-14 ; commit T2 par A. |
| T3 | R3 et disponibilité quotidienne R4 implémentées. | Refus de capacité R4 testé en HTTP et somme SQLite vérifiée ; exécuter toute la série N1-15 à N1-24 ; commit T3 par B. |
| T4 | Tests automatisés des fonctions métier ajoutés ; réponses de réflexion remplies ci-dessous. | Relecture croisée et commit T4 restent à consigner par A et B. |
| T5 | Calcul R5–R7 intégré au service métier et au message de confirmation. | Tests métier et montant d’une réservation valide vérifiés ; exécuter toute la série N2-01 à N2-09 ; commit T5 par B. |
| T6 | Route R8, statuts, date d’annulation et remboursement implémentés. | Annulation/remboursement 100 % vérifiés en HTTP ; exécuter toute la série N2-10 à N2-19 ; commit T6 par A. |
| T7 | Tests automatisés des fonctions de prix, dates, remboursement et chevauchement passés. | Relecture croisée et essais manuels complets niveau 2 à consigner ; commit T7 par A et B. |
| T8 | Informations du binôme et URL du dépôt renseignées. | Journaux individuels, hashes de commits, tags poussés et vérification de l’accès public restent à faire réellement. |

Les 15 tests automatisés sont des tests de fonctions métier et les quelques parcours HTTP ci-dessus sont des tests de fumée. Ils ne remplacent pas l’exécution de tous les jeux N1/N2 ni la relecture croisée.

---

## Réponses aux questions de réflexion

### Niveau 1

1. Les contrôles du navigateur aident à guider l’utilisateur, mais ne sont pas une protection : ils peuvent être désactivés ou contournés par une requête directe au serveur. PHP doit valider les valeurs avant toute écriture dans la base.
2. Dans R4, la requête qui calcule les couverts déjà réservés filtre les lignes avec `statut = 'confirmee'`. Sans ce filtre, les réservations annulées continueraient à bloquer des places et Hanta pourrait refuser à tort de nouvelles demandes.
3. L’ordre fixe rend le résultat prévisible et ne présente que la première erreur à corriger. Une saisie avec un nom vide et une date mal formée viole R1 et R2 ; R1 est affichée puisqu’elle est vérifiée en premier.

### Niveau 2

1. Les nombres à virgule sont souvent approximés en binaire ; en PHP, `0.1 + 0.2 == 0.3` donne `false`. Les Ariary entiers évitent ces erreurs de précision et les pourcentages se calculent avec `intdiv`.
2. La ligne annulée conserve notamment le client, la période, le montant initial, la date d’annulation et le remboursement. La supprimer ferait perdre l’historique et pourrait aussi rendre les contrôles de disponibilité et d’audit incohérents.
3. La date en paramètre rend les tests reproductibles indépendamment de l’horloge du serveur. Elle permet de tester explicitement les seuils de 2, 3 ou 7 jours et de rejouer des scénarios passés sans changer l’horloge de la machine.
