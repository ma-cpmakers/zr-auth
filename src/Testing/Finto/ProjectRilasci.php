<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;

/**
 * I rilasci di un progetto Scrum del backoffice finto (#4619, zr-project R-38): project.progetti.rilasci.elenca, .crea, .modifica e
 * .uscita.crea, e le regole che le voci hanno con loro (App\Project\Rilasci). Stanno nel progetto, in `rilasci`, per id. Non c'è un
 * metodo che elimina un rilascio: l'uscita non si ritira.
 */
trait ProjectRilasci
{
    /** I rilasci non eliminati di un progetto, al più. */
    private const RILASCI_PER_PROGETTO = 200;

    /**
     * @param  array<string, mixed>  $suo
     * @return list<array<string, mixed>> in ordine di data crescente, i senza data in fondo, poi per nascita
     */
    private static function rilasciInOrdineDiScrum(array $suo): array
    {
        $rilasci = array_values($suo['rilasci'] ?? []);
        usort($rilasci, fn (array $a, array $b) => [$a['data'] === null, $a['data'], $a['creata_il']->format('Y-m-d H:i:s.v'), $a['id']]
            <=> [$b['data'] === null, $b['data'], $b['creata_il']->format('Y-m-d H:i:s.v'), $b['id']]);

        return $rilasci;
    }

    /** Dove sta un rilascio nell'elenco: la data (vuota in fondo) e la nascita. */
    private static function postoDelRilascioDiScrum(array $rilascio): string
    {
        return ($rilascio['data'] ?? '').'|'.$rilascio['creata_il']->format('Y-m-d H:i:s.v');
    }

    private static function rilascioEUscitoDiScrum(array $rilascio): bool
    {
        return $rilascio['rilasciato_il'] !== null;
    }

    /** @return array<string, mixed> il rilascio di questo progetto, o 404 */
    private static function rilascioDelPercorsoDiScrum(array $suo, string $id): array
    {
        return ($suo['rilasci'] ?? [])[strtolower($id)] ?? throw new Problema('non_trovato');
    }

    /**
     * Il rilascio di un progetto, o 422 su chi lo nomina: il parametro della query, o il campo del corpo.
     *
     * @param  array<string, mixed>  $suo
     * @return array<string, mixed>
     */
    private function rilascioDelProgettoDiScrum(array $suo, string $id, bool $inQuery): array
    {
        $trovato = ($suo['rilasci'] ?? [])[strtolower($id)] ?? null;

        if ($trovato !== null) {
            return $trovato;
        }

        $detail = $this->testi->testo('regole.rilascio_del_progetto', ['attribute' => 'rilascio_id']);

        throw new Problema('dati_non_validi', [$inQuery
            ? ['detail' => $detail, 'regola' => 'non_trovato', 'parameter' => 'rilascio_id']
            : ['detail' => $detail, 'regola' => 'non_trovato', 'pointer' => '#/rilascio_id']]);
    }

    /** C'è un rilascio uscito e nessuno pianificato: è la fine del progetto (spec 07 §2). */
    private static function rilascioFinaleDiScrum(array $suo): bool
    {
        $usciti = array_filter($suo['rilasci'] ?? [], fn (array $r) => self::rilascioEUscitoDiScrum($r));

        return $usciti !== [] && count($usciti) === count($suo['rilasci']);
    }

