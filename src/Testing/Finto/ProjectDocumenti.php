<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * I documenti di un progetto nel backoffice finto (#4588, zr-project R-24): `project.progetti.documenti.elenca`, `.crea`, `.mostra`,
 * `.modifica`, `.elimina`, `.parti.crea`, `.parti.modifica`, `.parti.elimina`, `.ripristino.crea`, `.versioni.crea`, `.versioni.elenca`,
 * `.versioni.mostra`, `.bozza.crea`, `.parti.file.crea` e `.parti.file.mostra`, con le parti materializzate dal modello del workspace e le scadenze calcolate come nel backoffice.
 */
trait ProjectDocumenti
{
    private const CAMPI_DI_UNA_PARTE_DI_DOCUMENTO = ['id', 'codice', 'genere', 'fonte', 'forma', 'titolo', 'testo', 'indicazione', 'tolta', 'origine', 'riservata', 'valori', 'dati', 'file', 'all_origine'];

    private const PARTI_PER_DOCUMENTO = 100;

    private const VERSIONI_PER_DOCUMENTO = 200;

    private const FILE_DI_PARTE_BYTE = 25 * 1024 * 1024;

    private const IMMAGINI_DI_PARTE = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private const FORME_DELLE_PARTI = [
        'testo' => ['paragrafo', 'titolo', 'elenco', 'tabella', 'nota'],
        'proprio' => ['paragrafo', 'titolo', 'elenco', 'tabella', 'nota', 'immagine'],
        'allegato' => [],
    ];

    /** @var array<string, array<string, array<string, mixed>>> per progetto, i documenti per id; ognuno con le parti nelle tre lingue */
    private array $documentiDiProject = [];

    /** @return array<string, array<string, mixed>> i modelli del metodo per codice, nell'ordine del file di base */
    private static function modelliDelMetodo(string $tipo): array
    {
        return array_filter(self::modelliDiBase(), fn (array $modello) => in_array($tipo, $modello['metodi'], true));
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaDocumentiDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $codici = array_map('strval', array_keys(self::modelliDelMetodo($suo['tipo'])));

        $posti = array_flip($codici);
        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.documenti.elenca', 'codice',
            fn () => array_map(fn (string $codice) => ['codice' => $codice], $codici),
            fn (array $voce) => [sprintf('%03d', $posti[$voce['codice']])],
            fn (string $codice) => isset($posti[$codice]) ? [sprintf('%03d', $posti[$codice])] : null,
            regole: ['lingua' => ['sometimes', 'bail', 'string', Rule::in(self::LINGUE_DEI_MODELLI)]]);
        parse_str((string) parse_url($richiesta->url(), PHP_URL_QUERY), $query);
        $lingua = $query['lingua'] ?? $this->linguaDeiModelli();

        return [$stato, [
            'data' => array_map(fn (array $voce) => $this->voceDiDocumento($suo, $voce['codice'], $lingua), $pagina['data']),
            'successivo' => $pagina['successivo'],
        ]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaDocumentoDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        // Anche la ripetizione di una crea vuole chi gestisce.
        $this->soloChiGestisceIlProgetto($this->progettoColPiano($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.documenti.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $campi = $this->testi->validaCorpo($corpo, [
                'modello' => ['bail', 'required', 'string', Rule::in(array_map('strval', array_keys(self::modelliDelMetodo($suo['tipo']))))],
                'lingua' => ['bail', 'sometimes', 'required', 'string', Rule::in(self::LINGUE_DEI_MODELLI)],
            ]);

            if ($this->documentoDelModello($suo['id'], $campi['modello']) !== null) {
                throw new Problema('documento_gia_creato');
            }

            $righe = $this->modelliDiProject[$suo['workspace']][$campi['modello']] ?? [];
            $perLingua = [];

            foreach (self::LINGUE_DEI_MODELLI as $lingua) {
                $perLingua[$lingua] = array_column(self::partiDelModello($campi['modello'], $lingua, $righe), null, 'codice');
            }

            $manager = collect($suo['nomine'])->where('funzione', 'pm_responsabile')->sortBy('id')->first();
            $id = self::id();
            $this->documentiDiProject[$suo['id']][$id] = [
                'id' => $id, 'modello' => $campi['modello'], 'stato' => 'bozza', 'versione' => 1, 'lingua' => $campi['lingua'] ?? $this->linguaDeiModelli(),
                'responsabile_id' => $manager['nominativo_id'] ?? null, 'scadenza' => null,
                'modificato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_da' => $chi['persona'], 'versioni' => [],
                'parti' => array_map(fn (string $codice) => self::nuovaParteDiDocumento($codice, array_map(fn (array $parti) => $parti[$codice], $perLingua)), array_map('strval', array_keys($perLingua['it']))),
            ];

            return [201, ['data' => ['id' => $id]], ['Location' => "/v1/project/progetti/{$suo['id']}/documenti/{$id}"]];
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraDocumentoDiProject(Request $richiesta, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $campi = $this->testi->validaQuery(self::query($richiesta), [
            'lingua' => self::regolaDellaLinguaDelModello(),
            'versione' => ['sometimes', 'bail', 'integer', 'min:1', 'max:65535'],
        ]);
        $uno = $this->suoDocumento($suo['id'], $documento);
        $numero = isset($campi['versione']) ? (int) $campi['versione'] : $uno['versione'];
        $parti = $numero === $uno['versione'] && $uno['stato'] === 'bozza' ? self::copiaDelDocumento($uno) : $this->suaVersione($uno, $numero)['parti'];

        return [200, ['data' => [
            ...$this->voceDiDocumento($suo, $uno['modello'], $campi['lingua'] ?? $uno['lingua']),
            'riferimento' => self::modelliDiBase()[$uno['modello']]['riferimento'],
            'versione_mostrata' => $numero,
            'versioni' => array_map(fn (array $v) => $this->rigaDiVersione($suo, $v), array_reverse($uno['versioni'])),
            // L'elenco di distribuzione è quello degli stakeholder: lo legge solo chi gestisce.
            'distribuzione' => $this->accessoAlProgetto($suo, $chi) === 'gestisce'
                ? array_values(array_map(fn (array $stakeholder) => ['nome' => $stakeholder['nominato']['nome'] ?? null, 'ruolo' => $stakeholder['ruolo']], $this->listaDegliStakeholder($suo)))
                : null,
            'cambiamenti' => [],
            'parti' => array_map(fn (array $parte) => $this->conIDati($suo, $chi, $this->conIValori($suo, $chi, $parte)), $parti),
        ]]];
    }

    /** Le colonne di ogni fonte dei blocchi, come le dà il backoffice (spec 05 §6.4 e 06 §10). */
    private const COLONNE_DELLE_FONTI = [
        'obiettivo_perche' => ['campo', 'valore'], 'sponsor_date_budget_massimo' => ['campo', 'valore'], 'milestone_gate' => ['milestone', 'data', 'esito'],
        'wbs' => ['voce', 'deliverable'], 'programma' => ['attivita', 'durata', 'inizio', 'fine', 'dopo'], 'deliverable' => ['deliverable', 'responsabile', 'stato'],
        'requisiti_qualita' => ['deliverable', 'valore'], 'organizzazione_ruoli' => ['ruolo', 'persona'], 'responsabili_pacchetti' => ['pacchetto', 'responsabile'],
        'risorse' => ['persona', 'ruolo', 'disponibilita', 'tariffa'], 'budget_per_voce' => ['voce', 'budget'], 'budget_totale' => ['campo', 'importo'],
        'stakeholder' => ['nome', 'ruolo', 'interesse', 'influenza', 'coinvolgimento'], 'rischi' => ['rischio', 'punteggio', 'stato', 'risposta', 'responsabile'],
        'rischi_alti' => ['rischio', 'punteggio', 'stato', 'risposta', 'responsabile'], 'rischi_avvenuti' => ['rischio', 'punteggio', 'stato', 'risposta', 'responsabile'],
        'rischi_alti_questioni_aperte' => ['tipo', 'valore', 'stato', 'responsabile'], 'lezioni' => ['lezione', 'tipo', 'fase'],
        'richieste_modifica' => ['richiesta', 'motivo', 'stato'], 'piano_iniziale' => ['versione', 'data', 'fine', 'importo'], 'fine_budget_previsti' => ['campo', 'valore'],
        'documenti_emessi' => ['documento', 'versione', 'data'], 'business_case' => ['valore'], 'giustificazione_problema' => ['valore'], 'giustificazione_benefici' => ['valore'],
        'approccio_sviluppo' => ['approccio', 'motivazione'], 'approcci_gestione' => ['approccio', 'valore'], 'benefici' => ['beneficio', 'quando', 'verificato'],
        'comunicazione' => ['piano', 'distribuzione', 'impatto'],
    ];

    /** La classe di chi la legge, per le fonti il cui blocco ne ha una sola; le altre sono del piano. */
    private const CLASSE_DELLE_FONTI = [
        'obiettivo_perche' => ['gestisce', 'sponsor', 'membro'], 'business_case' => ['gestisce', 'sponsor', 'membro'], 'giustificazione_problema' => ['gestisce', 'sponsor', 'membro'],
        'giustificazione_benefici' => ['gestisce', 'sponsor', 'membro'], 'sponsor_date_budget_massimo' => ['gestisce', 'sponsor'], 'budget_totale' => ['gestisce', 'sponsor'],
        'budget_per_voce' => ['gestisce'], 'stakeholder' => ['gestisce'], 'rischi' => ['gestisce', 'sponsor'], 'rischi_alti' => ['gestisce', 'sponsor'],
        'rischi_avvenuti' => ['gestisce', 'sponsor'], 'rischi_alti_questioni_aperte' => ['gestisce', 'sponsor'], 'lezioni' => ['gestisce', 'sponsor'],
        'richieste_modifica' => ['gestisce', 'sponsor'],
    ];

    private const ORIGINE_DELLE_FONTI = [
        'obiettivo_perche' => 'scheda', 'sponsor_date_budget_massimo' => 'scheda', 'milestone_gate' => 'gantt', 'wbs' => 'wbs', 'programma' => 'gantt', 'deliverable' => 'wbs',
        'requisiti_qualita' => 'wbs', 'organizzazione_ruoli' => 'ruoli', 'responsabili_pacchetti' => 'wbs', 'risorse' => 'risorse', 'budget_per_voce' => 'costi',
        'budget_totale' => 'costi', 'stakeholder' => 'registri/stakeholder', 'rischi' => 'registri/rischi', 'rischi_alti' => 'registri/rischi', 'rischi_avvenuti' => 'registri/rischi',
        'rischi_alti_questioni_aperte' => 'registri/rischi', 'lezioni' => 'registri/lezioni', 'richieste_modifica' => 'modifiche', 'piano_iniziale' => 'modifiche',
        'fine_budget_previsti' => 'monitoraggio', 'documenti_emessi' => 'documenti',
    ];

    /**
     * Di un blocco il finto dà le colonne e la riserva per chi legge, non le righe: i dati del progetto li compone il backoffice.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $chi
     * @param  array<string, mixed>  $parte
     * @return array<string, mixed>
     */
    private function conIDati(array $progetto, array $chi, array $parte): array
    {
        if ($parte['genere'] !== 'blocco' || $parte['fonte'] === null) {
            return $parte;
        }

        $fonte = $parte['fonte'];
        $vede = in_array($this->accessoAlProgetto($progetto, $chi), self::CLASSE_DELLE_FONTI[$fonte] ?? ['gestisce', 'sponsor', 'membro', 'lettura'], true);
        $colonne = $fonte === 'approvvigionamenti'
            ? ($progetto['tipo'] === 'pmp' ? ['contratto', 'tipo_contratto', 'valore'] : ['contratto'])
            : self::COLONNE_DELLE_FONTI[$fonte];
        $origine = self::ORIGINE_DELLE_FONTI[$fonte] ?? null;

        return [...$parte, 'riservata' => ! $vede, 'testo' => $vede ? $parte['testo'] : null, 'dati' => $vede ? ['colonne' => $colonne, 'righe' => []] : null,
            'all_origine' => $origine === null ? null : ['vista' => $origine, 'riga_id' => null]];
    }

    /**
     * Il valore dei segnaposto di un testo coi dati del progetto di adesso, per chi legge. Il finto non tiene sponsor, rischi, azienda e
     * prossimo gate: quei valori sono `null`.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $chi
     * @param  array<string, mixed>  $parte
     * @return array<string, mixed>
     */
    private function conIValori(array $progetto, array $chi, array $parte): array
    {
        if ($parte['genere'] !== 'testo' || ($parte['testo'] ?? null) === null || preg_match_all('/\{\{([a-z_]+)\}\}/', $parte['testo'], $trovati) === 0) {
            return $parte;
        }

        $accesso = $this->accessoAlProgetto($progetto, $chi);
        $riassunti = self::riassuntiDelPiano($progetto);
        $cella = fn (string $tipo, mixed $valore, bool $vede = true) => $vede ? ['tipo' => $tipo, 'valore' => $valore] : null;
        $valori = [
            'progetto' => $cella('testo', $progetto['nome']),
            'azienda' => $cella('testo', null),
            'fase' => $cella('testo', $riassunti['fase_corrente']['nome'] ?? null),
            'inizio' => $cella('data', $progetto['inizio']),
            'fine' => $cella('data', $riassunti['fine_prevista']),
            'budget' => $cella('importo', ['importo' => self::bacDiProject($progetto), 'valuta' => $progetto['valuta']], in_array($accesso, ['gestisce', 'sponsor'], true)),
            'obiettivo' => $cella('html', self::inHtml($progetto['obiettivo'] ?? null), in_array($accesso, ['gestisce', 'sponsor', 'membro'], true)),
            'prossimogate' => $cella('data', null),
            'rischialti' => $cella('numero', 0, in_array($accesso, ['gestisce', 'sponsor'], true)),
            'sponsor' => $cella('persona', null),
            'pm' => $cella('persona', null),
            'autorizza' => $cella('persona', null),
        ];

        // Nell'ordine in cui i segnaposto compaiono nel testo, e un nome che non c'è è null: come nel backoffice.
        $delTesto = [];

        foreach (array_unique($trovati[1]) as $nome) {
            $delTesto[$nome] = $valori[$nome] ?? null;
        }

        return [...$parte, 'valori' => $delTesto];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaVersioniDiDocumento(Request $richiesta, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $versioni = array_column($this->suoDocumento($suo['id'], $documento)['versioni'], null, 'numero');
        $ordine = fn (int|string $numero) => [sprintf('%05d', (int) $numero)];
        [$stato, $pagina] = $this->pagina($richiesta, 'project.progetti.documenti.versioni.elenca', 'numero',
            fn () => array_map(fn (array $v) => ['numero' => (string) $v['numero']], array_values($versioni)),
            fn (array $voce) => $ordine($voce['numero']),
            fn (string $numero) => $ordine($numero),
            dalPiuRecente: true);

        return [$stato, [
            'data' => array_map(fn (array $voce) => $this->rigaDiVersione($suo, $versioni[(int) $voce['numero']]), $pagina['data']),
            'successivo' => $pagina['successivo'],
        ]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraVersioneDiDocumento(Request $richiesta, string $progetto, string $documento, string $numero): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $uno = $this->suoDocumento($suo['id'], $documento);
        $versione = preg_match('/^[1-9][0-9]{0,4}$/D', $numero) === 1 ? $this->suaVersione($uno, (int) $numero) : throw new Problema('non_trovato');
        $base = self::modelliDiBase()[$uno['modello']];

        return [200, ['data' => [
            ...$this->rigaDiVersione($suo, $versione),
            'lingua' => $versione['lingua'],
            'titolo' => $base['titoli_per_metodo'][$suo['tipo']][$versione['lingua']] ?? $base['titolo'][$versione['lingua']],
            'riferimento' => $base['riferimento'],
            'parti' => $versione['parti'],
        ]]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaVersioneDiDocumento(Request $richiesta, array $corpo, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->soloChiGestisceIlProgetto($this->progettoColPiano($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'documento' => $documento]];

        return $this->conIdempotenza($richiesta, 'project.progetti.documenti.versioni.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $documento) {
            $this->testi->validaCorpo($corpo, []);
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $uno = $this->suoDocumento($suo['id'], $documento);

            if ($uno['stato'] !== 'bozza') {
                throw new Problema('documento_non_in_bozza');
            }

            $this->tettoDelleVersioni($uno['versione']);
            $ora = now()->toImmutable()->startOfMillisecond();
            $versione = [
                'id' => self::id(), 'numero' => $uno['versione'], 'stato' => 'emesso', 'lingua' => $uno['lingua'],
                'parti' => array_map(fn (array $parte) => $this->conIDati($suo, $chi, $this->conIValori($suo, $chi, $parte)), self::copiaDelDocumento($uno)), 'emessa_il' => $ora, 'emessa_da' => $chi['persona'],
            ];
            $this->documentiDiProject[$suo['id']][$uno['id']] = [...$uno, 'stato' => 'emesso', 'modificato_il' => $ora, 'modificato_da' => $chi['persona'], 'versioni' => [...$uno['versioni'], $versione]];

            return [201, ['data' => ['id' => $versione['id'], 'numero' => $versione['numero']]], ['Location' => "/v1/project/progetti/{$suo['id']}/documenti/{$uno['id']}/versioni/{$versione['numero']}"]];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaBozzaDiDocumento(Request $richiesta, array $corpo, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->soloChiGestisceIlProgetto($this->progettoColPiano($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'documento' => $documento]];

        return $this->conIdempotenza($richiesta, 'project.progetti.documenti.bozza.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $documento) {
            $this->testi->validaCorpo($corpo, []);
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $uno = $this->suoDocumento($suo['id'], $documento);

            if ($uno['stato'] === 'bozza') {
                throw new Problema('documento_gia_in_bozza');
            }

            $numero = $uno['versione'] + 1;
            $this->tettoDelleVersioni($numero);
            $this->documentiDiProject[$suo['id']][$uno['id']] = [...$uno, 'stato' => 'bozza', 'versione' => $numero, 'modificato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_da' => $chi['persona']];

            return [201, ['data' => ['id' => $uno['id'], 'versione' => $numero]], ['Location' => "/v1/project/progetti/{$suo['id']}/documenti/{$uno['id']}"]];
        });
    }

    private function tettoDelleVersioni(int $numero): void
    {
        if ($numero > self::VERSIONI_PER_DOCUMENTO) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::VERSIONI_PER_DOCUMENTO], limite: 'versioni_per_documento');
        }
    }

    /**
     * @param  array<string, mixed>  $documento
     * @return list<array<string, mixed>>
     */
    private static function copiaDelDocumento(array $documento): array
    {
        return array_map(fn (array $parte) => self::parteDiDocumento($parte, $documento['lingua']), $documento['parti']);
    }

    /**
     * @param  array<string, mixed>  $documento
     * @return array<string, mixed>
     */
    private function suaVersione(array $documento, int $numero): array
    {
        return collect($documento['versioni'])->firstWhere('numero', $numero) ?? throw new Problema('non_trovato');
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $versione
     * @return array<string, mixed>
     */
    private function rigaDiVersione(array $progetto, array $versione): array
    {
        return [
            'id' => $versione['id'], 'numero' => $versione['numero'], 'stato' => $versione['stato'],
            'emessa_il' => $versione['emessa_il']->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'emessa_da' => $this->autoreDiDocumento($progetto, $versione['emessa_da']),
            'approvazione' => $this->approvazioneDellaVersione($progetto, $versione),
        ];
    }

    /**
     * Il gate che ha approvato la versione, chi ha deciso e quando, coi nomi di adesso; null per una versione non approvata.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $versione
     * @return array{gate: array{riga_id: string, nome: string}, decisore: array{nome: string|null, rimosso: bool}|null, il: string}|null
     */
    private function approvazioneDellaVersione(array $progetto, array $versione): ?array
    {
        $decisione = collect($this->decisioniDiGate)->firstWhere('id', $versione['approvata_decisione'] ?? null);

        if ($decisione === null) {
            return null;
        }

        return [
            'gate' => ['riga_id' => $decisione['riga_id'], 'nome' => (string) ($progetto['righe'][$decisione['riga_id']]['nome'] ?? '')],
            'decisore' => ($nome = $this->nomeDelNominativo($decisione['decisore_id'], $progetto['workspace'])) === null ? null : ['nome' => $nome['nome'], 'rimosso' => $nome['rimosso']],
            'il' => self::iso($decisione['creata_il']),
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array{nome: string|null, rimosso: bool}
     */
    private function autoreDiDocumento(array $progetto, string $persona): array
    {
        $nome = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => 'utente_id', 'valore' => $persona], $progetto['workspace'])['nome_visualizzato'];

        return ['nome' => $nome, 'rimosso' => $nome === null];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>|null  $documento
     */
    private function aPostoIlDocumento(array $progetto, string $momento, ?array $documento): bool
    {
        if ($documento === null) {
            return false;
        }

        $ultima = $documento['versioni'] === [] ? null : $documento['versioni'][count($documento['versioni']) - 1];

        if ($momento === 'ogni_periodo') {
            $domenica = ($this->impostazioniDiProject[$progetto['workspace']]['primo_giorno'] ?? 'lunedi') === 'domenica';
            $settimana = CarbonImmutable::parse(self::oggiAcquistoCrm(), 'UTC')->startOfWeek($domenica ? CarbonImmutable::SUNDAY : CarbonImmutable::MONDAY)->format('Y-m-d');

            return $ultima !== null && $ultima['emessa_il']->setTimezone(self::CRM_ACQUISTI_FUSO)->format('Y-m-d') >= $settimana;
        }

        if ($momento === 'ogni_gate') {
            $gate = collect($this->decisioniDiGate)->where('progetto', $progetto['id'])->where('esito', 'approvato')->max('creata_il');

            return $ultima !== null && ($gate === null || $ultima['emessa_il']->greaterThan($gate));
        }

        return $documento['stato'] !== 'bozza';
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaDocumentoDiProject(Request $richiesta, array $corpo, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'responsabile' => ['bail', 'sometimes', 'nullable', 'array', 'min:1'],
            'responsabile.utente_id' => ['bail', 'sometimes', 'nullable', 'string'],
            'responsabile.risorsa_id' => ['bail', 'sometimes', 'nullable', 'string'],
            'scadenza' => ['bail', 'sometimes', 'nullable', 'date_format:Y-m-d'],
            'lingua' => ['bail', 'sometimes', 'required', 'string', Rule::in(self::LINGUE_DEI_MODELLI)],
        ]);
        $uno = $this->suoDocumento($suo['id'], $documento);
        $dopo = $uno;

        if (array_key_exists('responsabile', $campi)) {
            $dopo['responsabile_id'] = $campi['responsabile'] === null ? null : $this->personaDelRegistro($suo, $uno, 'responsabile', $campi['responsabile']);
        }

        $dopo = array_replace($dopo, array_intersect_key($campi, ['scadenza' => true, 'lingua' => true]));

        if ($dopo !== $uno) {
            $dopo['modificato_il'] = now()->toImmutable()->startOfMillisecond();
            $dopo['modificato_da'] = $chi['persona'];
            $this->documentiDiProject[$suo['id']][$uno['id']] = $dopo;
        }

        return [200, ['data' => $this->voceDiDocumento($suo, $uno['modello'], $dopo['lingua'])]];
    }

    /** @return array{int, null} */
    private function eliminaDocumentoDiProject(Request $richiesta, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $uno = $this->suoDocumento($suo['id'], $documento);

        if ($uno['stato'] !== 'bozza' || $uno['versione'] > 1) {
            throw new Problema('documento_non_in_bozza');
        }

        unset($this->documentiDiProject[$suo['id']][$uno['id']]);

        return [204, null];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaParteDiDocumento(Request $richiesta, array $corpo, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->soloChiGestisceIlProgetto($this->progettoColPiano($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'documento' => $documento]];

        return $this->conIdempotenza($richiesta, 'project.progetti.documenti.parti.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $documento) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $genere = $corpo['genere'] ?? null;
            $forme = is_string($genere) ? (self::FORME_DELLE_PARTI[$genere] ?? self::FORME_DELLE_PARTI['proprio']) : self::FORME_DELLE_PARTI['proprio'];
            $campi = $this->testi->validaCorpo($corpo, [
                'genere' => ['bail', 'required', 'string', Rule::in(array_keys(self::FORME_DELLE_PARTI))],
                'forma' => $genere === 'allegato' ? ['prohibited'] : ['bail', 'required', 'string', Rule::in($forme)],
                'titolo' => ['bail', 'nullable', 'string', 'max:200', new NomeScritto],
                'testo' => ['bail', 'nullable', 'string', 'max:5000'],
                'dopo' => ['bail', 'nullable', 'string'],
            ]);
            $id = null;

            $annulla = $this->nellaBozzaDiProject($chi, $suo, $documento, function (array $parti) use ($campi, &$id) {
                $this->tettoDellePartiDiDocumento(count($parti) + 1);
                $posto = count($parti);

                if (($campi['dopo'] ?? null) !== null) {
                    $indice = array_search(strtolower($campi['dopo']), array_column($parti, 'id'), true);
                    $posto = $indice === false ? throw $this->campoDiParteRifiutato('dopo', 'validation.exists', 'non_trovato') : $indice + 1;
                }

                $codice = strtolower((string) Str::ulid());
                $base = ['codice' => $codice, 'genere' => $campi['genere'], 'fonte' => null, 'forma' => $campi['forma'] ?? null, 'titolo' => null, 'testo' => null, 'indicazione' => null, 'tolta' => false, 'origine' => 'progetto'];
                $parte = [...self::nuovaParteDiDocumento($codice, array_fill_keys(self::LINGUE_DEI_MODELLI, $base)), 'titolo' => $campi['titolo'] ?? null, 'testo' => $campi['testo'] ?? null];
                $id = $parte['id'];
                array_splice($parti, $posto, 0, [$parte]);

                return $parti;
            });

            return [201, ['data' => ['id' => $id]], $annulla];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaParteDiDocumento(Request $richiesta, array $corpo, string $progetto, string $documento, string $parte): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'titolo' => ['bail', 'sometimes', 'nullable', 'string', 'max:200', new NomeScritto],
            'testo' => ['bail', 'sometimes', 'nullable', 'string', 'max:5000'],
            'indicazione' => ['bail', 'sometimes', 'nullable', 'string'],
            'posizione' => ['bail', 'filled', 'integer:strict', 'min:1'],
            'tolta' => ['filled', 'boolean:strict'],
        ]);
        $lingua = '';

        $annulla = $this->nellaBozzaDiProject($chi, $suo, $documento, function (array $parti, array $uno) use ($campi, $parte, &$lingua) {
            $indice = $this->indiceDellaParte($parti, $parte);
            $sua = $parti[$indice];
            $lingua = $uno['lingua'];
            $delModello = $sua['per_lingua'][$lingua];

            if ($delModello['genere'] === 'blocco' && array_intersect_key($campi, ['testo' => true, 'indicazione' => true]) !== []) {
                throw new Problema('parte_del_progetto');
            }

            if (array_key_exists('indicazione', $campi)) {
                throw $this->campoDiParteRifiutato('indicazione', 'validation.prohibited', 'campo_estraneo');
            }

            foreach (['titolo', 'testo'] as $campo) {
                if (array_key_exists($campo, $campi)) {
                    $sua[$campo] = $campi[$campo] === $delModello[$campo] ? null : $campi[$campo];
                }
            }

            $sua['tolta'] = $campi['tolta'] ?? $sua['tolta'];
            $parti[$indice] = $sua;

            if (isset($campi['posizione'])) {
                if ($campi['posizione'] > count($parti)) {
                    throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.max.numeric', ['attribute' => 'posizione', 'max' => count($parti)]), 'regola' => 'valore_non_ammesso', 'pointer' => '#/posizione']]);
                }

                array_splice($parti, $indice, 1);
                array_splice($parti, $campi['posizione'] - 1, 0, [$sua]);
            }

            return $parti;
        });
        $parti = $this->documentiDiProject[$suo['id']][strtolower($documento)]['parti'];

        return [200, ['data' => self::parteDiDocumento($parti[$this->indiceDellaParte($parti, $parte)], $lingua)], $annulla];
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaParteDiDocumento(Request $richiesta, string $progetto, string $documento, string $parte): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);

        return [204, null, $this->nellaBozzaDiProject($chi, $suo, $documento, function (array $parti, array $uno) use ($parte) {
            $indice = $this->indiceDellaParte($parti, $parte);

            if ($parti[$indice]['per_lingua'][$uno['lingua']]['origine'] !== 'progetto') {
                throw new Problema('parte_di_base');
            }

            array_splice($parti, $indice, 1);

            return $parti;
        })];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function ripristinaDocumentoDiProject(Request $richiesta, array $corpo, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $this->testi->validaCorpo($corpo, []);

        $annulla = $this->nellaBozzaDiProject($chi, $suo, $documento, function (array $parti, array $uno) use ($suo) {
            $righe = $this->modelliDiProject[$suo['workspace']][$uno['modello']] ?? [];
            $perLingua = [];

            foreach (self::LINGUE_DEI_MODELLI as $lingua) {
                $perLingua[$lingua] = array_column(self::partiDelModello($uno['modello'], $lingua, $righe), null, 'codice');
            }

            $prima = array_column($parti, 'id', 'codice');

            return array_map(function (string $codice) use ($perLingua, $prima) {
                $parte = self::nuovaParteDiDocumento($codice, array_map(fn (array $tutte) => $tutte[$codice], $perLingua));

                // Le parti del modello tengono il loro id.
                return [...$parte, 'id' => $prima[$codice] ?? $parte['id']];
            }, array_map('strval', array_keys($perLingua[$uno['lingua']])));
        });
        $risposta = $this->mostraDocumentoDiProject($richiesta, $progetto, $documento);

        return [$risposta[0], $risposta[1], $annulla];
    }

    /**
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, mixed>  $progetto
     * @param  Closure(list<array<string, mixed>>, array<string, mixed>): list<array<string, mixed>>  $fai
     * @return array<string, string> l'header Annullamento, se qualcosa è cambiato
     */
    private function nellaBozzaDiProject(array $chi, array $progetto, string $documento, Closure $fai): array
    {
        $uno = $this->suoDocumento($progetto['id'], $documento);

        if ($uno['stato'] !== 'bozza') {
            throw new Problema('documento_non_in_bozza');
        }

        $prima = self::fotoDellePartiDiDocumento($uno['parti']);
        $parti = array_values($fai($uno['parti'], $uno));
        $dopo = self::fotoDellePartiDiDocumento($parti);
        $cambi = [];

        foreach (array_diff_key($prima, $dopo) as $id => $tolta) {
            $cambi[] = ['cosa' => 'documento', 'documento_id' => $uno['id'], 'versione' => $uno['versione'], 'riga_id' => (string) $id, 'azione' => 'tolta', 'parte' => $tolta['parte']];
        }

        foreach ($dopo as $id => $valori) {
            $cambio = ['cosa' => 'documento', 'documento_id' => $uno['id'], 'versione' => $uno['versione'], 'riga_id' => (string) $id];

            if (! isset($prima[$id])) {
                $cambi[] = [...$cambio, 'azione' => 'nata', 'valori' => $valori['campi']];

                continue;
            }

            $campi = [];

            foreach ($valori['campi'] as $campo => $valore) {
                if (! self::ugualiInProject($prima[$id]['campi'][$campo], $valore)) {
                    $campi[$campo] = [$prima[$id]['campi'][$campo], $valore];
                }
            }

            if ($campi !== []) {
                $cambi[] = [...$cambio, 'azione' => 'cambiata', 'campi' => $campi];
            }
        }

        if ($cambi === []) {
            return [];
        }

        $this->documentiDiProject[$progetto['id']][$uno['id']] = [...$uno, 'parti' => $parti, 'modificato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_da' => $chi['persona']];
        $id = self::id();
        $this->scrittureDiProject[$id] = [
            'id' => $id, 'progetto' => $progetto['id'], 'autore' => $chi['persona'], 'versione' => $progetto['versione_piano'],
            'creata_il' => now()->toImmutable()->startOfMillisecond(), 'cambi' => $cambi, 'annullata_il' => null,
        ];

        return ['Annullamento' => $id];
    }

    /**
     * Come ScrittureDeiDocumenti::annulla del backoffice: tutto o niente.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $scrittura
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function annullaScritturaDiDocumento(array $progetto, array $scrittura, array $chi): void
    {
        $cambiato = fn () => new Problema('modificato_dopo');
        $uno = $this->documentiDiProject[$progetto['id']][$scrittura['cambi'][0]['documento_id']] ?? throw $cambiato();
        ($uno['stato'] === 'bozza' && $uno['versione'] === $scrittura['cambi'][0]['versione']) || throw $cambiato();
        $adesso = self::fotoDellePartiDiDocumento($uno['parti']);
        $parti = [];

        foreach ($adesso as $id => $foto) {
            $parti[$id] = [...$foto['parte'], 'posizione' => $foto['campi']['posizione']];
        }

        $ordine = [];

        foreach ($scrittura['cambi'] as $c) {
            $id = $c['riga_id'];
            isset($parti[$id]) !== ($c['azione'] === 'tolta') || throw $cambiato();

            if ($c['azione'] === 'tolta') {
                $parti[$id] = $c['parte'];

                continue;
            }

            foreach ($c['azione'] === 'nata' ? $c['valori'] : array_map(fn (array $campo) => $campo[1], $c['campi']) as $campo => $valore) {
                self::ugualiInProject($adesso[$id]['campi'][$campo], $valore) || throw $cambiato();
            }

            if ($c['azione'] === 'nata') {
                $ordine[] = $id;

                continue;
            }

            foreach ($c['campi'] as $campo => [$prima]) {
                $parti[$id][$campo] = $prima;
            }
        }

        $parti = array_diff_key($parti, array_flip($ordine));
        $this->tettoDellePartiDiDocumento(count($parti) > count($adesso) ? count($parti) : 0);
        uasort($parti, fn (array $a, array $b) => [$a['posizione'], $a['id']] <=> [$b['posizione'], $b['id']]);
        $this->documentiDiProject[$progetto['id']][$uno['id']] = [
            ...$uno, 'parti' => array_values(array_map(fn (array $parte) => array_diff_key($parte, ['posizione' => true]), $parti)),
            'modificato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_da' => $chi['persona'],
        ];
    }

    private function tettoDellePartiDiDocumento(int $quante): void
    {
        if ($quante > self::PARTI_PER_DOCUMENTO) {
            throw new Problema('limite_raggiunto', limite: 'parti_per_documento', estensioni: ['limite' => self::PARTI_PER_DOCUMENTO]);
        }
    }

    private function campoDiParteRifiutato(string $campo, string $testo, string $regola): Problema
    {
        return new Problema('dati_non_validi', [['detail' => $this->testi->testo($testo, ['attribute' => $campo]), 'regola' => $regola, 'pointer' => '#/'.$campo]]);
    }

    /** @param list<array<string, mixed>> $parti */
    private function indiceDellaParte(array $parti, string $id): int
    {
        $indice = array_search(strtolower($id), array_column($parti, 'id'), true);

        return $indice === false ? throw new Problema('non_trovato') : (int) $indice;
    }

    /**
     * @param  list<array<string, mixed>>  $parti
     * @return array<string, array{campi: array<string, mixed>, parte: array<string, mixed>}>
     */
    private static function fotoDellePartiDiDocumento(array $parti): array
    {
        $foto = [];

        foreach ($parti as $indice => $parte) {
            $foto[$parte['id']] = [
                'campi' => ['titolo' => $parte['titolo'], 'testo' => $parte['testo'], 'tolta' => $parte['tolta'], 'per_lingua' => $parte['per_lingua'], 'posizione' => $indice + 1],
                'parte' => [...$parte, 'posizione' => $indice + 1],
            ];
        }

        return $foto;
    }

    /**
     * Una parte com'è nata dal modello: `titolo` e `testo` scritti da una persona stanno fuori dai testi del modello.
     *
     * @param  array<string, array<string, mixed>>  $perLingua
     * @return array<string, mixed>
     */
    private static function nuovaParteDiDocumento(string $codice, array $perLingua): array
    {
        $tolta = (bool) $perLingua['it']['tolta'];
        // Dal modello restano i soli testi e ciò che la parte è: il posto è l'ordine, e `tolta` sta sulla parte.
        $perLingua = array_map(fn (array $parte) => array_intersect_key($parte, array_flip(array_diff(self::CAMPI_DI_UNA_PARTE_DI_DOCUMENTO, ['id', 'tolta']))), $perLingua);

        return ['id' => self::id(), 'codice' => $codice, 'per_lingua' => $perLingua, 'titolo' => null, 'testo' => null, 'tolta' => $tolta];
    }

    /**
     * @param  array<string, mixed>  $parte
     * @return array<string, mixed>
     */
    private static function parteDiDocumento(array $parte, string $lingua): array
    {
        $dati = array_replace(array_fill_keys(self::CAMPI_DI_UNA_PARTE_DI_DOCUMENTO, null), $parte['per_lingua'][$lingua], ['id' => $parte['id'], 'tolta' => $parte['tolta']]);

        return [...$dati, 'titolo' => $parte['titolo'] ?? $dati['titolo'], 'testo' => $parte['testo'] ?? $dati['testo'], 'riservata' => false, 'file' => $parte['file'] ?? null];
    }

    /** @return array<string, mixed> */
    private function suoDocumento(string $progetto, string $id): array
    {
        return $this->documentiDiProject[$progetto][strtolower($id)] ?? throw new Problema('non_trovato');
    }

    /** @return array<string, mixed>|null */
    private function documentoDelModello(string $progetto, string $modello): ?array
    {
        return collect($this->documentiDiProject[$progetto] ?? [])->firstWhere('modello', $modello);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function voceDiDocumento(array $progetto, string $modello, string $lingua): array
    {
        $uno = $this->documentoDelModello($progetto['id'], $modello);
        $base = self::modelliDiBase()[$modello];
        $oggi = self::oggiAcquistoCrm();
        $scadenza = $uno['scadenza'] ?? $this->scadenzaDelMomento($progetto, $base['momento'], $oggi);
        $parti = $uno === null
            ? self::partiDelModello($modello, $lingua, $this->modelliDiProject[$progetto['workspace']][$modello] ?? [])
            : array_map(fn (array $parte) => self::parteDiDocumento($parte, $uno['lingua']), $uno['parti']);
        $autore = $uno === null ? null : ['il' => $uno['modificato_il']->utc()->format('Y-m-d\TH:i:s.v\Z'), 'autore' => $this->autoreDiDocumento($progetto, $uno['modificato_da'])];
        $aPosto = $this->aPostoIlDocumento($progetto, $base['momento'], $uno);
        $corrente = $uno === null || $uno['stato'] === 'bozza' ? null : $this->rigaDiVersione($progetto, $this->suaVersione($uno, $uno['versione']));

        return [
            'id' => $uno['id'] ?? null,
            'modello' => $modello,
            'titolo' => $base['titoli_per_metodo'][$progetto['tipo']][$lingua] ?? $base['titolo'][$lingua],
            'momento' => $base['momento'],
            'stato' => $uno['stato'] ?? 'da_preparare',
            'versione' => $uno['versione'] ?? null,
            'lingua' => $uno['lingua'] ?? null,
            'responsabile' => $this->responsabileDelRegistro($uno['responsabile_id'] ?? null, $progetto),
            'scadenza' => $scadenza,
            'scadenza_fissata' => ($uno['scadenza'] ?? null) !== null,
            'in_ritardo' => ! $aPosto && $scadenza !== null && $scadenza < $oggi,
            'a_posto' => $aPosto,
            'superato' => false,
            'ultima_modifica' => $autore,
            'emissione' => $corrente === null ? null : ['il' => $corrente['emessa_il'], 'da' => $corrente['emessa_da']],
            'approvazione' => $corrente['approvazione'] ?? null,
            'parti_dal_progetto' => count(array_filter($parti, fn (array $parte) => $parte['genere'] === 'blocco' && ! $parte['tolta'])),
        ];
    }

    /**
     * I modelli dei documenti di questa fase, come App\Project\DocumentiDelGate::momenti: il suo momento (avvio la prima fase, pianificazione la seconda,
     * chiusura l'ultima) e «ogni gate»; mai «ogni periodo».
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $gate
     * @return list<string>
     */
    private function modelliDelGate(array $progetto, array $gate): array
    {
        $fasi = self::fasiDiProject(new AlberoDiProject($progetto['righe']));
        $posto = array_search($gate['padre_id'], $fasi, true);
        $momenti = ['ogni_gate'];

        if ($posto === 0) {
            $momenti[] = 'avvio';
        }

        if ($posto === 1) {
            $momenti[] = 'pianificazione';
        }

        if ($posto !== false && $posto === count($fasi) - 1) {
            $momenti[] = 'chiusura';
        }

        return array_values(array_filter(array_map('strval', array_keys(self::modelliDelMetodo($progetto['tipo']))), fn (string $modello) => in_array(self::modelliDiBase()[$modello]['momento'], $momenti, true)));
    }

    /**
     * Le voci dei documenti della fase del gate, come `documenti.elenca`: anche quelli da preparare.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $gate
     * @return list<array<string, mixed>>
     */
    private function documentiDelGate(array $progetto, array $gate): array
    {
        $lingua = $this->linguaDeiModelli();

        return array_map(fn (string $modello) => $this->voceDiDocumento($progetto, $modello, $lingua), $this->modelliDelGate($progetto, $gate));
    }

    /**
     * Le versioni che «approvato» approverebbe adesso: l'ultima emessa dei documenti della fase e quella degli «ogni gate» a posto. Un documento riaperto non c'è.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $gate
     * @return list<array{documento_id: string, versione: int}>
     */
    private function documentiDaApprovare(array $progetto, array $gate): array
    {
        $modelli = $this->modelliDelGate($progetto, $gate);
        $approvabili = [];

        foreach ($this->documentiDiProject[$progetto['id']] ?? [] as $documento) {
            if (! in_array($documento['modello'], $modelli, true) || $documento['stato'] !== 'emesso') {
                continue;
            }

            if (self::modelliDiBase()[$documento['modello']]['momento'] === 'ogni_gate' && ! $this->aPostoIlDocumento($progetto, 'ogni_gate', $documento)) {
                continue;
            }

            $approvabili[] = ['documento_id' => $documento['id'], 'versione' => $documento['versione']];
        }

        return $approvabili;
    }

    /**
     * Si approva solo ciò che si è visto: le versioni lette sono le stesse che approverebbe la decisione. Il 409 dice quali documenti del progetto non tornano,
     * `{id, nome}` in ordine di id (nome = il titolo del documento); un id che non è del progetto non c'è.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<array{documento_id: string, versione: int}>  $daApprovare
     * @param  list<array{documento_id: string, versione: int}>  $letti
     */
    private function controllaIDocumentiLetti(array $progetto, array $daApprovare, array $letti): void
    {
        $chiave = fn (array $voce) => strtolower($voce['documento_id']).'#'.$voce['versione'];
        $attese = array_unique(array_map($chiave, $daApprovare));
        $viste = array_unique(array_map($chiave, $letti));
        sort($attese);
        sort($viste);

        if ($attese === $viste) {
            return;
        }

        $diverse = array_diff(array_merge($attese, $viste), array_intersect($attese, $viste));
        $ids = array_values(array_unique(array_map(fn (string $voce) => explode('#', $voce)[0], $diverse)));
        sort($ids);
        $documenti = [];

        foreach ($ids as $id) {
            $uno = $this->documentiDiProject[$progetto['id']][$id] ?? null;

            if ($uno !== null) {
                $base = self::modelliDiBase()[$uno['modello']];
                $documenti[] = ['id' => $uno['id'], 'nome' => $base['titoli_per_metodo'][$progetto['tipo']][$uno['lingua']] ?? $base['titolo'][$uno['lingua']]];
            }
        }

        throw new Problema('documenti_cambiati', estensioni: ['documenti' => $documenti]);
    }

    /** @param array<string, mixed> $progetto */
    private function scadenzaDelMomento(array $progetto, string $momento, string $oggi): ?string
    {
        if ($momento === 'ogni_periodo') {
            $domenica = ($this->impostazioniDiProject[$progetto['workspace']]['primo_giorno'] ?? 'lunedi') === 'domenica';

            return CarbonImmutable::parse($oggi, 'UTC')->startOfWeek($domenica ? CarbonImmutable::SUNDAY : CarbonImmutable::MONDAY)->addDays($domenica ? 5 : 4)->format('Y-m-d');
        }

        $fasi = self::fasiDiProject(new AlberoDiProject($progetto['righe']));
        $voci = $this->vociGate($progetto, $fasi);
        $voce = match ($momento) {
            'avvio' => $voci[0] ?? null,
            'pianificazione' => $voci[1] ?? null,
            'chiusura' => $voci === [] ? null : $voci[count($voci) - 1],
            default => collect($voci)->first(fn (array $v) => $v['gate'] !== null && $v['gate']['gate_stato'] !== 'approvato'),
        };
        $data = $voce['gate']['data'] ?? null;

        return $data === null ? null : (new CalendarioDiProject($this->paeseDiProject($progetto), $progetto['chiusure']))->prima($data, 3);
    }

    /**
     * Il file di una parte `allegato`, o `proprio` di forma `immagine` con un'immagine (DocumentiFileController::crea): `multipart/form-data` col solo campo `file`, solo chi gestisce e solo in
     * bozza. Un secondo file sostituisce il primo, che il finto tiene (`file_depositati`) perché una versione emessa lo ricorda. Niente Annulla, niente scrittura del piano: il documento dice
     * solo chi l'ha cambiato. Il finto non ha antivirus (ogni file è `non_scansionato`), non rifiuta eseguibili e non conta la quota del workspace.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaFileDiParte(Request $richiesta, string $progetto, string $documento, string $parte): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $this->parteVivaInBozza($this->suoDocumento($suo['id'], $documento), $parte);
        [$nome, $contenuto] = $this->fileDiUnaParteDalForm($richiesta);
        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenuto);
        $tipo = is_string($tipo) && $tipo !== '' ? strtolower($tipo) : 'application/octet-stream';
        $impronta = ['corpo' => ['file' => hash('sha256', $contenuto)], 'percorso' => ['progetto' => $progetto, 'documento' => $documento, 'parte' => $parte]];

        return $this->conIdempotenza($richiesta, 'project.progetti.documenti.parti.file.crea', $chi, $impronta, function () use ($chi, $progetto, $documento, $parte, $nome, $contenuto, $tipo) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $uno = $this->suoDocumento($suo['id'], $documento);
            $indice = $this->parteVivaInBozza($uno, $parte);
            $sua = $uno['parti'][$indice];
            $delModello = $sua['per_lingua'][$uno['lingua']];

            if (! ($delModello['genere'] === 'allegato' || ($delModello['genere'] === 'proprio' && $delModello['forma'] === 'immagine' && in_array($tipo, self::IMMAGINI_DI_PARTE, true)))) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.in', ['attribute' => $this->testi->nome('file')]), 'regola' => 'valore_non_ammesso', 'pointer' => '#/file']]);
            }

            $id = self::id();
            $voce = ['id' => $id, 'nome' => $nome, 'dimensione' => strlen($contenuto), 'mime' => $tipo, 'stato' => 'non_scansionato', 'creato_il' => self::iso(now()->toImmutable()->startOfMillisecond())];
            $uno['parti'][$indice]['file'] = $voce;
            $uno['file_depositati'][$id] = [...$voce, 'contenuto' => $contenuto];
            $this->documentiDiProject[$suo['id']][$uno['id']] = [...$uno, 'modificato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_da' => $chi['persona']];

            return [201, ['data' => $voce], ['Location' => "/v1/project/progetti/{$suo['id']}/documenti/{$uno['id']}/parti/{$sua['id']}/file"]];
        });
    }

    /**
     * Il contenuto del file della parte (DocumentiFileController::mostra): con `versione` quello che la versione emessa ricorda, anche se la bozza dopo l'ha sostituito. Una parte senza file o
     * di un altro documento è 404.
     *
     * @return array{int, string, array<string, string>}
     */
    private function mostraFileDiParte(Request $richiesta, string $progetto, string $documento, string $parte): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $campi = $this->testi->validaQuery(self::query($richiesta), ['versione' => ['sometimes', 'bail', 'integer', 'min:1', 'max:65535']]);
        $uno = $this->suoDocumento($suo['id'], $documento);
        $numero = isset($campi['versione']) ? (int) $campi['versione'] : null;

        if ($numero === null || ($numero === $uno['versione'] && $uno['stato'] === 'bozza')) {
            $sua = $uno['parti'][$this->indiceDellaParte($uno['parti'], $parte)];
            $voluto = $sua['file']['id'] ?? null;
        } else {
            $copia = collect($this->suaVersione($uno, $numero)['parti'])->firstWhere('id', strtolower($parte));
            $voluto = $copia['file']['id'] ?? null;
        }

        $file = $voluto === null ? throw new Problema('non_trovato') : ($uno['file_depositati'][$voluto] ?? throw new Problema('non_trovato'));

        return [200, $file['contenuto'], [
            'Content-Type' => 'application/octet-stream', 'Content-Length' => (string) strlen($file['contenuto']),
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '\\'], '_', $file['nome']).'"',
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]];
    }

    /**
     * Il documento dev'essere in bozza (409 `documento_non_in_bozza`) e la parte viva (404).
     *
     * @param  array<string, mixed>  $documento
     */
    private function parteVivaInBozza(array $documento, string $parte): int
    {
        if ($documento['stato'] !== 'bozza') {
            throw new Problema('documento_non_in_bozza');
        }

        $indice = $this->indiceDellaParte($documento['parti'], $parte);

        return $documento['parti'][$indice]['tolta'] ? throw new Problema('non_trovato') : $indice;
    }

    /** @return array{string, string} il nome e i byte del solo campo `file` del multipart; ogni altro campo è `campo_estraneo` */
    private function fileDiUnaParteDalForm(Request $richiesta): array
    {
        $file = null;
        $errori = [];
        $lette = $richiesta->method() === 'POST' && $richiesta->isMultipart() ? $richiesta->data() : [];

        foreach ($lette as $pezzo) {
            if (! is_array($pezzo) || ! isset($pezzo['name']) || $pezzo['name'] === '_method') {
                continue;
            }

            $contenuto = $pezzo['contents'] ?? '';
            $contenuto = is_resource($contenuto) ? (string) stream_get_contents($contenuto) : (string) $contenuto;

            if ($pezzo['name'] === 'file' && isset($pezzo['filename'])) {
                $nome = trim(mb_substr(basename(str_replace('\\', '/', (string) $pezzo['filename'])), 0, 255));
                $file = [$nome === '' ? 'file' : $nome, $contenuto];

                continue;
            }

            $errori[] = ['detail' => $this->testi->testo('validation.prohibited', ['attribute' => $this->testi->nome((string) $pezzo['name'])]), 'regola' => 'campo_estraneo', 'pointer' => '#/'.$pezzo['name']];
        }

        if ($file !== null && strlen($file[1]) > self::FILE_DI_PARTE_BYTE) {
            throw new Problema('file_troppo_grande');
        }

        if ($file === null) {
            $errori[] = ['detail' => $this->testi->testo('validation.required', ['attribute' => $this->testi->nome('file')]), 'regola' => 'obbligatorio', 'pointer' => '#/file'];
        }

        if ($errori !== [] || $file === null) {
            throw new Problema('dati_non_validi', $errori);
        }

        return $file;
    }

    /**
     * Il valore di una cella `html` è HTML chiuso (#4781): un testo vecchio senza tag diventa paragrafi (escape, riga vuota = paragrafo,
     * a capo = `br`). Un testo che ha già dei tag resta com'è: il finto non lo ripulisce, lo fa il backoffice.
     */
    private static function inHtml(?string $testo): ?string
    {
        if ($testo === null || preg_match('/<\/?[a-zA-Z][^>]*>/', $testo) === 1) {
            return $testo;
        }

        $html = '';

        foreach (preg_split('/\n[ \t]*\n+/', trim(str_replace("\r\n", "\n", $testo))) ?: [] as $paragrafo) {
            if (trim($paragrafo) !== '') {
                $html .= '<p>'.str_replace("\n", '<br>', str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], trim($paragrafo))).'</p>';
            }
        }

        return $html;
    }
}
