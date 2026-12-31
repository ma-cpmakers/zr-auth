<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I riepiloghi del giorno degli assistenti AI nel backoffice finto (A3, #4123, AssistentiRiepiloghiController): `assistenti.riepiloghi.crea`, `.elenca`, `.mostra` e `.voci.crea`. Le regole
 * sono quelle del backoffice: crea e aggiunge il proprietario o l'amministratore (il ruolo si guarda prima del corpo), legge solo la persona a cui il riepilogo è dato (quello di un collega o di un
 * altro workspace è 404 `non_trovato`), le sezioni sono da 1 a 10, una per agente del catalogo, da 1 a 20 righe da 1 a 500 caratteri. Al più una aggiunta per riepilogo: la seconda è 409
 * `aggiunta_gia_fatta` e non cambia niente. La lista è a cursore, dal più recente.
 */
trait Riepiloghi
{
    private const SEZIONI_DEL_RIEPILOGO = 10;

    /** La sezione del riepilogo settimanale del motore: un valore di `agente` accanto a quelli del catalogo, solo nella creazione. */
    private const SETTIMANA = 'settimana';

    private const RIGHE_DEL_RIEPILOGO = 20;

    private const RIGA_DEL_RIEPILOGO = 500;

    private const VOCI_DEI_DATI = 20;

    /** @var array<string, array{id: string, workspace: string, persona: string, data: string, sezioni: list<array<string, mixed>>, aggiunta: ?array{sezioni: list<array<string, mixed>>, creata_il: \Carbon\CarbonImmutable}, creato_il: \Carbon\CarbonImmutable}> i riepiloghi, per id */
    private array $riepiloghi = [];

