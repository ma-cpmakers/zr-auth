<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Il valore guadagnato e i rapporti di stato di Project nel backoffice finto (#4585, zr-project R-21): le regole di
 * IndiciController e RapportiController e i conti di App\Project\ValoreGuadagnato e Rapporti.
 */
trait ProjectMonitoraggio
{
    private const SETTIMANE_A_PASSO_UNO = 519;

    private const RISCHIO_ALTO = 12;

    private const NUMERI_DEGLI_INDICI = ['data_stato', 'pv', 'ev', 'ac', 'spi', 'cpi', 'copertura', 'budget_attivita', 'fine_prevista', 'fine_iniziale', 'slittamento', 'curva'];

    private const INDICI_DEL_RAPPORTO = ['pv', 'ev', 'ac', 'spi', 'cpi', 'copertura'];

    /** @var array<string, array<string, array<string, mixed>>> i rapporti di stato per progetto e id, in ordine di nascita */
    private array $rapportiDiProject = [];

    private static function haGliIndiciInProject(array $progetto): bool
    {
        return ! in_array($progetto['tipo'], ['prince2', 'scrum'], true);
    }

    private static function indiciAccesi(array $progetto): bool
    {
        return ($progetto['indici_accesi'] ?? false) && self::haGliIndiciInProject($progetto);
    }

    private static function leggeGliIndiciInProject(string $accesso): bool
    {
        return $accesso === 'gestisce' || $accesso === 'sponsor';
    }

    /**
     * Gli indici di un progetto del piano; PRINCE2 non li ha.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function progettoDegliIndici(array $chi, string $id): array
    {
        $progetto = $this->progettoColPiano($chi['workspace'], $id);

        return self::haGliIndiciInProject($progetto) ? $progetto : throw new Problema('non_trovato');
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraIndiciDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDegliIndici($chi, $progetto);

        if (! self::leggeGliIndiciInProject($this->accessoAlProgetto($suo, $chi))) {
            throw new Problema('permesso_negato');
        }

        return [200, ['data' => $this->voceIndici($suo)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaIndiciDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDegliIndici($chi, $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, ['accesi' => ['bail', 'required', 'boolean:strict']]);

        if (($suo['indici_accesi'] ?? false) !== $campi['accesi']) {
            $suo['indici_accesi'] = $campi['accesi'];
            $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
            $suo = $this->salvaProgetto($suo, $chi);
        }

        return [200, ['data' => $this->voceIndici($suo)]];
    }

    /** Lo schema degli indici (FormaDegliIndici): da spenti, o senza piano iniziale, c'è solo `accesi`. @return array<string, mixed> */
    private function voceIndici(array $progetto): array
    {
        $accesi = $progetto['indici_accesi'] ?? false;
        $iniziale = $accesi ? $this->pianoInizialeInVigore($progetto['id']) : null;

        if ($iniziale === null) {
            return ['accesi' => $accesi] + array_fill_keys(self::NUMERI_DEGLI_INDICI, null);
        }

        $oggi = self::oggiAcquistoCrm();
        $valore = $this->valoreGuadagnato($progetto, $iniziale);
        $numeri = $this->numeriAl($progetto, $iniziale, $valore, $oggi);
        $denaro = fn (?int $importo) => $importo === null ? null : ['importo' => $importo, 'valuta' => $iniziale['valuta']];
        $fine = $iniziale['fine'];
        $prevista = self::riassuntiDelPiano($progetto)['fine_prevista'];
        $curva = self::curvaDelValore($valore, $oggi);

        return [
            'accesi' => true,
            'data_stato' => $oggi,
            'pv' => $denaro($numeri['pv']), 'ev' => $denaro($numeri['ev']), 'ac' => $denaro($numeri['ac']),
            'spi' => $numeri['spi'], 'cpi' => $numeri['cpi'], 'copertura' => $numeri['copertura'],
            'budget_attivita' => $denaro($iniziale['budget_attivita']),
            'fine_prevista' => $prevista,
            'fine_iniziale' => $fine,
            'slittamento' => $fine === null || $prevista === null ? null : $this->calendarioDelValore($progetto)->distanza($fine, $prevista),
            'curva' => array_map(fn (string $giorno) => ['data' => $giorno, 'pv' => $denaro($curva[$giorno])], array_keys($curva)),
        ];
    }

    private function calendarioDelValore(array $progetto): CalendarioDiProject
    {
        return new CalendarioDiProject($this->paeseDiProject($progetto), $progetto['chiusure']);
    }

    /**
     * Le attività della foto che hanno le date, coi giorni lavorativi del calendario di adesso contati da un'origine sola.
     *
     * @return array{calendario: CalendarioDiProject, inizio: string|null, ultima: string|null, voci: list<array{budget: int, inizio: string, da: int, giorni: int}>}
     */
    private function valoreGuadagnato(array $progetto, array $iniziale): array
    {
        $calendario = $this->calendarioDelValore($progetto);
        $date = array_values(array_filter($iniziale['righe'], fn (array $riga) => $riga['genere'] === 'voce' && $riga['inizio'] !== null && $riga['fine'] !== null));
        $inizio = $date === [] ? null : min(array_column($date, 'inizio'));

        return [
            'calendario' => $calendario,
            'inizio' => $inizio,
            'ultima' => $date === [] ? null : max([...array_column($date, 'inizio'), ...array_column($date, 'fine')]),
            'voci' => array_map(function (array $riga) use ($calendario, $inizio) {
                $da = $calendario->indice((string) $inizio, $riga['inizio']);
                // La fine è compresa. Senza durata la voce vale per intero dal suo giorno.
                $giorni = (int) $riga['durata'] === 0 ? 0 : $calendario->indice((string) $inizio, self::giorniDopo($riga['fine'], 1)) - $da;

                return ['budget' => (int) $riga['budget'], 'inizio' => $riga['inizio'], 'da' => $da, 'giorni' => $giorni];
            }, $date),
        ];
    }

    private static function giorniDopo(string $giorno, int $giorni): string
    {
        return CarbonImmutable::parse($giorno, 'UTC')->addDays($giorni)->format('Y-m-d');
    }

    private static function pvAl(array $valore, string $giorno): int
    {
        $indice = $valore['inizio'] === null ? 0 : $valore['calendario']->indice($valore['inizio'], $giorno);

        return (int) self::sommaDiProject(array_map(function (array $voce) use ($giorno, $indice) {
            if ($voce['giorni'] <= 0) {
                return $giorno >= $voce['inizio'] ? $voce['budget'] : 0;
            }

            // La data di stato è esclusa.
            return self::perDiProject($voce['budget'], max(0, min($voce['giorni'], $indice - $voce['da'])), $voce['giorni']);
        }, $valore['voci']));
    }

    /** @return array<string, int> il PV a passi di una settimana, col punto della data di stato */
    private static function curvaDelValore(array $valore, string $dataDiStato): array
    {
        $punti = [$dataDiStato => self::pvAl($valore, $dataDiStato)];

        // Oltre circa dieci anni il passo si allarga, a settimane intere.
        $passo = $valore['ultima'] === null ? 7 : 7 * (intdiv((int) CarbonImmutable::parse($valore['inizio'], 'UTC')->diffInDays(CarbonImmutable::parse($valore['ultima'], 'UTC')), 7 * self::SETTIMANE_A_PASSO_UNO) + 1);

        for ($giorno = $valore['inizio'], $quanti = 0; $giorno !== null && $quanti <= self::SETTIMANE_A_PASSO_UNO + 1; $quanti++) {
            $punti[$giorno] = self::pvAl($valore, $giorno);
            $indice = $valore['calendario']->indice((string) $valore['inizio'], $giorno);
            $mancano = array_filter($valore['voci'], fn (array $voce) => $voce['giorni'] <= 0 ? $giorno < $voce['inizio'] : $indice - $voce['da'] < $voce['giorni']);
            $giorno = $mancano === [] ? null : self::giorniDopo($giorno, $passo);
        }

        ksort($punti);

        return $punti;
    }

    /** @return array{pv: int, ev: int, ac: int|null, spi: int|float|null, cpi: int|float|null, copertura: array{avanzate: int, con_spesa: int}} */
    private function numeriAl(array $progetto, array $iniziale, array $valore, string $giorno): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto)['righe'];
        $ev = $evConSpesa = $speso = $avanzate = $conSpesa = 0;
        $haSpesa = false;

        foreach ($iniziale['righe'] as $foto) {
            if ($foto['genere'] !== 'voce') {
                continue;
            }

            $riga = $progetto['righe'][$foto['riga_id']] ?? null;
            // Una voce eliminata non ha più avanzamento; la sua spesa resta nell'AC del progetto.
            if ($riga === null) {
                continue;
            }

            $avanzamento = (int) ($albero->haFiglie($riga['id']) ? $calcolo[$riga['id']]['avanzamento_calcolato'] : $riga['avanzamento']);
            // La spesa di una voce diventata riepilogo non ha un EV da affiancare.
            $spesa = self::eUnAttivita($albero, $riga) ? self::contiDellaRiga($progetto, $albero, $riga)['effettivo'] : null;
            $suo = self::perDiProject((int) $foto['budget'], $avanzamento, 100);
            $ev += $suo;

            if ($spesa !== null) {
                $haSpesa = true;
                $speso += $spesa;
                $evConSpesa += $suo;
            }

            if ($avanzamento > 0) {
                $avanzate++;
                $conSpesa += $spesa !== null ? 1 : 0;
            }
        }

        $pv = self::pvAl($valore, $giorno);
        $rapporto = fn (int $sopra, int $sotto) => $sotto === 0 ? null : self::quantitaDiProject((int) round($sopra * 100 / $sotto));
        $radici = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga)['effettivo'], $albero->figlie(null));

        return [
            'pv' => $pv, 'ev' => $ev, 'ac' => self::sommaDiProject([...$radici, self::spesaEliminataDiProject($progetto)]),
            'spi' => $rapporto($ev, $pv), 'cpi' => $haSpesa ? $rapporto($evConSpesa, $speso) : null,
            'copertura' => ['avanzate' => $avanzate, 'con_spesa' => $conSpesa],
        ];
    }

    /** `spi` e `cpi` sul progetto: solo a chi li legge, con gli indici accesi e un piano iniziale. */
    private function spiECpi(array $progetto, string $accesso): array
    {
        $iniziale = self::indiciAccesi($progetto) && self::leggeGliIndiciInProject($accesso) ? $this->pianoInizialeInVigore($progetto['id']) : null;

        if ($iniziale === null) {
            return ['spi' => null, 'cpi' => null];
        }

        $numeri = $this->numeriAl($progetto, $iniziale, $this->valoreGuadagnato($progetto, $iniziale), self::oggiAcquistoCrm());

        return ['spi' => $numeri['spi'], 'cpi' => $numeri['cpi']];
    }

    /** La foto di adesso (Rapporti::foto): il giorno è la data di stato. @return array<string, mixed> */
    private function fotoDelRapporto(array $progetto, string $oggi): array
    {
        $indici = array_fill_keys(self::INDICI_DEL_RAPPORTO, null);
        $iniziale = self::indiciAccesi($progetto) ? $this->pianoInizialeInVigore($progetto['id']) : null;
        $valuta = $progetto['valuta'];

        if ($iniziale !== null) {
            $indici = $this->numeriAl($progetto, $iniziale, $this->valoreGuadagnato($progetto, $iniziale), $oggi);
            $valuta = $iniziale['valuta'];
        }

        return $indici + [
            'valuta' => $valuta,
            'fine' => self::riassuntiDelPiano($progetto)['fine_prevista'],
            'rischi_alti' => count(array_filter($this->vociDelRegistro($progetto['id'], 'rischi'), fn (array $voce) => ! $voce['derivata']
                && $voce['dati']['stato'] !== 'chiuso' && $voce['dati']['probabilita'] * $voce['dati']['impatto'] >= self::RISCHIO_ALTO)),
            'questioni_aperte' => count(array_filter($this->vociDelRegistro($progetto['id'], 'questioni'), fn (array $voce) => $voce['dati']['stato'] !== 'risolta')),
            'richieste_aperte' => count(array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $progetto['id'] && in_array($r['stato'], self::RICHIESTE_APERTE, true))),
        ];
    }

    private function settimanaMancante(array $progetto): bool
    {
        if ($this->statoDiProject($progetto) === 'chiuso' || $this->pianoInizialeInVigore($progetto['id']) === null) {
            return false;
        }

        $oggi = CarbonImmutable::parse(self::oggiAcquistoCrm(), 'UTC');
        $primo = ($this->impostazioniDiProject[$progetto['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT)['primo_giorno'];
        $inizio = $oggi->subDays($primo === 'domenica' ? $oggi->dayOfWeek : $oggi->dayOfWeekIso - 1)->format('Y-m-d');

        return array_filter($this->rapportiDiProject[$progetto['id']] ?? [], fn (array $r) => $r['tipo'] === 'periodico' && $r['data_stato'] >= $inizio) === [];
    }

    /** Lo schema `RapportoDiStato` per chi ha quell'accesso. @return array<string, mixed> */
    private function voceRapporto(array $progetto, array $rapporto, string $accesso): array
    {
        $foto = $rapporto['foto'];
        $denaro = fn (?int $importo) => $importo === null ? null : ['importo' => $importo, 'valuta' => $foto['valuta']];
        $forma = [
            'id' => $rapporto['id'], 'tipo' => $rapporto['tipo'], 'data_stato' => $rapporto['data_stato'],
            'pv' => $denaro($foto['pv']), 'ev' => $denaro($foto['ev']), 'ac' => $denaro($foto['ac']),
            'spi' => $foto['spi'], 'cpi' => $foto['cpi'], 'copertura' => $foto['copertura'], 'fine' => $foto['fine'],
            'rischi_alti' => $foto['rischi_alti'], 'questioni_aperte' => $foto['questioni_aperte'], 'richieste_aperte' => $foto['richieste_aperte'],
            'commento' => $rapporto['commento'], 'creato_da' => $this->personaDiUnProgetto($progetto['workspace'], $rapporto['creato_da']),
            'creato_il' => self::iso($rapporto['creato_il']),
        ];
        // Da spenti gli indici non escono da nessuna parte; chi non li legge non ha nemmeno il commento.
        $nascosti = [
            ...(self::indiciAccesi($progetto) ? [] : self::INDICI_DEL_RAPPORTO),
            ...(self::leggeGliIndiciInProject($accesso) ? [] : ['commento', ...self::INDICI_DEL_RAPPORTO]),
        ];

        return array_replace($forma, array_fill_keys($nascosti, null));
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaRapportiDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $rapporti = $this->rapportiDiProject[$suo['id']] ?? [];
        $posizione = fn (string $id) => [$id];

        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.rapporti.elenca', 'id',
            fn () => array_map(fn (string $id) => ['id' => $id], array_keys($rapporti)), fn (array $voce) => [$voce['id']], $posizione, true);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if ($accesso === 'membro') {
            throw new Problema('permesso_negato');
        }

        return [$stato, [
            'data' => array_map(fn (array $voce) => $this->voceRapporto($suo, $rapporti[$voce['id']], $accesso), $pagina['data']),
            'successivo' => $pagina['successivo'],
            'settimana_mancante' => $this->settimanaMancante($suo),
        ]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRapportoDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        // Anche la ripetizione di una crea vuole chi gestisce.
        $this->soloChiGestisceIlProgetto($this->progettoColPiano($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.rapporti.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $campi = $this->testi->validaCorpo($corpo, ['tipo' => ['bail', 'sometimes', 'required', 'string', Rule::in(['periodico', 'eccezione'])]]);
            $tipo = $campi['tipo'] ?? 'periodico';

            if ($tipo === 'eccezione' && $suo['tipo'] !== 'prince2') {
                throw $this->erroreCrm('tipo', 'validation.in', 'valore_non_ammesso', ['attribute' => $this->testi->nome('tipo')]);
            }

            if ($this->pianoInizialeInVigore($suo['id']) === null) {
                throw new Problema('piano_non_approvato');
            }

            $oggi = self::oggiAcquistoCrm();
            $id = self::id();
            $this->rapportiDiProject[$suo['id']][$id] = [
                'id' => $id, 'tipo' => $tipo, 'data_stato' => $oggi, 'foto' => $this->fotoDelRapporto($suo, $oggi), 'commento' => null,
                'creato_da' => $chi['persona'], 'creato_il' => now()->toImmutable()->startOfMillisecond(),
            ];

            return [201, ['data' => ['id' => $id]], $this->ricordaScritturaDiRegistro($suo, $chi, [['cosa' => 'rapporto', 'riga_id' => $id]])];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaRapportoDiProject(Request $richiesta, array $corpo, string $progetto, string $rapporto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, ['commento' => ['bail', 'present', 'nullable', 'string', 'max:10000']]);
        $id = strtolower($rapporto);

        if (! isset($this->rapportiDiProject[$suo['id']][$id])) {
            throw new Problema('non_trovato');
        }

        $this->rapportiDiProject[$suo['id']][$id]['commento'] = $campi['commento'];

        return [200, ['data' => $this->voceRapporto($suo, $this->rapportiDiProject[$suo['id']][$id], 'gestisce')]];
    }

    /** L'«Annulla» della creazione toglie il rapporto, anche commentato. */
    private function annullaScritturaDiRapporto(array $progetto, array $scrittura): void
    {
        $id = $scrittura['cambi'][0]['riga_id'];
        isset($this->rapportiDiProject[$progetto['id']][$id]) || throw new Problema('modificato_dopo');
        unset($this->rapportiDiProject[$progetto['id']][$id]);
    }
}
