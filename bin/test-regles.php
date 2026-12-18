<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/ReglesGestion.php';

use App\ReglesGestion;

$tests = [
    'date valide' => ReglesGestion::dateValide('2026-04-10'),
    'date inexistante refusee' => !ReglesGestion::dateValide('2026-02-30'),
    'format de date incorrect refuse' => !ReglesGestion::dateValide('10/04/2026'),
    'ecart en jours' => ReglesGestion::ecartJours('2026-03-02', '2026-03-10') === 8,
    'prix classique' => ReglesGestion::calculerMontant(20, 1, 3000, 39) === 60000,
    'majoration express' => ReglesGestion::calculerMontant(10, 1, 3000, 4) === 33000,
    'pas de majoration a cinq jours' => ReglesGestion::calculerMontant(10, 1, 3000, 5) === 30000,
    'remise a cent repas' => ReglesGestion::calculerMontant(25, 4, 3000, 71) === 270000,
    'calcul complet majoration remise arrondi' => ReglesGestion::calculerMontant(21, 5, 4500, 2) === 467800,
    'remboursement 100 pourcent a sept jours' => ReglesGestion::calculerRemboursement(648000, 7) === 648000,
    'remboursement 50 pourcent a trois jours' => ReglesGestion::calculerRemboursement(54000, 3) === 27000,
    'remboursement nul a deux jours' => ReglesGestion::calculerRemboursement(120000, 2) === 0,
    'annulation apres debut refusee' => ReglesGestion::calculerRemboursement(120000, -1) === null,
    'chevauchement inclusif' => ReglesGestion::periodesSeChevauchent('2026-03-08', '2026-03-09', '2026-03-09', '2026-03-12'),
    'periodes separees' => !ReglesGestion::periodesSeChevauchent('2026-03-08', '2026-03-09', '2026-03-10', '2026-03-12'),
];

$echecs = [];
foreach ($tests as $nom => $reussi) {
    echo ($reussi ? 'OK   ' : 'ECHEC ') . $nom . PHP_EOL;
    if (!$reussi) {
        $echecs[] = $nom;
    }
}

echo count($tests) . ' tests : ' . (count($echecs) === 0 ? 'tous réussis' : count($echecs) . ' échec(s)') . PHP_EOL;
exit($echecs === [] ? 0 : 1);