    /**
     * assistenti.riepiloghi.elenca (AssistentiRiepiloghiController::elenca): i riepiloghi della persona del gettone nel suo workspace, dal più recente. Lo chiamano i tre ruoli.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaRiepiloghi(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);
        $voci = array_values(array_map($this->voceDelRiepilogo(...), array_filter($this->riepiloghi, fn (array $riepilogo) => $riepilogo['workspace'] === $chi['workspace'] && $riepilogo['persona'] === $chi['persona'])));

        return $this->pagina($richiesta, 'assistenti.riepiloghi.elenca', 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id], dalPiuRecente: true);
    }

    /**
     * assistenti.riepiloghi.mostra (AssistentiRiepiloghiController::mostra): un riepilogo della persona del gettone; di un collega, di un altro workspace o che non c'è, 404 `non_trovato`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraRiepilogo(Request $richiesta, string $id): array
    {
        $chi = $this->conWorkspace($richiesta);
        $riepilogo = $this->riepiloghi[strtolower($id)] ?? null;

        if ($riepilogo === null || $riepilogo['workspace'] !== $chi['workspace'] || $riepilogo['persona'] !== $chi['persona']) {
            throw new Problema('non_trovato');
        }

        return [200, ['data' => $this->voceDelRiepilogo($riepilogo)]];
    }

    /**
     * assistenti.riepiloghi.crea (AssistentiRiepiloghiController::crea): nell'ordine del backoffice, il ruolo (proprietario o amministratore, prima del corpo), il corpo (422: `persona_id` di una
     * persona del workspace, `data` `AAAA-MM-GG`, le `sezioni`) e 201 col riepilogo intero e la sua Location. Con `Idempotency-Key` la richiesta si ripete.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRiepilogo(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'assistenti.riepiloghi.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'persona_id' => ['bail', 'required', 'string', function (string $attributo, mixed $valore, Closure $fail) use ($chi) {
                    if (! isset($this->membri[$chi['workspace']][strtolower($valore)])) {
                        $this->testi->dichiara($attributo, 'non_trovato');
                        $fail('validation.exists')->translate();
                    }
                }],
                'data' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
                ...$this->regoleDelleSezioniDelRiepilogo(inCrea: true),
            ]);
            $id = self::id();
            $this->riepiloghi[$id] = [
                'id' => $id,
                'workspace' => $chi['workspace'],
                'persona' => strtolower($campi['persona_id']),
                'data' => $campi['data'],
                'sezioni' => $campi['sezioni'],
                'aggiunta' => null,
                'creato_il' => now()->toImmutable()->startOfMillisecond(),
            ];

            return [201, ['data' => $this->voceDelRiepilogo($this->riepiloghi[$id])], ['Location' => "/v1/assistenti/riepiloghi/{$id}"]];
        });
    }

    /**
     * assistenti.riepiloghi.voci.crea (AssistentiRiepiloghiController::vociCrea): nell'ordine del backoffice, il ruolo, il riepilogo del workspace (404, anche per quello di un altro workspace),
     * il corpo (422), poi la regola dell'unica aggiunta (409 `aggiunta_gia_fatta`, e il riepilogo resta com'era). Risponde 201 con l'aggiunta e, in Location, il riepilogo.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function aggiungiAlRiepilogo(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $id = strtolower($id);

        return $this->conIdempotenza($richiesta, 'assistenti.riepiloghi.voci.crea', $chi, $corpo, function () use ($chi, $corpo, $id) {
            if (($this->riepiloghi[$id]['workspace'] ?? null) !== $chi['workspace']) {
                throw new Problema('non_trovato');
            }

            $campi = $this->testi->validaCorpo($corpo, $this->regoleDelleSezioniDelRiepilogo());

            if ($this->riepiloghi[$id]['aggiunta'] !== null) {
                throw new Problema('aggiunta_gia_fatta');
            }

            $this->riepiloghi[$id]['aggiunta'] = ['sezioni' => $campi['sezioni'], 'creata_il' => now()->toImmutable()->startOfMillisecond()];

            return [201, ['data' => $this->voceDellAggiunta($this->riepiloghi[$id]['aggiunta'])], ['Location' => "/v1/assistenti/riepiloghi/{$id}"]];
        });
    }

    /**
     * Le regole delle `sezioni` di un riepilogo o di un'aggiunta: da 1 a 10, un agente del catalogo per sezione, da 1 a 20 righe da 1 a 500 caratteri senza il carattere nullo. Solo nella creazione
     * (`$inCrea`) l'agente può essere anche `settimana`, e `righe` può essere vuoto — ma presente — se la sezione porta i `dati` (#5427); l'aggiunta ha sempre righe e gli agenti del catalogo.
     *
     * @return array<string, list<mixed>>
     */
    private function regoleDelleSezioniDelRiepilogo(bool $inCrea = false): array
    {
        return [
            'sezioni' => ['bail', 'required', 'array', 'min:1', 'max:'.self::SEZIONI_DEL_RIEPILOGO, 'list'],
            'sezioni.*.agente' => ['bail', 'required', 'string', 'distinct', Rule::in([...self::AGENTI_ASSISTENTI, ...($inCrea ? [self::SETTIMANA] : [])])],
            'sezioni.*.righe' => ['bail', 'present', 'array', ...($inCrea ? ['required_without:sezioni.*.dati'] : ['required']), 'max:'.self::RIGHE_DEL_RIEPILOGO, 'list'],
            'sezioni.*.righe.*' => ['bail', 'required', 'string', 'max:'.self::RIGA_DEL_RIEPILOGO, new SenzaCarattereNullo],
            ...$this->regoleDeiDatiDelRiepilogo(),
        ];
    }

