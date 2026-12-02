<?php

namespace Zeiras\Auth\Testing\Finto;

use GuzzleHttp\Psr7\Request as RichiestaPsr;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Le richieste di modifica di un piano approvato (#4583, zr-project R-19): `project.progetti.richieste.elenca`, `.mostra`, `.crea`,
 * `.decisione.crea` e `.ritiro.crea`. Come nel vero, ogni cambio lo esegue il metodo del finto che scrive quell'oggetto; la prova
 * rimette tutto com'era.
 */
trait ProjectRichieste
{
    private const CAMBI_DI_UNA_RICHIESTA = 100;

    /** I cambi che si provano, al più: anche su un piano piccolo, e per righe del piano. */
    private const CAMBI_PROVABILI = 75;

    private const LAVORO_DI_UNA_PROVA = 1500;

    /** Le richieste di un progetto, al più, di ogni stato. */
    private const RICHIESTE_PER_PROGETTO = 500;

    private const METODI_DEI_CAMBI = [
        'progetto' => ['modifica'], 'riga' => ['crea', 'modifica', 'sposta', 'elimina'],
        'assegnazione' => ['crea', 'modifica', 'elimina'], 'risorsa' => ['crea', 'modifica', 'elimina'],
    ];

    private const RIFERIMENTI_NEI_CAMBI = ['padre_id', 'prima_di_id', 'responsabile_risorsa_id', 'risorsa_id', 'riga_id'];

    private const GRUPPI_DEI_CAMBI = ['ambito', 'tempi', 'costi', 'obiettivi'];

    private const RICHIESTE_APERTE = ['da_decidere', 'differita'];

    private const ESITI_DI_UNA_RICHIESTA = ['autorizzata', 'rifiutata', 'differita'];

    private const NUMERI_AUTORIZZABILI = ['durata', 'altri_costi', 'budget_manuale', 'riserva', 'costo_in_piu'];

    /** @var array<string, array<string, mixed>> per id, in ordine di nascita */
    private array $richiesteDiProject = [];

    /** Il progetto di cui si stanno eseguendo i cambi di una richiesta: i metodi che li scrivono non guardano chi chiama. */
    private ?string $perContoDiUnaRichiesta = null;

    /** @var array{string, bool}|null la richiesta autorizzata che sta scrivendo, e se chi l'ha decisa gestisce */
    private ?array $richiestaCheScrive = null;

    /** @return array{int, array<string, mixed>} */
    private function elencaRichiesteDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);
        $posizione = fn (string $numero) => preg_match('/^[1-9][0-9]{0,8}$/D', $numero) === 1 ? [sprintf('%09d', (int) $numero)] : null;
        $voci = function () use ($suo, $chi, $accesso) {
            $sue = array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $suo['id']);

            if ($accesso === 'membro') {
                $sue = array_filter($sue, function (array $r) use ($suo, $chi) {
                    $forma = $this->voceRichiesta($r, $suo, $chi);

                    return $forma['posso_decidere'] || $forma['ho_deciso'];
                });
            }

            return array_map(fn (array $r) => ['numero' => (string) $r['numero'], 'id' => $r['id']], array_values($sue));
        };

        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.richieste.elenca:'.$suo['id'], 'numero', $voci,
            fn (array $voce) => $posizione($voce['numero']), $posizione, true);

        return [$stato, [
            'data' => array_map(fn (array $voce) => $this->voceRichiesta($this->richiesteDiProject[$voce['id']], $suo, $chi), $pagina['data']),
            'successivo' => $pagina['successivo'],
        ]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraRichiestaDiProject(Request $richiesta, string $progetto, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = $this->richiestaDelProgetto($suo, $id);
        $forma = $this->voceRichiesta($sua, $suo, $chi);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if ($accesso === 'membro' && ! $forma['posso_decidere'] && ! $forma['ho_deciso']) {
            throw new Problema('permesso_negato');
        }

        $diOggi = null;

        if (in_array($sua['stato'], self::RICHIESTE_APERTE, true) && count($sua['cambi']) <= $this->cambiProvabili($suo)) {
            $prova = $this->provaDeiCambi($richiesta, $suo, $this->cambiDaEseguire($sua));
            $diOggi = isset($prova['rifiuto']) ? null : $prova;
        }

        $vista = $forma['posso_decidere'] || $forma['ho_deciso'] ? 'gestisce' : $accesso;
        $effetto = null;

        if ($diOggi !== null) {
            foreach ($sua['cambi'] as $n => $cambio) {
                $adesso = (array) $diOggi['cambi'][$n]['prima'];
                $allora = (array) $cambio['prima'];
                // Il costo in più oggi può sommarsi all'altro campo: allora «oggi» è il valore del campo che cambia adesso.
                $diversi = array_diff_key($adesso, $allora) !== [] && isset($cambio['campi']['costo_in_piu'])
                    ? $adesso
                    : array_filter(array_combine(array_keys($allora), array_map(fn (string $campo) => $adesso[$campo] ?? null, array_keys($allora))),
                        fn (mixed $valore, string $campo) => $valore != $allora[$campo], ARRAY_FILTER_USE_BOTH);

                if ($diversi !== []) {
                    $forma['cambi'][$n] = $this->voceCambio($cambio + ['oggi' => $diversi], $suo, $accesso, $vista);
                }
            }

            $effetto = $this->effettoDiOggi($suo, $diOggi['effetto'], $vista);
        }

        return [200, ['data' => $forma + [
            'effetto_di_oggi' => $effetto,
            'chi_decide' => array_map(fn (string $nominativo) => $this->nomeDelNominativo($nominativo, $suo['workspace']), $this->aChiVaLaRichiesta($suo, $sua)),
        ]]];
    }

    /**
     * L'effetto di una prova sul piano di adesso, col confronto col piano iniziale in vigore.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $effetto
     * @return array<string, mixed>
     */
    private function effettoDiOggi(array $progetto, array $effetto, string $vista): array
    {
        $versione = $effetto['piano_iniziale_versione'];
        $base = array_column($this->pianiInizialiDiProject[$progetto['id']], 'bac', 'versione')[$versione];

        return self::effettoVisto($effetto + ['sul_piano_iniziale' => [
            'versione' => $versione, 'giorni' => $effetto['slittamento'],
            'budget' => ['importo' => $effetto['bac_dopo']['importo'] - $base, 'valuta' => $progetto['valuta']],
        ]], $vista);
    }

    /**
     * Quanti cambi si possono provare su un piano com'è adesso.
     *
     * @param  array<string, mixed>  $progetto
     */
    private function cambiProvabili(array $progetto): int
    {
        return min(self::CAMBI_PROVABILI, max(1, intdiv(self::LAVORO_DI_UNA_PROVA, max(1, count($progetto['righe'])))));
    }

    /** @param array<string, mixed> $progetto */
    private function cambiEntroIlTetto(array $progetto, int $quanti): void
    {
        $massimo = $this->cambiProvabili($progetto);

        if ($quanti > $massimo) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.cambi_per_il_piano', ['massimo' => $massimo]), 'regola' => 'troppo_lungo', 'pointer' => '#/cambi',
            ]], estensioni: ['limite' => $massimo]);
        }
    }

    /** @return array{int, array<string, mixed>} */
    private function creaRichiestaDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoColPiano($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.richieste.crea', $chi, $impronta, function () use ($richiesta, $chi, $corpo, $progetto) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $dati = $this->testi->validaCorpo($corpo, [
                ...self::regoleDeiCambi(),
                'motivo' => ['bail', 'nullable', 'string', 'max:2000'],
                'versione_piano' => ['bail', 'required', 'integer:strict', 'min:1'],
            ]);
            // I cambi com'erano nel corpo: `campi` è il corpo di un altro metodo, e lo valida lui.
            $cambi = array_values(Testi::pulisci($corpo)['cambi']);
            $this->formaDeiCambi($suo, $cambi);

            if (! isset($this->pianiInizialiDiProject[$suo['id']])) {
                throw new Problema('piano_non_approvato');
            }

            if (count(array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $suo['id'])) >= self::RICHIESTE_PER_PROGETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RICHIESTE_PER_PROGETTO], limite: 'richieste_di_modifica_per_progetto');
            }

            // Si chiede ciò che si è visto.
            if ($dati['versione_piano'] !== $suo['versione_piano']) {
                throw new Problema('versione_superata');
            }

            $this->cambiEntroIlTetto($suo, count($cambi));

            $prova = $this->provaDeiCambi($richiesta, $suo, $cambi);

            if (isset($prova['rifiuto'])) {
                throw new Problema('dati_non_validi', $this->erroriDelCambio(...$prova['rifiuto']));
            }

            $id = self::id();
            $this->richiesteDiProject[$id] = [
                'id' => $id, 'progetto' => $suo['id'],
                'numero' => 1 + max([0, ...array_column(array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $suo['id']), 'numero')]),
                'stato' => 'da_decidere', 'motivo' => $dati['motivo'] ?? null, 'chiesta_da' => $chi['persona'],
                'cambi' => array_map(fn (array $cambio) => $this->cambioSenzaNome($suo, $id, $cambio), $prova['cambi']),
                'effetto' => $prova['effetto'], 'motivi' => $prova['motivi'], 'creata_il' => now()->toImmutable()->startOfMillisecond(),
                'decisione' => null, 'piano_iniziale_nato' => null, 'aumento_dell_autorita' => null,
            ];

            return [201, ['data' => $this->voceRichiesta($this->richiesteDiProject[$id], $suo, $chi)],
                ['Location' => "/v1/project/progetti/{$suo['id']}/richieste/{$id}"]];
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function decidiRichiestaDiProject(Request $richiesta, array $corpo, string $progetto, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoColPiano($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'richiesta' => $id]];

        return $this->conIdempotenza($richiesta, 'project.progetti.richieste.decisione.crea', $chi, $impronta, function () use ($richiesta, $chi, $corpo, $progetto, $id) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $sua = $this->richiestaDelProgetto($suo, $id);
            $this->soloChiPuoDecidereLaRichiesta($suo, $chi, $sua);
            $autorizza = ($corpo['esito'] ?? null) === 'autorizzata';
            $dati = $this->testi->validaCorpo($corpo, [
                'esito' => ['bail', 'required', 'string', Rule::in(self::ESITI_DI_UNA_RICHIESTA)],
                // Chi rifiuta o rimanda dice perché.
                'nota' => ['bail', $autorizza ? 'nullable' : 'required', 'string', 'max:2000'],
                'valori_autorizzati' => ['bail', 'sometimes', 'array', 'list', 'max:'.($autorizza ? self::CAMBI_DI_UNA_RICHIESTA : 0)],
                'valori_autorizzati.*' => ['bail', 'required', 'array:indice,campi'],
                'valori_autorizzati.*.indice' => ['bail', 'required', 'integer:strict', 'min:0'],
                'valori_autorizzati.*.campi' => ['bail', 'required', 'array'],
                'versione_piano' => ['bail', 'required', 'integer:strict', 'min:1'],
            ]);
            $valori = array_values(Testi::pulisci($corpo)['valori_autorizzati'] ?? []);

            if (! in_array($sua['stato'], self::RICHIESTE_APERTE, true)) {
                throw new Problema('richiesta_gia_decisa');
            }

            // Si decide solo ciò che si è visto.
            if ($dati['versione_piano'] !== $suo['versione_piano']) {
                throw new Problema('versione_superata');
            }

            // Non si autorizza ciò che `mostra` non può più riprovare; rimandare e rifiutare sì.
            if ($autorizza && count($sua['cambi']) > $this->cambiProvabili($suo)) {
                throw new Problema('richiesta_non_applicabile', estensioni: ['pointer' => '#/cambi']);
            }

            $nomine = self::chiDecideAiGate($suo);
            $indicata = array_values(array_filter($nomine, fn (array $n) => $n['campo'] === 'utente_id' && $n['valore'] === $chi['persona']))[0] ?? null;
            // Chi la Governance indica decide col potere suo, anche se ha pure quello dell'autorità: del suo budget non consuma niente.
            $autorita = $indicata === null ? $this->autoritaPerIlCambiamento($suo, $chi['persona']) : null;
            $autorita = $autorita !== null && self::autoritaArrivaA($autorita, $sua['motivi'], $sua['effetto']['differenza']['importo']) ? $autorita : null;

            if ($autorita === null && $nomine === []) {
                throw new Problema('gate_senza_approvatore');
            }

            $conModifiche = $this->controllaIValoriAutorizzati($sua, $valori);
            $esito = $dati['esito'];
            $stato = $autorizza && $conModifiche ? 'autorizzata_con_modifiche' : $esito;
            $gestisce = fn (?string $utente) => $utente !== null && in_array($this->membri[$chi['workspace']][$utente] ?? null, self::RUOLI_DI_PROJECT, true)
                && $this->accessoAlProgetto($suo, [...$chi, 'persona' => $utente]) === 'gestisce';

            if ($autorita !== null) {
                $firma = ['decisore_id' => $autorita['nominativo'], 'comitato' => false, 'decisore_gestisce' => $gestisce($chi['persona']), 'registrata_da' => null];
            } else {
                $comitato = $suo['decide'] === 'comitato';
                $nomina = $comitato ? $indicata : ($indicata ?? $nomine[0]);
                $firma = [
                    'decisore_id' => $comitato ? null : $nomina['nominativo_id'], 'comitato' => $comitato,
                    'decisore_gestisce' => $gestisce(($nomina['campo'] ?? null) === 'utente_id' ? $nomina['valore'] : null),
                    'registrata_da' => $comitato || $indicata === null ? $chi['persona'] : null,
                ];
            }

            $oggi = $this->oggiDi($chi['persona']);
            $ora = now()->toImmutable()->startOfMillisecond();
            $versione = null;
            $aumento = null;

            if ($autorizza) {
                [$versione, $aumento] = $this->applicaLaRichiesta($richiesta, $suo, $sua, $valori, $firma, $autorita, $chi, $ora);
                // Autorizzare è una scrittura del piano, in più di quelle dei cambi.
                $this->progettiDiProject[$suo['id']]['versione_piano']++;
                $suo = $this->progettiDiProject[$suo['id']];
            }

            $this->richiesteDiProject[$sua['id']] = array_replace($sua, [
                'stato' => $stato, 'piano_iniziale_nato' => $versione, 'aumento_dell_autorita' => $aumento,
                'decisione' => ['esito' => $esito, 'nota' => $dati['nota'] ?? null, 'valori_autorizzati' => $valori, 'il' => $ora] + $firma,
            ]);
            $this->rigaDiRegistroNataDaSola($suo, 'decisioni', ['nominato_id' => $firma['decisore_id']], [
                'testo' => null, 'data' => $oggi, 'riferimento' => ['richiesta_id' => $sua['id']],
                'esito' => ['numero' => $sua['numero'], 'esito' => $stato, 'comitato' => $firma['comitato'], 'piano_iniziale_versione' => $versione],
            ]);

            // Una decisione si legge con la richiesta: niente Location.
            return [201, ['data' => ['stato' => $stato, 'piano_iniziale_nato' => $versione]], []];
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function ritiraRichiestaDiProject(Request $richiesta, array $corpo, string $progetto, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoColPiano($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'richiesta' => $id]];

        return $this->conIdempotenza($richiesta, 'project.progetti.richieste.ritiro.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $id) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $sua = $this->richiestaDelProgetto($suo, $id);
            $this->testi->validaCorpo($corpo, []);

            if (! in_array($sua['stato'], self::RICHIESTE_APERTE, true)) {
                throw new Problema('richiesta_gia_decisa');
            }

            $this->richiesteDiProject[$sua['id']]['stato'] = 'ritirata';

            return [201, ['data' => ['stato' => 'ritirata']], []];
        });
    }

    /** @return array<string, mixed> */
    private function richiestaDelProgetto(array $progetto, string $id): array
    {
        $richiesta = $this->richiesteDiProject[strtolower($id)] ?? null;

        return $richiesta !== null && $richiesta['progetto'] === $progetto['id'] ? $richiesta : throw new Problema('non_trovato');
    }

    /** La decide chi la Scheda indica, la registra chi gestisce a nome di chi non ha un account, o l'autorità per ciò che può. */
    private function soloChiPuoDecidereLaRichiesta(array $progetto, array $chi, array $richiesta): void
    {
        if (self::puoDecidereAiGate($progetto, $chi['persona']) || $this->voceDelega($progetto, $this->accessoAlProgetto($progetto, $chi))['posso_registrare']) {
            return;
        }

        $autorita = $this->autoritaPerIlCambiamento($progetto, $chi['persona']);

        // Una differita porta già la sua firma ma è aperta: se ora è oltre ciò che le resta non la decide, o firmerebbe un altro.
        $sentitaGia = ! in_array($richiesta['stato'], self::RICHIESTE_APERTE, true)
            && ($richiesta['decisione']['decisore_id'] ?? null) === ($autorita['nominativo'] ?? '');

        if ($autorita === null || ! (self::autoritaPuoDecidere($autorita, $richiesta) || $sentitaGia)) {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * L'autorità per il cambiamento di PRINCE2, con ciò che ha già approvato e ciò che le resta; con `$persona`, solo se è lei.
     *
     * @return array{nominativo: string, utente: string, usato: int, resta: int|null}|null
     */
    private function autoritaPerIlCambiamento(array $progetto, ?string $persona = null): ?array
    {
        $utente = $progetto['tipo'] === 'prince2' ? ($progetto['delega_autorita'] ?? null) : null;

        if ($utente === null || ($persona !== null && $utente !== $persona)) {
            return null;
        }

        $usato = $this->usatoDallAutorita($progetto, $utente);
        $budget = $progetto['delega_budget'] ?? null;

        return ['nominativo' => $progetto['delega_nominativo'], 'utente' => $utente, 'usato' => $usato, 'resta' => $budget === null ? null : $budget - $usato];
    }

    private function usatoDallAutorita(array $progetto, ?string $utente): int
    {
        $sue = array_filter($this->richiesteDiProject, function (array $r) use ($progetto, $utente) {
            $nominativo = $this->nominativiDiProject[$r['decisione']['decisore_id'] ?? ''] ?? null;

            return $r['progetto'] === $progetto['id'] && $utente !== null && $nominativo !== null && $nominativo[0] === 'utente_id' && $nominativo[1] === $utente;
        });

        return (int) array_sum(array_column($sue, 'aumento_dell_autorita'));
    }

    /**
     * Senza un budget per i cambiamenti decide le sole richieste che non lo aumentano; sotto zero non decide niente.
     *
     * @param  array{resta: int|null}  $autorita
     * @param  list<string>  $motivi
     */
    private static function autoritaArrivaA(array $autorita, array $motivi, int $differenza): bool
    {
        $tetto = $autorita['resta'] ?? 0;

        return $tetto >= 0 && ! in_array('obiettivi', $motivi, true) && max(0, $differenza) <= $tetto;
    }

    private static function autoritaPuoDecidere(array $autorita, array $richiesta): bool
    {
        return self::autoritaArrivaA($autorita, $richiesta['motivi'], $richiesta['effetto']['differenza']['importo']);
    }

    /** @return list<string> i nominativi di chi la decide adesso */
    private function aChiVaLaRichiesta(array $progetto, array $richiesta): array
    {
        $autorita = in_array($richiesta['stato'], self::RICHIESTE_APERTE, true) ? $this->autoritaPerIlCambiamento($progetto) : null;

        return $autorita !== null && self::autoritaPuoDecidere($autorita, $richiesta) && isset($this->membri[$progetto['workspace']][$autorita['utente']])
            ? [$autorita['nominativo']] : array_values(array_column(self::chiDecideAiGate($progetto), 'nominativo_id'));
    }

    /** Le richieste da decidere che può decidere chi chiama: le differite non «aspettano». */
    private function richiesteDaDecidere(array $progetto, string $persona): int
    {
        $indicata = self::puoDecidereAiGate($progetto, $persona);
        $autorita = $this->autoritaPerIlCambiamento($progetto, $persona);

        return count(array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $progetto['id'] && $r['stato'] === 'da_decidere'
            && ($indicata || ($autorita !== null && self::autoritaPuoDecidere($autorita, $r)))));
    }

    /**
     * Lo schema `RichiestaDiModifica`. Ciò che chi legge non vede è `null`, il fatto resta.
     *
     * @return array<string, mixed>
     */
    private function voceRichiesta(array $richiesta, array $progetto, array $chi): array
    {
        $accesso = $this->accessoAlProgetto($progetto, $chi);
        $aperta = in_array($richiesta['stato'], self::RICHIESTE_APERTE, true);
        $autorita = $this->autoritaPerIlCambiamento($progetto, $chi['persona']);
        $decido = $aperta && (self::puoDecidereAiGate($progetto, $chi['persona']) || ($autorita !== null && self::autoritaPuoDecidere($autorita, $richiesta)));
        $decisione = $richiesta['decisione'];
        $nominativo = $this->nominativiDiProject[$decisione['decisore_id'] ?? ''] ?? null;
        $deciso = ($decisione['registrata_da'] ?? null) === $chi['persona']
            || ($nominativo !== null && $nominativo[0] === 'utente_id' && $nominativo[1] === $chi['persona']);
        $vista = $decido || $deciso ? 'gestisce' : $accesso;

        return [
            'id' => $richiesta['id'], 'numero' => $richiesta['numero'], 'stato' => $richiesta['stato'], 'motivo' => $richiesta['motivo'],
            'cambi' => array_map(fn (array $cambio) => $this->voceCambio($cambio, $progetto, $accesso, $vista), $richiesta['cambi']),
            'effetto' => self::effettoVisto($richiesta['effetto'], $vista),
            'motivi_fuori_delega' => $richiesta['motivi'],
            'chiesta_da' => $this->personaDiUnProgetto($progetto['workspace'], $richiesta['chiesta_da']),
            'creata_il' => self::iso($richiesta['creata_il']),
            'decisione' => $decisione === null ? null : [
                'esito' => $decisione['esito'], 'nota' => $decisione['nota'],
                'valori_autorizzati' => array_map(fn (array $valore) => [
                    'indice' => $valore['indice'],
                    'campi' => $this->voceCambio(['oggetto' => $richiesta['cambi'][$valore['indice']]['oggetto'], 'campi' => $valore['campi']], $progetto, $accesso, $vista)['campi'],
                ], $decisione['valori_autorizzati']),
                'decisore' => $this->nomeDelNominativo($decisione['decisore_id'], $progetto['workspace']), 'comitato' => $decisione['comitato'],
                'decisore_gestisce' => $decisione['decisore_gestisce'],
                'registrata_da' => $this->personaDiUnProgetto($progetto['workspace'], $decisione['registrata_da']),
                'il' => self::iso($decisione['il']),
            ],
            'piano_iniziale_nato' => $richiesta['piano_iniziale_nato'],
            'versione_piano' => $progetto['versione_piano'],
            'posso_decidere' => $decido,
            'posso_registrare' => $aperta && $this->voceDelega($progetto, $accesso)['posso_registrare'],
            'ho_deciso' => $deciso,
        ];
    }

    /**
     * @param  string  $accesso  quello vero: i prezzi di una risorsa guardano solo lui
     * @param  string  $vista  quello con cui si legge la richiesta: chi la decide ne legge gli importi
     * @return array<string, mixed>
     */
    private function voceCambio(array $cambio, array $progetto, string $accesso, string $vista): array
    {
        if (isset($cambio['nome_nominativo_id'])) {
            $cambio['campi']['nome'] = $this->nomeDelNominativo($cambio['nome_nominativo_id'], $progetto['workspace'])['nome'];
            unset($cambio['nome_nominativo_id']);
        }

        // Di un'assegnazione chi non gestisce vede il fatto, non i valori: come in cronologia.
        $tutto = $cambio['oggetto'] === 'assegnazione' && $vista !== 'gestisce';
        $nascosti = match ($cambio['oggetto']) {
            'riga' => $vista === 'gestisce' ? [] : [...self::COSTI_NASCOSTI_DELLA_RIGA, 'costo_in_piu'],
            'risorsa' => $accesso === 'gestisce' ? [] : ['prezzo', 'competenze', 'note'],
            'progetto' => self::datiNascostiDelProgetto($vista),
            default => $tutto ? ['quantita'] : [],
        };

        foreach (['campi', 'prima', 'dopo', 'oggi'] as $parte) {
            if (is_array($cambio[$parte] ?? null)) {
                $cambio[$parte] = array_replace($cambio[$parte], array_intersect_key(array_fill_keys($nascosti, null), $cambio[$parte]));
            }
        }

        if ($tutto) {
            $cambio = array_replace($cambio, ['prima' => null, 'dopo' => null]);
            unset($cambio['oggi']);
        }

        // Un oggetto senza campi resta un oggetto.
        if (($cambio['campi'] ?? null) === []) {
            $cambio['campi'] = (object) [];
        }

        return $cambio;
    }

    /** @return array<string, mixed> */
    private static function effettoVisto(array $effetto, string $accesso): array
    {
        if (in_array($accesso, ['gestisce', 'sponsor'], true)) {
            return $effetto;
        }

        if (isset($effetto['sul_piano_iniziale'])) {
            $effetto['sul_piano_iniziale']['budget'] = null;
        }

        return array_replace($effetto, ['bac_prima' => null, 'bac_dopo' => null, 'differenza' => null, 'scostamento_budget' => null]);
    }

    /** @return array<string, list<mixed>> la forma della lista nel corpo di chi la manda */
    private static function regoleDeiCambi(): array
    {
        return [
            'cambi' => ['bail', 'required', 'array', 'list', 'min:1', 'max:'.self::CAMBI_DI_UNA_RICHIESTA],
            'cambi.*' => ['bail', 'required', 'array'],
            'cambi.*.operazione' => ['bail', 'required', 'string', Rule::in(['crea', 'modifica', 'sposta', 'elimina'])],
            'cambi.*.oggetto' => ['bail', 'required', 'string', Rule::in(array_keys(self::METODI_DEI_CAMBI))],
            'cambi.*.id' => ['bail', 'sometimes', 'required', 'string', 'max:64'],
            'cambi.*.riferimento_temporaneo' => ['bail', 'sometimes', 'required', 'string', 'max:64'],
            'cambi.*.campi' => ['bail', 'sometimes', 'array'],
        ];
    }

    /** La forma della lista, prima di toccare qualcosa. */
    private function formaDeiCambi(array $progetto, array $cambi): void
    {
        $nati = [];

        foreach ($cambi as $n => $cambio) {
            ['operazione' => $operazione, 'oggetto' => $oggetto] = $cambio;
            $id = $cambio['id'] ?? null;
            $riferimento = $cambio['riferimento_temporaneo'] ?? null;
            $rifiuta = fn (string $campo, string $chiave, string $regola) => throw new Problema('dati_non_validi', [
                ['detail' => $this->testi->testo($chiave, ['attribute' => $campo]), 'regola' => $regola, 'pointer' => "#/cambi/{$n}/{$campo}"],
            ]);

            if (! in_array($operazione, self::METODI_DEI_CAMBI[$oggetto], true)) {
                $rifiuta('operazione', 'regole.cambio_operazione', 'valore_non_ammesso');
            }

            if ($operazione === 'crea') {
                if ($id !== null) {
                    $rifiuta('id', 'regole.cambio_crea_senza_id', 'campo_vietato');
                }

                if ($riferimento !== null) {
                    if (isset($nati[$riferimento])) {
                        $rifiuta('riferimento_temporaneo', 'regole.cambio_riferimento_doppio', 'valore_non_ammesso');
                    }

                    $nati[$riferimento] = $oggetto;
                }
            } elseif ($id === null && $riferimento === null) {
                $rifiuta('id', 'validation.required', 'obbligatorio');
            } elseif ($riferimento !== null && ($id !== null || ($nati[$riferimento] ?? null) !== $oggetto)) {
                $rifiuta('riferimento_temporaneo', 'regole.cambio_riferimento', 'valore_non_ammesso');
            } elseif ($oggetto === 'progetto' && strtolower((string) $id) !== $progetto['id']) {
                $rifiuta('id', 'regole.cambio_senza_oggetto', 'non_trovato');
            }

            if (($operazione === 'elimina') === array_key_exists('campi', $cambio)) {
                $operazione === 'elimina'
                    ? $rifiuta('campi', 'regole.cambio_elimina_senza_campi', 'campo_vietato')
                    : $rifiuta('campi', 'validation.required', 'obbligatorio');
            }

            $riga = $cambio['campi']['riga_id'] ?? null;

            if ($oggetto === 'assegnazione' && $operazione === 'crea' && (! is_string($riga) || $riga === '')) {
                throw new Problema('dati_non_validi', [
                    ['detail' => $this->testi->testo('validation.required', ['attribute' => 'riga_id']), 'regola' => 'obbligatorio', 'pointer' => "#/cambi/{$n}/campi/riga_id"],
                ]);
            }
        }
    }

    /**
     * Esegue i cambi e rimette tutto com'era: dice che cosa farebbero, o quale è rifiutato.
     *
     * @return array{cambi: list<array<string, mixed>>, effetto: array<string, mixed>, motivi: list<string>}|array{rifiuto: array{int, Problema, string}}
     */
    private function provaDeiCambi(Request $richiesta, array $progetto, array $cambi): array
    {
        $comEra = $this->statoDiProjectPerUnaProva();
        $iniziale = $this->pianoInizialeInVigore($progetto['id']);
        $prima = $this->misuraDelPiano($progetto, $iniziale);
        $voci = count($this->cronologieDiProject[$progetto['id']] ?? []);

        try {
            $esito = $this->eseguiICambi($richiesta, $progetto['id'], $cambi);

            if (isset($esito['rifiuto'])) {
                return $esito;
            }

            $toccati = array_filter(array_slice($this->cronologieDiProject[$progetto['id']] ?? [], $voci), fn (array $v) => $v['gruppo'] !== null);

            return ['cambi' => $esito['cambi']] + $this->esitoDeiCambi($progetto['id'], $iniziale, $prima, array_column($toccati, 'gruppo'));
        } finally {
            $this->rimettiLoStatoDiProject($comEra);
        }
    }

    /** @return list<mixed> */
    private function statoDiProjectPerUnaProva(): array
    {
        return [
            $this->progettiDiProject, $this->cronologieDiProject, $this->nominativiDiProject, $this->scrittureDiProject,
            $this->pianiInizialiDiProject, $this->vociDiRegistro, $this->nomiDeiProgetti,
        ];
    }

    /** @param list<mixed> $stato */
    private function rimettiLoStatoDiProject(array $stato): void
    {
        [
            $this->progettiDiProject, $this->cronologieDiProject, $this->nominativiDiProject, $this->scrittureDiProject,
            $this->pianiInizialiDiProject, $this->vociDiRegistro, $this->nomiDeiProgetti,
        ] = $stato;
    }

    /** @return array{fine: string|null, bac: int, slittamento: int|null} */
    private function misuraDelPiano(array $progetto, ?array $iniziale): array
    {
        $foto = self::fotoDelPiano($progetto, self::fasiDiProject(new AlberoDiProject($progetto['righe'])), '', null, null);
        $calendario = new CalendarioDiProject($this->paeseDiProject($progetto), $progetto['chiusure']);

        return [
            'fine' => $foto['fine'], 'bac' => $foto['bac'],
            'slittamento' => $foto['fine'] === null || ($iniziale['fine'] ?? null) === null ? null : $calendario->distanza($iniziale['fine'], $foto['fine']),
        ];
    }

    /**
     * Che cosa la scrittura fa al piano approvato, e perché sarebbe fuori delega.
     *
     * @param  list<string>  $gruppi  quelli dei dati controllati toccati
     * @return array{effetto: array<string, mixed>, motivi: list<string>}
     */
    private function esitoDeiCambi(string $id, ?array $iniziale, array $prima, array $gruppi): array
    {
        $progetto = $this->progettiDiProject[$id];
        $dopo = $this->misuraDelPiano($progetto, $iniziale);
        // A piano in costruzione non c'è niente con cui confrontarsi, e niente è fuori delega.
        $base = $iniziale['bac'] ?? 0;
        $denaro = fn (int $importo) => ['importo' => $importo, 'valuta' => $progetto['valuta']];
        $slitta = $dopo['slittamento'] !== null && $dopo['slittamento'] > ($progetto['delega_giorni'] ?? 10) && $dopo['slittamento'] > ($prima['slittamento'] ?? 0);
        $costa = ($dopo['bac'] - $base) * 10000 > ($progetto['delega_costi'] ?? 500) * $base && $dopo['bac'] > $prima['bac'];
        $calendario = new CalendarioDiProject($this->paeseDiProject($progetto), $progetto['chiusure']);

        return [
            'effetto' => [
                'piano_iniziale_versione' => $iniziale['versione'] ?? null,
                'fine_prima' => $prima['fine'], 'fine_dopo' => $dopo['fine'],
                'bac_prima' => $denaro($prima['bac']), 'bac_dopo' => $denaro($dopo['bac']),
                'slittamento' => $dopo['slittamento'],
                'scostamento_budget' => $base === 0 ? null : self::quantitaDiProject((int) round(($dopo['bac'] - $base) * 10000 / $base)),
                'giorni' => $prima['fine'] === null || $dopo['fine'] === null ? null : $calendario->distanza($prima['fine'], $dopo['fine']),
                'differenza' => $denaro($dopo['bac'] - $prima['bac']),
            ],
            'motivi' => $iniziale === null ? [] : array_keys(array_filter([
                'ambito' => in_array('ambito', $gruppi, true), 'obiettivi' => in_array('obiettivi', $gruppi, true),
                'tempi' => $slitta, 'costi' => $costa,
            ])),
        ];
    }

    /**
     * Esegue i cambi nell'ordine. Chi chiama rimette lo stato se uno è rifiutato.
     *
     * @return array{cambi: list<array<string, mixed>>, spostati: array<int, array{string|null, string|null}>, temporanei: array<string, string|null>}|array{rifiuto: array{int, Problema, string}}
     */
    private function eseguiICambi(Request $richiesta, string $progetto, array $cambi): array
    {
        $veri = [];
        $temporanei = [];
        $letti = [];
        $spostati = [];
        $vero = fn (mixed $valore) => is_string($valore) ? ($veri[$valore] ?? $valore) : $valore;
        $this->perContoDiUnaRichiesta = $progetto;

        try {
            foreach ($cambi as $n => $cambio) {
                ['operazione' => $operazione, 'oggetto' => $oggetto] = $cambio;
                $riferimento = $cambio['riferimento_temporaneo'] ?? null;
                $id = $operazione === 'crea' ? null : ($riferimento === null ? strtolower($cambio['id']) : $veri[$riferimento]);
                $corpo = $cambio['campi'] ?? null;

                if ($corpo !== null) {
                    foreach (array_intersect(self::RIFERIMENTI_NEI_CAMBI, array_keys($corpo)) as $campo) {
                        $corpo[$campo] = $veri[is_string($corpo[$campo]) ? $corpo[$campo] : ''] ?? $corpo[$campo];
                    }

                    if (is_array($corpo['predecessori'] ?? null)) {
                        $corpo['predecessori'] = array_map(fn (mixed $legame) => is_array($legame) && array_key_exists('riga_id', $legame)
                            ? array_replace($legame, ['riga_id' => $veri[is_string($legame['riga_id']) ? $legame['riga_id'] : ''] ?? $legame['riga_id']])
                            : $legame, $corpo['predecessori']);
                    }
                }

                $voci = count($this->cronologieDiProject[$progetto] ?? []);
                $prima = $this->progettiDiProject[$progetto];
                $sommato = null;

                try {
                    if ($operazione === 'modifica' && $oggetto === 'riga' && array_key_exists('costo_in_piu', $corpo ?? [])) {
                        [$corpo, $sommato] = $this->corpoColCostoInPiu($prima, (string) $id, $corpo);
                    }

                    $nato = $this->chiamaPerUnCambio($richiesta, $progetto, $operazione, $oggetto, $id, $corpo);
                } catch (Problema $problema) {
                    return ['rifiuto' => [$n, $sommato === null ? $problema : self::sulCostoInPiu($problema, $sommato), match (true) {
                        $operazione === 'crea' && $oggetto === 'assegnazione' => 'campi/riga_id',
                        $riferimento === null => 'id',
                        default => 'riferimento_temporaneo',
                    }]];
                }

                if ($operazione === 'crea') {
                    $temporanei[(string) $nato] = $riferimento;

                    if ($riferimento !== null) {
                        $veri[$riferimento] = (string) $nato;
                    }
                }

                $sue = array_slice($this->cronologieDiProject[$progetto] ?? [], $voci);
                $letto = $this->cambioLetto($operazione, $oggetto, (string) ($nato ?? $id), $corpo, $prima, $this->progettiDiProject[$progetto]);
                $gruppi = array_column(array_filter($sue, fn (array $v) => $v['oggetto_id'] === (string) ($nato ?? $id)), 'gruppo');
                $senza = function (mixed $valore) use (&$senza, $temporanei): mixed {
                    return match (true) {
                        is_array($valore) => array_map($senza, $valore),
                        is_string($valore) && array_key_exists($valore, $temporanei) => $temporanei[$valore],
                        default => $valore,
                    };
                };
                $scritto = $letto !== null;

                if ($operazione === 'sposta' && $scritto && isset($letto['prima'], $letto['dopo'])) {
                    $spostati[$n] = [$letto['prima']['padre_id'] ?? null, $letto['dopo']['padre_id'] ?? null];
                }

                $letti[] = [
                    'operazione' => $operazione, 'oggetto' => $oggetto,
                    ...array_intersect_key($cambio, array_flip(['id', 'riferimento_temporaneo', 'campi'])),
                    'gruppo' => $scritto ? (array_values(array_intersect(self::GRUPPI_DEI_CAMBI, $gruppi))[0] ?? null) : null,
                    'oggetto_nome' => $letto['nome'] ?? null,
                    'prima' => $scritto && ($letto['prima'] ?? []) !== [] ? $senza($letto['prima']) : null,
                    'dopo' => $scritto && ($letto['dopo'] ?? []) !== [] ? $senza($letto['dopo']) : null,
                ];
            }

            return ['cambi' => $letti, 'spostati' => $spostati, 'temporanei' => $temporanei];
        } finally {
            $this->perContoDiUnaRichiesta = null;
        }
    }

    /** Chiama il metodo del finto che scrive l'oggetto, come se il corpo arrivasse da chi ha fatto la richiesta. */
    private function chiamaPerUnCambio(Request $richiesta, string $progetto, string $operazione, string $oggetto, ?string $id, ?array $corpo): ?string
    {
        $psr = new RichiestaPsr(
            $operazione === 'elimina' ? 'DELETE' : 'POST', 'https://finto.invalid/v1/project',
            [...$richiesta->toPsrRequest()->getHeaders(), 'Content-Type' => ['application/json']], $corpo === null ? '' : (string) json_encode((object) $corpo),
        );
        $sotto = new Request($psr->withoutHeader('Idempotency-Key')->withoutHeader('If-Match')->withoutHeader('Host'));
        $corpo ??= [];
        $riga = null;

        if ($oggetto === 'assegnazione') {
            if ($operazione === 'crea') {
                $riga = (string) $corpo['riga_id'];
                unset($corpo['riga_id']);
            } else {
                $riga = $this->progettiDiProject[$progetto]['assegnazioni'][(string) $id]['riga_id'] ?? throw new Problema('non_trovato');
            }
        }

        $risposta = match ("{$oggetto}.{$operazione}") {
            'progetto.modifica' => $this->modificaProgetto($sotto, $corpo, $progetto),
            'riga.crea' => $this->creaRiga($sotto, $corpo, $progetto),
            'riga.modifica' => $this->modificaRiga($sotto, $corpo, $progetto, (string) $id),
            'riga.sposta' => $this->spostaRiga($sotto, $corpo, $progetto, (string) $id),
            'riga.elimina' => $this->eliminaRiga($sotto, $progetto, (string) $id),
            'assegnazione.crea' => $this->creaAssegnazione($sotto, $corpo, $progetto, $riga),
            'assegnazione.modifica' => $this->modificaAssegnazione($sotto, $corpo, $progetto, $riga, (string) $id),
            'assegnazione.elimina' => $this->eliminaAssegnazione($sotto, $progetto, $riga, (string) $id),
            'risorsa.crea' => $this->creaRisorsa($sotto, $corpo, $progetto),
            'risorsa.modifica' => $this->modificaRisorsa($sotto, $corpo, $progetto, (string) $id),
            'risorsa.elimina' => $this->eliminaRisorsa($sotto, $progetto, (string) $id),
        };

        return $operazione === 'crea' ? $risposta[1]['data']['id'] : null;
    }

    /**
     * Il nome dell'oggetto e i valori di prima e di dopo di un cambio appena eseguito; `null` se non ha scritto niente.
     *
     * @param  array<string, mixed>|null  $campi  il corpo eseguito
     * @return array{nome: string|null, prima: array<string, mixed>|null, dopo: array<string, mixed>|null}|null
     */
    private function cambioLetto(string $operazione, string $oggetto, string $id, ?array $campi, array $prima, array $dopo): ?array
    {
        $esito = fn (?string $nome, ?array $da, ?array $a) => ['nome' => $nome, 'prima' => $da, 'dopo' => $a];
        // I campi nell'ordine delle regole del metodo che li scrive: è quello che il backoffice tiene.
        $campi = $campi === null ? null : $this->nellOrdineDelleRegole($oggetto, $campi);
        $chiesti = array_filter($campi ?? [], fn (mixed $valore) => $valore !== null);

        if ($oggetto === 'progetto') {
            $valori = function (array $p) use ($campi): array {
                $tutti = [
                    'nome' => $p['nome'], 'decide' => $p['decide'], 'inizio' => $p['inizio'], 'chiusure' => $p['chiusure'] === [] ? null : $p['chiusure'],
                    'obiettivo' => $p['obiettivo'], 'perche' => $p['perche'], 'fine_desiderata' => $p['fine_desiderata'],
                    'budget_massimo' => self::denaroDiProject($p, $p['budget_massimo']), 'riserva' => self::denaroDiProject($p, $p['riserva']),
                ];

                return array_intersect_key($tutti, $campi ?? []);
            };

            return $esito($prima['nome'], $valori($prima), $valori($dopo));
        }

        if ($oggetto === 'riga') {
            $era = $prima['righe'][$id] ?? null;
            $ora = $dopo['righe'][$id] ?? null;

            if ($operazione === 'crea') {
                return $esito($ora['nome'], null, $chiesti);
            }

            if ($operazione === 'elimina') {
                return $esito($era['nome'], ['genere' => $era['genere'], 'nome' => $era['nome']], null);
            }

            if ($era === $ora && ($operazione === 'modifica' || array_keys($prima['righe']) === array_keys($dopo['righe']))) {
                return null;
            }

            if ($operazione === 'sposta') {
                $posto = fn (array $p) => ['padre_id' => $p['righe'][$id]['padre_id'], 'codice' => (new AlberoDiProject($p['righe']))->codice($id)];

                return $esito($ora['nome'], $posto($prima), $posto($dopo));
            }

            $valori = function (array $riga, array $p) use ($campi): array {
                $suoi = [];

                foreach (array_keys($campi) as $campo) {
                    $valore = $riga[$campo] ?? null;
                    $suoi[$campo] = $valore !== null && in_array($campo, self::IMPORTI_DELLA_RIGA, true) ? self::denaroDiProject($p, $valore) : $valore;
                }

                return $suoi;
            };

            return $esito($era['nome'], $valori($era, $prima), $valori($ora, $dopo));
        }

        if ($oggetto === 'assegnazione') {
            $era = $prima['assegnazioni'][$id] ?? null;
            $ora = $dopo['assegnazioni'][$id] ?? null;

            if ($era === $ora) {
                return null;
            }

            $dati = function (array $assegnazione, array $p): array {
                $voce = self::voceAssegnazione($p, $assegnazione);

                return ['risorsa_id' => $voce['risorsa_id'], 'quantita' => $voce['quantita']];
            };

            return $esito(($dopo['righe'] + $prima['righe'])[($ora ?? $era)['riga_id']]['nome'] ?? null,
                $era === null ? null : $dati($era, $prima), $ora === null ? null : $dati($ora, $dopo));
        }

        // Di chi è la risorsa un cambio non porta il nome: restano gli id.
        if ($operazione === 'crea') {
            return $esito(null, null, array_diff_key($chiesti, ['nome' => true]));
        }

        if ($operazione === 'elimina') {
            return $esito(null, ['tipo' => $prima['risorse'][$id]['tipo']], null);
        }

        $valori = function (array $risorsa, array $p) use ($campi): array {
            $suoi = [];

            foreach (array_diff(array_keys($campi), ['nome']) as $campo) {
                $suoi[$campo] = array_key_exists($campo, $risorsa) ? $risorsa[$campo] : ($risorsa['nominato'][$campo] ?? null);
            }

            if (($suoi['prezzo'] ?? null) !== null) {
                $suoi['prezzo'] = self::denaroDiProject($p, $suoi['prezzo']);
            }

            return $suoi;
        };

        return $esito(null, $valori($prima['risorse'][$id], $prima), $valori($dopo['risorse'][$id], $dopo));
    }

    /** @return array<string, mixed> */
    private function nellOrdineDelleRegole(string $oggetto, array $campi): array
    {
        $ordine = match ($oggetto) {
            'riga' => ['genere', 'nome', 'padre_id', 'prima_di_id', ...array_keys($this->regoleDellaRiga($campi))],
            'risorsa' => ['tipo', 'utente_id', ...array_keys($this->regoleDellaRisorsa($campi))],
            default => [],
        };

        return array_replace(array_intersect_key(array_flip(array_values(array_filter($ordine, fn (string $campo) => ! str_contains($campo, '.')))), $campi), $campi);
    }

    /** @return array{array<string, mixed>, string} il corpo di righe.modifica, e il campo su cui il costo in più si è sommato */
    private function corpoColCostoInPiu(array $progetto, string $riga, array $campi): array
    {
        $insieme = array_values(array_intersect(['altri_costi', 'budget_manuale'], array_keys($campi)));

        if ($insieme !== []) {
            throw new Problema('dati_non_validi', array_map(fn (string $campo) => [
                'detail' => $this->testi->testo('validation.prohibited', ['attribute' => $campo]), 'regola' => 'campo_vietato', 'pointer' => "#/{$campo}",
            ], $insieme));
        }

        $in = ['costo_in_piu' => $campi['costo_in_piu']];
        $this->testi->validaCorpo($in, [
            'costo_in_piu' => ['bail', 'required', 'array:importo,valuta'],
            'costo_in_piu.importo' => ['bail', 'required', 'integer:strict', 'between:1,999999999999'],
            'costo_in_piu.valuta' => ['bail', 'required', 'string', Rule::in([$progetto['valuta']])],
        ]);
        unset($campi['costo_in_piu']);
        $sua = self::rigaDelProgetto($progetto, $riga);
        $su = $sua['budget_manuale'] === null ? 'altri_costi' : 'budget_manuale';

        return [$campi + [$su => self::denaroDiProject($progetto, (int) $sua[$su] + $in['costo_in_piu']['importo'])], $su];
    }

    private static function sulCostoInPiu(Problema $problema, string $su): Problema
    {
        if ($problema->errori === []) {
            return $problema;
        }

        return new Problema($problema->codice, array_map(fn (array $errore) => in_array($su, explode('/', $errore['pointer'] ?? ''), true)
            ? array_replace($errore, ['pointer' => '#/costo_in_piu']) : $errore, $problema->errori));
    }

    /** @return list<array{detail: string, regola: string, pointer: string}> l'errore di un cambio rifiutato, col puntatore sul suo posto */
    private function erroriDelCambio(int $n, Problema $problema, string $chiave): array
    {
        if ($problema->errori !== []) {
            return array_map(fn (array $errore) => array_replace($errore, ['pointer' => rtrim("#/cambi/{$n}/campi/".substr($errore['pointer'] ?? '#/', 2), '/')]), $problema->errori);
        }

        return $problema->codice === 'non_trovato'
            ? [['detail' => $this->testi->testo('regole.cambio_senza_oggetto'), 'regola' => 'non_trovato', 'pointer' => "#/cambi/{$n}/{$chiave}"]]
            : [['detail' => $this->testi->testo('regole.cambio_rifiutato', ['motivo' => $this->testi->testo("errori.{$problema->codice}.title")]), 'regola' => 'valore_non_ammesso', 'pointer' => "#/cambi/{$n}"]];
    }

    /** Il nome di chi è una risorsa non si copia nella richiesta: sta nel suo nominativo, dove si anonimizza. */
    private function cambioSenzaNome(array $progetto, string $richiesta, array $cambio): array
    {
        if ($cambio['oggetto'] !== 'risorsa' || ! is_string($cambio['campi']['nome'] ?? null)) {
            return $cambio;
        }

        $id = self::id();
        $this->nominativiDiProject[$id] = ['nome', $cambio['campi']['nome'], $progetto['id'], $progetto['workspace'], 'richiesta', $richiesta];
        unset($cambio['campi']['nome']);

        return $cambio + ['nome_nominativo_id' => $id];
    }

    /** @return list<array<string, mixed>> i cambi salvati, nella forma in cui si eseguono; di un nome anonimizzato la prova ne usa uno suo */
    private function cambiDaEseguire(array $richiesta): array
    {
        return array_map(function (array $cambio) use ($richiesta) {
            if (isset($cambio['nome_nominativo_id'])) {
                $workspace = $this->progettiDiProject[$richiesta['progetto']]['workspace'];
                $cambio['campi']['nome'] = $this->nomeDelNominativo($cambio['nome_nominativo_id'], $workspace)['nome'] ?? 'nominativo '.$cambio['nome_nominativo_id'];
            }

            return array_intersect_key($cambio, array_flip(['operazione', 'oggetto', 'id', 'riferimento_temporaneo', 'campi']));
        }, $richiesta['cambi']);
    }

    /** Si autorizzano diversi i soli numeri che il cambio porta. */
    private function controllaIValoriAutorizzati(array $richiesta, array $valori): bool
    {
        $visti = [];
        $diversi = false;

        foreach ($valori as $k => ['indice' => $indice, 'campi' => $campi]) {
            if (! isset($richiesta['cambi'][$indice]) || isset($visti[$indice])) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.decisione_indice'), 'regola' => 'valore_non_ammesso', 'pointer' => "#/valori_autorizzati/{$k}/indice"]]);
            }

            $visti[$indice] = true;
            $chiesti = (array) ($richiesta['cambi'][$indice]['campi'] ?? []);

            foreach ($campi as $campo => $valore) {
                if (! in_array($campo, self::NUMERI_AUTORIZZABILI, true) || ! array_key_exists($campo, $chiesti)) {
                    throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.decisione_campo'), 'regola' => 'campo_vietato', 'pointer' => "#/valori_autorizzati/{$k}/campi/{$campo}"]]);
                }

                $diversi = $diversi || (is_array($valore) ? $chiesti[$campo] != $valore : $chiesti[$campo] !== $valore);
            }
        }

        return $diversi;
    }

    /** @return list<array<string, mixed>> i cambi della richiesta coi valori autorizzati; il nome di una risorsa si rilegge */
    private function cambiAutorizzati(array $progetto, array $richiesta, array $valori): array
    {
        $autorizzati = array_column($valori, 'campi', 'indice');
        $cambi = [];

        foreach ($richiesta['cambi'] as $n => $cambio) {
            if (isset($cambio['nome_nominativo_id'])) {
                $nome = $this->nomeDelNominativo($cambio['nome_nominativo_id'], $progetto['workspace'])['nome']
                    ?? throw new Problema('richiesta_non_applicabile', estensioni: ['pointer' => "#/cambi/{$n}"]);
                $cambio['campi']['nome'] = $nome;
            }

            if (isset($autorizzati[$n])) {
                $cambio['campi'] = array_replace((array) $cambio['campi'], $autorizzati[$n]);
            }

            $cambi[] = array_intersect_key($cambio, array_flip(['operazione', 'oggetto', 'id', 'riferimento_temporaneo', 'campi']));
        }

        return $cambi;
    }

    /** @return array{int, int|null} la versione del piano iniziale che nasce e l'aumento che l'autorità consuma */
    private function applicaLaRichiesta(Request $http, array $progetto, array $richiesta, array $valori, array $firma, ?array $autorita, array $chi, mixed $ora): array
    {
        $cambi = $this->cambiAutorizzati($progetto, $richiesta, $valori);

        $comEra = $this->statoDiProjectPerUnaProva();
        $iniziale = $this->pianoInizialeInVigore($progetto['id']);
        $prima = $this->misuraDelPiano($progetto, $iniziale);
        $this->richiestaCheScrive = [$richiesta['id'], $firma['decisore_gestisce']];

        try {
            $esito = $this->eseguiICambi($http, $progetto['id'], $cambi);

            if (isset($esito['rifiuto'])) {
                throw $this->rifiutoDellaDecisione($this->progettiDiProject[$progetto['id']], $richiesta, $valori, ...$esito['rifiuto']);
            }

            $aumento = null;

            // L'autorità si misura su ciò che la sola richiesta fa oggi, coi valori autorizzati.
            if ($autorita !== null) {
                $voci = array_slice($this->cronologieDiProject[$progetto['id']], count($comEra[1][$progetto['id']] ?? []));
                ['effetto' => $effetto, 'motivi' => $motivi] = $this->esitoDeiCambi($progetto['id'], $iniziale, $prima, array_values(array_filter(array_column($voci, 'gruppo'))));

                if (! self::autoritaArrivaA($autorita, $motivi, $effetto['differenza']['importo'])) {
                    throw new Problema('permesso_negato');
                }

                $aumento = max(0, $effetto['differenza']['importo']);
            }
        } catch (Problema $problema) {
            $this->rimettiLoStatoDiProject($comEra);

            throw $problema;
        } finally {
            $this->richiestaCheScrive = null;
        }

        $suo = $this->progettiDiProject[$progetto['id']];
        $versione = $iniziale['versione'] + 1;
        $this->pianiInizialiDiProject[$suo['id']][] = array_replace(
            self::fotoDelPiano($suo, self::fasiDiProject(new AlberoDiProject($suo['righe'])), '', $firma['decisore_id'], $ora),
            ['versione' => $versione, 'origine' => 'richiesta', 'gate_id' => null, 'richiesta_id' => $richiesta['id']],
        );
        $this->cronologieDiProject[$suo['id']][] = [
            'id' => self::id(), 'creata_il' => $ora, 'autore_id' => $chi['persona'], 'oggetto_tipo' => 'progetto', 'oggetto_id' => $suo['id'],
            'oggetto_nome' => $suo['nome'], 'nominativo' => null, 'dato' => 'piano_iniziale', 'gruppo' => null, 'prima' => null, 'dopo' => $versione,
            'via' => 'richiesta', 'richiesta_id' => $richiesta['id'], 'decisore_gestisce' => $firma['decisore_gestisce'],
        ];

        return [$versione, $aumento];
    }

    /** Un numero autorizzato che la scrittura rifiuta è un errore di chi decide; ogni altro rifiuto dice che la richiesta non si applica più. */
    private function rifiutoDellaDecisione(array $progetto, array $richiesta, array $valori, int $n, Problema $problema, string $chiave): Problema
    {
        foreach ($valori as $k => $suoi) {
            if ($suoi['indice'] !== $n) {
                continue;
            }

            $errori = [];

            foreach ($problema->errori as $errore) {
                $campo = explode('/', $errore['pointer'] ?? '')[1] ?? '';

                if (! array_key_exists($campo, $suoi['campi'])) {
                    continue;
                }

                // Un campo che la riga non ha non è un errore di chi decide, se neanche ciò che era chiesto passa.
                if (($errore['regola'] ?? null) !== 'campo_vietato' || $this->ilChiestoPassa($progetto, $richiesta['cambi'], $n, $campo)) {
                    $errori[] = array_replace($errore, ['pointer' => "#/valori_autorizzati/{$k}/campi/".substr($errore['pointer'], 2)]);
                }
            }

            if ($errori !== []) {
                return new Problema('dati_non_validi', $errori);
            }
        }

        return new Problema('richiesta_non_applicabile', estensioni: ['pointer' => $this->erroriDelCambio($n, $problema, $chiave)[0]['pointer']]);
    }

    /** La sola durata: chiesta `null` non scrive niente, e una milestone ammette lo zero e nessun altro numero. */
    private function ilChiestoPassa(array $progetto, array $cambi, int $n, string $campo): bool
    {
        $cambio = $cambi[$n];
        $chiesti = (array) ($cambio['campi'] ?? []);

        if ($campo !== 'durata' || ! array_key_exists('durata', $chiesti)) {
            return false;
        }

        if ($chiesti['durata'] !== 0) {
            return $chiesti['durata'] === null;
        }

        $riferimento = $cambio['riferimento_temporaneo'] ?? null;
        $nascita = $riferimento === null ? [] : array_values(array_filter($cambi,
            fn (array $altro) => $altro['operazione'] === 'crea' && ($altro['riferimento_temporaneo'] ?? null) === $riferimento));
        $genere = $nascita !== [] ? ((array) $nascita[0]['campi'])['genere'] ?? null
            : array_column($progetto['righe'], 'genere', 'id')[strtolower((string) ($cambio['id'] ?? ''))] ?? null;

        return $genere === 'milestone';
    }
}
