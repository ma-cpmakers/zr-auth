<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * `project.progetti.piano.anteprime.crea` nel backoffice finto (#4573, zr-project R-10): i conti di App\Project\AnteprimaDelPiano. I
 * cambi si eseguono coi metodi del finto, come per una richiesta di modifica, e lo stato torna com'era.
 */
trait ProjectAnteprime
{
    private const ANTEPRIME_AL_MINUTO = 300;

    /** @return array{int, array<string, mixed>} */
    private function provaUnAnteprima(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);

        if (array_key_exists('richiesta_id', $corpo)) {
            return $this->provaDiChiDecide($richiesta, $corpo, $chi, $suo);
        }

        $this->soloChiGestisceIlProgetto($suo, $chi);
        $this->frena("freni:anteprime:{$chi['workspace']}:{$chi['persona']}", self::ANTEPRIME_AL_MINUTO, 60);
        $this->testi->validaCorpo($corpo, self::regoleDeiCambi());
        // I cambi com'erano nel corpo: `campi` è il corpo di un altro metodo, e lo valida lui.
        $cambi = array_values(Testi::pulisci($corpo)['cambi']);
        $this->formaDeiCambi($suo, $cambi);
        $this->cambiEntroIlTetto($suo, count($cambi));

        $id = $suo['id'];
        $comEra = $this->statoDiProjectPerUnaProva();
        $iniziale = $this->pianoInizialeInVigore($id);
        $misura = $this->misuraDelPiano($suo, $iniziale);
        $oltre = $this->settimaneOltreLaCapacita($suo);
        $versione = $suo['versione_piano'];
        $voci = count($this->cronologieDiProject[$id] ?? []);

        try {
            $esito = $this->eseguiICambi($richiesta, $id, $cambi);

            if (isset($esito['rifiuto'])) {
                throw $this->cambioRifiutatoDallAnteprima(...$esito['rifiuto']);
            }

            $dopo = $this->progettiDiProject[$id];
            $toccati = array_filter(array_slice($this->cronologieDiProject[$id] ?? [], $voci), fn (array $v) => $v['gruppo'] !== null);
            $effetto = $this->esitoDeiCambi($id, $iniziale, $misura, array_column($toccati, 'gruppo'));
            $dati = [
                'cambi' => array_map(fn (array $cambio) => ($cambio['campi'] ?? null) === [] ? array_replace($cambio, ['campi' => (object) []]) : $cambio, $esito['cambi']),
                'righe' => self::righeDellAnteprima($suo, $dopo, $esito['temporanei']),
                'effetto' => $effetto['effetto'],
                'fuori_delega' => $effetto['motivi'] !== [],
                'motivi' => $effetto['motivi'],
                'chi_decide' => [],
                'risorse_oltre' => self::risorseOltreCambiate($oltre, $this->settimaneOltreLaCapacita($dopo), $suo['risorse'] ?? []),
                'spostamenti' => self::spostamentiDellAnteprima($suo, $dopo, $esito['spostati']),
            ];
        } finally {
            $this->rimettiLoStatoDiProject($comEra);
        }

        if ($iniziale !== null) {
            $oggi = $this->progettiDiProject[$id];
            $comeRichiesta = ['stato' => 'da_decidere', 'motivi' => $dati['motivi'], 'effetto' => $dati['effetto']];
            $dati['chi_decide'] = array_map(fn (string $nominativo) => $this->nomeDelNominativo($nominativo, $oggi['workspace']), $this->aChiVaLaRichiesta($oggi, $comeRichiesta));
        }

        return [200, ['data' => $dati, 'versione_piano' => $versione]];
    }

    /**
     * L'anteprima di chi decide (#4583, T19.11): l'effetto coi valori che autorizzerebbe, con gli errori della decisione.
     *
     * @param  array<string, mixed>  $corpo
     * @param  array<string, mixed>  $chi
     * @param  array<string, mixed>  $suo  il progetto
     * @return array{int, array<string, mixed>}
     */
    private function provaDiChiDecide(Request $richiesta, array $corpo, array $chi, array $suo): array
    {
        $id = Testi::pulisci($corpo)['richiesta_id'] ?? null;
        $sua = is_string($id) ? ($this->richiesteDiProject[strtolower($id)] ?? null) : null;
        $sua = $sua !== null && $sua['progetto'] === $suo['id'] ? $sua : null;

        if ($sua !== null) {
            $this->soloChiPuoDecidereLaRichiesta($suo, $chi, $sua);
        }

        $this->frena("freni:anteprime:{$chi['workspace']}:{$chi['persona']}", self::ANTEPRIME_AL_MINUTO, 60);
        $this->testi->validaCorpo($corpo, [
            'richiesta_id' => ['bail', 'required', 'string', 'max:64'],
            'valori_autorizzati' => ['bail', 'sometimes', 'array', 'list', 'max:'.self::CAMBI_DI_UNA_RICHIESTA],
            'valori_autorizzati.*' => ['bail', 'required', 'array:indice,campi'],
            'valori_autorizzati.*.indice' => ['bail', 'required', 'integer:strict', 'min:0'],
            'valori_autorizzati.*.campi' => ['bail', 'required', 'array'],
        ]);
        $valori = array_values(Testi::pulisci($corpo)['valori_autorizzati'] ?? []);

        if ($sua === null) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('validation.exists', ['attribute' => 'richiesta_id']), 'regola' => 'non_trovato', 'pointer' => '#/richiesta_id',
            ]]);
        }

        if (! in_array($sua['stato'], self::RICHIESTE_APERTE, true)) {
            throw new Problema('richiesta_gia_decisa');
        }

        if (count($sua['cambi']) > $this->cambiProvabili($suo)) {
            throw new Problema('richiesta_non_applicabile', estensioni: ['pointer' => '#/cambi']);
        }

        $this->controllaIValoriAutorizzati($sua, $valori);
        $versione = $suo['versione_piano'];
        $prova = $this->provaDeiCambi($richiesta, $suo, $this->cambiAutorizzati($suo, $sua, $valori));

        if (isset($prova['rifiuto'])) {
            throw $this->rifiutoDellaDecisione($suo, $sua, $valori, ...$prova['rifiuto']);
        }

        return [200, ['data' => ['effetto' => $this->effettoDiOggi($suo, $prova['effetto'], 'gestisce')], 'versione_piano' => $versione]];
    }

    /** Il codice è quello della scrittura, col puntatore sul cambio; un oggetto che non c'è è `dati_non_validi`. */
    private function cambioRifiutatoDallAnteprima(int $n, Problema $suo, string $chiave): Problema
    {
        $errori = $this->erroriDelCambio($n, $suo, $chiave);

        return in_array($suo->codice, ['dati_non_validi', 'non_trovato'], true)
            ? new Problema('dati_non_validi', $errori)
            : new Problema($suo->codice, $errori, $suo->header, $suo->estensioni, $suo->verifica, $suo->limite, $suo->tetto);
    }

    /** @return array<string, list<string>> per risorsa con ore, le settimane oltre la capacità, accettate o no */
    private function settimaneOltreLaCapacita(array $progetto): array
    {
        $carico = $this->caricoDiProject($progetto);
        $oltre = [];

        foreach ($progetto['risorse'] ?? [] as $id => $risorsa) {
            if (! in_array($risorsa['tipo'], self::RISORSE_CON_ORE, true) || ! isset($carico['ore'][$id])) {
                continue;
            }

            $sue = array_values(array_filter($carico['settimane'], fn (string $settimana) => self::oltreLaCapacita($carico, $risorsa, $settimana)));

            if ($sue !== []) {
                $oltre[(string) $id] = $sue;
            }
        }

        return $oltre;
    }

    /** @return list<array<string, mixed>> le righe nate e quelle con date o forma diverse, nell'ordine dell'albero di dopo */
    private static function righeDellAnteprima(array $prima, array $dopo, array $temporanei): array
    {
        $erano = self::calcoloDelPiano($prima)['righe'];
        $sono = self::calcoloDelPiano($dopo)['righe'];
        $date = fn (array $r) => [$r['inizio'], $r['fine'], $r['riepilogo']];
        $cambiate = [];

        foreach ((new AlberoDiProject($dopo['righe']))->ordine() as $id) {
            $era = $erano[$id] ?? null;

            if ($era !== null && $date($era) === $date($sono[$id])) {
                continue;
            }

            $cambiate[] = [
                'id' => $era === null ? null : (string) $id,
                'riferimento_temporaneo' => $era === null ? ($temporanei[$id] ?? null) : null,
                'genere' => $dopo['righe'][$id]['genere'],
                'riepilogo' => $sono[$id]['riepilogo'],
                'inizio' => $sono[$id]['inizio'],
                'fine' => $sono[$id]['fine'],
            ];
        }

        return $cambiate;
    }

    /** @return list<array{risorsa_id: string|null, settimane_prima: list<string>, settimane_dopo: list<string>}> */
    private static function risorseOltreCambiate(array $prima, array $dopo, array $cerano): array
    {
        $ids = array_keys($prima + $dopo);
        sort($ids, SORT_STRING);
        $cambiate = [];

        foreach ($ids as $id) {
            if (($prima[$id] ?? []) !== ($dopo[$id] ?? [])) {
                $cambiate[] = ['risorsa_id' => isset($cerano[$id]) ? (string) $id : null, 'settimane_prima' => $prima[$id] ?? [], 'settimane_dopo' => $dopo[$id] ?? []];
            }
        }

        return $cambiate;
    }

    /** @return list<array<string, mixed>> per ogni spostamento, chi stava sopra la voce e non ci sta più, e chi ci sta adesso */
    private static function spostamentiDellAnteprima(array $prima, array $dopo, array $spostati): array
    {
        $alberi = [new AlberoDiProject($prima['righe']), new AlberoDiProject($dopo['righe'])];
        $calcoli = [self::calcoloDelPiano($prima)['righe'], self::calcoloDelPiano($dopo)['righe']];
        $sopra = function (?string $id, int $primo) use ($alberi): array {
            $catena = [];

            while ($id !== null && ($riga = $alberi[$primo]->riga($id) ?? $alberi[1 - $primo]->riga($id)) !== null) {
                $catena[] = $id;
                $id = $riga['padre_id'];
            }

            return $catena;
        };
        $budget = fn (array $progetto, int $lato, string $id) => isset($progetto['righe'][$id])
            ? self::contiDellaRiga($progetto, $alberi[$lato], $progetto['righe'][$id])['budget'] : null;
        $voce = function (string $id) use ($prima, $dopo, $calcoli, $budget): array {
            [$era, $sara] = [$budget($prima, 0, $id), $budget($dopo, 1, $id)];

            return [
                'id' => isset($prima['righe'][$id]) ? $id : null,
                'nome' => $dopo['righe'][$id]['nome'] ?? $prima['righe'][$id]['nome'],
                'giorni_prima' => $calcoli[0][$id]['durata_calcolata'] ?? null,
                'giorni_dopo' => $calcoli[1][$id]['durata_calcolata'] ?? null,
                'budget_prima' => $era === null ? null : ['importo' => $era, 'valuta' => $prima['valuta']],
                'budget_dopo' => $sara === null ? null : ['importo' => $sara, 'valuta' => $dopo['valuta']],
            ];
        };
        $elenco = [];

        foreach ($spostati as $indice => [$da, $a]) {
            $vecchi = $sopra($da, 0);
            $nuovi = $sopra($a, 1);
            $elenco[] = [
                'indice' => $indice,
                'perdono' => array_map($voce, array_values(array_diff($vecchi, $nuovi))),
                'prendono' => array_map($voce, array_values(array_diff($nuovi, $vecchi))),
            ];
        }

        return $elenco;
    }
}
