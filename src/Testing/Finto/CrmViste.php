<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use stdClass;

/**
 * Il finto delle viste salvate delle pagine dei moduli (#4804): viste.elenca, viste.crea, viste.modifica e viste.elimina
 * (`VisteDeiModuliController` e `Pagine` del backoffice). Come le viste della Board nella forma e nelle regole, ma di una pagina di un
 * modulo (`modulo`, `pagina`, che non cambiano) e col catalogo chiuso dei suoi filtri: uno che la pagina non ha è `campo_estraneo`, quelli
 * di ricerca per testo (`q`, `email`, `telefono`, `nome`) `campo_vietato`. Il modulo deve essere attivo (403 `app_non_attiva`): nell'elenco
 * dopo i parametri, in creazione dopo il corpo, in modifica e in eliminazione dopo la vista (404 per una che non si vede). Tetti: 25
 * personali per persona e 25 condivise per workspace, per pagina (409 `limite_raggiunto` con `ambito`).
 */
trait CrmViste
{
    /** @var array<string, array<string, mixed>> */
    private array $visteModuli = [];

    private const VISTE_MODULI = ['crm' => ['contatti', 'organizzazioni', 'trattative', 'preventivi', 'attivita', 'catalogo'], 'project' => ['wbs', 'risorse'], 'board' => ['board']];

    private const VISTE_SOTTOVISTE = ['wbs' => ['tutti', 'fasi', '2', '3'], 'risorse' => ['elenco', 'assegnazioni', 'uso-nel-tempo']];

    private const VISTE_COLONNE_DI_PROJECT = [
        'wbs' => ['tipo', 'deliverable', 'responsabile', 'definizione', 'qualita', 'dizionario'],
        'risorse' => ['tipo', 'nome', 'ruolo', 'disponibilita', 'prezzo', 'competenze', 'note'],
    ];

    private const VISTE_VIETATI = ['q', 'email', 'telefono', 'nome'];

    private const VISTE_COLONNE = 40;

    private const VISTE_TESTO = 60;

    private const VISTE_NOME_PAGINA = 60;

    private const VISTE_PAGINA_PERSONALI = 25;

    private const VISTE_PAGINA_CONDIVISE = 25;

    private const VISTE_PAGINA_PER_PERSONA_ALL_ORA = 120;

    /**
     * I filtri della pagina nell'ordine in cui si salvano: nome => tipo (`id`, `bool`, `data`, `testo` o i valori ammessi).
     *
     * @return array<string, string|list<string>>
     */
    private static function filtriDellaPaginaDelModulo(string $modulo, string $pagina): array
    {
        $stati = ['lead', 'qualificato', 'cliente', 'perso'];

        return match ($modulo.'/'.$pagina) {
            'crm/contatti' => ['responsabile_id' => 'id', 'stato' => $stati, 'organizzazione_id' => 'id', 'archiviati' => 'bool', 'non_frequentante' => 'bool'],
            'crm/organizzazioni' => ['responsabile_id' => 'id', 'stato' => $stati, 'archiviate' => 'bool'],
            'crm/trattative' => ['pipeline_id' => 'id', 'fase_id' => 'id', 'stato' => ['aperta', 'vinta', 'persa'], 'colore' => ['rose', 'peach', 'sand', 'lemon', 'lime', 'mint', 'sage', 'aqua', 'azure', 'lavender', 'lilac', 'stone'], 'responsabile_id' => 'id', 'persona_id' => 'id', 'organizzazione_id' => 'id', 'chiusa_dal' => 'data', 'tipo' => ['vendita', 'percorso'], 'archiviate' => 'bool'],
            'crm/preventivi' => ['persona_id' => 'id', 'organizzazione_id' => 'id', 'trattativa_id' => 'id', 'stato' => ['bozza', 'inviato', 'visto', 'rifiutato', 'accettato', 'sostituito', 'scaduto'], 'numero' => 'testo'],
            'crm/attivita' => ['responsabile_id' => 'id', 'persona_id' => 'id', 'organizzazione_id' => 'id', 'trattativa_id' => 'id', 'fatta' => 'bool', 'senza_scadenza' => 'bool', 'tipo' => ['chiamata', 'riunione', 'email', 'compito', 'messaggio'], 'scadenza_dal' => 'data', 'scadenza_al' => 'data', 'svolta_dal' => 'data', 'svolta_fino' => 'data'],
            'crm/catalogo' => ['tipo' => ['servizio', 'prodotto', 'abbonamento', 'pacchetto'], 'stato' => ['bozza', 'attiva', 'archiviata'], 'categoria' => 'testo'],
            'project/wbs', 'project/risorse' => ['sottovista' => self::VISTE_SOTTOVISTE[$pagina]],
            'board/board' => ['cartelle' => 'elenco_di_id', 'testo' => 'testo_delle_board'],
            default => [],
        };
    }

