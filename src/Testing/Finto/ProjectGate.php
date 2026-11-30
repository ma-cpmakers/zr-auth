<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * I gate di un progetto del backoffice finto (#4582): `project.progetti.gate.elenca`, `.mostra`, `.approvazione.crea` e il suo «Annulla», con
 * le regole di App\Project\Gates e RichiestaDiGate. La richiesta vive sulla riga del gate e non tocca il piano: la versione resta.
 */
trait ProjectGate
{
    /** Ciò che una scrittura ricorda di un gate, e che il suo annullamento rimette. */
    private const CAMPI_DEL_GATE = ['gate_stato' => null, 'gate_richiesto_il' => null, 'gate_richiesto_da' => null];

    /** @return array{int, array<string, mixed>} */
    private function elencaGateDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $fasi = self::fasiDiProject(new AlberoDiProject($suo['righe']));
        $posti = array_flip($fasi);
        // Il cursore è l'id dell'ultima fase: quello di una fase che non c'è più non vale.
        $posizione = fn (string $id) => isset($posti[$id]) ? [sprintf('%05d', $posti[$id])] : null;

        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.gate.elenca', 'id',
            fn () => array_map(fn (string $id) => ['id' => $id], $fasi), fn (array $voce) => $posizione($voce['id']), $posizione);

        return [$stato, [
            'data' => $this->vociGate($suo, array_column($pagina['data'], 'id')),
            'attivita_avanzate_prima_del_gate' => self::avanzatePrimaDelGate($suo),
            'successivo' => $pagina['successivo'],
        ]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraGateDiProject(Request $richiesta, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $gate = self::gateDelProgetto($suo, $riga);
        $fasi = self::fasiDiProject(new AlberoDiProject($suo['righe']));

        return [200, ['data' => $this->vociGate($suo, [$gate['padre_id']])[0] + [
            // Il controllo del budget dice quali budget sono a zero: c'è solo per chi legge il denaro di una riga.
            'controlli' => $this->controlliDelGate($suo, $fasi, $gate['padre_id'], $this->accessoAlProgetto($suo, $chi) === 'gestisce'),
            'decisioni' => [],
            'approva_piano' => array_search($gate['padre_id'], $fasi, true) === 1,
            'versione_piano' => $suo['versione_piano'],
        ]]];
    }

    /** @return array<string, mixed> la riga che è un gate di questo progetto: ogni altra è 404 */
    private static function gateDelProgetto(array $progetto, string $riga): array
    {
        $gate = self::rigaDelProgetto($progetto, $riga);

        return $gate['tipo'] === 'gate' && $gate['padre_id'] !== null ? $gate : throw new Problema('non_trovato');
    }

    /**
     * I controlli secondo la posizione della fase, come App\Project\ControlliDelGate.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<string>  $fasi
     * @return list<array{codice: string, a_posto: bool, quanti: int}>
     */
    private function controlliDelGate(array $progetto, array $fasi, string $fase, bool $vedeICosti): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $mancanti = fn (string $codice, int $quanti) => ['codice' => $codice, 'a_posto' => $quanti === 0, 'quanti' => $quanti];
        $segno = fn (string $codice, bool $aPosto) => $mancanti($codice, $aPosto ? 0 : 1);
        $attivita = array_filter($progetto['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga));
        $posto = (int) array_search($fase, $fasi, true);

        if ($posto === 0) {
            $funzioni = array_column($progetto['nomine'], null, 'funzione');
            $sponsor = isset($funzioni['sponsor_responsabile']);
            $responsabile = $funzioni['pm_responsabile'] ?? null;
            $pm = ($responsabile['campo'] ?? null) === 'utente_id' ? $responsabile['valore'] : null;
            $scheda = array_map(fn (string $campo) => $progetto[$campo], ['nome', 'obiettivo', 'perche', 'inizio', 'fine_desiderata', 'budget_massimo']);
            $sue = [];

            foreach ($albero->discendenti($fase) as $riga) {
                if (self::eUnAttivita($albero, $riga)) {
                    array_push($sue, $riga['responsabile_risorsa_id'], ...array_column(self::assegnazioniDellaRiga($progetto, $albero, $riga), 'risorsa_id'));
                }
            }

            $senza = array_filter(array_intersect_key($progetto['risorse'], array_flip(array_filter($sue))), fn (array $risorsa) => in_array($risorsa['tipo'], self::RISORSE_PERSONE, true)
                && ($risorsa['ruolo'] === null || $risorsa['disponibilita'] === null));

            return [
                $segno('scheda_completa', $sponsor && $responsabile !== null && array_filter($scheda, fn (mixed $valore) => ! filled($valore)) === []),
                $segno('sponsor_indicato', $sponsor),
                // Le righe derivate da Scheda e Risorse non contano: ne serve una scritta nel registro.
                $segno('stakeholder_presente', array_filter($this->vociDelRegistro($progetto['id'], 'stakeholder'), fn (array $voce) => ! $voce['derivata']) !== []),
                $segno('risorse_oltre_pm', array_filter($progetto['risorse'], fn (array $risorsa) => $responsabile === null || ($risorsa['nominato']['utente_id'] ?? null) !== $pm) !== []),
                $mancanti('ruoli_e_disponibilita', count($senza)),
            ];
        }

        if ($posto === 1) {
            $calcolo = self::calcoloDelPiano($progetto)['righe'];
            $senzaVoci = array_filter($fasi, fn (string $id) => array_filter($albero->discendenti($id), fn (array $riga) => $riga['genere'] === 'voce') === []);
            $controlli = [
                $mancanti('fasi_con_voci', count($senzaVoci)),
                $mancanti('pacchetti_con_deliverable', count(array_filter($progetto['righe'], fn (array $riga) => $riga['genere'] === 'voce' && $riga['tipo'] === 'pacchetto' && ! filled($riga['deliverable'])))),
                $mancanti('attivita_con_durata_e_responsabile', count(array_filter($attivita, fn (array $riga) => $riga['durata'] === null || $riga['responsabile_risorsa_id'] === null))),
                $mancanti('gate_con_data', count(array_filter($progetto['righe'], fn (array $riga) => $riga['tipo'] === 'gate' && $calcolo[$riga['id']]['fine'] === null))),
            ];

            if ($vedeICosti) {
                $controlli[] = $mancanti('attivita_con_budget', count(array_filter($attivita, fn (array $riga) => (self::contiDellaRiga($progetto, $albero, $riga)['budget'] ?? 0) === 0)));
            }

            return $controlli;
        }

        if ($posto !== count($fasi) - 1) {
            return [$segno('piano_iniziale_presente', false)];
        }

        $rischi = $this->vociDelRegistro($progetto['id'], 'rischi');
        $questioni = $this->vociDelRegistro($progetto['id'], 'questioni');
        $aperte = count(array_filter($rischi, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'chiuso'))
            + count(array_filter($questioni, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'risolta'));

        return [
            // Senza nessun rischio né questione scritti i registri non risultano chiusi.
            $mancanti('registri_chiusi', $rischi === [] && $questioni === [] ? 1 : $aperte),
            $segno('lezioni_raccolte', $this->vociDelRegistro($progetto['id'], 'lezioni') !== []),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function chiediApprovazioneDiGate(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.gate.approvazione.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga) {
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $this->testi->validaCorpo($corpo, []);
            $gate = self::gateDelProgetto($suo, $riga);

            $prima = self::fotoDelGate($gate);

            match ($prima['gate_stato']) {
                'approvato' => throw new Problema('gate_deciso'),
                'richiesto' => throw new Problema('gate_gia_richiesto'),
                default => null,
            };

            if (self::chiDecideAiGate($suo) === []) {
                throw new Problema('gate_senza_approvatore');
            }

            $ora = now()->toImmutable()->startOfMillisecond();
            $dopo = ['gate_stato' => 'richiesto', 'gate_richiesto_il' => $ora, 'gate_richiesto_da' => $chi['persona']];
            $suo['righe'][$gate['id']] = [...$gate, ...$dopo, 'aggiornata_il' => $ora];
            $suo = $this->salvaProgetto($suo, $chi);
            $id = self::id();
            $this->scrittureDiProject[$id] = [
                'id' => $id, 'progetto' => $suo['id'], 'autore' => $chi['persona'], 'versione' => $suo['versione_piano'],
                'creata_il' => $ora, 'cambi' => [['cosa' => 'gate', 'riga_id' => $gate['id'], 'prima' => $prima, 'dopo' => $dopo]], 'annullata_il' => null,
            ];

            return [201, ['data' => $this->vociGate($suo, [$gate['padre_id']])[0]], ['Annullamento' => $id]];
        });
    }

    /**
     * Rimette il gate com'era, se da allora nessuno lo ha richiesto di nuovo o deciso.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $scrittura
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed> il progetto salvato
     */
    private function annullaScritturaDiGate(array $progetto, array $scrittura, array $chi): array
    {
        $cambio = $scrittura['cambi'][0];
        $gate = $progetto['righe'][$cambio['riga_id']] ?? null;

        if ($gate === null || $gate['tipo'] !== 'gate' || self::fotoDelGate($gate) != $cambio['dopo']) {
            throw new Problema('modificato_dopo');
        }

        $progetto['righe'][$gate['id']] = [...$gate, ...$cambio['prima'], 'aggiornata_il' => now()->toImmutable()->startOfMillisecond()];

        return $this->salvaProgetto($progetto, $chi);
    }

    /**
     * @param  array<string, mixed>  $riga
     * @return array<string, mixed>
     */
    private static function fotoDelGate(array $riga): array
    {
        return [...self::CAMPI_DEL_GATE, ...array_intersect_key($riga, self::CAMPI_DEL_GATE)];
    }

    /** @return list<string> le fasi nell'ordine del piano */
    private static function fasiDiProject(AlberoDiProject $albero): array
    {
        return array_values(array_column(array_filter($albero->figlie(null), fn (array $riga) => $riga['genere'] === 'fase'), 'id'));
    }

    /**
     * Le nomine di chi decide ai gate adesso, nell'ordine di nascita: lo sponsor responsabile, o il comitato quando decide lui.
     *
     * @param  array<string, mixed>  $progetto
     * @return list<array<string, mixed>>
     */
    private static function chiDecideAiGate(array $progetto): array
    {
        $funzione = $progetto['decide'] === 'comitato' ? 'comitato' : 'sponsor_responsabile';
        $nomine = $progetto['nomine'];
        ksort($nomine);

        return array_values(array_filter($nomine, fn (array $nomina) => $nomina['funzione'] === $funzione));
    }

    /** @return array<string, string> il gate di ogni fase che ne ha uno: id della fase => id del gate */
    private static function gatePerFase(array $progetto): array
    {
        $gate = [];

        foreach ($progetto['righe'] as $riga) {
            if ($riga['tipo'] === 'gate' && $riga['padre_id'] !== null) {
                $gate[$riga['padre_id']] = $riga['id'];
            }
        }

        return $gate;
    }

    /**
     * Le attività avanzate in una fase il cui gate precedente non è approvato.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{quante: int, prime: list<array{riga_id: string, codice: string, nome: string}>}
     */
    private static function avanzatePrimaDelGate(array $progetto): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $fasi = self::fasiDiProject($albero);
        $perFase = self::gatePerFase($progetto);
        $attivita = [];

        foreach (array_slice($fasi, 1) as $posto => $fase) {
            $ingresso = $perFase[$fasi[$posto]] ?? null;

            if ($ingresso === null || ($progetto['righe'][$ingresso]['gate_stato'] ?? null) === 'approvato') {
                continue;
            }

            foreach ($albero->discendenti($fase) as $riga) {
                if ($riga['genere'] === 'voce' && ! $albero->haFiglie($riga['id']) && (int) $riga['avanzamento'] > 0) {
                    $attivita[$riga['id']] = $riga['nome'];
                }
            }
        }

        $inOrdine = array_values(array_filter($albero->ordine(), fn (string $id) => isset($attivita[$id])));

        return [
            'quante' => count($inOrdine),
            'prime' => array_map(fn (string $id) => ['riga_id' => $id, 'codice' => $albero->codice($id), 'nome' => $attivita[$id]], array_slice($inOrdine, 0, 3)),
        ];
    }

    /**
     * Una voce per fase, col suo gate quando ce l'ha. I nomi si risolvono alla lettura.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<string>  $fasi
     * @return list<array<string, mixed>>
     */
    private function vociGate(array $progetto, array $fasi): array
    {
        $tutte = self::fasiDiProject(new AlberoDiProject($progetto['righe']));
        $perFase = self::gatePerFase($progetto);
        $calcolo = self::calcoloDelPiano($progetto)['righe'];
        $approvatore = array_map(function (array $nomina) use ($progetto) {
            $nome = $this->voceNomina($nomina, $progetto['workspace'])['nome_visualizzato'];

            return ['nominativo_id' => $nomina['nominativo_id'], 'nome' => $nome, 'rimosso' => $nome === null];
        }, self::chiDecideAiGate($progetto));
        $diGate = fn (string $fase) => isset($perFase[$fase]) ? $progetto['righe'][$perFase[$fase]] : null;

        return array_map(function (string $id) use ($progetto, $tutte, $calcolo, $approvatore, $diGate) {
            $posto = (int) array_search($id, $tutte, true);
            $gate = $diGate($id);
            $prima = $posto > 0 ? $diGate($tutte[$posto - 1]) : null;
            $stato = $gate === null ? null : ($gate['gate_stato'] ?? 'in_preparazione');
            // La prima fase non ha un gate d'ingresso: segue il progetto, che è avviato quando esce da bozza.
            $avviata = $posto === 0 ? $progetto['stato'] !== 'bozza' : ($prima['gate_stato'] ?? null) === 'approvato';
            $avanzamento = $calcolo[$id]['avanzamento_calcolato'];
            $chi = $gate['gate_richiesto_da'] ?? null;
            $persona = $chi === null ? null : ($this->persone[$chi] ?? null);

            return [
                'fase' => [
                    'id' => $id,
                    'nome' => $progetto['righe'][$id]['nome'],
                    'stato' => match (true) {
                        $stato === 'approvato' => 'fatta',
                        ! $avviata => 'non_iniziata',
                        (int) $avanzamento > 0 => 'in_corso',
                        default => 'da_iniziare',
                    },
                    'avanzamento' => $avanzamento,
                    'inizio' => $calcolo[$id]['inizio'],
                    'fine' => $calcolo[$id]['fine'],
                ],
                'gate' => $gate === null ? null : [
                    'riga_id' => $gate['id'],
                    'nome' => $gate['nome'],
                    'data' => $calcolo[$gate['id']]['fine'],
                    'gate_stato' => $stato,
                    'richiesto_il' => isset($gate['gate_richiesto_il']) ? self::iso($gate['gate_richiesto_il']) : null,
                    'richiesto_da' => $chi === null ? null : [
                        'utente_id' => $chi,
                        'nome' => trim(($persona['nome'] ?? '').' '.($persona['cognome'] ?? '')) ?: null,
                        'attiva' => isset($this->membri[$progetto['workspace']][$chi]),
                    ],
                    'deciso_il' => null,
                    'approvatore' => $approvatore,
                ],
            ];
        }, $fasi);
    }
}