    /**
     * Gli schemi `Rilascio` di più rilasci dello stesso progetto (Rilasci::elenco).
     *
     * @param  array<string, mixed>  $suo
     * @param  list<array<string, mixed>>  $rilasci
     * @return list<array<string, mixed>>
     */
    private static function formeDeiRilasciDiScrum(array $suo, array $rilasci): array
    {
        if ($rilasci === []) {
            return [];
        }

        $voci = [];

        foreach (self::vociVive($suo) as $voce) {
            if ($voce['padre_id'] === null && ($voce['rilascio_id'] ?? null) !== null) {
                $voci[$voce['rilascio_id']][] = $voce;
            }
        }

        $aperte = [];

        foreach ($rilasci as $rilascio) {
            if (! self::rilascioEUscitoDiScrum($rilascio)) {
                array_push($aperte, ...array_filter($voci[$rilascio['id']] ?? [], fn (array $v) => $v['stato'] !== 'fatto'));
            }
        }

        // La previsione del Product Backlog serve solo a chi ha una voce non finita fuori dagli Sprint.
        $nellaPrevisione = array_filter($aperte, fn (array $v) => $v['sprint_id'] === null) === [] ? [] : self::vociNellaPrevisioneDiScrum($suo);

        return array_map(function (array $r) use ($suo, $voci, $nellaPrevisione) {
            $sue = $voci[$r['id']] ?? [];
            $finite = array_filter($sue, fn (array $v) => $v['stato'] === 'fatto');

            return [
                'id' => $r['id'],
                'progetto_id' => $suo['id'],
                'nome' => $r['nome'],
                'data' => $r['data'],
                'note' => $r['note'],
                'stato' => self::rilascioEUscitoDiScrum($r) ? 'rilasciato' : 'pianificato',
                'rilasciato_il' => $r['rilasciato_il'] === null ? null : self::iso($r['rilasciato_il']),
                'rilasciato_giorno' => $r['rilasciato_il']?->setTimezone(self::CRM_ACQUISTI_FUSO)->toDateString(),
                'voci_n' => count($sue),
                'voci_finite' => count($finite),
                'punti' => (int) array_sum(array_column($sue, 'punti')),
                'punti_finiti' => (int) array_sum(array_column($finite, 'punti')),
                'previsione' => self::previsioneDelRilascioDiScrum($suo, $r, $sue, $nellaPrevisione),
                'creato_il' => self::iso($r['creata_il']),
                'aggiornato_il' => self::iso($r['aggiornata_il']),
            ];
        }, $rilasci);
    }

    /**
     * @param  array<string, mixed>  $suo
     * @param  array<string, mixed>  $rilascio
     * @return array<string, mixed>
     */
    private static function formaDelRilascioDiScrum(array $suo, array $rilascio): array
    {
        return self::formeDeiRilasciDiScrum($suo, [$rilascio])[0];
    }

    /**
     * Lo Sprint più lontano fra quelli delle voci non finite: quello della voce se sta in uno Sprint, altrimenti quello della previsione.
     * Una voce che nella previsione non c'è (senza stima, o senza velocità) non si prevede, e `completa` lo dice.
     *
     * @param  array<string, mixed>  $suo
     * @param  array<string, mixed>  $rilascio
     * @param  list<array<string, mixed>>  $voci  le voci di primo livello del rilascio
     * @param  array<string, array{numero: int, sprint_id: string|null, fine: string}>  $nellaPrevisione
     * @return array{sprint_numero: int|null, sprint_id: string|null, fine: string|null, completa: bool, dopo_la_data: bool|null}|null
     */
    private static function previsioneDelRilascioDiScrum(array $suo, array $rilascio, array $voci, array $nellaPrevisione): ?array
    {
        $aperte = array_filter($voci, fn (array $v) => $v['stato'] !== 'fatto');

        if (self::rilascioEUscitoDiScrum($rilascio) || $aperte === []) {
            return null;
        }

        $piuLontano = null;
        $completa = true;

        foreach ($aperte as $voce) {
            $sprint = $voce['sprint_id'] === null ? null : ($suo['sprint'][$voce['sprint_id']] ?? null);
            $dello = $voce['sprint_id'] === null ? ($nellaPrevisione[$voce['id']] ?? null) : ($sprint === null ? null : [
                'numero' => $sprint['numero'], 'sprint_id' => $sprint['id'],
                'fine' => CarbonImmutable::parse($sprint['inizio'])->addDays($sprint['durata_settimane'] * 7 - 1)->toDateString(),
            ]);

            if ($dello === null) {
                $completa = false;

                continue;
            }

            if ($piuLontano === null || $dello['numero'] > $piuLontano['numero']) {
                $piuLontano = $dello;
            }
        }

        return [
            'sprint_numero' => $piuLontano['numero'] ?? null,
            'sprint_id' => $piuLontano['sprint_id'] ?? null,
            'fine' => $piuLontano['fine'] ?? null,
            'completa' => $completa,
            'dopo_la_data' => $piuLontano === null || $rilascio['data'] === null ? null : $piuLontano['fine'] > $rilascio['data'],
        ];
    }

    /**
     * @param  array<string, mixed>  $suo
     * @return array<string, array{numero: int, sprint_id: string|null, fine: string}> voce_id => il suo Sprint
     */
    private static function vociNellaPrevisioneDiScrum(array $suo): array
    {
        $trovate = [];

        foreach (self::previsioneDelBacklogDiScrum($suo)['sprint'] as $sprint) {
            foreach ($sprint['voci'] as $voce) {
                $trovate[$voce] = ['numero' => $sprint['numero'], 'sprint_id' => $sprint['sprint_id'], 'fine' => $sprint['fine']];
            }
        }

        return $trovate;
    }

