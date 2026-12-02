<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;

/**
 * Il carico delle risorse nel backoffice finto (#4598, zr-project R-15): i conti di App\Project\Carico e le regole di
 * CaricoController. Le accettazioni stanno nel progetto, in `accettazioni`.
 */
trait ProjectCarico
{
    /** Le settimane dall'inizio, al più: cinque anni. */
    private const SETTIMANE_DEL_CARICO = 260;

    private const TOLLERANZA_DEL_CARICO = 0.01;

    /** Le risorse che hanno ore. */
    private const RISORSE_CON_ORE = ['membro', 'esterno', 'attrezzatura'];

    /** @return array{int, array<string, mixed>} */
    private function mostraCaricoDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $carico = $this->caricoDiProject($suo);
        $accettate = self::oreAccettate($suo);
        $righe = $materiali = $totali = [];
        $risorse = $suo['risorse'];
        ksort($risorse);

        foreach ($risorse as $id => $risorsa) {
            if (in_array($risorsa['tipo'], self::RISORSE_CON_ORE, true) && isset($carico['ore'][$id])) {
                $righe[] = ['risorsa_id' => $id, 'celle' => array_map(function (string $settimana) use ($carico, $risorsa, $accettate) {
                    $oltre = self::oltreLaCapacita($carico, $risorsa, $settimana);

                    return [
                        'settimana' => $settimana,
                        'ore' => self::interoDelCarico(self::oreDellaCella($carico, $risorsa['id'], $settimana)),
                        'capacita' => self::interoDelCarico(self::capacitaDellaSettimana($carico, $risorsa, $settimana)),
                        'oltre' => $oltre,
                        'accettato' => $oltre && self::cellaCoperta($carico, $accettate, $risorsa['id'], $settimana),
                    ];
                }, $carico['settimane'])];
            }

            if (isset($carico['quantita'][$id])) {
                $materiali[] = ['risorsa_id' => $id, 'celle' => array_map(fn (string $settimana) => [
                    'settimana' => $settimana,
                    'quantita' => self::quantitaDiProject(self::interoDelCarico(($carico['quantita'][$id][$settimana] ?? 0) * 100)),
                ], $carico['settimane'])];
            }
        }

        // La capacità del team conta tutte le persone con ruolo e disponibilità.
        $persone = array_filter($risorse, fn (array $r) => in_array($r['tipo'], self::RISORSE_PERSONE, true) && $r['ruolo'] !== null && $r['disponibilita'] !== null);

        foreach ($carico['settimane'] as $settimana) {
            $totali[] = [
                'settimana' => $settimana,
                'ore' => self::interoDelCarico(array_sum(array_map(fn (array $r) => self::oreDellaCella($carico, $r['risorsa_id'], $settimana), $righe))),
                'capacita' => self::interoDelCarico((float) array_sum(array_map(fn (array $r) => self::capacitaDellaSettimana($carico, $r, $settimana), $persone))),
            ];
        }

