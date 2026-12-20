<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * Il finto delle esportazioni CSV del CRM oltre a contatti e aziende (#4802): crm.trattative.esportazione.mostra e .ricerca.crea,
 * crm.preventivi.esportazione.mostra, crm.attivita.esportazione.mostra e crm.catalogo.esportazione.mostra. Stesso ruolo, stessi freni, stesso
 * tetto alle esportazioni in corso e stessi filtri dell'elenco; limite, cursore e totale non ci sono (campo estraneo, 422); il testo non sta
 * nell'URL (`q` è vietato) e le trattative lo ricevono nel corpo di `ricerca`. Le colonne sono quelle di `Esportazioni` del backoffice.
 */
trait CrmEsportazioni
{
    /** Il tetto delle righe di un file, per tipo (Esportazioni::TETTO_*). */
    private const CRM_ESPORTAZIONI_TETTO = ['trattative' => 25000, 'attivita' => 25000, 'preventivi' => 25000, 'catalogo' => 2000];

    /**
     * Le quattro esportazioni da GET: trattative, preventivi, attività e catalogo.
     *
     * @return array{int, string, array<string, string>}
     */
    private function esportaElencoCrm(Request $richiesta, string $tipo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $query = self::query($richiesta);
        $testo = fn (string $parametro) => isset($query[$parametro]) && is_string($query[$parametro]) && $query[$parametro] !== '' ? $query[$parametro] : null;
        $tri = fn (string $parametro) => ($query[$parametro] ?? null) === 'true' ? true : (($query[$parametro] ?? null) === 'false' ? false : null);
        $siONo = ['sometimes', 'string', Rule::in(['true', 'false'])];
        $voci = fn (string $parametro, array $ammesse) => $this->regolaDelleVociCrm($parametro, $ammesse);
        $regole = match ($tipo) {
            'trattative' => [
                ...$this->regoleDeiFiltriDelleTrattativeCrm($chi['workspace']), ...self::regoleDelPeriodoDiChiusuraCrm($query), 'archiviate' => $siONo,
                'ordina' => ['sometimes', 'string', Rule::in(self::ordiniAmmessiCrm('trattative'))],
                ...array_fill_keys(self::CRM_VIETATI['trattative'], ['prohibited']),
            ],
            'attivita' => [
                'ordina' => ['sometimes', 'string', Rule::in(self::ordiniAmmessiCrm('attivita'))],
                'tipo' => $voci('tipo', self::CRM_TIPI_ATTIVITA),
                ...array_map(fn (array $regola) => ['sometimes', ...$regola], $this->regoleDegliIdDelleAttivita($chi['workspace'])),
                'fatta' => $siONo, 'scadenza_dal' => ['sometimes', 'string', 'date_format:Y-m-d'], 'scadenza_al' => ['sometimes', 'string', 'date_format:Y-m-d'],
                'senza_scadenza' => [...$siONo, 'prohibits:scadenza_dal,scadenza_al'],
                'svolta_dal' => ['sometimes', 'string', 'date_format:Y-m-d'], 'svolta_fino' => ['sometimes', 'string', 'date_format:Y-m-d'],
                ...array_fill_keys(self::CRM_VIETATI['attivita'], ['prohibited']),
            ],
            'preventivi' => [
                ...self::regoleDelPeriodoDiInvioCrm($query),
                'persona_id' => ['bail', 'sometimes', 'string', 'ulid'],
                'organizzazione_id' => ['bail', 'sometimes', 'string', 'ulid'],
                'trattativa_id' => ['bail', 'sometimes', 'string', 'ulid'],
                'numero' => ['bail', 'sometimes', 'string', 'regex:/^P-\d{4}-\d{3,}(\/([2-9]|[1-9]\d+))?$/'],
                'stato' => $voci('stato', self::CRM_PREVENTIVI_STATI),
                'ordina' => ['bail', 'sometimes', 'string', Rule::in(self::CRM_PREVENTIVI_ORDINI)],
                'q' => ['prohibited'],
            ],
            default => [
                'tipo' => $voci('tipo', self::CRM_CATALOGO_TIPI),
                'stato' => $voci('stato', self::CRM_CATALOGO_STATI),
                'categoria' => ['bail', 'sometimes', 'nullable', 'string', 'max:60'],
                'id' => $this->regolaDelFiltroPerId(),
                'ordina' => ['bail', 'sometimes', 'string', Rule::in(self::CRM_CATALOGO_ORDINI)],
                'q' => ['prohibited'],
            ],
        };
        $estranei = array_diff(array_map('strval', array_keys($query)), array_keys($regole));
        $this->testi->validaQuery($query, $regole + array_fill_keys($estranei, [function (string $campo, mixed $valore, Closure $fail) {
            $this->rifiutaCrm($fail, $campo, Regola::CAMPO_ESTRANEO, 'validation.prohibited', ['attribute' => $campo]);
        }]));

        $this->frenaLeEsportazioniCrm($chi);

        if ($tipo === 'trattative') {
            return $this->fileDelleTrattativeCrm($chi['workspace'], [...self::filtriDelleTrattativeCrm($query), ...self::periodoDiChiusuraCrm($query), 'archiviate' => $tri('archiviate') === true], $testo('ordina'));
        }

        if ($tipo === 'attivita') {
            $filtri = [
                'responsabile' => self::idCrm($testo('responsabile_id')), 'persona' => self::idCrm($testo('persona_id')),
                'organizzazione' => self::idCrm($testo('organizzazione_id')), 'trattativa' => self::idCrm($testo('trattativa_id')), 'fatta' => $tri('fatta'),
                'scadenza_dal' => $testo('scadenza_dal'), 'scadenza_al' => $testo('scadenza_al'), 'senza_scadenza' => $tri('senza_scadenza'),
                'svolta_dal' => $testo('svolta_dal'), 'svolta_fino' => $testo('svolta_fino'), 'tipi' => self::vociCrm($testo('tipo')),
            ];
            $ordina = $testo('ordina') ?? (string) array_key_first(self::CRM_ORDINI['attivita']);
            $righe = array_values(array_filter($this->righeCrm('attivita', $chi['workspace']), fn (array $riga) => $this->tieneCrm('attivita', $chi['workspace'], $filtri, $riga)));
            usort($righe, self::ordineCrm(self::CRM_ORDINI['attivita'][ltrim($ordina, '-')], str_starts_with($ordina, '-')));
            $celle = [];

            foreach (array_slice($righe, 0, self::CRM_ESPORTAZIONI_TETTO['attivita']) as $riga) {
                $v = $this->voceAttivita($riga);
                $celle[] = [
                    $v['id'], $v['tipo'], $v['titolo'], $v['note'], $v['scadenza'], $v['ora'], $v['fuso_orario'], $v['responsabile_id'], $v['persona_id'],
                    $v['organizzazione_id'], $v['trattativa_id'], $v['fatta'] ? 'true' : 'false', $v['fatta_il'], $v['svolta_il'], $v['esito'], $v['durata_minuti'], $v['creata_il'],
                ];
            }

            return $this->uscitaCsvCrm('attivita', ['id', 'tipo', 'titolo', 'note', 'scadenza', 'ora', 'fuso_orario', 'responsabile_id', 'persona_id', 'organizzazione_id', 'trattativa_id', 'fatta', 'fatta_il', 'svolta_il', 'esito', 'durata_minuti', 'creata_il'], $celle);
        }

        if ($tipo === 'preventivi') {
            $stati = self::vociCrm($testo('stato'));
            $persona = isset($query['persona_id']) ? strtolower($query['persona_id']) : null;
            $organizzazione = isset($query['organizzazione_id']) ? strtolower($query['organizzazione_id']) : null;
            $trattativa = isset($query['trattativa_id']) ? strtolower($query['trattativa_id']) : null;
            $numero = $query['numero'] ?? null;
            $ordina = (string) ($query['ordina'] ?? self::CRM_PREVENTIVI_ORDINI[0]);
            $righe = array_values(array_filter(
                $this->righeCrm('preventivi', $chi['workspace']),
                fn (array $riga) => ($persona === null || $riga['persona_id'] === $persona) && ($organizzazione === null || $riga['organizzazione_id'] === $organizzazione)
                    && ($trattativa === null || $riga['trattativa_id'] === $trattativa) && ($stati === [] || in_array(self::statoDelPreventivoCrm($riga), $stati, true))
                    && ($numero === null || self::numeroPreventivoCrm($riga) === $numero) && self::inviatoNelPeriodoCrm($riga, $query),
            ));
            $verso = str_starts_with($ordina, '-') ? -1 : 1;
            usort($righe, fn (array $una, array $altra): int => $verso * ([self::iso($una['creato_il']), $una['id']] <=> [self::iso($altra['creato_il']), $altra['id']]));
            $celle = [];

            foreach (array_slice($righe, 0, self::CRM_ESPORTAZIONI_TETTO['preventivi']) as $riga) {
                $v = $this->vocePreventivoCrm($riga);
                $celle[] = [
                    $v['id'], $v['numero'], $v['revisione_di'], $v['persona_id'], $v['organizzazione_id'], $v['trattativa_id'], $v['stato'], $v['valido_fino_al'], $v['valuta'],
                    $v['totali']['imponibile']['importo'], array_sum(array_map(fn (array $parte) => $parte['imposta']['importo'], $v['totali']['iva'])), $v['totali']['totale']['importo'],
                    $v['inviato_il'], $v['accettato_il'], $v['rifiutato_il'], $v['creato_il'],
                ];
            }

            return $this->uscitaCsvCrm('preventivi', ['id', 'numero', 'revisione_di', 'persona_id', 'organizzazione_id', 'trattativa_id', 'stato', 'valido_fino_al', 'valuta', 'imponibile', 'iva', 'totale', 'inviato_il', 'accettato_il', 'rifiutato_il', 'creato_il'], $celle);
        }

        $tipi = self::vociCrm($testo('tipo'));
        $stati = self::vociCrm($testo('stato')) ?: ['bozza', 'attiva'];
        $categoria = $testo('categoria') !== null && trim((string) $testo('categoria')) !== '' ? self::chiaveCrm($testo('categoria')) : null;
        $id = self::idDelFiltroCrm($testo('id'));
        $ordina = $testo('ordina') ?? 'nome';
        $righe = array_values(array_filter(
            $this->righeCrm('catalogo', $chi['workspace']),
            fn (array $riga) => in_array($riga['stato'], $stati, true) && ($tipi === [] || in_array($riga['tipo'], $tipi, true))
                && ($id === [] || in_array(strtolower((string) $riga['id']), $id, true))
                && ($categoria === null || ($riga['categoria'] !== null && self::chiaveCrm($riga['categoria']) === $categoria)),
        ));
        return $this->fileDelCatalogoCrm($righe, $ordina);
    }

    /**
     * crm.catalogo.esportazione.ricerca.crea: le voci per nome, con `q` e i filtri della ricerca nel corpo, senza limite, cursore, totale né ordine per campo.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, string, array<string, string>}
     */
    private function esportaRicercaCatalogoCrm(Request $richiesta, array $corpo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $this->testi->validaQuery(self::query($richiesta), ['q' => ['prohibited']]);
        $campi = $this->testi->validaCorpo($corpo, [
            'q' => ['sometimes', 'required', 'string', 'max:100'],
            'tipo' => ['nullable', 'array', 'list', 'max:'.count(self::CRM_CATALOGO_TIPI)],
            'tipo.*' => ['bail', 'string', Rule::in(self::CRM_CATALOGO_TIPI)],
            'stato' => ['nullable', 'array', 'list', 'max:'.count(self::CRM_CATALOGO_STATI)],
            'stato.*' => ['bail', 'string', Rule::in(self::CRM_CATALOGO_STATI)],
            'categoria' => ['nullable', 'string', 'max:60'],
            'ordina' => ['nullable', 'string', Rule::in(self::CRM_CATALOGO_ORDINI)],
            'filtri' => ['nullable', 'array', 'list', 'max:'.self::CRM_FILTRI_MASSIMO],
        ]);
        $categoria = isset($campi['categoria']) && trim((string) $campi['categoria']) !== '' ? self::chiaveCrm($campi['categoria']) : null;
        $parole = isset($campi['q']) ? (preg_split('/\s+/u', (string) self::chiaveCrm($campi['q']), -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
        $tipi = $campi['tipo'] ?? [];
        $stati = ($campi['stato'] ?? []) ?: ['bozza', 'attiva'];
        $perCampo = $this->filtriPerCampoCrm($chi['workspace'], 'catalogo', $campi['filtri'] ?? null);
        $righe = array_values(array_filter(
            $this->righeCrm('catalogo', $chi['workspace']),
            fn (array $riga) => in_array($riga['stato'], $stati, true) && ($tipi === [] || in_array($riga['tipo'], $tipi, true))
                && ($categoria === null || ($riga['categoria'] !== null && self::chiaveCrm($riga['categoria']) === $categoria))
                && array_reduce($parole, fn (bool $tutte, string $parola) => $tutte && str_contains((string) self::chiaveCrm($riga['nome']), $parola), true)
                && $this->filtriPerCampoTengonoCrm('catalogo', $perCampo, $riga),
        ));
        $this->frenaLeEsportazioniCrm($chi);

        return $this->fileDelCatalogoCrm($righe, (string) ($campi['ordina'] ?? 'nome'));
    }

    /**
     * @param  list<array<string, mixed>>  $righe
     * @return array{int, string, array<string, string>}
     */
    private function fileDelCatalogoCrm(array $righe, string $ordina): array
    {
        usort($righe, self::ordineCrm(['nome' => 'nome', 'aggiornata_il' => 'aggiornata_il', 'prezzo' => 'prezzo_importo'][ltrim($ordina, '-')], str_starts_with($ordina, '-')));
        $celle = [];

        foreach (array_slice($righe, 0, self::CRM_ESPORTAZIONI_TETTO['catalogo']) as $riga) {
            $v = $this->voceCatalogoCrm($riga);
            $celle[] = [
                $v['id'], $v['tipo'], $v['tipo_scheda'], $v['nome'], $v['descrizione'], $v['codice'], $v['categoria'], $v['prezzo']['importo'] ?? null, $v['prezzo']['valuta'] ?? null,
                $v['aliquota_iva'], $v['iva_inclusa'] === null ? null : ($v['iva_inclusa'] ? 'true' : 'false'), $v['durata_minuti'], $v['unita_incluse'],
                $v['etichetta_unita'], $v['validita_mesi'], $v['rinnovo'], $v['stato'], $v['archiviata_il'], $v['creata_il'],
            ];
        }

        return $this->uscitaCsvCrm('catalogo', ['id', 'tipo', 'tipo_scheda', 'nome', 'descrizione', 'codice', 'categoria', 'prezzo', 'valuta', 'aliquota_iva', 'iva_inclusa', 'durata_minuti', 'unita_incluse', 'etichetta_unita', 'validita_mesi', 'rinnovo', 'stato', 'archiviata_il', 'creata_il'], $celle);
    }

    /**
     * crm.trattative.esportazione.ricerca.crea: le trattative per testo, con `q` e i filtri di `ricerca` nel corpo, senza limite, cursore né totale
     * (campo estraneo, 422).
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, string, array<string, string>}
     */
    private function esportaRicercaTrattativeCrm(Request $richiesta, array $corpo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $regole = [
            'q' => ['nullable', 'string', 'max:100'],
            'stato' => ['nullable', 'array', 'list', 'max:'.count(self::CRM_STATI_TRATTATIVA)],
            'stato.*' => ['bail', 'string', Rule::in(self::CRM_STATI_TRATTATIVA)],
            ...$this->regoleDegliIdDelleTrattative($chi['workspace']),
            'chiusa_dal' => ['nullable', 'string', 'date_format:Y-m-d'], 'archiviate' => ['nullable', 'boolean:strict'],
            'colore' => ['nullable', 'array', 'list', 'max:'.(count(self::CRM_COLORI_TRATTATIVA) + 1)],
            'colore.*' => ['bail', 'string', Rule::in([...self::CRM_COLORI_TRATTATIVA, 'nessuno'])],
            'ordina' => ['nullable', 'string', Rule::in(self::ordiniAmmessiCrm('trattative'))],
        ];
        $campi = $this->testi->validaCorpo($corpo, $regole);
        $testo = fn (string $campo) => isset($campi[$campo]) && $campi[$campo] !== '' ? (string) $campi[$campo] : null;
        $filtri = [
            'pipeline' => self::idCrm($testo('pipeline_id')), 'fase' => self::idCrm($testo('fase_id')), 'stati' => self::vociCrm($campi['stato'] ?? []), 'colori' => self::vociCrm($campi['colore'] ?? []),
            'responsabile' => self::idCrm($testo('responsabile_id')), 'persona' => self::idCrm($testo('persona_id')),
            'organizzazione' => self::idCrm($testo('organizzazione_id')), 'chiusa_dal' => $testo('chiusa_dal'), 'archiviate' => $campi['archiviate'] ?? false,
            'ricerca' => $testo('q') === null ? null : mb_strtolower((string) $testo('q')), 'id' => [],
        ];
        $this->frenaLeEsportazioniCrm($chi);

        return $this->fileDelleTrattativeCrm($chi['workspace'], $filtri, $testo('ordina'));
    }

    /**
     * Il file delle trattative che rispondono ai filtri, a colonne piatte (Esportazioni::righeDelleTrattative).
     *
     * @param  array<string, mixed>  $filtri
     * @return array{int, string, array<string, string>}
     */
    private function fileDelleTrattativeCrm(string $workspace, array $filtri, ?string $ordinaChiesto): array
    {
        $ordina = $ordinaChiesto ?? (string) array_key_first(self::CRM_ORDINI['trattative']);
        $righe = array_values(array_filter($this->righeCrm('trattative', $workspace), fn (array $riga) => $this->tieneCrm('trattative', $workspace, $filtri, $riga)));
        usort($righe, self::ordineCrm(self::CRM_ORDINI['trattative'][ltrim($ordina, '-')], str_starts_with($ordina, '-')));
        $celle = [];

        foreach (array_slice($righe, 0, self::CRM_ESPORTAZIONI_TETTO['trattative']) as $riga) {
            $v = $this->voceTrattativa($riga);
            $nomeDellaPersona = $v['persona'] === null ? null : trim(($v['persona']['nome'] ?? '').' '.($v['persona']['cognome'] ?? ''));
            $celle[] = [
                $v['id'], $v['titolo'], $v['stato'], $v['colore'], $v['valore']['importo'] ?? null, $v['valore']['valuta'] ?? null, $v['probabilita'], $v['pipeline_id'], $v['fase_id'],
                $v['persona']['id'] ?? null, $nomeDellaPersona === '' ? null : $nomeDellaPersona, $v['organizzazione']['id'] ?? null, $v['organizzazione']['nome'] ?? null,
                $v['responsabile_id'], $v['responsabile_id'] === null ? null : ($this->persone[$v['responsabile_id']]['nome'] ?? null),
                $v['chiusura_prevista'], $v['chiusa_il'], $v['motivo_perdita'], $v['archiviata_il'], $v['creata_il'],
            ];
        }

        return $this->uscitaCsvCrm('trattative', ['id', 'titolo', 'stato', 'colore', 'importo', 'valuta', 'probabilita', 'pipeline_id', 'fase_id', 'persona_id', 'persona_nome', 'organizzazione_id', 'organizzazione_nome', 'responsabile_id', 'responsabile_nome', 'chiusura_prevista', 'chiusa_il', 'motivo_perdita', 'archiviata_il', 'creata_il'], $celle);
    }

    /**
     * Il tetto alle esportazioni in corso (#2162) viene dopo il ruolo, l'app e i filtri e prima del freno a ora, che non consuma.
     *
     * @param  array{persona: string, workspace: string}  $chi
     */
    private function frenaLeEsportazioniCrm(array $chi): void
    {
        if ($this->esportazioniOccupate) {
            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) self::CRM_ESPORTAZIONI_IN_CORSO_ATTESA]);
        }

        $this->frena('freni:crm.esportazioni:persona:'.$chi['persona'], self::CRM_ESPORTAZIONI_PERSONA_ALL_ORA, 3600);
        $this->frena('freni:crm.esportazioni:workspace:'.$chi['workspace'], self::CRM_ESPORTAZIONI_WORKSPACE_ALL_ORA, 3600);
    }

    /**
     * @param  list<string>  $intestazione
     * @param  list<list<string|int|float|null>>  $celle
     * @return array{int, string, array<string, string>}
     */
    private function uscitaCsvCrm(string $nome, array $intestazione, array $celle): array
    {
        return [200, "\xEF\xBB\xBF".implode('', array_map(self::rigaCsvCrm(...), [$intestazione, ...$celle])), [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$nome.'-'.gmdate('Y-m-d').'.csv"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]];
    }
}
