<?php

namespace Zeiras\Auth\Testing\Finto;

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

        foreach (['tipo', 'epica_id', 'padre_id', 'assegnatario_id', 'backlog', 'pronta', 'senza_stima'] as $campo) {
            if (is_string($query[$campo] ?? null)) {
                $filtri[$campo] = in_array($campo, ['backlog', 'pronta', 'senza_stima'], true) ? $query[$campo] === 'true' : $query[$campo];
            }
        }

        $siNo = ['sometimes', 'string', 'in:true,false'];

        return $this->paginaDiVoci($richiesta, 'project.progetti.voci.elenca', $suo, $query, $backlog, fn () => $filtri, [
            'q' => ['prohibited'],
            'tipo' => ['sometimes', 'string', 'in:'.implode(',', self::TIPI_DI_VOCE)],
            'epica_id' => ['sometimes', 'string', 'max:64'],
            'padre_id' => ['sometimes', 'string', 'max:64'],
            'assegnatario_id' => ['sometimes', 'string', 'max:64'],
            'backlog' => ['sometimes', 'string', 'in:true'],
            'pronta' => $siNo,
            'senza_stima' => $siNo,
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

        return $this->paginaDiVoci($richiesta, 'project.progetti.voci.ricerca.crea', $suo, Testi::pulisci($corpo), ($corpo['backlog'] ?? null) === true, fn () => $this->testi->validaCorpo($corpo, [
            'q' => ['bail', 'required', 'string', 'max:300'],
            'tipo' => ['bail', 'filled', 'string', Rule::in(self::TIPI_DI_VOCE)],
            'epica_id' => ['bail', 'filled', 'string', 'max:64'],
            'padre_id' => ['bail', 'filled', 'string', 'max:64'],
            'assegnatario_id' => ['bail', 'filled', 'string', 'max:64'],
            'backlog' => ['bail', 'filled', 'boolean:strict', 'in:1'],
            'pronta' => ['bail', 'filled', 'boolean:strict'],
            'senza_stima' => ['bail', 'filled', 'boolean:strict'],
        ]), []);
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function mostraVoce(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return self::rispostaDellaVoce($suo, self::voceDelProgetto($suo, $voce)['id']);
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
            }

            // In una creazione `null` vale come un campo che non c'è.
            $voce = $this->conICampi($suo, $chi, $tutte, $voce, array_filter(array_diff_key($campi, ['tipo' => 1, 'padre_id' => 1]), fn (mixed $valore) => $valore !== null));
            $voce['numero'] = self::numeroDellaVoceNuova($suo);
            $voce['ordine'] = self::PASSO_DEL_BACKLOG + ($tutte === [] ? 0 : max(array_column($tutte, 'ordine')));
            $suo['voci'][$voce['id']] = $voce;
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['id' => $voce['id']]], []];
        });

        // Chi ripete la creazione rilegge la voce com'è adesso, e 404 se non c'è più.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $id = self::voceDelProgetto($suo, $dati['data']['id'])['id'];
        [, $corpoDellaVoce, $intestazioni] = self::rispostaDellaVoce($suo, $id);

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
        ]);
        $sua = self::voceDelProgetto($suo, $voce);

        if ($se !== null && ! self::trovaEtagCrm($se, self::rispostaDellaVoce($suo, $sua['id'])[2]['ETag'], false)) {
            throw new Problema('precondizione_fallita');
        }

        $dopo = $this->conICampi($suo, $chi, self::vociVive($suo), $sua, $campi);

        if ($dopo !== $sua) {
            $suo = self::conLaVoce($suo, $dopo);
            $this->salvaProgetto($suo, $chi);
        }

        return self::rispostaDellaVoce($suo, $sua['id']);
    }

    /** @return array{int, null} */
    private function eliminaVoce(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $this->salvaProgetto(self::senzaLeVoci($suo, [self::voceDelProgetto($suo, $voce)['id']]), $chi);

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
        $campi = $this->testi->validaCorpo($corpo, [
            ...self::regoleDelleVociScelte(),
            'prima_di_id' => ['bail', 'required_without:posto', 'prohibits:posto', 'string', 'max:64'],
            'posto' => ['bail', 'required_without:prima_di_id', 'string', Rule::in(['cima', 'fondo'])],
        ]);

        if (($suo['scrum'] ?? self::SCRUM_DI_PARTENZA)['ordine_solo_po']) {
            self::pretendiLaResponsabilitaDiScrum($suo, $chi, ['product_owner']);
        }

        $backlog = array_column(self::backlogDelProgetto($suo), null, 'id');
        $scelte = $this->vociScelte($backlog, $campi['voci'], 'regole.voce_del_backlog');
        $sceltiId = array_column($scelte, 'id');
        $altre = array_values(array_diff(array_keys($backlog), $sceltiId));
        $indice = ($campi['posto'] ?? null) === 'cima' ? 0 : count($altre);

        if (isset($campi['prima_di_id'])) {
            $trovata = array_search(strtolower($campi['prima_di_id']), $altre, true);
            $indice = $trovata !== false ? $trovata : throw $this->erroreCrm('prima_di_id', 'regole.voce_del_backlog', 'non_trovato', ['attribute' => 'prima_di_id']);
        }

        // Chi è già al suo posto non si riscrive.
        if ([...array_slice($altre, 0, $indice), ...$sceltiId, ...array_slice($altre, $indice)] === array_keys($backlog)) {
            return [204, null];
        }

        [$suo, $messe] = self::messeNelBacklog($suo, $altre, $indice, $scelte);

        foreach ($messe as $voce) {
            if ($voce !== $backlog[$voce['id']]) {
                $suo = self::conLaVoce($suo, array_replace($suo['voci'][$voce['id']], ['ordine' => $voce['ordine']]));
            }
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

        foreach ($this->vociScelte($tutte, $campi['voci']) as $i => $voce) {
            $dopo = $voce;

            if (array_key_exists('punti', $nuovo)) {
                if (! self::haIPunti($voce)) {
                    throw $this->erroreCrm("voci.{$i}", 'regole.punti_solo_di_storia_e_bug', 'valore_non_ammesso', ['attribute' => "voci.{$i}"]);
                }

                if ($nuovo['punti'] !== $voce['punti']) {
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
                $suo = self::conLaVoce($suo, $voce);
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
        $this->salvaProgetto(self::senzaLeVoci($suo, array_column($this->vociScelte(self::vociVive($suo), $campi['voci']), 'id')), $chi);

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
    private function paginaDiVoci(Request $richiesta, string $metodo, array $progetto, array $parametri, bool $backlog, Closure $filtri, array $regole): array
    {
        $scelti = [];

        foreach (['q', 'tipo', 'epica_id', 'padre_id', 'assegnatario_id', 'backlog', 'pronta', 'senza_stima'] as $campo) {
            if (isset($parametri[$campo])) {
                $scelti[$campo] = $parametri[$campo];
            }
        }

        $posizione = fn (int $valore, string $id) => [sprintf('%020d', 1_000_000_000_000 + $valore), $id];
        $chiave = $backlog ? 'ordine' : 'numero';

        [$stato, $dati] = $this->pagina($richiesta, $metodo.':'.$progetto['id'].':'.json_encode($scelti, JSON_INVALID_UTF8_SUBSTITUTE), 'segnaposto',
            function () use ($filtri, $progetto, $backlog) {
                $letti = $filtri();
                $posti = self::postiDelBacklog($progetto);

                return array_values(array_map(
                    fn (array $voce) => self::formaDellaVoceScrum($progetto, $voce, $posti) + ['segnaposto' => $voce['id'].($backlog ? '/'.$voce['ordine'] : '')],
                    array_filter($backlog ? self::backlogDelProgetto($progetto) : self::vociVive($progetto),
                        fn (array $voce) => self::passaIFiltri($progetto, $voce, $letti)),
                ));
            },
            fn (array $forma) => $posizione($progetto['voci'][$forma['id']][$chiave], $forma['id']),
            function (string $segnaposto) use ($progetto, $posizione, $chiave, $backlog) {
                [$id, $ordine] = explode('/', $segnaposto) + [1 => null];

                if ($backlog && ((string) (array_column(self::backlogDelProgetto($progetto), 'ordine', 'id')[$id] ?? '') !== $ordine)) {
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
            'scadenza' => null, 'aspetta_voce_id' => null, 'criteri' => [], 'creata_il' => $ora, 'aggiornata_il' => $ora, 'eliminata' => false,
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
     * @return array<string, mixed> lo schema `VoceScrum`
     */
    private static function formaDellaVoceScrum(array $progetto, array $voce, array $posti): array
    {
        $vive = self::vociVive($progetto);
        $sotto = array_filter($vive, fn (array $v) => $v['padre_id'] === $voce['id']);
        $figlie = $voce['tipo'] === 'epica' ? array_filter($vive, fn (array $v) => $v['epica_id'] === $voce['id']) : null;
        $finite = $figlie === null ? null : array_filter($figlie, fn (array $v) => $v['stato'] === 'fatto');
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
            'sottoattivita_n' => count($sotto),
            'sottoattivita_fatte' => $fatte($sotto),
            'figlie_n' => $figlie === null ? null : count($figlie),
            'figlie_finite' => $finite === null ? null : count($finite),
            'punti_figlie' => $figlie === null ? null : (int) array_sum(array_column($figlie, 'punti')),
            'punti_figlie_finiti' => $finite === null ? null : (int) array_sum(array_column($finite, 'punti')),
            'creata_il' => self::iso($voce['creata_il']),
            'aggiornata_il' => self::iso($voce['aggiornata_il']),
        ];
    }

    /**
     * La voce com'è adesso, col suo ETag: il posto non c'entra, lo sposta anche chi muove le altre.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private static function rispostaDellaVoce(array $progetto, string $id): array
    {
        $forma = self::formaDellaVoceScrum($progetto, $progetto['voci'][$id], self::postiDelBacklog($progetto));

        return [200, ['data' => $forma], ['ETag' => '"'.hash('xxh128', (string) json_encode(array_diff_key($forma, ['posizione' => true]))).'"']];
    }
}