        return [200, ['data' => ['settimane' => $carico['settimane'], 'troncato' => $carico['troncato'], 'risorse' => $righe, 'totali' => $totali, 'materiali' => $materiali]]];
    }

    /**
     * Le attività di una cella in ordine di id, con ore intere ripartite col metodo del resto più grande: la somma è la cella.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaCelleDelCarico(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $query = self::query($richiesta);
        $cella = json_encode([$query['risorsa_id'] ?? null, $query['settimana'] ?? null]);
        $lista = 'project.progetti.carico.celle.elenca:'.$cella;
        // Come nel vero, la query si controlla prima dell'accesso al progetto.
        $campi = $this->testi->validaQuery($query, [
            'risorsa_id' => ['bail', 'required', 'string', 'max:64'],
            'settimana' => ['bail', 'required', 'string', 'date_format:Y-m-d', $this->giornoDiProject()],
            'limite' => ['sometimes', 'integer', 'between:1,'.self::LIMITE_MASSIMO],
            'cursore' => ['sometimes', 'string', function (string $attributo, mixed $valore, Closure $fail) use ($lista) {
                if ($this->leggiPosizione($lista, ['riga_id'], $valore) === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.cursore')->translate();
                }
            }],
        ]);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $risorsa = strtolower($campi['risorsa_id']);
        $settimana = $campi['settimana'];

        if (! in_array($suo['risorse'][$risorsa]['tipo'] ?? null, self::RISORSE_CON_ORE, true)) {
            throw $this->erroreDelParametroDelCarico('risorsa_id', 'regole.risorsa_con_ore', 'non_trovato');
        }

        $carico = $this->caricoDiProject($suo);
        $settimane = $carico['settimane'];

        if ($settimane !== [] && ! in_array($settimana, $settimane, true) && $settimana >= $settimane[0]
            && $settimana <= CarbonImmutable::parse(end($settimane), 'UTC')->addDays(6)->toDateString()) {
            throw $this->erroreDelParametroDelCarico('settimana', 'regole.inizio_di_settimana', 'valore_non_ammesso');
        }

        $esatte = array_filter($carico['ore'][$risorsa][$settimana] ?? [], fn (float|int $ore) => $ore > 0);
        ksort($esatte, SORT_STRING);
        $intere = array_map(fn (float|int $ore) => (int) floor($ore + 1e-9), $esatte);
        $resti = [];

        foreach ($esatte as $riga => $ore) {
            $resti[] = [round($ore - $intere[$riga], 6), (string) $riga];
        }

        usort($resti, fn (array $a, array $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        foreach (array_slice($resti, 0, self::interoDelCarico((float) array_sum($esatte)) - array_sum($intere)) as [, $riga]) {
            $intere[$riga]++;
        }

        $celle = array_map(fn (string|int $riga) => ['riga_id' => (string) $riga, 'ore' => $intere[$riga]], array_keys($intere));

        return $this->impagina($campi, $lista, 'riga_id', $celle, fn (array $voce) => [$voce['riga_id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function accettaIlSovraccarico(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->soloChiGestisceIlProgetto($this->progettoDelWorkspace($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.carico.accettazioni.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto) {
            $campi = $this->testi->validaCorpo($corpo, ['risorsa_id' => ['bail', 'required', 'string', 'max:64']]);
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $id = strtolower($campi['risorsa_id']);
            $carico = $this->caricoDiProject($suo);
            $accettate = self::oreAccettate($suo);
            $risorsa = $suo['risorse'][$id] ?? null;
            $settimane = [];

            if ($risorsa !== null && in_array($risorsa['tipo'], self::RISORSE_CON_ORE, true) && isset($carico['ore'][$id])) {
                foreach ($carico['settimane'] as $settimana) {
                    if (self::oltreLaCapacita($carico, $risorsa, $settimana) && ! self::cellaCoperta($carico, $accettate, $id, $settimana)) {
                        $settimane[] = ['settimana' => $settimana, 'ore' => round(self::oreDellaCella($carico, $id, $settimana), 4)];
                    }
                }
            }

            if ($settimane === []) {
                throw $this->erroreCrm('risorsa_id', 'regole.niente_da_accettare', 'valore_non_ammesso', ['attribute' => 'risorsa_id']);
            }

            // Di vive ce n'è una per risorsa: la nuova si porta dietro ciò che quella di prima copriva nel periodo.
            $coperte = $accettate[$id] ?? [];

            foreach ($settimane as $voce) {
                $lunedi = self::lunediDelCarico($voce['settimana']);
                $coperte[$lunedi] = max($coperte[$lunedi] ?? 0, $voce['ore']);
            }

            $coperte = array_intersect_key($coperte, array_flip(array_map(self::lunediDelCarico(...), $carico['settimane'])));
            $this->progettiDiProject[$suo['id']]['accettazioni'] = array_filter($suo['accettazioni'] ?? [], fn (array $prima) => $prima['risorsa_id'] !== $id);
            $accettazione = ['id' => self::id(), 'risorsa_id' => $id, 'coperte' => $coperte, 'creata_il' => now()->toImmutable()->startOfMillisecond()];
            $this->progettiDiProject[$suo['id']]['accettazioni'][$accettazione['id']] = $accettazione;

            // La riga nelle Decisioni: il nome della risorsa si legge dal nominativo, qui tenuto accanto al riferimento e mai mostrato.
            $diChi = null;

            foreach ($this->nominativiDiProject as $nominativo => [$campo, $valore, $delProgetto]) {
                if ($campo === 'utente_id' && $valore === $chi['persona'] && $delProgetto === $suo['id']) {
                    $diChi ??= $nominativo;
                }
            }

            if ($diChi === null) {
                $diChi = self::id();
                $this->nominativiDiProject[$diChi] = ['utente_id', $chi['persona'], $suo['id'], $suo['workspace'], 'persona', null];
            }

            $this->rigaDiRegistroNataDaSola($suo, 'decisioni', ['nominato_id' => $diChi, 'origine' => 'sovraccarico'], [
                'testo' => null, 'data' => $this->oggiDi($chi['persona']), 'riferimento' => ['risorsa_id' => $id], 'nominativo_della_risorsa' => $risorsa['nominativo_id'],
            ]);

            return [201, ['data' => [
                'id' => $accettazione['id'], 'risorsa_id' => $id,
                'settimane' => array_map(fn (array $voce) => ['settimana' => $voce['settimana'], 'ore' => self::interoDelCarico((float) $voce['ore'])], $settimane),
                'creata_il' => self::iso($accettazione['creata_il']),
            ]], []];
        });
    }

    private function erroreDelParametroDelCarico(string $parametro, string $chiave, string $regola): Problema
    {
        return new Problema('dati_non_validi', [['detail' => $this->testi->testo($chiave, ['attribute' => $parametro]), 'regola' => $regola, 'parameter' => $parametro]]);
    }

    /**
     * L'uso delle risorse com'è adesso: le settimane, i giorni lavorativi di ognuna, le ore per risorsa, settimana e riga, le
     * quantità dei materiali.
     *
     * @return array{settimane: list<string>, troncato: bool, lavorativi: array<string, int>, ore: array<string, array<string, array<string, float>>>, quantita: array<string, array<string, float>>}
     */
    private function caricoDiProject(array $progetto): array
    {
        $vuoto = ['settimane' => [], 'troncato' => false, 'lavorativi' => [], 'ore' => [], 'quantita' => []];
        $inizio = $progetto['inizio'];
        $righe = $inizio === null ? [] : self::calcoloDelPiano($progetto)['righe'];
        $gate = $tutte = [];

        // L'ultimo gate con una data, altrimenti l'ultima voce con una data.
        foreach ($righe as $id => $date) {
            if ($date['fine'] === null) {
                continue;
            }

            $tutte[] = $date['fine'];

            if (($progetto['righe'][$id]['tipo'] ?? null) === 'gate') {
                $gate[] = $date['fine'];
            }
        }

        $quali = $gate ?: $tutte;

        if ($inizio === null || $quali === []) {
            return $vuoto;
        }

        $ultimo = max($quali);
        $calendario = new CalendarioDiProject('IT', $progetto['chiusure']);
        $domenica = ($this->impostazioniDiProject[$progetto['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT)['primo_giorno'] === 'domenica';
        $apre = function (string $giorno) use ($domenica): string {
            $data = CarbonImmutable::createFromFormat('!Y-m-d', $giorno, 'UTC');

            return $data->subDays($domenica ? $data->dayOfWeek : $data->dayOfWeekIso - 1)->toDateString();
        };
        $settimane = [];

        for ($s = $apre($inizio); $s <= max($apre($ultimo), $apre($inizio)) && count($settimane) <= self::SETTIMANE_DEL_CARICO; $s = CarbonImmutable::parse($s, 'UTC')->addDays(7)->toDateString()) {
            $settimane[] = $s;
        }

        $troncato = count($settimane) > self::SETTIMANE_DEL_CARICO;
        $settimane = array_slice($settimane, 0, self::SETTIMANE_DEL_CARICO);
        $fine = CarbonImmutable::parse(end($settimane), 'UTC')->addDays(6)->toDateString();
        $lavorativi = array_fill_keys($settimane, 7);

        foreach ($calendario->nonLavorativi($settimane[0], $fine) as $festa) {
            $lavorativi[$apre($festa['giorno'])]--;
        }

        $ore = $quantita = [];
        $albero = new AlberoDiProject($progetto['righe']);

        foreach ($progetto['righe'] as $riga) {
            $date = $righe[$riga['id']] ?? null;

            if (! self::eUnAttivita($albero, $riga) || $date === null || $date['inizio'] === null) {
                continue;
            }

            $assegnate = self::assegnazioniDellaRiga($progetto, $albero, $riga);
            $responsabile = $riga['responsabile_risorsa_id'];

            if ($responsabile === null && $assegnate === []) {
                continue;
            }

            $giorni = [];

            for ($i = $calendario->indice($inizio, $date['inizio']), $f = $calendario->indice($inizio, $date['fine']); $i <= $f; $i++) {
                $giorni[] = (string) $calendario->giorno($inizio, $i);
            }

            // Per settimana, quanti giorni dell'attività ci cadono; quelli fuori dalle settimane contano solo nel totale.
            $perSettimana = array_intersect_key(array_count_values(array_map($apre, $giorni)), $lavorativi);

            foreach ($perSettimana as $settimana => $quanti) {
                if ($responsabile !== null && isset($progetto['risorse'][$responsabile])) {
                    // A durata 0 il giorno c'è, ma di ore principali non ce ne sono.
                    $sue = (int) $riga['durata'] > 0 ? self::ORE_AL_GIORNO_DI_PROJECT * ($riga['impegno'] ?? self::IMPEGNO_DI_PARTENZA) / 100 * $quanti : 0;
                    $ore[$responsabile][$settimana][$riga['id']] = ($ore[$responsabile][$settimana][$riga['id']] ?? 0) + $sue;
                }

                foreach ($assegnate as $assegnazione) {
                    $risorsa = $assegnazione['risorsa_id'];
                    $tipo = $progetto['risorse'][$risorsa]['tipo'] ?? null;
                    $parte = (int) $assegnazione['quantita'] / 100 * $quanti / count($giorni);

                    if ($tipo === 'materiale') {
                        $quantita[$risorsa][$settimana] = ($quantita[$risorsa][$settimana] ?? 0) + $parte;
                    } elseif (in_array($tipo, self::RISORSE_CON_ORE, true)) {
                        $ore[$risorsa][$settimana][$riga['id']] = ($ore[$risorsa][$settimana][$riga['id']] ?? 0) + $parte;
                    }
                }
            }
        }

        return compact('settimane', 'troncato', 'lavorativi', 'ore', 'quantita');
    }

    /** @param array<string, mixed> $carico */
    private static function oreDellaCella(array $carico, string $risorsa, string $settimana): float
    {
        return (float) array_sum($carico['ore'][$risorsa][$settimana] ?? []);
    }

    private static function capacitaDellaSettimana(array $carico, array $risorsa, string $settimana): float
    {
        return self::ORE_AL_GIORNO_DI_PROJECT * (int) $risorsa['disponibilita'] / 100 * $carico['lavorativi'][$settimana];
    }

    private static function oltreLaCapacita(array $carico, array $risorsa, string $settimana): bool
    {
        return self::oreDellaCella($carico, $risorsa['id'], $settimana) - self::capacitaDellaSettimana($carico, $risorsa, $settimana) > self::TOLLERANZA_DEL_CARICO;
    }

    /** Il lunedì dei giorni lavorativi di una settimana, che cominci di lunedì o di domenica. */
    private static function lunediDelCarico(string $settimana): string
    {
        $data = CarbonImmutable::parse($settimana, 'UTC');

        return ($data->isSunday() ? $data->addDay() : $data)->toDateString();
    }

    /** @return array<string, array<string, float>> le ore accettate di ogni settimana, per risorsa e lunedì */
    private static function oreAccettate(array $progetto): array
    {
        $ore = [];

        foreach ($progetto['accettazioni'] ?? [] as $accettazione) {
            $ore[$accettazione['risorsa_id']] = $accettazione['coperte'];
        }

        return $ore;
    }

    /** @param array<string, array<string, float>> $accettate */
    private static function cellaCoperta(array $carico, array $accettate, string $risorsa, string $settimana): bool
    {
        $lunedi = self::lunediDelCarico($settimana);

        return isset($accettate[$risorsa][$lunedi]) && self::oreDellaCella($carico, $risorsa, $settimana) - $accettate[$risorsa][$lunedi] <= self::TOLLERANZA_DEL_CARICO;
    }

    private static function interoDelCarico(float $valore): int
    {
        return (int) floor($valore + 0.5 + 1e-9);
    }
}