    /**
     * Una voce di primo livello di un rilascio uscito resta com'è: cambiare rilascio, uscire da «fatto», rientrare dalla Review, uscire dallo
     * Sprint e l'eliminazione sono 409 `voce_rilasciata`. Una sottoattività vale quanto la sua madre.
     *
     * @param  array<string, mixed>  $suo
     * @param  iterable<array<string, mixed>>  $voci
     */
    private static function pretendiNonRilasciateDiScrum(array $suo, iterable $voci): void
    {
        $vive = $suo['voci'];

        foreach ($voci as $voce) {
            $rilascio = $voce['padre_id'] === null ? ($voce['rilascio_id'] ?? null) : ($vive[$voce['padre_id']]['rilascio_id'] ?? null);

            if ($rilascio !== null && self::rilascioEUscitoDiScrum(($suo['rilasci'] ?? [])[$rilascio] ?? ['rilasciato_il' => null])) {
                throw new Problema('voce_rilasciata');
            }
        }
    }

    /**
     * Ciò che `voci.modifica` non permette a una voce di un rilascio uscito: un altro rilascio e un altro stato che non sia «fatto».
     *
     * @param  array<string, mixed>  $suo
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     */
    private static function pretendiCheRestiFinitaDiScrum(array $suo, array $voce, array $campi): void
    {
        $cambiaStato = isset($campi['stato']) && $campi['stato'] !== 'fatto';
        $cambiaRilascio = array_key_exists('rilascio_id', $campi) && strtolower((string) $campi['rilascio_id']) !== (string) ($voce['rilascio_id'] ?? '');

        if ($voce['padre_id'] === null && ($cambiaStato || $cambiaRilascio)) {
            self::pretendiNonRilasciateDiScrum($suo, [$voce]);
        }
    }

    /**
     * Scrive `rilascio_id` sulla voce, senza salvarla (Rilasci::collega). Solo una voce di primo livello non epica ha un rilascio: per le altre
     * `null` non scrive niente e un id è 422. Il rilascio dev'essere di questo progetto, e non uscito.
     *
     * @param  array<string, mixed>  $suo
     * @param  array<string, mixed>  $voce
     * @return array<string, mixed> la voce
     */
    private function collegaLaVoceAlRilascioDiScrum(array $suo, array $voce, ?string $rilascio): array
    {
        $nuovo = $rilascio === null ? null : strtolower($rilascio);

        if ($voce['tipo'] === 'epica' || $voce['padre_id'] !== null) {
            if ($nuovo !== null) {
                throw $this->erroreCrm('rilascio_id', 'regole.rilascio_di_primo_livello', 'valore_non_ammesso', ['attribute' => 'rilascio_id']);
            }

            return $voce;
        }

        if ($nuovo === ($voce['rilascio_id'] ?? null)) {
            return $voce;
        }

        self::pretendiNonRilasciateDiScrum($suo, [$voce]);

        if ($nuovo === null) {
            return [...$voce, 'rilascio_id' => null];
        }

        $dello = ($suo['rilasci'] ?? [])[$nuovo] ?? throw $this->erroreCrm('rilascio_id', 'regole.rilascio_del_progetto', 'non_trovato', ['attribute' => 'rilascio_id']);

        if (self::rilascioEUscitoDiScrum($dello)) {
            throw new Problema('rilascio_uscito');
        }

        return [...$voce, 'rilascio_id' => $dello['id']];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaRilasciDiScrum(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $lista = 'project.progetti.rilasci.elenca:'.$suo['id'];
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'limite' => ['sometimes', 'integer', 'between:1,'.self::LIMITE_MASSIMO],
            'cursore' => ['sometimes', 'string', function (string $attributo, mixed $valore, \Closure $fail) use ($lista) {
                if ($this->leggiPosizione($lista, ['id', 'ordine'], $valore) === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.cursore')->translate();
                }
            }],
        ]);
        $rilasci = self::rilasciInOrdineDiScrum($suo);

        if (isset($query['cursore'])) {
            $letto = $this->leggiPosizione($lista, ['id', 'ordine'], $query['cursore']);
            $trovato = array_search($letto['id'], array_column($rilasci, 'id'), true);

            // Se l'ultimo rilascio della pagina prima ha cambiato data, la pagina dopo si saltarebbe o ripeterebbe dei rilasci.
            if ($trovato === false || self::postoDelRilascioDiScrum($rilasci[$trovato]) !== $letto['ordine']) {
                throw new Problema('cursore_scaduto');
            }

            $rilasci = array_slice($rilasci, $trovato + 1);
        }

