<?php

namespace Zeiras\Auth\Testing\Finto;

/**
 * Ciò che cambia fra le parti di una riga del piano (#4572) e di una voce di Scrum (#4617): il padre del percorso, chi può
 * aggiungere e dove stanno. `$di` è `righe` o `voci`, come nel percorso. Le parti di una voce le scrive solo chi gestisce.
 */
trait ProjectParti
{
    /**
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array{array<string, mixed>, array<string, mixed>} il progetto e il padre: del tipo di progetto sbagliato è 404
     */
    private function padreDellaParte(array $chi, string $progetto, string $id, string $di): array
    {
        $suo = $di === 'voci' ? $this->progettoScrum($chi['workspace'], $progetto) : $this->progettoColPiano($chi['workspace'], $progetto);

        return [$suo, $di === 'voci' ? self::voceDelProgetto($suo, $id) : self::rigaDelProgetto($suo, $id)];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function soloChiAggiungeLaParte(array $progetto, array $chi, string $di): void
    {
        $di === 'voci' ? $this->soloChiGestisceIlProgetto($progetto, $chi) : $this->soloChiCollaboraAlProgetto($progetto, $chi);
    }

    private static function colonnaDelPadre(string $di): string
    {
        return $di === 'voci' ? 'voce_id' : 'riga_id';
    }

    private static function unPadre(string $di): string
    {
        return $di === 'voci' ? 'voce' : 'riga';
    }
}
