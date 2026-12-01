<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;

/**
 * Le assegnazioni e i costi del piano nel backoffice finto (#4576, zr-project R-13): le regole di AssegnazioniController e i conti
 * di App\Project\Costi, in interi (importi in centesimi, quantità in centesimi di ora o di unità). Le assegnazioni stanno nel
 * progetto, in `assegnazioni`, per id; le righe eliminate restano in `righe_eliminate`, perché la loro spesa e i loro importi
 * contano ancora.
 */
trait ProjectCosti
{
    private const ASSEGNAZIONI_PER_RIGA = 50;

    private const QUANTITA_DI_PROJECT = 100_000;

    private const ORE_AL_GIORNO_DI_PROJECT = 8;

    private const IMPEGNO_DI_PARTENZA = 100;

    /** 2^53 − 1. */
    private const DENARO_MASSIMO = 9_007_199_254_740_991;

    private const COSTI_DELLA_RIGA = ['impegno', 'altri_costi', 'budget_manuale', 'riserva', 'costo_effettivo_manuale'];

    private const IMPORTI_DELLA_RIGA = ['altri_costi', 'budget_manuale', 'riserva', 'costo_effettivo_manuale'];

    /** Ciò che di una riga del piano legge solo chi gestisce (Permessi). */
    private const COSTI_NASCOSTI_DELLA_RIGA = [
        'impegno', 'assegnazioni', 'altri_costi', 'budget_manuale', 'riserva', 'costo_effettivo_manuale', 'ore_previste',
        'ore_principali', 'ore_registrate', 'costo_lavoro', 'costo_materiali', 'costo_voci', 'budget', 'costo_effettivo', 'scostamento', 'consuntivo',
    ];

    private const COSTI_DI_CHI_GESTISCE = ['budget_attivita', 'ore_previste'];

    /** I totali, con la riserva del progetto (non quella di riga), che legge anche lo sponsor. */
    private const TOTALI_DEL_PROGETTO = ['riserva', 'bac', 'ac', 'spesa_su_voci_eliminate', 'margine_sul_budget_massimo'];

    /**
     * Importo e valuta stanno insieme: obbligatori solo quando il campo c'è (App\Project\Importi).
     *
     * @param  array<array-key, mixed>  $corpo
     * @param  list<string>  $campi
     * @return array<string, list<mixed>>
     */
    private static function regoleDegliImporti(array $corpo, array $campi): array
    {
        $regole = [];

        foreach ($campi as $campo) {
            $con = is_array($corpo[$campo] ?? null) ? 'required' : 'sometimes';
            $regole[$campo] = ['bail', 'nullable', 'array'];
            $regole[$campo.'.importo'] = ['bail', $con, 'integer:strict', 'between:0,1000000000000'];
            $regole[$campo.'.valuta'] = ['bail', $con, 'string', 'max:3'];
        }

        return $regole;
    }

    /** @param array<string, mixed> $progetto */
    private function importoNellaValuta(array $progetto, string $campo, mixed $importo): void
    {
        if (is_array($importo) && ($importo['valuta'] ?? null) !== $progetto['valuta']) {
            throw $this->erroreCrm($campo.'.valuta', 'regole.valuta_del_progetto', 'valore_non_ammesso', ['attribute' => $campo.'.valuta']);
        }
    }

    /** @return array{importo: int, valuta: string}|null */
    private static function denaroDiProject(array $progetto, ?int $importo): ?array
    {
        return $importo === null ? null : ['importo' => $importo, 'valuta' => $progetto['valuta']];
    }

    private static function quantitaDiProject(int $centesimi): int|float
    {
        return $centesimi % 100 === 0 ? intdiv($centesimi, 100) : $centesimi / 100;
    }

    /** `prezzo × centesimi di quantità / divisore`, arrotondato metà in su (App\Project\Denaro). */
    private static function perDiProject(int $prezzo, int $quantita, int $divisore = 100): int
    {
        return min(self::DENARO_MASSIMO, intdiv($prezzo, $divisore) * $quantita + intdiv(($prezzo % $divisore) * $quantita + intdiv($divisore, 2), $divisore));
    }

