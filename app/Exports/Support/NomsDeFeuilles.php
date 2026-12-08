<?php

namespace App\Exports\Support;

/** Noms d'onglets admis par Excel : 31 caractères au plus, signes interdits ôtés, uniques sans casse. */
final class NomsDeFeuilles
{
    private array $pris = [];

    public function nom(string $base, string $suffixe = ''): string
    {
        $base = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], ' ', $base)) ?: 'Feuille';
        for ($i = 1, $fin = $suffixe; ; $i++, $fin = $suffixe.' ('.$i.')') {
            $nom = mb_substr($base, 0, 31 - mb_strlen($fin)).$fin;
            if (! isset($this->pris[mb_strtolower($nom)])) {
                $this->pris[mb_strtolower($nom)] = true;

                return $nom;
            }
        }
    }
}
