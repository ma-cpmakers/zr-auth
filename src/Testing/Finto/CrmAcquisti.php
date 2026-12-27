<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Gli acquisti del CRM nel backoffice finto (CRM-07, #2357): `crm.acquisti.elenca`, `mostra`, `crea`, `modifica`, `consumi.crea` e
 * `consumi.elenca`, con le regole, i pointer e l'ordine di `AcquistiController` del backoffice. Un acquisto è un contatto che compra una
 * voce del catalogo e ne conserva nome, prezzo e condizioni del momento; il pagato si scrive alla creazione, dopo si cambiano il
 * `documento` e l'`inizio_il` (da cui partono la scadenza e il rinnovo). Il primo acquisto di un contatto `lead`, `qualificato` o `perso` lo fa `cliente`, con la sua riga di cronologia. Un consumo
 * porta i crediti di un pacchetto fino a −1 senza mai superarli (409 `crediti_esauriti`), e non si registra su un acquisto scaduto (409
 * `acquisto_scaduto`); un acquisto non si elimina. Lo `stato` non è una colonna: si calcola a ogni risposta. Li chiamano i tre ruoli per leggere e per i consumi; `crea` e `modifica` sono del proprietario e degli amministratori (#2404), un membro è 403 `permesso_negato`.
 * L'`ETag` non è lo stesso valore del backoffice: conta la forma. Il finto non emette gli eventi.
 */
trait CrmAcquisti
{
    /** Gli acquisti per workspace (`zeiras.crm.acquisti_per_workspace`). */
    private const CRM_ACQUISTI_TETTO = 100000;

    /** Il titolo del compito che una vendita collegata a una trattativa lascia al team quando non sa da sola cosa farne (AcquistiController::DA_VERIFICARE, #5302). */
    private const CRM_ACQUISTI_DA_VERIFICARE = 'Vendita da verificare';

    /** Il fuso di un workspace la cui azienda non ne ha scelto uno (Acquisti::FUSO). */
    private const CRM_ACQUISTI_FUSO = 'Europe/Rome';

    private const CRM_ACQUISTI_METODI = ['carta', 'contanti', 'bonifico', 'satispay', 'paypal', 'da_pagare'];

    private const CRM_ACQUISTI_DOCUMENTI = ['da_fare', 'ricevuta_fatta', 'fattura_fatta'];

    private const CRM_ACQUISTI_STATI = ['attivo', 'esaurito', 'scaduto'];

    /** Il credito più basso che un pacchetto può toccare (`zeiras.crm.credito_minimo_del_pacchetto`): un consumo non porta i disponibili sotto. */
    private const CRM_ACQUISTI_CREDITO_MINIMO = -1;

    private const CRM_ACQUISTI_ORDINI = ['-acquistato_il', 'acquistato_il', 'valido_fino_al', '-valido_fino_al'];

    /** Quanti mesi dura un periodo di rinnovo (Acquisti::MESI_DEL_RINNOVO). */
    private const CRM_ACQUISTI_MESI_DEL_RINNOVO = ['mensile' => 1, 'trimestrale' => 3, 'semestrale' => 6, 'annuale' => 12];

    private const CRM_ACQUISTI_IMPORTO = 1_000_000_000_000;

    /** Le valute in cui si vende (Valute::AMMESSE): a queste si somma la valuta del CRM del workspace. */
    private const CRM_ACQUISTI_VALUTE = ['EUR', 'MXN', 'ARS', 'COP', 'CLP', 'PEN', 'USD'];

    private const CRM_CONSUMO_NOTA = 500;

    /** Gli stati di un consumo (Consumo::STATI, #2656): quello a mano nasce `usato`. */
    private const CRM_CONSUMO_STATI = ['prenotato', 'usato', 'restituito'];

    private const CRM_CONSUMO_QUANTITA = 100;

    /**
     * crm.acquisti.crea (AcquistiController::crea): 201 con l'acquisto, `Location` ed `ETag`. Prima il corpo, poi il tetto (409
     * `limite_raggiunto`), il contatto (422 se non c'è, 409 se è anonimizzato) e la voce (422 se non c'è o non è `attiva`), le date e il pagato,
     * tutti insieme sul pointer del campo. La voce e il prezzo si copiano; la scadenza e il rinnovo si calcolano dalla voce.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaAcquistoCrm(Request $richiesta, array $corpo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'crm.acquisti.crea', $chi, $corpo, function () use ($chi, $corpo) {
            // Un paese vuoto o di soli spazi è fuori forma, come nel backoffice (#5780): il finto non converte le stringhe vuote in `null`, ma la regola `in` le salterebbe.
            if (is_string($corpo['paese_acquirente'] ?? null) && trim($corpo['paese_acquirente']) === '') {
                throw $this->erroreCrm('paese_acquirente', 'validation.in', Regola::VALORE_NON_AMMESSO, ['attribute' => 'paese_acquirente']);
            }

            $campi = $this->testi->validaCorpo($corpo, $this->regoleDellAcquistoCrm($chi['workspace'], $corpo) + $this->regoleDellImpostaCrm($this->valutaDellAcquistoCrm($chi['workspace'], $corpo)) + $this->regoleDelRiferimentoEsternoCrm() + $this->regoleDelRiferimentoEsternoCrm('abbonamento_esterno'));
            $riferimento = $campi['riferimento_esterno'] ?? null;
            // `imposta: null` e `paese_acquirente: null` sono «non lo sappiamo», come assenti (#5462, #5780): lo stesso rinvio con o senza non cambia l'impronta.
            $mandato = array_filter($corpo, fn (mixed $valore, string|int $chiave) => ! in_array($chiave, ['imposta', 'paese_acquirente'], true) || $valore !== null, ARRAY_FILTER_USE_BOTH);
            $impronta = $riferimento === null ? null : self::improntaCrm($mandato);

            // Come il backoffice (#5357): prima del tetto, un rinvio identico rende la vendita com'è adesso (200, niente scritto, senza Location); uno diverso è 409 con `acquisto_id`.
            if ($riferimento !== null && ($presente = $this->rinvioCrm($chi['workspace'], 'acquisto', $riferimento, (string) $impronta, fn (string $risorsa) => isset($this->crm['acquisti'][$risorsa]), 'acquisto_id')) !== null) {
                $voce = $this->voceAcquistoCrm($this->crm['acquisti'][$presente]);

                return [200, ['data' => $voce], ['ETag' => self::etagCrm($voce)]];
            }

            if (count($this->righeCrm('acquisti', $chi['workspace'])) >= self::CRM_ACQUISTI_TETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRM_ACQUISTI_TETTO], limite: 'acquisti_per_workspace');
            }

            $persona = $this->crm['persone'][strtolower((string) $campi['persona_id'])] ?? null;

            if ($persona === null || $persona['workspace'] !== $chi['workspace']) {
                throw $this->erroreCrm('persona_id', 'validation.exists', Regola::NON_TROVATO, ['attribute' => $this->testi->nome('persona_id')]);
            }

            if ($persona['anonimizzata_il'] !== null) {
                throw new Problema('persona_anonimizzata');
            }

            $voce = $this->crm['catalogo'][strtolower((string) $campi['voce_id'])] ?? null;
            $voce = $voce !== null && $voce['workspace'] === $chi['workspace'] ? $voce : null;
            $delMercato = $this->prezzoDelMercatoDellAcquistoCrm($chi['workspace'], $campi);
            $valuta = $delMercato['valuta'] ?? $this->valutaDellAcquistoCrm($chi['workspace'], $campi);
            // Il finto non ha chiavi di servizio: con una persona un id che non si risolve è sempre 422 (T4.2), e l'avviso `avvisi` (`trattativa_non_trovata`) non compare mai.
            $trattativa = isset($campi['trattativa_id']) ? $this->trattativaDellAcquistoCrm($chi['workspace'], (string) $campi['trattativa_id']) : null;
            [$prezzo, $origine] = $this->controllaAcquistoCrm($campi, $persona['archiviata_il'] !== null, $voce, $valuta, $chi['workspace'], $delMercato, isset($campi['trattativa_id']) && $trattativa === null);

            $primo = array_filter($this->crm['acquisti'], fn (array $acquisto) => $acquisto['persona_id'] === $persona['id']) === [];
            $id = self::id();
            $ora = self::adessoCrm();
            $giorno = (string) $campi['acquistato_il'];
            $inizio = (string) ($campi['inizio_il'] ?? $giorno);
            $this->crm['acquisti'][$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'persona_id' => $persona['id'],
                'voce_id' => $voce['id'], 'preventivo_id' => null, 'trattativa_id' => $trattativa['id'] ?? null,
                'mercato_id' => isset($campi['mercato_id']) ? strtolower((string) $campi['mercato_id']) : ($persona['mercato_id'] ?? $this->mercatoPredefinitoCrm($chi['workspace'])),
                'valuta' => $valuta, 'voce_tipo' => $voce['tipo'], 'voce_nome' => $voce['nome'], 'voce_durata_minuti' => $voce['durata_minuti'],
                'voce_unita_incluse' => $voce['unita_incluse'], 'voce_etichetta_unita' => $voce['etichetta_unita'], 'voce_validita_mesi' => $voce['validita_mesi'],
                'voce_rinnovo' => $voce['rinnovo'], 'prezzo_importo' => $prezzo, 'prezzo_origine' => $origine,
                'acquistato_il' => $giorno, 'inizio_il' => $inizio, 'pagato_importo' => (int) ($campi['pagato']['importo'] ?? 0), 'metodo_pagamento' => $campi['metodo_pagamento'],
                'documento' => $campi['documento'] ?? 'da_fare',
                'abbonamento_sistema' => $campi['abbonamento_esterno']['sistema'] ?? null, 'abbonamento_id' => $campi['abbonamento_esterno']['id'] ?? null,
                'imposta_importo' => $campi['imposta']['importo'] ?? null, 'imposta_valuta' => isset($campi['imposta']) ? $campi['imposta']['valuta'] : null,
                'paese_acquirente' => $campi['paese_acquirente'] ?? null,
                'valido_fino_al' => $voce['validita_mesi'] === null ? null : self::dopoMesiAcquistoCrm($inizio, $voce['validita_mesi']),
                'rinnovo_il' => $voce['rinnovo'] === null ? null : self::dopoMesiAcquistoCrm($inizio, self::CRM_ACQUISTI_MESI_DEL_RINNOVO[$voce['rinnovo']]),
                'crediti_totali' => $voce['tipo'] === 'pacchetto' ? $voce['unita_incluse'] : null, 'crediti_usati' => 0, 'crediti_prenotati' => 0,
                'creato_il' => $ora, 'aggiornato_il' => $ora, 'creato_da' => $chi['persona'],
            ];

            // Il piano nasce con l'acquisto (CRM-08): le rate date, o la rata unica del prezzo con il pagato come primo pagamento. Un errore
            // del piano annulla anche l'acquisto.
            try {
                if (isset($campi['rate'])) {
                    $this->scriviIlPianoCrm($this->crm['acquisti'][$id], $campi['rate']);
                } else {
                    $this->creaLaRataUnicaCrm($this->crm['acquisti'][$id], $chi['persona']);
                }
            } catch (Problema $problema) {
                unset($this->crm['acquisti'][$id]);

                throw $problema;
            }

            // Con una validità l'acquisto ha la sua scadenza «Fine abbonamento / validità» (#2568).
            $this->nasceLaScadenzaDiUnAcquistoCrm($this->crm['acquisti'][$id], $persona, $chi['persona']);

            // Ciò che la vendita fa alla trattativa che porta (#5302), nella stessa scrittura; poi il contatto com'è dopo una eventuale vittoria.
            if ($trattativa !== null) {
                $this->lasciaLaTrattativaCrm($chi, $trattativa, $campi, $voce, $prezzo);
                $persona = $this->crm['persone'][$persona['id']];
            }

            // Il primo acquisto fa «cliente» il contatto (D10): la cronologia è quella di una modifica a mano. Dal secondo non cambia più.
            if ($primo && in_array($persona['stato'], ['lead', 'qualificato', 'perso'], true)) {
                $this->applicaPersona($persona['id'], ['stato' => 'cliente'], $chi['persona']);
            }

            if ($riferimento !== null) {
                $this->crm['riferimenti_esterni'][$this->chiaveRiferimentoCrm($chi['workspace'], 'acquisto', $riferimento)] = ['risorsa' => $id, 'impronta' => $impronta];
            }

            $acquisto = $this->voceAcquistoCrm($this->crm['acquisti'][$id]);

            return [201, ['data' => $acquisto], ['Location' => "/v1/crm/acquisti/{$id}", 'ETag' => self::etagCrm($acquisto)]];
        });
    }

    /**
     * crm.acquisti.modifica (AcquistiController::modifica): JSON Merge Patch del `documento` e dell'`inizio_il` (che ricalcola la scadenza e il
     * rinnovo dalla copia della voce), con `If-Match` letto prima del corpo (412 sulla versione vecchia). Ogni altro campo che l'acquisto ha è
     * 422 `campo_vietato`, uno che non ha `campo_estraneo`. Un valore uguale a quello di adesso non scrive.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaAcquistoCrm(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->rigaCrm('acquisti', $chi['workspace'], $id);
        $this->pretendiLaVersioneCrm($richiesta, $this->voceAcquistoCrm($riga));
        $vietati = ['id', 'persona_id', 'voce_id', 'mercato_id', 'valuta', 'preventivo_id', 'trattativa_id', 'voce', 'prezzo', 'acquistato_il', 'pagato', 'metodo_pagamento', 'valido_fino_al', 'rinnovo_il', 'crediti', 'stato', 'creato_il', 'aggiornato_il', 'creato_da', 'riferimento_esterno', 'abbonamento_esterno', 'paese_acquirente'];
        $campi = $this->modificaCrm($corpo, [
            'documento' => ['bail', 'filled', 'string', Rule::in(self::CRM_ACQUISTI_DOCUMENTI)],
            'inizio_il' => ['bail', 'filled', 'string', 'date_format:Y-m-d'],
        ] + $this->regoleDellImpostaCrm($this->valutaDellaRiga($riga)) + array_fill_keys($vietati, ['missing']));
        $nuovi = isset($campi['documento']) ? ['documento' => $campi['documento']] : [];

        // L'imposta (#5462): `null` la toglie, un valore la scrive.
        if (array_key_exists('imposta', $campi)) {
            $nuovi += ['imposta_importo' => $campi['imposta']['importo'] ?? null, 'imposta_valuta' => $campi['imposta'] === null ? null : $campi['imposta']['valuta']];
        }

        if (isset($campi['inizio_il']) && $campi['inizio_il'] !== ($riga['inizio_il'] ?? $riga['acquistato_il'])) {
            $inizio = (string) $campi['inizio_il'];
            $nuovi += [
                'inizio_il' => $inizio,
                'valido_fino_al' => $riga['voce_validita_mesi'] === null ? null : self::dopoMesiAcquistoCrm($inizio, $riga['voce_validita_mesi']),
                'rinnovo_il' => $riga['voce_rinnovo'] === null ? null : self::dopoMesiAcquistoCrm($inizio, self::CRM_ACQUISTI_MESI_DEL_RINNOVO[$riga['voce_rinnovo']]),
            ];
        }

        $this->salvaCrm('acquisti', $riga['id'], $nuovi);
        $this->spostaLaScadenzaDiUnAcquistoCrm($this->crm['acquisti'][$riga['id']]);
        $acquisto = $this->voceAcquistoCrm($this->crm['acquisti'][$riga['id']]);

        return [200, ['data' => $acquisto], ['ETag' => self::etagCrm($acquisto)]];
    }

    /**
     * crm.acquisti.elenca (AcquistiController::elenca): gli acquisti a cursore. Filtri `persona_id`, `voce_id`, `paese_acquirente` (#5780), `id` (al più 100), `stato` (a
     * virgole); `ordina` per `acquistato_il` (di partenza decrescente) o `valido_fino_al`, con `-`; a parità decide l'id nello stesso verso; i
     * senza scadenza vanno in fondo in entrambi i versi. `q` è vietato. Con `totale=true` anche quanti sono.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaAcquistiCrm(Request $richiesta): array
    {
        $chi = $this->conCrm($richiesta);
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'persona_id' => ['bail', 'sometimes', 'string', 'ulid'],
            'voce_id' => ['bail', 'sometimes', 'string', 'ulid'],
            'id' => $this->regolaDelFiltroPerId(),
            'paese_acquirente' => ['bail', 'sometimes', 'string', Rule::in(self::PAESI)],
            'stato' => $this->regolaDelleVociCrm('stato', self::CRM_ACQUISTI_STATI),
            'ordina' => ['bail', 'sometimes', 'string', Rule::in(self::CRM_ACQUISTI_ORDINI)],
            'totale' => ['sometimes', 'string', Rule::in(['true', 'false'])],
            'q' => ['prohibited'],
        ]);
        $stati = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($query['stato'] ?? ''))), fn (string $voce) => $voce !== '')));
        $persona = isset($query['persona_id']) ? strtolower($query['persona_id']) : null;
        $voce = isset($query['voce_id']) ? strtolower($query['voce_id']) : null;
        $paese = $query['paese_acquirente'] ?? null;
        $ids = self::idDelFiltroCrm($query['id'] ?? null);
        $ordina = (string) ($query['ordina'] ?? self::CRM_ACQUISTI_ORDINI[0]);
        $oggi = self::oggiAcquistoCrm();
        $righe = array_values(array_filter(
            $this->righeCrm('acquisti', $chi['workspace']),
            fn (array $riga) => ($persona === null || $riga['persona_id'] === $persona) && ($voce === null || $riga['voce_id'] === $voce)
                && ($paese === null || ($riga['paese_acquirente'] ?? null) === $paese) && ($ids === [] || in_array($riga['id'], $ids, true)) && ($stati === [] || in_array(self::statoAcquistoCrm($riga, $oggi), $stati, true)),
        ));
        $campo = ltrim($ordina, '-');
        $verso = str_starts_with($ordina, '-') ? -1 : 1;
        $lista = 'crm.acquisti.elenca:'.substr(hash('sha256', json_encode([$ordina, $persona, $voce, $stati, $ids, $paese], JSON_THROW_ON_ERROR)), 0, 16);
        $ordine = function (array $una, array $altra) use ($campo, $verso): int {
            $a = $una[$campo];
            $b = $altra[$campo];

            if (($a === null) !== ($b === null)) {
                return $a === null ? 1 : -1;
            }

            $ordine = $a === null ? 0 : $verso * (strcmp($a, $b) <=> 0);

            return $ordine !== 0 ? $ordine : $verso * (strcmp($una['id'], $altra['id']) <=> 0);
        };
        $risposta = $this->paginaCrm($richiesta, $lista, $righe, $ordine, fn (array $riga) => $this->voceAcquistoCrm($riga));

        if (($query['totale'] ?? null) === 'true') {
            $risposta[1]['totale'] = count($righe);
        }

        return $risposta;
    }

    /**
     * crm.acquisti.riepilogo.mostra (AcquistiController::riepilogoMostra, #5387): le vendite per coppia di mercato e valuta, mai sommate fra
     * valute. `mercato_id` (di un mercato del workspace: uno che non c'è è 422 `non_trovato` sul parametro), `dal` e `al` (giorni, estremi compresi,
     * sulla data della vendita; `al` non prima di `dal`); ogni altro parametro è 422 `campo_estraneo`. In ordine di valuta, poi di mercato, i
     * senza mercato per ultimi. `incassato` è il pagato dell'acquisto, `da_incassare` il residuo per acquisto con un prezzo (mai sotto zero),
     * `scaduto` il residuo delle rate scadute degli acquisti del periodo.
     *
     * @return array{int, array<string, mixed>}
     */
    private function riepilogoAcquistiCrm(Request $richiesta): array
    {
        $chi = $this->conCrm($richiesta);
        $query = self::query($richiesta);
        $regole = [
            'mercato_id' => ['bail', 'sometimes', 'filled', 'string', 'max:64', function (string $attributo, mixed $valore, Closure $fail) use ($chi) {
                if (! $this->mercatoEsisteCrm($chi['workspace'], strtolower((string) $valore))) {
                    $this->rifiutaCrm($fail, $attributo, Regola::NON_TROVATO, 'regole.mercato_non_esiste');
                }
            }],
            'dal' => ['bail', 'sometimes', 'string', 'date_format:Y-m-d'],
            'al' => ['bail', 'sometimes', 'string', 'date_format:Y-m-d', ...(isset($query['dal']) ? ['after_or_equal:dal'] : [])],
        ];
        $estranei = array_diff(array_map('strval', array_keys($query)), array_keys($regole));
        $this->testi->validaQuery($query, $regole + array_fill_keys($estranei, [function (string $attributo, mixed $valore, Closure $fail) {
            $this->rifiutaCrm($fail, $attributo, Regola::CAMPO_ESTRANEO, 'validation.prohibited', ['attribute' => $attributo]);
        }]));
        $mercato = isset($query['mercato_id']) ? strtolower((string) $query['mercato_id']) : null;
        $oggi = self::oggiAcquistoCrm();
        $acquisti = array_filter($this->righeCrm('acquisti', $chi['workspace']), fn (array $riga) => ($mercato === null || ($riga['mercato_id'] ?? null) === $mercato)
            && (! isset($query['dal']) || $riga['acquistato_il'] >= $query['dal']) && (! isset($query['al']) || $riga['acquistato_il'] <= $query['al']));
        $righe = [];
        $chiave = fn (array $acquisto): string => ($acquisto['mercato_id'] ?? '').'|'.$this->valutaDellaRiga($acquisto);

        foreach ($acquisti as $acquisto) {
            $codice = $this->valutaDellaRiga($acquisto);
            $riga = &$righe[$chiave($acquisto)];
            $riga ??= ['mercato_id' => $acquisto['mercato_id'] ?? null, 'valuta' => $codice, 'vendite' => 0, 'venduto' => 0, 'incassato' => 0, 'da_incassare' => 0, 'scaduto' => 0];
            $riga['vendite']++;
            $riga['venduto'] += (int) $acquisto['prezzo_importo'];
            $riga['incassato'] += (int) $acquisto['pagato_importo'];
            $riga['da_incassare'] += max(0, (int) $acquisto['prezzo_importo'] - (int) $acquisto['pagato_importo']);
            unset($riga);
        }

        foreach ($this->righeCrm('rate', $chi['workspace']) as $rata) {
            $acquisto = $acquisti[$rata['acquisto_id']] ?? null;

            if ($acquisto !== null && self::statoRataCrm($rata, $oggi) === 'scaduta') {
                $righe[$chiave($acquisto)]['scaduto'] += self::residuoRataCrm($rata);
            }
        }

        usort($righe, fn (array $a, array $b) => [$a['valuta'], $a['mercato_id'] === null ? 1 : 0, (string) $a['mercato_id']] <=> [$b['valuta'], $b['mercato_id'] === null ? 1 : 0, (string) $b['mercato_id']]);

        return [200, ['data' => ['per_mercato' => array_map(fn (array $riga) => [
            'mercato_id' => $riga['mercato_id'],
            'valuta' => $riga['valuta'],
            'vendite' => $riga['vendite'],
            'venduto' => ['importo' => $riga['venduto'], 'valuta' => $riga['valuta']],
            'incassato' => ['importo' => $riga['incassato'], 'valuta' => $riga['valuta']],
            'da_incassare' => ['importo' => $riga['da_incassare'], 'valuta' => $riga['valuta']],
            'scaduto' => ['importo' => $riga['scaduto'], 'valuta' => $riga['valuta']],
        ], $righe)]]];
    }

    /**
     * crm.acquisti.consumi.crea (AcquistiController::consumiCrea): 201 con il solo consumo, senza `Location`. `quantita` (1-100, di partenza 1),
     * `svolto_il` (di partenza adesso, non nel futuro) e `nota` (al più 500). Un acquisto senza crediti (servizio, prodotto) è 422; uno
     * scaduto è 409 `acquisto_scaduto`; un pacchetto che dopo il consumo scenderebbe sotto −1 è 409 `crediti_esauriti` coi `disponibili` (a credito zero passa). L'abbonamento
     * si consuma senza tetto.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaConsumoCrm(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conCrm($richiesta);
        $riga = $this->rigaCrm('acquisti', $chi['workspace'], $id);

        return $this->conIdempotenza($richiesta, 'crm.acquisti.consumi.crea', $chi, $corpo, function () use ($chi, $corpo, $riga) {
            $campi = $this->testi->validaCorpo($corpo, [
                'quantita' => ['bail', 'sometimes', 'integer:strict', 'between:1,'.self::CRM_CONSUMO_QUANTITA],
                'svolto_il' => ['bail', 'sometimes', 'string', $this->regolaDellaSvolta()],
                'nota' => ['bail', 'sometimes', 'nullable', 'string', 'max:'.self::CRM_CONSUMO_NOTA, new SenzaCarattereNullo],
            ]);
            $quantita = (int) ($campi['quantita'] ?? 1);

            // La nota è testo libero: su un contatto anonimizzato non si scrive (409, come per le note e le attività).
            if (($this->crm['persone'][$riga['persona_id']]['anonimizzata_il'] ?? null) !== null) {
                throw new Problema('persona_anonimizzata');
            }

            if (! in_array($riga['voce_tipo'], ['pacchetto', 'abbonamento'], true)) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.acquisto_senza_crediti'), 'regola' => Regola::NON_VALIDA, 'pointer' => '#']]);
            }

            if (self::statoAcquistoCrm($riga, self::oggiAcquistoCrm()) === 'scaduto') {
                throw new Problema('acquisto_scaduto');
            }

            // Un pacchetto si consuma anche a credito zero, fino al credito minimo (−1, `zeiras.crm.credito_minimo_del_pacchetto`): il cliente è da pagare (#2399).
            if ($riga['voce_tipo'] === 'pacchetto' && self::disponibiliAcquistoCrm($riga) - $quantita < self::CRM_ACQUISTI_CREDITO_MINIMO) {
                throw new Problema('crediti_esauriti', estensioni: ['disponibili' => self::disponibiliAcquistoCrm($riga)]);
            }

            $consumo = [
                'id' => self::id(), 'workspace' => $chi['workspace'], 'acquisto_id' => $riga['id'], 'quantita' => $quantita,
                'svolto_il' => isset($campi['svolto_il']) ? self::istanteCrm($campi['svolto_il']) : self::adessoCrm(),
                'origine' => 'manuale', 'stato' => 'usato', 'prenotazione_id' => null, 'nota' => $campi['nota'] ?? null, 'creato_da' => $chi['persona'], 'creato_il' => self::adessoCrm(),
            ];
            $this->crm['consumi'][$consumo['id']] = $consumo;
            $this->salvaCrm('acquisti', $riga['id'], ['crediti_usati' => $riga['crediti_usati'] + $quantita]);

            return [201, ['data' => $this->voceConsumoCrm($consumo)], []];
        });
    }

    /**
     * crm.acquisti.consumi.elenca: i consumi di un acquisto dal più recente (`svolto_il`, poi `id`, decrescenti), a cursore; `stato=` ne tiene uno solo
     * (`prenotato`, `usato`, `restituito`; un altro valore è 422). Il finto non modella Bookings: ogni consumo è `usato` e senza prenotazione (#2656).
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaConsumiCrm(Request $richiesta, string $id): array
    {
        $chi = $this->conCrm($richiesta);
        $riga = $this->rigaCrm('acquisti', $chi['workspace'], $id);
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'stato' => ['bail', 'sometimes', 'string', Rule::in(self::CRM_CONSUMO_STATI)],
        ]);
        $righe = array_values(array_filter($this->crm['consumi'], fn (array $consumo) => $consumo['acquisto_id'] === $riga['id']
            && (! isset($query['stato']) || ($consumo['stato'] ?? 'usato') === $query['stato'])));

        return $this->paginaCrm(
            $richiesta,
            "crm.acquisti.consumi.elenca:{$riga['id']}",
            $righe,
            fn (array $uno, array $altro) => [self::iso($altro['svolto_il']), $altro['id']] <=> [self::iso($uno['svolto_il']), $uno['id']],
            fn (array $consumo) => $this->voceConsumoCrm($consumo),
        );
    }

    /**
     * Lo schema Acquisto (Forme::acquisto): la copia della voce e del prezzo del momento, il pagato nella valuta del CRM di adesso, i crediti
     * (null per chi non ne ha) e lo `stato` di oggi.
     *
     * @return array<string, mixed>
     */
    private function voceAcquistoCrm(array $riga): array
    {
        $valuta = $this->valutaDellaRiga($riga);

        return [
            'id' => $riga['id'],
            'persona_id' => $riga['persona_id'],
            'voce_id' => $riga['voce_id'],
            'preventivo_id' => $riga['preventivo_id'] ?? null,
            'trattativa_id' => $riga['trattativa_id'] ?? null,
            'mercato_id' => $riga['mercato_id'] ?? null,
            'voce' => [
                'nome' => $riga['voce_nome'],
                'tipo' => $riga['voce_tipo'],
                'durata_minuti' => $riga['voce_durata_minuti'],
                'unita_incluse' => $riga['voce_unita_incluse'],
                'etichetta_unita' => $riga['voce_etichetta_unita'],
                'validita_mesi' => $riga['voce_validita_mesi'],
                'rinnovo' => $riga['voce_rinnovo'],
            ],
            'prezzo' => $riga['prezzo_importo'] === null ? null : ['importo' => $riga['prezzo_importo'], 'valuta' => $valuta],
            'prezzo_origine' => $riga['prezzo_origine'] ?? null,
            'acquistato_il' => $riga['acquistato_il'],
            'inizio_il' => $riga['inizio_il'] ?? $riga['acquistato_il'],
            'pagato' => ['importo' => $riga['pagato_importo'], 'valuta' => $valuta],
            'imposta' => ($riga['imposta_importo'] ?? null) === null ? null : ['importo' => $riga['imposta_importo'], 'valuta' => $riga['imposta_valuta']],
            'paese_acquirente' => $riga['paese_acquirente'] ?? null,
            'metodo_pagamento' => $riga['metodo_pagamento'],
            'documento' => $riga['documento'],
            'fattura' => $this->voceFatturaCrm('acquisto_id', $riga['id']),
            'valido_fino_al' => $riga['valido_fino_al'],
            'rinnovo_il' => $riga['rinnovo_il'],
            'crediti' => self::creditiAcquistoCrm($riga),
            'stato' => self::statoAcquistoCrm($riga, self::oggiAcquistoCrm()),
            'riferimento_esterno' => $this->riferimentoEsternoCrm('acquisto', $riga['id']),
            'abbonamento_esterno' => ($riga['abbonamento_id'] ?? null) === null ? null : ['sistema' => $riga['abbonamento_sistema'], 'id' => $riga['abbonamento_id']],
            'creato_il' => self::iso($riga['creato_il']),
            'aggiornato_il' => self::iso($riga['aggiornato_il']),
            'creato_da' => $riga['creato_da'],
        ];
    }

    /**
     * Lo schema Consumo (Forme::consumo).
     *
     * @return array<string, mixed>
     */
    private function voceConsumoCrm(array $consumo): array
    {
        return [
            'id' => $consumo['id'],
            'acquisto_id' => $consumo['acquisto_id'],
            'quantita' => $consumo['quantita'],
            'svolto_il' => self::iso($consumo['svolto_il']),
            'origine' => $consumo['origine'],
            'stato' => $consumo['stato'] ?? 'usato',
            'prenotazione_id' => $consumo['prenotazione_id'] ?? null,
            'nota' => $consumo['nota'],
            'creato_da' => $consumo['creato_da'],
            'creato_il' => self::iso($consumo['creato_il']),
        ];
    }

    /**
     * Le valute di una vendita (Valute::AMMESSE + quella del CRM del workspace).
     *
     * @return list<string>
     */
    private function valuteDellAcquistoCrm(string $workspace): array
    {
        return array_values(array_unique([...self::CRM_ACQUISTI_VALUTE, $this->valutaCrm($workspace)]));
    }

    /** La valuta di un acquisto che nasce (AcquistiController::valutaDelCorpo): la sua `valuta`, o quella del `prezzo`, o quella del workspace. */
    private function valutaDellAcquistoCrm(string $workspace, array $corpo): string
    {
        foreach ([$corpo['valuta'] ?? null, $corpo['prezzo']['valuta'] ?? null] as $valuta) {
            if (is_string($valuta) && $valuta !== '') {
                return $valuta;
            }
        }

        return $this->valutaCrm($workspace);
    }

    /**
     * L'imposta pagata dal cliente (#5462): `{importo, valuta}` facoltativa, nella valuta dell'acquisto (la stessa del `prezzo` e del `pagato`); `null` è «non la sappiamo» (alla nascita come
     * assente, nella modifica la toglie); un oggetto vuoto o a metà è 422.
     *
     * @return array<string, mixed>
     */
    private function regoleDellImpostaCrm(string $valutaDellAcquisto): array
    {
        return [
            'imposta' => ['bail', 'sometimes', 'nullable', 'array', function (string $campo, mixed $imposta, Closure $fail) {
                if ($imposta === []) {
                    $this->rifiutaCrm($fail, $campo, Regola::OBBLIGATORIO, 'validation.required', ['attribute' => $campo]);
                }
            }],
            'imposta.importo' => ['bail', 'required_with:imposta', 'integer:strict', 'between:0,'.self::CRM_ACQUISTI_IMPORTO],
            'imposta.valuta' => ['bail', 'required_with:imposta', 'string', function (string $campo, mixed $valuta, Closure $fail) use ($valutaDellAcquisto) {
                if ($valuta !== $valutaDellAcquisto) {
                    $this->rifiutaCrm($fail, $campo, Regola::VALORE_NON_AMMESSO, 'regole.valuta_dell_acquisto', ['valuta' => $valutaDellAcquisto]);
                }
            }],
        ];
    }

    /**
     * Il prezzo che il mercato di una vendita ha per la sua voce (Acquisti::prezzoDelMercato, #5524, P5 di #5299): l'importo del prezzo vivo e la
     * valuta del mercato, mai convertiti; null se non vale. Non vale con un `prezzo` nel corpo (vince sempre), con una `valuta` che non è quella
     * del mercato, per un mercato archiviato o senza prezzo per la voce. Il mercato è quello del corpo, poi quello del contatto, poi il predefinito.
     * Gira anche sul corpo non ancora validato, quindi non si fida di nessun tipo.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{importo: int, valuta: string}|null
     */
    private function prezzoDelMercatoDellAcquistoCrm(string $workspace, array $corpo): ?array
    {
        $voce = $corpo['voce_id'] ?? null;
        $persona = $corpo['persona_id'] ?? null;

        if (isset($corpo['prezzo']) || ! is_string($voce) || ! is_string($persona)) {
            return null;
        }

        $mercatoDelCorpo = $corpo['mercato_id'] ?? null;
        $contatto = $this->crm['persone'][strtolower($persona)] ?? null;
        $mercato = is_string($mercatoDelCorpo)
            ? strtolower($mercatoDelCorpo)
            : (($contatto !== null && $contatto['workspace'] === $workspace ? $contatto['mercato_id'] ?? null : null) ?? $this->mercatoPredefinitoCrm($workspace));
        $riga = $mercato === null ? null : ($this->crm['mercati'][$mercato] ?? null);

        if ($riga === null || $riga['workspace'] !== $workspace || $riga['archiviata_il'] !== null) {
            return null;
        }

        if (isset($corpo['valuta']) && $corpo['valuta'] !== $riga['valuta']) {
            return null;
        }

        $prezzo = $this->prezzoDelMercatoCrm(strtolower($voce), $mercato);

        return $prezzo === null ? null : ['importo' => $prezzo['importo'], 'valuta' => $riga['valuta']];
    }

    /**
     * Le regole dei campi di un acquisto che nasce. Il pagato, il prezzo e le rate sono `{importo, valuta}` nella valuta dell'acquisto (la sua
     * `valuta`, o quella del `prezzo`, o quella del CRM); i controlli che vogliono la voce, il contatto e il giorno di oggi si fanno dopo
     * (`controllaAcquistoCrm`).
     *
     * @param  array<string, mixed>  $corpo
     * @return array<string, mixed>
     */
    private function regoleDellAcquistoCrm(string $workspace, array $corpo): array
    {
        $ammesse = $this->valuteDellAcquistoCrm($workspace);
        $dellAcquisto = $this->prezzoDelMercatoDellAcquistoCrm($workspace, $corpo)['valuta'] ?? $this->valutaDellAcquistoCrm($workspace, $corpo);

        return [
            'persona_id' => ['bail', 'required', 'string', 'max:64'],
            'voce_id' => ['bail', 'required', 'string', 'max:64'],
            'mercato_id' => $this->regolaDelMercatoCrm($workspace),
            'acquistato_il' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'inizio_il' => ['bail', 'sometimes', 'string', 'date_format:Y-m-d'],
            // Il paese dell'acquirente (#5780): ISO 3166-1 alpha-2 in maiuscolo, facoltativo e solo informativo; `null` è «non lo sappiamo», come assente.
            'paese_acquirente' => ['bail', 'sometimes', 'nullable', 'string', Rule::in(self::PAESI)],
            'pagato' => ['bail', 'sometimes', 'array', 'prohibits:rate', function (string $campo, mixed $pagato, Closure $fail) {
                if ($pagato === []) {
                    $this->rifiutaCrm($fail, $campo, Regola::OBBLIGATORIO, 'validation.required', ['attribute' => $campo]);
                }
            }],
            'pagato.importo' => ['bail', 'required_with:pagato', 'integer:strict', 'between:0,'.self::CRM_ACQUISTI_IMPORTO],
            'pagato.valuta' => ['bail', 'required_with:pagato', 'string', function (string $campo, mixed $valuta, Closure $fail) use ($dellAcquisto) {
                if ($valuta !== $dellAcquisto) {
                    $this->rifiutaCrm($fail, $campo, Regola::VALORE_NON_AMMESSO, 'regole.valuta_dell_acquisto', ['valuta' => $dellAcquisto]);
                }
            }],
            'valuta' => ['bail', 'sometimes', 'string', Rule::in($ammesse)],
            'prezzo' => ['bail', 'sometimes', 'array', function (string $campo, mixed $prezzo, Closure $fail) {
                if ($prezzo === []) {
                    $this->rifiutaCrm($fail, $campo, Regola::OBBLIGATORIO, 'validation.required', ['attribute' => $campo]);
                }
            }],
            'prezzo.importo' => ['bail', 'required_with:prezzo', 'integer:strict', 'between:0,'.self::CRM_ACQUISTI_IMPORTO],
            'prezzo.valuta' => ['bail', 'required_with:prezzo', 'string', Rule::in($ammesse), function (string $campo, mixed $valuta, Closure $fail) use ($corpo) {
                $propria = $corpo['valuta'] ?? null;

                if (is_string($propria) && $propria !== '' && $valuta !== $propria) {
                    $this->rifiutaCrm($fail, $campo, Regola::VALORE_NON_AMMESSO, 'regole.valuta_dell_acquisto', ['valuta' => $propria]);
                }
            }],
            // La trattativa che ha chiuso la vendita (#5302): facoltativa, di questo workspace; si risolve dopo (un id che non c'è è 422 sul campo).
            'trattativa_id' => ['bail', 'nullable', 'string', 'max:64'],
            'metodo_pagamento' => ['bail', 'required', 'string', Rule::in(self::CRM_ACQUISTI_METODI)],
            'documento' => ['bail', 'sometimes', 'string', Rule::in(self::CRM_ACQUISTI_DOCUMENTI)],
        ] + $this->regoleDelPianoCrm($workspace, false, $dellAcquisto);
    }

    /** La trattativa di questo workspace con quell'id (anche archiviata), o null (Trattativa::find sotto il filtro del workspace). @return array<string, mixed>|null */
    private function trattativaDellAcquistoCrm(string $workspace, string $id): ?array
    {
        $riga = $this->crm['trattative'][strtolower($id)] ?? null;

        return $riga !== null && $riga['workspace'] === $workspace && ! ($riga['eliminata'] ?? false) ? $riga : null;
    }

    /**
     * Ciò che la vendita fa alla trattativa che porta (AcquistiController::lasciaLaTrattativa, #5302). Il compratore è il contatto della trattativa,
     * che non è archiviata, e non è persa: se è aperta e il pagato copre il prezzo diventa `vinta` (già vinta resta com'è; con il pagato che non
     * basta resta aperta e collegata). In ogni altro caso lo stato non cambia e nasce per il team un compito «Vendita da verificare», sul compratore
     * e sulla trattativa, con il responsabile della trattativa. Il valore della trattativa non si tocca mai.
     *
     * @param  array{workspace: string, persona: string}  $chi
     * @param  array<string, mixed>  $trattativa
     * @param  array<string, mixed>  $campi
     * @param  array<string, mixed>|null  $voce
     */
    private function lasciaLaTrattativaCrm(array $chi, array $trattativa, array $campi, ?array $voce, ?int $prezzo): void
    {
        $compratore = strtolower((string) $campi['persona_id']);
        $pagato = (int) ($campi['pagato']['importo'] ?? 0);
        $suo = $trattativa['archiviata_il'] === null && $trattativa['persona_id'] !== null && $trattativa['persona_id'] === $compratore;

        if (! $suo || $trattativa['stato'] === 'persa') {
            $id = $this->nasceAttivitaCrm($chi, [
                'tipo' => 'compito', 'titolo' => self::CRM_ACQUISTI_DA_VERIFICARE, 'responsabile_id' => $trattativa['responsabile_id'],
                'persona_id' => $compratore, 'trattativa_id' => $trattativa['id'],
            ]);
            // Il responsabile della trattativa può mancare: l'attività allora non ne ha uno (nasceAttivitaCrm ripiega sull'autore).
            $this->crm['attivita'][$id]['responsabile_id'] = $trattativa['responsabile_id'];

            return;
        }

        if ($trattativa['stato'] === 'aperta' && $pagato > 0 && $pagato >= (int) $prezzo) {
            $this->applicaTrattativa($trattativa, ['stato' => 'vinta'], $chi['persona']);
        }
    }

    /**
     * I controlli che vogliono lo stato del momento (AcquistiController::controlla): il contatto non è archiviato, la voce c'è ed è `attiva`,
     * il pagato non supera il prezzo (quello esplicito, o quello della voce), la data non è dopo oggi e con `da_pagare` il pagato è zero. Una
     * vendita in una valuta diversa da quella del CRM, senza `prezzo` e con un prezzo della voce sopra zero, non ha un prezzo: i prezzi non si
     * convertono. Tutti gli errori insieme, sul pointer del campo. Dà il prezzo della vendita e da dove viene (`mercato`, `base`, `esplicito`, null senza prezzo).
     *
     * @param  array<string, mixed>  $campi
     * @param  array<string, mixed>|null  $voce
     * @param  array{importo: int, valuta: string}|null  $delMercato  il prezzo che il mercato dell'acquisto ha per la voce, se vale
     * @return array{0: int|null, 1: string|null}
     */
    private function controllaAcquistoCrm(array $campi, bool $contattoArchiviato, ?array $voce, string $valuta, string $workspace, ?array $delMercato, bool $trattativaMancante = false): array
    {
        $errori = $trattativaMancante ? [['detail' => $this->testi->testo('validation.exists', ['attribute' => $this->testi->nome('trattativa_id')]), 'regola' => Regola::NON_TROVATO, 'pointer' => '#/trattativa_id']] : [];
        $pagato = (int) ($campi['pagato']['importo'] ?? 0);
        $errore = fn (string $pointer, string $testo, string $regola) => ['detail' => $testo, 'regola' => $regola, 'pointer' => $pointer];

        // Il prezzo della vendita (#5524, P5): quello esplicito vince sempre; poi quello del mercato dell'acquisto, nella valuta del mercato; solo senza,
        // quello base della voce, che è nella valuta del CRM e non si converte.
        if (isset($campi['prezzo'])) {
            $prezzo = (int) $campi['prezzo']['importo'];
            $origine = 'esplicito';
        } elseif ($delMercato !== null) {
            $prezzo = $delMercato['importo'];
            $origine = 'mercato';
        } else {
            $prezzo = $voce['prezzo_importo'] ?? null;
            $origine = $prezzo === null ? null : 'base';
        }

        if ($contattoArchiviato) {
            $errori[] = $errore('#/persona_id', $this->testi->testo('regole.acquisto_contatto_archiviato'), Regola::VALORE_NON_AMMESSO);
        }

        if ($voce === null) {
            $errori[] = $errore('#/voce_id', $this->testi->testo('validation.exists', ['attribute' => 'voce_id']), Regola::NON_TROVATO);
        } elseif ($voce['stato'] !== 'attiva') {
            $errori[] = $errore('#/voce_id', $this->testi->testo('regole.acquisto_voce_non_attiva'), Regola::VALORE_NON_AMMESSO);
        } elseif ($origine !== 'esplicito' && $delMercato === null && ($prezzo ?? 0) > 0 && $valuta !== $this->valutaCrm($workspace)) {
            $errori[] = $errore('#/valuta', $this->testi->testo('regole.acquisto_valuta_senza_prezzo', ['valuta' => $this->valutaCrm($workspace)]), Regola::VALORE_NON_AMMESSO);
        } elseif ($pagato > ($prezzo ?? 0)) {
            $errori[] = $errore('#/pagato/importo', $this->testi->testo('regole.acquisto_oltre_il_prezzo'), Regola::FUORI_INTERVALLO);
        }

        if ((string) $campi['acquistato_il'] > self::oggiAcquistoCrm()) {
            $errori[] = $errore('#/acquistato_il', $this->testi->testo('regole.acquisto_data_futura'), Regola::FUORI_INTERVALLO);
        }

        if ($campi['metodo_pagamento'] === 'da_pagare' && $pagato > 0) {
            $errori[] = $errore('#/pagato/importo', $this->testi->testo('regole.acquisto_da_pagare'), Regola::VALORE_NON_AMMESSO);
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        return [$prezzo, $origine];
    }

    /** Oggi nel fuso del workspace, `AAAA-MM-GG` (Acquisti::oggi). */
    private static function oggiAcquistoCrm(): string
    {
        return CarbonImmutable::now(self::CRM_ACQUISTI_FUSO)->format('Y-m-d');
    }

    /** Il giorno `$mesi` mesi dopo `$giorno`, senza sconfinare nel mese dopo (Acquisti::dopoMesi). */
    private static function dopoMesiAcquistoCrm(string $giorno, int $mesi): string
    {
        return CarbonImmutable::parse($giorno, 'UTC')->addMonthsNoOverflow($mesi)->format('Y-m-d');
    }

    /** I crediti di un pacchetto ancora da usare: i totali meno gli usati e i prenotati (Acquisti::disponibili). */
    private static function disponibiliAcquistoCrm(array $riga): int
    {
        return (int) $riga['crediti_totali'] - $riga['crediti_usati'] - $riga['crediti_prenotati'];
    }

    /** `attivo`, `esaurito` o `scaduto` (Acquisti::stato): sul pacchetto scaduto e senza crediti vince `scaduto`. */
    private static function statoAcquistoCrm(array $riga, string $oggi): string
    {
        if ($riga['valido_fino_al'] !== null && $riga['valido_fino_al'] < $oggi) {
            return 'scaduto';
        }

        return $riga['voce_tipo'] === 'pacchetto' && self::disponibiliAcquistoCrm($riga) <= 0 ? 'esaurito' : 'attivo';
    }

    /**
     * I crediti come li vede l'API (Acquisti::crediti): null per chi non ne ha, il conto per il pacchetto, e per l'abbonamento i soli usati e
     * prenotati (`totali` e `disponibili` null: senza limite).
     *
     * @return array<string, int|null>|null
     */
    private static function creditiAcquistoCrm(array $riga): ?array
    {
        if (! in_array($riga['voce_tipo'], ['pacchetto', 'abbonamento'], true)) {
            return null;
        }

        $conTetto = $riga['voce_tipo'] === 'pacchetto';

        return [
            'totali' => $conTetto ? $riga['crediti_totali'] : null,
            'usati' => $riga['crediti_usati'],
            'prenotati' => $riga['crediti_prenotati'],
            'disponibili' => $conTetto ? self::disponibiliAcquistoCrm($riga) : null,
        ];
    }
}
