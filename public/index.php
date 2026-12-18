<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\ReglesGestion;

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$basePath = rtrim(dirname($scriptName), '/.');

function afficherApresAction(PDO $pdo, ?string $message, string $type, array $saisie, string $dateJour): void
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $basePath = rtrim(dirname($scriptName), '/.');
    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour,
        'basePath' => $basePath,
    ]);
}

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
$accueil = function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
};
Flight::route('GET /', $accueil);

$reserver = function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();
    $saisie = [
        'client' => is_scalar($donnees['client'] ?? '') ? (string) ($donnees['client'] ?? '') : '',
        'menu' => is_scalar($donnees['menu'] ?? '') ? (string) ($donnees['menu'] ?? '') : '',
        'couverts' => is_scalar($donnees['couverts'] ?? '') ? (string) ($donnees['couverts'] ?? '') : '',
        'date_debut' => is_scalar($donnees['date_debut'] ?? '') ? (string) ($donnees['date_debut'] ?? '') : '',
        'date_fin' => is_scalar($donnees['date_fin'] ?? '') ? (string) ($donnees['date_fin'] ?? '') : '',
    ];
    $dateJour = is_scalar($donnees['date_jour'] ?? '') ? (string) ($donnees['date_jour'] ?? '') : '';
    $client = trim($saisie['client']);
    $menu = $saisie['menu'];
    $couvertsTexte = $saisie['couverts'];
    $debutTexte = $saisie['date_debut'];
    $finTexte = $saisie['date_fin'];

    // R1 : nom, nombre entier de couverts et menu existant.
    if ($client === '' || mb_strlen($client, 'UTF-8') > 40) {
        afficherApresAction($pdo, 'R1 : le nom du client doit contenir de 1 à 40 caractères.', 'erreur', $saisie, $dateJour);
        return;
    }
    if (!preg_match('/\A[0-9]+\z/', $couvertsTexte) || (int) $couvertsTexte < 1 || (int) $couvertsTexte > 50) {
        afficherApresAction($pdo, 'R1 : les couverts doivent être un nombre entier de 1 à 50.', 'erreur', $saisie, $dateJour);
        return;
    }
    $couverts = (int) $couvertsTexte;
    $stmtMenu = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $stmtMenu->execute([':code' => $menu]);
    $prixParCouvert = $stmtMenu->fetchColumn();
    if ($prixParCouvert === false) {
        afficherApresAction($pdo, 'R1 : le menu choisi n’existe pas.', 'erreur', $saisie, $dateJour);
        return;
    }

    // R2 : dates exactes et période de cinq jours maximum.
    if (!ReglesGestion::dateValide($debutTexte) || !ReglesGestion::dateValide($finTexte) || $finTexte < $debutTexte) {
        afficherApresAction($pdo, 'R2 : vérifiez le format des dates, leur existence et leur ordre.', 'erreur', $saisie, $dateJour);
        return;
    }
    $dateDebut = DateTimeImmutable::createFromFormat('!Y-m-d', $debutTexte);
    $dateFin = DateTimeImmutable::createFromFormat('!Y-m-d', $finTexte);
    $nombreJours = (int) $dateDebut->diff($dateFin)->days + 1;
    if ($nombreJours > 5) {
        afficherApresAction($pdo, 'R2 : une réservation ne peut pas dépasser 5 jours.', 'erreur', $saisie, $dateJour);
        return;
    }

    // R3 : date de référence fournie par le formulaire.
    if (!ReglesGestion::dateValide($dateJour) || ReglesGestion::ecartJours($dateJour, $debutTexte) < 2) {
        afficherApresAction($pdo, 'R3 : le premier jour doit être au moins deux jours après une date du jour valide.', 'erreur', $saisie, $dateJour);
        return;
    }
    $ecart = ReglesGestion::ecartJours($dateJour, $debutTexte);

    $pdo->beginTransaction();
    try {
        // R4 : la capacité est vérifiée jour par jour; les réservations annulées sont exclues.
        $stmtDisponibilite = $pdo->prepare(
            "SELECT COALESCE(SUM(couverts), 0) FROM reservations
             WHERE statut = 'confirmee' AND date_debut <= :jour AND date_fin >= :jour"
        );
        for ($jour = $dateDebut; $jour <= $dateFin; $jour = $jour->modify('+1 day')) {
            $date = $jour->format('Y-m-d');
            $stmtDisponibilite->execute([':jour' => $date]);
            if ((int) $stmtDisponibilite->fetchColumn() + $couverts > 120) {
                $pdo->rollBack();
                afficherApresAction($pdo, 'R4 : la capacité de 120 couverts est dépassée le ' . $date . '.', 'erreur', $saisie, $dateJour);
                return;
            }
        }

        // B1 : même client sans distinction de casse; un client annulé ne bloque pas.
        $stmtClients = $pdo->query("SELECT client, date_debut, date_fin FROM reservations WHERE statut = 'confirmee'");
        foreach ($stmtClients->fetchAll() as $reservation) {
            if (mb_strtolower(trim($reservation['client']), 'UTF-8') === mb_strtolower($client, 'UTF-8')
                && ReglesGestion::periodesSeChevauchent($debutTexte, $finTexte, $reservation['date_debut'], $reservation['date_fin'])) {
                $pdo->rollBack();
                afficherApresAction($pdo, 'B1 : ce client a déjà une réservation confirmée sur une période qui chevauche celle-ci.', 'erreur', $saisie, $dateJour);
                return;
            }
        }

        $montant = ReglesGestion::calculerMontant($couverts, $nombreJours, (int) $prixParCouvert, $ecart);
        $insert = $pdo->prepare(
            "INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
             VALUES (:client, :menu, :couverts, :debut, :fin, :montant, 'confirmee', :date_jour)"
        );
        $insert->execute([
            ':client' => $client,
            ':menu' => $menu,
            ':couverts' => $couverts,
            ':debut' => $debutTexte,
            ':fin' => $finTexte,
            ':montant' => $montant,
            ':date_jour' => $dateJour,
        ]);
        $pdo->commit();
        afficherApresAction($pdo, 'Réservation confirmée. Montant à payer : ' . number_format($montant, 0, ',', ' ') . ' Ar.', 'succes', [], $dateJour);
    } catch (Throwable $erreur) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erreur;
    }
};
Flight::route('POST /reserver', $reserver);