    /** La somma dei valori che ci sono; `null` se non ce n'è nessuno. @param array<array-key, int|null> $valori */
    private static function sommaDiProject(array $valori): ?int
    {
        $somma = null;

        foreach ($valori as $valore) {
            if ($valore !== null) {
                $somma = max(-self::DENARO_MASSIMO, min(self::DENARO_MASSIMO, ($somma ?? 0) + $valore));
            }
        }

        return $somma;
    }

    private static function eUnAttivita(AlberoDiProject $albero, array $riga): bool
    {
        return $riga['genere'] === 'voce' && ! $albero->haFiglie($riga['id']);
    }

    /** @return list<array<string, mixed>> le assegnazioni che contano: quelle di un'attività, in ordine di nascita */
    private static function assegnazioniDellaRiga(array $progetto, AlberoDiProject $albero, array $riga): array
    {
        if (! self::eUnAttivita($albero, $riga)) {
            return [];
        }

        $sue = array_filter($progetto['assegnazioni'] ?? [], fn (array $a) => $a['riga_id'] === $riga['id']);
        ksort($sue);

        return array_values($sue);
    }

    private static function costoDellAssegnazione(array $progetto, array $assegnazione): int
    {
        $risorsa = $progetto['risorse'][$assegnazione['risorsa_id']] ?? null;

        if ($risorsa === null) {
            return 0;
        }

        $prezzo = (int) $risorsa['prezzo'];

        return $risorsa['tipo'] === 'costo' ? ($assegnazione['importo'] ?? $prezzo)
            // Un'attrezzatura a giorni ha il prezzo di un giorno, di otto ore.
            : self::perDiProject($prezzo, (int) $assegnazione['quantita'], $risorsa['tipo'] === 'attrezzatura' && $risorsa['unita'] === 'giorno' ? 100 * self::ORE_AL_GIORNO_DI_PROJECT : 100);
    }

    /** @return array<string, mixed> lo schema `Assegnazione` */
    private static function voceAssegnazione(array $progetto, array $assegnazione): array
    {
        return [
            'id' => $assegnazione['id'], 'riga_id' => $assegnazione['riga_id'], 'risorsa_id' => $assegnazione['risorsa_id'],
            'quantita' => match (true) {
                $assegnazione['quantita'] !== null => self::quantitaDiProject($assegnazione['quantita']),
                default => self::denaroDiProject($progetto, $assegnazione['importo']),
            },
            'costo' => self::denaroDiProject($progetto, self::costoDellAssegnazione($progetto, $assegnazione)),
        ];
    }

