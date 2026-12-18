<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Le righe del piano e il calendario di Project nel backoffice finto (#4552, zr-project R-07): le regole di RigheController, i
 * calcolati dalla copia del motore (PianoDiProject, CalendarioDiProject). Le righe stanno nel progetto, in `righe`, per id.
 */
trait ProjectRighe
{
    private const RIGHE_PER_PROGETTO = 1000;

    private const PREDECESSORI_PER_RIGA = 20;

    /** I tipi ammessi per genere; una fase non ne ha. */
    private const TIPI_DI_RIGA = ['voce' => ['pacchetto', 'attivita', 'risultato'], 'milestone' => ['milestone', 'gate'], 'fase' => []];

    /** Le fasi e i gate del piano di partenza, per lingua (lang/{lingua}/project.php del backoffice). */
    private const SCHELETRO = [
        'it' => [['Avvio', 'Pianificazione', 'Esecuzione', 'Chiusura'], ['Gate 1 · avvio approvato', 'Gate 2 · piano approvato', 'Gate 3 · esecuzione conclusa', 'Gate 4 · chiusura approvata']],
        'en' => [['Initiation', 'Planning', 'Execution', 'Closing'], ['Gate 1 · start approved', 'Gate 2 · plan approved', 'Gate 3 · execution complete', 'Gate 4 · closure approved']],
        'es' => [['Inicio', 'Planificación', 'Ejecución', 'Cierre'], ['Gate 1 · inicio aprobado', 'Gate 2 · plan aprobado', 'Gate 3 · ejecución concluida', 'Gate 4 · cierre aprobado']],
    ];

    /** I gate del piano di partenza di un progetto `prince2` (#5266: in PRINCE2 la parola gate non c'è), per lingua (`project.scheletro.limite` del backoffice). */
    private const LIMITI_DI_FASE = [
        'it' => ['Limite di fase 1 · avvio approvato', 'Limite di fase 2 · piano approvato', 'Limite di fase 3 · esecuzione conclusa', 'Limite di fase 4 · chiusura approvata'],
        'en' => ['Stage boundary 1 · start approved', 'Stage boundary 2 · plan approved', 'Stage boundary 3 · execution complete', 'Stage boundary 4 · closure approved'],
        'es' => ['Límite de fase 1 · inicio aprobado', 'Límite de fase 2 · plan aprobado', 'Límite de fase 3 · ejecución concluida', 'Límite de fase 4 · cierre aprobado'],
    ];

    /** I nomi delle festività italiane, per lingua (lang/{lingua}/bookings.php del backoffice). */
    private const FESTIVITA_DI_PROJECT = [
        'it' => [
            'capodanno' => 'Capodanno',
            'epifania' => 'Epifania',
            'pasqua' => 'Pasqua',
            'lunedi_dell_angelo' => 'Lunedì dell\'Angelo',
            'liberazione' => 'Festa della Liberazione',
            'lavoro' => 'Festa del Lavoro',
            'repubblica' => 'Festa della Repubblica',
            'ferragosto' => 'Ferragosto',
            'ognissanti' => 'Ognissanti',
            'immacolata' => 'Immacolata Concezione',
            'natale' => 'Natale',
            'santo_stefano' => 'Santo Stefano',
        ],
        'en' => [
            'capodanno' => 'New Year\'s Day',
            'epifania' => 'Epiphany',
            'pasqua' => 'Easter Sunday',
            'lunedi_dell_angelo' => 'Easter Monday',
            'liberazione' => 'Liberation Day',
            'lavoro' => 'Labour Day',
            'repubblica' => 'Republic Day',
            'ferragosto' => 'Assumption of Mary',
            'ognissanti' => 'All Saints\' Day',
            'immacolata' => 'Immaculate Conception',
            'natale' => 'Christmas Day',
            'santo_stefano' => 'St Stephen\'s Day',
        ],
        'es' => [
            'capodanno' => 'Año Nuevo',
            'epifania' => 'Epifanía del Señor',
            'pasqua' => 'Domingo de Pascua',
            'lunedi_dell_angelo' => 'Lunes de Pascua',
            'liberazione' => 'Día de la Liberación',
            'lavoro' => 'Fiesta del Trabajo',
            'repubblica' => 'Día de la República',
            'ferragosto' => 'Asunción de la Virgen',
            'ognissanti' => 'Todos los Santos',
            'immacolata' => 'Inmaculada Concepción',
            'natale' => 'Navidad',
            'santo_stefano' => 'San Esteban',
        ],
    ];

    /** @return array<string, array<string, mixed>> le righe con cui nasce un progetto: quattro fasi con un gate ciascuna */
    private static function pianoDiPartenzaDiProject(string $lingua, string $tipo = ''): array
    {
        [$fasi, $gate] = self::SCHELETRO[$lingua] ?? self::SCHELETRO['it'];

        if ($tipo === 'prince2') {
            $gate = self::LIMITI_DI_FASE[$lingua] ?? self::LIMITI_DI_FASE['it'];
        }

        $righe = [];

        foreach ($fasi as $i => $nome) {
            $fase = self::rigaNuovaDiProject(null, $i, 'fase', null, $nome);
            $chiusura = self::rigaNuovaDiProject($fase['id'], 0, 'milestone', 'gate', $gate[$i]);
            $righe += [$fase['id'] => $fase, $chiusura['id'] => $chiusura];
        }

        return $righe;
    }

    /** @return array<string, mixed> */
    private static function rigaNuovaDiProject(?string $padre, int $posizione, string $genere, ?string $tipo, string $nome): array
    {
        $ora = now()->toImmutable()->startOfMillisecond();

        return [
            'id' => self::id(), 'padre_id' => $padre, 'posizione' => $posizione, 'genere' => $genere, 'tipo' => $tipo, 'nome' => $nome,
            'deliverable' => null, 'dizionario' => null, 'requisiti_qualita' => null, 'durata' => null, 'inizio_fissato' => null,
            'predecessori' => [], 'responsabile_risorsa_id' => null, 'avanzamento' => $genere === 'voce' ? 0 : null, 'raggiunta_il' => null,
            'stato_pacchetto' => null, 'completata_il' => null, 'impegno' => null, 'altri_costi' => null, 'budget_manuale' => null,
            'riserva' => null, 'costo_effettivo_manuale' => null, 'creata_il' => $ora, 'aggiornata_il' => $ora,
        ];
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function elencaRighe(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $albero = new AlberoDiProject($suo['righe']);
        // La posizione è l'indice nell'albero: il cursore di una riga che non c'è più non vale.
        $indici = array_flip($albero->ordine());
        $posizione = fn (string $id) => isset($indici[$id]) ? [sprintf('%05d', $indici[$id])] : null;

        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.righe.elenca', 'id',
            fn () => $this->vociRighe($suo, $albero->ordine(), $chi), fn (array $voce) => $posizione($voce['id']), $posizione);

        return [$stato, ['data' => $pagina['data'], 'versione_piano' => $suo['versione_piano'], 'successivo' => $pagina['successivo']], ['ETag' => self::etagDelPiano($suo)]];
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function mostraRiga(Request $richiesta, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = self::rigaDelProgetto($suo, $riga);

        return [200, ['data' => $this->vociRighe($suo, [$sua['id']], $chi)[0]], ['ETag' => self::etagDelPiano($suo)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRiga(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoColPiano($chi['workspace'], $progetto);

        return $this->conIdempotenza($richiesta, 'project.progetti.righe.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'genere' => ['bail', 'required', 'string', Rule::in(array_keys(self::TIPI_DI_RIGA))],
                'nome' => ['bail', 'required', 'string', 'max:200', new NomeScritto],
                'padre_id' => ['bail', 'nullable', 'string', 'max:64'],
                'prima_di_id' => ['bail', 'nullable', 'string', 'max:64'],
                ...$this->regoleDellaRiga($corpo),
            ]);

            if (count($suo['righe']) >= self::RIGHE_PER_PROGETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_PROGETTO], limite: 'righe_per_progetto');
            }

            $genere = $campi['genere'];
            $tipo = $campi['tipo'] ?? null;
            // In una creazione `null` vale come un campo che non c'è.
            $mandati = array_filter(array_diff_key($campi, array_flip(['genere', 'padre_id', 'prima_di_id'])), fn (mixed $valore) => $valore !== null);
            $this->tipoDelGenere($genere, $tipo);
            $this->costiAmmessiDellaRiga($suo, $genere, $tipo, false, $campi);
            $this->soloCampiDellaRiga($suo, $genere, $tipo, false, $mandati);
            $albero = new AlberoDiProject($suo['righe']);
            $padre = $this->postoDellaRiga($albero, $genere, $campi['padre_id'] ?? null, 1, null);

            if ($tipo === 'gate') {
                $this->gateAmmesso($albero, $padre, null, 'tipo');
            }

            $riga = self::rigaNuovaDiProject($padre, 0, $genere, $tipo, $campi['nome']);
            $primaDi = $this->primaDiRiga($albero, $padre, $campi['prima_di_id'] ?? null);
            $predecessori = $this->predecessoriDellaRiga($albero, $riga, $mandati['predecessori'] ?? [], false);
            $this->responsabileDellaRiga($suo, $mandati['responsabile_risorsa_id'] ?? null);
            $riga = [...$riga, ...array_diff_key(self::scrittiDellaRiga($mandati), array_flip(['tipo', 'nome', 'predecessori'])), 'predecessori' => $predecessori];
            $prima = $suo;
            $suo['righe'] = self::righeColPosto($suo['righe'], $albero, $riga, $padre, $primaDi);
            $this->senzaGiri($suo);
            $suo = $this->pianoScritto($suo, $chi);

            return [201, ['data' => $this->vociRighe($suo, [$riga['id']], $chi)[0], 'versione_piano' => $suo['versione_piano']],
                ['Location' => "/v1/project/progetti/{$suo['id']}/righe/{$riga['id']}", 'ETag' => self::etagDelPiano($suo), ...$this->annullabileDiProject($prima, $suo, $chi)]];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaRiga(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);

        // Chi non gestisce passa solo col solo `avanzamento` sulla voce di cui è il responsabile, e prima dei valori.
        if ($this->accessoAlProgetto($suo, $chi) !== 'gestisce') {
            $sua = self::rigaDelProgetto($suo, $riga);
            $responsabile = $suo['risorse'][$sua['responsabile_risorsa_id'] ?? '']['nominato']['utente_id'] ?? null;

            if (array_keys($corpo) !== ['avanzamento'] || $responsabile !== $chi['persona']) {
                throw new Problema('permesso_negato');
            }
        }

        $versione = $this->ifMatchDelPiano($richiesta);
        $campi = $this->modificaCrm($corpo, ['nome' => ['bail', 'filled', 'string', 'max:200', new NomeScritto], ...$this->regoleDellaRiga($corpo)]);
        $sua = self::rigaDelProgetto($suo, $riga);
        self::pretendiIlPiano($versione, $suo);

        $albero = new AlberoDiProject($suo['righe']);
        $tipo = array_key_exists('tipo', $campi) ? $campi['tipo'] : $sua['tipo'];
        $this->tipoDelGenere($sua['genere'], $tipo);
        $riepilogo = $albero->haFiglie($sua['id']);
        $mandati = array_diff_key($campi, array_flip(['tipo', 'predecessori']));
        $this->costiAmmessiDellaRiga($suo, $sua['genere'], $tipo, $riepilogo, $campi);
        $this->soloCampiDellaRiga($suo, $sua['genere'], $tipo, $riepilogo, array_filter($mandati, fn (mixed $valore) => $valore !== null));

        if (array_key_exists('avanzamento', $campi) && $campi['avanzamento'] === null && $sua['genere'] === 'voce' && ! $riepilogo) {
            throw $this->erroreCrm('avanzamento', 'validation.required', 'obbligatorio', ['attribute' => 'avanzamento']);
        }

        $dopo = $sua;
        $inFondo = false;

        if ($tipo !== $sua['tipo']) {
            self::nonUnGateApprovato($sua);

            if ($tipo === 'gate') {
                $this->gateAmmesso($albero, $sua['padre_id'], $sua['id'], 'tipo');
                $inFondo = true;
            }

            $dopo['tipo'] = $tipo;
        }

        if (array_key_exists('predecessori', $campi)) {
            $dopo['predecessori'] = $this->predecessoriDellaRiga($albero, $dopo, $campi['predecessori'], $riepilogo);
        }

        if (($campi['responsabile_risorsa_id'] ?? null) !== null && $campi['responsabile_risorsa_id'] !== $sua['responsabile_risorsa_id']) {
            $this->responsabileDellaRiga($suo, $campi['responsabile_risorsa_id']);
        }

        // Un `null` su un campo che la riga non ha non lo svuota.
        $assenti = self::campiAssentiDellaRiga($sua['genere'], $tipo, $suo['tipo'], $riepilogo);

        foreach (self::scrittiDellaRiga($mandati) as $campo => $valore) {
            if (! in_array($campo, $assenti, true) && ! ($campo === 'durata' && $sua['genere'] === 'milestone')) {
                $dopo[$campo] = $valore;
            }
        }

        // Scrivere gli altri costi riporta il budget al calcolo, salvo che la stessa richiesta lo scriva.
        if ($dopo['altri_costi'] !== $sua['altri_costi'] && ! array_key_exists('budget_manuale', $campi)) {
            $dopo['budget_manuale'] = null;
        }

        if (array_key_exists('avanzamento', $campi) && $campi['avanzamento'] !== null && $dopo['avanzamento'] !== $sua['avanzamento']) {
            $dopo['completata_il'] = $campi['avanzamento'] === 100 ? now()->toImmutable()->startOfMillisecond() : null;
        }

        $annullamento = [];

        if ($dopo !== $sua) {
            // La spesa scritta a mano non è del piano: da sola non alza la versione e non si annulla.
            $soloSpesa = array_diff_key($dopo, ['costo_effettivo_manuale' => true]) === array_diff_key($sua, ['costo_effettivo_manuale' => true]);
            $prima = $suo;
            $dopo['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
            $suo['righe'] = $inFondo ? self::righeColPosto($suo['righe'], $albero, $dopo, $dopo['padre_id'], null) : [...$suo['righe'], $dopo['id'] => $dopo];
            $this->senzaGiri($suo);
            if ($soloSpesa) {
                $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
                $suo = $this->salvaProgetto($suo, $chi);
            } else {
                $suo = $this->pianoScritto($suo, $chi);
                $annullamento = $this->annullabileDiProject($prima, $suo, $chi, $inFondo ? $dopo['id'] : null);
            }
        }

        return $this->rigaScritta($suo, $dopo['id'], $chi, $annullamento);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function spostaRiga(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $versione = $this->ifMatchDelPiano($richiesta);
        $campi = $this->testi->validaCorpo($corpo, [
            'padre_id' => ['bail', 'nullable', 'string', 'max:64'],
            'prima_di_id' => ['bail', 'nullable', 'string', 'max:64'],
        ]);
        $sua = self::rigaDelProgetto($suo, $riga);
        self::pretendiIlPiano($versione, $suo);

        $albero = new AlberoDiProject($suo['righe']);
        $padre = $this->postoDellaRiga($albero, $sua['genere'], $campi['padre_id'] ?? null, $albero->altezza($sua['id']), $sua['id']);

        if ($sua['tipo'] === 'gate') {
            $this->gateAmmesso($albero, $padre, $sua['id'], 'padre_id');
        }

        $primaDi = $this->primaDiRiga($albero, $padre, $campi['prima_di_id'] ?? null);

        if ($padre !== $sua['padre_id']) {
            self::nonUnGateApprovato($sua);
        }

        $annullamento = [];

        if ($padre !== $sua['padre_id'] || self::indiceDellaRiga($albero, $sua, $padre, $primaDi) !== $albero->posto($sua['id']) - 1) {
            $prima = $suo;
            $dopo = [...$sua, 'padre_id' => $padre, 'aggiornata_il' => now()->toImmutable()->startOfMillisecond()];
            $suo['righe'] = self::righeColPosto($suo['righe'], $albero, $dopo, $padre, $primaDi);
            $this->senzaGiri($suo);
            $suo = $this->pianoScritto($suo, $chi, $sua['id']);
            $annullamento = $this->annullabileDiProject($prima, $suo, $chi, $sua['id']);
        }

        return $this->rigaScritta($suo, $sua['id'], $chi, $annullamento);
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaRiga(Request $richiesta, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $versione = $this->ifMatchDelPiano($richiesta);
        $sua = self::rigaDelProgetto($suo, $riga);
        self::pretendiIlPiano($versione, $suo);

        $albero = new AlberoDiProject($suo['righe']);
        $tolte = array_flip([$sua['id'], ...array_column($albero->discendenti($sua['id']), 'id')]);
        array_map(self::nonUnGateApprovato(...), [$sua, ...array_values($albero->discendenti($sua['id']))]);
        $prima = $suo;
        $suo = self::conIlNomeDelleRighe($suo, $tolte);
        $suo['righe'] = array_map(fn (array $altra) => [
            ...$altra, 'predecessori' => array_values(array_filter($altra['predecessori'], fn (array $legame) => ! isset($tolte[$legame['riga_id']]))),
        ], array_diff_key($suo['righe'], $tolte));
        $this->senzaGiri($suo);
        $suo = $this->pianoScritto($suo, $chi);

        return [204, null, ['ETag' => self::etagDelPiano($suo), ...$this->annullabileDiProject($prima, $suo, $chi)]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraCalendarioDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $query = self::query($richiesta);
        $giorno = ['bail', 'required', 'string', 'date_format:Y-m-d', $this->giornoDiProject()];
        $campi = $this->testi->validaQuery($query, [
            'dal' => $giorno,
            'al' => [...$giorno, 'after_or_equal:dal', function (string $attributo, mixed $al, Closure $rifiuta) use ($query) {
                $dal = $query['dal'] ?? null;

                if (is_string($dal) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dal) === 1 && $al >= \Carbon\CarbonImmutable::parse($dal)->addYears(3)->toDateString()) {
                    $this->testi->dichiara($attributo, 'fuori_intervallo');
                    $rifiuta('regole.intervallo_di_anni')->translate(['attribute' => $attributo, 'anni' => 3]);
                }
            }],
        ]);
        $lingua = $this->workspace[$chi['workspace']]['lingua_contenuti'] ?? $this->persone[$chi['persona']]['lingua'];
        $nomi = self::FESTIVITA_DI_PROJECT[$lingua] ?? self::FESTIVITA_DI_PROJECT['it'];
        $giorni = (new CalendarioDiProject('IT', $suo['chiusure']))->nonLavorativi($campi['dal'], $campi['al']);

        return [200, ['data' => [
            'dal' => $campi['dal'], 'al' => $campi['al'],
            'giorni' => array_map(fn (array $g) => $g['motivo'] === 'festivita' ? [...$g, 'nome' => $nomi[$g['nome']]] : $g, $giorni),
        ]]];
    }

    /**
     * I calcolati del piano di un progetto.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{righe: array<string, array<string, mixed>>, fine_prevista: string|null, avanzamento: int|null}
     */
    private static function calcoloDelPiano(array $progetto): array
    {
        return PianoDiProject::calcola(self::righePerIlMotore($progetto), $progetto['inizio'], new CalendarioDiProject('IT', $progetto['chiusure']));
    }

    /**
     * I calcolati che stanno sul progetto (App\Project\Riassunti).
     *
     * @param  array<string, mixed>  $progetto
     * @return array{attivita_totali: int, fine_prevista: string|null, avanzamento: int|null, fase_corrente: array{id: string, nome: string}|null}
     */
    private static function riassuntiDelPiano(array $progetto): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto);
        $voci = array_filter($progetto['righe'], fn (array $riga) => $riga['genere'] === 'voce' && ! $albero->haFiglie($riga['id']));
        $conDurata = array_filter($voci, fn (array $riga) => $riga['durata'] !== null) !== [];
        $fase = self::faseCorrenteDiProject($progetto);

        return [
            'attivita_totali' => count($voci), 'fine_prevista' => $conDurata ? $calcolo['fine_prevista'] : null,
            'avanzamento' => $calcolo['avanzamento'], 'fase_corrente' => $fase === null ? null : ['id' => $fase, 'nome' => $progetto['righe'][$fase]['nome']],
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<array<string, mixed>>
     */
    private static function righePerIlMotore(array $progetto): array
    {
        $albero = new AlberoDiProject($progetto['righe']);

        return array_values(array_map(function (array $riga) use ($progetto, $albero) {
            // Ciò che la riga non ha, anche se è ancora scritto, il motore non lo vede.
            $assenti = array_flip(self::campiAssentiDellaRiga($riga['genere'], $riga['tipo'], $progetto['tipo'], $albero->haFiglie($riga['id'])));

            $raggiunta = self::raggiuntaIlDiProject($riga, isset($assenti['raggiunta_il']));

            foreach (['durata', 'inizio_fissato', 'avanzamento'] as $campo) {
                $riga[$campo] = isset($assenti[$campo]) ? null : $riga[$campo];
            }

            $riga['raggiunta_il'] = $raggiunta;

            return array_intersect_key($riga, array_flip(['id', 'padre_id', 'posizione', 'genere', 'tipo', 'durata', 'inizio_fissato', 'predecessori', 'avanzamento', 'raggiunta_il']));
        }, $progetto['righe']));
    }

    /**
     * Di un gate il giorno non si scrive: è raggiunto quando è approvato (App\Project\PianoDelProgetto::raggiuntaIl).
     *
     * @param  array<string, mixed>  $riga
     */
    private static function raggiuntaIlDiProject(array $riga, bool $assente): ?string
    {
        if (($riga['tipo'] ?? null) !== 'gate') {
            return $assente ? null : $riga['raggiunta_il'];
        }

        return ($riga['gate_stato'] ?? null) === 'approvato' ? $riga['raggiunta_il'] : null;
    }

    /** @return list<string> i campi che una riga così non ha (App\Project\CampiDellaRiga) */
    private static function campiAssentiDellaRiga(string $genere, ?string $tipo, string $tipoProgetto, bool $riepilogo): array
    {
        $assenti = match ($genere) {
            'fase' => [
                'tipo', 'durata', 'inizio_fissato', 'predecessori', 'responsabile_risorsa_id', 'avanzamento', 'deliverable',
                'dizionario', 'requisiti_qualita', 'raggiunta_il', 'stato_pacchetto', ...self::COSTI_DELLA_RIGA,
            ],
            'milestone' => ['responsabile_risorsa_id', 'avanzamento', 'deliverable', 'dizionario', 'requisiti_qualita', 'stato_pacchetto', ...self::COSTI_DELLA_RIGA],
            default => ['raggiunta_il'],
        };

        if ($tipo === 'gate') {
            $assenti[] = 'raggiunta_il';
        }

        if ($tipo === 'attivita') {
            array_push($assenti, 'deliverable', 'dizionario');
        }

        if ($tipo !== 'pacchetto' || $tipoProgetto !== 'uni11648') {
            $assenti[] = 'stato_pacchetto';
        }

        // La riserva è del solo PMP, su un'attività o su un riepilogo di tipo pacchetto.
        if ($tipoProgetto !== 'pmp' || ($riepilogo && $tipo !== 'pacchetto')) {
            $assenti[] = 'riserva';
        }

        return array_values(array_unique($riepilogo ? [
            ...$assenti, 'durata', 'inizio_fissato', 'avanzamento', 'responsabile_risorsa_id', 'impegno', 'altri_costi', 'budget_manuale', 'costo_effettivo_manuale',
        ] : $assenti));
    }

    /**
     * Lo schema `RigaDelPiano` (App\Project\FormaDellaRiga), per quegli id.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<string>  $ids
     * @param  array{persona: string, accesso: string, workspace: string}  $chi  chi legge
     * @return list<array<string, mixed>>
     */
    private function vociRighe(array $progetto, array $ids, array $chi): array
    {
        $accesso = $this->accessoAlProgetto($progetto, $chi);
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto)['righe'];
        // Le righe del piano iniziale in vigore, per id: le loro date le legge ogni accesso.
        $approvate = array_column($this->pianoInizialeInVigore($progetto['id'])['righe'] ?? [], null, 'riga_id');
        $calendario = new CalendarioDiProject($this->paeseDiProject($progetto), $progetto['chiusure']);

        return array_map(function (string $id) use ($progetto, $albero, $calcolo, $accesso, $approvate, $calendario, $chi) {
            $riga = $progetto['righe'][$id];
            $riepilogo = $albero->haFiglie($id);
            $assenti = array_flip(self::campiAssentiDellaRiga($riga['genere'], $riga['tipo'], $progetto['tipo'], $riepilogo));
            $suo = fn (string $campo) => isset($assenti[$campo]) ? null : $riga[$campo];
            $foglia = ! $riepilogo && $riga['genere'] === 'voce';
            // Una riga con figlie non ha date sue, nemmeno se nella foto le aveva.
            $approvata = $riepilogo ? null : ($approvate[$id] ?? null);
            $fineIniziale = $approvata['fine'] ?? null;

            return [
                'id' => $id, 'progetto_id' => $progetto['id'], 'padre_id' => $riga['padre_id'], 'posizione' => $albero->posto($id),
                'genere' => $riga['genere'], 'tipo' => $riga['tipo'], 'nome' => $riga['nome'], 'deliverable' => $suo('deliverable'),
                'dizionario' => $suo('dizionario'), 'requisiti_qualita' => $suo('requisiti_qualita'),
                'durata' => $riga['genere'] === 'milestone' ? 0 : $suo('durata'), 'inizio_fissato' => $suo('inizio_fissato'),
                'predecessori' => $suo('predecessori') ?? [], 'responsabile_risorsa_id' => $suo('responsabile_risorsa_id'),
                'avanzamento' => $foglia ? (int) $riga['avanzamento'] : null, 'raggiunta_il' => self::raggiuntaIlDiProject($riga, $suo('raggiunta_il') === null),
                'stato_pacchetto' => $suo('stato_pacchetto'),
                ...array_intersect_key($calcolo[$id], array_flip(['codice'])),
                'riepilogo' => $calcolo[$id]['riepilogo'], 'inizio' => $calcolo[$id]['inizio'], 'fine' => $calcolo[$id]['fine'],
                'durata_calcolata' => $calcolo[$id]['durata_calcolata'], 'margine' => $calcolo[$id]['margine'],
                'critica' => $calcolo[$id]['critica'], 'conflitto' => $calcolo[$id]['conflitto'],
                'avanzamento_calcolato' => $calcolo[$id]['avanzamento_calcolato'],
                'inizio_iniziale' => $approvata['inizio'] ?? null, 'fine_iniziale' => $fineIniziale,
                'scostamento_fine' => $fineIniziale === null || $calcolo[$id]['fine'] === null ? null : $calendario->distanza($fineIniziale, $calcolo[$id]['fine']),
                'mancanze' => self::mancanzeDellaRiga($progetto, $albero, $riga, $accesso === 'gestisce'),
                'completata_il' => $foglia && $riga['completata_il'] !== null ? self::iso($riga['completata_il']) : null,
                'n_collegamenti_crm' => count(self::collegamentiDellaRiga($progetto, $id)),
                'numero_commenti' => count(self::commentiDellaRigaDelPiano($progetto, $id)),
                'n_allegati' => count(array_filter(self::allegatiDellaRigaDelPiano($progetto, $id), fn (array $allegato) => $this->vedeAllegato($allegato, $chi))),
                'da_scheda_id' => $riga['da_scheda_id'] ?? null,
                'creata_il' => self::iso($riga['creata_il']), 'aggiornata_il' => self::iso($riga['aggiornata_il']),
                ...($accesso === 'gestisce' ? self::costiDellaVoce($progetto, $albero, $riga, $assenti) : array_fill_keys(self::COSTI_NASCOSTI_DELLA_RIGA, null)),
            ];
        }, $ids);
    }

    /**
     * Che cosa manca a un pacchetto di un progetto UNI 11648, in quest'ordine: deliverable, tempi, costo, ambito.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $riga
     * @param  bool  $vedeICosti  il costo mancante dice se un budget è zero: lo legge solo chi vede il denaro
     * @return list<array{cosa: string, voci?: int}>|null
     */
    private static function mancanzeDellaRiga(array $progetto, AlberoDiProject $albero, array $riga, bool $vedeICosti): ?array
    {
        if ($progetto['tipo'] !== 'uni11648' || $riga['genere'] !== 'voce' || $riga['tipo'] !== 'pacchetto') {
            return null;
        }

        $riepilogo = $albero->haFiglie($riga['id']);
        $sotto = $riepilogo ? $albero->discendenti($riga['id']) : [$riga];
        $pacchetti = array_filter($sotto, fn (array $r) => $r['genere'] === 'voce' && $r['tipo'] === 'pacchetto');
        $foglie = array_filter($sotto, fn (array $r) => $r['genere'] === 'voce' && ! $albero->haFiglie($r['id']));
        $vuoto = fn (?string $testo) => $testo === null || trim($testo) === '';
        $quante = [
            'deliverable' => count(array_filter($pacchetti, fn (array $r) => $vuoto($r['deliverable']))),
            'tempi' => count(array_filter($foglie, fn (array $r) => $r['durata'] === null)),
            'costo' => $vedeICosti ? count(array_filter($foglie, fn (array $r) => (self::contiDellaRiga($progetto, $albero, $r)['budget'] ?? 0) === 0)) : 0,
            'ambito' => count(array_filter($pacchetti, fn (array $r) => $vuoto($r['dizionario']))),
        ];
        $mancanze = [];

        foreach (array_filter($quante) as $cosa => $voci) {
            $mancanze[] = $riepilogo ? ['cosa' => $cosa, 'voci' => $voci] : ['cosa' => $cosa];
        }

        return $mancanze;
    }

    /** @return array<string, list<mixed>> le regole dei campi comuni a `crea` e `modifica` */
    private function regoleDellaRiga(array $corpo): array
    {
        $testo = ['bail', 'nullable', 'string', 'max:10000'];
        $giorno = ['bail', 'nullable', 'string', 'date_format:Y-m-d', $this->giornoDiProject()];

        return [
            'tipo' => ['bail', 'nullable', 'string', Rule::in(array_merge(...array_values(self::TIPI_DI_RIGA)))],
            'deliverable' => $testo, 'dizionario' => $testo, 'requisiti_qualita' => $testo,
            'durata' => ['bail', 'nullable', 'integer:strict', 'between:0,999'],
            'inizio_fissato' => $giorno,
            'predecessori' => ['bail', 'array', 'list', 'max:200'],
            'predecessori.*' => ['bail', 'array'],
            'predecessori.*.riga_id' => ['bail', 'required', 'string', 'max:64'],
            'predecessori.*.tipo' => ['bail', 'required', 'string', Rule::in(['FI', 'II', 'FF', 'IF'])],
            'predecessori.*.scarto' => ['bail', 'integer:strict', 'between:-999,999'],
            'responsabile_risorsa_id' => ['bail', 'nullable', 'string', 'max:64'],
            'avanzamento' => ['bail', 'nullable', 'integer:strict', 'between:0,100'],
            'raggiunta_il' => $giorno,
            'stato_pacchetto' => ['bail', 'nullable', 'string', Rule::in(['avviato', 'in_corso', 'chiuso'])],
            'impegno' => ['bail', 'nullable', 'integer:strict', 'between:0,999'],
            ...self::regoleDegliImporti($corpo, self::IMPORTI_DELLA_RIGA),
        ];
    }

    private function tipoDelGenere(string $genere, ?string $tipo): void
    {
        if ($genere === 'fase') {
            if ($tipo !== null) {
                throw $this->erroreCrm('tipo', 'regole.campo_non_della_riga', 'campo_vietato', ['attribute' => 'tipo']);
            }

            return;
        }

        if ($tipo === null) {
            throw $this->erroreCrm('tipo', 'validation.required', 'obbligatorio', ['attribute' => 'tipo']);
        }

        if (! in_array($tipo, self::TIPI_DI_RIGA[$genere], true)) {
            throw $this->erroreCrm('tipo', 'validation.in', 'valore_non_ammesso', ['attribute' => 'tipo']);
        }
    }

    /**
     * Un campo di costo che la riga non ha è rifiutato anche se è `null`, e un importo è nella valuta del progetto.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $campi
     */
    private function costiAmmessiDellaRiga(array $progetto, string $genere, ?string $tipo, bool $riepilogo, array $campi): void
    {
        $assenti = self::campiAssentiDellaRiga($genere, $tipo, $progetto['tipo'], $riepilogo);

        foreach (self::COSTI_DELLA_RIGA as $campo) {
            if (! array_key_exists($campo, $campi)) {
                continue;
            }

            if (in_array($campo, $assenti, true)) {
                throw $this->erroreCrm($campo, 'regole.campo_non_della_riga', 'campo_vietato', ['attribute' => $campo]);
            }

            $this->importoNellaValuta($progetto, $campo, $campi[$campo]);
        }
    }

    /** @return array<string, mixed> i campi come sono scritti: di un importo restano i centesimi */
    private static function scrittiDellaRiga(array $mandati): array
    {
        return array_map(fn (mixed $valore) => is_array($valore) && array_key_exists('importo', $valore) ? $valore['importo'] : $valore, $mandati);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $mandati  i soli campi con un valore
     */
    private function soloCampiDellaRiga(array $progetto, string $genere, ?string $tipo, bool $riepilogo, array $mandati): void
    {
        $assenti = self::campiAssentiDellaRiga($genere, $tipo, $progetto['tipo'], $riepilogo);

        foreach ($mandati as $campo => $valore) {
            $milestone = $campo === 'durata' && $genere === 'milestone';

            if ($milestone ? $valore !== 0 : (! in_array($campo, ['tipo', 'nome'], true) && in_array($campo, $assenti, true) && $valore !== [])) {
                throw $this->erroreCrm($campo, 'regole.campo_non_della_riga', 'campo_vietato', ['attribute' => $campo]);
            }
        }
    }

    /** Il padre che una riga di quel genere può avere: l'id, o `null` per il primo livello. */
    private function postoDellaRiga(AlberoDiProject $albero, string $genere, ?string $padreId, int $altezza, ?string $mossa): ?string
    {
        if ($padreId === null) {
            return $genere === 'fase' ? null : throw $this->erroreCrm('padre_id', 'validation.required', 'obbligatorio', ['attribute' => 'padre_id']);
        }

        if ($genere === 'fase') {
            throw $this->erroreCrm('padre_id', 'regole.posizione_della_riga', 'valore_non_ammesso', ['attribute' => 'padre_id']);
        }

        $padre = $albero->riga(strtolower($padreId)) ?? throw $this->erroreCrm('padre_id', 'regole.padre_del_progetto', 'non_trovato', ['attribute' => 'padre_id']);
        $nelRamo = $mossa !== null && in_array($padre['id'], [$mossa, ...array_column($albero->discendenti($mossa), 'id')], true);

        if ($nelRamo || $padre['genere'] === 'milestone') {
            throw $this->erroreCrm('padre_id', 'regole.posizione_della_riga', 'valore_non_ammesso', ['attribute' => 'padre_id']);
        }

        if ($albero->livello($padre['id']) + $altezza > 11) {
            throw $this->erroreCrm('padre_id', 'regole.troppi_livelli', 'valore_non_ammesso', ['attribute' => 'padre_id']);
        }

        return $padre['id'];
    }

    /** @param array<string, mixed> $riga */
    private static function eUnGateApprovato(array $riga): bool
    {
        return $riga['tipo'] === 'gate' && ($riga['gate_stato'] ?? null) === 'approvato';
    }

    /**
     * Un gate approvato non si riapre: né lui né la sua fase si eliminano, e non cambia tipo né fase.
     *
     * @param  array<string, mixed>  $riga
     */
    private static function nonUnGateApprovato(array $riga): void
    {
        if (self::eUnGateApprovato($riga)) {
            throw new Problema('gate_deciso');
        }
    }

    private function gateAmmesso(AlberoDiProject $albero, ?string $padre, ?string $tranne, string $campo): void
    {
        if ($padre === null || ($albero->riga($padre)['genere'] ?? null) !== 'fase' || $albero->haUnGate($padre, $tranne)) {
            throw $this->erroreCrm($campo, 'regole.gate_non_qui', 'valore_non_ammesso', ['attribute' => $campo]);
        }
    }

    private function primaDiRiga(AlberoDiProject $albero, ?string $padre, ?string $primaDi): ?string
    {
        if ($primaDi === null) {
            return null;
        }

        $primaDi = strtolower($primaDi);

        return in_array($primaDi, array_column($albero->figlie($padre), 'id'), true)
            ? $primaDi
            : throw $this->erroreCrm('prima_di_id', 'regole.prima_di_sorella', 'non_trovato', ['attribute' => 'prima_di_id']);
    }

    /**
     * Il posto, da 0, che la riga prende fra le altre figlie di quel padre: il gate è sempre l'ultimo.
     *
     * @param  array<string, mixed>  $riga
     */
    private static function indiceDellaRiga(AlberoDiProject $albero, array $riga, ?string $padre, ?string $primaDi): int
    {
        if ($primaDi === $riga['id']) {
            return $albero->posto($riga['id']) - 1;
        }

        $sorelle = array_values(array_filter($albero->figlie($padre), fn (array $sorella) => $sorella['id'] !== $riga['id']));

        if ($riga['tipo'] === 'gate') {
            return count($sorelle);
        }

        $indice = $primaDi === null ? count($sorelle) : (int) array_search($primaDi, array_column($sorelle, 'id'), true);
        $gate = array_search('gate', array_column($sorelle, 'tipo'), true);

        return $gate === false ? $indice : min($indice, $gate);
    }

    /**
     * Le righe con quella al suo posto, e le sorelle rinumerate.
     *
     * @param  array<string, array<string, mixed>>  $righe
     * @param  array<string, mixed>  $riga
     * @return array<string, array<string, mixed>>
     */
    private static function righeColPosto(array $righe, AlberoDiProject $albero, array $riga, ?string $padre, ?string $primaDi): array
    {
        $indice = self::indiceDellaRiga($albero, $riga, $padre, $primaDi);
        $sorelle = array_column(array_filter($albero->figlie($padre), fn (array $sorella) => $sorella['id'] !== $riga['id']), 'id');
        array_splice($sorelle, $indice, 0, [$riga['id']]);
        $righe[$riga['id']] = $riga;

        foreach ($sorelle as $n => $id) {
            $righe[$id]['posizione'] = $n;
        }

        return $righe;
    }

    /**
     * @param  array<string, mixed>  $riga
     * @param  array<int, array{riga_id: string, tipo: string, scarto?: int}>  $mandati
     * @return list<array{riga_id: string, tipo: string, scarto: int}>
     */
    private function predecessoriDellaRiga(AlberoDiProject $albero, array $riga, array $mandati, bool $riepilogo): array
    {
        if (count($mandati) > self::PREDECESSORI_PER_RIGA) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::PREDECESSORI_PER_RIGA], limite: 'predecessori_per_riga');
        }

        $scritti = array_column(array_map(fn (array $l) => [$l['riga_id'], [$l['tipo'], $l['scarto']]], $riga['predecessori']), 1, 0);
        $lista = [];
        $visti = [];

        foreach (array_values($mandati) as $n => $legame) {
            $nuovo = ['riga_id' => strtolower($legame['riga_id']), 'tipo' => $legame['tipo'], 'scarto' => $legame['scarto'] ?? 0];
            $campo = "predecessori.{$n}.riga_id";

            if (isset($visti[$nuovo['riga_id']])) {
                throw $this->erroreCrm($campo, 'regole.predecessore_ripetuto', 'duplicato', ['attribute' => $campo]);
            }

            $visti[$nuovo['riga_id']] = true;

            if (($scritti[$nuovo['riga_id']] ?? null) !== [$nuovo['tipo'], $nuovo['scarto']]) {
                if ($riepilogo) {
                    throw $this->erroreCrm('predecessori', 'regole.campo_non_della_riga', 'campo_vietato', ['attribute' => 'predecessori']);
                }

                $altra = $albero->riga($nuovo['riga_id']);

                if ($altra === null && $nuovo['riga_id'] !== $riga['id']) {
                    throw $this->erroreCrm($campo, 'regole.predecessore_del_progetto', 'non_trovato', ['attribute' => $campo]);
                }

                if ($altra === null || $altra['id'] === $riga['id'] || $altra['genere'] === 'fase' || $albero->haFiglie($altra['id'])) {
                    throw $this->erroreCrm($campo, 'regole.predecessore_non_ammesso', 'valore_non_ammesso', ['attribute' => $campo]);
                }
            }

            $lista[] = $nuovo;
        }

        return $lista;
    }

    /** @param array<string, mixed> $progetto il responsabile è una persona attiva fra le risorse */
    private function responsabileDellaRiga(array $progetto, ?string $id): void
    {
        if ($id === null) {
            return;
        }

        $risorsa = $progetto['risorse'][strtolower($id)]
            ?? throw $this->erroreCrm('responsabile_risorsa_id', 'regole.responsabile_della_riga', 'non_trovato', ['attribute' => 'responsabile_risorsa_id']);

        if (! in_array($risorsa['tipo'], self::RISORSE_PERSONE, true) || ! $this->risorsaAttiva($risorsa, $progetto)) {
            throw $this->erroreCrm('responsabile_risorsa_id', 'regole.responsabile_della_riga', 'valore_non_ammesso', ['attribute' => 'responsabile_risorsa_id']);
        }
    }

    /**
     * @param  array<string, mixed>  $risorsa
     * @param  array<string, mixed>  $progetto
     */
    private function risorsaAttiva(array $risorsa, array $progetto): bool
    {
        return $this->voceRisorsa($risorsa, $progetto, ['persona' => '', 'accesso' => '', 'workspace' => $progetto['workspace']], false)['attiva'];
    }

    /** @param array<string, mixed> $progetto */
    private function senzaGiri(array $progetto): void
    {
        if (PianoDiProject::haUnGiro(self::righePerIlMotore($progetto))) {
            throw new Problema('collegamento_circolare');
        }
    }

    /**
     * Il piano è cambiato: la versione cresce e il progetto si salva.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function pianoScritto(array $progetto, array $chi, ?string $spostata = null): array
    {
        $progetto['versione_piano']++;

        return $this->salvaProgetto($progetto, $chi, $spostata);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, string>  $annullamento  l'header `Annullamento`, se la scrittura ha cambiato qualcosa
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function rigaScritta(array $progetto, string $id, array $chi, array $annullamento = []): array
    {
        return [200, ['data' => $this->vociRighe($progetto, [$id], $chi)[0], 'versione_piano' => $progetto['versione_piano']], ['ETag' => self::etagDelPiano($progetto), ...$annullamento]];
    }

    /**
     * La riga di quel progetto: di un altro, eliminata o che non c'è è 404.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private static function rigaDelProgetto(array $progetto, string $id): array
    {
        return $progetto['righe'][strtolower($id)] ?? throw new Problema('non_trovato');
    }

    /** @param array<string, mixed> $progetto l'ETag forte di tutto il piano */
    private static function etagDelPiano(array $progetto): string
    {
        return "\"{$progetto['id']}.{$progetto['versione_piano']}\"";
    }

    /** L'`If-Match` di una scrittura, o null: la forma si guarda subito (422), la versione dopo aver trovato la riga. */
    private function ifMatchDelPiano(Request $richiesta): ?string
    {
        $psr = $richiesta->toPsrRequest();

        if (! $psr->hasHeader('If-Match')) {
            return null;
        }

        $valore = trim($psr->getHeaderLine('If-Match'));
        $tag = '(?:W/)?"[\x21\x23-\x7E\x80-\xFF]*"';

        if ($valore !== '*' && preg_match('~^'.$tag.'(?:\s*,\s*'.$tag.')*$~D', $valore) !== 1) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.if_match'), 'regola' => Regola::FORMATO, 'header' => 'If-Match']]);
        }

        return $valore;
    }

    /** @param array<string, mixed> $progetto */
    private static function pretendiIlPiano(?string $valore, array $progetto): void
    {
        if ($valore !== null && ! self::trovaEtagCrm($valore, self::etagDelPiano($progetto), false)) {
            throw new Problema('precondizione_fallita');
        }
    }
}
