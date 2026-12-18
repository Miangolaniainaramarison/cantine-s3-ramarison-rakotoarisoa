<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;

/** Fonctions pures utilisées par les règles métier de la cantine. */
final class ReglesGestion
{
    public static function dateValide(string $texte): bool
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $texte)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
        $erreurs = DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($erreurs === false || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0))
            && $date->format('Y-m-d') === $texte;
    }

    public static function ecartJours(string $depart, string $arrivee): int
    {
        $dateDepart = DateTimeImmutable::createFromFormat('!Y-m-d', $depart);
        $dateArrivee = DateTimeImmutable::createFromFormat('!Y-m-d', $arrivee);

        if ($dateDepart === false || $dateArrivee === false) {
            throw new \InvalidArgumentException('Les dates doivent être valides au format AAAA-MM-JJ.');
        }

        return (int) $dateDepart->diff($dateArrivee)->format('%r%a');
    }

    /** Calcul du prix dans l’ordre R5, R6, R7, en Ariary entiers. */
    public static function calculerMontant(int $couvertsParJour, int $nombreJours, int $prixParCouvert, int $ecartAvantDebut): int
    {
        $nombreRepas = $couvertsParJour * $nombreJours;
        $montant = $nombreRepas * $prixParCouvert;

        if ($ecartAvantDebut >= 2 && $ecartAvantDebut <= 4) {
            $montant += intdiv($montant * 10, 100);
        }
        if ($nombreRepas >= 100) {
            $montant -= intdiv($montant * 10, 100);
        }

        return intdiv($montant + 99, 100) * 100;
    }

    public static function pourcentageRemboursement(int $ecartAvantDebut): ?int
    {
        if ($ecartAvantDebut < 0) {
            return null;
        }

        return $ecartAvantDebut >= 7 ? 100 : ($ecartAvantDebut >= 3 ? 50 : 0);
    }

    public static function calculerRemboursement(int $montant, int $ecartAvantDebut): ?int
    {
        $pourcentage = self::pourcentageRemboursement($ecartAvantDebut);

        return $pourcentage === null ? null : intdiv($montant * $pourcentage, 100);
    }

    public static function periodesSeChevauchent(string $debutA, string $finA, string $debutB, string $finB): bool
    {
        return $debutA <= $finB && $finA >= $debutB;
    }
}
