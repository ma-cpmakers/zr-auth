<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Gli agenti di AI Board nel backoffice finto (#5551, F2a): i 13 metodi `aiboard.agents.*` — agenti, chiavi `zg_…` e accessi — con le regole, la forma e l'ordine
 * di `AgentiController`, `ChiaviAgentiController` e `AccessiAgentiController` del backoffice. Come i progetti (AiBoard): il ruolo (403), l'app (403 `app_non_attiva`), poi
 * la Idempotency-Key e il corpo (422); tutti i metodi solo al proprietario e all'amministratore. L'agente, la chiave o l'accesso di un altro workspace, o che non
 * c'è, è 404. Eliminare è archiviare: l'agente se ne va con le sue chiavi e i suoi accessi, e poi è 404. La chiave in chiaro esce una volta sola, dalla 201 di
 * `keys.crea` e di `keys.rotation.crea`: la ripetizione con la stessa Idempotency-Key la rida' com'è adesso, senza il segreto, e 404 se nel frattempo è stata revocata.
 * Il team di un agente è quello di un progetto del workspace (`aiboardProgetti[*]['team']`), il progetto di un accesso uno del workspace e la board una non nel cestino.
 */
trait AiBoardAgenti
{
    private const AIBOARD_RUOLI_AGENTE = ['direttore', 'sottoagente'];

    /** Gli ambiti di un accesso, nell'ordine in cui si salvano (Accesso::AMBITI). */
    private const AIBOARD_AMBITI = [
        'lavori:leggere', 'lavori:scrivere', 'conversazioni:scrivere', 'domande:fare', 'materiali:leggere',
        'materiali:caricare', 'invii:fare', 'passaggi:proporre', 'salvataggi:scrivere', 'memoria:scrivere',
    ];

    /** Le ore in cui la chiave vecchia vale ancora dopo una rotazione (ChiaveAgente::SOVRAPPOSIZIONE_ORE). */
    private const AIBOARD_ORE_DI_ROTAZIONE = 24;

    /** @var array<string, array<string, mixed>> id => agente */
    private array $aiboardAgenti = [];

    /**
     * I team dell'agente (#6044): `agente|team` => appartenenza, in ordine di nascita (il principale per primo).
     *
     * @var array<string, array{agente: string, team_id: string, n: int, creato_il: \Carbon\CarbonImmutable}>
     */
    private array $aiboardAgentiTeam = [];

    private int $aiboardTeamN = 0;

    /** Il tetto dei team di un agente, il principale compreso (AgentiTeamController::MASSIMI_PER_AGENTE). */
    private const AIBOARD_TEAM_PER_AGENTE = 10;

    /** @var array<string, array<string, mixed>> id => chiave */
    private array $aiboardChiavi = [];

    /** @var array<string, array<string, mixed>> id => accesso */
    private array $aiboardAccessi = [];

    /**
     * aiboard.agents.elenca: gli agenti del workspace, per id crescente, a cursore.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaAgentiAiBoard(Request $richiesta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $voci = array_values(array_filter($this->aiboardAgenti, fn (array $agente) => $agente['workspace'] === $chi['workspace']));

        return $this->pagina(
            $richiesta,
            'aiboard.agents.elenca',
            'id',
            array_map(fn (array $agente) => $this->voceAgenteAiBoard($agente), $voci),
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->aiboardAgenti[$id]) ? [$id] : null,
        );
    }

    /**
     * aiboard.agents.crea: nome, ruolo, team e a chi risponde; l'agente nasce con l'accesso al progetto del suo team (#5823). Il direttore non risponde a nessuno; il sottoagente a un agente dello stesso team.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaAgenteAiBoard(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.agents.crea', $chi, ['corpo' => $corpo], function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['bail', 'required', 'string', 'min:1', 'max:60', new NomeScritto],
                'ruolo' => ['bail', 'required', 'string', 'in:'.implode(',', self::AIBOARD_RUOLI_AGENTE)],
                'team_id' => ['bail', 'required', 'string', $this->regolaDelTeamAiBoard($chi['workspace'])],
                'risponde_a' => ['bail', 'nullable', 'string', $this->regolaDelAgenteAiBoard($chi['workspace'])],
            ]);

            $team = strtolower($campi['team_id']);
            $risponde = isset($campi['risponde_a']) ? strtolower($campi['risponde_a']) : null;
            $this->coerenzaDelRuoloAiBoard($campi['ruolo'], $risponde, $team);

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $this->aiboardAgenti[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'team_id' => $team, 'nome' => $campi['nome'], 'ruolo' => $campi['ruolo'],
                'risponde_a' => $risponde, 'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];

            $this->daiTeamAllAgenteAiBoard($id, $team, $ora);

            // #5823: l'agente nasce con l'accesso al progetto del suo team (tutto il progetto, senza board, tre ambiti), come nel backoffice.
            foreach ($this->aiboardProgetti as $progettoId => $progetto) {
                if (($progetto['team']['id'] ?? null) === $team) {
                    $accessoId = self::id();
                    $this->aiboardAccessi[$accessoId] = [
                        'id' => $accessoId, 'agente' => $id, 'progetto_id' => (string) $progettoId, 'board_id' => null,
                        'ambiti' => $this->ambitiInOrdineAiBoard(['lavori:leggere', 'lavori:scrivere', 'conversazioni:scrivere']), 'creato_il' => $ora, 'aggiornato_il' => $ora,
                    ];
                }
            }

            return [201, ['data' => $this->voceAgenteAiBoard($this->aiboardAgenti[$id])], ['Location' => "/v1/aiboard/agents/{$id}"]];
        });
    }

    /**
     * aiboard.agents.mostra: l'agente. Uno di un altro workspace, o che non c'è, è 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraAgenteAiBoard(Request $richiesta, string $agente): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return [200, ['data' => $this->voceAgenteAiBoard($this->agenteAiBoard($chi['workspace'], $agente))]];
    }

    /**
     * aiboard.agents.modifica (Merge Patch): il nome, e a chi risponde (`null` lo toglie). Il ruolo e il team non cambiano. Un corpo vuoto è 422 su `#`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaAgenteAiBoard(Request $richiesta, string $agente, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);
        $campi = $this->testi->validaCorpo($corpo, [
            'nome' => ['bail', 'sometimes', 'required', 'string', 'min:1', 'max:60', new NomeScritto],
            'risponde_a' => ['bail', 'sometimes', 'nullable', 'string', $this->regolaDelAgenteAiBoard($chi['workspace'])],
        ]);

        if ($campi === []) {
            throw $this->erroreDelCorpoAiBoard('#', 'regole.almeno_un_campo', 'campo_indispensabile', 'nome, risponde_a');
        }

        if (array_key_exists('risponde_a', $campi)) {
            $risponde = $campi['risponde_a'] === null ? null : strtolower($campi['risponde_a']);

            if ($risponde === $trovato['id']) {
                throw $this->erroreDelCorpoAiBoard('#/risponde_a', 'validation.in', 'valore_non_ammesso');
            }

            $this->coerenzaDelRuoloAiBoard($trovato['ruolo'], $risponde, $trovato['team_id']);

            for ($visti = [], $sopra = $risponde; $sopra !== null && ! isset($visti[$sopra]); $sopra = $this->aiboardAgenti[$sopra]['risponde_a'] ?? null) {
                if ($sopra === $trovato['id']) {
                    throw $this->erroreDelCorpoAiBoard('#/risponde_a', 'validation.in', 'valore_non_ammesso');
                }

                $visti[$sopra] = true;
            }

            $this->aiboardAgenti[$trovato['id']]['risponde_a'] = $risponde;
        }

        if (isset($campi['nome'])) {
            $this->aiboardAgenti[$trovato['id']]['nome'] = $campi['nome'];
        }

        $this->aiboardAgenti[$trovato['id']]['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();

        return [200, ['data' => $this->voceAgenteAiBoard($this->aiboardAgenti[$trovato['id']])]];
    }

    /**
     * aiboard.agents.elimina: 204. Archivia l'agente con le sue chiavi e i suoi accessi: da lì rispondono 404. Con dei sottoagenti è 409 `agente_con_sottoagenti` e non toglie niente.
     *
     * @return array{int, null}
     */
    private function eliminaAgenteAiBoard(Request $richiesta, string $agente): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);

        if (array_filter($this->aiboardAgenti, fn (array $altro) => $altro['risponde_a'] === $trovato['id']) !== []) {
            throw new Problema('agente_con_sottoagenti');
        }

        unset($this->aiboardAgenti[$trovato['id']]);
        $this->aiboardAgentiTeam = array_filter($this->aiboardAgentiTeam, fn (array $riga) => $riga['agente'] !== $trovato['id']);
        $this->aiboardChiavi = array_filter($this->aiboardChiavi, fn (array $chiave) => $chiave['agente'] !== $trovato['id']);
        $this->aiboardAccessi = array_filter($this->aiboardAccessi, fn (array $accesso) => $accesso['agente'] !== $trovato['id']);

        return [204, null];
    }

    /**
     * aiboard.agents.keys.elenca: le chiavi non archiviate dell'agente, dalla più recente: la viva, la vecchia di una rotazione e le scadute. Mai il segreto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaChiaviAgenteAiBoard(Request $richiesta, string $agente): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);
        $voci = array_values(array_filter($this->aiboardChiavi, fn (array $chiave) => $chiave['agente'] === $trovato['id']));

        return $this->pagina(
            $richiesta,
            'aiboard.agents.keys.elenca',
            'id',
            array_map(fn (array $chiave) => $this->voceChiaveAiBoard($chiave), $voci),
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->aiboardChiavi[$id]) ? [$id] : null,
            true,
        );
    }

    /**
     * aiboard.agents.keys.crea: 201 con la chiave `zg_…` in chiaro, una volta sola. Un agente con una chiave viva è 409 `chiave_agente_gia_attiva`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaChiaveAgenteAiBoard(Request $richiesta, string $agente, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);

        return $this->conIdempotenza($richiesta, 'aiboard.agents.keys.crea', $chi, ['agente' => $trovato['id'], 'corpo' => $corpo], function () use ($trovato, $corpo) {
            $this->testi->validaCorpo($corpo, []);

            foreach ($this->aiboardChiavi as $chiave) {
                if ($chiave['agente'] === $trovato['id'] && $chiave['sostituita_il'] === null && $this->chiaveVale($chiave)) {
                    throw new Problema('chiave_agente_gia_attiva');
                }
            }

            $nuova = $this->emettiChiaveAiBoard($trovato['id']);

            return [201, ['data' => $this->voceChiaveAiBoard($nuova) + ['chiave' => $nuova['in_chiaro']]], []];
        });
    }

    /**
     * aiboard.agents.keys.rotation.crea: una chiave nuova (in chiaro, una volta sola) e la vecchia che vale ancora 24 ore, e mai oltre la sua scadenza. Una già ruotata è
     * 409 `chiave_gia_in_rotazione`; una scaduta o revocata è 404.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function ruotaChiaveAgenteAiBoard(Request $richiesta, string $agente, string $chiave, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);
        $nota = $this->chiaveAiBoard($trovato['id'], $chiave);

        return $this->conIdempotenza($richiesta, 'aiboard.agents.keys.rotation.crea', $chi, ['agente' => $trovato['id'], 'chiave' => $nota['id'], 'corpo' => $corpo], function () use ($trovato, $nota, $corpo) {
            $this->testi->validaCorpo($corpo, []);

            if ($nota['sostituita_il'] !== null) {
                throw new Problema('chiave_gia_in_rotazione');
            }

            if (! $this->chiaveVale($nota)) {
                throw new Problema('non_trovato');
            }

            $adesso = now()->toImmutable()->startOfMillisecond();
            $nuova = $this->emettiChiaveAiBoard($trovato['id']);
            $fine = $adesso->addHours(self::AIBOARD_ORE_DI_ROTAZIONE);

            $this->aiboardChiavi[$nota['id']]['sostituita_il'] = $adesso;
            $this->aiboardChiavi[$nota['id']]['scade_il'] = $nota['scade_il'] === null || $nota['scade_il'] > $fine ? $fine : $nota['scade_il'];

            return [201, ['data' => $this->voceChiaveAiBoard($nuova) + ['chiave' => $nuova['in_chiaro']]], []];
        });
    }

    /**
     * aiboard.agents.keys.elimina: 204. Revoca la chiave archiviandola: da lì è 404.
     *
     * @return array{int, null}
     */
    private function revocaChiaveAgenteAiBoard(Request $richiesta, string $agente, string $chiave): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $nota = $this->chiaveAiBoard($this->agenteAiBoard($chi['workspace'], $agente)['id'], $chiave);

        unset($this->aiboardChiavi[$nota['id']]);

        return [204, null];
    }

    /**
     * aiboard.agents.accesses.elenca: gli accessi dell'agente, dal più recente. L'`ETag` copre tutti gli accessi dell'agente (id e `aggiornato_il`), non la pagina
     * chiesta: è il valore di `If-Match` di `modifica` (#5979). `If-None-Match` uguale è 304 senza corpo.
     *
     * @return array{int, ?array<string, mixed>, array<string, string>}
     */
    private function elencaAccessiAgenteAiBoard(Request $richiesta, string $agente): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);
        $etag = $this->etagAccessiAiBoard($trovato['id']);
        $chiesti = self::header($richiesta, 'If-None-Match');

        if ($chiesti !== null && self::trovaEtagCrm($chiesti, $etag, true)) {
            return [304, null, ['ETag' => $etag]];
        }

        [$stato, $corpo] = $this->pagina(
            $richiesta,
            'aiboard.agents.accesses.elenca',
            'id',
            $this->vociAccessiAiBoard($trovato['id']),
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->aiboardAccessi[$id]) ? [$id] : null,
            true,
        );

        return [$stato, $corpo, ['ETag' => $etag]];
    }

    /** @return list<array<string, mixed>> le voci degli accessi dell'agente, nell'ordine in cui sono nate */
    private function vociAccessiAiBoard(string $agente): array
    {
        $voci = array_values(array_filter($this->aiboardAccessi, fn (array $accesso) => $accesso['agente'] === $agente));

        return array_map(fn (array $accesso) => $this->voceAccessoAiBoard($accesso), $voci);
    }

    /** @return list<array<string, mixed>> le voci dal più recente (id decrescente), come `elenca` */
    private function accessiDalPiuRecenteAiBoard(string $agente): array
    {
        $voci = $this->vociAccessiAiBoard($agente);
        usort($voci, fn (array $a, array $b) => strcmp($b['id'], $a['id']));

        return $voci;
    }

    /** L'`ETag` degli accessi di un agente: un'impronta di id e `aggiornato_il` di tutti, non degli ambiti (come nel backoffice). */
    private function etagAccessiAiBoard(string $agente): string
    {
        $righe = array_map(fn (array $voce) => $voce['id'].'@'.$voce['aggiornato_il'], $this->vociAccessiAiBoard($agente));
        sort($righe);

        return '"'.hash('xxh128', 'accesso-v1|'.implode('|', $righe)).'"';
    }

    /**
     * La precondizione di `modifica`: senza `If-Match` è 428 `precondizione_richiesta`; un valore malformato è 422 sull'header; uno stato superato è 412
     * `precondizione_fallita` con `accessi` (la lista attuale, nella forma di `elenca`) e l'`ETag` nuovo. `*` vale sempre.
     */
    private function pretendiGliAccessiAiBoard(Request $richiesta, string $agente): void
    {
        $valore = self::header($richiesta, 'If-Match');

        if ($valore === null) {
            throw new Problema('precondizione_richiesta');
        }

        $valore = trim($valore);
        $tag = '(?:W/)?"[\x21\x23-\x7E\x80-\xFF]*"';

        if ($valore !== '*' && preg_match('~^'.$tag.'(?:\s*,\s*'.$tag.')*$~D', $valore) !== 1) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.if_match'), 'regola' => Regola::FORMATO, 'header' => 'If-Match']]);
        }

        $etag = $this->etagAccessiAiBoard($agente);

        if (! self::trovaEtagCrm($valore, $etag, false)) {
            throw new Problema('precondizione_fallita', header: ['ETag' => $etag], estensioni: ['accessi' => $this->accessiDalPiuRecenteAiBoard($agente)]);
        }
    }

    /**
     * aiboard.agents.accesses.crea: l'agente a un progetto, o a una sola board del workspace, con gli ambiti dalla lista chiusa. Lo stesso agente, progetto e board è 409
     * `accesso_esistente`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaAccessoAgenteAiBoard(Request $richiesta, string $agente, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);

        return $this->conIdempotenza($richiesta, 'aiboard.agents.accesses.crea', $chi, ['agente' => $trovato['id'], 'corpo' => $corpo], function () use ($chi, $trovato, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'progetto_id' => ['bail', 'required', 'string', $this->regolaDelProgettoAiBoard($chi['workspace'])],
                'board_id' => ['bail', 'nullable', 'string', $this->regolaDellaBoardAiBoard($chi['workspace'])],
                ...$this->regoleDegliAmbitiAiBoard(true),
            ]);

            $progetto = strtolower($campi['progetto_id']);
            $board = isset($campi['board_id']) ? strtolower($campi['board_id']) : null;

            foreach ($this->aiboardAccessi as $accesso) {
                if ($accesso['agente'] === $trovato['id'] && $accesso['progetto_id'] === $progetto && $accesso['board_id'] === $board) {
                    throw new Problema('accesso_esistente');
                }
            }

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $this->aiboardAccessi[$id] = [
                'id' => $id, 'agente' => $trovato['id'], 'progetto_id' => $progetto, 'board_id' => $board,
                'ambiti' => $this->ambitiInOrdineAiBoard($campi['ambiti']), 'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];

            return [201, ['data' => $this->voceAccessoAiBoard($this->aiboardAccessi[$id])], []];
        });
    }

    /**
     * aiboard.agents.accesses.modifica (Merge Patch): solo gli ambiti. Vuole `If-Match` (l'`ETag` di `elenca`, #5979), letto prima del corpo. Un corpo vuoto è 422 su `#`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaAccessoAgenteAiBoard(Request $richiesta, string $agente, string $accesso, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $dellAgente = $this->agenteAiBoard($chi['workspace'], $agente)['id'];
        $trovato = $this->accessoAiBoard($dellAgente, $accesso);
        $this->pretendiGliAccessiAiBoard($richiesta, $dellAgente);
        $campi = $this->testi->validaCorpo($corpo, $this->regoleDegliAmbitiAiBoard(false));

        if ($campi === []) {
            throw $this->erroreDelCorpoAiBoard('#', 'regole.almeno_un_campo', 'campo_indispensabile', 'ambiti');
        }

        $this->aiboardAccessi[$trovato['id']]['ambiti'] = $this->ambitiInOrdineAiBoard($campi['ambiti']);
        $this->aiboardAccessi[$trovato['id']]['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();

        return [200, ['data' => $this->voceAccessoAiBoard($this->aiboardAccessi[$trovato['id']])], ['ETag' => $this->etagAccessiAiBoard($dellAgente)]];
    }

    /**
     * aiboard.agents.accesses.elimina: 204. Toglie l'accesso archiviandolo.
     *
     * @return array{int, null}
     */
    private function eliminaAccessoAgenteAiBoard(Request $richiesta, string $agente, string $accesso): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->accessoAiBoard($this->agenteAiBoard($chi['workspace'], $agente)['id'], $accesso);

        unset($this->aiboardAccessi[$trovato['id']]);

        return [204, null];
    }

    /**
     * aiboard.agents.teams.elenca (#6044): i team dell'agente, il principale per primo, dal più vecchio, a cursore.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaTeamAgenteAiBoard(Request $richiesta, string $agente): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);
        $voci = array_values(array_filter($this->aiboardAgentiTeam, fn (array $riga) => $riga['agente'] === $trovato['id']));

        $posto = fn (string $team): string => sprintf('%08d', $this->aiboardAgentiTeam["{$trovato['id']}|{$team}"]['n'] ?? 0);

        // Il cursore tiene il `team_id` dell'ultima voce; l'ordine è quello di nascita delle righe, il principale per primo.
        return $this->pagina(
            $richiesta,
            'aiboard.agents.teams.elenca',
            'team_id',
            array_map(fn (array $riga) => $this->voceTeamAgenteAiBoard($riga, $trovato), $voci),
            fn (array $voce) => [$posto($voce['team_id'])],
            fn (string $team) => isset($this->aiboardAgentiTeam["{$trovato['id']}|{$team}"]) ? [$posto($team)] : null,
        );
    }

    /**
     * aiboard.agents.teams.crea (#6044): aggiunge un team all'agente. Il team è uno del workspace (422 su `#/team_id` se no); uno già suo è 409 `team_dell_agente_esistente`;
     * oltre dieci, il principale compreso, è 409 `limite_raggiunto` (`team_per_agente`).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaTeamAgenteAiBoard(Request $richiesta, string $agente, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);

        return $this->conIdempotenza($richiesta, 'aiboard.agents.teams.crea', $chi, ['agente' => $trovato['id'], 'corpo' => $corpo], function () use ($chi, $trovato, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, ['team_id' => ['bail', 'required', 'string', $this->regolaDelTeamAiBoard($chi['workspace'])]]);
            $team = strtolower($campi['team_id']);

            if (isset($this->aiboardAgentiTeam["{$trovato['id']}|{$team}"])) {
                throw new Problema('team_dell_agente_esistente');
            }

            if (count(array_filter($this->aiboardAgentiTeam, fn (array $riga) => $riga['agente'] === $trovato['id'])) >= self::AIBOARD_TEAM_PER_AGENTE) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::AIBOARD_TEAM_PER_AGENTE], limite: 'team_per_agente');
            }

            $riga = $this->daiTeamAllAgenteAiBoard($trovato['id'], $team, now()->toImmutable()->startOfMillisecond());

            return [201, ['data' => $this->voceTeamAgenteAiBoard($riga, $trovato)], ['Location' => "/v1/aiboard/agents/{$trovato['id']}/teams/{$team}"]];
        });
    }

    /**
     * aiboard.agents.teams.elimina (#6044): 204. Toglie un team all'agente archiviando la riga: un team che non è suo è 404, il principale 409 `team_principale_dell_agente`.
     *
     * @return array{int, null}
     */
    private function eliminaTeamAgenteAiBoard(Request $richiesta, string $agente, string $team): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $trovato = $this->agenteAiBoard($chi['workspace'], $agente);
        $id = strtolower($team);

        if (! isset($this->aiboardAgentiTeam["{$trovato['id']}|{$id}"])) {
            throw new Problema('non_trovato');
        }

        if ($id === $trovato['team_id']) {
            throw new Problema('team_principale_dell_agente');
        }

        unset($this->aiboardAgentiTeam["{$trovato['id']}|{$id}"]);

        return [204, null];
    }

    /**
     * Una riga di appartenenza nuova, in coda.
     *
     * @return array{agente: string, team_id: string, n: int, creato_il: \Carbon\CarbonImmutable}
     */
    private function daiTeamAllAgenteAiBoard(string $agente, string $team, \Carbon\CarbonImmutable $ora): array
    {
        return $this->aiboardAgentiTeam["{$agente}|{$team}"] = ['agente' => $agente, 'team_id' => $team, 'n' => ++$this->aiboardTeamN, 'creato_il' => $ora];
    }

    /**
     * Un'appartenenza come la dà l'API: l'agente, il team, se è il principale, quando.
     *
     * @param  array{agente: string, team_id: string, n: int, creato_il: \Carbon\CarbonImmutable}  $riga
     * @param  array<string, mixed>  $agente
     * @return array<string, mixed>
     */
    private function voceTeamAgenteAiBoard(array $riga, array $agente): array
    {
        return ['agente_id' => $riga['agente'], 'team_id' => $riga['team_id'], 'principale' => $riga['team_id'] === $agente['team_id'], 'creato_il' => self::iso($riga['creato_il'])];
    }

    /**
     * La ripetizione con la stessa Idempotency-Key di una creazione o di una rotazione di chiave: la chiave com'è adesso, senza il segreto; revocata nel frattempo, 404.
     *
     * @param  array{stato: int, dati: array<string, mixed>, header: array<string, string>}  $ricordata
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function ripetiChiaveAgenteAiBoard(array $ricordata): array
    {
        $chiave = $this->aiboardChiavi[$ricordata['dati']['data']['id'] ?? ''] ?? throw new Problema('non_trovato');

        return [$ricordata['stato'], ['data' => $this->voceChiaveAiBoard($chiave)], $ricordata['header']];
    }

    /** @return array<string, mixed> */
    private function agenteAiBoard(string $workspace, string $id): array
    {
        $agente = $this->aiboardAgenti[strtolower($id)] ?? null;

        if ($agente === null || $agente['workspace'] !== $workspace) {
            throw new Problema('non_trovato');
        }

        return $agente;
    }

    /** @return array<string, mixed> */
    private function chiaveAiBoard(string $agente, string $id): array
    {
        $chiave = $this->aiboardChiavi[strtolower($id)] ?? null;

        if ($chiave === null || $chiave['agente'] !== $agente) {
            throw new Problema('non_trovato');
        }

        return $chiave;
    }

    /** @return array<string, mixed> */
    private function accessoAiBoard(string $agente, string $id): array
    {
        $accesso = $this->aiboardAccessi[strtolower($id)] ?? null;

        if ($accesso === null || $accesso['agente'] !== $agente) {
            throw new Problema('non_trovato');
        }

        return $accesso;
    }

    /**
     * Emette una chiave `zg_` + 48 caratteri casuali per l'agente: il finto tiene il prefisso e il chiaro (per la 201), mai nelle letture.
     *
     * @return array<string, mixed>
     */
    private function emettiChiaveAiBoard(string $agente): array
    {
        $id = self::id();
        $inChiaro = 'zg_'.Str::random(48);
        $this->aiboardChiavi[$id] = [
            'id' => $id, 'agente' => $agente, 'prefisso' => substr($inChiaro, 0, 7), 'in_chiaro' => $inChiaro, 'scade_il' => null, 'sostituita_il' => null,
            'ultimo_uso_il' => null, 'creata_il' => now()->toImmutable()->startOfMillisecond(),
        ];

        return $this->aiboardChiavi[$id];
    }

    /**
     * La chiave vale: non scaduta (ChiaveAgente::vale).
     *
     * @param  array<string, mixed>  $chiave
     */
    private function chiaveVale(array $chiave): bool
    {
        return $chiave['scade_il'] === null || $chiave['scade_il'] > now();
    }

    /**
     * Un direttore non risponde a nessuno; un sottoagente risponde a un agente dello stesso team.
     */
    private function coerenzaDelRuoloAiBoard(string $ruolo, ?string $risponde, string $team): void
    {
        if ($ruolo === 'direttore' && $risponde !== null) {
            throw $this->erroreDelCorpoAiBoard('#/risponde_a', 'validation.in', 'valore_non_ammesso');
        }

        if ($ruolo === 'sottoagente' && ($risponde === null || ($this->aiboardAgenti[$risponde]['team_id'] ?? null) !== $team)) {
            throw $this->erroreDelCorpoAiBoard('#/risponde_a', 'validation.in', 'valore_non_ammesso');
        }
    }

    private function erroreDelCorpoAiBoard(string $pointer, string $testo, string $regola, string $campi = ''): Problema
    {
        $campo = ltrim((string) strrchr($pointer, '/'), '/');

        return new Problema('dati_non_validi', [['detail' => $this->testi->testo($testo, ['attribute' => $campo, 'campi' => $campi]), 'regola' => $regola, 'pointer' => $pointer]]);
    }

    /** Un team di un progetto del workspace. */
    private function regolaDelTeamAiBoard(string $workspace): Closure
    {
        return function (string $attributo, mixed $valore, Closure $fail) use ($workspace) {
            foreach ($this->aiboardProgetti as $progetto) {
                if ($progetto['workspace'] === $workspace && ($progetto['team']['id'] ?? null) === strtolower((string) $valore)) {
                    return;
                }
            }

            $this->testi->dichiara($attributo, 'non_trovato');
            $fail('validation.exists')->translate();
        };
    }

    /** Un agente del workspace. */
    private function regolaDelAgenteAiBoard(string $workspace): Closure
    {
        return function (string $attributo, mixed $valore, Closure $fail) use ($workspace) {
            if (($this->aiboardAgenti[strtolower((string) $valore)]['workspace'] ?? null) !== $workspace) {
                $this->testi->dichiara($attributo, 'non_trovato');
                $fail('validation.exists')->translate();
            }
        };
    }

    /** Un progetto del workspace. */
    private function regolaDelProgettoAiBoard(string $workspace): Closure
    {
        return function (string $attributo, mixed $valore, Closure $fail) use ($workspace) {
            if (($this->aiboardProgetti[strtolower((string) $valore)]['workspace'] ?? null) !== $workspace) {
                $this->testi->dichiara($attributo, 'non_trovato');
                $fail('validation.exists')->translate();
            }
        };
    }

    /** Una board del workspace, non nel cestino. */
    private function regolaDellaBoardAiBoard(string $workspace): Closure
    {
        return function (string $attributo, mixed $valore, Closure $fail) use ($workspace) {
            $board = $this->boards[strtolower((string) $valore)] ?? null;

            if ($board === null || $board['workspace'] !== $workspace || $board['nel_cestino_il'] !== null) {
                $this->testi->dichiara($attributo, 'non_trovato');
                $fail('validation.exists')->translate();
            }
        };
    }

    /** @return array<string, list<mixed>> */
    private function regoleDegliAmbitiAiBoard(bool $indispensabili): array
    {
        return [
            'ambiti' => ['bail', $indispensabili ? 'required' : 'sometimes', 'array', 'min:1', 'max:'.count(self::AIBOARD_AMBITI)],
            'ambiti.*' => ['bail', 'string', 'in:'.implode(',', self::AIBOARD_AMBITI), 'distinct'],
        ];
    }

    /**
     * Gli ambiti nell'ordine della lista chiusa.
     *
     * @param  list<string>  $ambiti
     * @return list<string>
     */
    private function ambitiInOrdineAiBoard(array $ambiti): array
    {
        return array_values(array_filter(self::AIBOARD_AMBITI, fn (string $ambito) => in_array($ambito, $ambiti, true)));
    }

    /**
     * @param  array<string, mixed>  $agente
     * @return array<string, mixed>
     */
    private function voceAgenteAiBoard(array $agente): array
    {
        return [
            'id' => $agente['id'],
            'team_id' => $agente['team_id'],
            'nome' => $agente['nome'],
            'ruolo' => $agente['ruolo'],
            'risponde_a' => $agente['risponde_a'],
            'team_nome' => $this->nomeDelTeamAiBoard($agente['team_id']),
            'chiave_attiva' => $this->chiaveAttivaAiBoard($agente['id']),
            'chiave_ultimo_uso_il' => $this->ultimoUsoChiaveAiBoard($agente['id']),
            'creato_il' => self::iso($agente['creato_il']),
            'aggiornato_il' => self::iso($agente['aggiornato_il']),
        ];
    }

    /**
     * @param  array<string, mixed>  $chiave
     * @return array<string, mixed>
     */
    private function voceChiaveAiBoard(array $chiave): array
    {
        $vale = $this->chiaveVale($chiave);

        return [
            'id' => $chiave['id'],
            'agente_id' => $chiave['agente'],
            'prefisso' => $chiave['prefisso'],
            'stato' => $vale ? ($chiave['sostituita_il'] !== null ? 'in_rotazione' : 'attiva') : 'scaduta',
            'scade_il' => $chiave['scade_il'] === null ? null : self::iso($chiave['scade_il']),
            'sostituita_il' => $chiave['sostituita_il'] === null ? null : self::iso($chiave['sostituita_il']),
            'ultimo_uso_il' => $chiave['ultimo_uso_il'] === null ? null : self::iso($chiave['ultimo_uso_il']),
            'creata_il' => self::iso($chiave['creata_il']),
        ];
    }

    /**
     * @param  array<string, mixed>  $accesso
     * @return array<string, mixed>
     */
    private function voceAccessoAiBoard(array $accesso): array
    {
        return [
            'id' => $accesso['id'],
            'agente_id' => $accesso['agente'],
            'progetto_id' => $accesso['progetto_id'],
            'board_id' => $accesso['board_id'],
            'ambiti' => $accesso['ambiti'],
            'creato_il' => self::iso($accesso['creato_il']),
            'aggiornato_il' => self::iso($accesso['aggiornato_il']),
        ];
    }

    /**
     * aiboard.teams.elenca (S2): i team del workspace per nome e id, a cursore, con i conteggi. `q` contiene senza badare a maiuscole e accenti,
     * `archiviati` no|si|tutti (di partenza no), `totale=true` dà il totale. Lo legge chiunque sia nel workspace con l'app (anche il membro).
     * Il finto non conosce le chiavi degli agenti: la lettura dell'agente con la sua chiave non c'è.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaTeamAiBoard(Request $richiesta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $query = self::query($richiesta);
        $archiviati = $query['archiviati'] ?? 'no';
        $testo = isset($query['q']) ? Str::ascii(mb_strtolower((string) $query['q'])) : null;
        $voci = [];

        foreach ($this->aiboardProgetti as $progetto) {
            if ($progetto['workspace'] !== $chi['workspace'] || $progetto['team'] === null) {
                continue;
            }

            $voce = $this->rigaTeamAiBoard($progetto);

            if (($archiviati === 'no' && $voce['archiviato']) || ($archiviati === 'si' && ! $voce['archiviato']) || ($testo !== null && ! str_contains(Str::ascii(mb_strtolower($voce['nome'])), $testo))) {
                continue;
            }

            $voci[] = $voce;
        }

        $per = array_column($voci, null, 'id');

        return $this->pagina(
            $richiesta,
            'aiboard.teams.elenca',
            'id',
            $voci,
            fn (array $voce) => [$voce['nome'], $voce['id']],
            fn (string $id) => isset($per[$id]) ? [$per[$id]['nome'], $id] : null,
            regole: [
                'q' => ['sometimes', 'string', 'max:100'],
                'archiviati' => ['sometimes', 'string', Rule::in(['no', 'si', 'tutti'])],
                'totale' => ['sometimes', 'string', Rule::in(['true', 'false'])],
            ],
            limiteMassimo: 100,
            conTotale: ($query['totale'] ?? null) === 'true',
        );
    }

    /**
     * aiboard.teams.mostra (S2): la riga dell'elenco con le fasi. Un altro workspace o un id che non c'è è 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraTeamAiBoard(Request $richiesta, string $team): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);

        foreach ($this->aiboardProgetti as $progetto) {
            if ($progetto['workspace'] === $chi['workspace'] && ($progetto['team']['id'] ?? null) === strtolower($team)) {
                return [200, ['data' => $this->rigaTeamAiBoard($progetto) + ['fasi' => $this->voceTeamAiBoard($progetto['team'])['fasi']]]];
            }
        }

        throw new Problema('non_trovato');
    }

    /**
     * La riga di un team: il suo progetto, i conteggi (`n_membri` solo agenti: il principale e gli aggiunti, ciascuno una volta) e `archiviato` se il team o il suo progetto lo è.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function rigaTeamAiBoard(array $progetto): array
    {
        $team = $progetto['team'];
        $membri = array_keys(array_filter($this->aiboardAgenti, fn (array $agente) => $agente['team_id'] === $team['id']));

        foreach ($this->aiboardAgentiTeam as $riga) {
            if ($riga['team_id'] === $team['id']) {
                $membri[] = $riga['agente'];
            }
        }

        return [
            'id' => $team['id'], 'nome' => $team['nome'], 'board_id' => $team['board_id'] ?? null,
            'progetto_id' => $progetto['id'], 'progetto_nome' => $progetto['nome'],
            'n_membri' => count(array_unique($membri)), 'n_progetti' => $progetto['archiviazione'] === null ? 1 : 0,
            'archiviato' => $team['archiviazione'] !== null || $progetto['archiviazione'] !== null,
            'creato_il' => self::iso($team['creato_il']),
        ];
    }

    /**
     * aiboard.agents.rejections.elenca: i rifiuti dell'agente. Il finto non ne produce (li scrive chi rifiuta, F2b): la lista è vuota, ma l'agente
     * di un altro workspace o che non c'è è 404 e il membro 403, come nel vero.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaRifiutiAgenteAiBoard(Request $richiesta, string $agente): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $this->agenteAiBoard($chi['workspace'], $agente);

        return $this->pagina($richiesta, 'aiboard.agents.rejections.elenca', 'id', [], fn (array $voce) => [$voce['id']], fn (string $id) => null, true);
    }

    private function nomeDelTeamAiBoard(string $team): string
    {
        foreach ($this->aiboardProgetti as $progetto) {
            if (($progetto['team']['id'] ?? null) === $team) {
                return $progetto['team']['nome'];
            }
        }

        return '';
    }

    private function chiaveAttivaAiBoard(string $agente): bool
    {
        foreach ($this->aiboardChiavi as $chiave) {
            if ($chiave['agente'] === $agente && $this->chiaveVale($chiave)) {
                return true;
            }
        }

        return false;
    }

    private function ultimoUsoChiaveAiBoard(string $agente): ?string
    {
        $ultimo = null;

        foreach ($this->aiboardChiavi as $chiave) {
            if ($chiave['agente'] === $agente && $chiave['ultimo_uso_il'] !== null && ($ultimo === null || $chiave['ultimo_uso_il'] > $ultimo)) {
                $ultimo = $chiave['ultimo_uso_il'];
            }
        }

        return $ultimo === null ? null : self::iso($ultimo);
    }
}
