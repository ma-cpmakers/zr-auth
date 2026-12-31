<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * I workspace dei clienti nel backoffice finto (#3255, F3.1, F3.8): `staff.workspace.elenca` e `staff.workspace.ricerca.crea`, per il frontend dello staff (zr-superadmin). Le regole sono
 * quelle di `Staff`: il client firmato, il gettone dello staff, il ruolo (superadmin e supporto), il perimetro `solo_uat` (i workspace il cui proprietario ha un'email `uat+*@castroandpartners.com`).
 * Il termine di ricerca non sta nell'URL: `q`, `nome`, `indirizzo` e `azienda` nella query sono 422 sul parametro. Leggere conta nel tetto delle pagine letture e non scrive nel registro dello staff.
 * La scheda (#3256, F3b) aggiunge `consumi`, `eliminazione` e `fatturazione` e, a differenza dell'elenco, lascia una riga nel registro dello staff; la apre anche la fatturazione. Il finto non ha prenotazioni di Bookings: `prenotazioni_n` è 0.
 * Ogni campo che il vero manda `null` il finto lo manda `null` (il proprietario di un workspace che non ne ha uno, il cognome). Lo stato `sospeso` c'è dal #3261, con la precedenza `in_eliminazione`, poi `sospeso`, poi `attivo`.
 */
trait StaffWorkspace
{
    private const STATI_DEL_WORKSPACE = ['attivo', 'sospeso', 'in_eliminazione'];

    /** I valori di `ordina` di staff.workspace.elenca e della sua ricerca (#4299): il segno `-` è la direzione, `-creato_il` l'ordine di sempre. */
    private const ORDINI_DEI_WORKSPACE = ['azienda', '-creato_il'];

    /** @var array<string, array{motivo: string, nota: ?string, dal: \Carbon\CarbonImmutable}> la sospensione viva dello staff (#3261), per workspace */
    private array $sospensioniWorkspace = [];

    /** @var array<string, \Carbon\CarbonImmutable> quando è nato ogni workspace, per workspace */
    private array $workspaceCreatoIl = [];

    /** @var array<string, string> il workspace che ha lasciato ogni indirizzo (#3257), per indirizzo: non si riassegna a nessun altro */
    private array $indirizziRiservati = [];

    // ── I workspace ────────────────────────────────────────────────────────────────────

    /** @return array{int, array<string, mixed>} */
    private function elencaIWorkspaceDelloStaff(Request $richiesta): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin', 'supporto']);
        $this->contaLaLettura($chi);
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'limite' => ['sometimes', 'integer', 'between:1,'.self::LIMITE_MASSIMO_DELLO_STAFF],
            'cursore' => ['sometimes', 'string', $this->regolaDelCursoreDelloStaff($this->listaDeiWorkspace(self::query($richiesta)))],
            // `stato` accetta più voci separate da virgola, in OR (#486 del backoffice); `app` è un codice del catalogo: i workspace dove quell'app si può usare. Anche nel corpo di ricerca `stato` porta più voci; `app` nel corpo non c'è.
            'stato' => Multipli::regola($this->testi, ammessi: self::STATI_DEL_WORKSPACE),
            'app' => ['bail', 'sometimes', 'string', 'in:'.implode(',', array_keys(self::CATALOGO))],
            'proprietario' => ['bail', 'sometimes', 'required', 'string', 'ulid'],
            'ordina' => ['bail', 'sometimes', 'required', 'string', 'in:'.implode(',', self::ORDINI_DEI_WORKSPACE)],
            'prova' => $this->regolaDellaProva(),
            'q' => ['prohibited'],
            'nome' => ['prohibited'],
            'indirizzo' => ['prohibited'],
            'azienda' => ['prohibited'],
        ]);

        return $this->impaginaIWorkspace($query, $this->listaDeiWorkspace(self::query($richiesta)), $this->righeDeiWorkspace($chi, array_intersect_key($query, ['stato' => 1, 'app' => 1, 'proprietario' => 1, 'prova' => 1])));
    }

    /**
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function cercaIWorkspaceDelloStaff(Request $richiesta, array $corpo): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin', 'supporto']);
        $this->contaLaLettura($chi);
        $campi = array_filter($this->testi->validaStretta($corpo, [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'stato' => Multipli::regola($this->testi, ammessi: self::STATI_DEL_WORKSPACE),
            'proprietario' => ['sometimes', 'nullable', 'string', 'ulid'],
            'ordina' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', self::ORDINI_DEI_WORKSPACE)],
            'prova' => $this->regolaDellaProva(true),
            'limite' => ['sometimes', 'nullable', 'integer:strict', 'between:1,'.self::LIMITE_MASSIMO_DELLO_STAFF],
            'cursore' => ['sometimes', 'nullable', 'string'],
        ]), fn (mixed $valore) => $valore !== null);
        // `stato` può portare più voci: ripulito come Multipli::testo (il cursore ne legge l'insieme: improntaDeiFiltriDeiWorkspace).
        $campi = array_filter(array_replace($campi, isset($campi['stato']) ? ['stato' => Multipli::testo($campi['stato'])] : []), fn (mixed $valore) => $valore !== null);
        $filtri = array_diff_key($campi, ['limite' => 1, 'cursore' => 1, 'ordina' => 1]);
        // Il cursore è di questa ricerca, di questi filtri e di questo ordine: con altri non vale (422 su #/cursore).
        $lista = 'staff.workspace.ricerca:'.$this->improntaDeiFiltriDeiWorkspace($filtri).$this->ordineDeiWorkspace($campi['ordina'] ?? null)[1];

        $this->parametriDelCorpo = true;

        try {
            return $this->impaginaIWorkspace($campi, $lista, $this->righeDeiWorkspace($chi, $filtri));
        } finally {
            $this->parametriDelCorpo = false;
        }
    }

    /**
     * La scheda di un workspace: la riga dell'elenco più i consumi, l'eliminazione e la fatturazione dell'azienda. Un id che non c'è, o fuori dal perimetro di chi è solo_uat, è 404 e non scrive nel registro.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraUnWorkspaceDelloStaff(Request $richiesta, string $id): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin', 'supporto', 'fatturazione']);
        $id = strtolower($id);

        if (! isset($this->workspace[$id]) || ($chi['solo_uat'] && ! $this->proprietarioDiProva($id))) {
            throw new Problema('non_trovato');
        }

        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.mostra', 'workspace', $id);

        return [200, ['data' => $this->schedaDelWorkspace($id)]];
    }

    /**
     * staff.workspace.modifica (#3257, StaffWorkspaceController::modifica): il `nome` e/o l'`indirizzo` (lo slug) di un workspace, come JSON Merge Patch. Solo il superadmin. Nell'ordine del backoffice: il
     * ruolo, il workspace (404; fuori dal perimetro di chi è solo_uat è lo stesso 404), il corpo (422: almeno un campo, un estraneo, un valore vuoto o `null`), l'indirizzo di un altro workspace o lasciato da un
     * altro (409 `indirizzo_gia_preso`). Un valore uguale a quello di prima risponde 200 e non scrive niente; un cambio vero lascia una riga nel registro dello staff (nei campi i nomi cambiati) e riserva
     * l'indirizzo lasciato: chi lo ha lasciato lo può riprendere, nessun altro. Risponde con la scheda. Nessun avviso a nessuno.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaUnWorkspaceDelloStaff(Request $richiesta, array $corpo, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $regole = [
            'nome' => ['filled', 'string', 'max:255', new NomeScritto],
            'indirizzo' => ['filled', 'string', 'min:3', 'max:47', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
        ];
        $campi = $this->testi->validaStretta($corpo, $regole);

        if ($campi === []) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', array_keys($regole))]), 'regola' => 'obbligatorio', 'pointer' => '#']]);
        }

        $cambiati = [];

        if (isset($campi['nome']) && $campi['nome'] !== $this->workspace[$id]['nome']) {
            $cambiati[] = 'nome';
        }

        if (isset($campi['indirizzo']) && $campi['indirizzo'] !== $this->workspace[$id]['slug']) {
            $preso = array_filter($this->workspace, fn (array $altro, string $altroId) => $altroId !== $id && $altro['slug'] === $campi['indirizzo'], ARRAY_FILTER_USE_BOTH) !== []
                || (isset($this->indirizziRiservati[$campi['indirizzo']]) && $this->indirizziRiservati[$campi['indirizzo']] !== $id);

            if ($preso) {
                throw new Problema('indirizzo_gia_preso');
            }

            $cambiati[] = 'indirizzo';
        }

        if ($cambiati !== []) {
            if (in_array('nome', $cambiati, true)) {
                $this->workspace[$id]['nome'] = $campi['nome'];
            }

            if (in_array('indirizzo', $cambiati, true)) {
                $this->indirizziRiservati[$this->workspace[$id]['slug']] ??= $id;
                $this->workspace[$id]['slug'] = $campi['indirizzo'];
            }

            $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.modifica', 'workspace', $id, $cambiati);
        }

        return [200, ['data' => $this->schedaDelWorkspace($id)]];
    }

    /**
     * La scheda di un workspace: la riga dell'elenco più i consumi, l'eliminazione e la fatturazione dell'azienda.
     *
     * @return array<string, mixed>
     */
    private function schedaDelWorkspace(string $id): array
    {
        $riga = $this->rigaDelWorkspace($id);
        $azienda = $this->workspace[$id]['azienda_id'] ?? null;
        $dati = $azienda === null ? [] : ($this->datiAziende[$azienda] ?? []);

        return $riga + [
            'consumi' => [
                'membri_n' => $riga['membri_n'],
                'board_n' => count(array_filter($this->boards, fn (array $board) => $board['workspace'] === $id)),
                'schede_n' => count(array_filter($this->schede, fn (array $scheda) => $scheda['workspace'] === $id)),
                'contatti_n' => count(array_filter($this->crm['persone'], fn (array $persona) => $persona['workspace'] === $id && ! ($persona['eliminata'] ?? false))),
                'prenotazioni_n' => 0,
            ],
            'sospensione' => isset($this->sospensioniWorkspace[$id]) ? ['motivo' => $this->sospensioniWorkspace[$id]['motivo'], 'nota' => $this->sospensioniWorkspace[$id]['nota'], 'dal' => self::iso($this->sospensioniWorkspace[$id]['dal'])] : null,
            'eliminazione' => isset($this->eliminazioni[$id]) && $this->eliminazioni[$id]->isFuture() ? ['prevista_il' => self::iso($this->eliminazioni[$id])] : null,
            'fatturazione' => $azienda === null || ! isset($this->aziende[$azienda]) ? null : ['partita_iva' => $dati['partita_iva'] ?? null, 'paese' => $dati['paese'] ?? null, 'valuta' => $dati['valuta'] ?? null],
        ];
    }

    /**
     * staff.workspace.app.elenca (#3259, StaffWorkspaceAppController::elenca): le app che il workspace può avere (quelle `disponibili` del catalogo), in ordine di codice, ognuna con `codice` e
     * `attiva`. Superadmin e supporto; un workspace che non c'è o fuori dal perimetro di chi è solo_uat è 404. Una lettura: conta nel tetto e non scrive nel registro dello staff.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaLeAppDelWorkspaceDelloStaff(Request $richiesta, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin', 'supporto']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $this->contaLaLettura($chi);
        $lista = 'staff.workspace.app.elenca';
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'limite' => ['sometimes', 'integer', 'between:1,'.self::LIMITE_MASSIMO_DELLO_STAFF],
            'cursore' => ['sometimes', 'string', function (string $attributo, mixed $valore, \Closure $fail) use ($lista) {
                if ($this->leggiPosizione($lista, ['codice'], $valore) === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.cursore')->translate();
                }
            }],
        ]);
        $voci = [];

        foreach ($this->appDisponibiliPer($id) as $codice) {
            $voci[] = ['codice' => $codice, 'attiva' => $this->appAttiva($id, $codice)];
        }

        $query['limite'] ??= self::LIMITE_DELLO_STAFF;

        return $this->impagina($query, $lista, 'codice', $voci, fn (array $voce) => [$voce['codice']], fn (string $codice) => [$codice]);
    }

    /**
     * staff.workspace.app.modifica (#3259, StaffWorkspaceAppController::modifica): accende o spegne un'app (`attiva`, un booleano vero). Solo il superadmin. Nell'ordine del backoffice: il ruolo, il
     * workspace (404), l'app del catalogo (404), il corpo (422), un'app in arrivo (409 `app_in_arrivo`). Lo stato che ha già risponde 200 e non scrive niente; un cambio vero lascia una riga nel
     * registro dello staff (bersaglio `workspace`, nei campi il codice dell'app). Nessun avviso a nessuno.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaLeAppDelWorkspaceDelloStaff(Request $richiesta, array $corpo, string $workspace, string $app): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);

        if (! isset(self::CATALOGO[$app])) {
            throw new Problema('non_trovato');
        }

        $attiva = (bool) $this->testi->validaStretta($corpo, ['attiva' => ['required', 'boolean:strict']])['attiva'];

        if (! in_array($app, $this->appDisponibiliPer($id), true)) {
            throw new Problema('app_in_arrivo');
        }

        if ($attiva !== isset($this->attive[$id][$app])) {
            $attiva ? $this->attive[$id][$app] = true : $this->attive[$id] = array_diff_key($this->attive[$id] ?? [], [$app => 1]);
            $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.app.modifica', 'workspace', $id, [$app]);
        }

        return [200, ['data' => ['codice' => $app, 'attiva' => $attiva]]];
    }

    /**
     * staff.workspace.membri.elenca (#3258, StaffWorkspaceMembriController::elenca): i membri del workspace dal primo entrato, ognuno con la persona (`utente`: id, nome, cognome, email), il
     * `ruolo` e `creato_il`. Superadmin e supporto. Nell'ordine del backoffice: il ruolo, la query (422), il workspace (404; fuori dal perimetro di chi è solo_uat è lo stesso 404). Aprire l'elenco
     * è un'azione registrata, come la scheda: una riga nel registro dello staff, e un 404 non ne lascia.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaIMembriDelWorkspaceDelloStaff(Request $richiesta, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin', 'supporto']);
        $lista = 'staff.workspace.membri.elenca:'.strtolower($workspace);
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'limite' => ['sometimes', 'integer', 'between:1,'.self::LIMITE_MASSIMO_DELLO_STAFF],
            'cursore' => ['sometimes', 'string', function (string $attributo, mixed $valore, \Closure $fail) use ($lista) {
                if ($this->leggiPosizione($lista, ['id'], $valore) === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.cursore')->translate();
                }
            }],
        ]);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.membri.elenca', 'workspace', $id);
        $voci = [];

        foreach ($this->membri[$id] ?? [] as $persona => $ruolo) {
            $voci[] = ['id' => $persona] + $this->voceDelMembroPerLoStaff($id, $persona);
        }

        $query['limite'] ??= self::LIMITE_DELLO_STAFF;
        [$stato, $corpo] = $this->impagina(
            $query, $lista, 'id', $voci,
            fn (array $voce) => [$voce['creato_il'], $voce['id']],
            fn (string $persona) => isset($this->membri[$id][$persona]) ? [self::iso($this->entrati[$id][$persona]), $persona] : null,
        );
        $corpo['data'] = array_map(fn (array $voce) => array_diff_key($voce, ['id' => 1]), $corpo['data']);

        return [$stato, $corpo];
    }

    /**
     * staff.workspace.membri.modifica (#3258, StaffWorkspaceMembriController::modifica): il ruolo di un membro, `amministratore` o `membro`. Solo il superadmin. Nell'ordine del backoffice: il ruolo, il
     * workspace (404), il membro (404), il corpo (422: `proprietario` non è ammesso, nessuno lo diventa da qui), il proprietario (409 `proprieta_da_trasferire`). Lo stesso ruolo di prima risponde 200 e
     * non scrive niente; un cambio vero lascia una riga nel registro dello staff (nei campi `ruolo`). Nessun avviso a nessuno.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaIlRuoloDiUnMembroDelloStaff(Request $richiesta, array $corpo, string $workspace, string $utente): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $persona = $this->membroDelloStaff($id, $utente);
        $ruolo = (string) $this->testi->validaStretta($corpo, ['ruolo' => ['required', 'string', Rule::in(['amministratore', 'membro'])]])['ruolo'];

        if ($this->membri[$id][$persona] === 'proprietario') {
            throw new Problema('proprieta_da_trasferire');
        }

        if ($this->membri[$id][$persona] !== $ruolo) {
            $this->membri[$id][$persona] = $ruolo;
            $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.membri.modifica', 'workspace', $id, ['ruolo']);
        }

        return [200, ['data' => $this->voceDelMembroPerLoStaff($id, $persona)]];
    }

    /**
     * staff.workspace.membri.elimina (#3258, StaffWorkspaceMembriController::elimina): toglie un membro (204). Solo il superadmin. Il workspace (404), il membro (404, anche la seconda volta), il
     * proprietario (409 `proprieta_da_trasferire`). Una riga nel registro dello staff; nessun avviso a nessuno.
     *
     * @return array{int, null}
     */
    private function eliminaUnMembroDelloStaff(Request $richiesta, string $workspace, string $utente): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $persona = $this->membroDelloStaff($id, $utente);

        if ($this->membri[$id][$persona] === 'proprietario') {
            throw new Problema('proprieta_da_trasferire');
        }

        $this->togliIlMembro($id, $persona);
        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.membri.elimina', 'workspace', $id);

        return [204, null];
    }

    /**
     * staff.workspace.sospensione.crea (#3261, StaffWorkspaceSospensioneController::crea): solo il superadmin. Nell'ordine del backoffice: il workspace (404), il corpo (422: `motivo` dell'elenco della
     * sospensione di una persona e `nota` facoltativa di al più 500 caratteri), il tetto delle azioni sensibili, poi `409` `gia_sospeso`. Risponde 201 con `{motivo, nota, dal}`; una riga nel registro dello
     * staff col motivo, mai la nota; nessun avviso a nessuno e nessun gettone si chiude.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function sospendiUnWorkspaceDelloStaff(Request $richiesta, array $corpo, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $dati = $this->testi->validaStretta($corpo, [
            'motivo' => ['required', 'string', 'in:segnalazione_abuso,pagamento_non_riuscito,accesso_sospetto,altro'],
            'nota' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $this->contaUnaAzioneSensibile($chi);

        if (isset($this->sospensioniWorkspace[$id])) {
            throw new Problema('gia_sospeso');
        }

        $this->sospensioniWorkspace[$id] = ['motivo' => $dati['motivo'], 'nota' => $dati['nota'] ?? null, 'dal' => now()->toImmutable()->startOfMillisecond()];
        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.sospensione.crea', 'workspace', $id, null, $dati['motivo']);

        return [201, ['data' => ['motivo' => $dati['motivo'], 'nota' => $dati['nota'] ?? null, 'dal' => self::iso($this->sospensioniWorkspace[$id]['dal'])]]];
    }

    /**
     * staff.workspace.sospensione.elimina (#3261): riattiva. Solo il superadmin; un workspace che non è sospeso è `404`. 204; una riga nel registro dello staff.
     *
     * @return array{int, null}
     */
    private function riattivaUnWorkspaceDelloStaff(Request $richiesta, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $this->contaUnaAzioneSensibile($chi);

        if (! isset($this->sospensioniWorkspace[$id])) {
            throw new Problema('non_trovato');
        }

        unset($this->sospensioniWorkspace[$id]);
        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.sospensione.elimina', 'workspace', $id);

        return [204, null];
    }

    /**
     * staff.workspace.proprietario.modifica (#3260, StaffWorkspaceProprietarioController::modifica): lo staff passa la proprietà a un altro membro, con un `motivo` dell'elenco chiuso del registro dello
     * staff. Solo il superadmin. Nell'ordine del backoffice: il workspace (404), il corpo (422: `utente` e `motivo`), l'eliminazione programmata (409 `workspace_in_eliminazione`), chi è già il
     * proprietario (422 `valore_non_ammesso` su `#/utente`), chi non è membro o ha chiesto di eliminare l'account (422 `non_trovato`, lo stesso testo di un id inventato). Il vecchio proprietario diventa
     * amministratore. Risponde 200 col nuovo proprietario; una riga nel registro dello staff (nei campi `proprietario`, col motivo); nessun avviso a nessuno.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function passaLaProprietaDelloStaff(Request $richiesta, array $corpo, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $dati = $this->testi->validaStretta($corpo, [
            'utente' => ['bail', 'required', 'string', 'ulid'],
            'motivo' => ['required', 'string', Rule::in(['assistenza', 'problema_tecnico', 'sicurezza', 'verifica_account'])],
        ]);
        $scelto = strtolower((string) $dati['utente']);
        $this->rifiutaSeInEliminazione($id);
        $vecchio = array_search('proprietario', $this->membri[$id], true);

        if ($scelto === $vecchio) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.utente_gia_proprietario'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/utente']]);
        }

        if (! isset($this->membri[$id][$scelto]) || isset($this->eliminazioniPersona[$scelto])) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.utente_del_workspace'), 'regola' => 'non_trovato', 'pointer' => '#/utente']]);
        }

        // Un ospite è in sola visualizzazione (#3366): non diventa proprietario, nemmeno per lo staff.
        if ($this->membri[$id][$scelto] === 'ospite') {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.utente_ospite'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/utente']]);
        }

        if (is_string($vecchio)) {
            $this->membri[$id][$vecchio] = 'amministratore';
        }

        $this->membri[$id][$scelto] = 'proprietario';
        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.proprietario.modifica', 'workspace', $id, ['proprietario'], (string) $dati['motivo']);

        return [200, ['data' => $this->voceDelMembroPerLoStaff($id, $scelto)]];
    }

    /**
     * staff.workspace.eliminazione.crea (#3263, StaffWorkspaceEliminazioneController::crea): lo staff pianifica l'eliminazione del workspace fra 30 giorni, con un `motivo` dell'elenco chiuso del
     * registro dello staff. Solo il superadmin. Nell'ordine del backoffice: il workspace (404), il corpo (422), il freno delle azioni sensibili (429). Già pianificata, anche dal proprietario: 202 con la
     * stessa data, senza scrivere la riga né quella del registro. L'ultimo workspace di una persona si può eliminare. Nessun avviso a nessuno. Risponde 202 con `eliminazione_il`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function pianificaLEliminazioneDelloStaff(Request $richiesta, array $corpo, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $dati = $this->testi->validaStretta($corpo, [
            'motivo' => ['required', 'string', Rule::in(['assistenza', 'problema_tecnico', 'sicurezza', 'verifica_account'])],
        ]);
        $this->contaUnaAzioneSensibile($chi);

        if (! isset($this->eliminazioni[$id])) {
            $this->eliminazioni[$id] = now()->toImmutable()->startOfMillisecond()->addDays(30);
            $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.eliminazione.crea', 'workspace', $id, null, (string) $dati['motivo']);
        }

        return [202, ['data' => ['eliminazione_il' => self::iso($this->eliminazioni[$id])]]];
    }

    /**
     * staff.workspace.eliminazione.elimina (#3263, StaffWorkspaceEliminazioneController::elimina): annulla l'eliminazione pianificata (204), anche se l'aveva chiesta il proprietario. Solo il
     * superadmin. Il workspace (404), il freno delle azioni sensibili (429), l'eliminazione (404 se non c'è, anche la seconda volta). Una riga nel registro dello staff; nessuna mail di ripristino.
     *
     * @return array{int, null}
     */
    private function annullaLEliminazioneDelloStaff(Request $richiesta, string $workspace): array
    {
        [, $chi] = $this->autenticaLoStaff($richiesta, ['superadmin']);
        $id = $this->workspaceDelloStaff($chi, $workspace);
        $this->contaUnaAzioneSensibile($chi);

        if (! isset($this->eliminazioni[$id])) {
            throw new Problema('non_trovato');
        }

        unset($this->eliminazioni[$id], $this->eliminatiDa[$id], $this->eliminazioniConAccount[$id]);
        $this->scriviNelRegistroDelloStaff($chi, 'staff.workspace.eliminazione.elimina', 'workspace', $id);

        return [204, null];
    }

    /** L'id di una persona che è membro di quel workspace, o 404: di un altro workspace, tolta o inventata è lo stesso 404. */
    private function membroDelloStaff(string $workspace, string $utente): string
    {
        $utente = strtolower($utente);

        if (! isset($this->membri[$workspace][$utente])) {
            throw new Problema('non_trovato');
        }

        return $utente;
    }

    /**
     * La riga di un membro per lo staff: `utente` (id, nome, cognome, email), `ruolo` e `creato_il`. Mai altro.
     *
     * @return array{utente: array<string, string|null>, ruolo: string, creato_il: string}
     */
    private function voceDelMembroPerLoStaff(string $workspace, string $persona): array
    {
        $dati = $this->persone[$persona] ?? [];

        return [
            'utente' => ['id' => $persona, 'nome' => $dati['nome'] ?? null, 'cognome' => $dati['cognome'] ?? null, 'email' => $dati['email'] ?? null],
            'ruolo' => $this->membri[$workspace][$persona],
            'creato_il' => self::iso($this->entrati[$workspace][$persona]),
        ];
    }

    /** L'id di un workspace che c'è e che chi chiama vede (solo_uat: il suo perimetro); se no 404. */
    private function workspaceDelloStaff(array $chi, string $id): string
    {
        $id = strtolower($id);

        if (! isset($this->workspace[$id]) || ($chi['solo_uat'] && ! $this->proprietarioDiProva($id))) {
            throw new Problema('non_trovato');
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $query  `limite` e `cursore`, già validati
     * @param  list<array<string, mixed>>  $righe
     * @return array{int, array<string, mixed>}
     */
    private function impaginaIWorkspace(array $query, string $lista, array $righe): array
    {
        $query['limite'] ??= self::LIMITE_DELLO_STAFF;

        // Per `azienda`: chi non ha l'azienda in fondo, poi azienda, nome e id senza distinguere le maiuscole, dall'alto in basso; di sempre, dal più recente (#4299).
        if (($query['ordina'] ?? null) === 'azienda') {
            $posizione = fn (array $voce) => [$voce['azienda'] === null ? '1' : '0', Str::lower(Str::ascii((string) $voce['azienda'])), Str::lower(Str::ascii($voce['nome'])), $voce['id']];

            return $this->impagina($query, $lista, 'id', $righe, $posizione, fn (string $id) => isset($this->workspace[$id]) ? $posizione($this->rigaDelWorkspace($id)) : null);
        }

        return $this->impagina(
            $query, $lista, 'id', $righe,
            fn (array $voce) => [$voce['creato_il'], $voce['id']],
            fn (string $id) => isset($this->workspace[$id]) ? [self::iso($this->creatoIlDelWorkspace($id)), $id] : null,
            true,
        );
    }

    /**
     * La lista del cursore di staff.workspace.elenca: legata ai filtri `stato`, `app`, `proprietario` e `prova` e all'ordine con cui è nato, così preso con altri è 422 su `cursore` (#4299, #4305).
     *
     * @param  array<mixed>  $query  la query grezza
     */
    private function listaDeiWorkspace(array $query): string
    {
        return 'staff.workspace:'.$this->improntaDeiFiltriDeiWorkspace($query).$this->ordineDeiWorkspace($query['ordina'] ?? null)[1];
    }

    /**
     * I filtri come li legge il backoffice (FiltriDeiWorkspace::impronta): le parole di `q`, `stato` (l'insieme delle voci), l'id di `proprietario` in minuscolo e `prova` solo se esclude. L'ordine dei parametri, le maiuscole
     * dell'id e `prova=includi` non cambiano il cursore. I valori non sono ancora validati.
     *
     * @param  array<mixed>  $filtri
     */
    private function improntaDeiFiltriDeiWorkspace(array $filtri): string
    {
        $testo = fn (string $nome) => is_string($filtri[$nome] ?? null) ? $filtri[$nome] : null;
        $parole = preg_split('/\s+/u', Str::lower((string) $testo('q')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $proprietario = $testo('proprietario');
        $app = $testo('app');

        // `stato` entra come insieme (in minuscolo, ordinato, senza ripetizioni: Multipli::insieme), così lo stesso insieme in un altro ordine è lo stesso cursore.
        return sha1((string) json_encode([$parole, Multipli::insieme($testo('stato')), $proprietario === null ? null : strtolower($proprietario), $this->escludiLaProva(array_filter(['prova' => $testo('prova')])), ...($app === null ? [] : ['app', $app])], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * L'ordine di una lista di workspace: il valore (`azienda` o `-creato_il`, quello di sempre) e la parte che porta nel nome della lista del cursore (niente per quello di sempre).
     *
     * @return array{string, string}
     */
    private function ordineDeiWorkspace(mixed $valore): array
    {
        return $valore === 'azienda' ? ['azienda', ':azienda'] : ['-creato_il', ''];
    }

    /**
     * I workspace che chi chiama vede, con i filtri: tutti quelli vivi, o per chi è solo_uat quelli del suo perimetro.
     *
     * @param  array<string, mixed>  $chi
     * @param  array<string, mixed>  $filtri
     * @return list<array<string, mixed>>
     */
    private function righeDeiWorkspace(array $chi, array $filtri): array
    {
        $righe = [];
        $parole = isset($filtri['q']) ? array_values(array_filter(preg_split('/\s+/u', Str::lower(trim((string) $filtri['q']))) ?: [])) : [];

        foreach ($this->workspace as $id => $workspace) {
            if (($chi['solo_uat'] && ! $this->proprietarioDiProva($id)) || ($this->escludiLaProva($filtri) && $this->workspaceDiProva($id))) {
                continue;
            }

            $testo = Str::lower(Str::ascii($workspace['nome'].' '.$workspace['slug']));

            if (array_filter($parole, fn (string $parola) => ! str_contains($testo, Str::ascii($parola))) !== []) {
                continue;
            }

            $riga = $this->rigaDelWorkspace($id);

            // `stato` può portare più voci (nella query, separate da virgola): sono in OR. `app`: i workspace dove l'app è attiva e si può usare (AppNelWorkspace::attiva).
            $stati = Multipli::elenco(isset($filtri['stato']) ? (string) $filtri['stato'] : null);

            if (isset($filtri['app']) && ! $this->appAttiva($id, (string) $filtri['app'])) {
                continue;
            }

            if (($stati !== [] && ! in_array($riga['stato'], $stati, true)) || (isset($filtri['proprietario']) && ($riga['proprietario']['id'] ?? null) !== strtolower((string) $filtri['proprietario']))) {
                continue;
            }

            $righe[] = $riga;
        }

        return $righe;
    }

    /** @return list<string> le app che il workspace può avere, in ordine di codice: quelle `disponibili` del catalogo e quelle della sua anteprima (conBookings) */
    private function appDisponibiliPer(string $id): array
    {
        $codici = array_keys(array_filter(self::CATALOGO, fn (string $stato, string $codice) => $stato === 'disponibile' || isset($this->anteprime[$id][$codice]), ARRAY_FILTER_USE_BOTH));
        sort($codici, SORT_STRING);

        return $codici;
    }

    /** @return array<string, mixed> la riga dell'elenco */
    private function rigaDelWorkspace(string $id): array
    {
        $workspace = $this->workspace[$id];
        $proprietario = null;

        foreach ($this->membri[$id] ?? [] as $persona => $ruolo) {
            if ($ruolo === 'proprietario' && isset($this->persone[$persona])) {
                $proprietario = ['id' => $persona, 'nome' => $this->persone[$persona]['nome'], 'cognome' => $this->persone[$persona]['cognome']];
                break;
            }
        }

        return [
            'id' => $id,
            'nome' => $workspace['nome'],
            'indirizzo' => $workspace['slug'],
            'azienda' => $this->aziende[$workspace['azienda_id']] ?? null,
            'proprietario' => $proprietario,
            'membri_n' => count($this->membri[$id] ?? []),
            'app_attive_n' => count(array_filter($this->appDisponibiliPer($id), fn (string $codice) => $this->appAttiva($id, $codice))),
            'app_n' => count($this->appDisponibiliPer($id)),
            'stato' => isset($this->eliminazioni[$id]) && $this->eliminazioni[$id]->isFuture() ? 'in_eliminazione' : (isset($this->sospensioniWorkspace[$id]) ? 'sospeso' : 'attivo'),
            'di_prova' => $this->workspaceDiProva($id),
            'creato_il' => self::iso($this->creatoIlDelWorkspace($id)),
        ];
    }

    private function creatoIlDelWorkspace(string $id): \Carbon\CarbonImmutable
    {
        return $this->workspaceCreatoIl[$id] ?? \Carbon\CarbonImmutable::parse('2026-01-01T00:00:00.000Z');
    }
}
