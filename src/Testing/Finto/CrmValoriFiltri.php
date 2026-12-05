<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;

/**
 * I filtri per campo, l'ordine per un campo e i conteggi del CRM nel backoffice finto (estensioni del CRM, fase A, «Valori» 3 e 4; backoffice #4680):
 * `filtri` e `ordina_campo` nel corpo di `crm.persone|organizzazioni|trattative|catalogo.ricerca.crea`, e `crm.<oggetto>.conteggi.crea`. Le regole, gli
 * operatori per tipo, i 422 sui pointer `#/filtri/<n>` e `#/ordina_campo`, il tetto di 5 filtri, l'ordine «prima chi ha il valore, poi chi non ce l'ha; a
 * parità l'id crescente» e i gruppi dei conteggi (al più 100, 409 `limite_raggiunto`) sono quelli di `App\Crm\FiltriPerCampo`, `OrdinePerCampo` e `Conteggi`.
 * Il finto non ha l'interruttore dei valori nuovi: filtra sempre. I valori stanno in `$this->crm['valori'][oggetto][id][chiave]`, come li scrive CrmValori.
 */
trait CrmValoriFiltri
{
    /** Al più cinque filtri per ricerca (FiltriPerCampo::MASSIMO). */
    private const CRM_FILTRI_MASSIMO = 5;

    /** Gli operatori di ogni tipo di campo (FiltriPerCampo::OPERATORI). */
    private const CRM_FILTRI_OPERATORI = [
        'numero' => ['uguale', 'da', 'a', 'fra', 'vuoto'],
        'percentuale' => ['uguale', 'da', 'a', 'fra', 'vuoto'],
        'valuta' => ['uguale', 'da', 'a', 'fra', 'vuoto'],
        'data' => ['uguale', 'da', 'a', 'fra', 'vuoto'],
        'data_ora' => ['uguale', 'da', 'a', 'fra', 'vuoto'],
        'testo' => ['uguale', 'inizia_con', 'vuoto'],
        'url' => ['uguale', 'inizia_con', 'vuoto'],
        'si_no' => ['uguale', 'vuoto'],
        'elenco' => ['uno_di', 'vuoto'],
        'scelta_multipla' => ['uno_di', 'vuoto'],
        'membro' => ['uno_di', 'vuoto'],
        // Un collegamento «molti» ha una riga per voce: `uguale` è «contiene», `uno_di` è «contiene uno di».
        'collegamento' => ['uguale', 'uno_di', 'vuoto'],
    ];

    /** Le proprietà che una ricerca nomina e che si filtrano con `uno_di`: oggetto → nome → colonna della riga (FiltriPerCampo::PROPRIETA). */
    private const CRM_FILTRI_PROPRIETA = [
        'persona' => ['stato' => 'stato', 'stato_dettaglio' => 'stato_dettaglio'],
        'organizzazione' => ['stato' => 'stato', 'stato_dettaglio' => 'stato_dettaglio'],
        'trattativa' => ['stato' => 'stato', 'fase' => 'fase_id'],
    ];

    /** Tutti gli operatori che il contratto nomina (FiltriPerCampo::NOMI). */
    private const CRM_FILTRI_NOMI = ['uguale', 'inizia_con', 'da', 'a', 'fra', 'uno_di', 'vuoto'];

    /** I tipi che si ordinano (OrdinePerCampo::TIPI). */
    private const CRM_ORDINE_CAMPO_TIPI = ['testo', 'numero', 'valuta', 'percentuale', 'data', 'data_ora', 'si_no'];

    /** Al più tanti gruppi in un conteggio, quello di chi non ha il valore compreso (Conteggi::GRUPPI). */
    private const CRM_CONTEGGI_GRUPPI = 100;

    /** I tipi di campo che si contano (Conteggi::TIPI). */
    private const CRM_CONTEGGI_TIPI = ['elenco', 'scelta_multipla', 'si_no', 'membro', 'testo'];

    /** L'oggetto dei campi di ogni lista del CRM che li ha. */
    private const CRM_OGGETTO_DELLA_LISTA = ['persone' => 'persona', 'organizzazioni' => 'organizzazione', 'trattative' => 'trattativa', 'catalogo' => 'catalogo'];