    /**
     * Il campo facoltativo `dati` di una sezione (versione 1), come lo valida il backoffice (AssistentiRiepiloghiController::regoleDeiDati): tutte le chiavi obbligatorie e nessun'altra, gli
     * array anche vuoti ma mai assenti e al più 20 voci, una `versione` che non è la 1 rifiutata, solo id, numeri, date e codici.
     *
     * @return array<string, list<mixed>>
     */
    private function regoleDeiDatiDelRiepilogo(): array
    {
        $dati = 'sezioni.*.dati';
        $conDati = 'required_with:'.$dati;
        $id = ['bail', 'required', 'string', 'regex:/^[0-9a-z]{1,64}\\z/'];
        $conta = ['bail', 'required', 'integer:strict', 'min:0'];
        $lista = fn () => ['bail', 'present_with:'.$dati, 'array', 'list', 'max:'.self::VOCI_DEI_DATI];

        return [
            $dati => ['bail', 'sometimes', 'array', 'min:1'],
            "{$dati}.versione" => ['bail', $conDati, 'integer:strict', Rule::in([1])],
            "{$dati}.soglie" => ['bail', $conDati, 'string', Rule::in(['da_decidere', 'decise'])],
            "{$dati}.parziale" => ['bail', $conDati, 'boolean:strict'],
            "{$dati}.carico" => $lista(),
            "{$dati}.carico.*" => ['bail', 'required', 'array'],
            "{$dati}.carico.*.persona" => $id,
            "{$dati}.carico.*.fatte" => $conta,
            "{$dati}.carico.*.aperte" => $conta,
            "{$dati}.carico.*.in_scadenza" => $conta,
            "{$dati}.carico.*.non_lavorabili" => $conta,
            "{$dati}.carico.*.livello" => ['bail', 'required', 'string', Rule::in(['scarico', 'norma', 'troppo'])],
            "{$dati}.altre_persone" => ['bail', $conDati, 'integer:strict', 'min:0'],
            "{$dati}.avanzamento" => $lista(),
            "{$dati}.avanzamento.*" => ['bail', 'required', 'array'],
            "{$dati}.avanzamento.*.board" => $id,
            "{$dati}.avanzamento.*.fatte" => $conta,
            "{$dati}.avanzamento.*.totale" => $conta,
            "{$dati}.altre_board" => ['bail', $conDati, 'integer:strict', 'min:0'],
            "{$dati}.scadenze" => $lista(),
            "{$dati}.scadenze.*" => ['bail', 'required', 'array'],
            "{$dati}.scadenze.*.scheda" => $id,
            "{$dati}.scadenze.*.data" => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            "{$dati}.altre_scadenze" => ['bail', $conDati, 'integer:strict', 'min:0'],
            "{$dati}.aspettano" => $lista(),
            "{$dati}.aspettano.*" => ['bail', 'required', 'array'],
            "{$dati}.aspettano.*.scheda" => $id,
            "{$dati}.aspettano.*.aspetta_da_giorni" => $conta,
            "{$dati}.aspettano.*.blocca" => $conta,
            "{$dati}.altre_aspettano" => ['bail', $conDati, 'integer:strict', 'min:0'],
        ];
    }

    /**
     * Un riepilogo come lo dà il backoffice (Forme::riepilogo).
     *
     * @param  array<string, mixed>  $riepilogo
     * @return array<string, mixed>
     */
    private function voceDelRiepilogo(array $riepilogo): array
    {
        return [
            'id' => $riepilogo['id'],
            'workspace_id' => $riepilogo['workspace'],
            'persona_id' => $riepilogo['persona'],
            'data' => $riepilogo['data'],
            'sezioni' => $riepilogo['sezioni'],
            'aggiunta' => $riepilogo['aggiunta'] === null ? null : $this->voceDellAggiunta($riepilogo['aggiunta']),
            'creato_il' => self::iso($riepilogo['creato_il']),
        ];
    }

    /**
     * Le voci tardive di un riepilogo come le dà il backoffice (Forme::aggiuntaDelRiepilogo).
     *
     * @param  array<string, mixed>  $aggiunta
     * @return array<string, mixed>
     */
    private function voceDellAggiunta(array $aggiunta): array
    {
        return ['sezioni' => $aggiunta['sezioni'], 'creata_il' => self::iso($aggiunta['creata_il'])];
    }
}
