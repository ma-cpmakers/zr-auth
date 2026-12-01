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

    /** @return array{int, array<string, mixed>} */
    private function elencaSprintDiScrum(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $query = self::query($richiesta);
        $stato = is_string($query['stato'] ?? null) ? $query['stato'] : null;
        $this->testi->validaQuery($query, ['stato' => ['sometimes', 'string', 'in:'.implode(',', self::STATI_DELLO_SPRINT)]]);
        $tutti = array_filter($suo['sprint'] ?? [], fn (array $s) => $stato === null || $s['stato'] === $stato);
        $posizione = fn (array $s) => [sprintf('%d-%05d', self::PESO_DELLO_STATO[$s['stato']], 99999 - $s['numero']), $s['id']];
        usort($tutti, fn (array $a, array $b) => $posizione($a) <=> $posizione($b));
        $per = array_column($tutti, null, 'id');

        [$codice, $corpo] = $this->pagina($richiesta, 'project.progetti.sprint.elenca:'.$suo['id'].':'.$stato, 'id',
            fn () => array_map(fn (array $s) => self::formaDelloSprintDiScrum($suo, $s), $tutti),
            fn (array $forma) => $posizione($per[$forma['id']]),
            fn (string $id) => isset($per[$id]) ? $posizione($per[$id]) : null);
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
                'inizio' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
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
            'inizio' => ['bail', 'filled', 'string', 'date_format:Y-m-d'],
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
        $chiusi = array_values(array_filter($progetto['sprint'] ?? [], fn (array $s) => $s['stato'] === 'chiuso'));
        usort($chiusi, fn (array $a, array $b) => [$b['chiuso_il'], $b['numero']] <=> [$a['chiuso_il'], $a['numero']]);

        if ($chiusi === []) {
            return null;
        }

        $unita = $chiusi[0]['velocita_unita'];
        $suoi = array_slice(array_values(array_filter($chiusi, fn (array $s) => $s['velocita_unita'] === $unita)), 0, 3);

        return ['valore' => intdiv(2 * (int) array_sum(array_column($suoi, 'velocita')) + count($suoi), 2 * count($suoi)), 'unita' => $unita];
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
        $giorni = $sprint['disponibilita'];

        if ($aperto) {
            $giorni = [];

            foreach (self::developerDelProgettoDiScrum($progetto) as $utente) {
                $giorni[$utente] = min($sprint['disponibilita'][$utente] ?? $pieni, $pieni);
            }
        }

        $media = self::velocitaMediaDelProgettoDiScrum($progetto);
        $capacita = match (true) {
            ! $aperto || $media === null || $media['unita'] !== $unita => null,
            $giorni === [] => $media['valore'],
            default => intdiv($media['valore'] * array_sum($giorni), $pieni * count($giorni)),
        };
        $inizio = CarbonImmutable::parse($sprint['inizio']);
        $totali = $sprint['stato'] === 'attivo' ? $sprint['durata_settimane'] * 7 : null;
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
            'giorno_corrente' => $totali === null ? null : max(1, min($totali, (int) $inizio->diffInDays(CarbonImmutable::parse(self::oggiAcquistoCrm())) + 1)),
            'giorni_totali' => $totali,
            'disponibilita' => array_map(fn (string $utente, int $n) => ['utente_id' => $utente, 'giorni' => $n], array_keys($giorni), array_values($giorni)),
            'velocita' => $sprint['velocita'], 'velocita_unita' => $sprint['velocita_unita'], 'pianificate' => $sprint['pianificate'],
            'completate' => $sprint['completate'], 'non_completate' => $sprint['non_completate'], 'non_completate_elenco' => $sprint['non_completate_elenco'],
            'creata_il' => self::iso($sprint['creata_il']), 'aggiornata_il' => self::iso($sprint['aggiornata_il']),
        ];
    }
}