    /** @return array<string, int|null> i conti di una riga, in centesimi; tutto `null` per una milestone */
    private static function contiDellaRiga(array $progetto, AlberoDiProject $albero, array $riga): array
    {
        if ($riga['genere'] === 'milestone') {
            return [
                ...array_fill_keys(['ore', 'principali', 'lavoro', 'materiali', 'voci', 'budget', 'totali', 'fatte'], null),
                'effettivo' => self::spesoDellaRiga($progetto, $riga),
                'scostamento' => $riga['costo_effettivo_manuale'] ?? self::scostamentoDeiConsuntivi($progetto, $riga['id']),
                'registrate' => self::oreRegistrateSullaRiga($progetto, $riga['id']),
            ];
        }

        if (! self::eUnAttivita($albero, $riga)) {
            $figlie = array_map(fn (array $figlia) => self::contiDellaRiga($progetto, $albero, $figlia), $albero->figlie($riga['id']));
            $somma = fn (string $cosa) => self::sommaDiProject(array_column($figlie, $cosa));
            // La spesa di quando era un'attività: quella scritta a mano entra intera anche nello scostamento.
            $sua = self::spesoDellaRiga($progetto, $riga);
            $suoScostamento = $riga['costo_effettivo_manuale'] ?? self::scostamentoDeiConsuntivi($progetto, $riga['id']);

            return [
                'ore' => (int) $somma('ore'), 'principali' => (int) $somma('principali'), 'lavoro' => (int) $somma('lavoro'),
                'materiali' => (int) $somma('materiali'), 'voci' => (int) $somma('voci'), 'budget' => (int) $somma('budget'),
                'effettivo' => self::sommaDiProject([$somma('effettivo'), $sua]), 'scostamento' => self::sommaDiProject([$somma('scostamento'), $suoScostamento]),
                'totali' => (int) $somma('totali'), 'fatte' => (int) $somma('fatte'),
                'registrate' => (int) $somma('registrate') + self::oreRegistrateSullaRiga($progetto, $riga['id']),
            ];
        }

        $ore = $principali = 0;
        $lavoro = $materiali = $voci = [];
        $quante = $riga['altri_costi'] === null ? 0 : 1;
        $chiavi = $riga['altri_costi'] === null ? [] : ['altri_costi'];
        $responsabile = $progetto['risorse'][$riga['responsabile_risorsa_id'] ?? ''] ?? null;

        if ($responsabile !== null) {
            $sue = (int) $riga['durata'] * self::ORE_AL_GIORNO_DI_PROJECT * ($riga['impegno'] ?? self::IMPEGNO_DI_PARTENZA);
            $ore += $sue;
            $principali = $sue;
            $lavoro[] = self::perDiProject((int) $responsabile['prezzo'], $sue);
            $quante++;
            $chiavi[] = self::chiaveDelConsuntivo('ore', null, $responsabile['id']);
        }

        foreach (self::assegnazioniDellaRiga($progetto, $albero, $riga) as $assegnazione) {
            $tipo = $progetto['risorse'][$assegnazione['risorsa_id']]['tipo'] ?? null;

            if ($tipo === null) {
                continue;
            }

            $costo = self::costoDellAssegnazione($progetto, $assegnazione);
            $quante++;
            $chiavi[] = self::chiaveDelConsuntivo('assegnazione', $assegnazione['id'], $assegnazione['risorsa_id']);

            if ($tipo === 'materiale') {
                $materiali[] = $costo;
            } elseif ($tipo === 'costo') {
                $voci[] = $costo;
            } else {
                $ore += (int) $assegnazione['quantita'];
                $lavoro[] = $costo;
            }
        }

        $lavoro = (int) self::sommaDiProject($lavoro);
        $materiali = (int) self::sommaDiProject($materiali);
        $voci = (int) self::sommaDiProject($voci);
        $budget = $riga['budget_manuale'] ?? (int) self::sommaDiProject([$lavoro, $materiali, $voci, $riga['altri_costi']]);
        $aMano = $riga['costo_effettivo_manuale'];

        return [
            'ore' => $ore, 'principali' => $principali, 'lavoro' => $lavoro, 'materiali' => $materiali, 'voci' => $voci, 'budget' => $budget,
            'effettivo' => self::spesoDellaRiga($progetto, $riga),
            'scostamento' => $aMano === null ? self::scostamentoDeiConsuntivi($progetto, $riga['id']) : $aMano - $budget,
            'registrate' => self::oreRegistrateSullaRiga($progetto, $riga['id']),
            'totali' => $quante, 'fatte' => count(array_intersect($chiavi, array_keys(self::consuntiviDellaRigaDelPiano($progetto, $riga['id'])))),
        ];
    }

