<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * La Sprint Retrospective del backoffice finto (#4616, zr-project R-36): project.progetti.sprint.retrospettiva.*. Sta nel
 * progetto, in `retrospettive`, per id di Sprint, con le schede in ordine di nascita. Scriverla non cambia `aggiornata_il` del
 * progetto.
 */
trait ProjectRetrospettiva
{
    private const SCHEDE_DELLA_RETROSPETTIVA = 200;

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function mostraRetrospettivaDiScrum(Request $richiesta, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $uno = self::sprintDelProgettoDiScrum($suo, $sprint);
        $aperta = self::retrospettivaAperta($suo, $uno['id']);

        return [200, ['data' => self::formaDellaRetrospettiva($uno['id'], $aperta)], []];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRetrospettivaDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $this->testi->validaCorpo($corpo, []);
        $uno = self::sprintDelProgettoDiScrum($suo, $sprint);
        self::pretendiRetrospettivaAmmessa($uno);

        if (isset($suo['retrospettive'][$uno['id']])) {
            throw new Problema('retrospettiva_esistente');
        }

        $suo['retrospettive'][$uno['id']] = ['schede' => []];
        $this->salvaProgetto($suo, $chi);

        return [201, ['data' => self::formaDellaRetrospettiva($uno['id'], ['schede' => []])], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}/retrospettiva"]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaSchedaDiRetrospettiva(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoScrum($chi['workspace'], $progetto);

        [$stato, $dati, $intestazioni] = $this->conIdempotenza($richiesta, 'project.progetti.sprint.retrospettiva.schede.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto, $sprint) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'lista' => ['bail', 'required', 'string', Rule::in(['bene', 'migliorare', 'azioni'])],
                'testo' => ['bail', 'required', 'string', 'max:500'],
            ]);
            [$uno, $aperta] = self::retrospettivaDaScrivere($suo, $sprint);

            if (count($aperta['schede']) >= self::SCHEDE_DELLA_RETROSPETTIVA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::SCHEDE_DELLA_RETROSPETTIVA], limite: 'schede_per_retrospettiva');
            }

            $id = self::id();
            $scheda = ['id' => $id, 'lista' => $campi['lista'], 'gruppo_id' => null, 'testo' => $campi['testo'], 'voti' => 0, 'votata_da_me' => false, 'voce_id' => null];
            $suo['retrospettive'][$uno['id']]['schede'][$id] = $scheda;
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => $scheda], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}/retrospettiva/schede/{$id}"]];
        });

        // Chi ripete la creazione rilegge la scheda com'è adesso, e 404 se non c'è più.
        $schede = $this->progettoScrum($chi['workspace'], $progetto)['retrospettive'][strtolower($sprint)]['schede'] ?? [];

        return [$stato, ['data' => $schede[$dati['data']['id']] ?? throw new Problema('non_trovato')], $intestazioni];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaSchedaDiRetrospettiva(Request $richiesta, array $corpo, string $progetto, string $sprint, string $scheda): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'lista' => ['bail', 'filled', 'string', Rule::in(['bene', 'migliorare', 'azioni'])],
            'testo' => ['bail', 'filled', 'string', 'max:500'],
        ]);
        [$uno, $aperta] = self::retrospettivaDaScrivere($suo, $sprint);
        $sua = [...self::schedaDellaRetrospettiva($aperta, $scheda), ...$campi];
        $suo['retrospettive'][$uno['id']]['schede'][$sua['id']] = $sua;
        $this->salvaProgetto($suo, $chi);

        return [200, ['data' => $sua], []];
    }

    /** @return array{int, null} */
    private function eliminaSchedaDiRetrospettiva(Request $richiesta, string $progetto, string $sprint, string $scheda): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        [$uno, $aperta] = self::retrospettivaDaScrivere($suo, $sprint);
        unset($suo['retrospettive'][$uno['id']]['schede'][self::schedaDellaRetrospettiva($aperta, $scheda)['id']]);
        $this->salvaProgetto($suo, $chi);

        return [204, null];
    }

    /**
     * Lo Sprint e la sua retrospettiva aperta, per scriverla: di uno Sprint annullato dopo l'apertura non si scrive.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{array<string, mixed>, array{schede: array<string, array<string, mixed>>}}
     */
    private static function retrospettivaDaScrivere(array $progetto, string $sprint): array
    {
        $uno = self::sprintDelProgettoDiScrum($progetto, $sprint);
        $aperta = self::retrospettivaAperta($progetto, $uno['id']);
        self::pretendiRetrospettivaAmmessa($uno);

        return [$uno, $aperta];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array{schede: array<string, array<string, mixed>>}
     */
    private static function retrospettivaAperta(array $progetto, string $sprint): array
    {
        return $progetto['retrospettive'][$sprint] ?? throw new Problema('non_trovato');
    }

    /** @param array<string, mixed> $sprint */
    private static function pretendiRetrospettivaAmmessa(array $sprint): void
    {
        if (! in_array($sprint['stato'], ['attivo', 'chiuso'], true)) {
            throw new Problema('retrospettiva_non_ammessa');
        }
    }

    /**
     * @param  array{schede: array<string, array<string, mixed>>}  $retrospettiva
     * @return array<string, mixed>
     */
    private static function schedaDellaRetrospettiva(array $retrospettiva, string $id): array
    {
        return $retrospettiva['schede'][strtolower($id)] ?? throw new Problema('non_trovato');
    }

    /**
     * @param  array{schede: array<string, array<string, mixed>>}  $retrospettiva
     * @return array<string, mixed>
     */
    private static function formaDellaRetrospettiva(string $sprint, array $retrospettiva): array
    {
        return ['sprint_id' => $sprint, 'gruppi' => [], 'schede' => array_values($retrospettiva['schede']), 'azioni_aperte' => []];
    }
}
