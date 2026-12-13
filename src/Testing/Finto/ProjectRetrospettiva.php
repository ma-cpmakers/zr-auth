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

        return [200, ['data' => self::formaDellaRetrospettiva($suo, $uno, $aperta, $chi['persona'])], []];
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

        return [201, ['data' => self::formaDellaRetrospettiva($suo, $uno, ['schede' => []], $chi['persona'])], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}/retrospettiva"]];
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
            $scheda = ['id' => $id, 'lista' => $campi['lista'], 'testo' => $campi['testo'], 'votanti' => [], 'voce_id' => null];
            $suo['retrospettive'][$uno['id']]['schede'][$id] = $scheda;
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => self::formaDellaScheda($scheda, $chi['persona'])], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}/retrospettiva/schede/{$id}"]];
        });

        // Chi ripete la creazione rilegge la scheda com'è adesso, se gestisce ancora il progetto, e 404 se non c'è più.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $schede = $suo['retrospettive'][strtolower($sprint)]['schede'] ?? [];

        return [$stato, ['data' => self::formaDellaScheda($schede[$dati['data']['id']] ?? throw new Problema('non_trovato'), $chi['persona'])], $intestazioni];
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

        return [200, ['data' => self::formaDellaScheda($sua, $chi['persona'])], []];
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
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function votaSchedaDiRetrospettiva(Request $richiesta, array $corpo, string $progetto, string $sprint, string $scheda): array
    {
        [$chi, $suo] = $this->chiVotaNellaRetrospettiva($richiesta, $progetto);
        $this->testi->validaCorpo($corpo, []);
        [$uno, $aperta] = self::retrospettivaDaScrivere($suo, $sprint);
        $sua = self::schedaDellaRetrospettiva($aperta, $scheda);

        if (in_array($chi['persona'], $sua['votanti'], true)) {
            throw new Problema('voto_gia_dato');
        }

        $sua['votanti'][] = $chi['persona'];
        $suo['retrospettive'][$uno['id']]['schede'][$sua['id']] = $sua;
        $this->salvaProgetto($suo, $chi);

        return [201, ['data' => self::formaDellaScheda($sua, $chi['persona'])], []];
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function togliVotoDiRetrospettiva(Request $richiesta, string $progetto, string $sprint, string $scheda): array
    {
        [$chi, $suo] = $this->chiVotaNellaRetrospettiva($richiesta, $progetto);
        [$uno, $aperta] = self::retrospettivaDaScrivere($suo, $sprint);
        $sua = self::schedaDellaRetrospettiva($aperta, $scheda);

        if (! in_array($chi['persona'], $sua['votanti'], true)) {
            throw new Problema('non_trovato');
        }

        $sua['votanti'] = array_values(array_diff($sua['votanti'], [$chi['persona']]));
        $suo['retrospettive'][$uno['id']]['schede'][$sua['id']] = $sua;
        $this->salvaProgetto($suo, $chi);

        return [200, ['data' => self::formaDellaScheda($sua, $chi['persona'])], []];
    }

    /** @return array{array{persona: string, accesso: string, workspace: string}, array<string, mixed>} chi vota e il progetto */
    private function chiVotaNellaRetrospettiva(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        self::pretendiLaResponsabilitaDiScrum($suo, $chi, ['product_owner', 'scrum_master', 'developer']);

        return [$chi, $suo];
    }

    /**
     * Una attività per ogni scheda di `azioni` che non ne ha ancora una, tutte o nessuna.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaAzioniDiRetrospettiva(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoScrum($chi['workspace'], $progetto);

        return $this->conIdempotenza($richiesta, 'project.progetti.sprint.retrospettiva.azioni.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto, $sprint) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, ['destinazione' => ['bail', 'required', 'string', Rule::in(['backlog', 'sprint_pianificato'])]]);
            [$uno, $aperta] = self::retrospettivaDaScrivere($suo, $sprint);
            $arrivo = null;

            if ($campi['destinazione'] === 'sprint_pianificato') {
                $arrivo = array_values(array_filter($suo['sprint'], fn (array $s) => $s['stato'] === 'pianificato'))[0]
                    ?? throw $this->erroreCrm('destinazione', 'regole.sprint_pianificato_mancante', 'non_trovato', ['attribute' => 'destinazione']);
            }

            $schede = array_values(array_filter($aperta['schede'], fn (array $s) => $s['lista'] === 'azioni' && $s['voce_id'] === null));

            if ($schede === []) {
                return [201, ['data' => ['voci' => []]], []];
            }

            $tutte = self::vociVive($suo);
            self::postoPerAltreVoci(count($tutte), count($schede));
            $lista = $arrivo === null ? self::backlogDelProgetto($suo)
                : self::vociInOrdine(array_values(array_filter($tutte, fn (array $v) => $v['sprint_id'] === $arrivo['id'] && $v['padre_id'] === null)));

            if ($arrivo !== null && count($lista) + count($schede) > self::VOCI_PER_SPRINT_DI_SCRUM) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::VOCI_PER_SPRINT_DI_SCRUM], limite: 'voci_per_sprint_di_scrum');
            }

            $numero = self::numeroDellaVoceNuova($suo);
            $voci = [];

            foreach ($schede as $i => $scheda) {
                $titolo = NomeScritto::pulisci($scheda['testo'], 300) ?? '…';
                $voci[] = array_replace(self::voceNuova('attivita'), [
                    'numero' => $numero + $i, 'titolo' => $titolo, 'descrizione' => $titolo === $scheda['testo'] ? null : $scheda['testo'],
                    'retrospettiva_sprint_id' => $uno['id'],
                ]);
            }

            [$suo, $voci] = self::messeNelBacklog($suo, array_column($lista, 'id'), $arrivo === null ? 0 : count($lista), $voci);
            $nate = [];

            foreach ($schede as $i => $scheda) {
                $voce = $arrivo === null ? $voci[$i] : self::portataNelloSprint($voci[$i], $arrivo);
                $suo['voci'][$voce['id']] = $voce;
                $suo['retrospettive'][$uno['id']]['schede'][$scheda['id']]['voce_id'] = $voce['id'];
                $nate[] = ['id' => $voce['id'], 'numero' => $voce['numero'], 'scheda_id' => $scheda['id']];
            }

            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['voci' => $nate]], []];
        });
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
     * @param  array<string, mixed>  $scheda
     * @return array<string, mixed>
     */
    private static function formaDellaScheda(array $scheda, string $chi): array
    {
        return [
            'id' => $scheda['id'], 'lista' => $scheda['lista'], 'gruppo_id' => null, 'testo' => $scheda['testo'],
            'voti' => count($scheda['votanti']), 'votata_da_me' => in_array($chi, $scheda['votanti'], true), 'voce_id' => $scheda['voce_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $sprint
     * @param  array{schede: array<string, array<string, mixed>>}  $retrospettiva
     * @return array<string, mixed>
     */
    private static function formaDellaRetrospettiva(array $progetto, array $sprint, array $retrospettiva, string $chi): array
    {
        // Le voci non finite nate dalle retrospettive degli Sprint venuti prima, in ordine di numero.
        $prima = array_keys(array_filter($progetto['sprint'], fn (array $s) => $s['numero'] < $sprint['numero']));
        $aperte = array_values(array_filter(self::vociVive($progetto), fn (array $v) => in_array($v['retrospettiva_sprint_id'] ?? null, $prima, true) && $v['stato'] !== 'fatto'));
        usort($aperte, fn (array $a, array $b) => $a['numero'] <=> $b['numero']);

        return [
            'sprint_id' => $sprint['id'], 'gruppi' => [],
            'schede' => array_values(array_map(fn (array $scheda) => self::formaDellaScheda($scheda, $chi), $retrospettiva['schede'])),
            'azioni_aperte' => array_column($aperte, 'id'),
            'azioni_aperte_dettaglio' => array_map(fn (array $v) => [
                'voce_id' => $v['id'], 'titolo' => $v['titolo'],
                'sprint_id' => $v['retrospettiva_sprint_id'], 'sprint_nome' => $progetto['sprint'][$v['retrospettiva_sprint_id']]['nome'],
            ], $aperte),
        ];
    }
}
