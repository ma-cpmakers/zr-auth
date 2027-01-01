<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * I progetti di AI Board nel backoffice finto (#5550, F1a-0 e F1b): `aiboard.projects.elenca`, `.crea`, `.mostra`, `.modifica`, `.archive.crea` e
 * `.archive.elimina`, `aiboard.teams.modifica`, `.archive.crea` e `.archive.elimina`, `aiboard.teams.phases.crea`, `.modifica` e `.archive.crea`, con le
 * regole, la forma e l'ordine di `ProgettiController`, `TeamController`, `FasiController` e di `CreaProgetto` del backoffice. L'app `aiboard` si apre con conAiBoard(): il catalogo del finto non la nomina (app.elenca
 * non cambia), come il backoffice dietro la sua anteprima. Nell'ordine del backoffice: il ruolo (403), l'app (403 `app_non_attiva`), la
 * Idempotency-Key e il corpo (422). Ogni membro legge tutti i progetti; crea solo il proprietario o l'amministratore; l'id di un altro workspace, o
 * che non c'è, è 404. Il progetto nasce `bozza` col suo team e le sue fasi in una scrittura sola, e il finto non emette gli eventi.
 */
trait AiBoard
{
    /** Il nome di un progetto, di un team o di una fase, in caratteri (CreaProgetto::NOME). */
    private const AIBOARD_NOME = 60;

    private const AIBOARD_OBIETTIVO = 4000;

    private const AIBOARD_FINITO = 2000;

    /** Le fasi del team che si mandano alla creazione, al più (CreaProgetto::FASI). */
    private const AIBOARD_FASI = 20;

    /** Le fasi attive di un team, al più (FasiController::MASSIME). */
    private const AIBOARD_FASI_ATTIVE = 20;

    /** @var array<string, array<string, mixed>> id => progetto */
    private array $aiboardProgetti = [];

    /**
     * Apre l'app AI Board nel workspace, come il backoffice con l'app disponibile in anteprima e attivata dal workspace: i metodi `aiboard.*`
     * rispondono invece di 403 `app_non_attiva`. Il catalogo del finto non cambia.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     */
    public function conAiBoard(array $workspace): self
    {
        $id = $workspace['id'] ?? null;

        if (! is_string($id) || ! isset($this->workspace[$id])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        $this->attive[$id]['aiboard'] = true;
        $this->anteprime[$id]['aiboard'] = true;

        return $this;
    }

    /**
     * Il workspace del gettone con l'app AI Board attiva: prima il ruolo (`workspace:<ruoli>`), poi l'app (`app:aiboard`).
     *
     * @param  list<string>  $ruoli  vuoto: tutti
     * @return array{persona: string, accesso: string, workspace: string}
     */
    private function conAiBoardAttiva(Request $richiesta, array $ruoli = []): array
    {
        $chi = $this->conWorkspace($richiesta, $ruoli);

        if (! $this->appAttiva($chi['workspace'], 'aiboard')) {
            throw new Problema('app_non_attiva');
        }

        return $chi;
    }

    /**
     * aiboard.projects.elenca (ProgettiController::elenca): i progetti del workspace, dal più recente al più vecchio (id decrescente), a cursore, con `team` ridotto a {id, nome} o null (#5769). Di partenza solo i non
     * archiviati; `archiviati=true` dà solo quelli archiviati.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaProgettiAiBoard(Request $richiesta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $archiviati = (self::query($richiesta)['archiviati'] ?? null) === 'true';
        $voci = array_values(array_filter($this->aiboardProgetti, fn (array $progetto) => $progetto['workspace'] === $chi['workspace'] && ($progetto['archiviazione'] !== null) === $archiviati));

        return $this->pagina(
            $richiesta,
            'aiboard.projects.elenca',
            'id',
            array_map(fn (array $progetto) => $this->voceProgettoAiBoard($progetto, false) + ['team' => $this->teamInElencoAiBoard($progetto)], $voci),
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->aiboardProgetti[$id]) ? [$id] : null,
            dalPiuRecente: true,
            regole: ['archiviati' => ['sometimes', 'string', Rule::in(['true', 'false'])]],
        );
    }

    /**
     * aiboard.projects.crea (ProgettiController::crea): il progetto `bozza` col team e le fasi, 201 con `Location`. Crea il proprietario o l'amministratore.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaProgettoAiBoard(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.projects.crea', $chi, ['corpo' => $corpo], function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['bail', 'required', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto],
                'obiettivo' => ['bail', 'required', 'string', 'max:'.self::AIBOARD_OBIETTIVO],
                'finito' => ['bail', 'required', 'string', 'max:'.self::AIBOARD_FINITO],
                'scadenza' => ['bail', 'nullable', 'date_format:Y-m-d'],
                'team' => ['bail', 'sometimes', 'array', 'required_array_keys:nome'],
                'team.nome' => ['bail', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto],
                'team.fasi' => ['bail', 'sometimes', 'array', 'max:'.self::AIBOARD_FASI],
                'team.fasi.*.nome' => ['bail', 'required', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto],
                'team.fasi.*.richiede_si' => ['bail', 'boolean:strict'],
            ]);

            $id = strtolower(self::id());
            $ora = now()->toImmutable()->startOfMillisecond();
            $team = null;

            if (isset($campi['team'])) {
                $team = [
                    'id' => strtolower(self::id()),
                    'nome' => $campi['team']['nome'],
                    'board_id' => strtolower(self::id()),
                    'creato_il' => $ora,
                    'archiviazione' => null,
                    'fasi' => array_map(
                        fn (array $fase, int $i) => ['id' => strtolower(self::id()), 'nome' => $fase['nome'], 'posizione' => $i + 1, 'archiviazione' => null, 'agente_id' => null, 'richiede_si' => $fase['richiede_si'] ?? false, 'persona_del_si' => null],
                        array_values($campi['team']['fasi'] ?? []),
                        array_keys(array_values($campi['team']['fasi'] ?? [])),
                    ),
                ];
            }

            $this->aiboardProgetti[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'nome' => $campi['nome'], 'obiettivo' => $campi['obiettivo'], 'finito' => $campi['finito'],
                'scadenza' => $campi['scadenza'] ?? null, 'stato' => 'bozza', 'team' => $team, 'creato_il' => $ora, 'aggiornato_il' => $ora, 'archiviazione' => null,
            ];

            return [201, ['data' => $this->voceProgettoAiBoard($this->aiboardProgetti[$id], true)], ['Location' => "/v1/aiboard/projects/{$id}"]];
        });
    }

    /**
     * aiboard.projects.mostra (ProgettiController::mostra): il progetto col team e le sue fasi. Uno di un altro workspace, o che non c'è, è 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraProgettoAiBoard(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $trovato = $this->aiboardProgetti[strtolower($progetto)] ?? null;

        if ($trovato === null || $trovato['workspace'] !== $chi['workspace']) {
            throw new Problema('non_trovato');
        }

        return [200, ['data' => $this->voceProgettoAiBoard($trovato, true)]];
    }

    /**
     * Il team di una riga d'elenco: solo `id` e `nome`, `null` se non c'è o è archiviato.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{id: string, nome: string}|null
     */
    private function teamInElencoAiBoard(array $progetto): ?array
    {
        $team = $progetto['team'];

        return $team === null || $team['archiviazione'] !== null ? null : ['id' => $team['id'], 'nome' => $team['nome']];
    }

    /**
     * Il progetto come lo dà l'API (ProgettiController::forma): con `$intero` anche il team (`null` se non c'è) con le fasi in ordine.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function voceProgettoAiBoard(array $progetto, bool $intero): array
    {
        $voce = [
            'id' => $progetto['id'],
            'nome' => $progetto['nome'],
            'obiettivo' => $progetto['obiettivo'],
            'finito' => $progetto['finito'],
            'scadenza' => $progetto['scadenza'],
            'stato' => $progetto['stato'],
            'creato_il' => self::iso($progetto['creato_il']),
            'aggiornato_il' => self::iso($progetto['aggiornato_il']),
            'archiviato_il' => $progetto['archiviazione'] === null ? null : self::iso($progetto['archiviazione']),
        ];

        if ($intero) {
            $voce['team'] = $progetto['team'] === null || $progetto['team']['archiviazione'] !== null ? null : $this->voceTeamAiBoard($progetto['team']);
        }

        return $voce;
    }

    /**
     * Il team come lo dà l'API (Forme::team): le sole fasi non archiviate, per posizione.
     *
     * @param  array<string, mixed>  $team
     * @return array<string, mixed>
     */
    private function voceTeamAiBoard(array $team): array
    {
        return ['id' => $team['id'], 'nome' => $team['nome'], 'board_id' => $team['board_id'] ?? null, 'fasi' => array_map(fn (array $fase) => $this->voceFaseAiBoard($fase), $this->fasiAttiveAiBoard($team))];
    }

    /**
     * @param  array<string, mixed>  $fase
     * @return array{id: string, nome: string, posizione: int, agente: array{id: string, nome: string}|null, richiede_si: bool, persona_del_si: string|null}
     */
    private function voceFaseAiBoard(array $fase): array
    {
        $agente = isset($fase['agente_id']) ? ($this->aiboardAgenti[$fase['agente_id']] ?? null) : null;

        return [
            'id' => $fase['id'], 'nome' => $fase['nome'], 'posizione' => $fase['posizione'],
            'agente' => $agente === null ? null : ['id' => $agente['id'], 'nome' => $agente['nome']],
            'richiede_si' => $fase['richiede_si'] ?? false, 'persona_del_si' => $fase['persona_del_si'] ?? null,
        ];
    }

    /** L'id di un agente del team (#5772): chi non c'è, è di un altro team o di un altro workspace è 422 `#/agente_id`, lo stesso per tutti. */
    private function agenteDelTeamAiBoard(string $workspace, string $team, ?string $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $agente = $this->aiboardAgenti[strtolower($id)] ?? null;

        if ($agente === null || $agente['workspace'] !== $workspace || $agente['team_id'] !== $team) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.exists', ['attribute' => 'agente_id']), 'regola' => 'non_trovato', 'pointer' => '#/agente_id']]);
        }

        return $agente['id'];
    }

    /** L'id utente di un membro del workspace (#5772): un altro è 422 `#/persona_del_si`, lo stesso per chi non c'è. */
    private function personaDelSiAiBoard(string $workspace, ?string $id): ?string
    {
        if ($id === null) {
            return null;
        }

        if (! isset($this->membri[$workspace][strtolower($id)])) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.exists', ['attribute' => 'persona_del_si']), 'regola' => 'non_trovato', 'pointer' => '#/persona_del_si']]);
        }

        return strtolower($id);
    }

    /**
     * Le fasi non archiviate del team, per posizione.
     *
     * @param  array<string, mixed>  $team
     * @return list<array<string, mixed>>
     */
    private function fasiAttiveAiBoard(array $team): array
    {
        $attive = array_values(array_filter($team['fasi'], fn (array $fase) => $fase['archiviazione'] === null));
        usort($attive, fn (array $una, array $altra) => [$una['posizione'], $una['id']] <=> [$altra['posizione'], $altra['id']]);

        return $attive;
    }

    /**
     * Il corpo di un PATCH (Corpo::modifica): i campi validati; nessuno è 422 `almeno_un_campo`, uno estraneo è 422 sul suo pointer.
     *
     * @param  array<mixed>  $corpo
     * @param  array<string, mixed>  $regole
     * @return array<string, mixed>
     */
    private function modificaAiBoard(array $corpo, array $regole): array
    {
        $campi = $this->testi->validaCorpo($corpo, $regole);

        if ($campi === []) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', array_keys($regole))]), 'regola' => 'obbligatorio', 'pointer' => '#']]);
        }

        return $campi;
    }

    /**
     * L'id del progetto del workspace (Gestione::progettoBloccato): uno di un altro workspace, o che non c'è, è 404.
     */
    private function progettoDelWorkspaceAiBoard(string $workspace, string $progetto): string
    {
        $trovato = $this->aiboardProgetti[strtolower($progetto)] ?? null;

        return $trovato !== null && $trovato['workspace'] === $workspace ? $trovato['id'] : throw new Problema('non_trovato');
    }

    /**
     * Il progetto non archiviato (Gestione::nonArchiviato): archiviato è 409 `progetto_archiviato`.
     */
    private function nonArchiviatoAiBoard(string $progetto): void
    {
        if ($this->aiboardProgetti[$progetto]['archiviazione'] !== null) {
            throw new Problema('progetto_archiviato');
        }
    }

    /**
     * Il progetto di un team del workspace (Gestione::teamBloccato): con `$attivo` un team archiviato è 404.
     */
    private function progettoDelTeamAiBoard(string $workspace, string $team, bool $attivo = true): string
    {
        foreach ($this->aiboardProgetti as $id => $progetto) {
            if ($progetto['workspace'] === $workspace && ($progetto['team']['id'] ?? null) === strtolower($team)) {
                return $attivo && $progetto['team']['archiviazione'] !== null ? throw new Problema('non_trovato') : (string) $id;
            }
        }

        throw new Problema('non_trovato');
    }

    /**
     * Il progetto e l'indice della fase attiva del workspace (Gestione::faseBloccata): fase o team archiviati, di un altro workspace o che non c'è è 404.
     *
     * @return array{string, int}
     */
    private function progettoDellaFaseAiBoard(string $workspace, string $fase): array
    {
        foreach ($this->aiboardProgetti as $id => $progetto) {
            foreach ($progetto['team']['fasi'] ?? [] as $indice => $candidata) {
                if ($progetto['workspace'] === $workspace && $candidata['id'] === strtolower($fase)) {
                    return $progetto['team']['archiviazione'] === null && $candidata['archiviazione'] === null ? [(string) $id, $indice] : throw new Problema('non_trovato');
                }
            }
        }

        throw new Problema('non_trovato');
    }

    /**
     * aiboard.projects.modifica (ProgettiController::modifica): PATCH di nome, obiettivo, finito e scadenza (null la toglie); 200 col progetto intero.
     * Archiviato è 409 `progetto_archiviato`. Gli stessi valori non cambiano niente, nemmeno `aggiornato_il`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaProgettoAiBoard(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $campi = $this->modificaAiBoard($corpo, [
            'nome' => ['bail', 'filled', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto],
            'obiettivo' => ['bail', 'filled', 'string', 'max:'.self::AIBOARD_OBIETTIVO],
            'finito' => ['bail', 'filled', 'string', 'max:'.self::AIBOARD_FINITO],
            'scadenza' => ['bail', 'nullable', 'date_format:Y-m-d'],
        ]);
        $id = $this->progettoDelWorkspaceAiBoard($chi['workspace'], $progetto);
        $this->nonArchiviatoAiBoard($id);

        if (array_diff_assoc($campi, $this->aiboardProgetti[$id]) !== []) {
            $this->aiboardProgetti[$id] = $campi + $this->aiboardProgetti[$id];
            $this->aiboardProgetti[$id]['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
        }

        return [200, ['data' => $this->voceProgettoAiBoard($this->aiboardProgetti[$id], true)]];
    }

    /**
     * aiboard.projects.archive.crea e .elimina (ProgettiController::archiviazione): archivia o ripristina; idempotenti, ammessi anche su un progetto
     * archiviato; 200 col progetto intero.
     *
     * @return array{int, array<string, mixed>}
     */
    private function archiviaProgettoAiBoard(Request $richiesta, string $progetto, bool $archivia): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $id = $this->progettoDelWorkspaceAiBoard($chi['workspace'], $progetto);

        if (($this->aiboardProgetti[$id]['archiviazione'] !== null) !== $archivia) {
            $this->aiboardProgetti[$id]['archiviazione'] = $archivia ? now()->toImmutable()->startOfMillisecond() : null;
        }

        return [200, ['data' => $this->voceProgettoAiBoard($this->aiboardProgetti[$id], true)]];
    }

    /**
     * aiboard.teams.modifica (TeamController::modifica): PATCH del nome; 200 col team e le sue fasi. Un team archiviato è 404, un progetto archiviato 409.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaTeamAiBoard(Request $richiesta, array $corpo, string $team): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $campi = $this->modificaAiBoard($corpo, ['nome' => ['bail', 'filled', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto]]);
        $id = $this->progettoDelTeamAiBoard($chi['workspace'], $team);
        $this->nonArchiviatoAiBoard($id);
        $this->aiboardProgetti[$id]['team']['nome'] = $campi['nome'];

        return [200, ['data' => $this->voceTeamAiBoard($this->aiboardProgetti[$id]['team'])]];
    }

    /**
     * aiboard.teams.archive.crea (TeamController::archiviazioneCrea): 204; archivia anche le sue fasi attive allo stesso istante. Idempotente.
     *
     * @return array{int, null}
     */
    private function archiviaTeamAiBoard(Request $richiesta, string $team): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $id = $this->progettoDelTeamAiBoard($chi['workspace'], $team, false);
        $this->nonArchiviatoAiBoard($id);

        if ($this->aiboardProgetti[$id]['team']['archiviazione'] === null) {
            $adesso = now()->toImmutable()->startOfMillisecond();

            // Il team si archivia a un istante strettamente dopo ogni fase già archiviata da sola (come nel vero, dove fra le due chiamate passa
            // del tempo): nello stesso millisecondo il ripristino le riporterebbe su insieme.
            foreach ($this->aiboardProgetti[$id]['team']['fasi'] as $fase) {
                if ($fase['archiviazione'] !== null && $fase['archiviazione']->greaterThanOrEqualTo($adesso)) {
                    $adesso = $fase['archiviazione']->addMillisecond();
                }
            }

            $this->aiboardProgetti[$id]['team']['archiviazione'] = $adesso;

            foreach ($this->aiboardProgetti[$id]['team']['fasi'] as $indice => $fase) {
                if ($fase['archiviazione'] === null) {
                    $this->aiboardProgetti[$id]['team']['fasi'][$indice]['archiviazione'] = $adesso;
                }
            }
        }

        return [204, null];
    }

    /**
     * aiboard.teams.archive.elimina (TeamController::archiviazioneElimina): 200 col team; se è già attivo non fa niente. Ripristina solo le fasi archiviate
     * con lui, allo stesso istante. Il 409 `team_esistente` (un altro team attivo) non nasce nel finto: un progetto ha un team solo e nessun metodo ne aggiunge.
     *
     * @return array{int, array<string, mixed>}
     */
    private function ripristinaTeamAiBoard(Request $richiesta, string $team): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $id = $this->progettoDelTeamAiBoard($chi['workspace'], $team, false);
        $this->nonArchiviatoAiBoard($id);
        $istante = $this->aiboardProgetti[$id]['team']['archiviazione'];

        if ($istante !== null) {
            foreach ($this->aiboardProgetti[$id]['team']['fasi'] as $indice => $fase) {
                if ($fase['archiviazione'] !== null && $fase['archiviazione']->equalTo($istante)) {
                    $this->aiboardProgetti[$id]['team']['fasi'][$indice]['archiviazione'] = null;
                }
            }

            $this->aiboardProgetti[$id]['team']['archiviazione'] = null;
        }

        return [200, ['data' => $this->voceTeamAiBoard($this->aiboardProgetti[$id]['team'])]];
    }

    /**
     * Il 422 di una `posizione` oltre l'ultima (FasiController::dentroAlle), sul pointer `#/posizione`.
     */
    private function posizioneOltreAiBoard(int $posizione, int $massima): void
    {
        if ($posizione > $massima) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.max.numeric', ['attribute' => 'posizione', 'max' => $massima]), 'regola' => 'fuori_intervallo', 'pointer' => '#/posizione']]);
        }
    }

    /**
     * Le posizioni delle fasi attive di nuovo da 1, nell'ordine dato.
     *
     * @param  list<string>  $ordine  gli id delle fasi attive, nell'ordine nuovo
     */
    private function numeraFasiAiBoard(string $progetto, array $ordine): void
    {
        foreach ($this->aiboardProgetti[$progetto]['team']['fasi'] as $indice => $fase) {
            $posizione = array_search($fase['id'], $ordine, true);

            if ($posizione !== false) {
                $this->aiboardProgetti[$progetto]['team']['fasi'][$indice]['posizione'] = $posizione + 1;
            }
        }
    }

    /**
     * aiboard.teams.phases.crea (FasiController::crea): POST su `/teams/{team}/phases`, 201 `{id, nome, posizione}` con `Location`. In fondo, o alla `posizione`
     * data (da 1 a n+1: le altre scalano); venti fasi attive sono il tetto (409 `limite_raggiunto`, limite `fasi_per_team`).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaFaseAiBoard(Request $richiesta, array $corpo, string $team): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.teams.phases.crea', $chi, ['corpo' => $corpo, 'percorso' => ['team' => strtolower($team)]], function () use ($chi, $corpo, $team) {
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['bail', 'required', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto],
                'posizione' => ['bail', 'sometimes', 'integer:strict', 'min:1'],
                'agente_id' => ['bail', 'nullable', 'string', 'max:64'],
                'richiede_si' => ['bail', 'boolean:strict'],
                'persona_del_si' => ['bail', 'nullable', 'string', 'max:64'],
            ]);
            $id = $this->progettoDelTeamAiBoard($chi['workspace'], $team);
            $this->nonArchiviatoAiBoard($id);
            $agente = $this->agenteDelTeamAiBoard($chi['workspace'], $this->aiboardProgetti[$id]['team']['id'], $campi['agente_id'] ?? null);
            $persona = $this->personaDelSiAiBoard($chi['workspace'], $campi['persona_del_si'] ?? null);
            $attive = $this->fasiAttiveAiBoard($this->aiboardProgetti[$id]['team']);

            if (count($attive) >= self::AIBOARD_FASI_ATTIVE) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::AIBOARD_FASI_ATTIVE], limite: 'fasi_per_team');
            }

            $posizione = $campi['posizione'] ?? count($attive) + 1;
            $this->posizioneOltreAiBoard($posizione, count($attive) + 1);
            $fase = [
                'id' => strtolower(self::id()), 'nome' => $campi['nome'], 'posizione' => $posizione, 'archiviazione' => null,
                'agente_id' => $agente, 'richiede_si' => $campi['richiede_si'] ?? false, 'persona_del_si' => $persona,
            ];
            $ordine = array_column($attive, 'id');
            array_splice($ordine, $posizione - 1, 0, [$fase['id']]);
            $this->aiboardProgetti[$id]['team']['fasi'][] = $fase;
            $this->numeraFasiAiBoard($id, $ordine);
            $creata = end($this->aiboardProgetti[$id]['team']['fasi']);

            return [201, ['data' => $this->voceFaseAiBoard($creata)], ['Location' => "/v1/aiboard/phases/{$fase['id']}"]];
        });
    }

    /**
     * aiboard.phases.modifica (FasiController::modifica): PATCH di nome e posizione (da 1 a n: le altre scalano); 200 con la fase.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaFaseAiBoard(Request $richiesta, array $corpo, string $fase): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $campi = $this->modificaAiBoard($corpo, [
            'nome' => ['bail', 'filled', 'string', 'max:'.self::AIBOARD_NOME, new NomeScritto],
            'posizione' => ['bail', 'filled', 'integer:strict', 'min:1'],
            'agente_id' => ['bail', 'nullable', 'string', 'max:64'],
            'richiede_si' => ['bail', 'filled', 'boolean:strict'],
            'persona_del_si' => ['bail', 'nullable', 'string', 'max:64'],
        ]);
        [$id, $indice] = $this->progettoDellaFaseAiBoard($chi['workspace'], $fase);
        $this->nonArchiviatoAiBoard($id);
        $attive = $this->fasiAttiveAiBoard($this->aiboardProgetti[$id]['team']);
        $fasi = &$this->aiboardProgetti[$id]['team']['fasi'];
        $mia = $fasi[$indice]['id'];

        if (isset($campi['posizione'])) {
            $this->posizioneOltreAiBoard($campi['posizione'], count($attive));
            $ordine = array_values(array_filter(array_column($attive, 'id'), fn (string $altra) => $altra !== $mia));
            array_splice($ordine, $campi['posizione'] - 1, 0, [$mia]);
            $this->numeraFasiAiBoard($id, $ordine);
        }

        if (isset($campi['nome'])) {
            $fasi[$indice]['nome'] = $campi['nome'];
        }

        if (array_key_exists('agente_id', $campi)) {
            $fasi[$indice]['agente_id'] = $this->agenteDelTeamAiBoard($chi['workspace'], $this->aiboardProgetti[$id]['team']['id'], $campi['agente_id']);
        }

        if (array_key_exists('persona_del_si', $campi)) {
            $fasi[$indice]['persona_del_si'] = $this->personaDelSiAiBoard($chi['workspace'], $campi['persona_del_si']);
        }

        if (isset($campi['richiede_si'])) {
            $fasi[$indice]['richiede_si'] = $campi['richiede_si'];
        }

        return [200, ['data' => $this->voceFaseAiBoard($fasi[$indice])]];
    }

    /**
     * aiboard.phases.archive.crea (FasiController::archiviazioneCrea): 204; la fase sparisce e le altre si chiudono sul posto, da 1.
     * L'ultima fase attiva di un team non si archivia: 409 `ultima_fase` (#5552 T3.0), dopo `progetto_archiviato`.
     *
     * @return array{int, null}
     */
    private function archiviaFaseAiBoard(Request $richiesta, string $fase): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        [$id, $indice] = $this->progettoDellaFaseAiBoard($chi['workspace'], $fase);
        $this->nonArchiviatoAiBoard($id);

        if (count($this->fasiAttiveAiBoard($this->aiboardProgetti[$id]['team'])) <= 1) {
            throw new Problema('ultima_fase');
        }

        $this->aiboardProgetti[$id]['team']['fasi'][$indice]['archiviazione'] = now()->toImmutable()->startOfMillisecond();
        $this->numeraFasiAiBoard($id, array_column($this->fasiAttiveAiBoard($this->aiboardProgetti[$id]['team']), 'id'));

        return [204, null];
    }
}
