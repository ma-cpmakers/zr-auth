<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * Le tolleranze di un progetto PRINCE2 nel backoffice finto (#4620, zr-project R-31): la stessa regola di TolleranzeController e
 * di App\Project\Tolleranze. Si misura sulla previsione (il maggiore fra il budget di oggi e la spesa dichiarata) contro il piano
 * iniziale; le due tolleranze sono i limiti della delega; la sola lettura non riceve gli importi e per lei gli stati si calcolano
 * senza i costi.
 */
trait ProjectTolleranze
{
    private const AREE_DELLE_TOLLERANZE = ['benefici', 'costi', 'tempistica', 'qualita', 'ambito', 'sostenibilita', 'rischio'];

    private const ORDINE_DEGLI_STATI = ['a_posto', 'da_guardare', 'fuori'];

    /** @return array{int, array<string, mixed>} */
    private function mostraTolleranzeDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);

        if ($suo['tipo'] !== 'prince2') {
            throw new Problema('non_trovato');
        }

        $accesso = $this->accessoAlProgetto($suo, $chi);

        if (! in_array($accesso, ['gestisce', 'sponsor', 'lettura'], true)) {
            throw new Problema('permesso_negato');
        }

        return [200, ['data' => $this->voceTolleranze($suo, $accesso)]];
    }

    /** @return array<string, mixed> */
    private function voceTolleranze(array $progetto, string $accesso): array
    {
        $conCosti = $accesso === 'gestisce' || $accesso === 'sponsor';
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto);
        $calendario = $this->calendarioDelValore($progetto);
        $iniziale = $this->pianoInizialeInVigore($progetto['id']);
        $foto = $iniziale === null ? [] : $iniziale['righe'];
        $perFase = self::gatePerFase($progetto);
        $giorni = $progetto['delega_giorni'] ?? 10;
        $percentuale = $progetto['delega_costi'] ?? 500;
        $denaro = fn (?int $importo) => $conCosti && $importo !== null ? ['importo' => $importo, 'valuta' => $progetto['valuta']] : null;

        $fasi = array_map(function (string $id) use ($progetto, $albero, $calcolo, $calendario, $foto, $perFase, $giorni, $percentuale, $conCosti, $denaro) {
            $riga = $progetto['righe'][$id];
            $date = $calcolo['righe'][$id];
            $sue = array_values(array_filter($foto, fn (array $voce) => $voce['fase_id'] === $id));
            $fineIniziale = array_filter(array_column($sue, 'fine'), fn (?string $fine) => $fine !== null);
            $fineIniziale = $fineIniziale === [] ? null : max($fineIniziale);
            $scostamento = $fineIniziale === null || $date['fine'] === null ? null : $calendario->distanza($fineIniziale, $date['fine']);
            $tempistica = ['scostamento' => $scostamento, 'stato' => $scostamento === null ? null : self::statoDellaTolleranza($scostamento, $giorni)];
            $conti = self::contiDellaRiga($progetto, $albero, $riga);
            $previsione = max((int) $conti['budget'], (int) $conti['effettivo']);
            [$percento, $statoDeiCosti] = $sue === [] ? [null, null] : self::costoDellaTolleranza($previsione, (int) self::sommaDiProject(array_column($sue, 'budget')), $percentuale);
            $limite = isset($perFase[$id]) ? $progetto['righe'][$perFase[$id]] : null;

            return [
                'fase_id' => $id,
                'nome' => $riga['nome'],
                'dal' => $date['inizio'],
                'al' => $date['fine'],
                'avanzamento' => $date['avanzamento_calcolato'],
                'tempistica' => $tempistica,
                'costi' => [
                    'previsione' => $denaro($previsione),
                    'scostamento' => $conCosti ? $percento : null,
                    'stato' => $conCosti ? $statoDeiCosti : null,
                ],
                'stato' => self::peggioreDegliStati([$tempistica['stato'], $conCosti ? $statoDeiCosti : null]),
                'limite' => $limite === null ? null : ['gate_id' => $limite['id'], 'approvato' => ($limite['gate_stato'] ?? null) === 'approvato'],
            ];
        }, self::fasiDiProject($albero));

        $bac = self::bacDiProject($progetto);
        $radici = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga), $albero->figlie(null));
        $ac = (int) self::sommaDiProject([...array_column($radici, 'effettivo'), self::spesaEliminataDiProject($progetto)]);
        $prevista = self::riassuntiDelPiano($progetto)['fine_prevista'];
        $slitta = $iniziale === null || $iniziale['fine'] === null || $prevista === null ? null : $calendario->distanza($iniziale['fine'], $prevista);
        $statoDelTempo = $slitta === null ? null : self::statoDellaTolleranza($slitta, $giorni);
        [$percentoDelProgetto, $statoDeiCostiDelProgetto] = $iniziale === null ? [null, null] : self::costoDellaTolleranza(max($bac, $ac), $iniziale['bac'], $percentuale);
        $scritto = fn (mixed $testo) => is_string($testo) && trim($testo) !== '';
        $metodo = $this->campiDelMetodoScritti($progetto['id'])['dati'] ?? [];
        $esito = fn (?string $stato) => match (true) {
            $stato === null => 'senza_dati',
            $stato === 'fuori' => 'oltre',
            default => 'dentro',
        };

        return [
            'fase_corrente_id' => self::faseCorrenteDiProject($progetto),
            'limiti_approvati' => count(array_filter($fasi, fn (array $fase) => $fase['limite']['approvato'] ?? false)),
            'limiti' => count(array_filter($fasi, fn (array $fase) => $fase['limite'] !== null)),
            'fuori' => count(array_filter($fasi, fn (array $fase) => $fase['stato'] === 'fuori')),
            'fasi' => $fasi,
            'valore_pianificato' => ['tempistica' => $iniziale['fine'] ?? null, 'costi' => $denaro($iniziale['bac'] ?? null)],
            'delega' => ['giorni' => $giorni, 'percentuale' => self::quantitaDiProject($percentuale)],
            'aree' => array_map(fn (string $area) => ['area' => $area] + match ($area) {
                'tempistica' => ['scostamento' => $slitta, 'esito' => $esito($statoDelTempo)],
                'costi' => $conCosti ? ['scostamento' => $percentoDelProgetto, 'esito' => $esito($statoDeiCostiDelProgetto)] : ['scostamento' => null, 'esito' => null],
                default => ['scostamento' => null, 'esito' => $scritto($metodo["tolleranza_{$area}"]['tolleranza'] ?? null) ? 'senza_dati' : 'non_definita'],
            }, self::AREE_DELLE_TOLLERANZE),
        ];
    }

    /**
     * Lo scostamento di costo in percentuale all'intero più vicino, la metà in su, e lo stato contro la delega (centesimi di percento).
     *
     * @return array{int|null, string|null}
     */
    private static function costoDellaTolleranza(int $previsione, int $iniziale, int $delega): array
    {
        if ($iniziale <= 0) {
            return [null, null];
        }

        $inPiu = $previsione - $iniziale;

        return [(int) floor((200 * $inPiu + $iniziale) / (2 * $iniziale)), self::statoDellaTolleranza($inPiu * 10000, $delega * $iniziale)];
    }

    private static function statoDellaTolleranza(int $misura, int $delega): string
    {
        return match (true) {
            $misura > $delega => 'fuori',
            $misura * 2 > $delega => 'da_guardare',
            default => 'a_posto',
        };
    }

    /** @param list<string|null> $stati */
    private static function peggioreDegliStati(array $stati): ?string
    {
        foreach (array_reverse(self::ORDINE_DEGLI_STATI) as $stato) {
            if (in_array($stato, $stati, true)) {
                return $stato;
            }
        }

        return null;
    }
}
