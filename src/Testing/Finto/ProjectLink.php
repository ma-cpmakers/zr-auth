<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I link di condivisione di un progetto (#4590, zr-project R-26, spec 05 §7): `project.progetti.link.elenca`, `.crea`, `.modifica`,
 * `.anteprima.mostra`, `.elimina` e `.revoca.crea` (#4717), e la lettura senza gettone di accesso, `project.pubblico.link.lettura.crea` e `.file.lettura.crea`. Il link dà
 * in sola lettura un documento emesso, il Gantt, la WBS, le risorse o i costi, e non dà mai più di ciò che vede chi lo crea. Il finto tiene del
 * gettone e del codice solo l'impronta (SHA-256), come il backoffice (HMAC); li dà una volta sola, nella risposta di `crea`.
 *
 * Quello che il finto non fa: il blocco di un workspace sospeso dallo staff (la lettura pubblica lo vuole attivo) e, nei documenti, i soli valori
 * calcolati per chi ha emesso la versione (il backoffice li ricalcola per l'accesso del link: qui gli importi si tolgono se il link non li dà).
 */
trait ProjectLink
{
    private const LINK_COSE = ['documento', 'gantt', 'wbs', 'risorse', 'costi'];

    private const LINK_PER = ['membri', 'chiunque'];

    /** Le letture e i file al minuto per gettone (config zeiras.freni.project_link_letture_per_gettone e project_link_file_per_gettone). */
    private const LINK_LETTURE_PER_GETTONE = 60;

    private const LINK_FILE_PER_GETTONE = 120;

    /** I codici sbagliati che un link sopporta, e quanto dura il blocco e la finestra (CodiciDelLink). */
    private const LINK_CODICI_SBAGLIATI = 5;

    private const LINK_BLOCCO_SECONDI = 900;

    /** @var array<string, array<string, array<string, mixed>>> per progetto, i link per id; un link revocato resta, con `archiviato` */
    private array $linkDiProject = [];

    /** @var array<string, array{progetto: string, id: string}> dove sta il link di ogni gettone, per impronta */
    private array $gettoniDeiLink = [];

    /** @return array{int, array<string, mixed>} */
    private function elencaLinkDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        // Dal più recente (gli id sono ULID); chi non gestisce vede i suoi.
        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.link.elenca:'.$suo['id'], 'id',
            fn () => array_values(array_map(
                fn (array $link) => $this->voceDiLinkDiProject($link, $suo, $chi['persona']),
                array_filter($this->linkDiProject[$suo['id']] ?? [], fn (array $link) => ! $link['archiviato'] && ($accesso === 'gestisce' || $link['creato_da'] === $chi['persona'])),
            )),
            fn (array $voce) => [$voce['id']], fn (string $id) => [$id], dalPiuRecente: true);

        return [$stato, [...$pagina, 'scelte' => $this->scelteDeiLinkDiProject($suo, $accesso)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaLinkDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);
        $scelte = $this->impostazioniDiProject[$chi['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT;

        if (! self::puoCreareUnLinkDiProject($accesso, $scelte)) {
            throw new Problema('permesso_negato');
        }

        $campi = $this->testi->validaStretta($corpo, [
            'cosa' => ['bail', 'required', 'string', Rule::in(self::LINK_COSE)],
            'per' => ['bail', 'required', 'string', Rule::in(self::LINK_PER)],
            'documento_id' => ['bail', 'sometimes', 'required', 'string'],
            'scadenza_giorni' => ['bail', 'sometimes', 'nullable', 'integer:strict', Rule::in([7, 30, 90])],
            'scade_il' => ['bail', 'sometimes', 'required', 'date_format:Y-m-d', 'after:'.$this->oggiDelLinkDiProject($chi['workspace'])],
            'con_codice' => ['sometimes', 'required', 'boolean:strict'],
            'scarica_pdf' => ['sometimes', 'required', 'boolean:strict'],
        ]);
        $this->linkCoerente($campi);

        // A progetto chiuso si crea solo un link su un documento emesso.
        if (($suo['chiuso_il'] ?? null) !== null && $campi['cosa'] !== 'documento') {
            throw new Problema('progetto_chiuso');
        }

        $chiunque = $campi['per'] === 'chiunque';
        $costi = $campi['cosa'] === 'costi';

        if ($costi && ! in_array($accesso, ['gestisce', 'sponsor'], true)) {
            throw new Problema('permesso_negato');
        }

        if ($costi && $chiunque && ! $scelte['link_importi']) {
            throw new Problema('condivisione_non_ammessa');
        }

        $documento = null;
        $versione = null;

        if ($campi['cosa'] === 'documento') {
            $documento = $this->documentiDiProject[$suo['id']][strtolower($campi['documento_id'])]
                ?? throw $this->erroreCrm('documento_id', 'regole.persona_del_registro', 'non_trovato', ['attribute' => 'documento_id']);
            $versione = self::ultimaVersioneEmessaDiProject($documento) ?? throw new Problema('versione_non_emessa');
        }

        $gettone = $chiunque ? self::base64url(random_bytes(32)) : null;
        $conCodice = $chiunque && ($campi['con_codice'] ?? $scelte['link_codice']);
        $codice = $conCodice ? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT) : null;
        $id = self::id();
        $link = [
            'id' => $id, 'workspace' => $suo['workspace'], 'progetto' => $suo['id'], 'cosa' => $campi['cosa'], 'documento_id' => $documento['id'] ?? null,
            'versione' => $versione, 'per' => $campi['per'],
            'impronta' => $gettone === null ? null : hash('sha256', $gettone), 'impronta_codice' => $codice === null ? null : hash('sha256', $codice),
            'con_codice' => $conCodice, 'scarica_pdf' => $campi['scarica_pdf'] ?? false, 'importi' => $scelte['link_importi'] && in_array($accesso, ['gestisce', 'sponsor'], true),
            'accesso_creatore' => $accesso, 'titolo' => $documento === null ? null : $this->titoloDelDocumentoDiProject($suo, $documento),
            'creato_da' => $chi['persona'], 'scade_il' => $chiunque ? $this->scadenzaDelLinkDiProject($campi, $scelte, $chi['workspace']) : null,
            'creato_il' => now()->toImmutable()->startOfMillisecond(), 'archiviato' => false,
        ];
        $this->linkDiProject[$suo['id']][$id] = $link;

        if ($gettone !== null) {
            $this->gettoniDeiLink[$link['impronta']] = ['progetto' => $suo['id'], 'id' => $id];
        }

        // Il gettone e il codice in chiaro non si mettono in nessuna cache.
        return [201, ['data' => [...$this->voceDiLinkDiProject($link, $suo, $chi['persona']), 'gettone' => $gettone, 'codice' => $codice]], ['Cache-Control' => 'no-store']];
    }

    /**
     * `aggiorna` rilegge l'ultima versione emessa del documento; `scade_il` cambia la scadenza di un link per chiunque.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaLinkDiProject(Request $richiesta, array $corpo, string $progetto, string $link): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $campi = $this->modificaCrm($corpo, [
            'aggiorna' => ['bail', 'sometimes', 'required', Rule::in([true])],
            'scade_il' => ['bail', 'sometimes', 'nullable', 'date_format:Y-m-d', 'after:'.$this->oggiDelLinkDiProject($chi['workspace'])],
        ]);
        $uno = $this->linkDelChiDiProject($suo, $chi, $link);

        if (isset($campi['aggiorna'])) {
            if ($uno['cosa'] !== 'documento') {
                throw $this->erroreCrm('aggiorna', 'validation.in', 'valore_non_ammesso', ['attribute' => 'aggiorna']);
            }

            $uno['versione'] = self::ultimaVersioneEmessaDiProject($this->documentiDiProject[$suo['id']][$uno['documento_id']]) ?? $uno['versione'];
        }

        // Un link per membri non ha scadenza (vale finché vale l'accesso): qualunque `scade_il`, anche null, è 422. Per chiunque, null la toglie.
        if (array_key_exists('scade_il', $campi)) {
            if ($uno['per'] !== 'chiunque') {
                throw $this->erroreCrm('scade_il', 'validation.in', 'valore_non_ammesso', ['attribute' => 'scade_il']);
            }

            $uno['scade_il'] = $campi['scade_il'] === null ? null : $this->fineDelGiornoDelLinkDiProject($campi['scade_il'], $chi['workspace']);
        }

        $this->linkDiProject[$suo['id']][$uno['id']] = $uno;

        return [200, ['data' => $this->voceDiLinkDiProject($uno, $suo, $chi['persona'])]];
    }

    /** Revocare: il link va in archivio e da lì risponde 404; l'«Annulla» lo ripristina. @return array{int, null, array<string, string>} */
    private function eliminaLinkDiProject(Request $richiesta, string $progetto, string $link): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $uno = $this->linkDelChiDiProject($suo, $chi, $link);
        $this->linkDiProject[$suo['id']][$uno['id']]['archiviato'] = true;
        $scrittura = self::id();
        $this->scrittureDiProject[$scrittura] = [
            'id' => $scrittura, 'progetto' => $suo['id'], 'autore' => $chi['persona'], 'versione' => $suo['versione_piano'],
            'creata_il' => now()->toImmutable()->startOfMillisecond(), 'cambi' => [['cosa' => 'link', 'riga_id' => $uno['id'], 'azione' => 'revocato']], 'annullata_il' => null,
        ];

        return [204, null, ['Annullamento' => $scrittura]];
    }

    /**
     * Revocare un link senza toglierlo dall'elenco: stato «revocato» e `revocato_il`, la pagina pubblica non lo apre più; ripetuto dà lo stesso
     * istante. Non si annulla. @return array{int, array<string, mixed>}
     */
    private function revocaLinkDiProject(Request $richiesta, string $progetto, string $link): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $uno = $this->linkDelChiDiProject($suo, $chi, $link);

        if (($uno['revocato_il'] ?? null) === null) {
            $uno['revocato_il'] = now()->toImmutable()->startOfMillisecond();
            $this->linkDiProject[$suo['id']][$uno['id']] = $uno;
        }

        return [200, ['data' => $this->voceDiLinkDiProject($uno, $suo, $chi['persona'])]];
    }

    /**
     * Ciò che vede chi riceve il link, come lo vedrà: chi gestisce il progetto, o chi l'ha creato. Anche se il link è scaduto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraAnteprimaDelLinkDiProject(Request $richiesta, string $progetto, string $link): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);

        return [200, ['data' => $this->contenutoDelLinkDiProject($this->linkDelChiDiProject($suo, $chi, $link), $suo)]];
    }

    /**
     * `project.pubblico.link.lettura.crea`: senza gettone di accesso, col gettone (e il codice) del link nel corpo.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function leggiIlLinkDiProject(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'gettone' => ['bail', 'required', 'string', 'max:512'],
            'codice' => ['bail', 'sometimes', 'nullable', 'string', 'max:64'],
        ]);
        [$link, $progetto] = $this->apriIlLinkDiProject($dati, 'lettura', self::LINK_LETTURE_PER_GETTONE);

        return [200, ['data' => $this->contenutoDelLinkDiProject($link, $progetto)]];
    }

    /**
     * `project.pubblico.link.file.lettura.crea`: i byte di un file della versione che il link dà. Ogni parte che la lettura di QUESTO link non dà
     * (riservata, tolta, di un'altra versione, di un genere senza file) è 404 `non_trovato`, e così un link che non è di un documento.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, string, array<string, string>}
     */
    private function leggiIlFileDelLinkDiProject(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'gettone' => ['bail', 'required', 'string', 'max:512'],
            'codice' => ['bail', 'sometimes', 'nullable', 'string', 'max:64'],
            'parte_id' => ['bail', 'required', 'string', 'max:64'],
        ]);
        [$link, $progetto] = $this->apriIlLinkDiProject($dati, 'file', self::LINK_FILE_PER_GETTONE);

        if ($link['cosa'] !== 'documento') {
            throw new Problema('non_trovato');
        }

        $parte = collect($this->contenutoDelLinkDiProject($link, $progetto)['contenuto']['parti'])->firstWhere('id', strtolower($dati['parte_id']));
        $voluto = $parte['file']['id'] ?? null;
        // La versione emessa ricorda il suo file: sostituito dopo, resta nel deposito, e per questo link resta quello.
        $file = $voluto === null ? throw new Problema('non_trovato') : ($this->documentiDiProject[$progetto['id']][$link['documento_id']]['file_depositati'][$voluto] ?? throw new Problema('non_trovato'));

        // Come ConFileAllegato::flusso: in linea, col suo tipo, solo un'immagine pulita; il finto non scansiona, e un file che non è `pulito` esce sempre come allegato.
        $inLinea = ($file['stato'] ?? null) === 'pulito' && in_array($file['mime'] ?? null, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);

        return [200, $file['contenuto'], [
            'Content-Type' => $inLinea ? $file['mime'] : 'application/octet-stream', 'Content-Length' => (string) strlen($file['contenuto']),
            'Content-Disposition' => ($inLinea ? 'inline' : 'attachment').'; filename="'.str_replace(['"', '\\'], '_', $file['nome']).'"',
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]];
    }

    /**
     * `project.pubblico.link.logo.lettura.crea`: il logo dell'azienda del workspace del progetto, per l'intestazione della pagina. Si apre come la lettura (stessi
     * errori, freno per gettone a parte); un'azienda senza logo è 404 `non_trovato`. WebP, mai in cache.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, string, array<string, string>}
     */
    private function leggiIlLogoDelLinkDiProject(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'gettone' => ['bail', 'required', 'string', 'max:512'],
            'codice' => ['bail', 'sometimes', 'nullable', 'string', 'max:64'],
        ]);
        [, $progetto] = $this->apriIlLinkDiProject($dati, 'logo', self::LINK_FILE_PER_GETTONE);
        $azienda = $this->workspace[$progetto['workspace']]['azienda_id'];

        if (! isset($this->loghiDelleAziende[$azienda])) {
            throw new Problema('non_trovato');
        }

        $byte = base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==', true) ?: '';

        return [200, $byte, [
            'Content-Type' => 'image/webp', 'Content-Length' => (string) strlen($byte), 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]];
    }

    /**
     * `project.pubblico.link.pdf.lettura.crea` (#5149): il PDF del documento che il link dà. Si apre come la lettura (stessi errori, freno per gettone a parte);
     * un link che non è di un documento, o col PDF spento, è 404 `non_trovato`. Mai in cache; il nome del file viene dal titolo, mai dal gettone.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, string, array<string, string>}
     */
    private function leggiIlPdfDelLinkDiProject(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'gettone' => ['bail', 'required', 'string', 'max:512'],
            'codice' => ['bail', 'sometimes', 'nullable', 'string', 'max:64'],
        ]);
        [$link, $progetto] = $this->apriIlLinkDiProject($dati, 'pdf', self::LINK_FILE_PER_GETTONE);

        if ($link['cosa'] !== 'documento' || ! $link['scarica_pdf']) {
            throw new Problema('non_trovato');
        }

        $byte = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $nome = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $link['titolo'] ?? $progetto['nome']), '-') ?: 'documento';

        return [200, $byte, [
            'Content-Type' => 'application/pdf', 'Content-Length' => (string) strlen($byte), 'Content-Disposition' => 'attachment; filename="'.$nome.'.pdf"',
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]];
    }

    /** Il fuso dell'azienda del workspace, o Europe/Rome (#4897): in quello si leggono `scade_il` e «oggi». */
    private function fusoDelLinkDiProject(string $workspace): string
    {
        return ($this->voceAzienda($this->workspace[$workspace]['azienda_id'])['fuso_orario'] ?? null) ?: 'Europe/Rome';
    }

    private function oggiDelLinkDiProject(string $workspace): string
    {
        return now($this->fusoDelLinkDiProject($workspace))->toDateString();
    }

    private function fineDelGiornoDelLinkDiProject(string $giorno, string $workspace): CarbonImmutable
    {
        return CarbonImmutable::parse($giorno, $this->fusoDelLinkDiProject($workspace))->endOfDay()->utc();
    }

    /**
     * L'intestazione della pagina: la carta intestata dell'azienda del workspace (ContenutoDelLink::azienda), solo ciò che l'azienda mostra di sé.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function aziendaDelLinkDiProject(array $progetto): array
    {
        $voce = $this->voceAzienda($this->workspace[$progetto['workspace']]['azienda_id']);

        return array_intersect_key($voce, array_flip(['nome', 'partita_iva', 'sito', 'indirizzo', 'email', 'telefono', 'logo_aggiornato_il']));
    }

    /**
     * Il link che il gettone apre, col suo progetto: lo stesso 404 `link_non_valido` per ogni caso che non apre, il freno per gettone prima di
     * cercarlo e il codice, se il link lo vuole.
     *
     * @param  array<string, mixed>  $dati
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function apriIlLinkDiProject(array $dati, string $metodo, int $massimo): array
    {
        $this->frena("project-link-{$metodo}:".hash('sha256', $dati['gettone']), $massimo, self::MINUTO);

        $dove = $this->gettoniDeiLink[hash('sha256', $dati['gettone'])] ?? null;
        $link = $dove === null ? null : $this->linkDiProject[$dove['progetto']][$dove['id']];

        if ($link === null || $link['archiviato'] || ($link['revocato_il'] ?? null) !== null || ($link['scade_il'] !== null && $link['scade_il']->lte(now()))
            || ! $this->appAttiva($link['workspace'], 'project')) {
            throw new Problema('link_non_valido');
        }

        $progetto = $this->progettiDiProject[$link['progetto']] ?? throw new Problema('link_non_valido');

        if (! $this->creatoreDelLinkAbilitato($link, $progetto)) {
            throw new Problema('link_non_valido');
        }

        if ($link['con_codice']) {
            $this->controllaIlCodiceDelLinkDiProject($link, $dati['codice'] ?? null);
        }

        return [$link, $progetto];
    }

    /**
     * Un link per chiunque vale finché chi l'ha creato potrebbe crearlo oggi, con la stessa portata (Condivisione::creatoreAncoraAbilitato): ancora
     * del workspace con un ruolo di Project, con l'accesso di adesso `puoCreare` e, se l'aveva creato chi gestisce, ancora gestisce.
     *
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>  $progetto
     */
    private function creatoreDelLinkAbilitato(array $link, array $progetto): bool
    {
        if (! in_array($this->membri[$link['workspace']][$link['creato_da']] ?? null, self::RUOLI_DI_PROJECT, true)) {
            return false;
        }

        $accesso = $this->accessoAlProgetto($progetto, ['persona' => $link['creato_da'], 'accesso' => '', 'workspace' => $link['workspace']]);
        $scelte = $this->impostazioniDiProject[$link['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT;

        return self::puoCreareUnLinkDiProject($accesso, $scelte) && ($link['accesso_creatore'] !== 'gestisce' || $accesso === 'gestisce');
    }

    /**
     * Il freno dei codici sbagliati (CodiciDelLink): un tentativo si prenota prima di leggere il codice, uno giusto lo restituisce, uno sbagliato
     * resta contato e al quinto il link si blocca per 15 minuti, anche per il codice giusto: 429 `troppi_tentativi` con `Retry-After`.
     *
     * @param  array<string, mixed>  $link
     */
    private function controllaIlCodiceDelLinkDiProject(array $link, ?string $codice): void
    {
        // Un codice che manca non è un tentativo (la pagina lo chiede).
        if ($codice === null) {
            throw new Problema('codice_errato');
        }

        $errori = 'project-link-errori:'.hash('sha256', $link['id']);
        $blocco = 'project-link-blocco:'.hash('sha256', $link['id']);
        $respinto = fn () => new Problema('troppi_tentativi', header: ['Retry-After' => (string) ($this->freni->attempts($blocco) > 0 ? max(1, $this->freni->availableIn($blocco)) : self::LINK_BLOCCO_SECONDI)]);
        $restituisci = function () use ($errori): void {
            if ($this->freni->decrement($errori, self::LINK_BLOCCO_SECONDI) < 0) {
                $this->freni->increment($errori, self::LINK_BLOCCO_SECONDI);
            }
        };

        if ($this->freni->tooManyAttempts($blocco, 1)) {
            throw $respinto();
        }

        if ($this->freni->increment($errori, self::LINK_BLOCCO_SECONDI) > self::LINK_CODICI_SBAGLIATI) {
            $restituisci();

            throw $respinto();
        }

        if ($link['impronta_codice'] === null || ! hash_equals($link['impronta_codice'], hash('sha256', $codice))) {
            if ($this->freni->attempts($errori) >= self::LINK_CODICI_SBAGLIATI) {
                $this->freni->hit($blocco, self::LINK_BLOCCO_SECONDI);
                $this->freni->clear($errori);
            }

            throw new Problema('codice_errato');
        }

        $restituisci();
    }

    /**
     * Il link di un progetto che chi chiama può toccare: chi gestisce tutti, gli altri i loro; il resto è 404.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function linkDelChiDiProject(array $progetto, array $chi, string $id): array
    {
        $suo = $this->linkDiProject[$progetto['id']][strtolower($id)] ?? null;

        if ($suo === null || $suo['archiviato'] || ($suo['creato_da'] !== $chi['persona'] && $this->accessoAlProgetto($progetto, $chi) !== 'gestisce')) {
            throw new Problema('non_trovato');
        }

        return $suo;
    }

    /** L'«Annulla» di una revoca: il link torna com'era, se è ancora in archivio e se chi annulla è chi gestisce o il creatore. */
    private function annullaScritturaDiLinkDiProject(array $progetto, array $scrittura, array $chi): void
    {
        $link = $this->linkDiProject[$progetto['id']][$scrittura['cambi'][0]['riga_id']] ?? throw new Problema('modificato_dopo');

        if ($this->accessoAlProgetto($progetto, $chi) !== 'gestisce' && $link['creato_da'] !== $chi['persona']) {
            throw new Problema('permesso_negato');
        }

        if (! $link['archiviato']) {
            throw new Problema('modificato_dopo');
        }

        $this->linkDiProject[$progetto['id']][$link['id']]['archiviato'] = false;
    }

    /**
     * Chi crea un link: chi gestisce il progetto, o un membro del team se il workspace lo ammette.
     *
     * @param  array<string, mixed>  $scelte
     */
    private static function puoCreareUnLinkDiProject(string $accesso, array $scelte): bool
    {
        return $accesso === 'gestisce' || ($accesso === 'membro' && $scelte['link_chi_crea'] === 'membri');
    }

    /**
     * Le scelte che stanno insieme: un documento vuole `documento_id`, gli altri no; la scadenza, il codice e le due scadenze sono di «chiunque»;
     * `scarica_pdf` è dei soli documenti.
     *
     * @param  array<string, mixed>  $campi
     */
    private function linkCoerente(array $campi): void
    {
        $no = fn (string $campo) => $this->erroreCrm($campo, 'validation.in', 'valore_non_ammesso', ['attribute' => $campo]);
        $documento = $campi['cosa'] === 'documento';

        if ($documento && ! isset($campi['documento_id'])) {
            throw $this->erroreCrm('documento_id', 'validation.required', 'obbligatorio', ['attribute' => 'documento_id']);
        }

        if (! $documento && isset($campi['documento_id'])) {
            throw $no('documento_id');
        }

        if (! $documento && ($campi['scarica_pdf'] ?? false)) {
            throw $no('scarica_pdf');
        }

        if ($campi['per'] === 'membri') {
            foreach (['scadenza_giorni', 'scade_il'] as $campo) {
                if (isset($campi[$campo])) {
                    throw $no($campo);
                }
            }

            if ($campi['con_codice'] ?? false) {
                throw $no('con_codice');
            }
        }

        if (isset($campi['scade_il']) && isset($campi['scadenza_giorni'])) {
            throw $no('scade_il');
        }
    }

    /**
     * La scadenza di un link per chiunque: la data data (fino a fine giornata, UTC), i giorni dati, o la scelta del workspace.
     *
     * @param  array<string, mixed>  $campi
     * @param  array<string, mixed>  $scelte
     */
    private function scadenzaDelLinkDiProject(array $campi, array $scelte, string $workspace): ?CarbonImmutable
    {
        if (isset($campi['scade_il'])) {
            return $this->fineDelGiornoDelLinkDiProject($campi['scade_il'], $workspace);
        }

        $giorni = array_key_exists('scadenza_giorni', $campi) ? $campi['scadenza_giorni'] : $scelte['link_scadenza_giorni'];

        return $giorni === null ? null : now()->toImmutable()->addDays((int) $giorni);
    }

    /** @param array<string, mixed> $documento l'ultima versione emessa, o null se non ne ha */
    private static function ultimaVersioneEmessaDiProject(array $documento): ?int
    {
        return $documento['versioni'] === [] ? null : (int) max(array_column($documento['versioni'], 'numero'));
    }

    /**
     * Il titolo del documento, come lo dà il modello per il metodo del progetto (Documenti::titolo).
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $documento
     */
    private function titoloDelDocumentoDiProject(array $progetto, array $documento): string
    {
        $base = self::modelliDiBase()[$documento['modello']];

        return $base['titoli_per_metodo'][$progetto['tipo']][$documento['lingua']] ?? $base['titolo'][$documento['lingua']];
    }

    /**
     * Lo schema `LinkDiProject`: né il gettone né il codice.
     *
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function voceDiLinkDiProject(array $link, array $progetto, string $chi): array
    {
        return [
            'id' => $link['id'], 'cosa' => $link['cosa'], 'documento_id' => $link['documento_id'], 'versione' => $link['versione'], 'titolo' => $link['titolo'],
            'per' => $link['per'], 'scade_il' => $link['scade_il'] === null ? null : self::iso($link['scade_il']), 'con_codice' => $link['con_codice'],
            'scarica_pdf' => $link['scarica_pdf'], 'importi' => $link['importi'],
            'stato' => ($link['revocato_il'] ?? null) !== null ? 'revocato' : ($link['scade_il'] !== null && $link['scade_il']->lte(now()) ? 'scaduto' : 'attivo'),
            'revocato_il' => ($link['revocato_il'] ?? null) === null ? null : self::iso($link['revocato_il']),
            'creato_da' => $this->autoreDiDocumento($progetto, $link['creato_da']), 'creato_il' => self::iso($link['creato_il']), 'mio' => $link['creato_da'] === $chi,
        ];
    }

    /**
     * Ciò che chi legge può scegliere nel creare un link: le cose che vede, gli importi, la scadenza e il codice di partenza, e i documenti emessi.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function scelteDeiLinkDiProject(array $progetto, string $accesso): array
    {
        $scelte = $this->impostazioniDiProject[$progetto['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT;
        $documenti = [];

        foreach ($this->documentiDiProject[$progetto['id']] ?? [] as $id => $documento) {
            if (($versione = self::ultimaVersioneEmessaDiProject($documento)) !== null) {
                $documenti[(string) $id] = ['id' => $documento['id'], 'titolo' => $this->titoloDelDocumentoDiProject($progetto, $documento), 'versione' => $versione];
            }
        }

        ksort($documenti);

        return [
            'puo_creare' => self::puoCreareUnLinkDiProject($accesso, $scelte),
            'cosa' => array_values(array_filter(self::LINK_COSE, fn (string $cosa) => $cosa !== 'costi' || in_array($accesso, ['gestisce', 'sponsor'], true))),
            'importi' => $scelte['link_importi'],
            'scadenza_giorni' => $scelte['link_scadenza_giorni'],
            'apertura' => $scelte['link_apertura'],
            'codice' => $scelte['link_codice'],
            'documenti' => array_values($documenti),
        ];
    }

    /**
     * Ciò che vede chi apre un link (ContenutoDelLink::di): i dati di oggi, o la versione emessa del documento, filtrati; mai tariffe, budget per
     * voce, stakeholder, rischi, questioni né note. Gli importi solo se il link li dà e il workspace li ammette adesso.
     *
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>  $progetto
     * @return array{cosa: string, titolo: string, condiviso_da: string|null, azienda: array<string, mixed>, scade_il: string|null, fuso_orario: string, contenuto: array<string, mixed>}
     */
    private function contenutoDelLinkDiProject(array $link, array $progetto): array
    {
        $contenuto = match ($link['cosa']) {
            'documento' => $this->documentoDelLinkDiProject($link, $progetto),
            'gantt' => $this->ganttDelLinkDiProject($progetto),
            'wbs' => $this->wbsDelLinkDiProject($progetto),
            'risorse' => $this->risorseDelLinkDiProject($progetto),
            default => $this->costiDelLinkDiProject($link, $progetto),
        };

        return [
            'cosa' => $link['cosa'],
            'titolo' => $link['titolo'] ?? $progetto['nome'],
            'condiviso_da' => $this->autoreDiDocumento($progetto, $link['creato_da'])['nome'],
            'azienda' => $this->aziendaDelLinkDiProject($progetto),
            'scade_il' => $link['scade_il'] === null ? null : self::iso($link['scade_il']),
            // Il PDF si scarica solo di un documento col PDF acceso alla creazione (#5149): per ogni altra cosa condivisa è sempre false.
            'scarica_pdf' => $link['cosa'] === 'documento' && $link['scarica_pdf'],
            'fuso_orario' => $this->fusoDelLinkDiProject($progetto['workspace']),
            'contenuto' => $contenuto,
        ];
    }

    /** Se il link dà gli importi adesso: li ha dati alla nascita e il workspace non li ha spenti dopo. @param array<string, mixed> $link */
    private function ilLinkDaGliImporti(array $link): bool
    {
        return $link['importi'] && ($this->impostazioniDiProject[$link['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT)['link_importi'];
    }

    /** Chi vede ogni classe di ciò che un documento ripete, fra gli accessi dei link (FontiDeiDocumenti::VEDE): il piano e i testi propri tutti, il resto no. */
    private const CLASSI_VISTE_DAI_LINK = [
        'piano' => ['link_lettura', 'link', 'link_importi'],
        'obiettivo' => ['link', 'link_importi'],
        'budget_massimo' => ['link_importi'],
        'riservata_ai_link' => [],
    ];

    /** La classe di un blocco intero (FontiDeiDocumenti::CLASSE_DELLA_FONTE); le altre fonti sono del piano. */
    private const CLASSE_DEI_BLOCCHI_PER_I_LINK = [
        'obiettivo_perche' => 'obiettivo', 'business_case' => 'obiettivo', 'giustificazione_problema' => 'obiettivo', 'giustificazione_benefici' => 'obiettivo',
        'sponsor_date_budget_massimo' => 'budget_massimo', 'budget_totale' => 'budget_massimo',
        'budget_per_voce' => 'riservata_ai_link', 'stakeholder' => 'riservata_ai_link', 'rischi' => 'riservata_ai_link', 'rischi_alti' => 'riservata_ai_link',
        'rischi_avvenuti' => 'riservata_ai_link', 'rischi_alti_questioni_aperte' => 'riservata_ai_link', 'lezioni' => 'riservata_ai_link', 'richieste_modifica' => 'riservata_ai_link',
    ];

    /** La classe di ogni segnaposto dei testi (FontiDeiDocumenti::segnaposto): gli altri sono del piano. */
    private const CLASSE_DEI_SEGNAPOSTO_PER_I_LINK = ['budget' => 'budget_massimo', 'obiettivo' => 'obiettivo', 'rischialti' => 'riservata_ai_link'];

    /**
     * L'accesso che il documento filtra (ContenutoDelLink::accessoEsterno): quello di chi ha creato il link, ristretto a ciò che esce.
     *
     * @param  array<string, mixed>  $link
     */
    private function accessoEsternoDelLinkDiProject(array $link): string
    {
        return match (true) {
            $link['accesso_creatore'] === 'lettura' => 'link_lettura',
            $this->ilLinkDaGliImporti($link) && in_array($link['accesso_creatore'], ['gestisce', 'sponsor'], true) => 'link_importi',
            default => 'link',
        };
    }

    /**
     * Una parte emessa come la vede chi apre il link (Documenti::rese): un blocco di una classe che non vede è riservato e senza dati, una cella che non vede è `null`.
     *
     * @param  array<string, mixed>  $parte
     * @return array<string, mixed>
     */
    private function parteVistaDaUnLinkDiProject(array $parte, string $accesso): array
    {
        $vede = fn (string $classe) => in_array($accesso, self::CLASSI_VISTE_DAI_LINK[$classe], true);

        if ($parte['genere'] === 'blocco' && ! $vede(self::CLASSE_DEI_BLOCCHI_PER_I_LINK[$parte['fonte']] ?? 'piano')) {
            return [...$parte, 'riservata' => true, 'testo' => null, 'valori' => null, 'dati' => null];
        }

        foreach ($parte['valori'] ?? [] as $nome => $cella) {
            if (! $vede(self::CLASSE_DEI_SEGNAPOSTO_PER_I_LINK[$nome] ?? 'piano')) {
                $parte['valori'][$nome] = null;
            }
        }

        return $parte;
    }

    /**
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function documentoDelLinkDiProject(array $link, array $progetto): array
    {
        $documento = $this->documentiDiProject[$progetto['id']][$link['documento_id']] ?? throw new Problema('non_trovato');
        $versione = collect($documento['versioni'])->firstWhere('numero', $link['versione']) ?? throw new Problema('non_trovato');
        $accesso = $this->accessoEsternoDelLinkDiProject($link);
        // Le parti sono quelle emesse da chi gestisce, con ogni cella: il link ne dà ciò che il suo accesso vede (FontiDeiDocumenti::vede).
        $parti = array_filter(
            array_map(fn (array $parte) => $this->parteVistaDaUnLinkDiProject($parte, $accesso), $versione['parti']),
            fn (array $parte) => ! $parte['riservata'] && ! $parte['tolta'],
        );

        return [
            'modello' => $documento['modello'], 'lingua' => $documento['lingua'], 'versione' => $versione['numero'], 'emessa_il' => self::iso($versione['emessa_il']),
            'parti' => array_values(array_map(fn (array $parte) => [
                'id' => $parte['id'], 'codice' => $parte['codice'], 'genere' => $parte['genere'], 'forma' => $parte['forma'], 'titolo' => $parte['titolo'],
                'testo' => $parte['testo'],
                'valori' => $parte['valori'],
                'dati' => $parte['dati'],
                'file' => isset($parte['file']) ? array_intersect_key($parte['file'], array_flip(['id', 'nome', 'dimensione', 'mime'])) : null,
            ], $parti)),
        ];
    }

    /** @return array{righe: list<array<string, mixed>>} attività, date e avanzamento di oggi: né costi né note */
    private function ganttDelLinkDiProject(array $progetto): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto)['righe'];
        $righe = [];

        foreach ($albero->ordine() as $id) {
            $riga = $progetto['righe'][$id];
            $righe[] = [
                'id' => $id, 'padre_id' => $riga['padre_id'], 'codice' => $calcolo[$id]['codice'], 'genere' => $riga['genere'], 'tipo' => $riga['tipo'], 'nome' => $riga['nome'],
                'riepilogo' => $calcolo[$id]['riepilogo'], 'inizio' => $calcolo[$id]['inizio'], 'fine' => $calcolo[$id]['fine'],
                'avanzamento' => $calcolo[$id]['avanzamento_calcolato'],
                'predecessori' => array_map(fn (array $legame) => ['riga_id' => $legame['riga_id'], 'tipo' => $legame['tipo'], 'scarto' => $legame['scarto']], $riga['predecessori'] ?? []),
            ];
        }

        return ['righe' => $righe];
    }

    /** @return array{righe: list<array<string, mixed>>} l'albero, i deliverable e chi ne risponde */
    private function wbsDelLinkDiProject(array $progetto): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $calcolo = self::calcoloDelPiano($progetto)['righe'];
        $righe = [];

        foreach ($albero->ordine() as $id) {
            $riga = $progetto['righe'][$id];
            $responsabile = $riga['responsabile_risorsa_id'] === null ? null : ($progetto['risorse'][$riga['responsabile_risorsa_id']] ?? null);
            $righe[] = [
                'id' => $id, 'padre_id' => $riga['padre_id'], 'codice' => $calcolo[$id]['codice'], 'genere' => $riga['genere'], 'tipo' => $riga['tipo'], 'nome' => $riga['nome'],
                'deliverable' => $riga['deliverable'], 'responsabile' => $responsabile === null ? null : $this->nomeDellaRisorsaDelLinkDiProject($responsabile, $progetto),
            ];
        }

        return ['righe' => $righe];
    }

    /** @return array{risorse: list<array<string, mixed>>} nome, tipo, ruolo o unità: né tariffe né costi */
    private function risorseDelLinkDiProject(array $progetto): array
    {
        $risorse = $progetto['risorse'];
        ksort($risorse);

        return ['risorse' => array_values(array_map(fn (array $risorsa) => [
            'tipo' => $risorsa['tipo'], 'nome' => $this->nomeDellaRisorsaDelLinkDiProject($risorsa, $progetto), 'ruolo' => $risorsa['ruolo'], 'unita' => $risorsa['unita'],
        ], $risorse))];
    }

    /**
     * Totali per fase e budget del progetto, mai gli importi di riga né le tariffe. Senza gli importi del link i numeri ci sono e valgono `null`.
     *
     * @param  array<string, mixed>  $link
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function costiDelLinkDiProject(array $link, array $progetto): array
    {
        if (! $this->ilLinkDaGliImporti($link)) {
            return ['valuta' => $progetto['valuta'], 'bac' => null, 'budget_massimo' => null, 'fasi' => []];
        }

        $albero = new AlberoDiProject($progetto['righe']);
        $denaro = fn (?int $importo) => self::denaroDiProject($progetto, $importo);

        return [
            'valuta' => $progetto['valuta'], 'bac' => $denaro(self::bacDiProject($progetto)), 'budget_massimo' => $denaro($progetto['budget_massimo']),
            'fasi' => array_map(fn (string $id) => [
                'riga_id' => $id, 'nome' => $progetto['righe'][$id]['nome'], 'budget' => $denaro((int) self::contiDellaRiga($progetto, $albero, $progetto['righe'][$id])['budget']),
            ], self::fasiDiProject($albero)),
        ];
    }

    /**
     * @param  array<string, mixed>  $risorsa
     * @param  array<string, mixed>  $progetto
     */
    private function nomeDellaRisorsaDelLinkDiProject(array $risorsa, array $progetto): ?string
    {
        return $this->voceRisorsa($risorsa, $progetto, ['persona' => '', 'accesso' => '', 'workspace' => $progetto['workspace']], false)['nome_visualizzato'];
    }
}