    /**
     * Il 422 `dati_non_validi` con un solo errore sul pointer dato (FiltriPerCampo::rifiuta): il testo è nella lingua di chi chiama e non
     * ripete mai il valore.
     *
     * @param  list<string>  $segmenti
     * @param  array<string, mixed>  $parametri
     */
    private function rifiutaIlFiltroCrm(array $segmenti, string $testo, string $regola, array $parametri = []): Problema
    {
        $segmenti = array_map(fn (string $segmento) => rawurlencode(str_replace(['~', '/'], ['~0', '~1'], $segmento)), $segmenti);

        return new Problema('dati_non_validi', [[
            'detail' => $this->testi->testo('regole.'.$testo, $parametri),
            'regola' => $regola,
            'pointer' => $segmenti === [] ? '#' : '#/'.implode('/', $segmenti),
        ]]);
    }

    /**
     * La voce del campo `$id` dell'oggetto se chi chiama la può usare (un filtro, un ordine, un raggruppamento), altrimenti `null`: un campo che non
     * c'è, di un altro oggetto, standard senza i valori in `campi` o sensibile per chi non lo vede ha la stessa risposta per tutti (FiltriPerCampo::voce).
     *
     * @return array<string, mixed>|null
     */
    private function vocePerFiltrareCrm(string $workspace, string $oggetto, string $id): ?array
    {
        foreach ($this->campiTuoiCrm($workspace, $oggetto) as $campo) {
            if ($campo['id'] === $id) {
                return $campo;
            }
        }

        return null;
    }

