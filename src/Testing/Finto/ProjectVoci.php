<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Le voci di Scrum del backoffice finto (#4581, zr-project R-33): project.progetti.voci.*. Stanno nel progetto, in `voci`, per id;
 * una voce eliminata resta con `eliminata`, perché il suo numero non torna e il suo cursore vale ancora. `ordine` è la chiave del
 * Product Backlog, con buchi.
 */
trait ProjectVoci
{
    private const STATI_DELLA_VOCE = ['da_fare', 'in_corso', 'in_revisione', 'fatto'];

    private const VOCI_PER_SPRINT_DI_SCRUM = 1000;

    private const TIPI_DI_VOCE = ['storia', 'bug', 'attivita', 'spike', 'epica'];

    /** I soli tipi che hanno i punti, e quindi possono essere «pronta». */
    private const VOCI_CON_I_PUNTI = ['storia', 'bug'];

    private const PUNTI_DI_UNA_VOCE = [1, 2, 3, 5, 8, 13];

    private const VOCI_PER_PROGETTO = 2000;

    private const CRITERI_PER_VOCE = 50;

    private const VOCI_SCELTE = 100;

    private const PASSO_DEL_BACKLOG = 1024;

    /** @return array{int, array<string, mixed>} */
    private function elencaVoci(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $query = self::query($richiesta);
        $backlog = ($query['backlog'] ?? null) === 'true';
        $filtri = [];

        foreach (['tipo', 'epica_id', 'padre_id', 'assegnatario_id', 'backlog', 'sprint_id', 'pronta', 'senza_stima', 'rilascio_id', 'senza_rilascio'] as $campo) {
            if (is_string($query[$campo] ?? null)) {
                $filtri[$campo] = in_array($campo, ['backlog', 'pronta', 'senza_stima', 'senza_rilascio'], true) ? $query[$campo] === 'true' : $query[$campo];
            }
        }

        $siNo = ['sometimes', 'string', 'in:true,false'];

        return $this->paginaDiVoci($richiesta, $chi, 'project.progetti.voci.elenca', $suo, $query, $backlog, fn () => $filtri, [
            'q' => ['prohibited'],
            'tipo' => ['sometimes', 'string', 'in:'.implode(',', self::TIPI_DI_VOCE)],
            'epica_id' => ['sometimes', 'string', 'max:64'],
            'padre_id' => ['sometimes', 'string', 'max:64'],
            'assegnatario_id' => ['sometimes', 'string', 'max:64'],
            'backlog' => ['sometimes', 'string', 'in:true'],
            'sprint_id' => ['sometimes', 'string', 'max:64', 'prohibits:backlog'],
            'pronta' => $siNo,
            'senza_stima' => $siNo,
            'rilascio_id' => ['sometimes', 'string', 'max:64', 'prohibits:senza_rilascio'],
            'senza_rilascio' => $siNo,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function cercaVoci(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return $this->paginaDiVoci($richiesta, $chi, 'project.progetti.voci.ricerca.crea', $suo, Testi::pulisci($corpo), ($corpo['backlog'] ?? null) === true, fn () => $this->testi->validaCorpo($corpo, [
            'q' => ['bail', 'required', 'string', 'max:300'],
            'tipo' => ['bail', 'filled', 'string', Rule::in(self::TIPI_DI_VOCE)],
            'epica_id' => ['bail', 'filled', 'string', 'max:64'],
            'padre_id' => ['bail', 'filled', 'string', 'max:64'],
            'assegnatario_id' => ['bail', 'filled', 'string', 'max:64'],
            'backlog' => ['bail', 'filled', 'boolean:strict', 'in:1'],
            'pronta' => ['bail', 'filled', 'boolean:strict'],
            'senza_stima' => ['bail', 'filled', 'boolean:strict'],
            'rilascio_id' => ['bail', 'filled', 'string', 'max:64', 'prohibits:senza_rilascio'],
            'senza_rilascio' => ['bail', 'filled', 'boolean:strict'],
        ]), []);
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function mostraVoce(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return $this->rispostaDellaVoce($suo, self::voceDelProgetto($suo, $voce)['id'], $chi);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaVoce(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati] = $this->conIdempotenza($richiesta, 'project.progetti.voci.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'tipo' => ['bail', 'required', 'string', Rule::in(self::TIPI_DI_VOCE)],
                'titolo' => ['bail', 'required', 'string', 'max:300', new NomeScritto],
                'padre_id' => ['bail', 'nullable', 'string', 'max:64'],
                ...self::regoleDellaVoce(),
            ]);
            $tutte = self::vociVive($suo);
            self::postoPerAltreVoci(count($tutte), 1);
            $voce = self::voceNuova($campi['tipo']);

            if (($campi['padre_id'] ?? null) !== null) {
                $voce = $this->sottoLaMadre($tutte, $voce, $campi['padre_id']);
                // Sotto una voce di un rilascio uscito non nascono sottoattività: la madre resta com'è.
                self::pretendiNonRilasciateDiScrum($suo, [$voce]);
            }

            // In una creazione `null` vale come un campo che non c'è.
            $voce = $this->conICampi($suo, $chi, $tutte, $voce, array_filter(array_diff_key($campi, ['tipo' => 1, 'padre_id' => 1]), fn (mixed $valore) => $valore !== null));
            $voce['numero'] = self::numeroDellaVoceNuova($suo);
            $voce['ordine'] = self::PASSO_DEL_BACKLOG + ($tutte === [] ? 0 : max(array_column($tutte, 'ordine')));
            $madre = $voce['padre_id'] === null ? null : $tutte[$voce['padre_id']];
            $sprint = $madre === null || $madre['sprint_id'] === null ? null : ($suo['sprint'][$madre['sprint_id']] ?? null);

            if ($sprint !== null) {
                if (! self::sprintAperto($sprint)) {
                    throw new Problema('sprint_chiuso');
                }

                $voce = self::portataNelloSprint($voce, $sprint);
            }
            $suo['voci'][$voce['id']] = $voce;
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['id' => $voce['id']]], []];
        });

        // Chi ripete la creazione rilegge la voce com'è adesso, e 404 se non c'è più.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $id = self::voceDelProgetto($suo, $dati['data']['id'])['id'];
        [, $corpoDellaVoce, $intestazioni] = $this->rispostaDellaVoce($suo, $id, $chi);

        return [$stato, $corpoDellaVoce, ['Location' => "/v1/project/progetti/{$suo['id']}/voci/{$id}"] + $intestazioni];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaVoce(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $se = $this->ifMatchDelPiano($richiesta);
        $campi = $this->modificaCrm($corpo, [
            'tipo' => ['bail', 'filled', 'string', Rule::in(self::TIPI_DI_VOCE)],
            'titolo' => ['bail', 'filled', 'string', 'max:300', new NomeScritto],
            ...self::regoleDellaVoce(),
            'stato' => ['bail', 'filled', 'string', Rule::in(self::STATI_DELLA_VOCE)],
            'dod_spuntati' => ['bail', 'array', 'list', 'max:100'],
            'dod_spuntati.*' => ['bail', 'required', 'string', 'max:64', 'distinct:ignore_case'],
            'serve_allo_obiettivo' => ['bail', 'filled', 'boolean:strict'],
            'rispetta_dod' => ['bail', 'filled', 'boolean:strict'],
            'rilascio_id' => ['bail', 'nullable', 'string', 'max:64'],
        ]);
        $sua = self::voceDelProgetto($suo, $voce);

        if ($se !== null && ! self::trovaEtagCrm($se, $this->rispostaDellaVoce($suo, $sua['id'], $chi)[2]['ETag'], false)) {
            throw new Problema('precondizione_fallita');
        }

        // Una voce di un rilascio uscito, in uno Sprint chiuso, dà `voce_rilasciata` e non `sprint_chiuso`: prima il rilascio.
        self::pretendiCheRestiFinitaDiScrum($suo, $sua, $campi);

        // `rispetta_dod` e `rilascio_id`, da soli, si scrivono anche sulle voci di uno Sprint chiuso.
        if (array_diff(array_keys($campi), ['rispetta_dod', 'rilascio_id']) !== []) {
            self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);
        }

        $this->pretendiScrivibiliNelloSprint($suo, $sua, $campi);
        $dopo = $this->conICampi($suo, $chi, self::vociVive($suo), $sua, array_diff_key($campi, ['stato' => 1, 'dod_spuntati' => 1, 'serve_allo_obiettivo' => 1, 'rispetta_dod' => 1, 'rilascio_id' => 1]));
        $dopo = $this->scrittaNelloSprint($suo, $sua, $dopo, $campi);

        if (array_key_exists('rilascio_id', $campi)) {
            $dopo = $this->collegaLaVoceAlRilascioDiScrum($suo, $dopo, $campi['rilascio_id']);
        }

        if (array_key_exists('rispetta_dod', $campi)) {
            if (self::rispettaLaDodDellaVoce($dopo) === null) {
                throw $this->erroreCrm('rispetta_dod', 'regole.rispetta_dod_sulle_finite', 'campo_vietato', ['attribute' => 'rispetta_dod']);
            }

            // Vero è il segno di partenza, e non si scrive.
            $dopo['rispetta_dod'] = $campi['rispetta_dod'] ? null : false;
        }

        if ($dopo !== $sua) {
            $suo = self::coiPuntiNelloSprint(self::conLaVoce($suo, $dopo), $dopo);
            $this->salvaProgetto($suo, $chi);
        }

        return $this->rispostaDellaVoce($suo, $sua['id'], $chi);
    }

    /** @return array{int, null} */
    private function eliminaVoce(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $sua = self::voceDelProgetto($suo, $voce);
        self::pretendiNonRilasciateDiScrum($suo, [$sua]);
        self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);
        $this->salvaProgetto(self::senzaLeVoci($suo, [$sua['id']]), $chi);

        return [204, null];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function dividiVoce(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        return $this->conIdempotenza($richiesta, 'project.progetti.voci.divisione.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto, $voce) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'titoli' => ['bail', 'required', 'array', 'list', 'size:2'],
                'titoli.*' => ['bail', 'required', 'string', 'max:300', new NomeScritto],
            ]);
            $sua = self::voceDelProgetto($suo, $voce);

            if (! self::haIPunti($sua) || $sua['punti'] === null || $sua['punti'] < 3 || $sua['sprint_id'] !== null) {
                throw new Problema('voce_non_divisibile');
            }

            $tutte = self::vociVive($suo);
            self::postoPerAltreVoci(count($tutte), 1);
            $numero = self::numeroDellaVoceNuova($suo);
            $nate = [];

            foreach (array_values($campi['titoli']) as $i => $titolo) {
                $nate[] = array_replace(self::voceNuova($sua['tipo']), [
                    'numero' => $numero + $i, 'titolo' => $titolo, 'descrizione' => $sua['descrizione'], 'epica_id' => $sua['epica_id'],
                    'assegnatari' => $sua['assegnatari'], 'aspetta_voce_id' => $i === 0 ? $sua['aspetta_voce_id'] : null,
                    'retrospettiva_sprint_id' => $sua['retrospettiva_sprint_id'] ?? null, 'rilascio_id' => $sua['rilascio_id'] ?? null,
                ]);
            }

            $backlog = array_column(self::backlogDelProgetto($suo), 'id');
            $posto = (int) array_search($sua['id'], $backlog, true);
            [$suo, $nate] = self::messeNelBacklog($suo, array_values(array_diff($backlog, [$sua['id']])), $posto, $nate);

            $criteri = self::criteriInOrdine($sua['criteri']);
            $meta = (int) ceil(count($criteri) / 2);

            foreach ([array_slice($criteri, 0, $meta), array_slice($criteri, $meta)] as $i => $parte) {
                $nate[$i]['criteri'] = self::numerati($parte);
            }

            foreach ($nate as $nuova) {
                $suo['voci'][$nuova['id']] = $nuova;
            }

            $sottoattivita = array_values(array_filter($tutte, fn (array $v) => $v['padre_id'] === $sua['id']));
            usort($sottoattivita, fn (array $a, array $b) => $a['numero'] <=> $b['numero']);

            foreach ($sottoattivita as $n => $sotto) {
                $suo = self::conLaVoce($suo, array_replace($suo['voci'][$sotto['id']], ['padre_id' => $nate[$n % 2]['id']]));
            }

            foreach ($tutte as $altra) {
                if ($altra['aspetta_voce_id'] === $sua['id']) {
                    $suo = self::conLaVoce($suo, array_replace($suo['voci'][$altra['id']], ['aspetta_voce_id' => $nate[0]['id']]));
                }
            }

            // Le parti passano alla prima delle due voci.
            foreach (['commenti_delle_voci', 'allegati_delle_voci', 'collegamenti_crm_delle_voci'] as $parti) {
                foreach ($suo[$parti] ?? [] as $id => $parte) {
                    if ($parte['voce_id'] === $sua['id']) {
                        $suo[$parti][$id]['voce_id'] = $nate[0]['id'];
                    }
                }
            }

            $suo['voci'][$sua['id']]['eliminata'] = true;
            $suo['voci'][$sua['id']]['criteri'] = [];
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['voci' => array_column($nate, 'id')]], []];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, null}
     */
    private function spostaVoci(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        // Senza `sprint_id` è il riordino del Product Backlog, e il posto va detto; con `sprint_id` il posto è facoltativo.
        $riordino = ! array_key_exists('sprint_id', $corpo);
        $campi = $this->testi->validaCorpo($corpo, [
            ...self::regoleDelleVociScelte(),
            'sprint_id' => ['bail', 'nullable', 'string', 'max:64'],
            'prima_di_id' => ['bail', ...($riordino ? ['required_without:posto'] : []), 'prohibits:posto', 'string', 'max:64'],
            'posto' => ['bail', ...($riordino ? ['required_without:prima_di_id'] : []), 'string', Rule::in(['cima', 'fondo'])],
        ]);
        $sprint = null;

        // Un testo vuoto non è il `null` che toglie le voci dallo Sprint.
        if (is_string($corpo['sprint_id'] ?? null) && trim($corpo['sprint_id']) === '') {
            throw $this->erroreCrm('sprint_id', 'regole.sprint_del_progetto', 'non_trovato', ['attribute' => 'sprint_id']);
        }

        if (isset($campi['sprint_id'])) {
            $sprint = $suo['sprint'][strtolower($campi['sprint_id'])] ?? throw $this->erroreCrm('sprint_id', 'regole.sprint_del_progetto', 'non_trovato', ['attribute' => 'sprint_id']);

            if (! self::sprintAperto($sprint)) {
                throw new Problema('sprint_chiuso');
            }
        }

        $arrivoId = $sprint['id'] ?? null;
        $nelBacklog = $sprint === null && ($riordino || isset($campi['prima_di_id']) || isset($campi['posto']));

        if ($nelBacklog && ($suo['scrum'] ?? self::SCRUM_DI_PARTENZA)['ordine_solo_po']) {
            self::pretendiLaResponsabilitaDiScrum($suo, $chi, ['product_owner']);
        }

        $tutte = self::vociVive($suo);
        $lista = array_column($sprint === null
            ? self::backlogDelProgetto($suo)
            : self::vociInOrdine(array_filter($tutte, fn (array $v) => $v['sprint_id'] === $arrivoId && $v['padre_id'] === null)), null, 'id');

        if ($riordino) {
            $scelte = $this->vociScelte($lista, $campi['voci'], 'regole.voce_del_backlog');
        } else {
            $primoLivello = array_filter($tutte, fn (array $v) => $v['padre_id'] === null && $v['tipo'] !== 'epica');
            $scelte = $this->vociScelte($primoLivello, $campi['voci'], 'regole.voce_da_spostare');

            // Prima il rilascio: una voce rilasciata di uno Sprint chiuso è `voce_rilasciata`, non `sprint_chiuso`.
            self::pretendiNonRilasciateDiScrum($suo, array_filter($scelte, fn (array $v) => $v['sprint_id'] !== $arrivoId));
            self::pretendiFuoriDagliSprintFiniti($suo, $scelte);
        }

        $sceltiId = array_column($scelte, 'id');
        $altre = array_values(array_diff(array_keys($lista), $sceltiId));

        if ($sprint !== null && count($altre) + count($sceltiId) > self::VOCI_PER_SPRINT_DI_SCRUM) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::VOCI_PER_SPRINT_DI_SCRUM], limite: 'voci_per_sprint_di_scrum');
        }

        // Senza posto detto: in fondo allo Sprint, in cima al Product Backlog.
        $indice = ($campi['posto'] ?? ($sprint === null ? 'cima' : 'fondo')) === 'cima' ? 0 : count($altre);

        if (isset($campi['prima_di_id'])) {
            $trovata = array_search(strtolower($campi['prima_di_id']), $altre, true);
            $indice = $trovata !== false ? $trovata : throw $this->erroreCrm('prima_di_id', $sprint === null ? 'regole.voce_del_backlog' : 'regole.voce_dello_sprint', 'non_trovato', ['attribute' => 'prima_di_id']);
        }

        $muovono = array_column(array_filter($scelte, fn (array $v) => $v['sprint_id'] !== $arrivoId), 'id');
        $senzaPosto = $muovono === [] && ! $riordino && ! isset($campi['prima_di_id']) && ! isset($campi['posto']);

        // Chi è già al suo posto non si riscrive.
        if ($senzaPosto || ($muovono === [] && [...array_slice($altre, 0, $indice), ...$sceltiId, ...array_slice($altre, $indice)] === array_keys($lista))) {
            return [204, null];
        }

        [$suo, $messe] = self::messeNelBacklog($suo, $altre, $indice, $scelte);

        foreach ($messe as $messa) {
            $prima = $suo['voci'][$messa['id']];
            $dopo = array_replace($prima, ['ordine' => $messa['ordine']]);

            if (in_array($messa['id'], $muovono, true)) {
                $dopo = $sprint === null ? self::toltaDalloSprint($dopo) : self::portataNelloSprint($dopo, $sprint);
            }

            if ($dopo !== $tutte[$messa['id']]) {
                $suo = self::coiPuntiNelloSprint(self::conLaVoce($suo, $dopo), $dopo);
            }
        }

        foreach (array_filter(self::vociVive($suo), fn (array $v) => in_array($v['padre_id'], $muovono, true)) as $sotto) {
            $suo = self::conLaVoce($suo, $sprint === null ? self::toltaDalloSprint($sotto) : self::portataNelloSprint($sotto, $sprint));
        }

        $this->salvaProgetto($suo, $chi);

        return [204, null];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaVociScelte(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->testi->validaCorpo($corpo, [
            ...self::regoleDelleVociScelte(),
            'campi' => ['bail', 'required', 'array:punti,epica_id,pronta', 'size:1'],
            'campi.punti' => self::regoleDeiPuntiDiUnaVoce(),
            'campi.epica_id' => ['bail', 'nullable', 'string', 'max:64'],
            'campi.pronta' => ['bail', 'filled', 'boolean:strict'],
        ]);
        $tutte = self::vociVive($suo);
        $nuovo = $campi['campi'];
        $cambiate = [];

        $scelte = $this->vociScelte($tutte, $campi['voci']);
        self::pretendiFuoriDagliSprintFiniti($suo, $scelte);

        foreach ($scelte as $i => $voce) {
            $dopo = $voce;

            if (array_key_exists('pronta', $nuovo) && $voce['sprint_id'] !== null) {
                throw $this->erroreCrm("voci.{$i}", 'regole.pronta_fuori_dallo_sprint', 'valore_non_ammesso', ['attribute' => "voci.{$i}"]);
            }

            if (array_key_exists('punti', $nuovo)) {
                if (! self::haIPunti($voce)) {
                    throw $this->erroreCrm("voci.{$i}", 'regole.punti_solo_di_storia_e_bug', 'valore_non_ammesso', ['attribute' => "voci.{$i}"]);
                }

                if ($nuovo['punti'] !== $voce['punti']) {
                    if ($voce['stato'] === 'fatto') {
                        throw new Problema('voce_finita');
                    }

                    $dopo['punti'] = $nuovo['punti'];
                    $dopo['pronta'] = $voce['pronta'] && $nuovo['punti'] !== null;
                }
            } elseif (array_key_exists('epica_id', $nuovo)) {
                if ($voce['tipo'] === 'epica' || $voce['padre_id'] !== null) {
                    throw $this->erroreCrm("voci.{$i}", 'regole.epica_non_della_voce', 'valore_non_ammesso', ['attribute' => "voci.{$i}"]);
                }

                $dopo['epica_id'] = $this->epicaAmmessa($tutte, $voce, $nuovo['epica_id'], 'campi.epica_id');
            } elseif (! $nuovo['pronta'] || $voce['punti'] !== null) {
                $dopo['pronta'] = $nuovo['pronta'];
            }

            if ($dopo !== $voce) {
                $cambiate[] = $dopo;
            }
        }

        if (array_key_exists('punti', $nuovo) && $cambiate !== []) {
            self::puoStimare($suo, $chi);
        }

        if ($cambiate !== []) {
            foreach ($cambiate as $voce) {
                $suo = self::coiPuntiNelloSprint(self::conLaVoce($suo, $voce), $voce);
            }

            $this->salvaProgetto($suo, $chi);
        }

        return [200, ['data' => ['modificate' => array_column($cambiate, 'id')]]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, null}
     */
    private function eliminaVociScelte(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->testi->validaCorpo($corpo, self::regoleDelleVociScelte());
        $scelte = $this->vociScelte(self::vociVive($suo), $campi['voci']);
        self::pretendiNonRilasciateDiScrum($suo, $scelte);
        self::pretendiFuoriDagliSprintFiniti($suo, $scelte);
        $this->salvaProgetto(self::senzaLeVoci($suo, array_column($scelte, 'id')), $chi);

        return [204, null];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaCriterioDellaVoce(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati, $intestazioni] = $this->conIdempotenza($richiesta, 'project.progetti.voci.criteri.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto, $voce) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'testo' => ['bail', 'required', 'string', 'max:500', new NomeScritto],
                'spuntato' => ['bail', 'filled', 'boolean:strict'],
                'prima_di_id' => ['bail', 'nullable', 'string', 'max:64'],
            ]);
            $sua = self::voceDelProgetto($suo, $voce);
            self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);
            $criteri = self::criteriInOrdine($sua['criteri']);

            if (count($criteri) >= self::CRITERI_PER_VOCE) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRITERI_PER_VOCE], limite: 'criteri_per_voce');
            }

            $posto = $this->postoDelCriterioDellaVoce($criteri, $campi['prima_di_id'] ?? null);
            $id = self::id();
            array_splice($criteri, $posto, 0, [['id' => $id, 'testo' => $campi['testo'], 'spuntato' => $campi['spuntato'] ?? false, 'posizione' => 0]]);
            $sua['criteri'] = self::numerati($criteri);
            $this->salvaProgetto(self::conLaVoce($suo, $sua), $chi);

            return [201, ['data' => $sua['criteri'][$id]], []];
        });

        // Chi ripete la creazione rilegge il criterio com'è adesso, di qualunque voce sia diventato, e 404 se non c'è più.
        foreach (self::vociVive($this->progettoScrum($chi['workspace'], $progetto)) as $sua) {
            if (isset($sua['criteri'][$dati['data']['id']])) {
                return [$stato, ['data' => $sua['criteri'][$dati['data']['id']]], $intestazioni];
            }
        }

        throw new Problema('non_trovato');
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaCriterioDellaVoce(Request $richiesta, array $corpo, string $progetto, string $voce, string $criterio): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'testo' => ['bail', 'filled', 'string', 'max:500', new NomeScritto],
            'spuntato' => ['bail', 'filled', 'boolean:strict'],
            'prima_di_id' => ['bail', 'nullable', 'string', 'max:64'],
        ]);
        $sua = self::voceDelProgetto($suo, $voce);
        self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);
        $trovato = $sua['criteri'][strtolower($criterio)] ?? throw new Problema('non_trovato');
        $criteri = self::criteriInOrdine($sua['criteri']);
        $posto = (int) array_search($trovato['id'], array_column($criteri, 'id'), true);
        array_splice($criteri, $posto, 1);

        if (array_key_exists('prima_di_id', $campi)) {
            $posto = $this->postoDelCriterioDellaVoce($criteri, $campi['prima_di_id']);
        }

        array_splice($criteri, $posto, 0, [array_replace($trovato, array_intersect_key($campi, ['testo' => 1, 'spuntato' => 1]))]);
        $dopo = self::numerati($criteri);

        if ($dopo !== $sua['criteri']) {
            $sua['criteri'] = $dopo;
            $this->salvaProgetto(self::conLaVoce($suo, $sua), $chi);
        }

        return [200, ['data' => $dopo[$trovato['id']]]];
    }

    /** @return array{int, null} */
    private function eliminaCriterioDellaVoce(Request $richiesta, string $progetto, string $voce, string $criterio): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $sua = self::voceDelProgetto($suo, $voce);
        self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);
        $trovato = $sua['criteri'][strtolower($criterio)] ?? throw new Problema('non_trovato');
        $sua['criteri'] = self::numerati(array_values(array_filter(self::criteriInOrdine($sua['criteri']), fn (array $c) => $c['id'] !== $trovato['id'])));
        $this->salvaProgetto(self::conLaVoce($suo, $sua), $chi);

        return [204, null];
    }

    /**
     * In ordine di numero; col Product Backlog, in ordine di posto. I filtri si leggono dopo i parametri della pagina. Il cursore
     * vale per il progetto, l'ordine e i filtri con cui è nato; col Product Backlog, se la sua voce si è spostata o è uscita, è
     * scaduto. Il segnaposto, che il finto mette nel cursore, non va nella risposta.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<mixed>  $parametri  la query di `elenca` o il corpo della ricerca, che dicono di quale lista è il cursore
     * @param  Closure(): array<string, mixed>  $filtri
     * @param  array<string, mixed>  $regole
     * @return array{int, array<string, mixed>}
     */
    private function paginaDiVoci(Request $richiesta, array $chi, string $metodo, array $progetto, array $parametri, bool $backlog, Closure $filtri, array $regole): array
    {
        $scelti = [];

        foreach (['q', 'tipo', 'epica_id', 'padre_id', 'assegnatario_id', 'backlog', 'sprint_id', 'pronta', 'senza_stima', 'rilascio_id', 'senza_rilascio'] as $campo) {
            if (isset($parametri[$campo])) {
                $scelti[$campo] = $parametri[$campo];
            }
        }

        $posizione = fn (int $valore, string $id) => [sprintf('%020d', 1_000_000_000_000 + $valore), $id];
        $sprint = is_string($parametri['sprint_id'] ?? null) ? strtolower($parametri['sprint_id']) : null;
        $inOrdine = $backlog || $sprint !== null;
        $chiave = $inOrdine ? 'ordine' : 'numero';
        // La lista, senza gli altri filtri: è anche quella in cui si ritrova la voce del cursore.
        $lista = fn () => match (true) {
            $backlog => self::backlogDelProgetto($progetto),
            $sprint !== null => self::vociInOrdine(array_filter(self::vociVive($progetto), fn (array $v) => $v['sprint_id'] === $sprint)),
            default => self::vociVive($progetto),
        };

        [$stato, $dati] = $this->pagina($richiesta, $metodo.':'.$progetto['id'].':'.json_encode($scelti, JSON_INVALID_UTF8_SUBSTITUTE), 'segnaposto',
            function () use ($chi, $filtri, $progetto, $inOrdine, $lista, $metodo) {
                $letti = $filtri();

                // Un rilascio che non c'è è 422 su chi lo nomina, non una lista vuota.
                if (isset($letti['rilascio_id'])) {
                    $this->rilascioDelProgettoDiScrum($progetto, $letti['rilascio_id'], $metodo === 'project.progetti.voci.elenca');
                }
                $posti = self::postiDelBacklog($progetto);

                return array_values(array_map(
                    fn (array $voce) => $this->formaDellaVoceScrum($progetto, $voce, $posti, $chi) + ['segnaposto' => $voce['id'].($inOrdine ? '/'.$voce['ordine'] : '')],
                    array_filter($lista(),
                        fn (array $voce) => self::passaIFiltri($progetto, $voce, $letti)),
                ));
            },
            fn (array $forma) => $posizione($progetto['voci'][$forma['id']][$chiave], $forma['id']),
            function (string $segnaposto) use ($progetto, $posizione, $chiave, $inOrdine, $lista) {
                [$id, $ordine] = explode('/', $segnaposto) + [1 => null];

                if ($inOrdine && ((string) (array_column($lista(), 'ordine', 'id')[$id] ?? '') !== $ordine)) {
                    throw new Problema('cursore_scaduto');
                }

                // Il numero non cambia mai: si rilegge anche fra le eliminate.
                return $posizione($progetto['voci'][$id][$chiave] ?? 0, $id);
            },
            regole: $regole);

        $dati['data'] = array_map(fn (array $forma) => array_diff_key($forma, ['segnaposto' => true]), $dati['data']);

        return [$stato, $dati];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $filtri
     */
    private static function passaIFiltri(array $progetto, array $voce, array $filtri): bool
    {
        if (isset($filtri['tipo']) && $voce['tipo'] !== $filtri['tipo']) {
            return false;
        }

        // Le sottoattività hanno l'epica della madre.
        if (isset($filtri['epica_id'])) {
            $epica = strtolower($filtri['epica_id']);

            if ($voce['epica_id'] !== $epica && ($progetto['voci'][$voce['padre_id'] ?? '']['epica_id'] ?? null) !== $epica) {
                return false;
            }
        }

        if (isset($filtri['padre_id']) && $voce['padre_id'] !== strtolower($filtri['padre_id'])) {
            return false;
        }

        if (isset($filtri['assegnatario_id']) && ! in_array(strtolower($filtri['assegnatario_id']), $voce['assegnatari'], true)) {
            return false;
        }

        if (isset($filtri['pronta']) && $voce['pronta'] !== $filtri['pronta']) {
            return false;
        }

        if (isset($filtri['senza_stima']) && ($filtri['senza_stima']
            ? ! ($voce['punti'] === null && self::haIPunti($voce))
            : $voce['punti'] === null)) {
            return false;
        }

        // Le sottoattività seguono la madre; un'epica non ha un rilascio e non è «senza rilascio».
        $delRilascio = $voce['padre_id'] === null ? ($voce['rilascio_id'] ?? null) : ($progetto['voci'][$voce['padre_id']]['rilascio_id'] ?? null);

        if (isset($filtri['rilascio_id']) && $delRilascio !== strtolower($filtri['rilascio_id'])) {
            return false;
        }

        if (isset($filtri['senza_rilascio']) && ($filtri['senza_rilascio'] ? ($voce['tipo'] === 'epica' || $delRilascio !== null) : $delRilascio === null)) {
            return false;
        }

        if (isset($filtri['q'])) {
            $numero = preg_match('/^#?(\d{1,9})$/', $filtri['q'], $trovato) === 1 ? (int) $trovato[1] : null;

            return mb_stripos($voce['titolo'], $filtri['q']) !== false || $voce['numero'] === $numero;
        }

        return true;
    }

    /** @return array<string, mixed> una voce appena nata, senza numero né posto */
    private static function voceNuova(string $tipo): array
    {
        $ora = now()->toImmutable()->startOfMillisecond();

        return [
            'id' => self::id(), 'numero' => 0, 'tipo' => $tipo, 'titolo' => '', 'descrizione' => null, 'punti' => null, 'pronta' => false,
            'epica_id' => null, 'padre_id' => null, 'sprint_id' => null, 'stato' => null, 'ordine' => 0, 'etichette' => [], 'assegnatari' => [],
            'scadenza' => null, 'aspetta_voce_id' => null, 'dod_spuntati' => null, 'serve_allo_obiettivo' => false, 'entrata_dopo_avvio_il' => null,
            'completata_il' => null, 'stato_cambiato_il' => null, 'rispetta_dod' => null, 'tornata_da_sprint_id' => null, 'retrospettiva_sprint_id' => null, 'rilascio_id' => null, 'criteri' => [], 'creata_il' => $ora, 'aggiornata_il' => $ora, 'eliminata' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>> le voci non eliminate, per id
     */
    private static function vociVive(array $progetto): array
    {
        return array_filter($progetto['voci'], fn (array $voce) => ! $voce['eliminata']);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed> la voce di questo progetto, o 404
     */
    private static function voceDelProgetto(array $progetto, string $id): array
    {
        return self::vociVive($progetto)[strtolower($id)] ?? throw new Problema('non_trovato');
    }

    /**
     * La voce cambiata, con l'istante di adesso.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @return array<string, mixed>
     */
    private static function conLaVoce(array $progetto, array $voce): array
    {
        $progetto['voci'][$voce['id']] = [...$voce, 'aggiornata_il' => now()->toImmutable()->startOfMillisecond()];

        return $progetto;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<array<string, mixed>> il Product Backlog: le voci di primo livello, non epiche, fuori dagli Sprint, in ordine
     */
    private static function backlogDelProgetto(array $progetto): array
    {
        $backlog = array_values(array_filter(self::vociVive($progetto), fn (array $v) => $v['padre_id'] === null && $v['sprint_id'] === null && $v['tipo'] !== 'epica'));
        usort($backlog, fn (array $a, array $b) => [$a['ordine'], $a['id']] <=> [$b['ordine'], $b['id']]);

        return $backlog;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, int> per ogni voce del Product Backlog, il suo posto da 1
     */
    private static function postiDelBacklog(array $progetto): array
    {
        $ids = array_column(self::backlogDelProgetto($progetto), 'id');

        return $ids === [] ? [] : array_combine($ids, range(1, count($ids)));
    }

    /**
     * Mette il blocco al posto `$indice` fra le altre (OrdineDelBacklog): se fra le due vicine non c'è spazio, le altre si
     * rinumerano senza cambiare l'istante.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<string>  $altre  gli id, in ordine
     * @param  list<array<string, mixed>>  $blocco
     * @return array{array<string, mixed>, list<array<string, mixed>>} il progetto, e il blocco col suo `ordine`
     */
    private static function messeNelBacklog(array $progetto, array $altre, int $indice, array $blocco): array
    {
        $prima = $indice === 0 ? null : $progetto['voci'][$altre[$indice - 1]]['ordine'];
        $dopo = isset($altre[$indice]) ? $progetto['voci'][$altre[$indice]]['ordine'] : null;
        $quante = count($blocco);
        $passo = $prima !== null && $dopo !== null ? intdiv($dopo - $prima, $quante + 1) : self::PASSO_DEL_BACKLOG;
        $da = match (true) {
            $dopo === null => $prima ?? 0,
            $prima === null => $dopo - self::PASSO_DEL_BACKLOG * ($quante + 1),
            default => $prima,
        };

        if ($passo === 0) {
            foreach ($altre as $n => $id) {
                $progetto['voci'][$id]['ordine'] = self::PASSO_DEL_BACKLOG * ($n + 1 + ($n < $indice ? 0 : $quante));
            }

            [$da, $passo] = [self::PASSO_DEL_BACKLOG * $indice, self::PASSO_DEL_BACKLOG];
        }

        foreach ($blocco as $n => $voce) {
            $blocco[$n]['ordine'] = $da + $passo * ($n + 1);
        }

        return [$progetto, $blocco];
    }

    /**
     * Elimina le voci con le loro sottoattività e i criteri: nessun legame «aspetta» resta su una voce eliminata, e le voci di
     * un'epica eliminata restano senza epica.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    private static function senzaLeVoci(array $progetto, array $ids): array
    {
        $tutte = self::vociVive($progetto);
        $via = array_fill_keys($ids, true);

        foreach ($tutte as $voce) {
            if ($voce['padre_id'] !== null && isset($via[$voce['padre_id']])) {
                $via[$voce['id']] = true;
            }
        }

        foreach ($tutte as $voce) {
            if (isset($via[$voce['id']])) {
                continue;
            }

            $dopo = $voce;

            foreach (['aspetta_voce_id', 'epica_id'] as $legame) {
                if ($dopo[$legame] !== null && isset($via[$dopo[$legame]])) {
                    $dopo[$legame] = null;
                }
            }

            if ($dopo !== $voce) {
                $progetto = self::conLaVoce($progetto, $dopo);
            }
        }

        foreach (array_keys($via) as $id) {
            $progetto['voci'][$id]['eliminata'] = true;
            $progetto['voci'][$id]['criteri'] = [];
        }

        return $progetto;
    }

    /** @param array<string, mixed> $progetto */
    private static function numeroDellaVoceNuova(array $progetto): int
    {
        return 1 + ($progetto['voci'] === [] ? 0 : max(array_column($progetto['voci'], 'numero')));
    }

    private static function postoPerAltreVoci(int $adesso, int $nuove): void
    {
        if ($adesso + $nuove > self::VOCI_PER_PROGETTO) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::VOCI_PER_PROGETTO], limite: 'voci_per_progetto');
        }
    }

    /** @return array<string, list<mixed>> */
    private static function regoleDelleVociScelte(): array
    {
        return [
            'voci' => ['bail', 'required', 'array', 'list', 'min:1', 'max:'.self::VOCI_SCELTE],
            'voci.*' => ['bail', 'required', 'string', 'max:64', 'distinct:ignore_case'],
        ];
    }

    /** @return list<mixed> */
    private static function regoleDeiPuntiDiUnaVoce(): array
    {
        return ['bail', 'nullable', 'integer:strict', Rule::in(self::PUNTI_DI_UNA_VOCE)];
    }

    /** @return array<string, list<mixed>> i campi che creazione e modifica hanno in comune */
    private static function regoleDellaVoce(): array
    {
        return [
            'descrizione' => ['bail', 'nullable', 'string', 'max:10000'],
            'punti' => self::regoleDeiPuntiDiUnaVoce(),
            'pronta' => ['bail', 'filled', 'boolean:strict'],
            'epica_id' => ['bail', 'nullable', 'string', 'max:64'],
            'etichette' => ['bail', 'array', 'list', 'max:10'],
            'etichette.*' => ['bail', 'required', 'string', 'max:40', 'distinct:ignore_case', new NomeScritto],
            'assegnatari' => ['bail', 'array', 'list', 'max:20'],
            'assegnatari.*' => ['bail', 'required', 'string', 'max:64', 'distinct:ignore_case'],
            'scadenza' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'aspetta_voce_id' => ['bail', 'nullable', 'string', 'max:64'],
        ];
    }

    /**
     * Le voci scelte, nell'ordine mandato: la prima che non è fra quelle ammesse è l'errore.
     *
     * @param  array<string, array<string, mixed>>  $ammesse
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    private function vociScelte(array $ammesse, array $ids, string $messaggio = 'regole.voce_del_progetto'): array
    {
        $scelte = [];

        foreach (array_values($ids) as $i => $id) {
            $scelte[] = $ammesse[strtolower($id)] ?? throw $this->erroreCrm("voci.{$i}", $messaggio, 'non_trovato', ['attribute' => "voci.{$i}"]);
        }

        return $scelte;
    }

    /** @param array<string, mixed> $voce */
    private static function haIPunti(array $voce): bool
    {
        return $voce['padre_id'] === null && in_array($voce['tipo'], self::VOCI_CON_I_PUNTI, true);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  list<string>  $bastano
     */
    private static function pretendiLaResponsabilitaDiScrum(array $progetto, array $chi, array $bastano): void
    {
        if (array_intersect(self::funzioniNelProgetto($progetto, $chi['persona']), $bastano) === []) {
            throw new Problema('responsabilita_richiesta', estensioni: ['responsabilita' => $bastano]);
        }
    }

    /**
     * Con la regola «solo i Developer», la stima scritta a mano è loro.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private static function puoStimare(array $progetto, array $chi): void
    {
        if (($progetto['scrum'] ?? self::SCRUM_DI_PARTENZA)['stima_solo_developer']) {
            self::pretendiLaResponsabilitaDiScrum($progetto, $chi, ['developer']);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $tutte
     * @param  array<string, mixed>  $voce
     */
    private function epicaAmmessa(array $tutte, array $voce, ?string $epica, string $campo): ?string
    {
        if ($voce['tipo'] === 'epica' || $voce['padre_id'] !== null) {
            throw $this->erroreCrm($campo, 'regole.epica_non_della_voce', 'campo_vietato', ['attribute' => $campo]);
        }

        if ($epica === null) {
            return null;
        }

        if (($tutte[strtolower($epica)]['tipo'] ?? null) !== 'epica') {
            throw $this->erroreCrm($campo, 'regole.epica_del_progetto', 'non_trovato', ['attribute' => $campo]);
        }

        return strtolower($epica);
    }

    /**
     * @param  array<string, array<string, mixed>>  $tutte
     * @param  array<string, mixed>  $voce
     * @return array<string, mixed>
     */
    private function sottoLaMadre(array $tutte, array $voce, string $padre): array
    {
        $madre = $tutte[strtolower($padre)] ?? null;

        if ($madre === null || $madre['padre_id'] !== null || $madre['tipo'] === 'epica') {
            throw $this->erroreCrm('padre_id', 'regole.madre_di_una_sottoattivita', $madre === null ? 'non_trovato' : 'valore_non_ammesso', ['attribute' => 'padre_id']);
        }

        if ($voce['tipo'] !== 'attivita') {
            throw $this->erroreCrm('tipo', 'regole.sottoattivita_di_tipo_attivita', 'valore_non_ammesso', ['attribute' => 'tipo']);
        }

        return [...$voce, 'padre_id' => $madre['id']];
    }

    /**
     * Controlla i campi mandati contro la voce e le altre, e li scrive (VociController::scrivi).
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, array<string, mixed>>  $tutte
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function conICampi(array $progetto, array $chi, array $tutte, array $voce, array $campi): array
    {
        $esiste = isset($tutte[$voce['id']]);

        if (isset($campi['tipo'])) {
            if ($esiste && $campi['tipo'] !== $voce['tipo'] && in_array('epica', [$campi['tipo'], $voce['tipo']], true)) {
                throw $this->erroreCrm('tipo', 'regole.epica_solo_alla_nascita', 'valore_non_ammesso', ['attribute' => 'tipo']);
            }

            if ($voce['padre_id'] !== null && $campi['tipo'] !== 'attivita') {
                throw $this->erroreCrm('tipo', 'regole.sottoattivita_di_tipo_attivita', 'valore_non_ammesso', ['attribute' => 'tipo']);
            }

            $voce['tipo'] = $campi['tipo'];
        }

        if (array_key_exists('punti', $campi)) {
            if ($campi['punti'] !== null && ! self::haIPunti($voce)) {
                throw $this->erroreCrm('punti', 'regole.punti_solo_di_storia_e_bug', 'campo_vietato', ['attribute' => 'punti']);
            }

            if ($campi['punti'] !== $voce['punti']) {
                self::puoStimare($progetto, $chi);
                $voce['punti'] = $campi['punti'];
            }
        }

        if (! self::haIPunti($voce)) {
            // Cambiando tipo la stima se ne va: è toglierla, e la regola «solo i Developer» vale.
            if ($voce['punti'] !== null) {
                self::puoStimare($progetto, $chi);
            }

            $voce['punti'] = null;
        }

        if ($campi['pronta'] ?? false) {
            if ($voce['punti'] === null) {
                throw new Problema('stima_mancante');
            }

            $voce['pronta'] = true;
        } elseif (array_key_exists('pronta', $campi) || $voce['punti'] === null) {
            $voce['pronta'] = false;
        }

        if (array_key_exists('epica_id', $campi)) {
            $voce['epica_id'] = $this->epicaAmmessa($tutte, $voce, $campi['epica_id'], 'epica_id');
        }

        if (array_key_exists('aspetta_voce_id', $campi)) {
            $voce['aspetta_voce_id'] = $this->attesaAmmessa($tutte, $voce['id'], $campi['aspetta_voce_id']);
        }

        if (array_key_exists('assegnatari', $campi)) {
            $team = array_column(array_filter($progetto['nomine'], fn (array $n) => $n['campo'] === 'utente_id' && in_array($n['funzione'], self::RESPONSABILITA_DI_SCRUM, true)), 'valore');
            $ids = array_map('strtolower', array_values($campi['assegnatari']));

            foreach ($ids as $i => $id) {
                if (! in_array($id, $team, true) && ! in_array($id, $voce['assegnatari'], true)) {
                    throw $this->erroreCrm("assegnatari.{$i}", 'regole.assegnatario_dello_scrum_team', 'non_trovato', ['attribute' => "assegnatari.{$i}"]);
                }
            }

            $voce['assegnatari'] = $ids;
        }

        foreach (['titolo', 'descrizione', 'etichette', 'scadenza'] as $campo) {
            if (array_key_exists($campo, $campi)) {
                $voce[$campo] = $campi[$campo];
            }
        }

        return $voce;
    }

    /** @param array<string, array<string, mixed>> $tutte */
    private function attesaAmmessa(array $tutte, string $voce, ?string $meta): ?string
    {
        if ($meta === null) {
            return null;
        }

        $meta = strtolower($meta);

        if ($meta !== $voce && ! isset($tutte[$meta])) {
            throw $this->erroreCrm('aspetta_voce_id', 'regole.voce_del_progetto', 'non_trovato', ['attribute' => 'aspetta_voce_id']);
        }

        $viste = [];

        for ($passo = $meta; $passo !== null && ! isset($viste[$passo]); $passo = $tutte[$passo]['aspetta_voce_id'] ?? null) {
            if ($passo === $voce) {
                throw new Problema('collegamento_circolare');
            }

            $viste[$passo] = true;
        }

        return $meta;
    }

    /** @param list<array<string, mixed>> $criteri */
    private function postoDelCriterioDellaVoce(array $criteri, ?string $primaDi): int
    {
        if ($primaDi === null) {
            return count($criteri);
        }

        $posto = array_search(strtolower($primaDi), array_column($criteri, 'id'), true);

        return $posto !== false ? $posto : throw $this->erroreCrm('prima_di_id', 'regole.criterio_della_voce', 'non_trovato', ['attribute' => 'prima_di_id']);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, int>  $posti
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed> lo schema `VoceScrum`
     */
    private function formaDellaVoceScrum(array $progetto, array $voce, array $posti, array $chi): array
    {
        $vive = self::vociVive($progetto);
        $sotto = array_filter($vive, fn (array $v) => $v['padre_id'] === $voce['id']);
        $figlie = $voce['tipo'] === 'epica' ? array_filter($vive, fn (array $v) => $v['epica_id'] === $voce['id']) : null;
        $finite = $figlie === null ? null : array_filter($figlie, fn (array $v) => $v['stato'] === 'fatto');
        $nelBacklog = $figlie === null ? null : array_filter($figlie, fn (array $v) => $v['sprint_id'] === null);
        $fatte = fn (array $voci) => count(array_filter($voci, fn (array $v) => $v['stato'] === 'fatto'));

        return [
            'id' => $voce['id'],
            'numero' => $voce['numero'],
            'tipo' => $voce['tipo'],
            'titolo' => $voce['titolo'],
            'descrizione' => $voce['descrizione'],
            'punti' => $voce['punti'],
            'pronta' => $voce['pronta'],
            'epica_id' => $voce['padre_id'] === null ? $voce['epica_id'] : ($vive[$voce['padre_id']]['epica_id'] ?? null),
            'padre_id' => $voce['padre_id'],
            'sprint_id' => $voce['sprint_id'],
            'stato' => $voce['stato'],
            'posizione' => $posti[$voce['id']] ?? null,
            'criteri' => self::criteriInOrdine($voce['criteri']),
            'etichette' => $voce['etichette'],
            'assegnatari' => $voce['assegnatari'],
            'scadenza' => $voce['scadenza'],
            'aspetta_voce_id' => $voce['aspetta_voce_id'],
            'dod_spuntati' => self::spunteDellaVoce($progetto, $voce),
            'serve_allo_obiettivo' => $voce['serve_allo_obiettivo'],
            'rispetta_dod' => self::rispettaLaDodDellaVoce($voce),
            'tornata_da_sprint_id' => $voce['tornata_da_sprint_id'] ?? null,
            'retrospettiva_sprint_id' => $voce['retrospettiva_sprint_id'] ?? null,
            // La sottoattività legge il rilascio della madre; l'epica non ne ha.
            'rilascio_id' => $voce['padre_id'] === null ? ($voce['rilascio_id'] ?? null) : ($vive[$voce['padre_id']]['rilascio_id'] ?? null),
            'entrata_dopo_avvio_il' => $voce['entrata_dopo_avvio_il'] === null ? null : self::iso($voce['entrata_dopo_avvio_il']),
            'completata_il' => $voce['completata_il'] === null ? null : self::iso($voce['completata_il']),
            'ferma_da_giorni' => self::fermaDaGiorni($progetto, $voce),
            'sottoattivita_n' => count($sotto),
            'sottoattivita_fatte' => $fatte($sotto),
            'figlie_n' => $figlie === null ? null : count($figlie),
            'figlie_finite' => $finite === null ? null : count($finite),
            'punti_figlie' => $figlie === null ? null : (int) array_sum(array_column($figlie, 'punti')),
            'punti_figlie_finiti' => $finite === null ? null : (int) array_sum(array_column($finite, 'punti')),
            'figlie_backlog_n' => $nelBacklog === null ? null : count($nelBacklog),
            'punti_figlie_backlog' => $nelBacklog === null ? null : (int) array_sum(array_column($nelBacklog, 'punti')),
            'numero_commenti' => count(self::commentiDellaRigaDelPiano($progetto, $voce['id'], 'voci')),
            'n_allegati' => count(array_filter(self::allegatiDellaRigaDelPiano($progetto, $voce['id'], 'voci'), fn (array $allegato) => $this->vedeAllegato($allegato, $chi))),
            'n_collegamenti_crm' => count(self::collegamentiDellaRiga($progetto, $voce['id'], 'voci')),
            'da_scheda_id' => $voce['da_scheda_id'] ?? null,
            'creata_il' => self::iso($voce['creata_il']),
            'aggiornata_il' => self::iso($voce['aggiornata_il']),
        ];
    }

    /**
     * La voce com'è adesso, col suo ETag: il posto non c'entra, lo sposta anche chi muove le altre, e le parti non sono la voce.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function rispostaDellaVoce(array $progetto, string $id, array $chi): array
    {
        $forma = $this->formaDellaVoceScrum($progetto, $progetto['voci'][$id], self::postiDelBacklog($progetto), $chi);
        $fuori = ['posizione' => true, 'ferma_da_giorni' => true, 'numero_commenti' => true, 'n_allegati' => true, 'n_collegamenti_crm' => true, 'da_scheda_id' => true];

        return [200, ['data' => $forma], ['ETag' => '"'.hash('xxh128', (string) json_encode(array_diff_key($forma, $fuori))).'"']];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  list<array<string, mixed>>  $voci
     */
    private static function pretendiFuoriDagliSprintFiniti(array $progetto, array $voci): void
    {
        foreach ($voci as $voce) {
            if ($voce['sprint_id'] !== null && ! self::sprintAperto($progetto['sprint'][$voce['sprint_id']])) {
                throw new Problema('sprint_chiuso');
            }
        }
    }

    /**
     * Lo dice solo una voce finita di primo livello, e di partenza sì.
     *
     * @param  array<string, mixed>  $voce
     */
    private static function rispettaLaDodDellaVoce(array $voce): ?bool
    {
        return $voce['stato'] === 'fatto' && $voce['padre_id'] === null ? ($voce['rispetta_dod'] ?? true) : null;
    }

    /** @param array<string, mixed> $sprint */
    private static function sprintAperto(array $sprint): bool
    {
        return in_array($sprint['stato'], ['pianificato', 'attivo'], true);
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $voci
     * @return list<array<string, mixed>>
     */
    private static function vociInOrdine(array $voci): array
    {
        usort($voci, fn (array $a, array $b) => [$a['ordine'], $a['id']] <=> [$b['ordine'], $b['id']]);

        return $voci;
    }

    /**
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $sprint
     * @return array<string, mixed>
     */
    private static function portataNelloSprint(array $voce, array $sprint): array
    {
        $ora = now()->toImmutable()->startOfMillisecond();

        return array_replace($voce, [
            'sprint_id' => $sprint['id'], 'stato' => 'da_fare', 'stato_cambiato_il' => $ora, 'dod_spuntati' => null, 'serve_allo_obiettivo' => false,
            'completata_il' => null, 'entrata_dopo_avvio_il' => $sprint['stato'] === 'attivo' ? $ora : null, 'rispetta_dod' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $voce
     * @return array<string, mixed>
     */
    private static function toltaDalloSprint(array $voce): array
    {
        return array_replace($voce, [
            'sprint_id' => null, 'stato' => null, 'stato_cambiato_il' => null, 'dod_spuntati' => null, 'serve_allo_obiettivo' => false,
            'completata_il' => null, 'entrata_dopo_avvio_il' => null, 'rispetta_dod' => null,
        ]);
    }

    /**
     * Lo Sprint ricorda di avere avuto una voce coi punti: da lì la sua unità è «punti».
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @return array<string, mixed>
     */
    private static function coiPuntiNelloSprint(array $progetto, array $voce): array
    {
        if ($voce['padre_id'] === null && $voce['sprint_id'] !== null && $voce['punti'] !== null) {
            $progetto['sprint'][$voce['sprint_id']]['ha_avuto_punti'] = true;
        }

        return $progetto;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     */
    private function pretendiScrivibiliNelloSprint(array $progetto, array $voce, array $campi): void
    {
        $sprint = $voce['sprint_id'] === null ? null : $progetto['sprint'][$voce['sprint_id']];

        if (array_key_exists('stato', $campi)) {
            if ($sprint === null) {
                throw $this->erroreCrm('stato', 'regole.stato_solo_nello_sprint', 'campo_vietato', ['attribute' => 'stato']);
            }

            if ($sprint['stato'] !== 'attivo') {
                throw new Problema('sprint_non_attivo');
            }
        }

        foreach (['dod_spuntati', 'serve_allo_obiettivo'] as $campo) {
            if (array_key_exists($campo, $campi) && ($sprint === null || $voce['padre_id'] !== null)) {
                throw $this->erroreCrm($campo, 'regole.segni_dello_sprint', 'campo_vietato', ['attribute' => $campo]);
            }
        }

        if (array_key_exists('pronta', $campi) && $sprint !== null) {
            throw $this->erroreCrm('pronta', 'regole.pronta_fuori_dallo_sprint', 'campo_vietato', ['attribute' => 'pronta']);
        }
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $prima
     * @param  array<string, mixed>  $dopo
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function scrittaNelloSprint(array $progetto, array $prima, array $dopo, array $campi): array
    {
        $stato = $campi['stato'] ?? $dopo['stato'];

        if ($prima['stato'] === 'fatto' && $stato === 'fatto') {
            $perdeIPunti = $dopo['tipo'] !== $prima['tipo'] && in_array($prima['tipo'], ['storia', 'bug'], true) && ! self::haIPunti($dopo);

            if ($dopo['punti'] !== $prima['punti'] || $perdeIPunti) {
                throw new Problema('voce_finita');
            }
        }

        $dod = array_column(self::criteriInOrdine($progetto['dod']), 'id');

        if (array_key_exists('dod_spuntati', $campi)) {
            $mandate = array_map('strtolower', array_values($campi['dod_spuntati']));

            foreach ($mandate as $i => $criterio) {
                if (! in_array($criterio, $dod, true)) {
                    throw $this->erroreCrm("dod_spuntati.{$i}", 'regole.criterio_della_dod', 'non_trovato', ['attribute' => "dod_spuntati.{$i}"]);
                }
            }

            $dopo['dod_spuntati'] = array_values(array_intersect($dod, $mandate));
        }

        if ($dopo['padre_id'] === null && $stato === 'fatto' && ($progetto['scrum'] ?? self::SCRUM_DI_PARTENZA)['dod_richiesta']) {
            $spunte = $dopo['dod_spuntati'] ?? [];
            // Chi entra in «fatto» le vuole tutte; chi c'è già non ne toglie.
            $mancano = $prima['stato'] === 'fatto' ? array_intersect(array_diff($prima['dod_spuntati'] ?? [], $spunte), $dod) : array_diff($dod, $spunte);

            if ($mancano !== []) {
                throw new Problema('dod_mancante');
            }
        }

        if (array_key_exists('serve_allo_obiettivo', $campi)) {
            $dopo['serve_allo_obiettivo'] = $campi['serve_allo_obiettivo'];
        }

        if ($stato !== $dopo['stato']) {
            $ora = now()->toImmutable()->startOfMillisecond();
            $dopo['stato'] = $stato;
            $dopo['stato_cambiato_il'] = $ora;
            $dopo['completata_il'] = $stato === 'fatto' ? $ora : null;
            $dopo['rispetta_dod'] = null;

            if ($stato === 'fatto') {
                $dopo['aspetta_voce_id'] = null;
            }
        }

        return $dopo;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @return list<string>
     */
    private static function spunteDellaVoce(array $progetto, array $voce): array
    {
        $sprint = $voce['sprint_id'] === null ? null : ($progetto['sprint'][$voce['sprint_id']] ?? null);

        if ($sprint !== null && ! self::sprintAperto($sprint)) {
            return $voce['dod_spuntati'] ?? [];
        }

        return array_values(array_intersect(array_column(self::criteriInOrdine($progetto['dod']), 'id'), $voce['dod_spuntati'] ?? []));
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     */
    private static function fermaDaGiorni(array $progetto, array $voce): ?int
    {
        $sprint = $voce['sprint_id'] === null ? null : ($progetto['sprint'][$voce['sprint_id']] ?? null);

        if (($sprint['stato'] ?? null) !== 'attivo' || ! in_array($voce['stato'], ['in_corso', 'in_revisione'], true) || $voce['stato_cambiato_il'] === null) {
            return null;
        }

        $da = CarbonImmutable::parse($voce['stato_cambiato_il']->setTimezone(self::CRM_ACQUISTI_FUSO)->toDateString());
        $giorni = (int) $da->diffInDays(CarbonImmutable::parse(self::oggiAcquistoCrm()));

        return $giorni >= 3 ? $giorni : null;
    }
}
