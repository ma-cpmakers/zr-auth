<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;

/**
 * Un filtro delle liste dello staff che accetta più valori nella query (#486 del backoffice): `stato=attivo,sospeso`, separati da virgola, in OR. È la copia di `App\Staff\Multipli`: qui sta l'unico
 * punto che li legge e li controlla, così un 422 è lo stesso su ogni lista. Vale anche nei corpi di ricerca e di esportazione (staff.utenti.ricerca.crea e la sua esportazione, staff.workspace.ricerca.crea, staff.registro.ricerca.crea e staff.registro.esportazioni.crea), con le stesse regole e gli stessi 422, su `#/campo`.
 */
final class Multipli
{
    /**
     * Le voci di un valore: tolti gli spazi ai bordi e le voci vuote, nell'ordine in cui sono scritte.
     *
     * @return list<string>
     */
    public static function elenco(?string $valore): array
    {
        if ($valore === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $valore)), fn (string $voce) => $voce !== ''));
    }

    /** Il valore ripulito (voci senza spazi né vuote, in ordine) o null se non ne resta nessuna: ciò che dei filtri del corpo entra nella ricerca (Multipli::testo del backoffice). */
    public static function testo(mixed $valore): ?string
    {
        $voci = self::elenco(is_string($valore) ? $valore : null);

        return $voci === [] ? null : implode(',', $voci);
    }

    /** Le voci in minuscolo, ordinate e senza ripetizioni: ciò che entra nell'impronta del cursore, così lo stesso insieme in un altro ordine è la stessa lista. */
    public static function insieme(?string $valore): string
    {
        $voci = array_values(array_unique(array_map('mb_strtolower', self::elenco($valore))));
        sort($voci);

        return implode(',', $voci);
    }

    /**
     * La regola di un filtro a più valori (Multipli::regola del backoffice). Ogni voce deve passare `$controllo` (che dà il codice della regola e la chiave del testo se non vale, altrimenti null) e nessuna
     * si ripete. Con `$ammessi` ogni voce è uno di quei valori.
     *
     * @param  list<string>|null  $ammessi
     * @param  (Closure(string): ?array{0: string, 1: string})|null  $controllo
     * @return list<mixed>
     */
    public static function regola(Testi $testi, ?array $ammessi = null, ?Closure $controllo = null): array
    {
        return ['bail', 'sometimes', 'nullable', 'string', function (string $attributo, mixed $valore, Closure $rifiuta) use ($testi, $ammessi, $controllo) {
            $voci = self::elenco((string) $valore);
            $nome = $testi->nome($attributo);

            if ($ammessi !== null && array_diff($voci, $ammessi) !== []) {
                $testi->dichiara($attributo, Regola::VALORE_NON_AMMESSO);
                $rifiuta('validation.in')->translate(['attribute' => $nome]);

                return;
            }

            foreach ($voci as $voce) {
                if ($controllo !== null && ($errore = $controllo($voce)) !== null) {
                    $testi->dichiara($attributo, $errore[0]);
                    $rifiuta($errore[1])->translate(['attribute' => $nome, 'max' => 120]);

                    return;
                }
            }

            if (count($voci) !== count(array_unique($voci))) {
                $testi->dichiara($attributo, Regola::DUPLICATO);
                $rifiuta('validation.distinct')->translate(['attribute' => $nome]);
            }
        }];
    }
}