    /**
     * I filtri del corpo, già controllati e nella forma che il confronto usa: `{chiave, tipo, operatore, valore}`, con un numero in diecimillesimi e gli
     * id in minuscolo (FiltriPerCampo::leggi). Una lista vuota o `null` non filtra.
     *
     * @return list<array{chiave: string, tipo: string, operatore: string, valore: mixed}>
     */
    private function filtriPerCampoCrm(string $workspace, string $oggetto, mixed $filtri): array
    {
        if (! is_array($filtri) || $filtri === []) {
            return [];
        }

        $letti = [];

        foreach (array_values($filtri) as $n => $filtro) {
            $letti[] = $this->unFiltroPerCampoCrm($workspace, $oggetto, $n, $filtro);
        }

        // «Inizia con» non è una ricerca «contiene» e da solo scorrerebbe tutti i valori del campo: ci vuole un altro filtro che restringa.
        foreach ($letti as $n => $letto) {
            if ($letto['operatore'] === 'inizia_con' && count(array_filter($letti, fn (array $altro) => $altro['operatore'] !== 'inizia_con')) === 0) {
                throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n], 'filtro_inizia_con_solo', Regola::NON_VALIDA);
            }
        }

        return $letti;
    }

    /**
     * Un filtro: il campo, l'operatore ammesso dal suo tipo e il valore nella forma dell'operatore (FiltriPerCampo::uno).
     *
     * @return array{chiave: string, tipo: string, operatore: string, valore: mixed}
     */
    private function unFiltroPerCampoCrm(string $workspace, string $oggetto, int $n, mixed $filtro): array
    {
        if (! is_array($filtro) || array_is_list($filtro) && $filtro !== []) {
            throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n], 'filtro_oggetto', Regola::TIPO);
        }

        foreach (array_keys($filtro) as $chiave) {
            if (! in_array($chiave, ['campo', 'operatore', 'valore'], true)) {
                throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n, (string) $chiave], 'filtro_campo_estraneo', Regola::CAMPO_ESTRANEO);
            }
        }

        foreach (['campo', 'operatore'] as $obbligatorio) {
            if (! is_string($filtro[$obbligatorio] ?? null) || $filtro[$obbligatorio] === '') {
                throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n, $obbligatorio], 'filtro_obbligatorio', Regola::OBBLIGATORIO);
            }
        }

        // Una proprietà che la ricerca nomina (`persona.stato`): solo `uno_di`, su una colonna del record.
        foreach (self::CRM_FILTRI_PROPRIETA[$oggetto] ?? [] as $nome => $colonna) {
            if ($filtro['campo'] === "{$oggetto}.{$nome}") {
                if (($filtro['operatore'] ?? null) !== 'uno_di') {
                    throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n], 'filtro_operatore', Regola::VALORE_NON_AMMESSO);
                }

                return ['chiave' => $colonna, 'tipo' => 'proprieta', 'operatore' => 'uno_di', 'valore' => $this->valoreDiUnFiltroCrm($n, 'elenco', 'uno_di', $filtro['valore'] ?? null, array_key_exists('valore', $filtro))];
            }
        }

        $voce = $this->vocePerFiltrareCrm($workspace, $oggetto, $filtro['campo']);

        // Un campo che non c'è, di un altro oggetto, standard senza i valori in `campi` o sensibile per chi non lo vede: la stessa risposta per tutti.
        if ($voce === null) {
            throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n], 'filtro_campo', Regola::CAMPO_ESTRANEO);
        }

        if (! in_array($filtro['operatore'], self::CRM_FILTRI_NOMI, true)) {
            throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n, 'operatore'], 'filtro_operatore', Regola::VALORE_NON_AMMESSO);
        }

        $operatore = $filtro['operatore'];

        if (! in_array($operatore, self::CRM_FILTRI_OPERATORI[$voce['tipo']] ?? [], true)) {
            throw $this->rifiutaIlFiltroCrm(['filtri', (string) $n], 'filtro_operatore', Regola::VALORE_NON_AMMESSO);
        }

        return [
            'chiave' => $voce['codice'],
            'tipo' => $voce['tipo'],
            'operatore' => $operatore,
            'valore' => $this->valoreDiUnFiltroCrm($n, $voce['tipo'], $operatore, $filtro['valore'] ?? null, array_key_exists('valore', $filtro)),
        ];
    }

    /** Il valore nella forma dell'operatore, pronto per il confronto (FiltriPerCampo::valore). */
    private function valoreDiUnFiltroCrm(int $n, string $tipo, string $operatore, mixed $valore, bool $presente): mixed
    {
        $dove = ['filtri', (string) $n, 'valore'];

        if (! $presente || $valore === null) {
            throw $this->rifiutaIlFiltroCrm($dove, 'filtro_obbligatorio', Regola::OBBLIGATORIO);
        }

        if ($operatore === 'vuoto') {
            return is_bool($valore) ? $valore : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_booleano', Regola::TIPO);
        }

        if ($operatore === 'uno_di') {
            if (! is_array($valore) || ! array_is_list($valore) || array_filter($valore, fn (mixed $id) => ! is_string($id)) !== []) {
                throw $this->rifiutaIlFiltroCrm($dove, 'filtro_lista', Regola::TIPO);
            }

            if ($valore === [] || count($valore) > self::CRM_VALORE_SCELTE) {
                throw $this->rifiutaIlFiltroCrm($dove, 'filtro_scelte', Regola::FUORI_INTERVALLO, ['max' => self::CRM_VALORE_SCELTE]);
            }

            return array_values(array_unique(array_map(fn (string $id) => strtolower(mb_substr($id, 0, 40)), $valore)));
        }

        if ($operatore === 'fra') {
            if (! is_array($valore) || array_is_list($valore) || array_diff(array_keys($valore), ['da', 'a']) !== []) {
                throw $this->rifiutaIlFiltroCrm($dove, 'filtro_fra', Regola::TIPO);
            }

            $da = $this->unValoreDiFiltroCrm($dove, $tipo, $valore['da'] ?? null);
            $a = $this->unValoreDiFiltroCrm($dove, $tipo, $valore['a'] ?? null);

            return $da <= $a ? ['da' => $da, 'a' => $a] : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_fra_al_contrario', Regola::FUORI_INTERVALLO);
        }

        return $this->unValoreDiFiltroCrm($dove, $tipo, $valore);
    }

    /**
     * Un valore solo nella forma del tipo: un numero in diecimillesimi, un importo intero, un giorno `Y-m-d`, un istante UTC coi millisecondi, un testo,
     * 0 o 1 (FiltriPerCampo::scalare).
     *
     * @param  list<string>  $dove
     */
    private function unValoreDiFiltroCrm(array $dove, string $tipo, mixed $valore): int|string
    {
        return match ($tipo) {
            'numero', 'percentuale' => $this->unNumeroDiFiltroCrm($dove, $valore),
            'valuta' => is_int($valore) && abs($valore) <= self::CRM_VALORE_IMPORTO ? $valore : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_importo', Regola::TIPO),
            'si_no' => is_bool($valore) ? (int) $valore : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_booleano', Regola::TIPO),
            'data' => is_string($valore) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valore) === 1 && CarbonImmutable::createFromFormat('!Y-m-d', $valore) !== false && CarbonImmutable::createFromFormat('!Y-m-d', $valore)->format('Y-m-d') === $valore
                ? $valore : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_data', Regola::FORMATO),
            'data_ora' => $this->unIstanteDiFiltroCrm($dove, $valore),
            // L'id di un record, come sta nella riga (minuscolo): uno che non c'è non dà nessuno, mai un errore (il filtro non fa da spia).
            'collegamento' => is_string($valore) && $valore !== '' && mb_strlen($valore) <= 40 && ! str_contains($valore, "\0")
                ? strtolower($valore) : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_testo', Regola::TIPO, ['max' => 40]),
            default => is_string($valore) && $valore !== '' && mb_strlen($valore) <= ($tipo === 'url' ? self::CRM_VALORE_URL : self::CRM_VALORE_TESTO) && ! str_contains($valore, "\0")
                ? $valore : throw $this->rifiutaIlFiltroCrm($dove, 'filtro_testo', Regola::TIPO, ['max' => $tipo === 'url' ? self::CRM_VALORE_URL : self::CRM_VALORE_TESTO]),
        };
    }

    /** @param  list<string>  $dove */
    private function unIstanteDiFiltroCrm(array $dove, mixed $valore): string
    {
        $parti = [];
        $istante = is_string($valore) && preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(\.\d{1,6})?Z$/', $valore, $parti) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d H:i:s', "{$parti[1]} {$parti[2]}", 'UTC')
            : false;

        if ($istante === false || $istante->format('Y-m-d H:i:s') !== "{$parti[1]} {$parti[2]}") {
            throw $this->rifiutaIlFiltroCrm($dove, 'filtro_istante', Regola::FORMATO);
        }

        return CarbonImmutable::parse((string) $valore, 'UTC')->utc()->format('Y-m-d H:i:s.v');
    }

    /**
     * Un numero JSON nei limiti del tipo, in diecimillesimi come lo tiene il backoffice (FiltriPerCampo::unNumero).
     *
     * @param  list<string>  $dove
     */
    private function unNumeroDiFiltroCrm(array $dove, mixed $valore): int
    {
        if (! (is_int($valore) || is_float($valore)) || ! is_finite((float) $valore) || abs($valore) > self::CRM_VALORE_MASSIMO || round((float) $valore, self::CRM_VALORE_DECIMALI) !== (float) $valore) {
            throw $this->rifiutaIlFiltroCrm($dove, 'filtro_numero', Regola::TIPO, ['max' => self::CRM_VALORE_MASSIMO]);
        }

        return (int) round((float) $valore * 10000);
    }

    /**
     * Il valore salvato di un campo come lo confronta un filtro o lo ordina `ordina_campo`: i numeri in diecimillesimi, una valuta com'è (importo), un sì/no
     * 0 o 1, un istante coi millisecondi in UTC, un testo com'è.
     */
    private static function valoreDaConfrontareCrm(string $tipo, mixed $salvato): int|string
    {
        return match ($tipo) {
            'numero', 'percentuale' => (int) round((float) $salvato * 10000),
            'si_no' => $salvato ? 1 : 0,
            'data_ora' => CarbonImmutable::parse((string) $salvato, 'UTC')->utc()->format('Y-m-d H:i:s.v'),
            'valuta' => (int) $salvato,
            default => (string) $salvato,
        };
    }

    /**
     * Se il record risponde a tutti i filtri per campo, in AND (FiltriPerCampo::applica): ognuno è una condizione sul valore vivo (o sull'assenza del
     * valore) del campo del record.
     *
     * @param  list<array{chiave: string, tipo: string, operatore: string, valore: mixed}>  $filtri
     * @param  array<string, mixed>  $riga
     */
    private function filtriPerCampoTengonoCrm(string $oggetto, array $filtri, array $riga): bool
    {
        foreach ($filtri as $filtro) {
            if ($filtro['tipo'] === 'proprieta') {
                if (! in_array($riga[$filtro['chiave']] ?? null, $filtro['valore'], true)) {
                    return false;
                }

                continue;
            }

            $salvati = $this->crm['valori'][$oggetto][$riga['id']] ?? [];
            $presente = array_key_exists($filtro['chiave'], $salvati);

            if ($filtro['operatore'] === 'vuoto') {
                if ($filtro['valore'] ? $presente : ! $presente) {
                    return false;
                }

                continue;
            }

            if (! $presente) {
                return false;
            }

            $valori = $filtro['tipo'] === 'scelta_multipla' ? array_map('strval', (array) $salvati[$filtro['chiave']]) : [self::valoreDaConfrontareCrm($filtro['tipo'], $salvati[$filtro['chiave']])];
            $valore = $filtro['valore'];
            $tiene = array_filter($valori, fn (int|string $dato) => match ($filtro['operatore']) {
                'uno_di' => in_array($dato, $valore, true),
                'uguale' => $dato === $valore,
                'inizia_con' => str_starts_with(mb_strtolower((string) $dato), mb_strtolower((string) $valore)),
                'da' => $dato >= $valore,
                'a' => $dato <= $valore,
                'fra' => $dato >= $valore['da'] && $dato <= $valore['a'],
            }) !== [];

            if (! $tiene) {
                return false;
            }
        }

        return true;
    }

    /**
     * L'ordine del corpo, già controllato; `null` se `ordina_campo` manca (o è `null`) (OrdinePerCampo::leggi). `ordine` è la stringa che lega il cursore
     * alla ricerca (`campo:<sha256 oggetto.chiave>:asc|desc`, senza l'id del campo).
     *
     * @param  bool  $conOrdina  se il corpo porta anche `ordina`: un ordine solo, 422 `campo_vietato`
     * @return array{oggetto: string, chiave: string, tipo: string, discendente: bool, ordine: string}|null
     */
    private function ordinePerCampoCrm(string $workspace, string $oggetto, mixed $ordinaCampo, bool $conOrdina): ?array
    {
        if ($ordinaCampo === null) {
            return null;
        }

        $dove = ['ordina_campo'];

        if (! is_array($ordinaCampo) || (array_is_list($ordinaCampo) && $ordinaCampo !== [])) {
            throw $this->rifiutaIlFiltroCrm($dove, 'ordina_campo_oggetto', Regola::TIPO);
        }

        if ($conOrdina) {
            throw $this->rifiutaIlFiltroCrm($dove, 'ordina_campo_con_ordina', Regola::CAMPO_VIETATO);
        }

        foreach (array_keys($ordinaCampo) as $chiave) {
            if (! in_array($chiave, ['campo', 'verso'], true)) {
                throw $this->rifiutaIlFiltroCrm([...$dove, (string) $chiave], 'ordina_campo_campo_estraneo', Regola::CAMPO_ESTRANEO);
            }
        }

        if (! is_string($ordinaCampo['campo'] ?? null) || $ordinaCampo['campo'] === '') {
            throw $this->rifiutaIlFiltroCrm([...$dove, 'campo'], 'ordina_campo_obbligatorio', Regola::OBBLIGATORIO);
        }

        $verso = $ordinaCampo['verso'] ?? 'crescente';

        if (! in_array($verso, ['crescente', 'decrescente'], true)) {
            throw $this->rifiutaIlFiltroCrm([...$dove, 'verso'], 'ordina_campo_verso', Regola::VALORE_NON_AMMESSO);
        }

        $voce = $this->vocePerFiltrareCrm($workspace, $oggetto, $ordinaCampo['campo']);

        if ($voce === null) {
            throw $this->rifiutaIlFiltroCrm($dove, 'ordina_campo_campo', Regola::CAMPO_ESTRANEO);
        }

        if (! in_array($voce['tipo'], self::CRM_ORDINE_CAMPO_TIPI, true)) {
            throw $this->rifiutaIlFiltroCrm($dove, 'ordina_campo_tipo', Regola::VALORE_NON_AMMESSO);
        }

        $discendente = $verso === 'decrescente';

        return [
            'oggetto' => $oggetto, 'chiave' => $voce['codice'], 'tipo' => $voce['tipo'], 'discendente' => $discendente,
            'ordine' => 'campo:'.hash('sha256', $oggetto.'.'.$voce['codice']).':'.($discendente ? 'desc' : 'asc'),
        ];
    }

    /**
     * Il valore d'ordine di una riga: quello vivo del campo, nella forma che si confronta (`null` = senza valore, in fondo in entrambi i versi).
     *
     * @param  array{oggetto: string, chiave: string, tipo: string, discendente: bool, ordine: string}  $ordine
     * @param  array<string, mixed>  $riga
     */
    private function valoreDOrdineCrm(array $ordine, array $riga): int|string|null
    {
        $salvati = $this->crm['valori'][$ordine['oggetto']][$riga['id']] ?? [];

        return array_key_exists($ordine['chiave'], $salvati) ? self::valoreDaConfrontareCrm($ordine['tipo'], $salvati[$ordine['chiave']]) : null;
    }

    /**
     * `crm.persone|organizzazioni|trattative|catalogo.conteggi.crea` (Conteggi::crea): quanti record del workspace hanno ogni valore di un campo, per i
     * filtri dati. Non nasce niente (200). Si raggruppa per una proprietà del record o per un campo di tipo elenco, scelta multipla, sì/no, membro o testo;
     * il gruppo `valore: null` è di chi non ha il valore; oltre 100 gruppi è 409 `limite_raggiunto`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function conteggiCrm(Request $richiesta, array $corpo, string $lista): array
    {
        $chi = $this->conCrm($richiesta);
        $oggetto = self::CRM_OGGETTO_DELLA_LISTA[$lista];
        $campi = $this->testi->validaCorpo($corpo, [
            'raggruppa_per' => ['required', 'string', 'max:80'],
            'filtri' => ['nullable', 'array', 'list', 'max:'.self::CRM_FILTRI_MASSIMO],
            'archiviati' => ['nullable', 'boolean:strict'],
        ]);
        $proprieta = match ($lista) {
            'trattative' => ['stato' => 'stato', 'fase' => 'fase_id'],
            'catalogo' => ['tipo' => 'tipo', 'tipo_scheda' => 'tipo_scheda', 'stato' => 'stato', 'categoria' => 'categoria_chiave|categoria'],
            default => ['stato' => 'stato', 'stato_dettaglio' => 'stato_dettaglio'],
        };
        $colonna = $proprieta[$campi['raggruppa_per']] ?? null;
        $voce = null;

        if ($colonna === null) {
            $voce = $this->vocePerFiltrareCrm($chi['workspace'], $oggetto, $campi['raggruppa_per']);

            if ($voce === null) {
                throw $this->rifiutaIlFiltroCrm(['raggruppa_per'], 'conteggio_campo', Regola::CAMPO_ESTRANEO);
            }

            if (! in_array($voce['tipo'], self::CRM_CONTEGGI_TIPI, true)) {
                throw $this->rifiutaIlFiltroCrm(['raggruppa_per'], 'conteggio_tipo', Regola::VALORE_NON_AMMESSO);
            }
        }

        $perCampo = $this->filtriPerCampoCrm($chi['workspace'], $oggetto, $campi['filtri'] ?? null);
        $archiviati = $campi['archiviati'] ?? false;
        $righe = array_values(array_filter($this->righeCrm($lista, $chi['workspace']), fn (array $riga) => match ($lista) {
            'catalogo' => in_array($riga['stato'], $archiviati ? ['archiviata'] : ['bozza', 'attiva'], true) && $this->filtriPerCampoTengonoCrm($oggetto, $perCampo, $riga),
            default => ($riga['archiviata_il'] !== null) === $archiviati && $this->filtriPerCampoTengonoCrm($oggetto, $perCampo, $riga),
        }));
        $totale = count($righe);
        $gruppi = $colonna !== null ? $this->gruppiDiUnaProprietaCrm($righe, $colonna) : $this->gruppiDiUnCampoCrm($oggetto, $voce, $righe);

        if (count($gruppi) > self::CRM_CONTEGGI_GRUPPI) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRM_CONTEGGI_GRUPPI], limite: 'gruppi_per_conteggio');
        }

        // Dal più numeroso, a parità per valore; chi non ha il valore dopo gli altri a parità di numero.
        usort($gruppi, fn (array $a, array $b) => [$b['conteggio'], $a['valore'] === null, (string) $a['valore']] <=> [$a['conteggio'], $b['valore'] === null, (string) $b['valore']]);

        return [200, ['data' => $gruppi, 'totale' => $totale]];
    }

    /**
     * I gruppi di una colonna del record (lo stato, la fase). `<colonna di gruppo>|<colonna da mostrare>`: la categoria del catalogo si raggruppa per la
     * sua chiave (senza maiuscole né accenti) e si mostra col nome scritto più basso.
     *
     * @param  list<array<string, mixed>>  $righe
     * @return list<array{valore: mixed, conteggio: int}>
     */
    private function gruppiDiUnaProprietaCrm(array $righe, string $colonna): array
    {
        $gruppi = [];

        foreach ($righe as $riga) {
            if (str_contains($colonna, '|')) {
                $chiave = $riga['categoria'] === null ? '' : (string) self::chiaveCrm($riga['categoria']);
                $mostra = $riga['categoria'];
            } else {
                $mostra = $riga[$colonna] ?? null;
                $chiave = $mostra === null ? '' : (string) $mostra;
            }

            $gruppi[$chiave] ??= ['valore' => $mostra, 'conteggio' => 0];
            $gruppi[$chiave]['conteggio']++;

            // Il nome mostrato di una categoria è il più basso fra quelli scritti (`min(categoria)`).
            if (str_contains($colonna, '|') && $mostra !== null && strcmp((string) $mostra, (string) $gruppi[$chiave]['valore']) < 0) {
                $gruppi[$chiave]['valore'] = $mostra;
            }
        }

        return array_values($gruppi);
    }

    /**
     * I gruppi di un campo: un gruppo per valore vivo (uno per ogni scelta di una scelta multipla), e uno `valore: null` per chi non ha il valore.
     *
     * @param  array<string, mixed>  $voce
     * @param  list<array<string, mixed>>  $righe
     * @return list<array{valore: mixed, conteggio: int}>
     */
    private function gruppiDiUnCampoCrm(string $oggetto, array $voce, array $righe): array
    {
        $gruppi = [];
        $senza = 0;

        foreach ($righe as $riga) {
            $salvati = $this->crm['valori'][$oggetto][$riga['id']] ?? [];

            if (! array_key_exists($voce['codice'], $salvati)) {
                $senza++;

                continue;
            }

            foreach ($voce['tipo'] === 'scelta_multipla' ? (array) $salvati[$voce['codice']] : [$salvati[$voce['codice']]] as $dato) {
                $valore = $voce['tipo'] === 'si_no' ? (bool) $dato : (string) $dato;
                $chiave = ($voce['tipo'] === 'si_no' ? 'b' : 's').(string) $dato;
                $gruppi[$chiave] ??= ['valore' => $valore, 'conteggio' => 0];
                $gruppi[$chiave]['conteggio']++;
            }
        }

        $gruppi = array_values($gruppi);

        return $senza > 0 ? [...$gruppi, ['valore' => null, 'conteggio' => $senza]] : $gruppi;
    }
}