    /**
     * Gli ordini che l'elenco della pagina ammette, col segno `-` per il discendente.
     *
     * @return list<string>
     */
    private static function ordiniDellaPaginaDelModulo(string $modulo, string $pagina): array
    {
        $con = fn (array $nomi) => array_merge(...array_map(fn (string $nome) => [$nome, '-'.$nome], $nomi));

        return match ($modulo.'/'.$pagina) {
            'crm/contatti' => $con(['nome', 'creato_il', 'aggiornato_il', 'ultima_attivita_il', 'prossima_scadenza']),
            'crm/organizzazioni' => $con(['nome', 'creata_il', 'aggiornata_il', 'ultima_attivita_il']),
            'crm/trattative' => $con(['posizione', 'titolo', 'valore', 'chiusura_prevista', 'creata_il', 'chiusa_il']),
            'crm/preventivi' => $con(['creato_il']),
            'crm/attivita' => $con(['scadenza', 'creata_il', 'svolta_il']),
            'crm/catalogo' => $con(['nome', 'aggiornata_il', 'prezzo']),
            'project/risorse' => $con(['tipo', 'nome', 'ruolo', 'disponibilita', 'prezzo']),
            default => [],
        };
    }

    /**
     * Le regole del corpo (VisteDeiModuliController::regole): `condivisa`, `ordine`, `colonne` e `filtri`, che è un oggetto chiuso sul
     * catalogo della pagina; ognuno può essere `null`. In creazione anche `modulo`, `pagina` e `nome`.
     *
     * @param  array<mixed>  $corpo
     * @return array<string, mixed>
     */
    private function regoleDelleVisteDeiModuli(array $corpo, string $modulo, string $pagina, bool $creazione): array
    {
        $regole = [
            'condivisa' => ['boolean:strict'],
            'ordine' => ['bail', 'nullable', Rule::in(self::ordiniDellaPaginaDelModulo($modulo, $pagina)), 'string'],
            'colonne' => ['bail', 'nullable', 'array', 'list', 'max:'.self::VISTE_COLONNE],
            'colonne.*' => ['bail', 'string', 'max:'.self::VISTE_COLONNE, 'distinct', ...($modulo === 'project' && isset(self::VISTE_COLONNE_DI_PROJECT[$pagina]) ? [Rule::in(self::VISTE_COLONNE_DI_PROJECT[$pagina])] : [])],
            'filtri' => ['bail', 'array'],
        ];

        foreach (self::VISTE_VIETATI as $vietato) {
            $regole["filtri.{$vietato}"] = ['prohibited'];
        }

        $filtri = is_array($corpo['filtri'] ?? null) ? $corpo['filtri'] : [];

        foreach (self::filtriDellaPaginaDelModulo($modulo, $pagina) as $campo => $tipo) {
            $regole["filtri.{$campo}"] = match (true) {
                $tipo === 'id' => ['bail', 'nullable', 'string', 'max:64'],
                $tipo === 'bool' => ['bail', 'nullable', 'boolean:strict'],
                $tipo === 'data' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
                $tipo === 'testo' => ['bail', 'nullable', 'string', 'max:'.self::VISTE_TESTO],
                $tipo === 'testo_delle_board' => ['bail', 'nullable', 'string', 'max:100'],
                $tipo === 'elenco_di_id' => ['bail', 'nullable', 'array', 'list', 'max:50'],
                is_array($filtri[$campo] ?? null) && $campo !== 'sottovista' => ['bail', 'array', 'list', 'max:'.count((array) $tipo)],
                default => ['bail', 'nullable', Rule::in($tipo), 'string'],
            };

            if ($tipo === 'elenco_di_id' && is_array($filtri[$campo] ?? null)) {
                $regole["filtri.{$campo}.*"] = ['bail', 'string', 'max:64', 'distinct'];
            }

            if (is_array($tipo) && is_array($filtri[$campo] ?? null) && $campo !== 'sottovista') {
                $regole["filtri.{$campo}.*"] = ['bail', Rule::in($tipo), 'string', 'distinct'];
            }
        }

        if ($modulo === 'board' && $pagina === 'board') {
            $regole['colonne.*'] = ['bail', Rule::in(['area', 'schede', 'aggiornata']), 'string', 'distinct'];
        }

        if ($creazione) {
            return [
                'modulo' => ['bail', 'required', Rule::in(array_keys(self::VISTE_MODULI)), 'string'],
                'pagina' => in_array($modulo, array_keys(self::VISTE_MODULI), true)
                    ? ['bail', 'required', Rule::in(self::VISTE_MODULI[$modulo]), 'string']
                    : ['bail', 'required', 'string'],
                'nome' => ['bail', 'required', 'string', 'max:'.self::VISTE_NOME_PAGINA, new NomeScritto],
                ...($modulo === 'project' ? ['progetto_id' => ['bail', 'required', 'string']] : []),
                ...$regole,
            ];
        }

        return ['nome' => ['bail', 'filled', 'string', 'max:'.self::VISTE_NOME_PAGINA, new NomeScritto], ...$regole];
    }

