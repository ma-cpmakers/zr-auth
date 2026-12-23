<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use InvalidArgumentException;

/**
 * I progetti di AI Board nel backoffice finto (#5550, F1a-0): `aiboard.projects.elenca`, `.crea` e `.mostra`, con le regole, la forma e l'ordine dei
 * `ProgettiController` e di `CreaProgetto` del backoffice. L'app `aiboard` si apre con conAiBoard(): il catalogo del finto non la nomina (app.elenca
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
     * aiboard.projects.elenca (ProgettiController::elenca): i progetti del workspace, per id crescente, a cursore, senza il team.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaProgettiAiBoard(Request $richiesta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $voci = array_values(array_filter($this->aiboardProgetti, fn (array $progetto) => $progetto['workspace'] === $chi['workspace']));

        return $this->pagina(
            $richiesta,
            'aiboard.projects.elenca',
            'id',
            array_map(fn (array $progetto) => $this->voceProgettoAiBoard($progetto, false), $voci),
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->aiboardProgetti[$id]) ? [$id] : null,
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
            ]);

            $id = strtolower(self::id());
            $ora = now()->toImmutable()->startOfMillisecond();
            $team = null;

            if (isset($campi['team'])) {
                $team = [
                    'id' => strtolower(self::id()),
                    'nome' => $campi['team']['nome'],
                    'fasi' => array_map(fn (array $fase) => ['id' => strtolower(self::id()), 'nome' => $fase['nome']], array_values($campi['team']['fasi'] ?? [])),
                ];
            }

            $this->aiboardProgetti[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'nome' => $campi['nome'], 'obiettivo' => $campi['obiettivo'], 'finito' => $campi['finito'],
                'scadenza' => $campi['scadenza'] ?? null, 'stato' => 'bozza', 'team' => $team, 'creato_il' => $ora, 'aggiornato_il' => $ora,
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
        ];

        if ($intero) {
            $voce['team'] = $progetto['team'];
        }

        return $voce;
    }
}