    /**
     * I campi di costo di una riga, in coda a `RigaDelPiano`; a chi non li vede ci sono e valgono `null`.
     *
     * @param  array<string, int>  $assenti
     * @return array<string, mixed>
     */
    private static function costiDellaVoce(array $progetto, AlberoDiProject $albero, array $riga, array $assenti): array
    {
        $conti = self::contiDellaRiga($progetto, $albero, $riga);
        $denaro = fn (?int $importo) => self::denaroDiProject($progetto, $importo);
        $suo = fn (string $campo) => isset($assenti[$campo]) ? null : $riga[$campo];
        $quantita = fn (?int $centesimi) => $centesimi === null ? null : self::quantitaDiProject($centesimi);

        return [
            'impegno' => isset($assenti['impegno']) ? null : ($riga['impegno'] ?? self::IMPEGNO_DI_PARTENZA),
            'assegnazioni' => array_map(fn (array $a) => self::voceAssegnazione($progetto, $a), self::assegnazioniDellaRiga($progetto, $albero, $riga)),
            'altri_costi' => $denaro($suo('altri_costi')),
            'budget_manuale' => $denaro($suo('budget_manuale')),
            'riserva' => $denaro($suo('riserva')),
            'costo_effettivo_manuale' => $denaro($suo('costo_effettivo_manuale')),
            'ore_previste' => $quantita($conti['ore']),
            'ore_principali' => $quantita($conti['principali']),
            'ore_registrate' => $conti['ore'] === null ? null : self::quantitaDiProject($conti['registrate']),
            'costo_lavoro' => $denaro($conti['lavoro']),
            'costo_materiali' => $denaro($conti['materiali']),
            'costo_voci' => $denaro($conti['voci']),
            'budget' => $denaro($conti['budget']),
            'costo_effettivo' => $denaro($conti['effettivo']),
            'scostamento' => $denaro($conti['scostamento']),
            'consuntivo' => $conti['totali'] === null ? null : ['fatte' => $conti['fatte'], 'totali' => $conti['totali']],
        ];
    }

    /** @param array<string, mixed> $progetto il budget a completamento: attività, riserva del progetto e riserve delle righe che la hanno */
    private static function bacDiProject(array $progetto): int
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $attivita = array_filter($progetto['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga));
        $budget = (int) self::sommaDiProject(array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga)['budget'], $attivita));

