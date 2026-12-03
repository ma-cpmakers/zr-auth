<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Gli Sprint di Scrum del backoffice finto (#4615, zr-project R-35): project.progetti.sprint.*. Stanno nel progetto, in `sprint`,
 * per id; «oggi» è il giorno del workspace.
 */
trait ProjectSprint
{
    private const SPRINT_PER_PROGETTO = 500;

    private const STATI_DELLO_SPRINT = ['pianificato', 'attivo', 'chiuso', 'annullato'];

    /** L'ordine dell'elenco: l'attivo, il pianificato, poi chiusi e annullati insieme. */
    private const PESO_DELLO_STATO = ['attivo' => 0, 'pianificato' => 1, 'chiuso' => 2, 'annullato' => 2];

    /**
     * Lo stato di un progetto Scrum: vale la prima condizione vera. Il vero lo salva a ogni scrittura, qui si calcola alla lettura.
     *
     * @param  array<string, mixed>  $progetto
     */
    private static function statoDelProgettoDiScrum(array $progetto): string
    {
        if ($progetto['stato'] === 'chiuso') {
            return 'chiuso';
        }

        $stati = array_column($progetto['sprint'] ?? [], 'stato');

        return match (true) {
            in_array('attivo', $stati, true) => 'sprint_in_corso',
            in_array('pianificato', $stati, true) => 'sprint_in_preparazione',
            // In chiusura porta anche un rilascio uscito senza uno pianificato (#4619).
            (in_array('chiuso', $stati, true) && in_array($progetto['scrum']['goal_stato'] ?? null, ['raggiunto', 'abbandonato'], true)) || self::rilascioFinaleDiScrum($progetto) => 'in_chiusura',
            default => 'nessuno_sprint',
        };
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaSprintDiScrum(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $query = self::query($richiesta);
        $stato = is_string($query['stato'] ?? null) ? $query['stato'] : null;
        $this->testi->validaQuery($query, ['stato' => ['sometimes', 'string', 'in:'.implode(',', self::STATI_DELLO_SPRINT)]]);
        $tutti = array_filter($suo['sprint'] ?? [], fn (array $s) => $stato === null || $s['stato'] === $stato);
        // Il cursore porta il posto in elenco, non l'id: uno Sprint che cambia stato fra due pagine non fa saltare gli altri.
        $posto = fn (array $s) => sprintf('%d-%05d', self::PESO_DELLO_STATO[$s['stato']], 99999 - $s['numero']);

        [$codice, $corpo] = $this->pagina($richiesta, 'project.progetti.sprint.elenca:'.$suo['id'].':'.$stato, 'posto',
            fn () => array_values(array_map(fn (array $s) => self::formaDelloSprintDiScrum($suo, $s) + ['posto' => $posto($s)], $tutti)),
            fn (array $forma) => [$forma['posto']],
            fn (string $dopo) => [$dopo]);
        $corpo['data'] = array_map(fn (array $forma) => array_diff_key($forma, ['posto' => true]), $corpo['data']);
        $media = self::velocitaMediaDelProgettoDiScrum($suo);

        return [$codice, $corpo + ['meta' => ['velocita_media' => $media['valore'] ?? null, 'velocita_media_unita' => $media['unita'] ?? null]]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraSprintDiScrum(Request $richiesta, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return [200, ['data' => self::formaDelloSprintDiScrum($suo, self::sprintDelProgettoDiScrum($suo, $sprint))]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaSprintDiScrum(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati] = $this->conIdempotenza($richiesta, 'project.progetti.sprint.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['bail', 'nullable', 'string', 'max:100', new NomeScritto],
                'obiettivo' => ['bail', 'nullable', 'string', 'max:1000'],
                'inizio' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
                'durata_settimane' => ['bail', 'nullable', 'integer:strict', 'in:1,2,3,4'],
            ]);
            $sprint = $suo['sprint'] ?? [];

            if (in_array('pianificato', array_column($sprint, 'stato'), true)) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => 1], limite: 'sprint_pianificati_per_progetto');
            }

            $numero = $sprint === [] ? 1 : 1 + max(array_column($sprint, 'numero'));

            if ($numero > self::SPRINT_PER_PROGETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::SPRINT_PER_PROGETTO], limite: 'sprint_per_progetto');
            }

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $suo['sprint'][$id] = [
                'id' => $id, 'numero' => $numero, 'nome' => $campi['nome'] ?? 'Sprint '.$numero, 'obiettivo' => $campi['obiettivo'] ?? null,
                'stato' => 'pianificato', 'inizio' => $campi['inizio'] ?? self::inizioDiPartenzaDelloSprintDiScrum($sprint),
                'durata_settimane' => $campi['durata_settimane'] ?? ($suo['scrum']['durata_sprint'] ?? null) ?? 2,
                'avviato_il' => null, 'chiuso_il' => null, 'annullato_il' => null, 'obiettivo_raggiunto' => null, 'disponibilita' => [],
                'impegno_avvio' => null, 'voci_avvio' => null, 'velocita' => null, 'velocita_unita' => null, 'pianificate' => null,
                'completate' => null, 'non_completate' => null, 'non_completate_elenco' => [], 'creata_il' => $ora, 'aggiornata_il' => $ora,
            ];
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['id' => $id]], []];
        });

        // Chi ripete la creazione rilegge lo Sprint com'è adesso.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $sprint = self::sprintDelProgettoDiScrum($suo, $dati['data']['id']);

        return [$stato, ['data' => self::formaDelloSprintDiScrum($suo, $sprint)], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$sprint['id']}"]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaSprintDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'nome' => ['bail', 'filled', 'string', 'max:100', new NomeScritto],
            'obiettivo' => ['bail', 'nullable', 'string', 'max:1000'],
            'inizio' => ['bail', 'filled', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'durata_settimane' => ['bail', 'filled', 'integer:strict', 'in:1,2,3,4'],
            'obiettivo_raggiunto' => ['bail', 'nullable', 'boolean:strict'],
        ]);
        $uno = self::sprintDelProgettoDiScrum($suo, $sprint);
        $this->pretendiSprintScrivibileDiScrum($uno, $campi);
        $dopo = [...$uno, ...$campi];

        if ($dopo['durata_settimane'] !== $uno['durata_settimane']) {
            // I giorni oltre il nuovo massimo si tagliano: se la durata risale non tornano.
            $dopo['disponibilita'] = array_map(fn (int $giorni) => min($giorni, $dopo['durata_settimane'] * 5), $dopo['disponibilita']);
        }

        return $this->salvaLoSprintDiScrum($suo, $uno, $dopo, $chi);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaDisponibilitaDelloSprintDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->testi->validaCorpo($corpo, [
            'disponibilita' => ['bail', 'present', 'array', 'list', 'max:100'],
            'disponibilita.*' => ['bail', 'required', 'array:utente_id,giorni'],
            'disponibilita.*.utente_id' => ['bail', 'required', 'string', 'max:64'],
            'disponibilita.*.giorni' => ['bail', 'present', 'integer:strict', 'min:0'],
        ]);
        $uno = self::sprintDelProgettoDiScrum($suo, $sprint);

        if (! in_array($uno['stato'], ['pianificato', 'attivo'], true)) {
            throw new Problema('sprint_chiuso');
        }

        $developer = array_flip(self::developerDelProgettoDiScrum($suo));
        $righe = [];

        foreach ($campi['disponibilita'] as $i => $riga) {
            $utente = strtolower($riga['utente_id']);

            if (! isset($developer[$utente]) || isset($righe[$utente])) {
                throw $this->erroreCrm("disponibilita.{$i}.utente_id", 'regole.developer_del_progetto', 'non_trovato', ['attribute' => "disponibilita.{$i}.utente_id"]);
            }

            if ($riga['giorni'] > $uno['durata_settimane'] * 5) {
                throw $this->erroreCrm("disponibilita.{$i}.giorni", 'validation.max.numeric', 'fuori_intervallo', ['attribute' => "disponibilita.{$i}.giorni", 'max' => $uno['durata_settimane'] * 5]);
            }

            $righe[$utente] = $riga['giorni'];
        }

        return $this->salvaLoSprintDiScrum($suo, $uno, [...$uno, 'disponibilita' => [...$uno['disponibilita'], ...$righe]], $chi);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function avviaSprintDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati] = $this->conIdempotenza($richiesta, 'project.progetti.sprint.avvio.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto, $sprint) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $this->testi->validaCorpo($corpo, []);
            $uno = self::sprintDelProgettoDiScrum($suo, $sprint);

            if ($uno['stato'] !== 'pianificato') {
                throw new Problema('sprint_non_pianificato');
            }

            if (array_filter($suo['sprint'], fn (array $s) => $s['stato'] === 'attivo') !== []) {
                throw new Problema('sprint_attivo');
            }

            $voci = array_filter(self::vociVive($suo), fn (array $v) => $v['sprint_id'] === $uno['id'] && $v['padre_id'] === null);

            if ($voci === []) {
                throw new Problema('sprint_vuoto');
            }

            if (($suo['scrum'] ?? self::SCRUM_DI_PARTENZA)['obiettivo_richiesto'] && preg_match('/[^\s\p{Z}\p{C}]/u', (string) $uno['obiettivo']) !== 1) {
                throw new Problema('obiettivo_mancante');
            }

            $this->salvaLoSprintDiScrum($suo, $uno, [
                ...$uno, 'stato' => 'attivo', 'inizio' => self::oggiAcquistoCrm(), 'avviato_il' => now()->toImmutable()->startOfMillisecond(),
                'impegno_avvio' => (int) array_sum(array_column($voci, 'punti')), 'voci_avvio' => count($voci),
            ], $chi);

            return [201, ['data' => ['id' => $uno['id']]], []];
        });

        // Chi ripete l'avvio rilegge lo Sprint com'è adesso.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $uno = self::sprintDelProgettoDiScrum($suo, $dati['data']['id']);

        return [$stato, ['data' => self::formaDelloSprintDiScrum($suo, $uno)], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}"]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function chiudiSprintDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        return $this->finitoLoSprintDiScrum($richiesta, 'project.progetti.sprint.chiusura.crea', $corpo, $progetto, function (array $suo, array $chi) use ($corpo, $sprint): array {
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'voci' => ['bail', 'present', 'array', 'list', 'max:'.self::VOCI_PER_SPRINT_DI_SCRUM],
                'voci.*' => ['bail', 'required', 'array:id,destinazione'],
                'voci.*.id' => ['bail', 'required', 'string', 'max:64'],
                'voci.*.destinazione' => ['bail', 'required', 'string', 'in:backlog,sprint_dopo'],
                'obiettivo_raggiunto' => ['bail', 'nullable', 'boolean:strict'],
            ]);
            $uno = self::sprintAttivoDiScrum($suo, $sprint);
            $dopo = array_values(array_filter($suo['sprint'], fn (array $s) => $s['stato'] === 'pianificato'))[0] ?? null;
            $voci = self::vociDelloSprintDiScrum($suo, $uno['id']);
            $aperte = array_filter($voci, fn (array $v) => $v['stato'] !== 'fatto');
            $destinazioni = [];

            foreach ($campi['voci'] as $i => $riga) {
                $id = strtolower($riga['id']);

                if (! isset($aperte[$id]) || isset($destinazioni[$id])) {
                    throw $this->erroreCrm("voci.{$i}.id", 'regole.voce_aperta_dello_sprint', 'non_trovato', ['attribute' => "voci.{$i}.id"]);
                }

                if ($riga['destinazione'] === 'sprint_dopo' && $dopo === null) {
                    throw $this->erroreCrm("voci.{$i}.destinazione", 'regole.senza_sprint_dopo', 'valore_non_ammesso', ['attribute' => "voci.{$i}.destinazione"]);
                }

                $destinazioni[$id] = $riga['destinazione'];
            }

            if (count($destinazioni) !== count($aperte)) {
                throw $this->erroreCrm('voci', 'regole.voci_aperte_dello_sprint', 'obbligatorio', ['attribute' => 'voci']);
            }

            $verso = fn (string $dove) => array_map(fn (string $id) => $aperte[$id], array_keys($destinazioni, $dove, true));

            if ($dopo !== null && $verso('sprint_dopo') !== [] && count(self::vociDelloSprintDiScrum($suo, $dopo['id'])) + count($verso('sprint_dopo')) > self::VOCI_PER_SPRINT_DI_SCRUM) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::VOCI_PER_SPRINT_DI_SCRUM], limite: 'voci_per_sprint_di_scrum');
            }

            $finite = array_filter($voci, fn (array $v) => $v['stato'] === 'fatto');
            $unita = array_filter($finite, fn (array $v) => $v['punti'] !== null) !== [] ? 'punti' : 'voci';
            $valore = fn (array $quali) => $unita === 'punti' ? (int) array_sum(array_column($quali, 'punti')) : count($quali);
            $velocita = $valore($finite);
            $nonCompletate = $valore($aperte);
            $disponibilita = self::giorniDelloSprintDiScrum($suo, $uno);
            // Sulle voci che restano, le spunte di adesso: quelle di un criterio già tolto non ci sono più.
            $dod = array_column(self::criteriInOrdine($suo['dod']), 'id');

            foreach ($finite as $voce) {
                if ($voce['dod_spuntati'] !== null) {
                    $restano = array_values(array_intersect($dod, $voce['dod_spuntati']));

                    if ($restano !== $voce['dod_spuntati']) {
                        $suo = self::conLaVoce($suo, [...$voce, 'dod_spuntati' => $restano]);
                    }
                }
            }

            $suo = self::vociFuoriDalloSprint($suo, $verso('backlog'), null);

            if ($dopo !== null) {
                $suo = self::vociFuoriDalloSprint($suo, $verso('sprint_dopo'), $dopo);
            }

            return [$suo, $uno, [
                ...$uno, 'stato' => 'chiuso', 'chiuso_il' => now()->toImmutable()->startOfMillisecond(),
                'obiettivo_raggiunto' => $campi['obiettivo_raggiunto'] ?? null, 'velocita' => $velocita, 'velocita_unita' => $unita,
                'completate' => $velocita, 'non_completate' => $nonCompletate, 'pianificate' => $velocita + $nonCompletate,
                'disponibilita' => $disponibilita,
                'non_completate_elenco' => array_map(fn (string $id) => [
                    'voce_id' => $id, 'punti' => $aperte[$id]['punti'], 'destinazione' => $destinazioni[$id], 'per_dod' => false,
                ], array_keys($destinazioni)),
            ]];
        }, $sprint);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function annullaSprintDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        return $this->finitoLoSprintDiScrum($richiesta, 'project.progetti.sprint.annullamento.crea', $corpo, $progetto, function (array $suo, array $chi) use ($corpo, $sprint): array {
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $this->testi->validaCorpo($corpo, []);
            self::pretendiLaResponsabilitaDiScrum($suo, $chi, ['product_owner']);
            $uno = self::sprintAttivoDiScrum($suo, $sprint);
            // Le voci di un rilascio uscito restano finite nel loro Sprint: annullarlo le toglierebbe da «fatto».
            self::pretendiNonRilasciateDiScrum($suo, self::vociDelloSprintDiScrum($suo, $uno['id']));
            $disponibilita = self::giorniDelloSprintDiScrum($suo, $uno);
            $suo = self::vociFuoriDalloSprint($suo, array_values(self::vociDelloSprintDiScrum($suo, $uno['id'])), null);

            return [$suo, $uno, [...$uno, 'stato' => 'annullato', 'annullato_il' => now()->toImmutable()->startOfMillisecond(), 'disponibilita' => $disponibilita]];
        }, $sprint);
    }

    /**
     * La chiusura e l'annullamento: con l'Idempotency-Key, e chi ripete rilegge lo Sprint com'è adesso.
     *
     * @param  array<array-key, mixed>  $corpo
     * @param  \Closure(array<string, mixed>, array<string, string>): array{array<string, mixed>, array<string, mixed>, array<string, mixed>}  $fine
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function finitoLoSprintDiScrum(Request $richiesta, string $metodo, array $corpo, string $progetto, \Closure $fine, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        [$stato, $dati] = $this->conIdempotenza($richiesta, $metodo, $chi, $corpo, function () use ($chi, $progetto, $fine) {
            [$suo, $prima, $dopo] = $fine($this->progettoScrum($chi['workspace'], $progetto), $chi);
            $this->salvaLoSprintDiScrum($suo, $prima, $dopo, $chi);

            return [201, ['data' => ['id' => $dopo['id']]], []];
        });

        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $uno = self::sprintDelProgettoDiScrum($suo, $dati['data']['id']);

        return [$stato, ['data' => self::formaDelloSprintDiScrum($suo, $uno)], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}"]];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed> lo Sprint attivo del percorso, o 409
     */
    private static function sprintAttivoDiScrum(array $progetto, string $id): array
    {
        $sprint = self::sprintDelProgettoDiScrum($progetto, $id);

        return $sprint['stato'] === 'attivo' ? $sprint : throw new Problema('sprint_non_attivo');
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>> le voci di primo livello dello Sprint, per id e nel loro ordine
     */
    private static function vociDelloSprintDiScrum(array $progetto, string $sprint): array
    {
        return array_column(self::vociInOrdine(array_filter(self::vociVive($progetto), fn (array $v) => $v['sprint_id'] === $sprint && $v['padre_id'] === null)), null, 'id');
    }

    /**
     * Le voci lasciano il loro Sprint, per la cima del Product Backlog o per il fondo di quello d'arrivo; le sottoattività le
     * seguono.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<array<string, mixed>>  $voci
     * @param  array<string, mixed>|null  $arrivo
     * @return array<string, mixed>
     */
    private static function vociFuoriDalloSprint(array $progetto, array $voci, ?array $arrivo): array
    {
        if ($voci === []) {
            return $progetto;
        }

        $altre = array_column($arrivo === null ? self::backlogDelProgetto($progetto) : array_values(self::vociDelloSprintDiScrum($progetto, $arrivo['id'])), 'id');
        [$progetto, $messe] = self::messeNelBacklog($progetto, $altre, $arrivo === null ? 0 : count($altre), $voci);
        $ids = array_column($voci, 'id');
        $sotto = array_filter(self::vociVive($progetto), fn (array $v) => in_array($v['padre_id'], $ids, true));

        foreach ([...$messe, ...array_values($sotto)] as $voce) {
            $voce = $arrivo === null ? self::toltaDalloSprint($voce) : self::portataNelloSprint($voce, $arrivo);
            $progetto = self::coiPuntiNelloSprint(self::conLaVoce($progetto, $voce), $voce);
        }

        return $progetto;
    }

    /**
     * Scrive lo Sprint solo se qualcosa cambia.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $prima
     * @param  array<string, mixed>  $dopo
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array{int, array<string, mixed>}
     */
    private function salvaLoSprintDiScrum(array $progetto, array $prima, array $dopo, array $chi): array
    {
        if ($dopo !== $prima) {
            $dopo['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
            $progetto['sprint'][$dopo['id']] = $dopo;
            $progetto = $this->salvaProgetto($progetto, $chi);
        }

        return [200, ['data' => self::formaDelloSprintDiScrum($progetto, $dopo)]];
    }

    /**
     * @param  array<string, mixed>  $sprint
     * @param  array<string, mixed>  $campi
     */
    private function pretendiSprintScrivibileDiScrum(array $sprint, array $campi): void
    {
        if (in_array($sprint['stato'], ['pianificato', 'attivo'], true)) {
            if (array_key_exists('obiettivo_raggiunto', $campi)) {
                throw $this->erroreCrm('obiettivo_raggiunto', 'regole.obiettivo_raggiunto_dello_sprint', 'campo_vietato', ['attribute' => 'obiettivo_raggiunto']);
            }

            if ($sprint['stato'] === 'pianificato') {
                return;
            }

            foreach (['obiettivo', 'inizio', 'durata_settimane'] as $campo) {
                if (array_key_exists($campo, $campi) && $campi[$campo] !== $sprint[$campo]) {
                    throw new Problema('sprint_attivo');
                }
            }

            return;
        }

        if ($sprint['stato'] === 'annullato' || array_diff_key($campi, ['obiettivo_raggiunto' => true]) !== []) {
            throw new Problema('sprint_chiuso');
        }
    }

    /** @return array<string, mixed> lo Sprint del progetto, o 404 */
    private static function sprintDelProgettoDiScrum(array $progetto, string $id): array
    {
        return $progetto['sprint'][strtolower($id)] ?? throw new Problema('non_trovato');
    }

    /** @param array<string, array<string, mixed>> $sprint */
    private static function inizioDiPartenzaDelloSprintDiScrum(array $sprint): string
    {
        $oggi = self::oggiAcquistoCrm();
        $suoi = array_filter($sprint, fn (array $s) => $s['stato'] !== 'annullato');

        if ($suoi === []) {
            return $oggi;
        }

        usort($suoi, fn (array $a, array $b) => $b['numero'] <=> $a['numero']);

        return max($oggi, CarbonImmutable::parse($suoi[0]['inizio'])->addDays($suoi[0]['durata_settimane'] * 7)->toDateString());
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<string>
     */
    private static function developerDelProgettoDiScrum(array $progetto): array
    {
        $ids = array_unique(array_column(array_filter($progetto['nomine'], fn (array $n) => $n['funzione'] === 'developer' && $n['campo'] === 'utente_id'), 'valore'));
        sort($ids);

        return array_values($ids);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array{valore: int, unita: string}|null
     */
    private static function velocitaMediaDelProgettoDiScrum(array $progetto): ?array
    {
        [$suoi, $unita] = self::ultimeVelocitaDiScrum($progetto);

        return $unita === null ? null : ['valore' => intdiv(2 * (int) array_sum($suoi) + count($suoi), 2 * count($suoi)), 'unita' => $unita];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<array<string, mixed>> gli Sprint chiusi, dall'ultimo
     */
    private static function sprintChiusiDiScrum(array $progetto): array
    {
        $chiusi = array_values(array_filter($progetto['sprint'] ?? [], fn (array $s) => $s['stato'] === 'chiuso'));
        usort($chiusi, fn (array $a, array $b) => [$b['chiuso_il'], $b['numero']] <=> [$a['chiuso_il'], $a['numero']]);

        return $chiusi;
    }

    /**
     * Velocità media, Sprint attivo e Sprint chiusi sul progetto; fuori da Scrum `null`.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private static function sprintSulProgettoDiScrum(array $progetto): array
    {
        if ($progetto['tipo'] !== 'scrum') {
            return ['velocita_media' => null, 'sprint_attivo' => null, 'sprint_chiusi_n' => null];
        }

        $attivo = array_values(array_filter($progetto['sprint'] ?? [], fn (array $s) => $s['stato'] === 'attivo'))[0] ?? null;
        [$corrente, $totali] = $attivo === null ? [null, null] : self::giornataDelloSprintDiScrum($attivo);

        return [
            'velocita_media' => self::velocitaMediaDelProgettoDiScrum($progetto),
            'sprint_attivo' => $attivo === null ? null : [
                'id' => $attivo['id'], 'numero' => $attivo['numero'], 'nome' => $attivo['nome'], 'obiettivo' => $attivo['obiettivo'],
                'giorno_corrente' => $corrente, 'giorni_totali' => $totali,
            ],
            'sprint_chiusi_n' => count(self::sprintChiusiDiScrum($progetto)),
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array{list<int>, string|null} le velocità su cui si fa la media, e la loro unità
     */
    private static function ultimeVelocitaDiScrum(array $progetto): array
    {
        $chiusi = self::sprintChiusiDiScrum($progetto);

        if ($chiusi === []) {
            return [[], null];
        }

        $unita = $chiusi[0]['velocita_unita'];
        $suoi = array_slice(array_values(array_filter($chiusi, fn (array $s) => $s['velocita_unita'] === $unita)), 0, 3);

        return [array_column($suoi, 'velocita'), $unita];
    }

    /**
     * Una riga per ogni Developer: i giorni scritti, o tutti. Chiuso e annullato hanno le sole righe di allora.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $sprint
     * @return array<string, int>
     */
    private static function giorniDelloSprintDiScrum(array $progetto, array $sprint): array
    {
        if (! in_array($sprint['stato'], ['pianificato', 'attivo'], true)) {
            return $sprint['disponibilita'];
        }

        $pieni = $sprint['durata_settimane'] * 5;
        $giorni = [];

        foreach (self::developerDelProgettoDiScrum($progetto) as $utente) {
            $giorni[$utente] = min($sprint['disponibilita'][$utente] ?? $pieni, $pieni);
        }

        return $giorni;
    }

    /**
     * @param  array<string, mixed>  $sprint
     * @return array{int, int}|array{null, null} il giorno dello Sprint attivo e quanti sono
     */
    private static function giornataDelloSprintDiScrum(array $sprint): array
    {
        if ($sprint['stato'] !== 'attivo') {
            return [null, null];
        }

        $totali = $sprint['durata_settimane'] * 7;
        $passati = (int) CarbonImmutable::parse($sprint['inizio'])->diffInDays(CarbonImmutable::parse(self::oggiAcquistoCrm()));

        return [max(1, min($totali, $passati + 1)), $totali];
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $voci
     * @return array<string, array{voci: int, punti: int}>
     */
    private static function perStatoDelloSprintDiScrum(array $voci): array
    {
        $per = [];

        foreach (['da_fare', 'in_corso', 'in_revisione', 'fatto'] as $stato) {
            $sue = array_filter($voci, fn (array $v) => $v['stato'] === $stato);
            $per[$stato] = ['voci' => count($sue), 'punti' => (int) array_sum(array_column($sue, 'punti'))];
        }

        return $per;
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $voci
     * @return array{voci: int, fatte: int, punti: int, punti_fatti: int}
     */
    private static function obiettivoVociDelloSprintDiScrum(array $voci): array
    {
        $segnate = array_filter($voci, fn (array $v) => $v['serve_allo_obiettivo']);
        $fatte = array_filter($segnate, fn (array $v) => $v['stato'] === 'fatto');

        return [
            'voci' => count($segnate), 'fatte' => count($fatte),
            'punti' => (int) array_sum(array_column($segnate, 'punti')), 'punti_fatti' => (int) array_sum(array_column($fatte, 'punti')),
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $sprint
     * @return array<string, mixed> lo schema `SprintDiScrum`
     */
    private static function formaDelloSprintDiScrum(array $progetto, array $sprint): array
    {
        $voci = array_filter(self::vociVive($progetto), fn (array $v) => $v['sprint_id'] === $sprint['id'] && $v['padre_id'] === null);
        $aperto = in_array($sprint['stato'], ['pianificato', 'attivo'], true);
        $chiuso = $sprint['stato'] === 'chiuso';
        // L'unità guarda anche chi c'è stato (nel vero, il registro dei movimenti).
        $coiPunti = ($sprint['ha_avuto_punti'] ?? false) || array_filter($voci, fn (array $v) => $v['punti'] !== null) !== [];
        $unita = $chiuso ? $sprint['velocita_unita'] : ($coiPunti ? 'punti' : 'voci');
        $pieni = $sprint['durata_settimane'] * 5;
        $giorni = self::giorniDelloSprintDiScrum($progetto, $sprint);

        $media = self::velocitaMediaDelProgettoDiScrum($progetto);
        $capacita = match (true) {
            ! $aperto || $media === null || $media['unita'] !== $unita => null,
            $giorni === [] => $media['valore'],
            default => intdiv($media['valore'] * array_sum($giorni), $pieni * count($giorni)),
        };
        $inizio = CarbonImmutable::parse($sprint['inizio']);
        [$corrente, $totali] = self::giornataDelloSprintDiScrum($sprint);
        $attivo = $sprint['stato'] === 'attivo';
        $ora = fn (?CarbonImmutable $il) => $il === null ? null : self::iso($il);

        return [
            'id' => $sprint['id'], 'progetto_id' => $progetto['id'], 'numero' => $sprint['numero'], 'nome' => $sprint['nome'],
            'obiettivo' => $sprint['obiettivo'], 'stato' => $sprint['stato'], 'inizio' => $sprint['inizio'],
            'fine' => $inizio->addDays($sprint['durata_settimane'] * 7 - 1)->toDateString(), 'durata_settimane' => $sprint['durata_settimane'],
            'avviato_il' => $ora($sprint['avviato_il']), 'chiuso_il' => $ora($sprint['chiuso_il']), 'annullato_il' => $ora($sprint['annullato_il']),
            'obiettivo_raggiunto' => $sprint['obiettivo_raggiunto'], 'unita' => $unita,
            'impegno' => match (true) {
                $chiuso => $sprint['pianificate'],
                ! $aperto => null,
                $unita === 'punti' => (int) array_sum(array_column($voci, 'punti')),
                default => count($voci),
            },
            'impegno_avvio' => $unita === 'punti' ? $sprint['impegno_avvio'] : $sprint['voci_avvio'], 'voci_avvio' => $sprint['voci_avvio'], 'capacita' => $capacita, 'giorni_pieni' => $pieni,
            'giorno_corrente' => $corrente,
            'giorni_totali' => $totali,
            'disponibilita' => array_map(fn (string $utente, int $n) => ['utente_id' => $utente, 'giorni' => $n], array_keys($giorni), array_values($giorni)),
            'velocita' => $sprint['velocita'], 'velocita_unita' => $sprint['velocita_unita'], 'pianificate' => $sprint['pianificate'],
            'completate' => $sprint['completate'], 'non_completate' => $sprint['non_completate'], 'non_completate_elenco' => $sprint['non_completate_elenco'],
            'per_stato' => $aperto ? self::perStatoDelloSprintDiScrum($voci) : null,
            'obiettivo_voci' => $aperto ? self::obiettivoVociDelloSprintDiScrum($voci) : null,
            'scaduto' => $attivo && self::oggiAcquistoCrm() > $inizio->addDays($sprint['durata_settimane'] * 7 - 1)->toDateString(),
            'creata_il' => self::iso($sprint['creata_il']), 'aggiornata_il' => self::iso($sprint['aggiornata_il']),
        ];
    }
}
