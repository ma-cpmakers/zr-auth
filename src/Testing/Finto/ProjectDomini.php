<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * I 26 task dei tre domini dell'ECO 2026 di un progetto PMP nel backoffice finto (#4620, zr-project R-31): la stessa regola di
 * DominiController e di App\Project\Domini, task per task e nell'ordine dell'ECO. Si legge e basta. I conteggi li ricevono tutti gli
 * accessi, nomi e testi mai; gli importi solo `gestisce` e lo sponsor, a ogni altro valgono `null`.
 */
trait ProjectDomini
{
    private const CODICI_DEI_DOMINI = [
        '1.1', '1.2', '1.3', '1.4', '1.5', '1.6', '1.7', '1.8', '2.1', '2.2', '2.3', '2.4', '2.5', '2.6', '2.7', '2.8', '2.9', '2.10',
        '3.1', '3.2', '3.3', '3.4', '3.5', '3.6', '3.7', '3.8',
    ];

    private const SEGNI_DEGLI_ARTEFATTI = ['creato', 'rivisto', 'aggiornato', 'accessibile'];

    /** @return array{int, array<string, mixed>} */
    private function mostraDominiDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);

        if ($suo['tipo'] !== 'pmp') {
            throw new Problema('non_trovato');
        }

        $accesso = $this->accessoAlProgetto($suo, $chi);

        if (! in_array($accesso, ['gestisce', 'sponsor', 'lettura'], true)) {
            throw new Problema('permesso_negato');
        }

        return [200, ['data' => ['task' => $this->taskDeiDomini($suo, $accesso)]]];
    }

    /** @return list<array{codice: string, stato: string, valori: array<string, mixed>}> */
    private function taskDeiDomini(array $progetto, string $accesso): array
    {
        $id = $progetto['id'];
        $conImporti = $accesso === 'gestisce' || $accesso === 'sponsor';
        $denaro = fn (?int $importo) => $conImporti && $importo !== null ? ['importo' => $importo, 'valuta' => $progetto['valuta']] : null;
        $scritto = fn (mixed $testo) => is_string($testo) && trim($testo) !== '';
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto);
        $campi = $this->campiDelMetodoScritti($id)['dati'] ?? [];
        $campo = fn (string $nome) => $scritto($campi[$nome] ?? null);
        $dati = fn (string $tabella) => array_map(fn (array $riga) => $riga['dati'], array_values($this->righeDellaTabella($id, $tabella)));
        $registro = fn (string $nome) => array_map(fn (array $voce) => $voce['dati'], array_values($this->vociDelRegistro($id, $nome)));
        $stati = array_column(array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $id), 'stato');
        $daDecidere = count(array_filter($stati, fn (string $stato) => in_array($stato, self::RICHIESTE_APERTE, true)));

        // 1.3 e 2.4: le risorse, le persone senza ruolo e quelle oltre la capacità senza che il sovraccarico sia accettato.
        $risorse = $progetto['risorse'];
        $senzaRuolo = count(array_filter($risorse, fn (array $r) => in_array($r['tipo'], self::RISORSE_PERSONE, true) && ! $scritto($r['ruolo'])));
        $carico = $this->caricoDiProject($progetto);
        $accettate = self::oreAccettate($progetto);
        $sovraccariche = count(array_filter($risorse, function (array $r) use ($carico, $accettate) {
            if (! in_array($r['tipo'], self::RISORSE_CON_ORE, true) || ! isset($carico['ore'][$r['id']])) {
                return false;
            }

            foreach ($carico['settimane'] as $settimana) {
                if (self::oltreLaCapacita($carico, $r, $settimana) && ! self::cellaCoperta($carico, $accettate, $r['id'], $settimana)) {
                    return true;
                }
            }

            return false;
        }));
        $attivita = array_filter($progetto['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga));
        $senzaResponsabile = array_filter($attivita, fn (array $riga) => (int) $riga['durata'] > 0 && ! isset($risorse[$riga['responsabile_risorsa_id'] ?? ''])) !== [];

        // 1.4 e 1.5: le sole righe scritte dello Stakeholder register.
        $stakeholder = array_map(fn (array $voce) => $voce['dati'], array_values(array_filter($this->vociDelRegistro($id, 'stakeholder'), fn (array $voce) => ! $voce['derivata'])));
        $influenzaAlta = array_filter($stakeholder, fn (array $voce) => ($voce['influenza'] ?? null) === 'alto');
        $senzaCoinvolgimento = array_filter($influenzaAlta, fn (array $voce) => ! $scritto($voce['coinvolgimento'] ?? null));
        $conAspettative = array_filter($stakeholder, fn (array $voce) => $scritto($voce['aspettative'] ?? null));

        // 2.x: il piano iniziale, i pacchetti e la fine.
        $iniziale = $this->pianoInizialeInVigore($id);
        $pacchetti = array_filter($progetto['righe'], fn (array $riga) => $riga['genere'] === 'voce' && $riga['tipo'] === 'pacchetto');
        $conDeliverable = array_filter($pacchetti, fn (array $riga) => $scritto($riga['deliverable'] ?? null));
        $consegnati = array_filter($conDeliverable, fn (array $riga) => $calcolo['righe'][$riga['id']]['avanzamento_calcolato'] === 100);
        $fine = self::riassuntiDelPiano($progetto)['fine_prevista'];
        $scostamento = $iniziale === null || $iniziale['fine'] === null || $fine === null ? null : $this->calendarioDelValore($progetto)->distanza($iniziale['fine'], $fine);
        $artefatti = $dati('artefatti');
        $completi = array_filter($artefatti, fn (array $dato) => ! in_array(false, array_map(fn (string $segno) => ($dato[$segno] ?? false) === true, self::SEGNI_DEGLI_ARTEFATTI), true));
        $segni = array_sum(array_map(fn (array $dato) => count(array_filter(self::SEGNI_DEGLI_ARTEFATTI, fn (string $segno) => ($dato[$segno] ?? false) === true)), $artefatti));
        $contratti = array_map(fn (array $dato) => $dato['valore']['importo'] ?? null, $dati('approvvigionamenti'));
        $chiusura = $this->segniDellaChiusura($progetto);

        // 3.x: richieste, questioni, rischi.
        $rischi = array_filter($registro('rischi'), fn (array $voce) => ($voce['stato'] ?? null) !== 'chiuso');
        $alti = array_filter($rischi, fn (array $voce) => (int) ($voce['probabilita'] ?? 0) * (int) ($voce['impatto'] ?? 0) >= 12);
        $questioni = count(array_filter($registro('questioni'), fn (array $voce) => ($voce['stato'] ?? null) !== 'risolta'));
        $impedimenti = count(array_filter($dati('impedimenti'), fn (array $dato) => ($dato['stato'] ?? null) === 'aperto'));
        $lezioni = count($registro('lezioni'));
        $rapporti = count(array_filter($this->rapportiDiProject[$id] ?? [], fn (array $r) => $r['tipo'] === 'periodico'));
        $settimana = ($rapporti > 0 || ($progetto['chiuso_il'] ?? null) !== null) && ! $this->settimanaMancante($progetto);
        $bac = self::bacDiProject($progetto);
        $riserva = $progetto['riserva'];
        $radici = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga), $albero->figlie(null));
        $ac = (int) self::sommaDiProject([...array_column($radici, 'effettivo'), self::spesaEliminataDiProject($progetto)]);
        $giorni = $progetto['delega_giorni'] ?? 10;
        $stato = fn (bool $fuori, bool $daGuardare) => $fuori ? 'fuori' : ($daGuardare ? 'da_guardare' : 'a_posto');

        $valori = [
            '1.1' => [['obiettivo' => $scritto($progetto['obiettivo']), 'perche' => $scritto($progetto['perche'])], ! $scritto($progetto['obiettivo']) ? 'da_guardare' : 'a_posto'],
            '1.2' => [['regole' => $campo('gruppo_regole')], ! $campo('gruppo_regole') ? 'da_guardare' : 'a_posto'],
            '1.3' => [
                ['risorse' => count($risorse), 'senza_ruolo' => $senzaRuolo, 'stile' => $campo('gruppo_stile'), 'sovraccariche' => $sovraccariche],
                $stato($sovraccariche > 1, $sovraccariche > 0 || $senzaRuolo > 0),
            ],
            '1.4' => [
                ['stakeholder' => count($stakeholder), 'influenza_alta' => count($influenzaAlta), 'senza_coinvolgimento' => count($senzaCoinvolgimento)],
                $stato(false, $senzaCoinvolgimento !== []),
            ],
            '1.5' => [['con_aspettative' => count($conAspettative), 'scritte' => count($stakeholder)], $stato(false, count($conAspettative) < count($stakeholder))],
            '1.6' => [
                ['richieste' => count($stati), 'da_decidere' => $daDecidere, 'rifiutate' => count(array_filter($stati, fn (string $s) => $s === 'rifiutata'))],
                $stato(false, $daDecidere > 0),
            ],
            '1.7' => [['lezioni' => $lezioni], $stato(false, $lezioni === 0)],
            '1.8' => [
                ['rapporti' => $rapporti, 'settimana' => $settimana],
                $stato(false, ! $settimana),
            ],
            '2.1' => [
                ['piano_iniziale' => $iniziale['versione'] ?? null, 'approccio' => $campi['approccio'] ?? null, 'stato_documento' => null],
                $stato(false, $iniziale === null),
            ],
            '2.2' => [
                ['pacchetti' => count($pacchetti), 'senza_deliverable' => count($pacchetti) - count($conDeliverable), 'accordo_il' => $campi['ambito_accordo_il'] ?? null],
                $stato(false, count($pacchetti) > count($conDeliverable) || ($campi['ambito_accordo_il'] ?? null) === null),
            ],
            '2.3' => [['consegnati' => count($consegnati), 'deliverable' => count($conDeliverable)], $stato(false, $conDeliverable === [])],
            '2.4' => [['risorse' => count($risorse), 'sovraccariche' => $sovraccariche], $stato($sovraccariche > 1, $sovraccariche > 0 || $senzaResponsabile)],
            '2.5' => [['contratti' => count($contratti), 'valore' => $denaro(self::sommaDiProject($contratti))], $stato(false, $contratti === [])],
            '2.6' => [['bac' => $denaro($bac), 'riserva' => $denaro($riserva), 'costo_effettivo' => $denaro($ac)], 'a_posto'],
            '2.7' => [
                ['con_requisiti' => count(array_filter($pacchetti, fn (array $riga) => $scritto($riga['requisiti_qualita'] ?? null))), 'pacchetti' => count($pacchetti)],
                $stato(false, array_filter($pacchetti, fn (array $riga) => ! $scritto($riga['requisiti_qualita'] ?? null)) !== []),
            ],
            '2.8' => [
                ['scostamento' => $scostamento, 'fine_prevista' => $fine],
                $stato($scostamento !== null && $scostamento > $giorni, $iniziale === null || ($scostamento !== null && $scostamento > 0)),
            ],
            '2.9' => [
                ['completi' => count($completi), 'artefatti' => count($artefatti), 'avanzamento' => $artefatti === [] ? null : (int) floor($segni * 100 / (count(self::SEGNI_DEGLI_ARTEFATTI) * count($artefatti)) + 0.5)],
                $stato(false, count($completi) < count($artefatti)),
            ],
            '2.10' => [['a_posto' => count(array_filter($chiusura)), 'voci' => count($chiusura)], $stato(false, in_array(false, $chiusura, true))],
            '3.1' => [
                ['governo' => $campo('governo_regole'), 'metriche' => $campo('metriche_successo'), 'soglie' => count($dati('escalation')) + 2],
                $stato(false, ! $campo('governo_regole') || ! $campo('metriche_successo')),
            ],
            '3.2' => [['requisiti' => count($dati('conformita'))], $stato(false, $dati('conformita') === [])],
            '3.3' => [
                ['richieste' => count($stati), 'da_decidere' => $daDecidere, 'autorizzate' => count(array_filter($stati, fn (string $s) => in_array($s, ['autorizzata', 'autorizzata_con_modifiche'], true)))],
                $stato(false, $daDecidere > 0),
            ],
            '3.4' => [['questioni_aperte' => $questioni, 'impedimenti_aperti' => $impedimenti], $stato($questioni > 2, $questioni > 0 || $impedimenti > 0)],
            '3.5' => [['rischi' => count($rischi), 'alti' => count($alti), 'riserva' => $denaro($riserva)], $stato(count($alti) > 2, $alti !== [])],
            '3.6' => [['lezioni' => $lezioni], $stato(false, $lezioni === 0)],
            '3.7' => [['voci' => count($dati('cambiamenti-organizzativi'))], $stato(false, $dati('cambiamenti-organizzativi') === [])],
            '3.8' => [['cambiamenti' => count($dati('ambiente'))], $stato(false, $dati('ambiente') === [])],
        ];

        return array_map(fn (string $codice) => ['codice' => $codice, 'stato' => $valori[$codice][1], 'valori' => $valori[$codice][0]], self::CODICI_DEI_DOMINI);
    }

    /**
     * I cinque segni della vista «Chiusura», nell'ordine in cui escono: deliverable, registri, lezioni, costi, gate.
     *
     * @return array<string, bool>
     */
    private function segniDellaChiusura(array $progetto): array
    {
        $rischi = $this->vociDelRegistro($progetto['id'], 'rischi');
        $questioni = $this->vociDelRegistro($progetto['id'], 'questioni');
        $aperte = count(array_filter($rischi, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'chiuso'))
            + count(array_filter($questioni, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'risolta'));
        $gate = self::gateDiChiusuraDiProject($progetto);

        return [
            'deliverable' => ($progetto['accettazione'] ?? null) !== null,
            'registri' => count($rischi) + count($questioni) > 0 && $aperte === 0,
            'lezioni' => $this->vociDelRegistro($progetto['id'], 'lezioni') !== [],
            'costi' => self::costiConsuntivatiDiProject($progetto),
            'gate' => $gate !== null && ($progetto['righe'][$gate]['gate_stato'] ?? null) === 'approvato',
        ];
    }
}