        return (int) self::sommaDiProject([$budget, $progetto['riserva'], ...self::riserveDelleRighe($progetto, $albero)]);
    }

    /**
     * Il progetto coi suoi costi, per `mostra` e `modifica` (FormaDelProgetto::conCosti).
     *
     * @return array<string, mixed>
     */
    private function voceProgettoConCosti(array $progetto, array $chi): array
    {
        $accesso = $this->accessoAlProgetto($progetto, $chi);
        $nomi = ['riserva', 'budget_attivita', 'bac', 'ac', 'spesa_su_voci_eliminate', 'ore_previste', 'margine_sul_budget_massimo'];

        // Su un progetto Scrum non c’è un piano da contare.
        if ($progetto['tipo'] === 'scrum') {
            return [...$this->voceProgetto($progetto, $chi), ...array_fill_keys([...$nomi, 'scostamento_budget'], null)];
        }

        $nascosti = match ($accesso) {
            'gestisce' => [],
            'sponsor' => self::COSTI_DI_CHI_GESTISCE,
            default => [...self::COSTI_DI_CHI_GESTISCE, ...self::TOTALI_DEL_PROGETTO],
        };
        $albero = new AlberoDiProject($progetto['righe']);
        $attivita = array_filter($progetto['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga));
        $conti = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga), $attivita);
        $budget = (int) self::sommaDiProject(array_column($conti, 'budget'));
        $eliminata = (int) self::spesaEliminataDiProject($progetto);
        $bac = self::bacDiProject($progetto);
        $radici = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga)['effettivo'], $albero->figlie(null));
        $denaro = fn (?int $importo) => self::denaroDiProject($progetto, $importo);
        $costi = [
            'riserva' => $denaro($progetto['riserva']),
            'budget_attivita' => $denaro($budget),
            'bac' => $denaro($bac),
            'ac' => $denaro((int) self::sommaDiProject([...$radici, $eliminata])),
            'spesa_su_voci_eliminate' => $denaro($eliminata),
            'ore_previste' => self::quantitaDiProject((int) self::sommaDiProject(array_column($conti, 'ore'))),
            'margine_sul_budget_massimo' => $denaro($progetto['budget_massimo'] === null ? null : $progetto['budget_massimo'] - $bac),
        ];

        // Lo scostamento del budget di oggi su quello del piano iniziale in vigore: lo leggono chi gestisce e lo sponsor.
        $iniziale = in_array($accesso, ['gestisce', 'sponsor'], true) ? $this->pianoInizialeInVigore($progetto['id']) : null;

        return [
            ...$this->voceProgetto($progetto, $chi),
            ...array_replace(array_fill_keys($nomi, null), $costi, array_fill_keys($nascosti, null)),
            'scostamento_budget' => $iniziale === null || $iniziale['bac'] === 0 ? null : self::quantitaDiProject((int) round(($bac - $iniziale['bac']) * 10000 / $iniziale['bac'])),
        ];
    }

    /**
     * project.progetti.costi.mostra, con le regole di CostiController e di App\Project\FormaDeiCosti: di chi gestisce e dello
     * sponsor, che ha i totali e le fasi.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraCostiDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if (! in_array($accesso, ['gestisce', 'sponsor'], true)) {
            throw new Problema('permesso_negato');
        }

        $albero = new AlberoDiProject($suo['righe']);
        $parti = ['lavoro' => [], 'materiali' => [], 'voci' => [], 'altri_costi' => [], 'a_mano' => [], 'riserva' => [$suo['riserva'], ...self::riserveDelleRighe($suo, $albero)]];
        $budget = $ore = [];
        $senzaRisorsa = 0;

        foreach (array_filter($suo['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga)) as $riga) {
            $conti = self::contiDellaRiga($suo, $albero, $riga);
            $budget[] = $conti['budget'];
            $ore[] = $conti['ore'];

            if (! isset($suo['risorse'][$riga['responsabile_risorsa_id'] ?? '']) && self::assegnazioniDellaRiga($suo, $albero, $riga) === [] && (int) $riga['durata'] > 0) {
                $senzaRisorsa++;
            }

            if ($riga['budget_manuale'] !== null) {
                $parti['a_mano'][] = $riga['budget_manuale'];

                continue;
            }

            foreach (['lavoro', 'materiali', 'voci'] as $parte) {
                $parti[$parte][] = $conti[$parte];
            }

            $parti['altri_costi'][] = $riga['altri_costi'];
        }

        $composizione = array_map(fn (array $valori) => (int) self::sommaDiProject($valori), $parti);
        $attivita = (int) self::sommaDiProject($budget);
        $bac = (int) self::sommaDiProject([$attivita, ...$parti['riserva']]);
        $eliminata = self::spesaEliminataDiProject($suo);
        $radici = array_map(fn (array $riga) => self::contiDellaRiga($suo, $albero, $riga), $albero->figlie(null));
        $denaro = fn (?int $importo) => self::denaroDiProject($suo, $importo);

        $forma = [
            'valuta' => $suo['valuta'],
            'bac' => $denaro($bac),
            'budget_attivita' => $denaro($attivita),
            'composizione' => array_map($denaro, $composizione),
            'ac' => $denaro(self::sommaDiProject([...array_column($radici, 'effettivo'), $eliminata])),
            'budget_massimo' => $denaro($suo['budget_massimo']),
            'margine' => $denaro($suo['budget_massimo'] === null ? null : $suo['budget_massimo'] - $bac),
            'scostamento' => $denaro(self::sommaDiProject([...array_column($radici, 'scostamento'), $eliminata])),
            'spesa_su_voci_eliminate' => $denaro((int) $eliminata),
            'ore_previste' => self::quantitaDiProject((int) self::sommaDiProject($ore)),
            'attivita_senza_risorsa' => $senzaRisorsa,
            'fasi' => array_map(function (string $id) use ($suo, $albero, $denaro) {
                $conti = self::contiDellaRiga($suo, $albero, $suo['righe'][$id]);

                return ['riga_id' => $id, 'budget' => $denaro((int) $conti['budget']), 'costo_effettivo' => $denaro($conti['effettivo']), 'scostamento' => $denaro($conti['scostamento'])];
            }, self::fasiDiProject($albero)),
        ];
        $nascosti = $accesso === 'gestisce' ? [] : [...self::COSTI_DI_CHI_GESTISCE, 'composizione', 'attivita_senza_risorsa'];

        return [200, ['data' => array_replace($forma, array_intersect_key(array_fill_keys($nascosti, null), $forma))]];
    }

    /** Le riserve dei pacchetti. @return list<int|null> */
    private static function riserveDelleRighe(array $progetto, AlberoDiProject $albero): array
    {
        return array_map(fn (array $riga) => in_array('riserva', self::campiAssentiDellaRiga($riga['genere'], $riga['tipo'], $progetto['tipo'], $albero->haFiglie($riga['id'])), true) ? null : $riga['riserva'], array_values($progetto['righe']));
    }

    /** La spesa delle righe eliminate; `null` se nessuna ne ha. */
    private static function spesaEliminataDiProject(array $progetto): ?int
    {
        return self::sommaDiProject(array_map(fn (array $riga) => self::spesoDellaRiga($progetto, $riga), array_values(self::righeEliminateDiProject($progetto))));
    }

    /** @return array<string, array<string, mixed>> le righe eliminate e non tornate */
    private static function righeEliminateDiProject(array $progetto): array
    {
        return array_diff_key($progetto['righe_eliminate'] ?? [], $progetto['righe']);
    }

    /** Un importo qualsiasi del progetto, anche su una riga eliminata. */
    private function haImportiDiProject(array $progetto): bool
    {
        $suRighe = false;

        foreach ([...array_values($progetto['righe']), ...array_values(self::righeEliminateDiProject($progetto))] as $riga) {
            $suRighe = $suRighe || array_filter(array_intersect_key($riga, array_flip(self::IMPORTI_DELLA_RIGA)), fn (?int $importo) => $importo !== null) !== [];
        }

        return $suRighe || $progetto['budget_massimo'] !== null || $progetto['riserva'] !== null
            || array_filter($progetto['risorse'], fn (array $r) => $r['prezzo'] !== null) !== []
            || array_filter($progetto['assegnazioni'] ?? [], fn (array $a) => $a['importo'] !== null) !== []
            || array_filter($this->righeDelMetodo, fn (array $r) => $r['progetto'] === $progetto['id'] && isset($r['dati']['valore'])) !== [];
    }

    /** Le assegnazioni vive di una risorsa su righe che sono nel piano. */
    private static function risorsaAssegnata(array $progetto, string $risorsa): bool
    {
        return array_filter($progetto['assegnazioni'] ?? [], fn (array $a) => $a['risorsa_id'] === $risorsa && isset($progetto['righe'][$a['riga_id']])) !== [];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaAssegnazione(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->soloChiGestisceIlProgetto($this->progettoColPiano($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.righe.assegnazioni.crea', $chi, $impronta, function () use ($richiesta, $chi, $corpo, $progetto, $riga) {
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $versione = $this->ifMatchDelPiano($richiesta);
            $campi = $this->testi->validaCorpo($corpo, ['risorsa_id' => ['bail', 'required', 'string', 'max:64'], 'quantita' => ['present']]);
            [$albero, $sua] = $this->attivitaDelProgetto($suo, $riga);
            self::pretendiIlPiano($versione, $suo);
            $risorsa = $suo['risorse'][strtolower($campi['risorsa_id'])]
                ?? throw $this->erroreCrm('risorsa_id', 'regole.risorsa_del_progetto', 'non_trovato', ['attribute' => 'risorsa_id']);
            $valori = $this->quantitaDellAssegnazione($corpo, $suo, $risorsa);

            if (count(self::assegnazioniDellaRiga($suo, $albero, $sua)) >= self::ASSEGNAZIONI_PER_RIGA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::ASSEGNAZIONI_PER_RIGA], limite: 'assegnazioni_per_riga');
            }

            $id = self::id();
            $suo['assegnazioni'][$id] = ['id' => $id, 'riga_id' => $sua['id'], 'risorsa_id' => $risorsa['id'], ...$valori];
            $suo = $this->pianoScritto($suo, $chi);

            return [201, ['data' => self::voceAssegnazione($suo, $suo['assegnazioni'][$id]), 'versione_piano' => $suo['versione_piano']],
                ['Location' => "/v1/project/progetti/{$suo['id']}/righe/{$sua['id']}/assegnazioni/{$id}", 'ETag' => self::etagDelPiano($suo)]];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaAssegnazione(Request $richiesta, array $corpo, string $progetto, string $riga, string $assegnazione): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $versione = $this->ifMatchDelPiano($richiesta);
        $campi = $this->modificaCrm($corpo, ['quantita' => []]);
        [, $sua] = $this->attivitaDelProgetto($suo, $riga);
        $scritta = self::assegnazioneDellaRiga($suo, $sua, $assegnazione);
        self::pretendiIlPiano($versione, $suo);

        if (array_key_exists('quantita', $campi)) {
            $dopo = [...$scritta, ...$this->quantitaDellAssegnazione($corpo, $suo, $suo['risorse'][$scritta['risorsa_id']])];

            if ($dopo !== $scritta) {
                $suo['assegnazioni'][$scritta['id']] = $scritta = $dopo;
                $suo = $this->pianoScritto($suo, $chi);
            }
        }

        return [200, ['data' => self::voceAssegnazione($suo, $scritta), 'versione_piano' => $suo['versione_piano']], ['ETag' => self::etagDelPiano($suo)]];
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaAssegnazione(Request $richiesta, string $progetto, string $riga, string $assegnazione): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $versione = $this->ifMatchDelPiano($richiesta);
        [, $sua] = $this->attivitaDelProgetto($suo, $riga);
        $scritta = self::assegnazioneDellaRiga($suo, $sua, $assegnazione);
        self::pretendiIlPiano($versione, $suo);
        unset($suo['assegnazioni'][$scritta['id']]);
        $suo = $this->pianoScritto($suo, $chi);

        return [204, null, ['ETag' => self::etagDelPiano($suo)]];
    }

    /** @return array{AlberoDiProject, array<string, mixed>} la riga viva del progetto, che dev'essere un'attività */
    private function attivitaDelProgetto(array $progetto, string $id): array
    {
        $sua = self::rigaDelProgetto($progetto, $id);
        $albero = new AlberoDiProject($progetto['righe']);

        if (! self::eUnAttivita($albero, $sua)) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.assegnazione_non_su_attivita', ['attribute' => '']), 'regola' => 'valore_non_ammesso', 'pointer' => '#']]);
        }

        return [$albero, $sua];
    }

    /** @return array<string, mixed> */
    private static function assegnazioneDellaRiga(array $progetto, array $riga, string $id): array
    {
        $sua = $progetto['assegnazioni'][strtolower($id)] ?? null;

        return $sua !== null && $sua['riga_id'] === $riga['id'] ? $sua : throw new Problema('non_trovato');
    }

    /**
     * Un importo, o `null`, per una risorsa di tipo costo; per il resto un numero da 0 con al più due decimali.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{quantita: int|null, importo: int|null}
     */
    private function quantitaDellAssegnazione(array $corpo, array $progetto, array $risorsa): array
    {
        if ($risorsa['tipo'] === 'costo') {
            $campi = $this->testi->validaCorpo($corpo, self::regoleDegliImporti($corpo, ['quantita']) + ['risorsa_id' => []]);
            $this->importoNellaValuta($progetto, 'quantita', $campi['quantita'] ?? null);

            return ['quantita' => null, 'importo' => $campi['quantita']['importo'] ?? null];
        }

        $campi = $this->testi->validaCorpo($corpo, ['risorsa_id' => [], 'quantita' => ['bail', 'required', $this->numeroDiAssegnazione()]]);

        return ['quantita' => (int) round($campi['quantita'] * 100), 'importo' => null];
    }

    private function numeroDiAssegnazione(): Closure
    {
        return function (string $campo, mixed $numero, Closure $rifiuta) {
            [$regola, $chiave, $parametri] = match (true) {
                ! is_int($numero) && ! is_float($numero) => ['formato', 'validation.numeric', []],
                $numero < 0 || $numero > self::QUANTITA_DI_PROJECT => ['fuori_intervallo', 'validation.between.numeric', ['min' => 0, 'max' => self::QUANTITA_DI_PROJECT]],
                abs($numero * 100 - round($numero * 100)) > 1e-6 => ['formato', 'validation.decimal', ['decimal' => '0-2']],
                default => [null, null, []],
            };

            if ($regola !== null) {
                $this->testi->dichiara($campo, $regola);
                $rifiuta($chiave)->translate(['attribute' => $this->testi->nome($campo)] + $parametri);
            }
        };
    }
}