$annuler = function (string $id) {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();
    $dateJour = is_scalar($donnees['date_jour'] ?? '') ? (string) ($donnees['date_jour'] ?? '') : '';
    if (!preg_match('/\A[1-9][0-9]*\z/', $id)) {
        afficherApresAction($pdo, 'R8 : numéro de réservation inconnu.', 'erreur', [], $dateJour);
        return;
    }
    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $reservation = $stmt->fetch();
    if ($reservation === false) {
        afficherApresAction($pdo, 'R8 : numéro de réservation inconnu.', 'erreur', [], $dateJour);
        return;
    }
    if ($reservation['statut'] !== 'confirmee') {
        afficherApresAction($pdo, 'R8 : cette réservation est déjà annulée.', 'erreur', [], $dateJour);
        return;
    }
    if (!ReglesGestion::dateValide($dateJour)) {
        afficherApresAction($pdo, 'R8 : la date du jour doit être une date valide au format AAAA-MM-JJ.', 'erreur', [], $dateJour);
        return;
    }
    $ecart = ReglesGestion::ecartJours($dateJour, $reservation['date_debut']);
    $pourcentage = ReglesGestion::pourcentageRemboursement($ecart);
    if ($pourcentage === null) {
        afficherApresAction(
            $pdo,
            'R8 : annulation refusée. La réservation a commencé le ' . $reservation['date_debut']
                . ', avant la date du jour saisie (' . $dateJour . ').',
            'erreur',
            [],
            $dateJour
        );
        return;
    }
    $remboursement = ReglesGestion::calculerRemboursement((int) $reservation['montant'], $ecart);
    $update = $pdo->prepare(
        "UPDATE reservations SET statut = 'annulee', date_annulation = :date_jour, remboursement = :remboursement
         WHERE id = :id AND statut = 'confirmee'"
    );
    $update->execute([':date_jour' => $dateJour, ':remboursement' => $remboursement, ':id' => $id]);
    if ($update->rowCount() !== 1) {
        afficherApresAction($pdo, 'R8 : cette réservation est déjà annulée.', 'erreur', [], $dateJour);
        return;
    }
    afficherApresAction($pdo, 'Réservation annulée. Remboursement : ' . number_format($remboursement, 0, ',', ' ') . ' Ar (' . $pourcentage . ' %).', 'succes', [], $dateJour);
};
Flight::route('POST /annuler/@id', $annuler);

Flight::start();
