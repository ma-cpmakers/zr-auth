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
 * Il referente, `accesso` e `miei` di un progetto (#4548) vengono dalle sue nomine (#4549). Il finto non ha ancora i metodi delle risorse
 * e le righe del piano: fra le risorse ci sono chi crea il progetto e ogni nuovo project manager responsabile; `fine_prevista` e
 * `avanzamento` restano `null`; la valuta si blocca col solo budget massimo.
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

    private const FUNZIONI_DI_PROJECT = ['sponsor_responsabile', 'altro_sponsor', 'comitato', 'pm_responsabile', 'altro_pm', 'utente_senior', 'fornitore_senior'];

    /** Le funzioni che ha una persona sola. */
    private const FUNZIONI_UNICHE = ['sponsor_responsabile', 'pm_responsabile', 'utente_senior', 'fornitore_senior'];

    /** I campi che dicono chi si nomina: se ne manda uno solo. */
    private const NOMINATI = ['utente_id', 'crm_persona_id', 'crm_organizzazione_id', 'nome'];

    /** Chi si può nominare in una funzione, dove non vanno bene tutti e quattro. */
    private const NOMINATI_AMMESSI = [
        'sponsor_responsabile' => ['utente_id', 'crm_persona_id', 'nome'],
        'pm_responsabile' => ['utente_id'],
        'altro_pm' => ['utente_id'],
    ];

    private const NOMINE_PER_PROGETTO = 100;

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
                if ($progetto['workspace'] !== $chi['workspace'] || (($f['miei'] ?? false) === true && ! self::eNelProgetto($progetto, $chi['persona']))) {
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
            $nomina = self::id();
            $this->progettiDiProject[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'],
                'nomine' => [$nomina => ['id' => $nomina, 'funzione' => 'pm_responsabile', 'campo' => 'utente_id', 'valore' => $chi['persona']]],
                'risorse' => [$chi['persona']],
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

    /** @return array{int, array<string, mixed>} */
    private function elencaNomine(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);

        if ($this->accessoAlProgetto($suo, $chi) === 'lettura') {
            throw new Problema('permesso_negato');
        }

        // L'ordine è quello di nascita, cioè degli id: il cursore vale anche se la sua nomina non c'è più.
        return $this->pagina($richiesta, 'project.progetti.nomine.elenca:'.$suo['id'], 'id',
            fn () => array_values(array_map(fn (array $nomina) => $this->voceNomina($nomina, $chi['workspace']), $suo['nomine'])),
            fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaNomina(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        return $this->conIdempotenza($richiesta, 'project.progetti.nomine.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'funzione' => ['bail', 'required', 'string', Rule::in(self::FUNZIONI_DI_PROJECT)],
                'utente_id' => ['bail', 'nullable', 'string', 'max:64'],
                'crm_persona_id' => ['bail', 'nullable', 'string', 'max:64'],
                'crm_organizzazione_id' => ['bail', 'nullable', 'string', 'max:64'],
                'nome' => ['bail', 'nullable', 'string', 'max:160', new NomeScritto],
                'sostituisci' => ['boolean:strict'],
            ]);
            $funzione = $campi['funzione'];
            [$campo, $valore] = $this->nominatoDiProject($suo, $campi);
            $dellaFunzione = array_filter($suo['nomine'], fn (array $nomina) => $nomina['funzione'] === $funzione);
            // Lo stesso nominato: lo stesso riferimento, o lo stesso nome scritto, senza distinguere le maiuscole.
            $doppia = array_key_first(array_filter($dellaFunzione, fn (array $nomina) => $nomina['campo'] === $campo && mb_strtolower($nomina['valore']) === mb_strtolower($valore)));
            $titolare = in_array($funzione, self::FUNZIONI_UNICHE, true) ? array_key_first($dellaFunzione) : null;
            $occupata = $doppia ?? (($campi['sostituisci'] ?? false) === true ? null : $titolare);

            if ($occupata !== null) {
                throw new Problema('nomina_esistente', estensioni: ['nomina_id' => $occupata]);
            }

            if ($titolare === null && count($suo['nomine']) >= self::NOMINE_PER_PROGETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::NOMINE_PER_PROGETTO], limite: 'nomine_per_progetto');
            }

            if ($titolare !== null) {
                unset($suo['nomine'][$titolare]);
            }

            $id = self::id();
            $suo['nomine'][$id] = ['id' => $id, 'funzione' => $funzione, 'campo' => $campo, 'valore' => $valore];

            if ($funzione === 'pm_responsabile' && ! in_array($valore, $suo['risorse'], true)) {
                $suo['risorse'][] = $valore;
            }

            $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
            $this->progettiDiProject[$suo['id']] = $suo;

            return [201, ['data' => $this->voceNomina($suo['nomine'][$id], $chi['workspace'])], ['Location' => "/v1/project/progetti/{$suo['id']}/nomine/{$id}"]];
        });
    }

    /** @return array{int, null} */
    private function eliminaNomina(Request $richiesta, string $progetto, string $nomina): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $sua = $suo['nomine'][strtolower($nomina)] ?? throw new Problema('non_trovato');

        if ($sua['funzione'] === 'pm_responsabile') {
            throw new Problema('responsabile_non_eliminabile');
        }

        unset($suo['nomine'][$sua['id']]);
        $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
        $this->progettiDiProject[$suo['id']] = $suo;

        return [204, null];
    }

    /**
     * Chi si nomina: il campo mandato e il suo valore, dopo i controlli che dipendono dal progetto e dal workspace.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $campi
     * @return array{string, string}
     */
    private function nominatoDiProject(array $progetto, array $campi): array
    {
        if ($campi['funzione'] === 'altro_sponsor' && $progetto['tipo'] === 'prince2') {
            throw $this->erroreCrm('funzione', 'regole.funzione_non_nel_tipo', 'valore_non_ammesso', ['attribute' => 'funzione']);
        }

        $mandati = array_values(array_filter(self::NOMINATI, fn (string $campo) => ($campi[$campo] ?? null) !== null && $campi[$campo] !== ''));

        if ($mandati === []) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.un_solo_nominato'), 'regola' => 'obbligatorio', 'pointer' => '#']]);
        }

        if (count($mandati) > 1) {
            throw $this->erroreCrm($mandati[1], 'regole.un_solo_nominato', 'campo_vietato');
        }

        $campo = $mandati[0];

        if (! in_array($campo, self::NOMINATI_AMMESSI[$campi['funzione']] ?? self::NOMINATI, true)) {
            throw $this->erroreCrm($campo, 'regole.nominato_non_ammesso', 'campo_vietato');
        }

        if ($campo === 'nome') {
            return [$campo, $campi[$campo]];
        }

        $id = strtolower($campi[$campo]);
        $workspace = $progetto['workspace'];
        [$c, $messaggio] = match ($campo) {
            'utente_id' => [($this->membri[$workspace][$id] ?? 'ospite') !== 'ospite', 'regole.nominato_utente'],
            'crm_persona_id' => [$this->contattoDiProject('persone', $workspace, $id, ['archiviata_il', 'anonimizzata_il']), 'regole.nominato_contatto'],
            default => [$this->contattoDiProject('organizzazioni', $workspace, $id, ['archiviata_il']), 'regole.nominato_azienda'],
        };

        return $c ? [$campo, $id] : throw $this->erroreCrm($campo, $messaggio, 'non_trovato');
    }

    /** @param list<string> $segni i campi che, valorizzati, dicono che la riga del CRM non è più disponibile */
    private function contattoDiProject(string $tipo, string $workspace, string $id, array $segni): bool
    {
        $riga = $this->crm[$tipo][$id] ?? null;

        return $riga !== null && $riga['workspace'] === $workspace && ! ($riga['eliminata'] ?? false)
            && array_filter($segni, fn (string $segno) => $riga[$segno] !== null) === [];
    }

    /**
     * Lo schema `Nomina`: il nome si risolve alla lettura, anche col CRM spento.
     *
     * @param  array{id: string, funzione: string, campo: string, valore: string}  $nomina
     * @return array<string, mixed>
     */
    private function voceNomina(array $nomina, string $workspace): array
    {
        $valore = $nomina['valore'];
        $intero = fn (?array $di) => trim(($di['nome'] ?? '').' '.($di['cognome'] ?? '')) ?: null;
        $riga = fn (string $tipo) => ($this->crm[$tipo][$valore]['eliminata'] ?? false) ? null : ($this->crm[$tipo][$valore] ?? null);

        [$nome, $attiva] = match ($nomina['campo']) {
            'utente_id' => [$intero($this->persone[$valore] ?? null), isset($this->membri[$workspace][$valore])],
            'crm_persona_id' => [$intero($riga('persone')), $this->contattoDiProject('persone', $workspace, $valore, ['archiviata_il', 'anonimizzata_il'])],
            'crm_organizzazione_id' => [$riga('organizzazioni')['nome'] ?? null, $this->contattoDiProject('organizzazioni', $workspace, $valore, ['archiviata_il'])],
            default => [$valore, true],
        };
        $riferimento = fn (string $campo) => $nomina['campo'] === $campo ? $valore : null;

        return [
            'id' => $nomina['id'], 'funzione' => $nomina['funzione'], 'utente_id' => $riferimento('utente_id'),
            'crm_persona_id' => $riferimento('crm_persona_id'), 'crm_organizzazione_id' => $riferimento('crm_organizzazione_id'),
            'nome_visualizzato' => $nome, 'attiva' => $attiva,
        ];
    }

    /** @param array<string, mixed> $progetto se la persona ha una nomina o è fra le risorse */
    private static function eNelProgetto(array $progetto, string $persona): bool
    {
        return self::funzioniNelProgetto($progetto, $persona) !== [] || in_array($persona, $progetto['risorse'], true);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return list<string>
     */
    private static function funzioniNelProgetto(array $progetto, string $persona): array
    {
        return array_values(array_column(array_filter($progetto['nomine'], fn (array $n) => $n['campo'] === 'utente_id' && $n['valore'] === $persona), 'funzione'));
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
        $sue = self::funzioniNelProgetto($progetto, $chi['persona']);

        if (in_array($this->membri[$chi['workspace']][$chi['persona']], ['proprietario', 'amministratore'], true) || array_intersect($sue, ['pm_responsabile', 'altro_pm']) !== []) {
            return 'gestisce';
        }

        if (in_array('sponsor_responsabile', $sue, true) || ($progetto['decide'] === 'comitato' && in_array('comitato', $sue, true))) {
            return 'sponsor';
        }

        return in_array($chi['persona'], $progetto['risorse'], true) ? 'membro' : 'lettura';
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
        $responsabile = array_column(array_filter($progetto['nomine'], fn (array $n) => $n['funzione'] === 'pm_responsabile'), 'valore')[0];
        $persona = $this->persone[$responsabile] ?? null;
        $voce = [
            'id' => $progetto['id'], 'nome' => $progetto['nome'], 'tipo' => $progetto['tipo'], 'area_id' => $progetto['area_id'],
            'descrizione' => $progetto['descrizione'], 'obiettivo' => $progetto['obiettivo'], 'perche' => $progetto['perche'],
            'inizio' => $progetto['inizio'], 'fine_desiderata' => $progetto['fine_desiderata'],
            'budget_massimo' => $progetto['budget_massimo'] === null ? null : ['importo' => $progetto['budget_massimo'], 'valuta' => $progetto['valuta']],
            'valuta' => $progetto['valuta'], 'decide' => $progetto['decide'],
            'avvio_chiuso_il' => $progetto['avvio_chiuso_il'] === null ? null : self::iso($progetto['avvio_chiuso_il']),
            'stato' => $progetto['stato'], 'accesso' => $accesso,
            'referente' => [
                'utente_id' => $responsabile,
                'nome' => trim(($persona['nome'] ?? '').' '.($persona['cognome'] ?? '')) ?: null,
                'attiva' => isset($this->membri[$progetto['workspace']][$responsabile]),
            ],
            'attivita_totali' => 0, 'versione_piano' => $progetto['versione_piano'], 'fine_prevista' => null, 'avanzamento' => null,
            'fase_corrente' => $progetto['fase_corrente'], 'chiusure' => $progetto['chiusure'],
            'creato_il' => self::iso($progetto['creato_il']), 'aggiornato_il' => self::iso($progetto['aggiornato_il']),
        ];

        return array_merge($voce, array_fill_keys(match ($accesso) {
            'membro' => ['budget_massimo'],
            'lettura' => ['descrizione', 'obiettivo', 'perche', 'budget_massimo'],
            default => [],
        }, null));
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