    /**
     * I filtri nella forma con cui si salvano (Pagine::normalizza): nell'ordine del catalogo, senza quelli assenti, nulli o vuoti.
     *
     * @param  array<string, mixed>  $filtri
     * @return array<string, mixed>
     */
    private function filtriDellaVistaDelModulo(string $modulo, string $pagina, array $filtri): array
    {
        $salvati = [];

        foreach (array_keys(self::filtriDellaPaginaDelModulo($modulo, $pagina)) as $campo) {
            $valore = $filtri[$campo] ?? null;

            if ($valore !== null && $valore !== []) {
                $salvati[$campo] = is_array($valore) ? array_values($valore) : $valore;
            }
        }

        return $salvati;
    }

    /**
     * Una vista come la dà il backoffice (Forme::vistaGenerica): `filtri` è un oggetto anche vuoto.
     *
     * @param  array<string, mixed>  $vista
     * @return array<string, mixed>
     */
    private function voceVistaDelModulo(array $vista): array
    {
        return [
            'id' => $vista['id'], 'modulo' => $vista['modulo'], 'pagina' => $vista['pagina'], 'progetto_id' => $vista['progetto_id'], 'nome' => $vista['nome'],
            'filtri' => $vista['filtri'] === [] ? new stdClass : $vista['filtri'],
            'ordine' => $vista['ordine'], 'colonne' => $vista['colonne'],
            'condivisa' => $vista['condivisa'], 'creata_da' => $vista['creata_da'],
            'creata_il' => self::iso($vista['creata_il']), 'aggiornata_il' => self::iso($vista['aggiornata_il']),
        ];
    }

    /** La vista è di una pagina di un modulo, del workspace, viva e visibile alla persona (condivisa, o sua). */
    private function vistaDelModuloVisibile(array $vista, string $workspace, string $persona): bool
    {
        return $vista['workspace'] === $workspace && ! $vista['eliminata'] && ($vista['progetto_id'] === null || isset($this->progettiDiProject[$vista['progetto_id']])) && ($vista['condivisa'] || $vista['creata_da'] === $persona);
    }

