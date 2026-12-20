<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Gli eventi di un abbonamento esterno nel backoffice finto (#5460, `crm.abbonamenti.eventi.crea`), con le regole di `AbbonamentiController` e
 * `AbbonamentiEventi`: l'effetto cade su un solo acquisto, l'ultimo con `acquistato_il` non dopo il giorno dell'evento (fuso del workspace),
 * e solo su `valido_fino_al`, mai oltre il valore che c'è. Un rinvio dello stesso `riferimento_esterno`, o un evento che non ha effetto (dopo un
 * `terminato`, o prima dell'ultimo applicato), è 200 con `applicato: false`. Un abbonamento che non c'è, o senza una vendita in corso, è 409
 * `abbonamento_sconosciuto`. Il finto non emette gli eventi.
 */
trait CrmAbbonamenti
{
    private const CRM_ABBONAMENTI_TIPI = ['disdetto', 'disdetta_annullata', 'terminato', 'pagamento_fallito'];

    /** Il titolo dell'attività di un pagamento fallito (lang/<lingua>/crm.php del backoffice, `abbonamento_pagamento_fallito`). */
    private const CRM_ABBONAMENTI_TITOLO = [
        'it' => "Pagamento dell'abbonamento non riuscito: contatta il cliente",
        'en' => 'Subscription payment failed: contact the customer',
        'es' => 'Pago de la suscripción fallido: contacta al cliente',
    ];

    /**
     * crm.abbonamenti.eventi.crea (AbbonamentiController::eventiCrea): 201 se l'evento è nuovo e applicato, 200 con `applicato: false` se è un
     * rinvio o non ha effetto.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaEventoAbbonamentoCrm(Request $richiesta, array $corpo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'crm.abbonamenti.eventi.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'abbonamento_esterno' => ['bail', 'required', 'array', 'filled'],
                'abbonamento_esterno.sistema' => ['bail', 'required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/'],
                'abbonamento_esterno.id' => ['bail', 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
                'tipo' => ['bail', 'required', 'string', Rule::in(self::CRM_ABBONAMENTI_TIPI)],
                'evento_il' => ['bail', 'required', 'string', 'date_format:Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z'],
                'riferimento_esterno' => ['bail', 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
                'attivo_fino_al' => ['bail', 'required_if:tipo,disdetto', 'nullable', 'string', 'date_format:Y-m-d', function (string $campo, mixed $valore, Closure $fail) use ($corpo) {
                    if ($valore !== null && ($corpo['tipo'] ?? null) !== 'disdetto') {
                        $this->rifiutaCrm($fail, $campo, Regola::CAMPO_VIETATO, 'validation.prohibited', ['attribute' => $campo]);
                    }
                }],
            ]);

            $sistema = $campi['abbonamento_esterno']['sistema'];
            $id = $campi['abbonamento_esterno']['id'];
            $tipo = $campi['tipo'];
            $quando = CarbonImmutable::parse($campi['evento_il'], 'UTC')->utc()->startOfMillisecond();
            $giorno = $quando->setTimezone(self::CRM_ACQUISTI_FUSO)->format('Y-m-d');

            // Un abbonamento che qui non c'è, di un altro workspace, o un evento prima della prima vendita: lo stesso 409.
            $vendite = array_filter($this->crm['acquisti'], fn (array $acquisto) => $acquisto['workspace'] === $chi['workspace']
                && ($acquisto['abbonamento_sistema'] ?? null) === $sistema && ($acquisto['abbonamento_id'] ?? null) === $id && $acquisto['acquistato_il'] <= $giorno);
            usort($vendite, fn (array $uno, array $altro) => [$altro['acquistato_il'], $altro['id']] <=> [$uno['acquistato_il'], $uno['id']]);
            $acquisto = $vendite[0] ?? throw new Problema('abbonamento_sconosciuto');

            $eventi = array_filter($this->crm['abbonamenti_eventi'] ?? [], fn (array $evento) => $evento['workspace'] === $chi['workspace']
                && $evento['abbonamento_sistema'] === $sistema && $evento['abbonamento_id'] === $id);
            $presente = array_values(array_filter($eventi, fn (array $evento) => $evento['riferimento_esterno'] === $campi['riferimento_esterno']))[0] ?? null;

            if ($presente !== null) {
                return [200, ['data' => $this->voceEventoAbbonamentoCrm($presente, false)], []];
            }

            $applicati = array_values(array_filter($eventi, fn (array $evento) => $evento['applicato']));
            usort($applicati, fn (array $uno, array $altro) => [$altro['evento_il'], $altro['creato_il'], $altro['id']] <=> [$uno['evento_il'], $uno['creato_il'], $uno['id']]);
            $ultimo = $applicati[0] ?? null;
            $valido = $acquisto['valido_fino_al'] === null ? null : substr((string) $acquisto['valido_fino_al'], 0, 10);
            $terminato = array_filter($applicati, fn (array $evento) => $evento['tipo'] === 'terminato') !== [];

            $applicabile = ($tipo === 'pagamento_fallito' || ! $terminato)
                && ($ultimo === null || $quando->greaterThan($ultimo['evento_il']) || ($quando->equalTo($ultimo['evento_il']) && $tipo === 'terminato'));

            $persona = $this->crm['persone'][$acquisto['persona_id']] ?? null;

            // Un pagamento fallito che apre l'attività su un contatto anonimizzato è 409, e non si scrive niente (AttivitaComune::scrivi).
            if ($applicabile && $tipo === 'pagamento_fallito' && $persona !== null && ($persona['anonimizzata_il'] ?? null) !== null) {
                throw new Problema('persona_anonimizzata');
            }

            $nuovo = $valido;

            if ($applicabile) {
                $nuovo = match ($tipo) {
                    'disdetto' => self::accorciaAbbonamentoCrm($valido, $campi['attivo_fino_al']),
                    'terminato' => self::accorciaAbbonamentoCrm($valido, $giorno),
                    'disdetta_annullata' => $this->ripristinaAbbonamentoCrm($acquisto, $valido, $applicati),
                    default => $valido,
                };
            }

            $haMosso = $nuovo !== $valido;

            if ($haMosso) {
                $this->crm['acquisti'][$acquisto['id']]['valido_fino_al'] = $nuovo;
                $this->crm['acquisti'][$acquisto['id']]['aggiornato_il'] = self::adessoCrm();
            }

            $evento = [
                'id' => self::id(), 'workspace' => $chi['workspace'], 'abbonamento_sistema' => $sistema, 'abbonamento_id' => $id,
                'riferimento_esterno' => $campi['riferimento_esterno'], 'tipo' => $tipo, 'evento_il' => $quando, 'acquisto_id' => $acquisto['id'],
                'attivo_fino_al' => $tipo === 'disdetto' ? $campi['attivo_fino_al'] : null, 'ha_mosso' => $haMosso,
                'valido_prima' => $haMosso ? $valido : null, 'valido_dopo' => $haMosso ? $nuovo : null, 'applicato' => $applicabile, 'creato_il' => self::adessoCrm(),
            ];
            $this->crm['abbonamenti_eventi'][$evento['id']] = $evento;

            if ($applicabile && $persona !== null) {
                $this->conseguenzeEventoAbbonamentoCrm($chi, $acquisto, $evento, $persona);
            }

            return [$applicabile ? 201 : 200, ['data' => $this->voceEventoAbbonamentoCrm($evento, $applicabile)], []];
        });
    }

    /** Il più vicino fra il valore che c'è e il giorno dato: un evento accorcia, non allunga mai. */
    private static function accorciaAbbonamentoCrm(?string $valido, string $giorno): string
    {
        return $valido === null || $giorno < $valido ? $giorno : $valido;
    }

    /**
     * Il valore di prima della disdetta, solo se l'ultimo evento applicato che muove è una disdetta di questa vendita che ha mosso e il valore è
     * ancora quello che lei aveva messo (AbbonamentiEventi::ripristina).
     *
     * @param  list<array<string, mixed>>  $applicati dal più recente
     */
    private function ripristinaAbbonamentoCrm(array $acquisto, ?string $valido, array $applicati): ?string
    {
        $ultimo = array_values(array_filter($applicati, fn (array $evento) => in_array($evento['tipo'], ['disdetto', 'disdetta_annullata', 'terminato'], true)))[0] ?? null;

        if ($ultimo === null || $ultimo['tipo'] !== 'disdetto' || ! $ultimo['ha_mosso'] || $ultimo['acquisto_id'] !== $acquisto['id'] || $ultimo['valido_dopo'] !== $valido) {
            return $valido;
        }

        return $ultimo['valido_prima'] === null ? null : substr((string) $ultimo['valido_prima'], 0, 10);
    }

    /** Ciò che un evento applicato lascia: la riga nella cronologia del contatto (in campi, mai un testo) o, per un pagamento fallito, l'attività per il team. */
    private function conseguenzeEventoAbbonamentoCrm(array $chi, array $acquisto, array $evento, array $persona): void
    {
        if ($evento['tipo'] === 'pagamento_fallito') {
            $membri = $this->membri[$chi['workspace']] ?? [];
            $responsabile = $persona['responsabile_id'] ?? null;

            if (! is_string($responsabile) || ! isset($membri[$responsabile])) {
                $responsabile = array_keys(array_filter($membri, fn (mixed $ruolo) => $ruolo === 'proprietario'))[0] ?? null;
            }

            $this->nasceAttivitaCrm(['workspace' => $chi['workspace'], 'persona' => null], [
                'tipo' => 'compito', 'titolo' => self::CRM_ABBONAMENTI_TITOLO[$this->testi->lingua()] ?? self::CRM_ABBONAMENTI_TITOLO['it'], 'note' => null,
                'scadenza' => self::oggiAcquistoCrm(), 'ora' => null, 'fuso_orario' => null, 'persona_id' => $persona['id'], 'fatta' => false,
                ...($responsabile === null ? [] : ['responsabile_id' => $responsabile]),
            ]);

            return;
        }

        $campi = [
            ['campo' => 'acquisto_id', 'dopo' => $acquisto['id']],
            ['campo' => 'evento_il', 'dopo' => $evento['evento_il']->format('Y-m-d\TH:i:s\Z')],
        ];

        if ($evento['tipo'] === 'disdetto') {
            $campi[] = ['campo' => 'attivo_fino_al', 'dopo' => substr((string) $evento['attivo_fino_al'], 0, 10)];
        }

        $this->cambioCrm('persone', $persona['id'], null, 'abbonamento.'.$evento['tipo'], $campi);
    }

    /** @return array<string, mixed> l'evento come lo vede l'API */
    private function voceEventoAbbonamentoCrm(array $evento, bool $applicato): array
    {
        return [
            'id' => $evento['id'], 'tipo' => $evento['tipo'], 'evento_il' => self::iso($evento['evento_il']),
            'abbonamento_esterno' => ['sistema' => $evento['abbonamento_sistema'], 'id' => $evento['abbonamento_id']],
            'riferimento_esterno' => $evento['riferimento_esterno'], 'acquisto_id' => $evento['acquisto_id'], 'applicato' => $applicato,
        ];
    }
}
