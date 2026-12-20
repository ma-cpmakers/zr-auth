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
 * Il referente di un progetto (#4548) viene dalle sue nomine (#4549); `accesso` e `miei` dalle nomine e dalle risorse (#4551), fra
 * cui nascono chi crea il progetto e ogni nuovo project manager responsabile. Le righe del piano (ProjectRighe) danno
 * `fine_prevista`, `avanzamento`, `attivita_totali`, la fase corrente e `usata` di una risorsa.
 */
trait Project
{
    use ProjectAttivita;
    use ProjectCarico;
    use ProjectConsuntivi;
    use ProjectCosti;
    use ProjectCronologia;
    use ProjectMonitoraggio;
    use ProjectPassaggi;
    use ProjectRaci;
    use ProjectRiepilogo;
    use ProjectRegistrazioni;
    use ProjectScrum;
    use ProjectDomini;
    use ProjectTolleranze;
    use ProjectRilasci;
    use ProjectSprint;
    use ProjectRetrospettiva;
    use ProjectRevisione;
    use ProjectSprintLetture;
    use ProjectStime;
    use ProjectVoci;

    /** Le scelte di un workspace che non ne ha mai fatte (App\Models\Project\Impostazioni::PARTENZA). */
    private const IMPOSTAZIONI_DI_PROJECT = [
        'primo_giorno' => 'lunedi',
        'tipo_di_partenza' => 'piano',
        'proponi_modelli' => true,
        'paese' => 'IT',
        'promemoria_di_partenza' => 1440,
        'giorni_attivita_ferma' => 5,
        'link_chi_crea' => 'gestisce',
        'link_apertura' => 'membri',
        'link_scadenza_giorni' => 30,
        'link_codice' => true,
        'link_importi' => false,
    ];

    private const TIPI_DI_PROGETTO = ['piano', 'uni11648', 'pmp', 'prince2', 'scrum'];

    private const STATI_DI_PROGETTO = ['bozza', 'in_pianificazione', 'in_corso', 'in_chiusura', 'chiuso', 'nessuno_sprint', 'sprint_in_preparazione', 'sprint_in_corso'];

    /** I numeri del Riepilogo che `con_attivita` apre in `project.progetti.elenca` (#4807). */
    private const CON_ATTIVITA_DI_PROJECT = ['mie', 'scadono_oggi', 'in_ritardo'];

    private const PROGETTI_PER_WORKSPACE = 500;

    private const RUOLI_DI_PROJECT = ['proprietario', 'amministratore', 'membro'];

    private const FUNZIONI_DI_PROJECT = ['sponsor_responsabile', 'altro_sponsor', 'comitato', 'pm_responsabile', 'altro_pm', 'utente_senior', 'fornitore_senior', 'organizzazione_sponsor', 'assicurazione', 'project_office', 'garanzia', 'supporto', 'product_owner', 'scrum_master', 'developer'];

    /** Le funzioni che ha una persona sola. */
    private const FUNZIONI_UNICHE = ['sponsor_responsabile', 'pm_responsabile', 'utente_senior', 'fornitore_senior', 'organizzazione_sponsor', 'assicurazione', 'product_owner', 'scrum_master'];

    /** Le funzioni dei ruoli del metodo (#4603): ognuna c'è in un tipo solo. */
    private const FUNZIONI_DEL_SOLO_TIPO = [
        'organizzazione_sponsor' => 'uni11648', 'assicurazione' => 'uni11648', 'project_office' => 'uni11648',
        'garanzia' => 'prince2', 'supporto' => 'prince2',
    ];

    /** I campi che dicono chi si nomina: se ne manda uno solo. */
    private const NOMINATI = ['utente_id', 'crm_persona_id', 'crm_organizzazione_id', 'nome'];

    /** Chi si può nominare in una funzione, dove non vanno bene tutti e quattro. */
    private const NOMINATI_AMMESSI = [
        'sponsor_responsabile' => ['utente_id', 'crm_persona_id', 'nome'],
        'pm_responsabile' => ['utente_id'],
        'altro_pm' => ['utente_id'],
        'product_owner' => ['utente_id'],
        'scrum_master' => ['utente_id'],
        'developer' => ['utente_id'],
        'project_office' => ['utente_id', 'crm_persona_id', 'nome'],
        'garanzia' => ['utente_id', 'crm_persona_id', 'nome'],
        'supporto' => ['utente_id', 'crm_persona_id', 'nome'],
    ];

    private const NOMINE_PER_PROGETTO = 100;

    private const RISORSE_PER_PROGETTO = 200;

    private const TIPI_DI_RISORSA = ['membro', 'esterno', 'attrezzatura', 'materiale', 'costo'];

    private const RUOLI_DELLA_RISORSA = ['pm', 'responsabile_pacchetto', 'membro_gruppo', 'sponsor'];

    /** Le risorse che sono persone. */
    private const RISORSE_PERSONE = ['membro', 'esterno'];

    /** I campi che dicono chi o che cosa è una risorsa, e quelli che ogni tipo può avere. */
    private const NOMINATO_DELLA_RISORSA = ['utente_id', 'crm_persona_id', 'nome'];

    private const NOMINATO_DEL_TIPO = [
        'membro' => ['utente_id'], 'esterno' => ['crm_persona_id', 'nome'],
        'attrezzatura' => ['nome'], 'materiale' => ['nome'], 'costo' => ['nome'],
    ];

    /** @var array<string, array<string, mixed>> le scelte di Project cambiate, per workspace */
    private array $impostazioniDiProject = [];

    /** @var array<string, array<string, mixed>> i progetti non eliminati, per id */
    private array $progettiDiProject = [];

    /** @var array<string, string> il nome di ogni progetto nato, anche eliminato: è la posizione del suo cursore */
    private array $nomiDeiProgetti = [];

    /** Ciò che resta al posto di un nome anonimizzato: con un NUL, che un nome scritto non ha. */
    private const NOME_TOLTO = "\0tolto:";

    /** @var array<string, string> il gruppo ricordato da un nominativo anonimizzato (#4584) */
    private array $gruppiDegliStakeholder = [];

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
            'link_chi_crea' => ['bail', 'filled', 'string', Rule::in(['gestisce', 'membri'])],
            'link_apertura' => ['bail', 'filled', 'string', Rule::in(['membri', 'chiunque'])],
            'link_scadenza_giorni' => ['bail', 'nullable', 'integer:strict', Rule::in([7, 30, 90])],
            'link_codice' => ['filled', 'boolean:strict'],
            'link_importi' => ['filled', 'boolean:strict'],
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
        $lista = 'project.progetti.elenca:'.json_encode([($query['miei'] ?? null) === 'true', $query['tipo'] ?? null, $query['area_id'] ?? null, $query['stato'] ?? null, $query['con_attivita'] ?? null]);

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
            'stato' => ['sometimes', 'string', Rule::in([...self::STATI_DI_PROGETTO, 'attivi'])],
            'con_attivita' => ['sometimes', 'string', Rule::in(self::CON_ATTIVITA_DI_PROJECT)],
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
            'stato' => ['bail', 'nullable', 'string', Rule::in([...self::STATI_DI_PROGETTO, 'attivi'])],
        ]), []);
    }

    /**
     * project.nominativi.ricerca.crea (#4570).
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function cercaNominativiDiProject(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAppProject($richiesta, ['proprietario', 'amministratore']);

        return $this->pagina($richiesta, 'project.nominativi.ricerca.crea:'.json_encode([$corpo['q'] ?? null]), 'nominativo_id', $this->nominativiScritti($chi['workspace'], $corpo),
            fn (array $voce) => [$voce['nominativo_id']], fn (string $id) => [$id], regole: []);
    }

    /**
     * staff.workspace.project.nominativi.ricerca.crea (#4570): in assistenza, anche a Project spento. Il finto non conta il tetto
     * delle letture dello staff.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function cercaNominativiDiProjectDelloStaff(Request $richiesta, array $corpo, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $risposta = $this->pagina($richiesta, 'staff.workspace.project.nominativi.ricerca.crea:'.json_encode([$id, $corpo['q'] ?? null]), 'nominativo_id',
            $this->nominativiScritti($id, $corpo), fn (array $voce) => [$voce['nominativo_id']], fn (string $voce) => [$voce], regole: []);

        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.project.nominativi.ricerca.crea', 'workspace', $id);

        return $risposta;
    }

    /**
     * I nomi scritti a mano di tutti i progetti del workspace, anche eliminati, in ordine di id. Il corpo si valida quando la pagina
     * li chiede, dopo i parametri della query.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return Closure(): list<array<string, mixed>>
     */
    private function nominativiScritti(string $suo, array $corpo): Closure
    {
        return function () use ($suo, $corpo) {
            $q = $this->testi->validaCorpo($corpo, ['q' => ['bail', 'required', 'string', 'min:2', 'max:160']])['q'];
            $parole = array_values(array_filter(array_map(self::nomePiegato(...), preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: []), fn (string $parola) => $parola !== ''));
            $trovati = [];

            foreach ($this->nominativiDiProject as $id => [$campo, $nome, $progetto, $workspace, $tipo, $oggetto]) {
                if ($parole === [] || $campo !== 'nome' || str_starts_with($nome, self::NOME_TOLTO) || $workspace !== $suo
                    || array_filter($parole, fn (string $parola) => ! str_contains(self::nomePiegato($nome), $parola)) !== []) {
                    continue;
                }

                $vivo = $this->progettiDiProject[$progetto] ?? null;

                // Un nome scritto in un registro (#4584) dice per quale riga è nato.
                if (in_array($tipo, ['stakeholder', 'decisione'], true)) {
                    $voce = $this->vociDiRegistro[$oggetto];
                    $trovati[$id] = [
                        'nominativo_id' => $id, 'nome' => $nome, 'progetto' => ['id' => $progetto, 'nome' => $vivo['nome'] ?? null, 'eliminato' => $vivo === null],
                        'uso' => [
                            'tipo' => $tipo, 'funzione' => null, 'risorsa_tipo' => null, 'ruolo' => null,
                            'attuale' => $vivo !== null && ! $voce['archiviata'] && $voce['nominato_id'] === $id, 'eliminata' => $vivo === null || $voce['archiviata'],
                        ],
                    ];

                    continue;
                }

                // Il nome di una risorsa chiesta in una richiesta di modifica (#4583) sta in un nominativo suo.
                if ($tipo === 'richiesta') {
                    $trovati[$id] = [
                        'nominativo_id' => $id, 'nome' => $nome, 'progetto' => ['id' => $progetto, 'nome' => $vivo['nome'] ?? null, 'eliminato' => $vivo === null],
                        'uso' => ['tipo' => $tipo, 'funzione' => null, 'risorsa_tipo' => null, 'ruolo' => null, 'attuale' => $vivo !== null, 'eliminata' => $vivo === null],
                    ];

                    continue;
                }

                // Un nome scritto fra i partecipanti di una Sprint Review (#4616): `$oggetto` è lo Sprint.
                if ($tipo === 'partecipante') {
                    $trovati[$id] = [
                        'nominativo_id' => $id, 'nome' => $nome, 'progetto' => ['id' => $progetto, 'nome' => $vivo['nome'] ?? null, 'eliminato' => $vivo === null],
                        'uso' => [
                            'tipo' => $tipo, 'funzione' => null, 'risorsa_tipo' => null, 'ruolo' => null,
                            'attuale' => in_array($id, array_column($vivo['revisioni'][$oggetto]['partecipanti'] ?? [], 'nominativo_id'), true),
                            'eliminata' => $vivo === null,
                        ],
                    ];

                    continue;
                }

                $riga = $vivo[$tipo === 'nomina' ? 'nomine' : 'risorse'][$oggetto] ?? null;
                $trovati[$id] = [
                    'nominativo_id' => $id, 'nome' => $nome, 'progetto' => ['id' => $progetto, 'nome' => $vivo['nome'] ?? null, 'eliminato' => $vivo === null],
                    'uso' => [
                        'tipo' => $tipo, 'funzione' => $tipo === 'nomina' ? $riga['funzione'] ?? null : null,
                        'risorsa_tipo' => $tipo === 'risorsa' ? $riga['tipo'] ?? null : null, 'ruolo' => $tipo === 'risorsa' ? $riga['ruolo'] ?? null : null,
                        'attuale' => ($riga['nominativo_id'] ?? null) === $id, 'eliminata' => $riga === null,
                    ],
                ];
            }

            ksort($trovati);

            return array_values($trovati);
        };
    }

    /** Un nome nella forma con cui si cerca: senza maiuscole né accenti, come nel backoffice. */
    private static function nomePiegato(string $nome): string
    {
        $scomposto = \Normalizer::normalize(trim($nome), \Normalizer::FORM_D);
        $senzaSegni = preg_replace('/\p{Mn}+/u', '', is_string($scomposto) ? $scomposto : $nome);

        return mb_convert_case($senzaSegni ?? $nome, MB_CASE_FOLD, 'UTF-8');
    }

    /**
     * project.nominativi.anonimizzazione.crea (#4570). Il finto non conta il freno.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function anonimizzaNominativiDiProject(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAppProject($richiesta, ['proprietario', 'amministratore']);
        $ids = $this->listaDiNominativi($corpo);

        return [200, ['data' => $this->anonimizzaNominativi($chi['workspace'], $ids)['data']]];
    }

    /**
     * staff.workspace.project.nominativi.anonimizzazione.crea (#4570): una riga di registro per la chiamata che toglie almeno un nome.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function anonimizzaNominativiDiProjectDelloStaff(Request $richiesta, array $corpo, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $ids = $this->listaDiNominativi($corpo);
        $this->contaUnaAzioneSensibile($chi);
        $esito = $this->anonimizzaNominativi($id, $ids);

        if ($esito['scritta']) {
            $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.project.nominativi.anonimizzazione.crea', 'workspace', $id, ['nome']);
        }

        return [200, ['data' => $esito['data']]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return list<string>
     */
    private function listaDiNominativi(array $corpo): array
    {
        $campi = $this->testi->validaCorpo($corpo, [
            'nominativi_ids' => ['bail', 'required', 'array', 'list', 'min:1', 'max:1000'],
            'nominativi_ids.*' => ['bail', 'required', 'string', 'max:64'],
        ]);

        return array_values(array_map(strtolower(...), $campi['nominativi_ids']));
    }

    /**
     * Tutti o nessuno. Il nome diventa un segnaposto dove stava, così gli id restano.
     *
     * @param  list<string>  $ids
     * @return array{data: list<array{nominativo_id: string, nome: null, rimosso: true}>, scritta: bool}
     */
    private function anonimizzaNominativi(string $workspace, array $ids): array
    {
        $errori = [];
        $visti = [];

        foreach ($ids as $posto => $id) {
            [$campo, , , $suo] = $this->nominativiDiProject[$id] ?? ['', '', '', ''];
            $rifiuto = match (true) {
                isset($visti[$id]) => ['validation.distinct', 'duplicato'],
                $campo !== 'nome' || $suo !== $workspace => ['validation.exists', 'non_trovato'],
                default => null,
            };

            if ($rifiuto !== null) {
                $errori[] = ['detail' => $this->testi->testo($rifiuto[0], ['attribute' => 'nominativi_ids']), 'regola' => $rifiuto[1], 'pointer' => "#/nominativi_ids/{$posto}"];
            }

            $visti[$id] = true;
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        $scritta = false;

        // Prima di togliere i nomi: il gruppo lo ricorda chi se ne va insieme a tutti gli omonimi.
        foreach ($ids as $id) {
            [, $nome, $progetto, , $tipo] = $this->nominativiDiProject[$id];

            if (! str_starts_with($nome, self::NOME_TOLTO) && ! in_array($tipo, ['stakeholder', 'decisione', 'partecipante'], true)) {
                $omonimi = $this->omonimiDi($progetto, $nome);

                if (array_diff($omonimi, $ids) === []) {
                    $daRicordare[$id] = $omonimi[0];
                }
            }
        }

        $this->gruppiDegliStakeholder += $daRicordare ?? [];

        foreach ($ids as $id) {
            [, $nome, $progetto] = $this->nominativiDiProject[$id];

            if (str_starts_with($nome, self::NOME_TOLTO)) {
                continue;
            }

            $scritta = true;
            $segnaposto = self::NOME_TOLTO.$id;

            foreach ($this->progettiDiProject[$progetto]['risorse'] ?? [] as $r => $risorsa) {
                if ($risorsa['nominativo_id'] === $id) {
                    $this->progettiDiProject[$progetto]['risorse'][$r]['nominato']['nome'] = $segnaposto;
                }
            }

            foreach (['nomine', 'nomine_tolte'] as $elenco) {
                foreach ($this->progettiDiProject[$progetto][$elenco] ?? [] as $n => $nomina) {
                    if ($nomina['nominativo_id'] === $id) {
                        $this->progettiDiProject[$progetto][$elenco][$n]['valore'] = $segnaposto;
                    }
                }
            }

            $this->nominativiDiProject[$id][1] = $segnaposto;
        }

        return ['data' => array_map(fn (string $id) => ['nominativo_id' => $id, 'nome' => null, 'rimosso' => true], $ids), 'scritta' => $scritta];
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
            // I progetti attivi con un'attività di chi chiama che conta per quel numero del Riepilogo (#4807).
            // `attivita_nel_filtro` (#5222): quante sono, per progetto; senza `con_attivita` il campo c'è e vale null.
            $conti = isset($f['con_attivita'])
                ? array_count_values(array_map(fn (array $voce) => $voce['progetto']['id'], $this->attivitaDelNumero($chi, $f['con_attivita'])))
                : null;
            $conAttivita = $conti === null ? null : array_map('strval', array_keys($conti));
            $trovati = array_filter($this->progettiDiProject, function (array $progetto) use ($chi, $f, $parole, $conAttivita) {
                if ($progetto['workspace'] !== $chi['workspace'] || (($f['miei'] ?? false) === true && ! self::eNelProgetto($progetto, $chi['persona']))) {
                    return false;
                }

                // Lo stato di un progetto col piano lo dicono i gate.
                $progetto['stato'] = $this->statoDiProject($progetto);

                if (($f['stato'] ?? null) === 'attivi' && ! $this->eAttivoDiProject($progetto)) {
                    return false;
                }

                if ($conAttivita !== null && ! in_array($progetto['id'], $conAttivita, true)) {
                    return false;
                }

                foreach (['tipo', 'area_id', 'stato'] as $campo) {
                    if (($campo !== 'stato' || ($f['stato'] ?? null) !== 'attivi') && isset($f[$campo]) && $progetto[$campo] !== ($campo === 'area_id' ? strtolower($f[$campo]) : $f[$campo])) {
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

            return array_values(array_map(fn (array $progetto) => [...$this->voceProgetto($progetto, $chi), 'attivita_nel_filtro' => $conti === null ? null : ($conti[$progetto['id']] ?? null)], $trovati));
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
                'tipo' => ['bail', 'required', 'string', Rule::in(self::TIPI_DI_PROGETTO)],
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
            $delResponsabile = self::id();
            // Un progetto Scrum (#4580) nasce col solo Product Owner: non ha risorse né piano.
            $scrum = $campi['tipo'] === 'scrum';
            $nuovo = [
                'id' => $id, 'workspace' => $chi['workspace'],
                'nomine' => [$nomina => ['id' => $nomina, 'funzione' => $scrum ? 'product_owner' : 'pm_responsabile', 'campo' => 'utente_id', 'valore' => $chi['persona'], 'nominativo_id' => $delResponsabile]],
                'risorse' => $scrum ? [] : self::risorsaDelResponsabile($chi['persona'], $delResponsabile),
                'scrum' => null, 'goal_precedenti' => [], 'dod' => [], 'voci' => [], 'sprint' => [], 'raci' => [], 'nomine_tolte' => [],
                'nome' => $campi['nome'], 'tipo' => $campi['tipo'], 'area_id' => strtolower($campi['area_id']), 'descrizione' => $campi['descrizione'] ?? null,
                'obiettivo' => null, 'perche' => null, 'inizio' => null, 'fine_desiderata' => null, 'budget_massimo' => null, 'riserva' => null, 'valuta' => 'EUR',
                'decide' => 'sponsor', 'avvio_chiuso_il' => null, 'stato' => $scrum ? 'nessuno_sprint' : 'bozza', 'chiusure' => [], 'versione_piano' => 1, 'indici_accesi' => false,
                'righe' => $scrum ? [] : self::pianoDiPartenzaDiProject($lingua),
                'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];
            $this->salvaProgetto($nuovo, $chi);
            $this->nomiDeiProgetti[$id] = $campi['nome'];

            return [201, ['data' => $this->voceProgetto($this->progettiDiProject[$id], $chi)], ['Location' => "/v1/project/progetti/{$id}"]];
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraProgetto(Request $richiesta, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);

        return [200, ['data' => $this->voceProgettoConCosti($this->progettoDelWorkspace($chi['workspace'], $id), $chi)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaProgetto(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $progetto = $this->progettoDelWorkspace($chi['workspace'], $id);
        $this->soloChiGestisceIlProgetto($progetto, $chi);

        // Importo e valuta del budget stanno insieme: obbligatori solo quando il budget c'è.
        $conBudget = is_array($corpo['budget_massimo'] ?? null) ? 'required' : 'sometimes';
        $giorno = ['bail', 'string', 'date_format:Y-m-d', $this->giornoDiProject()];
        $versione = $this->ifMatchDelPiano($richiesta);
        $regole = [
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
            ...self::regoleDegliImporti($corpo, ['riserva']),
            'valuta' => ['bail', 'filled', 'string', Rule::in(self::CRM_VALUTE)],
            'decide' => ['bail', 'filled', 'string', Rule::in(['sponsor', 'comitato'])],
            'avvio_chiuso_il' => ['bail', 'nullable', 'string', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z'],
            'chiusure' => ['bail', 'array', 'list', 'max:100'],
            'chiusure.*' => ['bail', 'array'],
            'chiusure.*.da' => ['required', ...$giorno],
            'chiusure.*.a' => ['required', ...$giorno, 'after_or_equal:chiusure.*.da'],
            'chiusure.*.nome' => ['bail', 'required', 'string', 'max:100', new NomeScritto],
        ];
        // Di un progetto Scrum si scrivono i soli campi che non sono del piano.
        $campi = $this->modificaCrm($corpo, $progetto['tipo'] === 'scrum' ? array_intersect_key($regole, array_flip(['nome', 'area_id', 'descrizione', 'avvio_chiuso_il'])) : $regole);
        self::pretendiIlPiano($versione, $progetto);

        $valuta = $campi['valuta'] ?? $progetto['valuta'];

        if ($valuta !== $progetto['valuta'] && $this->haImportiDiProject($progetto)) {
            throw $this->erroreCrm('valuta', 'regole.valuta_con_importi', 'valore_non_ammesso');
        }

        if (isset($campi['budget_massimo']) && $campi['budget_massimo']['valuta'] !== $valuta) {
            throw $this->erroreCrm('budget_massimo.valuta', 'regole.valuta_del_progetto', 'valore_non_ammesso');
        }

        if (isset($campi['riserva']) && $campi['riserva']['valuta'] !== $valuta) {
            throw $this->erroreCrm('riserva.valuta', 'regole.valuta_del_progetto', 'valore_non_ammesso');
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

        if (array_key_exists('riserva', $campi)) {
            $dopo['riserva'] = $campi['riserva']['importo'] ?? null;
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
            $this->salvaProgetto($dopo, $chi);
            $this->nomiDeiProgetti[$dopo['id']] = $dopo['nome'];
        }

        return [200, ['data' => $this->voceProgettoConCosti($dopo, $chi)], ['ETag' => self::etagDelPiano($dopo)]];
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

        // In Scrum le nomine le legge ogni accesso.
        if ($suo['tipo'] !== 'scrum' && $this->accessoAlProgetto($suo, $chi) === 'lettura') {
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
                $suo['nomine_tolte'][$titolare] = $suo['nomine'][$titolare];
                unset($suo['nomine'][$titolare]);
            }

            $id = self::id();
            $nominativo = self::id();
            $suo['nomine'][$id] = ['id' => $id, 'funzione' => $funzione, 'campo' => $campo, 'valore' => $valore, 'nominativo_id' => $nominativo];

            if ($funzione === 'pm_responsabile' && ! self::eFraLeRisorse($suo, $valore)) {
                $suo['risorse'] += self::risorsaDelResponsabile($valore, $nominativo);
            }

            $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
            $this->salvaProgetto($suo, $chi);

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

        if (in_array($sua['funzione'], ['pm_responsabile', 'product_owner'], true)) {
            throw new Problema('responsabile_non_eliminabile');
        }

        $suo['nomine_tolte'][$sua['id']] = $sua;
        unset($suo['nomine'][$sua['id']]);

        if ($sua['funzione'] === 'developer') {
            $suo = self::senzaLeCarteDiChiNonEPiuDeveloper($suo, $sua['valore']);
        }
        $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
        $this->salvaProgetto($suo, $chi);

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
        $suoTipo = self::FUNZIONI_DEL_SOLO_TIPO[$campi['funzione']] ?? $progetto['tipo'];

        if ($suoTipo !== $progetto['tipo'] || ($campi['funzione'] === 'altro_sponsor' && $progetto['tipo'] === 'prince2')
            || ($progetto['tipo'] === 'scrum') !== in_array($campi['funzione'], self::RESPONSABILITA_DI_SCRUM, true)) {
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
            default => str_starts_with($valore, self::NOME_TOLTO) ? [null, false] : [$valore, true],
        };
        $riferimento = fn (string $campo) => $nomina['campo'] === $campo ? $valore : null;

        return [
            'id' => $nomina['id'], 'funzione' => $nomina['funzione'], 'utente_id' => $riferimento('utente_id'),
            'crm_persona_id' => $riferimento('crm_persona_id'), 'crm_organizzazione_id' => $riferimento('crm_organizzazione_id'),
            'nome_visualizzato' => $nome, 'attiva' => $attiva,
        ];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaRisorse(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);

        // L'ordine è quello di nascita, cioè degli id: il cursore vale anche se la sua risorsa non c'è più.
        return $this->pagina($richiesta, 'project.progetti.risorse.elenca:'.$suo['id'], 'id', function () use ($suo, $chi) {
            $risorse = $suo['risorse'];
            ksort($risorse);

            return array_values(array_map(fn (array $risorsa) => $this->voceRisorsa($risorsa, $suo, $chi), $risorse));
        }, fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRisorsa(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoColPiano($chi['workspace'], $progetto);

        return $this->conIdempotenza($richiesta, 'project.progetti.risorse.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'tipo' => ['bail', 'required', 'string', Rule::in(self::TIPI_DI_RISORSA)],
                'utente_id' => ['bail', 'nullable', 'string', 'max:64'],
                ...$this->regoleDellaRisorsa($corpo),
            ]);
            $tipo = $campi['tipo'];
            // In una creazione `null` vale come un campo che non c'è: il valore di partenza.
            $mandati = array_filter(array_diff_key($campi, ['tipo' => true]), fn (mixed $valore) => $valore !== null);
            $this->soloCampiDelTipo($suo, $tipo, $mandati);
            $nominato = $this->nominatoDellaRisorsa($tipo, array_intersect_key($mandati, array_flip(self::NOMINATO_DELLA_RISORSA)), $mandati);
            $this->nominatoDelWorkspace($chi['workspace'], $nominato);
            self::risorsaNonDoppia($suo, $tipo, $nominato, null);

            if (count($suo['risorse']) >= self::RISORSE_PER_PROGETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RISORSE_PER_PROGETTO], limite: 'risorse_per_progetto');
            }

            $id = self::id();
            $risorsa = [
                'id' => $id, 'tipo' => $tipo, 'nominato' => $nominato, 'nominativo_id' => self::id(), ...self::risorsaDiPartenza($suo, $tipo),
                'competenze' => null, 'note' => null,
                ...array_diff_key($mandati, array_flip([...self::NOMINATO_DELLA_RISORSA, 'prezzo'])),
                'prezzo' => $mandati['prezzo']['importo'] ?? null,
            ];
            $suo['risorse'][$id] = $risorsa;
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => $this->voceRisorsa($risorsa, $suo, $chi)], ['Location' => "/v1/project/progetti/{$suo['id']}/risorse/{$id}"]];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaRisorsa(Request $richiesta, array $corpo, string $progetto, string $risorsa): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'tipo' => ['bail', 'filled', 'string', Rule::in(self::TIPI_DI_RISORSA)],
            ...$this->regoleDellaRisorsa($corpo),
        ]);
        $versione = $this->ifMatchDelPiano($richiesta);
        $sua = $suo['risorse'][strtolower($risorsa)] ?? throw new Problema('non_trovato');
        $tipo = $campi['tipo'] ?? $sua['tipo'];
        $cambiaTipo = $tipo !== $sua['tipo'];

        if ($cambiaTipo && ($tipo === 'membro' || $sua['tipo'] === 'membro')) {
            throw $this->erroreCrm('tipo', 'regole.tipo_membro_fisso', 'valore_non_ammesso');
        }

        $mandati = array_diff_key($campi, ['tipo' => true]);
        $this->soloCampiDelTipo($suo, $tipo, array_filter($mandati, fn (mixed $valore) => $valore !== null));
        // Del tipo di adesso restano i soli campi del nominato che anche il tipo nuovo ha.
        $diAdesso = array_intersect_key($sua['nominato'], array_flip(self::NOMINATO_DEL_TIPO[$tipo]));

        // Un nome anonimizzato non c'è più: resta il suo segnaposto finché la richiesta non manda un nominato.
        $resta = str_starts_with($diAdesso['nome'] ?? '', self::NOME_TOLTO)
            && array_filter(array_intersect_key($mandati, array_flip(self::NOMINATO_DELLA_RISORSA)), fn (mixed $valore) => $valore !== null) === [];
        $nominato = $resta ? $sua['nominato']
            : $this->nominatoDellaRisorsa($tipo, [...$diAdesso, ...array_intersect_key($mandati, array_flip(self::NOMINATO_DELLA_RISORSA))], $mandati);

        foreach (['ruolo', 'unita', 'disponibilita'] as $campo) {
            if (array_key_exists($campo, $mandati) && $mandati[$campo] === null && self::risorsaHaIlCampo($suo, $tipo, $campo)) {
                throw $this->erroreCrm($campo, 'validation.required', 'obbligatorio', ['attribute' => $campo]);
            }
        }

        if ($cambiaTipo && self::risorsaUsata($suo, $sua['id'])) {
            throw new Problema('risorsa_usata');
        }

        $dopo = $sua;

        if ($cambiaTipo) {
            // L'unità riparte (cambia significato), il ruolo e la disponibilità restano se c'erano, il prezzo si toglie.
            $partenza = self::risorsaDiPartenza($suo, $tipo);
            $dopo = [...$dopo, 'tipo' => $tipo, 'prezzo' => null, 'unita' => $partenza['unita'],
                'ruolo' => $sua['ruolo'] ?? $partenza['ruolo'], 'disponibilita' => $sua['disponibilita'] ?? $partenza['disponibilita']];
        }

        $dopo = [...$dopo, ...array_intersect_key($mandati, array_flip(['ruolo', 'unita', 'disponibilita', 'competenze', 'note']))];

        if ($cambiaTipo) {
            foreach (['ruolo', 'unita', 'disponibilita', 'competenze'] as $campo) {
                if (! self::risorsaHaIlCampo($suo, $tipo, $campo)) {
                    $dopo[$campo] = null;
                }
            }
        }

        if (array_key_exists('prezzo', $mandati)) {
            $dopo['prezzo'] = $mandati['prezzo']['importo'] ?? null;
        }

        if ($nominato !== $sua['nominato']) {
            // Si controlla solo ciò che cambia: un contatto già scritto resta anche se nel frattempo è archiviato.
            if (($nominato['crm_persona_id'] ?? null) !== ($sua['nominato']['crm_persona_id'] ?? null)) {
                $this->nominatoDelWorkspace($chi['workspace'], $nominato);
            }

            self::risorsaNonDoppia($suo, $tipo, $nominato, $sua['id']);
            $dopo['nominato'] = $nominato;
            $dopo['nominativo_id'] = self::id();
        }

        $cambiaPrezzo = $dopo['prezzo'] !== $sua['prezzo'];

        // Il prezzo cambia il budget, e anche passare a «giorno» o toglierlo su un'attrezzatura assegnata: la condizione si guarda
        // qui, e la versione del piano cresce.
        $cambiaIlBudget = $cambiaPrezzo || (! $cambiaTipo && $tipo === 'attrezzatura' && ($sua['unita'] === 'giorno') !== ($dopo['unita'] === 'giorno')
            && self::risorsaAssegnata($suo, $sua['id']));

        if ($cambiaIlBudget) {
            self::pretendiIlPiano($versione, $suo);
        }

        $suo['risorse'][$sua['id']] = $dopo;
        $suo = $cambiaIlBudget ? $this->pianoScritto($suo, $chi) : $this->salvaProgetto($suo, $chi);

        return [200, ['data' => $this->voceRisorsa($dopo, $suo, $chi), 'versione_piano' => $suo['versione_piano']], ['ETag' => self::etagDelPiano($suo)]];
    }

    /** @return array{int, null} */
    private function eliminaRisorsa(Request $richiesta, string $progetto, string $risorsa): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $versione = $this->ifMatchDelPiano($richiesta);
        $sua = $suo['risorse'][strtolower($risorsa)] ?? throw new Problema('non_trovato');
        self::pretendiIlPiano($versione, $suo);
        $responsabile = array_filter($suo['nomine'], fn (array $n) => $n['funzione'] === 'pm_responsabile' && $n['valore'] === ($sua['nominato']['utente_id'] ?? null));

        if ($responsabile !== []) {
            throw new Problema('responsabile_non_eliminabile');
        }

        // Chi era responsabile di una riga non lo è più: il piano cambia.
        if (self::risorsaUsata($suo, $sua['id'])) {
            $suo['righe'] = array_map(fn (array $riga) => $riga['responsabile_risorsa_id'] === $sua['id'] ? [...$riga, 'responsabile_risorsa_id' => null] : $riga, $suo['righe']);
            $suo['versione_piano']++;
        }

        // Con lei se ne vanno le sue assegnazioni, anche su righe eliminate.
        $suo['assegnazioni'] = array_filter($suo['assegnazioni'] ?? [], fn (array $a) => $a['risorsa_id'] !== $sua['id']);
        // E i sovraccarichi accettati per lei.
        $suo['accettazioni'] = array_filter($suo['accettazioni'] ?? [], fn (array $a) => $a['risorsa_id'] !== $sua['id']);
        unset($suo['risorse'][$sua['id']]);
        $suo = $this->salvaProgetto($suo, $chi);

        return [204, null, ['ETag' => self::etagDelPiano($suo)]];
    }

    /**
     * Le regole dei campi comuni a `crea` e `modifica`. Importo e valuta del prezzo sono obbligatori solo quando il prezzo c'è.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array<string, mixed>
     */
    private function regoleDellaRisorsa(array $corpo): array
    {
        $conPrezzo = is_array($corpo['prezzo'] ?? null) ? 'required' : 'sometimes';

        return [
            'crm_persona_id' => ['bail', 'nullable', 'string', 'max:64'],
            'nome' => ['bail', 'nullable', 'string', 'max:160', new NomeScritto],
            'ruolo' => ['bail', 'nullable', 'string', Rule::in(self::RUOLI_DELLA_RISORSA)],
            'unita' => ['bail', 'nullable', 'string', 'max:20', new NomeScritto],
            'disponibilita' => ['bail', 'nullable', 'integer:strict', 'between:0,100'],
            'competenze' => ['bail', 'nullable', 'string', 'max:2000'],
            'note' => ['bail', 'nullable', 'string', 'max:2000'],
            'prezzo' => ['bail', 'nullable', 'array'],
            'prezzo.importo' => ['bail', $conPrezzo, 'integer:strict', 'between:0,1000000000000'],
            'prezzo.valuta' => ['bail', $conPrezzo, 'string', 'max:3'],
        ];
    }

    /** @param array<string, mixed> $progetto se una risorsa di quel tipo, in quel progetto, ha il campo */
    private static function risorsaHaIlCampo(array $progetto, string $tipo, string $campo): bool
    {
        return match ($campo) {
            'ruolo' => in_array($tipo, self::RISORSE_PERSONE, true),
            'disponibilita' => in_array($tipo, [...self::RISORSE_PERSONE, 'attrezzatura'], true),
            'unita' => in_array($tipo, ['attrezzatura', 'materiale'], true),
            'competenze' => in_array($tipo, self::RISORSE_PERSONE, true) && $progetto['tipo'] === 'uni11648',
            'utente_id', 'crm_persona_id', 'nome' => in_array($campo, self::NOMINATO_DEL_TIPO[$tipo], true),
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array{ruolo: string|null, unita: string|null, disponibilita: int|null}
     */
    private static function risorsaDiPartenza(array $progetto, string $tipo): array
    {
        return [
            'ruolo' => self::risorsaHaIlCampo($progetto, $tipo, 'ruolo') ? 'membro_gruppo' : null,
            'unita' => match ($tipo) {
                'attrezzatura' => 'ora', 'materiale' => 'pz', default => null,
            },
            'disponibilita' => self::risorsaHaIlCampo($progetto, $tipo, 'disponibilita') ? 100 : null,
        ];
    }

    /** @return array<string, array<string, mixed>> la risorsa che nasce col project manager responsabile, per id */
    private static function risorsaDelResponsabile(string $utente, string $nominativo): array
    {
        $id = self::id();

        return [$id => [
            'id' => $id, 'tipo' => 'membro', 'nominato' => ['utente_id' => $utente], 'nominativo_id' => $nominativo, 'ruolo' => 'pm', 'unita' => null,
            'disponibilita' => 100, 'competenze' => null, 'note' => null, 'prezzo' => null,
        ]];
    }

    /** @param array<string, mixed> $progetto */
    private static function eFraLeRisorse(array $progetto, string $persona): bool
    {
        return array_filter($progetto['risorse'], fn (array $risorsa) => ($risorsa['nominato']['utente_id'] ?? null) === $persona) !== [];
    }

    /**
     * I campi che il tipo non ha, l'unità di un'attrezzatura e la valuta del prezzo.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $campi  i soli campi con un valore
     */
    private function soloCampiDelTipo(array $progetto, string $tipo, array $campi): void
    {
        foreach (array_keys($campi) as $campo) {
            if (! self::risorsaHaIlCampo($progetto, $tipo, $campo)) {
                throw $this->erroreCrm($campo, 'regole.campo_non_del_tipo', 'campo_vietato');
            }
        }

        if ($tipo === 'attrezzatura' && isset($campi['unita']) && ! in_array($campi['unita'], ['ora', 'giorno'], true)) {
            throw $this->erroreCrm('unita', 'regole.unita_attrezzatura', 'valore_non_ammesso');
        }

        if (isset($campi['prezzo']) && $campi['prezzo']['valuta'] !== $progetto['valuta']) {
            throw $this->erroreCrm('prezzo.valuta', 'regole.valuta_del_progetto', 'valore_non_ammesso');
        }
    }

    /**
     * `utente_id` per un membro, uno solo fra contatto e nome per un esterno, il nome per il resto.
     *
     * @param  array<string, mixed>  $risultato  il nominato com'è dopo la scrittura
     * @param  array<string, mixed>  $mandati
     * @return array<string, string>
     */
    private function nominatoDellaRisorsa(string $tipo, array $risultato, array $mandati): array
    {
        $nominato = [];

        foreach (self::NOMINATO_DELLA_RISORSA as $campo) {
            if (($risultato[$campo] ?? null) !== null && $risultato[$campo] !== '') {
                $nominato[$campo] = $campo === 'nome' ? (string) $risultato[$campo] : strtolower((string) $risultato[$campo]);
            }
        }

        if (count($nominato) > 1) {
            throw $this->erroreCrm(($mandati['nome'] ?? null) !== null ? 'nome' : 'crm_persona_id', 'regole.un_nominato_per_esterno', 'campo_vietato');
        }

        if ($nominato === []) {
            if ($tipo === 'esterno') {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.un_nominato_per_esterno'), 'regola' => 'obbligatorio', 'pointer' => '#']]);
            }

            $campo = self::NOMINATO_DEL_TIPO[$tipo][0];

            throw $this->erroreCrm($campo, 'validation.required', 'obbligatorio', ['attribute' => $campo]);
        }

        return $nominato;
    }

    /** @param array<string, string> $nominato la persona o il contatto devono essere del workspace e disponibili */
    private function nominatoDelWorkspace(string $workspace, array $nominato): void
    {
        if (isset($nominato['utente_id']) && ($this->membri[$workspace][$nominato['utente_id']] ?? 'ospite') === 'ospite') {
            throw $this->erroreCrm('utente_id', 'regole.risorsa_utente', 'non_trovato');
        }

        if (isset($nominato['crm_persona_id']) && ! $this->contattoDiProject('persone', $workspace, $nominato['crm_persona_id'], ['archiviata_il', 'anonimizzata_il'])) {
            throw $this->erroreCrm('crm_persona_id', 'regole.nominato_contatto', 'non_trovato');
        }
    }

    /**
     * Una persona sta una volta sola: lo stesso membro, lo stesso contatto o lo stesso nome fra gli esterni. Due cose sì.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, string>  $nominato
     */
    private static function risorsaNonDoppia(array $progetto, string $tipo, array $nominato, ?string $tranne): void
    {
        if (! in_array($tipo, self::RISORSE_PERSONE, true)) {
            return;
        }

        $campo = (string) array_key_first($nominato);

        foreach ($progetto['risorse'] as $id => $altra) {
            $suo = $altra['nominato'][$campo] ?? null;

            if ($id !== $tranne && in_array($altra['tipo'], self::RISORSE_PERSONE, true) && $suo !== null && mb_strtolower($suo) === mb_strtolower($nominato[$campo])) {
                throw new Problema('risorsa_esistente', estensioni: ['risorsa_id' => $id]);
            }
        }
    }

    /**
     * Lo schema `Risorsa`: i campi che l'accesso non vede ci sono sempre e valgono `null`.
     *
     * @param  array<string, mixed>  $risorsa
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function voceRisorsa(array $risorsa, array $progetto, array $chi, bool $perChiLegge = true): array
    {
        $campo = (string) array_key_first($risorsa['nominato']);
        $nome = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => $campo, 'valore' => $risorsa['nominato'][$campo]], $progetto['workspace']);
        $voce = [
            'id' => $risorsa['id'], 'tipo' => $risorsa['tipo'], 'utente_id' => $nome['utente_id'], 'crm_persona_id' => $nome['crm_persona_id'],
            'nome_visualizzato' => $nome['nome_visualizzato'], 'ruolo' => $risorsa['ruolo'], 'unita' => $risorsa['unita'],
            'disponibilita' => $risorsa['disponibilita'], 'competenze' => $risorsa['competenze'], 'note' => $risorsa['note'],
            'prezzo' => $risorsa['prezzo'] === null ? null : ['importo' => $risorsa['prezzo'], 'valuta' => $progetto['valuta']],
            'attiva' => $nome['attiva'], 'usata' => self::risorsaUsata($progetto, $risorsa['id']),
        ];

        return ! $perChiLegge || $this->accessoAlProgetto($progetto, $chi) === 'gestisce' ? $voce : array_merge($voce, ['prezzo' => null, 'competenze' => null, 'note' => null]);
    }

    /** @param array<string, mixed> $progetto se la risorsa è responsabile di una riga del piano */
    private static function risorsaUsata(array $progetto, string $risorsa): bool
    {
        return in_array($risorsa, array_column($progetto['righe'], 'responsabile_risorsa_id'), true) || self::risorsaAssegnata($progetto, $risorsa);
    }

    /** @param array<string, mixed> $progetto se la persona ha una nomina o è fra le risorse */
    private static function eNelProgetto(array $progetto, string $persona): bool
    {
        return self::funzioniNelProgetto($progetto, $persona) !== [] || self::eFraLeRisorse($progetto, $persona);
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

        if ($progetto === null || $progetto['workspace'] !== $workspace) {
            throw new Problema('non_trovato');
        }

        $this->pretendiProgettoAperto($progetto);

        return $progetto;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function accessoAlProgetto(array $progetto, array $chi): string
    {
        // I cambi di una richiesta li esegue chi la può chiedere o decidere, anche se non scrive il piano (#4583).
        if ($this->perContoDiUnaRichiesta === $progetto['id']) {
            return 'gestisce';
        }

        $sue = self::funzioniNelProgetto($progetto, $chi['persona']);

        if (in_array($this->membri[$chi['workspace']][$chi['persona']], ['proprietario', 'amministratore'], true)
            || array_intersect($sue, ['pm_responsabile', 'altro_pm', ...self::RESPONSABILITA_DI_SCRUM]) !== []) {
            return 'gestisce';
        }

        if (in_array('sponsor_responsabile', $sue, true) || ($progetto['decide'] === 'comitato' && in_array('comitato', $sue, true))) {
            return 'sponsor';
        }

        return self::eFraLeRisorse($progetto, $chi['persona']) ? 'membro' : 'lettura';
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
        // In Scrum il referente è il Product Owner, che si può togliere: allora è null.
        $responsabile = array_column(array_filter($progetto['nomine'], fn (array $n) => in_array($n['funzione'], ['pm_responsabile', 'product_owner'], true)), 'valore')[0] ?? null;
        $persona = $this->persone[$responsabile] ?? null;
        $scrum = $progetto['tipo'] === 'scrum';
        $riassunti = self::riassuntiDelPiano($progetto);
        $stato = $this->statoDiProject($progetto);
        $iniziale = $this->pianoInizialeInVigore($progetto['id']);
        $paese = $this->paeseDiProject($progetto);
        $prevista = $riassunti['fine_prevista'];
        $voce = [
            'id' => $progetto['id'], 'nome' => $progetto['nome'], 'tipo' => $progetto['tipo'], 'area_id' => $progetto['area_id'],
            'descrizione' => $progetto['descrizione'], 'obiettivo' => $progetto['obiettivo'], 'perche' => $progetto['perche'],
            'inizio' => $progetto['inizio'], 'fine_desiderata' => $progetto['fine_desiderata'],
            'budget_massimo' => $progetto['budget_massimo'] === null ? null : ['importo' => $progetto['budget_massimo'], 'valuta' => $progetto['valuta']],
            'valuta' => $progetto['valuta'], 'decide' => $progetto['decide'],
            'avvio_chiuso_il' => $progetto['avvio_chiuso_il'] === null ? null : self::iso($progetto['avvio_chiuso_il']),
            'stato' => $stato,
            'chiuso_il' => ($progetto['chiuso_il'] ?? null) === null ? null : self::iso($progetto['chiuso_il']),
            'chiuso_da' => $this->chiHaChiuso($progetto['chiuso_da'] ?? null),
            'riaperto_il' => ($progetto['riaperto_il'] ?? null) === null ? null : self::iso($progetto['riaperto_il']),
            'accesso' => $accesso,
            'responsabilita' => array_values(array_intersect(self::RESPONSABILITA_DI_SCRUM, self::funzioniNelProgetto($progetto, $chi['persona']))),
            'referente' => $responsabile === null ? null : [
                'utente_id' => $responsabile,
                'nome' => trim(($persona['nome'] ?? '').' '.($persona['cognome'] ?? '')) ?: null,
                'attiva' => isset($this->membri[$progetto['workspace']][$responsabile]),
            ],
            'attivita_totali' => $riassunti['attivita_totali'], 'versione_piano' => $progetto['versione_piano'],
            'fine_prevista' => $riassunti['fine_prevista'], 'avanzamento' => $riassunti['avanzamento'],
            'indici_accesi' => self::indiciAccesi($progetto), ...$this->spiECpi($progetto, $accesso),
            'fase_corrente' => $riassunti['fase_corrente'], 'chiusure' => $progetto['chiusure'],
            'stato_piano' => $stato === 'chiuso' ? 'chiuso' : ($iniziale === null ? 'in_costruzione' : 'approvato'),
            'piano_iniziale_in_vigore' => $iniziale['versione'] ?? null,
            'slittamento' => $iniziale === null || $iniziale['fine'] === null || $prevista === null ? null : (new CalendarioDiProject($paese, $progetto['chiusure']))->distanza($iniziale['fine'], $prevista),
            // Decidere non dipende dall'accesso: è di chi la Governance indica.
            'posso_decidere' => self::puoDecidereAiGate($progetto, $chi['persona']),
            'richieste_da_decidere' => $this->richiesteDaDecidere($progetto, $chi['persona']),
            'delega' => $this->voceDelega($progetto, $accesso),
            'paese' => $paese,
            // Solo per chi nasce da un passaggio non annullato (R-40): assente per gli altri.
            ...(($passaggio = $this->passaggioDelProgetto($progetto)) === null ? [] : ['passaggio' => $passaggio]),
            'creato_il' => self::iso($progetto['creato_il']), 'aggiornato_il' => self::iso($progetto['aggiornato_il']),
            ...self::sprintSulProgettoDiScrum($progetto),
        ];

        $nascosti = match ($accesso) {
            'membro' => ['budget_massimo', 'spi', 'cpi'],
            'lettura' => ['descrizione', 'obiettivo', 'perche', 'budget_massimo', 'spi', 'cpi'],
            default => [],
        };

        // La descrizione di un progetto Scrum la legge ogni accesso, e così `attivita_totali`: le voci di primo livello non epiche.
        if ($scrum) {
            $nascosti = array_diff([...$nascosti, ...self::CAMPI_DEL_PIANO], ['descrizione', 'attivita_totali']);
            $voce['attivita_totali'] = count(array_filter($progetto['voci'] ?? [], fn (array $v) => ! $v['eliminata'] && $v['padre_id'] === null && $v['tipo'] !== 'epica'));
        }

        return array_merge($voce, array_fill_keys($nascosti, null));
    }

    /** @return array{nome: string|null, rimosso: bool}|null chi l'ha chiuso, col nome di adesso */
    private function chiHaChiuso(?string $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $persona = $this->persone[$id] ?? null;
        $nome = trim(($persona['nome'] ?? '').' '.($persona['cognome'] ?? '')) ?: null;

        return ['nome' => $nome, 'rimosso' => $nome === null];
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