    /**
     * La vista del percorso: ogni altra — personale di un altro, anche per un proprietario, di un altro workspace, eliminata, che non c'è —
     * è lo stesso 404 (G74).
     *
     * @return array<string, mixed>
     */
    private function vistaDelModuloDelPercorso(string $id, string $workspace, string $persona): array
    {
        $vista = $this->visteModuli[$id] ?? null;

        return $vista !== null && $this->vistaDelModuloVisibile($vista, $workspace, $persona) ? $vista : throw new Problema('non_trovato');
    }

    /** Il progetto vivo del workspace delle viste di Project: altrimenti 422 `dati_non_validi` su `progetto_id`. */
    private function progettoDelleViste(string $workspace, mixed $id, string $dove): string
    {
        $id = is_string($id) ? strtolower($id) : '';

        if (($this->progettiDiProject[$id]['workspace'] ?? null) !== $workspace) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.progetto_del_workspace'), 'regola' => 'non_trovato', ...($dove === 'query' ? ['parameter' => 'progetto_id'] : ['pointer' => '#/progetto_id'])]]);
        }

        return $id;
    }

    /**
     * Fuori dalla sottovista `elenco` la pagina Risorse di Project non ha né ordine né colonne.
     *
     * @param  array<string, mixed>  $filtri
     * @param  array<mixed>|null  $colonne
     */
    private function vistaDiProjectCoerente(string $modulo, string $pagina, array $filtri, ?string $ordine, ?array $colonne): void
    {
        if ($modulo.'/'.$pagina !== 'project/risorse' || ($filtri['sottovista'] ?? 'elenco') === 'elenco') {
            return;
        }

        foreach (['ordine' => $ordine !== null, 'colonne' => ($colonne ?? []) !== []] as $campo => $pieno) {
            if ($pieno) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.in', ['attribute' => $campo]), 'regola' => 'valore_non_ammesso', 'pointer' => '#/'.$campo]]);
            }
        }
    }

    private function appDelModuloAttiva(string $workspace, string $modulo): void
    {
        if (! $this->appAttiva($workspace, $modulo === 'board' ? 'pm' : $modulo)) {
            throw new Problema('app_non_attiva');
        }
    }

    /** 409 `limite_raggiunto` con `limite` e `ambito` se la persona (o il workspace) ha già il tetto di viste della pagina (Tetti::vistePerPagina). */
    private function tettoDelleVisteDelModulo(string $workspace, string $modulo, string $pagina, string $autore, bool $condivisa, ?string $progetto = null): void
    {
        $viste = array_filter($this->visteModuli, fn (array $vista) => $vista['workspace'] === $workspace && ! $vista['eliminata'] && $vista['modulo'] === $modulo && $vista['pagina'] === $pagina && $vista['progetto_id'] === $progetto);
        $pieno = $condivisa
            ? count(array_filter($viste, fn (array $vista) => $vista['condivisa'])) >= self::VISTE_PAGINA_CONDIVISE
            : count(array_filter($viste, fn (array $vista) => ! $vista['condivisa'] && $vista['creata_da'] === $autore)) >= self::VISTE_PAGINA_PERSONALI;

        if ($pieno) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => $condivisa ? self::VISTE_PAGINA_CONDIVISE : self::VISTE_PAGINA_PERSONALI, 'ambito' => $condivisa ? 'condivisa' : 'personale'], limite: 'viste_per_pagina');
        }
    }

    /**
     * viste.elenca: le viste condivise del modulo (e della pagina, se detta) e le personali della persona, in ordine di nome e poi di id, a
     * cursore. I parametri si validano prima dell'app (422 poi 403); il cursore di una vista che la persona non vede è 422 sul parametro.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaVisteDeiModuli(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);
        $query = self::query($richiesta);
        $modulo = isset($query['modulo']) && is_string($query['modulo']) ? $query['modulo'] : '';
        $progetto = $modulo === 'project' ? (is_string($query['progetto_id'] ?? null) ? strtolower($query['progetto_id']) : '') : null;
        $visibile = fn (array $vista) => $this->vistaDelModuloVisibile($vista, $chi['workspace'], $chi['persona']);
        $dove = fn (array $vista) => $vista['modulo'] === $modulo && $vista['progetto_id'] === $progetto && (! isset($query['pagina']) || $vista['pagina'] === $query['pagina']);

        return $this->pagina($richiesta, 'viste.elenca:'.$chi['workspace'].':'.$chi['persona'].':'.$modulo.':'.($query['pagina'] ?? '').':'.$progetto, 'id',
            function () use ($chi, $modulo, $progetto, $visibile, $dove) {
                // Dopo le regole, come nel backoffice: senza `progetto_id` è `obbligatorio`, non `non_trovato`.
                if ($modulo === 'project') {
                    $this->progettoDelleViste($chi['workspace'], $progetto, 'query');
                }

                $this->appDelModuloAttiva($chi['workspace'], $modulo);

                return array_map($this->voceVistaDelModulo(...), array_values(array_filter($this->visteModuli, fn (array $vista) => $visibile($vista) && $dove($vista))));
            },
            self::perNomeEId(...),
            fn (string $id) => isset($this->visteModuli[$id]) && ! $this->visteModuli[$id]['eliminata'] && $this->visteModuli[$id]['workspace'] === $chi['workspace']
                && ($this->visteModuli[$id]['condivisa'] || $this->visteModuli[$id]['creata_da'] === $chi['persona']) && $dove($this->visteModuli[$id])
                ? self::perNomeEId($this->visteModuli[$id]) : null,
            regole: [
                'modulo' => ['bail', 'required', Rule::in(array_keys(self::VISTE_MODULI)), 'string'],
                'pagina' => ['bail', 'sometimes', Rule::in(self::VISTE_MODULI[$modulo] ?? []), 'string'],
                'progetto_id' => $modulo === 'project' ? ['bail', 'required', 'string'] : ['prohibited'],
            ]);
    }

    /**
     * viste.crea. Nell'ordine del backoffice: il ruolo (403), la Idempotency-Key, il freno per persona (429), il corpo (422), l'app (403),
     * il tetto (409 con `limite` e `ambito`). Nessuna `Location`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaVistaDelModulo(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);

        return $this->conIdempotenza($richiesta, 'viste.crea', $chi, ['corpo' => $corpo], function () use ($chi, $corpo) {
            $this->frena('viste.crea:persona:'.$chi['persona'], self::VISTE_PAGINA_PER_PERSONA_ALL_ORA, self::ORA);
            $modulo = is_string($corpo['modulo'] ?? null) ? $corpo['modulo'] : '';
            $pagina = is_string($corpo['pagina'] ?? null) ? $corpo['pagina'] : '';
            $campi = $this->testi->validaCorpo($corpo, $this->regoleDelleVisteDeiModuli($corpo, $modulo, $pagina, true));
            $progetto = $campi['modulo'] === 'project' ? $this->progettoDelleViste($chi['workspace'], $campi['progetto_id'], 'corpo') : null;
            $this->vistaDiProjectCoerente($campi['modulo'], $campi['pagina'], $campi['filtri'] ?? [], $campi['ordine'] ?? null, $campi['colonne'] ?? null);
            $this->appDelModuloAttiva($chi['workspace'], $campi['modulo']);
            $condivisa = $campi['condivisa'] ?? false;
            $this->tettoDelleVisteDelModulo($chi['workspace'], $campi['modulo'], $campi['pagina'], $chi['persona'], $condivisa, $progetto);

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $this->visteModuli[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'modulo' => $campi['modulo'], 'pagina' => $campi['pagina'], 'progetto_id' => $progetto,
                'nome' => trim((string) $campi['nome']), 'filtri' => $this->filtriDellaVistaDelModulo($campi['modulo'], $campi['pagina'], $campi['filtri'] ?? []),
                'ordine' => $campi['ordine'] ?? null, 'colonne' => isset($campi['colonne']) ? array_values($campi['colonne']) : null,
                'condivisa' => $condivisa, 'creata_da' => $chi['persona'], 'creata_il' => $ora, 'aggiornata_il' => $ora, 'eliminata' => false,
            ];

            return [201, ['data' => $this->voceVistaDelModulo($this->visteModuli[$id])], []];
        });
    }

    /**
     * viste.modifica: nome, filtri (sostituiti per intero), ordine, colonne o condivisione, come JSON Merge Patch; `modulo` e `pagina` non
     * cambiano (422 `campo_estraneo`). La vista si cerca prima del corpo (404) e l'app prima del corpo (403). Un corpo senza campi è 422 sul
     * corpo intero; uno che non cambia niente non scrive. Rendere condivisa una personale conta nel tetto delle condivise, renderla
     * personale in quello personale dell'autore.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaVistaDelModulo(Request $richiesta, array $corpo, string $vista): array
    {
        $chi = $this->conWorkspace($richiesta);
        $corrente = $this->vistaDelModuloDelPercorso($vista, $chi['workspace'], $chi['persona']);
        $this->appDelModuloAttiva($chi['workspace'], $corrente['modulo']);
        $regole = $this->regoleDelleVisteDeiModuli($corpo, $corrente['modulo'], $corrente['pagina'], false);
        $campi = $this->testi->validaCorpo($corpo, $regole);

        if ($campi === []) {
            $ammessi = array_values(array_unique(array_map(fn (string $chiave) => explode('.', $chiave, 2)[0], array_keys($regole))));

            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', $ammessi)]), 'regola' => 'obbligatorio', 'pointer' => '#']]);
        }

        $cambi = [];

        if (array_key_exists('nome', $campi) && trim((string) $campi['nome']) !== $corrente['nome']) {
            $cambi['nome'] = trim((string) $campi['nome']);
        }

        if (array_key_exists('filtri', $campi) && ($filtri = $this->filtriDellaVistaDelModulo($corrente['modulo'], $corrente['pagina'], $campi['filtri'] ?? [])) !== $corrente['filtri']) {
            $cambi['filtri'] = $filtri;
        }

        if (array_key_exists('ordine', $campi) && $campi['ordine'] !== $corrente['ordine']) {
            $cambi['ordine'] = $campi['ordine'];
        }

        if (array_key_exists('colonne', $campi) && ($colonne = $campi['colonne'] === null ? null : array_values($campi['colonne'])) !== $corrente['colonne']) {
            $cambi['colonne'] = $colonne;
        }

        $dopo = [...$corrente, ...$cambi];
        $this->vistaDiProjectCoerente($dopo['modulo'], $dopo['pagina'], $dopo['filtri'], $dopo['ordine'], $dopo['colonne']);

        if (array_key_exists('condivisa', $campi) && $campi['condivisa'] !== $corrente['condivisa']) {
            $this->tettoDelleVisteDelModulo($chi['workspace'], $corrente['modulo'], $corrente['pagina'], $corrente['creata_da'], $campi['condivisa'], $corrente['progetto_id']);
            $cambi['condivisa'] = $campi['condivisa'];
        }

        if ($cambi !== []) {
            $this->visteModuli[$vista] = [...$corrente, ...$cambi, 'aggiornata_il' => now()->toImmutable()->startOfMillisecond()];
        }

        return [200, ['data' => $this->voceVistaDelModulo($this->visteModuli[$vista])]];
    }

    /**
     * viste.elimina: toglie la vista, 204. Una personale di un altro è 404; l'app si controlla dopo la vista.
     *
     * @return array{int, null}
     */
    private function eliminaVistaDelModulo(Request $richiesta, string $vista): array
    {
        $chi = $this->conWorkspace($richiesta);
        $corrente = $this->vistaDelModuloDelPercorso($vista, $chi['workspace'], $chi['persona']);
        $this->appDelModuloAttiva($chi['workspace'], $corrente['modulo']);
        $this->visteModuli[$vista] = [...$corrente, 'eliminata' => true];

        return [204, null];
    }
}
