<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * I metodi dell'app `project` del backoffice finto (#4550): come il backoffice, vogliono l'app attiva nel workspace (conProject()).
 * L'ordine dei controlli è quello del vero: gettone, workspace, ruolo, app, corpo.
 *
 * Dei progetti (#4548) il finto non ha ancora nomine, risorse e righe del piano: c'è chi crea il progetto, che ne è il project manager
 * responsabile e la sola risorsa. Quindi `accesso` è `gestisce` per proprietario, amministratore e creatore, `lettura` per ogni altro;
 * `miei` sono quelli creati da chi chiama; `fine_prevista` e `avanzamento` restano `null`; la valuta si blocca col solo budget massimo.
 */
trait Project
{
    /** Le scelte di un workspace che non ne ha mai fatte (App\Models\Project\Impostazioni::PARTENZA). */
    private const IMPOSTAZIONI_DI_PROJECT = [
        'primo_giorno' => 'lunedi',
        'tipo_di_partenza' => 'piano',
        'proponi_modelli' => true,
        'paese' => 'IT',
        'promemoria_di_partenza' => 1440,
        'giorni_attivita_ferma' => 5,
    ];

    /** La prima fase del piano di partenza, per lingua (lang/{lingua}/project.php del backoffice). */
    private const PRIMA_FASE = ['it' => 'Avvio', 'en' => 'Initiation', 'es' => 'Inicio'];

    private const TIPI_DI_PROGETTO = ['piano', 'uni11648', 'pmp', 'prince2', 'scrum'];

    private const STATI_DI_PROGETTO = ['bozza', 'in_pianificazione', 'in_corso', 'in_chiusura', 'chiuso'];

    private const PROGETTI_PER_WORKSPACE = 500;

    private const RUOLI_DI_PROJECT = ['proprietario', 'amministratore', 'membro'];

    /** @var array<string, array<string, mixed>> le scelte di Project cambiate, per workspace */
    private array $impostazioniDiProject = [];

    /** @var array<string, array<string, mixed>> i progetti non eliminati, per id */
    private array $progettiDiProject = [];

    /** @var array<string, string> il nome di ogni progetto nato, anche eliminato: è la posizione del suo cursore */
    private array $nomiDeiProgetti = [];

    /**
     * @param  list<string>  $ruoli
     * @return array{persona: string, accesso: string, workspace: string}
     */
    private function conAppProject(Request $richiesta, array $ruoli = []): array
    {
        $chi = $this->conWorkspace($richiesta, $ruoli);

        if (! $this->appAttiva($chi['workspace'], 'project')) {
            throw new Problema('app_non_attiva');
        }

        return $chi;
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraImpostazioniDiProject(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta);

        return [200, ['data' => $this->impostazioniDiProject[$chi['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @param  list<string>  $ruoli
     * @return array{int, array<string, mixed>}
     */
    private function modificaImpostazioniDiProject(Request $richiesta, array $corpo, array $ruoli): array
    {
        $chi = $this->conAppProject($richiesta, $ruoli);
        // `modificaCrm` è il corpo di ogni PATCH del finto: serve almeno un campo.
        $campi = $this->modificaCrm($corpo, [
            'primo_giorno' => ['bail', 'filled', 'string', Rule::in(['lunedi', 'domenica'])],
            'tipo_di_partenza' => ['bail', 'filled', 'string', Rule::in(['piano', 'uni11648', 'pmp', 'prince2', 'scrum'])],
            'proponi_modelli' => ['filled', 'boolean:strict'],
            'paese' => ['bail', 'filled', 'string', Rule::in(['IT'])],
            'promemoria_di_partenza' => ['bail', 'nullable', 'integer:strict', Rule::in([0, 60, 1440])],
            'giorni_attivita_ferma' => ['bail', 'filled', 'integer:strict', Rule::in([3, 5, 7, 10])],
        ]);

        $scelte = [...($this->impostazioniDiProject[$chi['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT), ...$campi];
        $this->impostazioniDiProject[$chi['workspace']] = $scelte;

        return [200, ['data' => $scelte]];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaProgetti(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $query = self::query($richiesta);
        $lista = 'project.progetti.elenca:'.json_encode([($query['miei'] ?? null) === 'true', $query['tipo'] ?? null, $query['area_id'] ?? null, $query['stato'] ?? null]);

        return $this->paginaDiProgetti($richiesta, $lista, $chi, function () use ($query) {
            return ['miei' => ($query['miei'] ?? null) === 'true'] + $query;
        }, [
            'miei' => ['bail', 'sometimes', 'string', function (string $attributo, mixed $valore, Closure $rifiuta) {
                if (! in_array($valore, ['true', 'false'], true)) {
                    $this->testi->dichiara($attributo, 'valore_non_ammesso');
                    $rifiuta('validation.in')->translate(['attribute' => 'miei']);
                }
            }],
            'tipo' => ['sometimes', 'string', Rule::in(self::TIPI_DI_PROGETTO)],
            'area_id' => ['sometimes', 'string', 'max:64'],
            'stato' => ['sometimes', 'string', Rule::in(self::STATI_DI_PROGETTO)],
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function cercaProgetti(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $lista = 'project.progetti.ricerca.crea:'.json_encode([
            $corpo['q'] ?? null, ($corpo['miei'] ?? false) === true, $corpo['tipo'] ?? null, $corpo['area_id'] ?? null, $corpo['stato'] ?? null,
        ]);

        return $this->paginaDiProgetti($richiesta, $lista, $chi, fn () => $this->testi->validaCorpo($corpo, [
            'q' => ['bail', 'required', 'string', 'max:160'],
            'miei' => ['bail', 'nullable', 'boolean:strict'],
            'tipo' => ['bail', 'nullable', 'string', Rule::in(self::TIPI_DI_PROGETTO)],
            'area_id' => ['bail', 'nullable', 'string', 'max:64'],
            'stato' => ['bail', 'nullable', 'string', Rule::in(self::STATI_DI_PROGETTO)],
        ]), []);
    }

    /**
     * Una pagina di progetti per nome (maiuscole e accenti non contano) e poi id. `$filtri` si chiede dopo i parametri della query.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  Closure(): array<string, mixed>  $filtri
     * @param  array<string, mixed>  $regole
     * @return array{int, array<string, mixed>}
     */
    private function paginaDiProgetti(Request $richiesta, string $lista, array $chi, Closure $filtri, array $regole): array
    {
        $posizione = fn (array $voce) => [Str::lower(Str::ascii($voce['nome'])), $voce['id']];
        $voci = function () use ($chi, $filtri) {
            $f = $filtri();
            $parole = preg_split('/\s+/u', mb_strtolower((string) ($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $trovati = array_filter($this->progettiDiProject, function (array $progetto) use ($chi, $f, $parole) {
                if ($progetto['workspace'] !== $chi['workspace'] || (($f['miei'] ?? false) === true && $progetto['creatore'] !== $chi['persona'])) {
                    return false;
                }

                foreach (['tipo', 'area_id', 'stato'] as $campo) {
                    if (isset($f[$campo]) && $progetto[$campo] !== ($campo === 'area_id' ? strtolower($f[$campo]) : $f[$campo])) {
                        return false;
                    }
                }

                foreach ($parole as $parola) {
                    if (! str_contains(mb_strtolower($progetto['nome']), $parola)) {
                        return false;
                    }
                }

                return true;
            });

            return array_values(array_map(fn (array $progetto) => $this->voceProgetto($progetto, $chi), $trovati));
        };

        return $this->pagina($richiesta, $lista, 'id', $voci, $posizione,
            fn (string $id) => isset($this->nomiDeiProgetti[$id]) ? $posizione(['nome' => $this->nomiDeiProgetti[$id], 'id' => $id]) : null, regole: $regole);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaProgetto(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);

        return $this->conIdempotenza($richiesta, 'project.progetti.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['required', 'string', 'max:160', new NomeScritto],
                'tipo' => ['bail', 'required', 'string', 'in:piano,uni11648,pmp,prince2'],
                'area_id' => ['bail', 'required', 'string', $this->areaDiProject($chi['workspace'])],
                'descrizione' => ['nullable', 'string', 'max:500'],
            ]);

            if (count(array_filter($this->progettiDiProject, fn (array $p) => $p['workspace'] === $chi['workspace'])) >= self::PROGETTI_PER_WORKSPACE) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::PROGETTI_PER_WORKSPACE], limite: 'progetti_per_workspace');
            }

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $lingua = $this->workspace[$chi['workspace']]['lingua_contenuti'] ?? $this->persone[$chi['persona']]['lingua'];
            $this->progettiDiProject[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'creatore' => $chi['persona'],
                'nome' => $campi['nome'], 'tipo' => $campi['tipo'], 'area_id' => strtolower($campi['area_id']), 'descrizione' => $campi['descrizione'] ?? null,
                'obiettivo' => null, 'perche' => null, 'inizio' => null, 'fine_desiderata' => null, 'budget_massimo' => null, 'valuta' => 'EUR',
                'decide' => 'sponsor', 'avvio_chiuso_il' => null, 'stato' => 'bozza', 'chiusure' => [], 'versione_piano' => 1,
                'fase_corrente' => ['id' => self::id(), 'nome' => self::PRIMA_FASE[$lingua] ?? self::PRIMA_FASE['it']],
                'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];
            $this->nomiDeiProgetti[$id] = $campi['nome'];

            return [201, ['data' => $this->voceProgetto($this->progettiDiProject[$id], $chi)], ['Location' => "/v1/project/progetti/{$id}"]];
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraProgetto(Request $richiesta, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);

        return [200, ['data' => $this->voceProgetto($this->progettoDelWorkspace($chi['workspace'], $id), $chi)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaProgetto(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $progetto = $this->progettoDelWorkspace($chi['workspace'], $id);
        $this->soloChiGestisceIlProgetto($progetto, $chi);

        // Importo e valuta del budget stanno insieme: obbligatori solo quando il budget c'è.
        $conBudget = is_array($corpo['budget_massimo'] ?? null) ? 'required' : 'sometimes';
        $giorno = ['bail', 'string', 'date_format:Y-m-d', $this->giornoDiProject()];
        $campi = $this->modificaCrm($corpo, [
            'nome' => ['bail', 'filled', 'string', 'max:160', new NomeScritto],
            'area_id' => ['bail', 'filled', 'string', $this->areaDiProject($chi['workspace'])],
            'descrizione' => ['bail', 'nullable', 'string', 'max:500'],
            'obiettivo' => ['bail', 'nullable', 'string', 'max:10000'],
            'perche' => ['bail', 'nullable', 'string', 'max:10000'],
            'inizio' => ['nullable', ...$giorno],
            'fine_desiderata' => ['nullable', ...$giorno],
            'budget_massimo' => ['bail', 'nullable', 'array', function (string $campo, mixed $budget, Closure $rifiuta) {
                if ($budget === []) {
                    $this->testi->dichiara($campo, 'obbligatorio');
                    $rifiuta('validation.required')->translate(['attribute' => $this->testi->nome($campo)]);
                }
            }],
            'budget_massimo.importo' => ['bail', $conBudget, 'integer:strict', 'between:0,1000000000000'],
            'budget_massimo.valuta' => ['bail', $conBudget, 'string', 'max:3'],
            'valuta' => ['bail', 'filled', 'string', Rule::in(self::CRM_VALUTE)],
            'decide' => ['bail', 'filled', 'string', Rule::in(['sponsor', 'comitato'])],
            'avvio_chiuso_il' => ['bail', 'nullable', 'string', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z'],
            'chiusure' => ['bail', 'array', 'list', 'max:100'],
            'chiusure.*' => ['bail', 'array'],
            'chiusure.*.da' => ['required', ...$giorno],
            'chiusure.*.a' => ['required', ...$giorno, 'after_or_equal:chiusure.*.da'],
            'chiusure.*.nome' => ['bail', 'required', 'string', 'max:100', new NomeScritto],
        ]);

        $valuta = $campi['valuta'] ?? $progetto['valuta'];

        if ($valuta !== $progetto['valuta'] && $progetto['budget_massimo'] !== null) {
            throw $this->erroreCrm('valuta', 'regole.valuta_con_importi', 'valore_non_ammesso');
        }

        if (isset($campi['budget_massimo']) && $campi['budget_massimo']['valuta'] !== $valuta) {
            throw $this->erroreCrm('budget_massimo.valuta', 'regole.valuta_del_progetto', 'valore_non_ammesso');
        }

        if (($campi['decide'] ?? null) === 'comitato' && $progetto['tipo'] === 'prince2') {
            throw $this->erroreCrm('decide', 'regole.decide_in_prince2', 'valore_non_ammesso');
        }

        $dopo = $progetto;

        foreach (['nome', 'descrizione', 'obiettivo', 'perche', 'inizio', 'fine_desiderata', 'valuta', 'decide'] as $campo) {
            if (array_key_exists($campo, $campi)) {
                $dopo[$campo] = $campi[$campo];
            }
        }

        if (isset($campi['area_id'])) {
            $dopo['area_id'] = strtolower($campi['area_id']);
        }

        if (array_key_exists('budget_massimo', $campi)) {
            $dopo['budget_massimo'] = $campi['budget_massimo']['importo'] ?? null;
        }

        if (array_key_exists('avvio_chiuso_il', $campi)) {
            $dopo['avvio_chiuso_il'] = $campi['avvio_chiuso_il'] === null ? null : CarbonImmutable::parse($campi['avvio_chiuso_il'])->utc();
        }

        if (array_key_exists('chiusure', $campi)) {
            $dopo['chiusure'] = array_map(fn (array $c) => ['da' => $c['da'], 'a' => $c['a'], 'nome' => $c['nome']], array_values($campi['chiusure']));
        }

        if ($dopo != $progetto) {
            if ($dopo['inizio'] !== $progetto['inizio'] || $dopo['chiusure'] !== $progetto['chiusure']) {
                $dopo['versione_piano']++;
            }

            $dopo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
            $this->progettiDiProject[$dopo['id']] = $dopo;
            $this->nomiDeiProgetti[$dopo['id']] = $dopo['nome'];
        }

        return [200, ['data' => $this->voceProgetto($dopo, $chi)]];
    }

    /** @return array{int, null} */
    private function eliminaProgetto(Request $richiesta, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $progetto = $this->progettoDelWorkspace($chi['workspace'], $id);
        $this->soloChiGestisceIlProgetto($progetto, $chi);
        unset($this->progettiDiProject[$progetto['id']]);

        return [204, null];
    }

    /** @return array<string, mixed> un progetto del workspace: di un altro, eliminato o che non c'è è 404 */
    private function progettoDelWorkspace(string $workspace, string $id): array
    {
        $progetto = $this->progettiDiProject[strtolower($id)] ?? null;

        return $progetto !== null && $progetto['workspace'] === $workspace ? $progetto : throw new Problema('non_trovato');
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function accessoAlProgetto(array $progetto, array $chi): string
    {
        $gestisce = in_array($this->membri[$chi['workspace']][$chi['persona']], ['proprietario', 'amministratore'], true) || $progetto['creatore'] === $chi['persona'];

        return $gestisce ? 'gestisce' : 'lettura';
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function soloChiGestisceIlProgetto(array $progetto, array $chi): void
    {
        if ($this->accessoAlProgetto($progetto, $chi) !== 'gestisce') {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * Lo schema `Progetto`: i campi che l'accesso non vede ci sono sempre e valgono `null`.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function voceProgetto(array $progetto, array $chi): array
    {
        $accesso = $this->accessoAlProgetto($progetto, $chi);
        $creatore = $this->persone[$progetto['creatore']] ?? null;
        $voce = [
            'id' => $progetto['id'], 'nome' => $progetto['nome'], 'tipo' => $progetto['tipo'], 'area_id' => $progetto['area_id'],
            'descrizione' => $progetto['descrizione'], 'obiettivo' => $progetto['obiettivo'], 'perche' => $progetto['perche'],
            'inizio' => $progetto['inizio'], 'fine_desiderata' => $progetto['fine_desiderata'],
            'budget_massimo' => $progetto['budget_massimo'] === null ? null : ['importo' => $progetto['budget_massimo'], 'valuta' => $progetto['valuta']],
            'valuta' => $progetto['valuta'], 'decide' => $progetto['decide'],
            'avvio_chiuso_il' => $progetto['avvio_chiuso_il'] === null ? null : self::iso($progetto['avvio_chiuso_il']),
            'stato' => $progetto['stato'], 'accesso' => $accesso,
            'referente' => [
                'utente_id' => $progetto['creatore'],
                'nome' => trim(($creatore['nome'] ?? '').' '.($creatore['cognome'] ?? '')) ?: null,
                'attiva' => isset($this->membri[$progetto['workspace']][$progetto['creatore']]),
            ],
            'attivita_totali' => 0, 'versione_piano' => $progetto['versione_piano'], 'fine_prevista' => null, 'avanzamento' => null,
            'fase_corrente' => $progetto['fase_corrente'], 'chiusure' => $progetto['chiusure'],
            'creato_il' => self::iso($progetto['creato_il']), 'aggiornato_il' => self::iso($progetto['aggiornato_il']),
        ];

        return $accesso === 'lettura'
            ? array_merge($voce, ['descrizione' => null, 'obiettivo' => null, 'perche' => null, 'budget_massimo' => null])
            : $voce;
    }

    /** L'`area_id` è una cartella attiva del workspace. */
    private function areaDiProject(string $workspace): Closure
    {
        return function (string $campo, mixed $id, Closure $rifiuta) use ($workspace) {
            $cartella = $this->cartelle[strtolower((string) $id)] ?? null;

            if ($cartella === null || $cartella['workspace'] !== $workspace || $cartella['stato'] !== 'attiva') {
                $this->testi->dichiara($campo, 'non_trovato');
                $rifiuta('regole.cartella_del_workspace')->translate();
            }
        };
    }

    /** Le date di un progetto stanno fra il 1900-01-01 e il 2200-12-31. */
    private function giornoDiProject(): Closure
    {
        return function (string $campo, mixed $giorno, Closure $rifiuta) {
            foreach (['validation.after_or_equal' => ['1900-01-01', $giorno < '1900-01-01'], 'validation.before_or_equal' => ['2200-12-31', $giorno > '2200-12-31']] as $messaggio => [$limite, $fuori]) {
                if ($fuori) {
                    $this->testi->dichiara($campo, 'fuori_intervallo');
                    $rifiuta($messaggio)->translate(['attribute' => $this->testi->nome($campo), 'date' => $limite]);
                }
            }
        };
    }
}
