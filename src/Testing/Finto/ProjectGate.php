<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I gate di un progetto del backoffice finto (#4582): `project.progetti.gate.elenca`, `.mostra`, `.approvazione.crea` e il suo «Annulla», e
 * `.decisioni.crea`, con le regole di App\Project\Gates, RichiestaDiGate e DecisioneSulGate. La richiesta e l'esito vivono sulla riga del
 * gate; solo un'approvazione cambia il piano. Del piano iniziale, che `project.progetti.piani-iniziali.elenca` e `.mostra` leggono, tiene
 * la foto, come App\Project\FormaDelPianoIniziale.
 */
trait ProjectGate
{
    /** Ciò che una scrittura ricorda di un gate, e che il suo annullamento rimette. */
    private const CAMPI_DEL_GATE = ['gate_stato' => null, 'gate_richiesto_il' => null, 'gate_richiesto_da' => null];

    private const ESITI_DI_UN_GATE = ['approvato', 'con_prescrizioni', 'respinto'];

    private const PRESCRIZIONI_DI_UN_GATE = 20;

    /** @var list<array<string, mixed>> le decisioni di tutti i gate, nell'ordine di nascita */
    private array $decisioniDiGate = [];

    /** @var array<string, list<array<string, mixed>>> le versioni del piano iniziale di un progetto, per id, nell'ordine di nascita */
    private array $pianiInizialiDiProject = [];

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
            'decisioni' => $this->decisioniDelGate($suo, $gate['id']),
            'approva_piano' => array_search($gate['padre_id'], $fasi, true) === 1 && ! isset($this->pianiInizialiDiProject[$suo['id']]),
            'versione_piano' => $suo['versione_piano'],
            'documenti' => $this->documentiDelGate($suo, $gate),
            // Sul gate di chiusura c'è anche l'accettazione dei deliverable: chi decide non ha la vista «Chiusura».
        ] + (self::gateDiChiusuraDiProject($suo) === $gate['id'] ? ['accettazione' => $this->voceAccettazioneDeiDeliverable($suo, $chi)] : [])]];
    }

    /** @return array<string, mixed> la riga che è un gate di questo progetto: ogni altra è 404 */
    /**
     * Il primo gate di una fase prima che non è approvato, come App\Project\Gates::precedenteNonApprovato: una fase senza gate non conta e il
     * gate della prima fase non ha precedenti.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $gate
     */
    private static function gatePrecedenteNonApprovato(array $progetto, array $gate): ?string
    {
        $fasi = self::fasiDiProject(new AlberoDiProject($progetto['righe']));
        $posto = array_search($gate['padre_id'], $fasi, true);

        if ($posto === false) {
            return null;
        }

        $perFase = [];

        foreach ($progetto['righe'] as $riga) {
            if ($riga['tipo'] === 'gate' && $riga['padre_id'] !== null) {
                $perFase[$riga['padre_id']] = $riga;
            }
        }

        foreach (array_slice($fasi, 0, $posto) as $fase) {
            if (isset($perFase[$fase]) && ($perFase[$fase]['gate_stato'] ?? null) !== 'approvato') {
                return $perFase[$fase]['id'];
            }
        }

        return null;
    }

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
            return [
                $segno('piano_iniziale_presente', isset($this->pianiInizialiDiProject[$progetto['id']])),
                $segno('rapporto_settimanale', ! $this->settimanaMancante($progetto)),
            ];
        }

        $rischi = $this->vociDelRegistro($progetto['id'], 'rischi');
        $questioni = $this->vociDelRegistro($progetto['id'], 'questioni');
        $aperte = count(array_filter($rischi, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'chiuso'))
            + count(array_filter($questioni, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'risolta'));

        return [
            // Senza nessun rischio né questione scritti i registri non risultano chiusi.
            $mancanti('registri_chiusi', $rischi === [] && $questioni === [] ? 1 : $aperte),
            $segno('lezioni_raccolte', $this->vociDelRegistro($progetto['id'], 'lezioni') !== []),
            $segno('costi_consuntivati', self::costiConsuntivatiDiProject($progetto)),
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

            if (($manca = self::gatePrecedenteNonApprovato($suo, $gate)) !== null) {
                throw new Problema('gate_precedente_non_approvato', estensioni: ['gate_id' => $manca]);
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
     * La decisione di un gate: la registra chi decide, o chi gestisce a nome suo. Con lei nascono la riga nelle Decisioni, una questione per
     * prescrizione e, approvato il gate della seconda fase, il piano iniziale v1. Non ha «Annulla».
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function decidiGateDiProject(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.gate.decisioni.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga) {
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $gate = self::gateDelProgetto($suo, $riga);
            $nomine = self::chiDecideAiGate($suo);
            $sua = array_values(array_filter($nomine, fn (array $n) => $n['campo'] === 'utente_id' && $n['valore'] === $chi['persona']))[0] ?? null;

            if ($sua === null && $this->accessoAlProgetto($suo, $chi) !== 'gestisce') {
                throw new Problema('permesso_negato');
            }

            $dati = $this->testi->validaCorpo($corpo, [
                'esito' => ['bail', 'required', 'string', Rule::in(self::ESITI_DI_UN_GATE)],
                'motivo' => ['bail', 'nullable', 'string', 'max:2000'],
                'prescrizioni' => ['bail', 'sometimes', 'array', 'list', 'max:'.self::PRESCRIZIONI_DI_UN_GATE],
                'prescrizioni.*' => ['bail', 'required', 'string', 'max:2000'],
                'versione_piano' => ['bail', 'required', 'integer:strict', 'min:1'],
                'documenti_letti' => ['bail', 'sometimes', 'array', 'list', 'max:50'],
                'documenti_letti.*' => ['bail', 'required', 'array'],
                'documenti_letti.*.documento_id' => ['bail', 'required', 'string', 'max:26'],
                'documenti_letti.*.versione' => ['bail', 'required', 'integer:strict', 'min:1', 'max:65535'],
            ]);

            if ($dati['esito'] !== 'con_prescrizioni' && ($dati['prescrizioni'] ?? []) !== []) {
                throw $this->erroreCrm('prescrizioni', 'regole.prescrizioni_del_solo_esito', 'campo_vietato', ['attribute' => 'prescrizioni']);
            }

            match ($gate['gate_stato'] ?? null) {
                'approvato' => throw new Problema('gate_deciso'),
                'richiesto' => null,
                default => throw new Problema('gate_non_richiesto'),
            };

            // Si approva solo ciò che si è visto.
            if ($dati['versione_piano'] !== $suo['versione_piano']) {
                throw new Problema('versione_superata');
            }

            if ($nomine === []) {
                throw new Problema('gate_senza_approvatore');
            }

            if (($manca = self::gatePrecedenteNonApprovato($suo, $gate)) !== null) {
                throw new Problema('gate_precedente_non_approvato', estensioni: ['gate_id' => $manca]);
            }

            $esito = $dati['esito'];
            $approvato = $esito === 'approvato';
            $fasi = self::fasiDiProject(new AlberoDiProject($suo['righe']));
            $approvaIlPiano = $approvato && array_search($gate['padre_id'], $fasi, true) === 1 && ! isset($this->pianiInizialiDiProject[$suo['id']]);

            if ($approvaIlPiano && $suo['inizio'] === null) {
                throw new Problema('piano_senza_date');
            }

            // Si approva solo ciò che si è visto: i documenti della fase sono quelli letti, o niente è scritto. Conta solo con «approvato».
            $documenti = $approvato ? $this->documentiDaApprovare($suo, $gate) : [];

            if ($approvato) {
                $chiave = fn (array $voce) => strtolower($voce['documento_id']).'#'.$voce['versione'];
                $attese = array_unique(array_map($chiave, $documenti));
                $viste = array_unique(array_map($chiave, $dati['documenti_letti'] ?? []));
                sort($attese);
                sort($viste);

                if ($attese !== $viste) {
                    throw new Problema('documenti_cambiati');
                }
            }

            $comitato = $suo['decide'] === 'comitato';
            // Il decisore è chi chiama quando decide lui; altrimenti chi la Governance indica, a nome del quale si registra.
            $nomina = $comitato ? $sua : ($sua ?? $nomine[0]);
            $utente = ($nomina['campo'] ?? null) === 'utente_id' ? $nomina['valore'] : null;
            $gestisce = $utente !== null && in_array($this->membri[$chi['workspace']][$utente] ?? null, self::RUOLI_DI_PROJECT, true)
                && $this->accessoAlProgetto($suo, [...$chi, 'persona' => $utente]) === 'gestisce';
            $prescrizioni = $esito === 'con_prescrizioni' ? array_values($dati['prescrizioni'] ?? []) : [];
            $ora = now()->toImmutable()->startOfMillisecond();
            $oggi = $this->oggiDi($chi['persona']);
            $decisore = $comitato ? null : $nomina['nominativo_id'];
            $this->decisioniDiGate[] = [
                'id' => $idDecisione = self::id(), 'progetto' => $suo['id'], 'riga_id' => $gate['id'], 'esito' => $esito, 'motivo' => $dati['motivo'] ?? null,
                'prescrizioni' => $prescrizioni, 'decisore_id' => $decisore, 'comitato' => $comitato, 'decisore_gestisce' => $gestisce,
                'registrata_da' => $comitato || $sua === null ? $chi['persona'] : null, 'creata_il' => $ora,
            ];
            $suo['righe'][$gate['id']] = [...$gate, 'gate_stato' => $esito, 'aggiornata_il' => $ora, ...($approvato ? ['raggiunta_il' => $oggi] : [])];

            if ($approvato) {
                $suo['versione_piano']++;
            }

            // Il paese del calendario si ferma sul progetto col primo piano iniziale.
            if ($approvaIlPiano) {
                $suo['paese'] = $this->paeseDiProject($suo);
            }

            $suo = $this->salvaProgetto($suo, $chi);
            $versione = null;

            // Le versioni emesse passano ad approvate, con la decisione che le ha approvate.
            foreach ($documenti as $voce) {
                $uno = $this->suoDocumento($suo['id'], $voce['documento_id']);
                $uno['versioni'] = array_map(fn (array $v) => $v['numero'] === $voce['versione'] ? [...$v, 'stato' => 'approvato', 'approvata_decisione' => $idDecisione] : $v, $uno['versioni']);
                $this->documentiDiProject[$suo['id']][$uno['id']] = [...$uno, 'stato' => 'approvato'];
            }

            // Come «Gate» stanno in cronologia la decisione e il piano che nasce.
            $inCronologia = fn (string $tipo, string $id, string $nome, string $dato, mixed $prima, mixed $dopo) => $this->cronologieDiProject[$suo['id']][] = [
                'id' => self::id(), 'creata_il' => $ora, 'autore_id' => $chi['persona'], 'oggetto_tipo' => $tipo, 'oggetto_id' => $id, 'oggetto_nome' => $nome,
                'nominativo' => null, 'dato' => $dato, 'gruppo' => null, 'prima' => $prima, 'dopo' => $dopo, 'via' => 'gate', 'decisore_gestisce' => $gestisce,
            ];
            $inCronologia('riga', $gate['id'], $gate['nome'], 'gate_decisione', 'richiesto', $esito);

            if ($approvaIlPiano) {
                $this->pianiInizialiDiProject[$suo['id']] = [self::fotoDelPiano($suo, $fasi, $gate['id'], $decisore, $ora)];
                $versione = 1;
                $inCronologia('progetto', $suo['id'], $suo['nome'], 'piano_iniziale', null, $versione);
            }

            $this->rigaDiRegistroNataDaSola($suo, 'decisioni', ['nominato_id' => $decisore], [
                'testo' => null, 'data' => $oggi, 'riferimento' => ['gate_id' => $gate['id']],
                'esito' => ['gate_nome' => $gate['nome'], 'esito' => $esito, 'comitato' => $comitato, 'piano_iniziale_versione' => $versione],
            ]);

            foreach ($prescrizioni as $testo) {
                $this->rigaDiRegistroNataDaSola($suo, 'questioni', [], ['testo' => $testo, 'priorita' => 'alta', 'gate_id' => $gate['id']], $oggi);
            }

            // Una decisione non ha una pagina sua (si legge col gate): niente Location.
            return [201, ['data' => ['gate_stato' => $esito, 'piano_iniziale_versione' => $versione]], []];
        });
    }

    /**
     * La foto delle voci senza figlie, comprese quelle senza date, coi codici e i nomi di adesso; le ore in centesimi.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<string>  $fasi
     * @return array<string, mixed>
     */
    private static function fotoDelPiano(array $progetto, array $fasi, string $gate, ?string $decisore, mixed $ora): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto);
        $righe = [];

        foreach ($albero->ordine() as $id) {
            if ($albero->haFiglie($id)) {
                continue;
            }

            $riga = $progetto['righe'][$id];
            $fase = $riga;

            while ($fase !== null && ! in_array($fase['id'], $fasi, true)) {
                $fase = $albero->riga($fase['padre_id']);
            }

            $conti = self::contiDellaRiga($progetto, $albero, $riga);
            $date = $calcolo['righe'][$id];
            $righe[] = [
                'riga_id' => $id, 'codice' => $albero->codice($id), 'nome' => $riga['nome'], 'genere' => $riga['genere'],
                'inizio' => $date['inizio'], 'fine' => $date['fine'], 'durata' => $riga['genere'] === 'voce' ? $riga['durata'] : null,
                'ore' => $conti['ore'], 'budget' => $conti['budget'],
                'responsabile_id' => $progetto['risorse'][$riga['responsabile_risorsa_id'] ?? '']['nominativo_id'] ?? null,
                'fase_id' => $fase['id'] ?? null,
            ];
        }

        $conti = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga), array_filter($progetto['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga)));
        $budget = (int) self::sommaDiProject(array_column($conti, 'budget'));
        $riserve = array_map(fn (array $riga) => in_array('riserva', self::campiAssentiDellaRiga($riga['genere'], $riga['tipo'], $progetto['tipo'], $albero->haFiglie($riga['id'])), true) ? null : $riga['riserva'], array_values($progetto['righe']));

        return [
            'versione' => 1, 'creata_il' => $ora, 'decisore_id' => $decisore, 'fine' => $calcolo['fine_prevista'],
            'bac' => (int) self::sommaDiProject([$budget, $progetto['riserva'], ...$riserve]), 'budget_attivita' => $budget,
            'valuta' => $progetto['valuta'], 'origine' => 'gate', 'gate_id' => $gate, 'righe' => $righe,
            'fasi' => array_map(fn (string $id) => ['fase_id' => $id, 'codice' => $albero->codice($id), 'nome' => $progetto['righe'][$id]['nome']], $fasi),
        ];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaPianiInizialiDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $versioni = $this->pianiInizialiDiProject[$suo['id']] ?? [];
        $posizione = fn (string $versione) => preg_match('/^[1-9][0-9]{0,8}$/D', $versione) === 1 ? [sprintf('%09d', (int) $versione)] : null;

        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.piani-iniziali.elenca', 'versione',
            fn () => array_map(fn (array $v) => ['versione' => (string) $v['versione']], $versioni), fn (array $voce) => $posizione($voce['versione']), $posizione, true);
        $accesso = $this->accessoAlProgetto($suo, $chi);
        $perVersione = array_column($versioni, null, 'versione');

        return [$stato, [
            'data' => array_map(function (array $voce) use ($suo, $perVersione, $accesso) {
                $piano = $perVersione[(int) $voce['versione']];

                return $this->testaDelPiano($suo, $piano, $accesso) + [
                    'scostamento' => self::scostamentoDelPiano($suo, $perVersione[$piano['versione'] - 1] ?? null, $piano, $accesso),
                ];
            }, $pagina['data']),
            'successivo' => $pagina['successivo'],
        ]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraPianoInizialeDiProject(Request $richiesta, string $progetto, string $versione): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $perVersione = array_column($this->pianiInizialiDiProject[$suo['id']] ?? [], null, 'versione');
        $piano = (preg_match('/^[1-9][0-9]{0,8}$/D', $versione) === 1 ? ($perVersione[(int) $versione] ?? null) : null) ?? throw new Problema('non_trovato');
        $accesso = $this->accessoAlProgetto($suo, $chi);
        $totali = $accesso === 'gestisce' || $accesso === 'sponsor';
        $perAttivita = $accesso === 'gestisce';
        $ore = fn (?int $centesimi) => $centesimi === null ? null : self::quantitaDiProject($centesimi);
        $denaro = fn (?int $importo) => $importo === null ? null : ['importo' => $importo, 'valuta' => $piano['valuta']];

        return [200, ['data' => $this->testaDelPiano($suo, $piano, $accesso) + [
            'righe' => array_map(fn (array $riga) => [
                'riga_id' => $riga['riga_id'], 'codice' => $riga['codice'], 'nome' => $riga['nome'], 'genere' => $riga['genere'],
                'inizio' => $riga['inizio'], 'fine' => $riga['fine'], 'durata' => $riga['durata'],
                'ore' => $perAttivita ? $ore($riga['ore']) : null,
                'budget' => $perAttivita ? $denaro($riga['budget']) : null,
                'responsabile' => $this->nomeDelNominativo($riga['responsabile_id'], $suo['workspace']), 'fase_id' => $riga['fase_id'],
            ], $piano['righe']),
            'fasi' => array_map(function (array $fase) use ($piano, $totali, $ore, $denaro) {
                $sue = array_filter($piano['righe'], fn (array $riga) => $riga['fase_id'] === $fase['fase_id']);

                return [
                    ...$fase,
                    'ore' => $totali ? $ore((int) self::sommaDiProject(array_column($sue, 'ore'))) : null,
                    'budget' => $totali ? $denaro((int) self::sommaDiProject(array_column($sue, 'budget'))) : null,
                ];
            }, $piano['fasi']),
        ]]];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $piano
     * @return array<string, mixed>
     */
    private function testaDelPiano(array $progetto, array $piano, string $accesso): array
    {
        $denaro = fn (int $importo) => $accesso === 'gestisce' || $accesso === 'sponsor' ? ['importo' => $importo, 'valuta' => $piano['valuta']] : null;

        return [
            'versione' => $piano['versione'],
            'creato_il' => self::iso($piano['creata_il']),
            'approvato_da' => $this->nomeDelNominativo($piano['decisore_id'], $progetto['workspace']),
            'fine' => $piano['fine'],
            'bac' => $denaro($piano['bac']),
            'budget_attivita' => $denaro($piano['budget_attivita']),
            'origine' => $piano['origine'],
            'gate' => $piano['gate_id'] === null ? null : ['riga_id' => $piano['gate_id']],
            'richiesta' => $this->richiestaDelPiano($piano),
        ];
    }

    /** @return array{id: string, numero: int, con_modifiche: bool}|null la richiesta di modifica da cui la versione è nata */
    private function richiestaDelPiano(array $piano): ?array
    {
        $sua = $this->richiesteDiProject[$piano['richiesta_id'] ?? ''] ?? null;

        return $sua === null ? null : ['id' => $sua['id'], 'numero' => $sua['numero'], 'con_modifiche' => $sua['stato'] === 'autorizzata_con_modifiche'];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>|null  $prima
     * @param  array<string, mixed>  $piano
     * @return array{giorni: int|null, budget_percentuale: int|float|null}|null
     */
    private static function scostamentoDelPiano(array $progetto, ?array $prima, array $piano, string $accesso): ?array
    {
        if ($prima === null) {
            return null;
        }

        return [
            'giorni' => $prima['fine'] === null || $piano['fine'] === null ? null : (new CalendarioDiProject('IT', $progetto['chiusure']))->distanza($prima['fine'], $piano['fine']),
            'budget_percentuale' => ($accesso === 'gestisce' || $accesso === 'sponsor') && $prima['bac'] !== 0
                ? self::quantitaDiProject((int) round(($piano['bac'] - $prima['bac']) * 10000 / $prima['bac']))
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<array<string, mixed>> le decisioni di un gate, dalla più recente, coi nomi di adesso
     */
    private function decisioniDelGate(array $progetto, string $gate): array
    {
        $sue = array_filter($this->decisioniDiGate, fn (array $d) => $d['progetto'] === $progetto['id'] && $d['riga_id'] === $gate);

        return array_map(fn (array $d) => [
            'esito' => $d['esito'],
            'motivo' => $d['motivo'],
            'prescrizioni' => $d['prescrizioni'],
            'decisore' => $this->nomeDelNominativo($d['decisore_id'], $progetto['workspace']),
            'comitato' => $d['comitato'],
            'decisore_gestisce' => $d['decisore_gestisce'],
            'registrata_da' => $this->personaDiUnProgetto($progetto['workspace'], $d['registrata_da']),
            'il' => self::iso($d['creata_il']),
        ], array_values(array_reverse($sue)));
    }

    /** @return array{utente_id: string, nome: string|null, attiva: bool}|null */
    private function personaDiUnProgetto(string $workspace, ?string $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $persona = $this->persone[$id] ?? null;

        return [
            'utente_id' => $id,
            'nome' => trim(($persona['nome'] ?? '').' '.($persona['cognome'] ?? '')) ?: null,
            'attiva' => isset($this->membri[$workspace][$id]),
        ];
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
     * Le nomine di chi decide ai gate adesso, nell'ordine di nascita (Gates::chiDecide): lo sponsor responsabile; quando decide il
     * comitato, i suoi componenti con lo sponsor responsabile. Un comitato senza componenti non decide.
     *
     * @param  array<string, mixed>  $progetto
     * @return list<array<string, mixed>>
     */
    private static function chiDecideAiGate(array $progetto): array
    {
        $funzioni = $progetto['decide'] === 'comitato' ? ['comitato', 'sponsor_responsabile'] : ['sponsor_responsabile'];
        $nomine = $progetto['nomine'];
        ksort($nomine);
        $sue = array_values(array_filter($nomine, fn (array $nomina) => in_array($nomina['funzione'], $funzioni, true)));

        if ($progetto['decide'] === 'comitato' && array_filter($sue, fn (array $nomina) => $nomina['funzione'] === 'comitato') === []) {
            return [];
        }

        return $sue;
    }

    /**
     * Se la persona è fra chi decide ai gate (`posso_decidere`): non dipende dall'accesso.
     *
     * @param  array<string, mixed>  $progetto
     */
    private static function puoDecidereAiGate(array $progetto, string $persona): bool
    {
        return array_filter(self::chiDecideAiGate($progetto), fn (array $nomina) => $nomina['campo'] === 'utente_id' && $nomina['valore'] === $persona) !== [];
    }

    /**
     * Il piano iniziale in vigore: l'ultimo, o `null` finché non ce n'è uno.
     *
     * @return array<string, mixed>|null
     */
    private function pianoInizialeInVigore(string $progetto): ?array
    {
        $versioni = $this->pianiInizialiDiProject[$progetto] ?? [];

        return $versioni === [] ? null : $versioni[array_key_last($versioni)];
    }

    /**
     * Lo stato di un progetto (Gates::statoDelProgetto): di Scrum quello scritto; col piano, dai gate approvati e dal piano iniziale,
     * e vale la prima condizione vera.
     *
     * @param  array<string, mixed>  $progetto
     */
    private function statoDiProject(array $progetto): string
    {
        if ($progetto['tipo'] === 'scrum') {
            return self::statoDelProgettoDiScrum($progetto);
        }

        if (($progetto['chiuso_il'] ?? null) !== null) {
            return 'chiuso';
        }

        // Dopo una riapertura, finché non si chiude di nuovo, è «in chiusura».
        if (($progetto['riaperto_il'] ?? null) !== null) {
            return 'in_chiusura';
        }

        $fasi = self::fasiDiProject(new AlberoDiProject($progetto['righe']));
        $perFase = self::gatePerFase($progetto);
        $approvato = fn (string $fase) => isset($perFase[$fase]) && ($progetto['righe'][$perFase[$fase]]['gate_stato'] ?? null) === 'approvato';
        $gate = array_values(array_filter($fasi, fn (string $fase) => isset($perFase[$fase])));
        $aperti = array_values(array_filter($gate, fn (string $fase) => ! $approvato($fase)));
        $ultima = $fasi === [] ? null : $fasi[count($fasi) - 1];
        $conLaChiusura = $ultima !== null && isset($perFase[$ultima]);
        $conIlPiano = $this->pianoInizialeInVigore($progetto['id']) !== null;

        return match (true) {
            $conIlPiano && $conLaChiusura && count($gate) >= 3 && $aperti === [] => 'chiuso',
            $conIlPiano && $conLaChiusura && count($gate) >= 4 && $aperti === [$ultima] => 'in_chiusura',
            $conIlPiano => 'in_corso',
            $fasi !== [] && $approvato($fasi[0]) => 'in_pianificazione',
            default => 'bozza',
        };
    }

    /**
     * La fase corrente (Gates::faseCorrente): la prima col gate non approvato; l'ultima se lo sono tutte; `null` senza fasi.
     *
     * @param  array<string, mixed>  $progetto
     */
    private static function faseCorrenteDiProject(array $progetto): ?string
    {
        $fasi = self::fasiDiProject(new AlberoDiProject($progetto['righe']));
        $perFase = self::gatePerFase($progetto);

        foreach ($fasi as $fase) {
            if (! isset($perFase[$fase]) || ($progetto['righe'][$perFase[$fase]]['gate_stato'] ?? null) !== 'approvato') {
                return $fase;
            }
        }

        return $fasi === [] ? null : $fasi[count($fasi) - 1];
    }

    /**
     * Il paese del calendario del progetto: quello fermato col primo piano iniziale, o quello delle Impostazioni di Project.
     *
     * @param  array<string, mixed>  $progetto
     */
    private function paeseDiProject(array $progetto): string
    {
        return $progetto['paese'] ?? ($this->impostazioniDiProject[$progetto['workspace']]['paese'] ?? self::IMPOSTAZIONI_DI_PROJECT['paese']);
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
            $avviata = $posto === 0 ? $this->statoDiProject($progetto) !== 'bozza' : ($prima['gate_stato'] ?? null) === 'approvato';
            $avanzamento = $calcolo[$id]['avanzamento_calcolato'];
            // L'ultima decisione vale finché il gate non è richiesto di nuovo.
            $decisioni = $gate === null || in_array($stato, ['in_preparazione', 'richiesto'], true) ? [] : $this->decisioniDelGate($progetto, $gate['id']);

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
                    'richiesto_da' => $this->personaDiUnProgetto($progetto['workspace'], $gate['gate_richiesto_da'] ?? null),
                    'deciso_il' => $decisioni[0]['il'] ?? null,
                    'approvatore' => $approvatore,
                ],
            ];
        }, $fasi);
    }
}