        $limite = (int) ($query['limite'] ?? self::LIMITE_PREDEFINITO);
        $pagina = array_slice($rilasci, 0, $limite);
        $ultimo = $pagina === [] ? null : $pagina[count($pagina) - 1];

        return [200, [
            'data' => self::formeDeiRilasciDiScrum($suo, $pagina),
            'successivo' => count($rilasci) > $limite && $ultimo !== null
                ? $this->firmaCursore($lista, ['id' => $ultimo['id'], 'ordine' => self::postoDelRilascioDiScrum($ultimo)]) : null,
        ]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRilascioDiScrum(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati] = $this->conIdempotenza($richiesta, 'project.progetti.rilasci.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['bail', 'required', 'string', 'max:100', new NomeScritto],
                'data' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
                'note' => ['bail', 'nullable', 'string', 'max:10000'],
            ]);

            if (count($suo['rilasci'] ?? []) >= self::RILASCI_PER_PROGETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RILASCI_PER_PROGETTO], limite: 'rilasci_per_progetto');
            }

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $suo['rilasci'][$id] = [
                'id' => $id, 'nome' => $campi['nome'], 'data' => $campi['data'] ?? null, 'note' => $campi['note'] ?? null,
                'rilasciato_il' => null, 'creata_il' => $ora, 'aggiornata_il' => $ora,
            ];
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['id' => $id]], []];
        });

        // Chi ripete la creazione rilegge il rilascio com'è adesso.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return [$stato, ['data' => self::formaDelRilascioDiScrum($suo, $suo['rilasci'][$dati['data']['id']])],
            ['Location' => "/v1/project/progetti/{$suo['id']}/rilasci/{$dati['data']['id']}"]];
    }

    /**
     * JSON Merge Patch di nome, data e note. Dopo l'uscita la data non cambia: nome e note sì.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaRilascioDiScrum(Request $richiesta, array $corpo, string $progetto, string $rilascio): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'nome' => ['bail', 'filled', 'string', 'max:100', new NomeScritto],
            'data' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            'note' => ['bail', 'nullable', 'string', 'max:10000'],
        ]);
        $uno = self::rilascioDelPercorsoDiScrum($suo, $rilascio);

        if (self::rilascioEUscitoDiScrum($uno) && array_key_exists('data', $campi) && $campi['data'] !== $uno['data']) {
            throw new Problema('rilascio_uscito');
        }

        $dopo = [...$uno, ...$campi];

        if ($dopo !== $uno) {
            $dopo['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
            $suo['rilasci'][$dopo['id']] = $dopo;
            $suo = $this->salvaProgetto($suo, $chi);
        }

        return [200, ['data' => self::formaDelRilascioDiScrum($suo, $dopo)]];
    }

    /**
     * «Rilascia»: il rilascio esce, e non si torna indietro. Vuole almeno una voce di primo livello, e tutte «fatto».
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function uscitaDelRilascioDiScrum(Request $richiesta, array $corpo, string $progetto, string $rilascio): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati] = $this->conIdempotenza($richiesta, 'project.progetti.rilasci.uscita.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto, $rilascio) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $this->testi->validaCorpo($corpo, []);
            $uno = self::rilascioDelPercorsoDiScrum($suo, $rilascio);

            if (self::rilascioEUscitoDiScrum($uno)) {
                throw new Problema('rilascio_uscito');
            }

            $voci = array_filter(self::vociVive($suo), fn (array $v) => $v['padre_id'] === null && ($v['rilascio_id'] ?? null) === $uno['id']);

            if ($voci === []) {
                throw new Problema('senza_voci');
            }

            if (array_filter($voci, fn (array $v) => $v['stato'] !== 'fatto') !== []) {
                throw new Problema('voci_non_finite');
            }

            $ora = now()->toImmutable()->startOfMillisecond();
            $suo['rilasci'][$uno['id']] = [...$uno, 'rilasciato_il' => $ora, 'aggiornata_il' => $ora];
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['id' => $uno['id']]], []];
        });

        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return [$stato, ['data' => self::formaDelRilascioDiScrum($suo, $suo['rilasci'][$dati['data']['id']])],
            ['Location' => "/v1/project/progetti/{$suo['id']}/rilasci/{$dati['data']['id']}"]];
    }
}
