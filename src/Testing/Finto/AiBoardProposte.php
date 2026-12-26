<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Le proposte degli agenti di AI Board nel backoffice finto (#5724): `aiboard.proposals.{elenca, mostra, modifica, crea}` e
 * `aiboard.proposals.{approval, rejection, reopening, cancellation}.crea`, con le regole, la forma e l'ordine delle proposte del backoffice. L'app si
 * apre con conAiBoard(). L'agente (la chiave `zg_…`) nel finto non c'è: una proposta nasce con proponiAiBoard(), e `aiboard.proposals.crea` risponde
 * come il backoffice a un gettone di persona, 401 `gettone_non_valido`. Nell'ordine del backoffice: il ruolo (403), l'app (403 `app_non_attiva`), la
 * proposta (404 se è di un altro workspace o non c'è), poi, nelle scritture, `If-Match` (412), lo stato (409) e il corpo (422). Leggono i tre ruoli;
 * decidono il proprietario e l'amministratore. Un `project` approvato fa nascere il progetto `bozza` con il suo team (nome del progetto); un `work`
 * si approva solo dopo un `project` approvato dello stesso agente (409 `proposta_non_approvabile`, `blocco` `serve_progetto`) e il finto non fa nascere
 * il lavoro (aiboard_lavori è di #5629). Annullare una `approvata` archivia il progetto nato. Ogni cambio di stato lascia la riga nello storico del finto.
 */
trait AiBoardProposte
{
    /** Le proposte `da_approvare` di un agente, al più (Proposte::MASSIME). */
    private const AIBOARD_PROPOSTE_MASSIME = 50;

    /** @var array<string, array<string, mixed>> id => proposta */
    private array $aiboardProposte = [];

    private int $aiboardProposteN = 0;

    /**
     * Fa nascere una proposta di un agente del workspace, come la scrive `aiboard.proposals.crea` con la chiave `zg_…` (che nel finto non c'è): nasce
     * `da_approvare`; un agente ne ha al più 50 (409 `limite_raggiunto`).
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  array<string, mixed>  $contenuto  i campi del tipo: `nome`, `obiettivo`, `finito` (project) o `titolo`, `fase` (work)
     * @return array<string, mixed> la proposta, come la dà aiboard.proposals.mostra
     */
    public function proponiAiBoard(array $workspace, string $agente, string $tipo, array $contenuto, ?string $fonte = null): array
    {
        $agenteId = strtolower($agente);

        if (($this->aiboardAgenti[$agenteId]['workspace'] ?? null) !== ($workspace['id'] ?? null)) {
            throw new InvalidArgumentException("L'agente non è del workspace: nasce con aiboard.agents.crea.");
        }

        $campi = $this->testi->validaCorpo(['tipo' => $tipo, 'contenuto' => $contenuto, 'fonte' => $fonte], $this->regolePropostaAiBoard($tipo) + [
            'tipo' => ['bail', 'required', 'string', Rule::in(['project', 'work'])],
            'contenuto' => ['bail', 'required', 'array'],
            'fonte' => ['bail', 'nullable', 'string', 'max:300'],
        ]);

        $this->contaProposteAiBoard($workspace['id'], $agenteId);

        $id = strtolower(self::id());
        $this->aiboardProposte[$id] = [
            'id' => $id, 'workspace' => $workspace['id'], 'n' => ++$this->aiboardProposteN, 'tipo' => $campi['tipo'], 'stato' => 'da_approvare',
            'agente_id' => $agenteId, 'contenuto' => $campi['contenuto'], 'fonte' => $campi['fonte'] ?? null,
            'creata_il' => now()->toImmutable()->startOfMillisecond(), 'decisa_il' => null, 'decisa_da' => null, 'nato' => null, 'storico' => [],
        ];

        return $this->voceDellaPropostaAiBoard($this->aiboardProposte[$id]);
    }

    /**
     * aiboard.proposals.elenca: le proposte del workspace dalla più recente, a cursore; `stato`, `tipo` e `agente_id` filtrano.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaProposteAiBoard(Request $richiesta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $query = self::query($richiesta);
        $filtri = [];

        foreach (['stato', 'tipo', 'agente_id'] as $nome) {
            $filtri[$nome] = is_string($query[$nome] ?? null) ? strtolower($query[$nome]) : null;
        }

        [$codice, $corpo] = $this->pagina(
            $richiesta,
            'aiboard.proposals.elenca:'.implode(':', array_map(fn (?string $valore) => $valore ?? '', $filtri)),
            '__n',
            fn () => array_map(
                fn (array $proposta) => $this->voceDellaPropostaAiBoard($proposta) + ['__n' => sprintf('%010d', $proposta['n'])],
                array_values(array_filter($this->aiboardProposte, fn (array $proposta) => $proposta['workspace'] === $chi['workspace']
                    && ($filtri['stato'] === null || $proposta['stato'] === $filtri['stato'])
                    && ($filtri['tipo'] === null || $proposta['tipo'] === $filtri['tipo'])
                    && ($filtri['agente_id'] === null || $proposta['agente_id'] === $filtri['agente_id']))),
            ),
            fn (array $voce) => [$voce['__n']],
            fn (string $numero) => [$numero],
            dalPiuRecente: true,
            regole: [
                'stato' => ['sometimes', 'string', Rule::in(['da_approvare', 'approvata', 'scartata', 'annullata'])],
                'tipo' => ['sometimes', 'string', Rule::in(['project', 'work'])],
                'agente_id' => ['sometimes', 'string', 'max:64'],
            ],
        );

        $corpo['data'] = array_map(function (array $voce) {
            unset($voce['__n']);

            return $voce;
        }, $corpo['data']);

        return [$codice, $corpo];
    }

    /**
     * aiboard.proposals.crea: nel backoffice solo con la chiave `zg_…` dell'agente; un gettone di persona (l'unico che il finto conosce) è 401.
     *
     * @return array{int, array<string, mixed>}
     */
    private function creaPropostaAiBoard(Request $richiesta): array
    {
        $this->autentica($richiesta);

        throw new Problema('gettone_non_valido');
    }

    /**
     * aiboard.proposals.mostra: la proposta con `blocco`, e il suo `ETag`.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function mostraPropostaAiBoard(Request $richiesta, string $proposta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $voce = $this->voceDellaPropostaAiBoard($this->trovaPropostaAiBoard($chi['workspace'], $proposta));

        return [200, ['data' => $voce], ['ETag' => self::etagCrm($voce)]];
    }

    /**
     * aiboard.proposals.modifica: i campi del tipo, interi, di una proposta `da_approvare`. `If-Match` letto prima dello stato (412), lo stato prima del
     * corpo (409 `proposta_aiboard_gia_decisa`, 422). Un contenuto uguale non scrive e lascia lo stesso `ETag`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaPropostaAiBoard(Request $richiesta, string $proposta, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->trovaPropostaAiBoard($chi['workspace'], $proposta);
        $this->pretendiLaVersioneCrm($richiesta, $this->voceDellaPropostaAiBoard($riga));

        if ($riga['stato'] !== 'da_approvare') {
            throw new Problema('proposta_aiboard_gia_decisa');
        }

        $campi = $this->testi->validaCorpo($corpo, ['contenuto' => ['bail', 'required', 'array']] + $this->regolePropostaAiBoard($riga['tipo']));

        if ($campi['contenuto'] !== $riga['contenuto']) {
            $this->aiboardProposte[$riga['id']]['storico'][] = ['il' => now()->toImmutable()->startOfMillisecond(), 'chi' => $chi['persona'], 'campo' => 'contenuto', 'prima' => $riga['contenuto']];
            $this->aiboardProposte[$riga['id']]['contenuto'] = $campi['contenuto'];
        }

        $voce = $this->voceDellaPropostaAiBoard($this->aiboardProposte[$riga['id']]);

        return [200, ['data' => $voce], ['ETag' => self::etagCrm($voce)]];
    }

    /**
     * aiboard.proposals.approval.crea: `da_approvare` → `approvata`, e nasce ciò che propone. Già decisa 409 `proposta_aiboard_gia_decisa`; un `work` senza
     * un `project` approvato dello stesso agente 409 `proposta_non_approvabile` con `blocco`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function approvaPropostaAiBoard(Request $richiesta, string $proposta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.proposals.approval.crea', $chi, ['proposta' => strtolower($proposta)], function () use ($chi, $proposta) {
            $riga = $this->trovaPropostaAiBoard($chi['workspace'], $proposta);

            if ($riga['stato'] !== 'da_approvare') {
                throw new Problema('proposta_aiboard_gia_decisa');
            }

            if (($blocco = $this->bloccoDellaPropostaAiBoard($riga)) !== null) {
                throw new Problema('proposta_non_approvabile', estensioni: ['blocco' => $blocco]);
            }

            $ora = now()->toImmutable()->startOfMillisecond();

            if ($riga['tipo'] === 'project') {
                $id = strtolower(self::id());
                $this->aiboardProgetti[$id] = [
                    'id' => $id, 'workspace' => $chi['workspace'], 'nome' => $riga['contenuto']['nome'], 'obiettivo' => $riga['contenuto']['obiettivo'],
                    'finito' => $riga['contenuto']['finito'], 'scadenza' => null, 'stato' => 'bozza',
                    'team' => ['id' => strtolower(self::id()), 'nome' => $riga['contenuto']['nome'], 'board_id' => strtolower(self::id()), 'archiviazione' => null, 'fasi' => []],
                    'creato_il' => $ora, 'aggiornato_il' => $ora, 'archiviazione' => null,
                ];
                $this->aiboardProposte[$riga['id']]['nato'] = $id;
            }

            return [200, ['data' => $this->cambiaStatoPropostaAiBoard($riga['id'], 'approvata', $chi['persona'], true)]];
        });
    }

    /**
     * aiboard.proposals.rejection.crea: `da_approvare` → `scartata`; una proposta già decisa è 409 `proposta_aiboard_gia_decisa`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function scartaPropostaAiBoard(Request $richiesta, string $proposta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.proposals.rejection.crea', $chi, ['proposta' => strtolower($proposta)], function () use ($chi, $proposta) {
            $riga = $this->trovaPropostaAiBoard($chi['workspace'], $proposta);

            if ($riga['stato'] !== 'da_approvare') {
                throw new Problema('proposta_aiboard_gia_decisa');
            }

            return [200, ['data' => $this->cambiaStatoPropostaAiBoard($riga['id'], 'scartata', $chi['persona'], true)]];
        });
    }

    /**
     * aiboard.proposals.reopening.crea: `scartata` → `da_approvare` («Riprendi»); da un altro stato 409 `proposta_non_riaprible`; con 50 `da_approvare` già
     * dell'agente 409 `limite_raggiunto`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function riapriPropostaAiBoard(Request $richiesta, string $proposta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.proposals.reopening.crea', $chi, ['proposta' => strtolower($proposta)], function () use ($chi, $proposta) {
            $riga = $this->trovaPropostaAiBoard($chi['workspace'], $proposta);

            if ($riga['stato'] !== 'scartata') {
                throw new Problema('proposta_non_riaprible');
            }

            $this->contaProposteAiBoard($chi['workspace'], $riga['agente_id']);

            return [200, ['data' => $this->cambiaStatoPropostaAiBoard($riga['id'], 'da_approvare', $chi['persona'], false)]];
        });
    }

    /**
     * aiboard.proposals.cancellation.crea: `approvata` → `annullata`, e ciò che era nato si archivia (mai si cancella); da un altro stato 409
     * `proposta_non_annullabile`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function annullaPropostaAiBoard(Request $richiesta, string $proposta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.proposals.cancellation.crea', $chi, ['proposta' => strtolower($proposta)], function () use ($chi, $proposta) {
            $riga = $this->trovaPropostaAiBoard($chi['workspace'], $proposta);

            if ($riga['stato'] !== 'approvata') {
                throw new Problema('proposta_non_annullabile');
            }

            if ($riga['nato'] !== null && $this->haChiaviVive($riga['nato'])) {
                throw new Problema('team_con_chiavi_vive');
            }

            if ($riga['nato'] !== null && ($this->aiboardProgetti[$riga['nato']]['archiviazione'] ?? null) === null) {
                $this->aiboardProgetti[$riga['nato']]['archiviazione'] = now()->toImmutable()->startOfMillisecond();
            }

            return [200, ['data' => $this->cambiaStatoPropostaAiBoard($riga['id'], 'annullata', $chi['persona'], true)]];
        });
    }

    /**
     * La proposta del workspace; di un altro workspace, o che non c'è, 404.
     *
     * @return array<string, mixed>
     */
    private function trovaPropostaAiBoard(string $workspace, string $id): array
    {
        $proposta = $this->aiboardProposte[strtolower($id)] ?? null;

        if ($proposta === null || $proposta['workspace'] !== $workspace) {
            throw new Problema('non_trovato');
        }

        return $proposta;
    }

    /**
     * Le regole del `contenuto` di un tipo (Proposte::regole): i campi del tipo, interi, e nessun altro. Un tipo che non c'è dà le regole di tutti e due,
     * perché l'errore sia solo sul `tipo`.
     *
     * @return array<string, list<mixed>>
     */
    private function regolePropostaAiBoard(string $tipo): array
    {
        $progetto = [
            'contenuto.nome' => ['bail', 'required', 'string', 'min:1', 'max:'.self::AIBOARD_NOME, new NomeScritto],
            'contenuto.obiettivo' => ['bail', 'required', 'string', 'min:1', 'max:2000', new TestoScritto],
            'contenuto.finito' => ['bail', 'required', 'string', 'min:1', 'max:1000', new TestoScritto],
        ];
        $lavoro = [
            'contenuto.titolo' => ['bail', 'required', 'string', 'min:1', 'max:200'],
            'contenuto.fase' => ['bail', 'required', 'string', 'min:1', 'max:80'],
            'contenuto.progetto' => ['bail', 'sometimes', 'string', 'ulid'],
        ];

        return match ($tipo) {
            'project' => $progetto,
            'work' => $lavoro,
            default => array_map(fn (array $regole) => array_values(array_filter($regole, fn (mixed $regola) => $regola !== 'required')), $progetto + $lavoro),
        };
    }

    /** Un agente ha al più 50 proposte `da_approvare`: la cinquantunesima è 409 `limite_raggiunto`. */
    private function contaProposteAiBoard(string $workspace, string $agente): void
    {
        $aperte = array_filter($this->aiboardProposte, fn (array $proposta) => $proposta['workspace'] === $workspace && $proposta['agente_id'] === $agente && $proposta['stato'] === 'da_approvare');

        if (count($aperte) >= self::AIBOARD_PROPOSTE_MASSIME) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::AIBOARD_PROPOSTE_MASSIME], limite: 'proposte_da_approvare');
        }
    }

    /** Un agente del team del progetto ha una chiave `zg_…` viva: annullare è 409 `team_con_chiavi_vive` (si revocano prima le chiavi). */
    private function haChiaviVive(string $progetto): bool
    {
        $team = $this->aiboardProgetti[$progetto]['team']['id'] ?? null;

        foreach ($this->aiboardChiavi as $chiave) {
            if ($chiave['sostituita_il'] === null && $this->chiaveVale($chiave) && ($this->aiboardAgenti[$chiave['agente']]['team_id'] ?? null) === $team) {
                return true;
            }
        }

        return false;
    }

    /**
     * Perché una proposta non si approva adesso: un `work` aspetta un `project` approvato dello stesso agente. `null` se si può.
     *
     * @param  array<string, mixed>  $proposta
     */
    private function bloccoDellaPropostaAiBoard(array $proposta): ?string
    {
        if ($proposta['tipo'] !== 'work' || $proposta['stato'] !== 'da_approvare') {
            return null;
        }

        $nominato = $proposta['contenuto']['progetto'] ?? null;
        $progetti = array_filter($this->aiboardProposte, fn (array $altra) => $altra['workspace'] === $proposta['workspace'] && $altra['agente_id'] === $proposta['agente_id']
            && $altra['tipo'] === 'project' && $altra['stato'] === 'approvata' && (! is_string($nominato) || $altra['id'] === strtolower($nominato)));

        return $progetti === [] ? 'serve_progetto' : null;
    }

    /**
     * Il cambio di stato: lo scrive, ne lascia la riga (chi, quando, lo stato di prima) e dà la proposta com'è adesso. `$deciso` dice se chi cambia
     * decide (approvare, scartare, annullare) o se la proposta torna ad aspettare (riprendere).
     *
     * @return array<string, mixed>
     */
    private function cambiaStatoPropostaAiBoard(string $id, string $stato, string $persona, bool $deciso): array
    {
        $ora = now()->toImmutable()->startOfMillisecond();
        $this->aiboardProposte[$id]['storico'][] = ['il' => $ora, 'chi' => $persona, 'campo' => 'stato', 'prima' => $this->aiboardProposte[$id]['stato']];
        $this->aiboardProposte[$id]['stato'] = $stato;
        $this->aiboardProposte[$id]['decisa_il'] = $deciso ? $ora : null;
        $this->aiboardProposte[$id]['decisa_da'] = $deciso ? $persona : null;

        return $this->voceDellaPropostaAiBoard($this->aiboardProposte[$id]);
    }

    /**
     * La proposta come la dà l'API: nessun campo interno.
     *
     * @param  array<string, mixed>  $proposta
     * @return array<string, mixed>
     */
    private function voceDellaPropostaAiBoard(array $proposta): array
    {
        return [
            'id' => $proposta['id'], 'tipo' => $proposta['tipo'], 'stato' => $proposta['stato'], 'agente_id' => $proposta['agente_id'],
            'contenuto' => $proposta['contenuto'], 'fonte' => $proposta['fonte'], 'blocco' => $this->bloccoDellaPropostaAiBoard($proposta),
            'creata_il' => self::iso($proposta['creata_il']),
            'decisa_il' => $proposta['decisa_il'] === null ? null : self::iso($proposta['decisa_il']),
            'decisa_da' => $proposta['decisa_da'],
        ];
    }
}
