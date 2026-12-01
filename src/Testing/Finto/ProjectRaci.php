<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * La matrice RACI e i ruoli del metodo del backoffice finto (#4603, zr-project R-30): le stesse regole di App\Project\Raci e
 * App\Project\RuoliDelMetodo. `$progetto['raci']` tiene le sole righe scritte, nell'ordine della prima scrittura: id di riga =>
 * celle; `$progetto['nomine_tolte']` le nomine eliminate, per ritrovare chi era scritto su di loro.
 */
trait ProjectRaci
{
    private const CELLE_DELLA_RACI = 50;

    /** L'ordine delle lettere quando una persona ne ha più di una. */
    private const LETTERE_DELLA_RACI = ['A', 'R', 'C', 'I'];

    /** tipo => ruolo => [origine, le funzioni delle nomine o il ruolo delle risorse] */
    private const RUOLI_DEL_METODO = [
        'uni11648' => [
            'organizzazione_sponsor' => ['nomine', ['organizzazione_sponsor']],
            'comitato_guida' => ['nomine', ['comitato']],
            'sponsor' => ['nomine', ['sponsor_responsabile']],
            'project_manager' => ['nomine', ['pm_responsabile']],
            'assicurazione' => ['nomine', ['assicurazione']],
            'project_office' => ['nomine', ['project_office']],
            'responsabili_pacchetto' => ['risorse', ['responsabile_pacchetto']],
            'membri_gruppo' => ['risorse', ['membro_gruppo']],
            'stakeholder' => ['registro', []],
        ],
        'prince2' => [
            'comitato_progetto' => ['nomine', ['sponsor_responsabile', 'utente_senior', 'fornitore_senior', 'comitato']],
            'project_executive' => ['nomine', ['sponsor_responsabile']],
            'project_manager' => ['nomine', ['pm_responsabile']],
            'utente_senior' => ['nomine', ['utente_senior']],
            'fornitore_senior' => ['nomine', ['fornitore_senior']],
            'team_manager' => ['risorse', ['responsabile_pacchetto']],
            'garanzia' => ['nomine', ['garanzia']],
            'supporto' => ['nomine', ['supporto']],
        ],
    ];

    /** @return array{int, array<string, mixed>} */
    private function elencaRaci(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $matrice = $this->matrice($suo);
        $ordine = self::ordineDellaMatrice($suo);
        $indici = array_flip($ordine);
        $posizione = fn (string $id) => isset($indici[$id]) ? [sprintf('%05d', $indici[$id])] : null;

        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.raci.elenca', 'riga_id', function () use ($suo, $chi, $matrice, $ordine) {
            if ($this->accessoAlProgetto($suo, $chi) === 'lettura') {
                throw new Problema('permesso_negato');
            }

            return array_map(fn (string $id) => $this->voceRigaDellaRaci($suo, $matrice, $id), $ordine);
        }, fn (array $voce) => $posizione($voce['riga_id']), $posizione);

        return [$stato, ['data' => $pagina['data'], 'colonne' => $this->colonneDellaRaci($suo, $matrice), 'successivo' => $pagina['successivo']]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaRaci(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'celle' => ['bail', 'sometimes', 'array', 'list', 'min:1', 'max:'.self::CELLE_DELLA_RACI],
            'celle.*' => ['bail', 'array'],
            'celle.*.risorsa_id' => ['bail', 'nullable', 'string', 'max:64'],
            'celle.*.nomina_id' => ['bail', 'nullable', 'string', 'max:64'],
            'celle.*.valore' => ['bail', 'present', 'nullable', 'string', Rule::in(['R', 'A', 'A/R', 'C', 'I'])],
            'scritta' => ['bail', 'sometimes', 'boolean:strict', 'declined'],
        ]);

        if (isset($campi['celle'], $campi['scritta'])) {
            throw $this->erroreCrm('scritta', 'regole.celle_o_scritta', 'campo_vietato', ['attribute' => 'scritta']);
        }

        $id = strtolower($riga);
        $genere = self::genereNellaMatrice($suo, $id) ?? throw new Problema('non_trovato');

        if ($genere === 'gate') {
            $campo = isset($campi['celle']) ? 'celle' : 'scritta';

            throw $this->erroreCrm($campo, 'regole.riga_di_gate', 'campo_vietato', ['attribute' => $campo]);
        }

        $matrice = $this->matrice($suo);

        if (! isset($campi['celle'])) {
            unset($suo['raci'][$id]);
        } else {
            $celle = $this->applicateAllaRaci($suo, $matrice, $id, $campi['celle']);
            $suo['raci'][$id] = array_map(fn (string $chiave) => [
                'risorsa_id' => $matrice['candidate'][$chiave]['risorsa_id'], 'nomina_id' => $matrice['candidate'][$chiave]['nomina_id'], 'valore' => $celle[$chiave],
            ], array_keys($celle));
        }

        // La matrice non è il piano: né versione né `aggiornato_il` del progetto cambiano.
        $this->progettiDiProject[$suo['id']] = $suo;

        return [200, ['data' => $this->voceRigaDellaRaci($suo, $matrice, $id)]];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaRuoliDelMetodo(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $righe = self::RUOLI_DEL_METODO[$suo['tipo']] ?? throw new Problema('non_trovato');
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if (! in_array($accesso, ['gestisce', 'sponsor', ...($suo['tipo'] === 'uni11648' ? ['membro'] : [])], true)) {
            throw new Problema('permesso_negato');
        }

        $persona = function (?string $risorsa, ?string $nomina, string $campo, string $valore) use ($suo): array {
            $voce = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => $campo, 'valore' => $valore], $suo['workspace']);

            return [
                'risorsa_id' => $risorsa, 'nomina_id' => $nomina, 'utente_id' => $voce['utente_id'], 'crm_persona_id' => $voce['crm_persona_id'],
                'crm_organizzazione_id' => $voce['crm_organizzazione_id'], 'nome' => $voce['nome_visualizzato'], 'attiva' => $voce['attiva'],
            ];
        };
        $nomine = $suo['nomine'];
        $risorse = $suo['risorse'];
        ksort($nomine);
        ksort($risorse);
        $voci = [];

        foreach ($righe as $ruolo => [$origine, $quali]) {
            $voci[] = ['ruolo' => $ruolo, 'origine' => $origine, 'persone' => match ($origine) {
                'nomine' => array_values(array_map(fn (array $n) => $persona(null, $n['id'], $n['campo'], $n['valore']), array_filter($nomine, fn (array $n) => in_array($n['funzione'], $quali, true)))),
                'risorse' => array_values(array_map(function (array $r) use ($persona) {
                    $campo = (string) array_key_first($r['nominato']);

                    return $persona($r['id'], null, $campo, $r['nominato'][$campo]);
                }, array_filter($risorse, fn (array $r) => in_array($r['ruolo'], $quali, true)))),
                default => $accesso !== 'gestisce' ? null : array_values(array_map(function (array $riga) use ($persona) {
                    [$campo, $valore] = $this->nominativiDiProject[$riga['nominato']['nominativo_id']];

                    return $persona(null, null, $campo, $valore);
                }, $this->listaDegliStakeholder($suo))),
            }];
        }

        return [200, ['data' => $voci]];
    }

    /**
     * Le colonne possibili: le risorse persone e le nomine di chi non è fra loro.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{candidate: array<string, array{risorsa_id: string|null, nomina_id: string|null, campo: string, valore: string}>, di_nomina: array<string, string>, di_tolta: array<string, string>}
     */
    private function matrice(array $progetto): array
    {
        $candidate = $persone = $diNomina = [];
        $risorse = $progetto['risorse'];
        $nomine = $progetto['nomine'];
        ksort($risorse);
        ksort($nomine);

        foreach ($risorse as $risorsa) {
            if (in_array($risorsa['tipo'], self::RISORSE_PERSONE, true)) {
                $campo = (string) array_key_first($risorsa['nominato']);
                $chiave = 'r:'.$risorsa['id'];
                $candidate[$chiave] = ['risorsa_id' => $risorsa['id'], 'nomina_id' => null, 'campo' => $campo, 'valore' => $risorsa['nominato'][$campo]];
                $persone[self::chiNellaRaci($campo, $risorsa['nominato'][$campo], $risorsa['nominativo_id'])] ??= $chiave;
            }
        }

        foreach ($nomine as $nomina) {
            $chi = self::chiNellaRaci($nomina['campo'], $nomina['valore'], $nomina['nominativo_id']);

            if (! isset($persone[$chi])) {
                $persone[$chi] = 'n:'.$nomina['id'];
                $candidate['n:'.$nomina['id']] = ['risorsa_id' => null, 'nomina_id' => $nomina['id'], 'campo' => $nomina['campo'], 'valore' => $nomina['valore']];
            }

            $diNomina[$nomina['id']] = $persone[$chi];
        }

        $diTolta = [];

        foreach ($progetto['nomine_tolte'] ?? [] as $tolta) {
            if (isset($persone[$chi = self::chiNellaRaci($tolta['campo'], $tolta['valore'], $tolta['nominativo_id'])])) {
                $diTolta[$tolta['id']] = $persone[$chi];
            }
        }

        return ['candidate' => $candidate, 'di_nomina' => $diNomina, 'di_tolta' => $diTolta];
    }

    private static function chiNellaRaci(string $campo, string $valore, string $nominativo): string
    {
        if ($campo === 'nome') {
            return str_starts_with($valore, self::NOME_TOLTO) ? 'x:'.$nominativo : 'n:'.mb_strtolower($valore);
        }

        return $campo.':'.$valore;
    }

    /** @param array<string, mixed> $progetto */
    private static function genereNellaMatrice(array $progetto, string $id): ?string
    {
        $riga = $progetto['righe'][$id] ?? null;

        return match (true) {
            $riga === null => null,
            $riga['genere'] === 'voce' && ! (new AlberoDiProject($progetto['righe']))->haFiglie($id) => 'attivita',
            $riga['genere'] === 'milestone' && $riga['tipo'] === 'gate' => 'gate',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<string> prima le attività, poi i gate, in ordine di WBS
     */
    private static function ordineDellaMatrice(array $progetto): array
    {
        $attivita = $gate = [];

        foreach ((new AlberoDiProject($progetto['righe']))->ordine() as $id) {
            match (self::genereNellaMatrice($progetto, $id)) {
                'attivita' => $attivita[] = $id,
                'gate' => $gate[] = $id,
                default => null,
            };
        }

        return [...$attivita, ...$gate];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @return list<string> le colonne di chi ha quella funzione
     */
    private static function colonneDellaFunzione(array $progetto, array $matrice, string $funzione): array
    {
        $nomine = $progetto['nomine'];
        ksort($nomine);

        return array_values(array_map(fn (array $n) => $matrice['di_nomina'][$n['id']], array_filter($nomine, fn (array $n) => $n['funzione'] === $funzione)));
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @return array<string, string> le lettere dei gate, per chiave di colonna
     */
    private static function lettereDeiGate(array $progetto, array $matrice): array
    {
        $comitato = $progetto['decide'] === 'comitato';
        $regole = [
            'R' => ['pm_responsabile', 'altro_pm'],
            'A' => $comitato ? ['sponsor_responsabile', 'comitato'] : ['sponsor_responsabile'],
            'I' => ['altro_sponsor'],
            'C' => ! $comitato && $progetto['tipo'] === 'prince2' ? ['utente_senior', 'fornitore_senior'] : [],
        ];
        $lettere = [];

        foreach ($regole as $lettera => $funzioni) {
            foreach ($funzioni as $funzione) {
                foreach (self::colonneDellaFunzione($progetto, $matrice, $funzione) as $chiave) {
                    $lettere[$chiave][] = $lettera;
                }
            }
        }

        return array_map(self::unisciLettere(...), $lettere);
    }

    /** @param list<string> $lettere */
    private static function unisciLettere(array $lettere): string
    {
        return implode('/', array_values(array_intersect(self::LETTERE_DELLA_RACI, $lettere)));
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @return array<string, string> le celle scritte che sono ancora di qualcuno
     */
    private static function celleLette(array $progetto, array $matrice, string $riga): array
    {
        $lette = [];

        foreach ($progetto['raci'][$riga] as $cella) {
            $chiave = $cella['risorsa_id'] !== null
                ? (isset($matrice['candidate']['r:'.$cella['risorsa_id']]) ? 'r:'.$cella['risorsa_id'] : null)
                : ($matrice['di_nomina'][$cella['nomina_id']] ?? $matrice['di_tolta'][$cella['nomina_id']] ?? null);

            if ($chiave !== null) {
                $lette[$chiave] ??= $cella['valore'];
            }
        }

        return $lette;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @return array<string, string> le celle di un'attività, scritte o derivate dalla WBS
     */
    private static function celleDellAttivita(array $progetto, array $matrice, string $riga): array
    {
        if (isset($progetto['raci'][$riga])) {
            return self::celleLette($progetto, $matrice, $riga);
        }

        $sua = $progetto['righe'][$riga]['responsabile_risorsa_id'] ?? null;
        $responsabile = $sua !== null && isset($matrice['candidate']['r:'.$sua]) ? 'r:'.$sua : null;
        $pm = self::colonneDellaFunzione($progetto, $matrice, 'pm_responsabile')[0] ?? null;
        $lettere = [];

        if ($responsabile !== null) {
            $lettere[$responsabile][] = 'R';
        }

        if ($pm !== null) {
            $lettere[$pm][] = 'A';
        }

        return array_map(self::unisciLettere(...), $lettere);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @return array<string, mixed> lo schema `RigaDellaRaci`
     */
    private function voceRigaDellaRaci(array $progetto, array $matrice, string $id): array
    {
        $tipo = (string) self::genereNellaMatrice($progetto, $id);
        $lettere = $tipo === 'gate' ? self::lettereDeiGate($progetto, $matrice) : self::celleDellAttivita($progetto, $matrice, $id);
        $celle = [];

        foreach ($matrice['candidate'] as $chiave => $colonna) {
            if (isset($lettere[$chiave])) {
                $celle[] = ['risorsa_id' => $colonna['risorsa_id'], 'nomina_id' => $colonna['nomina_id'], 'valore' => $lettere[$chiave]];
            }
        }

        $con = fn (string $lettera) => count(array_filter($lettere, fn (string $valore) => in_array($lettera, explode('/', $valore), true)));

        return [
            'riga_id' => $id, 'tipo' => $tipo, 'scritta' => $tipo === 'attivita' && isset($progetto['raci'][$id]), 'celle' => $celle,
            'controlli' => $tipo === 'gate' ? [] : array_values(array_filter([
                $con('A') === 0 ? 'manca_a' : null, $con('A') > 1 ? 'piu_di_una_a' : null, $con('R') === 0 ? 'manca_r' : null,
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @return list<array<string, mixed>>
     */
    private function colonneDellaRaci(array $progetto, array $matrice): array
    {
        $chiavi = array_values(array_filter(array_keys($matrice['candidate']), fn (string $chiave) => str_starts_with($chiave, 'r:')));
        $altre = [
            ...self::colonneDellaFunzione($progetto, $matrice, 'sponsor_responsabile'),
            ...array_keys(self::lettereDeiGate($progetto, $matrice)),
            ...self::colonneDellaFunzione($progetto, $matrice, 'pm_responsabile'),
        ];
        foreach (array_keys($progetto['raci'] ?? []) as $riga) {
            if (self::genereNellaMatrice($progetto, $riga) === 'attivita') {
                array_push($altre, ...array_keys(self::celleLette($progetto, $matrice, $riga)));
            }
        }

        return array_map(function (string $chiave) use ($progetto, $matrice) {
            $colonna = $matrice['candidate'][$chiave];
            $voce = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => $colonna['campo'], 'valore' => $colonna['valore']], $progetto['workspace']);

            return [
                'risorsa_id' => $colonna['risorsa_id'], 'nomina_id' => $colonna['nomina_id'], 'utente_id' => $voce['utente_id'],
                'crm_persona_id' => $voce['crm_persona_id'], 'nome' => $voce['nome_visualizzato'], 'attiva' => $voce['attiva'],
            ];
        }, array_values(array_unique([...$chiavi, ...$altre])));
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $matrice
     * @param  list<array<string, mixed>>  $mandate
     * @return array<string, string>
     */
    private function applicateAllaRaci(array $progetto, array $matrice, string $riga, array $mandate): array
    {
        $celle = self::celleDellAttivita($progetto, $matrice, $riga);
        $viste = [];

        foreach ($mandate as $n => $cella) {
            $risorsa = $cella['risorsa_id'] ?? null;
            $nomina = $cella['nomina_id'] ?? null;

            if (($risorsa === null) === ($nomina === null)) {
                $campo = 'celle.'.$n.'.'.($risorsa === null ? 'risorsa_id' : 'nomina_id');

                throw $this->erroreCrm($campo, 'regole.cella_di_chi', $risorsa === null ? 'obbligatorio' : 'campo_vietato', ['attribute' => $campo]);
            }

            $campo = 'celle.'.$n.'.'.($risorsa !== null ? 'risorsa_id' : 'nomina_id');

            if ($risorsa !== null) {
                $chiave = isset($matrice['candidate']['r:'.strtolower($risorsa)]) ? 'r:'.strtolower($risorsa) : null;
            } else {
                $sua = $progetto['nomine'][strtolower($nomina)] ?? null;
                $chiave = $sua === null || $sua['campo'] === 'crm_organizzazione_id' ? null : $matrice['di_nomina'][$sua['id']];
            }

            if ($chiave === null) {
                throw $this->erroreCrm($campo, 'regole.colonna_della_raci', 'non_trovato', ['attribute' => $campo]);
            }

            if (isset($viste[$chiave])) {
                throw $this->erroreCrm($campo, 'regole.cella_doppia', 'duplicato', ['attribute' => $campo]);
            }

            $viste[$chiave] = true;

            if ($cella['valore'] === null) {
                unset($celle[$chiave]);
            } else {
                $celle[$chiave] = $cella['valore'];
            }
        }

        return $celle;
    }
}
