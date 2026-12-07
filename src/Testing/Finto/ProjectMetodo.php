<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * I campi del metodo e le undici tabelle di UNI 11648, PMP e PRINCE2 (#4604, zr-project R-28): `project.progetti.metodo.*` e
 * `project.progetti.<tabella>.{elenca,crea,modifica,elimina}`, come MetodoController, App\Project\Metodo e AnnullamentoDelMetodo
 * del backoffice. Una riga eliminata resta, segnata `archiviata`; i campi singoli sono la riga della tabella `campi`.
 */
trait ProjectMetodo
{
    private const RIGHE_PER_TABELLA_DEL_METODO = 1000;

    private const TIPI_COL_METODO = ['uni11648', 'pmp', 'prince2'];

    private const TABELLE_DEL_METODO = [
        'benefici' => ['uni11648'], 'comunicazioni' => ['uni11648'], 'cambiamenti-organizzativi' => ['uni11648', 'pmp'],
        'informazioni' => ['uni11648'], 'approvvigionamenti' => ['uni11648', 'pmp'], 'conformita' => ['pmp'], 'escalation' => ['pmp'],
        'ambiente' => ['pmp'], 'impedimenti' => ['pmp'], 'artefatti' => ['pmp'], 'piani' => ['prince2'],
    ];

    private const PERSONA_DEL_METODO = ['benefici' => 'responsabile', 'impedimenti' => 'responsabile', 'piani' => 'consegnato_a'];

    private const AREE_DELLE_TOLLERANZE = ['benefici', 'costi', 'tempistica', 'qualita', 'ambito', 'sostenibilita', 'rischio'];

    private const AREE_DELLA_DELEGA = ['costi', 'tempistica'];

    private const DI_UNA_TOLLERANZA = ['valore_pianificato', 'tolleranza', 'si_porta_a'];

    /** I campi di progetto: li leggono il membro e lo sponsor. */
    private const METODO_DI_PROGETTO = [
        'uni11648' => ['bc_problema', 'bc_benefici', 'governo_approccio'],
        'prince2' => ['mandato', 'brief', 'business_case', 'approccio_cambiamenti', 'approccio_benefici', 'approccio_commerciale',
            'approccio_comunicazione', 'approccio_digitale', 'approccio_questioni', 'approccio_qualita', 'approccio_rischio',
            'approccio_sostenibilita'],
    ];

    /** Quelli delle pratiche: li leggono la sola lettura e lo sponsor. */
    private const METODO_DELLE_PRATICHE = [
        'uni11648' => ['sostenibilita_obiettivi', 'sostenibilita_misura', 'sostenibilita_chi', 'sostenibilita_ultimo_controllo'],
        'pmp' => ['approccio', 'approccio_motivo', 'complessita', 'dimensione', 'ambito_accordo_il', 'ambito_accordo_chi',
            'gruppo_regole', 'gruppo_stile', 'governo_regole', 'metriche_successo'],
        'prince2' => ['tolleranze'],
    ];

    /** @var array<string, array<string, mixed>> le righe di tutte le tabelle e quelle dei campi, per id, in ordine di nascita */
    private array $righeDelMetodo = [];

    /** @return array{int, array<string, mixed>} */
    private function mostraMetodo(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColMetodo($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if (self::campiDelMetodoLetti($accesso, $suo['tipo']) === []) {
            throw new Problema('permesso_negato');
        }

        return [200, ['data' => $this->formaDeiCampi($suo, $accesso)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaMetodo(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColMetodo($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, self::regoleDeiCampiDelMetodo($suo['tipo']));
        $this->tolleranzeAmmesse($campi['tolleranze'] ?? []);

        $riga = $this->campiDelMetodoScritti($suo['id']) ?? self::rigaVuotaDelMetodo($suo['id'], 'campi', self::id());
        $prima = self::fotoDelMetodo($riga);
        $riga['dati'] = [...$riga['dati'], ...array_diff_key($campi, ['tolleranze' => true])];

        // Ogni area sta in un dato suo: si scrive e si annulla senza toccare le altre.
        foreach ($campi['tolleranze'] ?? [] as $voce) {
            $chiave = "tolleranza_{$voce['area']}";
            $riga['dati'][$chiave] = array_replace(
                array_fill_keys(self::DI_UNA_TOLLERANZA, null), (array) ($riga['dati'][$chiave] ?? []), array_diff_key($voce, ['area' => true]),
            );
        }

        $header = $this->salvaLaRigaCambiata($suo, $chi, $riga, $prima);

        return [200, ['data' => $this->formaDeiCampi($suo, 'gestisce')], $header];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaTabellaDelMetodo(Request $richiesta, string $progetto, string $tabella): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoConLaTabella($chi['workspace'], $progetto, $tabella);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if ($accesso === 'membro') {
            throw new Problema('permesso_negato');
        }

        return $this->pagina($richiesta, "project.progetti.{$tabella}.elenca:{$suo['id']}", 'id',
            fn () => array_values(array_map(fn (array $riga) => $this->formaDellaRigaDelMetodo($suo, $riga, $accesso), $this->righeDellaTabella($suo['id'], $tabella))),
            fn (array $riga) => [$riga['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRigaDelMetodo(Request $richiesta, array $corpo, string $progetto, string $tabella): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        // Anche la ripetizione di una crea vuole chi gestisce.
        $this->soloChiGestisceIlProgetto($this->progettoConLaTabella($chi['workspace'], $progetto, $tabella), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, "project.progetti.{$tabella}.crea", $chi, $impronta, function () use ($chi, $corpo, $progetto, $tabella) {
            $suo = $this->progettoConLaTabella($chi['workspace'], $progetto, $tabella);
            $campi = $this->testi->validaCorpo($corpo, self::regoleDellaRigaDelMetodo($corpo, $tabella, $suo['tipo'], true));
            $this->importoNellaValuta($suo, 'valore', $campi['valore'] ?? null);

            if (count($this->righeDellaTabella($suo['id'], $tabella)) >= self::RIGHE_PER_TABELLA_DEL_METODO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_TABELLA_DEL_METODO], limite: 'righe_per_tabella_del_metodo');
            }

            $colonne = self::colonneDelMetodo($tabella, $suo['tipo']);
            $riga = self::rigaVuotaDelMetodo($suo['id'], $tabella, self::id());
            $riga['dati'] = array_replace(array_map(fn (array $colonna) => $colonna[0], $colonne), array_intersect_key($campi, $colonne))
                + ($tabella === 'benefici' ? ['verificato_da' => null, 'verificato_il' => null] : []);
            $riga = $this->conLaPersonaDelMetodo($suo, $riga, $campi);
            $riga['creata_il'] = $riga['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
            $this->righeDelMetodo[$riga['id']] = $riga;
            $header = $this->ricordaScritturaDiRegistro($suo, $chi, [['cosa' => 'metodo', 'riga_id' => $riga['id'], 'azione' => 'nata', 'valori' => self::fotoDelMetodo($riga)]]);

            return [201, ['data' => $this->formaDellaRigaDelMetodo($suo, $riga, 'gestisce')],
                ['Location' => "/v1/project/progetti/{$suo['id']}/{$tabella}/{$riga['id']}", ...$header]];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaRigaDelMetodo(Request $richiesta, array $corpo, string $progetto, string $id, string $tabella): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        // A progetto chiuso un beneficio si verifica ancora, e solo quello (#4863): prima di ogni altro controllo.
        if ($tabella === 'benefici' && ($this->progettoDelWorkspace($chi['workspace'], $progetto)['chiuso_il'] ?? null) !== null && array_keys($corpo) !== ['verificato']) {
            throw new Problema('progetto_chiuso');
        }

        $suo = $this->progettoConLaTabella($chi['workspace'], $progetto, $tabella);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, self::regoleDellaRigaDelMetodo($corpo, $tabella, $suo['tipo'], false));
        $this->importoNellaValuta($suo, 'valore', $campi['valore'] ?? null);

        $riga = $this->righeDellaTabella($suo['id'], $tabella)[strtolower($id)] ?? throw new Problema('non_trovato');
        $prima = self::fotoDelMetodo($riga);
        $eraVerificato = ($riga['dati']['verificato'] ?? false) === true;
        $riga['dati'] = array_replace($riga['dati'], array_intersect_key($campi, self::colonneDelMetodo($tabella, $suo['tipo'])));
        $riga = $this->conLaPersonaDelMetodo($suo, $riga, $campi);

        // Chi e quando li segna il server, al passaggio: ripetere il segno non li cambia.
        if (array_key_exists('verificato', $campi) && $campi['verificato'] !== $eraVerificato) {
            $verificatore = null;

            if ($campi['verificato']) {
                $verificatore = self::id();
                $this->nominativiDiProject[$verificatore] = ['utente_id', $chi['persona'], $suo['id'], $suo['workspace'], 'persona', $riga['id']];
            }

            $riga['dati'] = [...$riga['dati'], 'verificato_da' => $verificatore,
                'verificato_il' => $campi['verificato'] ? self::iso(now()->toImmutable()->startOfMillisecond()) : null];
        }

        $header = $this->salvaLaRigaCambiata($suo, $chi, $riga, $prima);

        return [200, ['data' => $this->formaDellaRigaDelMetodo($suo, $this->righeDelMetodo[$riga['id']], 'gestisce')], $header];
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaRigaDelMetodo(Request $richiesta, string $progetto, string $id, string $tabella): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoConLaTabella($chi['workspace'], $progetto, $tabella);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $riga = $this->righeDellaTabella($suo['id'], $tabella)[strtolower($id)] ?? throw new Problema('non_trovato');
        $this->righeDelMetodo[$riga['id']]['archiviata'] = true;

        return [204, null, $this->ricordaScritturaDiRegistro($suo, $chi, [['cosa' => 'metodo', 'riga_id' => $riga['id'], 'azione' => 'tolta']])];
    }

    /**
     * Ciò che tornerebbe non è cambiato dopo, e passa le regole di una scrittura nuova.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $scrittura
     */
    private function annullaScritturaDelMetodo(array $progetto, array $scrittura): void
    {
        $cambiato = fn () => new Problema('modificato_dopo');

        $prodotti = false;
        $nati = [];
        // Il backoffice annulla in una transazione: a qualunque rifiuto qui si rimette tutto com'era.
        $comera = $this->righeDelMetodo;

        try {
            // Una scrittura del metodo tocca una riga sola; quella di un prodotto anche le parti che ha legato.
            foreach ($scrittura['cambi'] as $cambio) {
                $riga = $this->righeDelMetodo[$cambio['riga_id']] ?? throw $cambiato();

                if ($riga['archiviata'] !== ($cambio['azione'] === 'tolta')) {
                    throw $cambiato();
                }

                if ($cambio['azione'] === 'tolta') {
                    $this->riferimentiAncoraAmmessi($progetto, ['registro' => 'metodo', 'responsabile_id' => $riga['responsabile_id']], ['responsabile_id']) || throw $cambiato();

                    if (count($this->righeDellaTabella($progetto['id'], $riga['tabella'])) >= self::RIGHE_PER_TABELLA_DEL_METODO) {
                        throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_TABELLA_DEL_METODO], limite: 'righe_per_tabella_del_metodo');
                    }

                    $this->righeDelMetodo[$riga['id']]['archiviata'] = false;

                    $prodotti = $prodotti || $riga['tabella'] === 'prodotti';

                    continue;
                }

                $adesso = self::fotoDelMetodo($riga);
                $attesi = $cambio['azione'] === 'nata' ? $cambio['valori'] : array_map(fn (array $c) => $c[1], $cambio['campi']);

                foreach ($attesi as $campo => $valore) {
                    self::ugualiInProject($adesso[$campo] ?? null, $valore) || throw $cambiato();
                }

                $prodotti = $prodotti || $riga['tabella'] === 'prodotti';

                if ($cambio['azione'] === 'nata') {
                    if ($riga['tabella'] === 'prodotti') {
                        $nati[] = $riga['id'];
                    }

                    $this->righeDelMetodo[$riga['id']]['archiviata'] = true;

                    continue;
                }

                foreach ($cambio['campi'] as $campo => [$prima]) {
                    if (str_starts_with($campo, 'dati.')) {
                        $riga['dati'][substr($campo, 5)] = $prima;
                    } else {
                        $riga[$campo] = $prima;
                    }
                }

                // Un importo torna solo nella valuta di oggi del progetto.
                if (isset($cambio['campi']['dati.valore'], $riga['dati']['valore']) && $riga['dati']['valore']['valuta'] !== $progetto['valuta']) {
                    throw $cambiato();
                }

                if (isset($cambio['campi']['responsabile_id'])) {
                    $this->riferimentiAncoraAmmessi($progetto, ['registro' => 'metodo', 'responsabile_id' => $riga['responsabile_id']], ['responsabile_id']) || throw $cambiato();
                }

                $riga['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
                $this->righeDelMetodo[$riga['id']] = $riga;
            }

            if ($prodotti) {
                $this->prodottiInRegola($progetto['id'], $nati);
            }
        } catch (Problema $problema) {
            $this->righeDelMetodo = $comera;

            throw $problema;
        }
    }

    /** @return array<string, mixed> un progetto del workspace col metodo: piano e scrum sono 404 */
    private function progettoColMetodo(string $workspace, string $id): array
    {
        $progetto = $this->progettoDelWorkspace($workspace, $id);

        return in_array($progetto['tipo'], self::TIPI_COL_METODO, true) ? $progetto : throw new Problema('non_trovato');
    }

    /** @return array<string, mixed> un progetto del workspace il cui tipo ha quella tabella */
    private function progettoConLaTabella(string $workspace, string $id, string $tabella): array
    {
        $progetto = $this->progettoDelWorkspace($workspace, $id);

        return in_array($progetto['tipo'], self::TABELLE_DEL_METODO[$tabella], true) ? $progetto : throw new Problema('non_trovato');
    }

    /** @return array<string, array<string, mixed>> le righe vive di una tabella, per id */
    private function righeDellaTabella(string $progetto, string $tabella): array
    {
        $righe = array_filter($this->righeDelMetodo, fn (array $riga) => $riga['progetto'] === $progetto && $riga['tabella'] === $tabella && ! $riga['archiviata']);
        ksort($righe);

        return $righe;
    }

    /** @return array<string, mixed>|null */
    private function campiDelMetodoScritti(string $progetto): ?array
    {
        $righe = $this->righeDellaTabella($progetto, 'campi');

        return $righe === [] ? null : reset($righe);
    }

    /** @return array<string, mixed> */
    private static function rigaVuotaDelMetodo(string $progetto, string $tabella, string $id): array
    {
        return [
            'id' => $id, 'progetto' => $progetto, 'tabella' => $tabella, 'responsabile_id' => null, 'dati' => [], 'archiviata' => false,
            'creata_il' => null, 'aggiornata_il' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $riga
     * @return array<string, mixed>
     */
    private static function fotoDelMetodo(array $riga): array
    {
        $foto = ['responsabile_id' => $riga['responsabile_id']];

        foreach ($riga['dati'] as $campo => $valore) {
            $foto["dati.{$campo}"] = $valore;
        }

        return $foto;
    }

    /**
     * Salva solo ciò che è cambiato, e allora dà il riferimento per annullarlo.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, mixed>  $riga
     * @param  array<string, mixed>  $prima
     * @return array<string, string>
     */
    private function salvaLaRigaCambiata(array $progetto, array $chi, array $riga, array $prima): array
    {
        $cambio = $this->cambiDellaRiga($riga, $prima);

        return $cambio === [] ? [] : $this->ricordaScritturaDiRegistro($progetto, $chi, [$cambio]);
    }

    /**
     * Salva la riga se è cambiata.
     *
     * @param  array<string, mixed>  $riga
     * @param  array<string, mixed>  $prima
     * @return array<string, mixed> il cambio per l'Annulla, `[]` se non è cambiato niente
     */
    private function cambiDellaRiga(array $riga, array $prima): array
    {
        $adesso = self::fotoDelMetodo($riga);
        $campi = [];

        foreach (array_keys($prima + $adesso) as $campo) {
            if (! self::ugualiInProject($prima[$campo] ?? null, $adesso[$campo] ?? null)) {
                $campi[$campo] = [$prima[$campo] ?? null, $adesso[$campo] ?? null];
            }
        }

        if ($campi === []) {
            return [];
        }

        $ora = now()->toImmutable()->startOfMillisecond();
        $riga['creata_il'] ??= $ora;
        $riga['aggiornata_il'] = $ora;
        $this->righeDelMetodo[$riga['id']] = $riga;

        return ['cosa' => 'metodo', 'riga_id' => $riga['id'], 'azione' => 'cambiata', 'campi' => $campi];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $riga
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function conLaPersonaDelMetodo(array $progetto, array $riga, array $campi): array
    {
        $persona = self::PERSONA_DEL_METODO[$riga['tabella']] ?? null;

        if ($persona !== null && array_key_exists($persona, $campi)) {
            $riga['responsabile_id'] = $campi[$persona] === null ? null : $this->personaDelRegistro($progetto, $riga, $persona, $campi[$persona]);
        }

        return $riga;
    }

    /** @return list<string> */
    private static function campiDelMetodoLetti(string $accesso, string $tipo): array
    {
        if ($accesso === 'gestisce') {
            return array_keys(self::campiDelMetodo($tipo));
        }

        $progetto = in_array($accesso, ['membro', 'sponsor'], true) ? self::METODO_DI_PROGETTO[$tipo] ?? [] : [];
        $pratiche = in_array($accesso, ['lettura', 'sponsor'], true) ? self::METODO_DELLE_PRATICHE[$tipo] ?? [] : [];

        return [...$progetto, ...$pratiche, ...($accesso === 'sponsor' && $tipo === 'uni11648' ? ['bc_costo'] : [])];
    }

    /** @return array<string, int|string|list<string>> i campi singoli di un tipo, nell'ordine in cui escono */
    private static function campiDelMetodo(string $tipo): array
    {
        $approcci = [];

        foreach (['cambiamenti', 'benefici', 'commerciale', 'comunicazione', 'digitale', 'questioni', 'qualita', 'rischio', 'sostenibilita'] as $nome) {
            $approcci["approccio_{$nome}"] = 2000;
        }

        return match ($tipo) {
            'uni11648' => [
                'bc_problema' => 10000, 'bc_benefici' => 10000, 'bc_costo' => 'denaro', 'governo_approccio' => 10000,
                'sostenibilita_obiettivi' => 10000, 'sostenibilita_misura' => 10000, 'sostenibilita_chi' => 2000, 'sostenibilita_ultimo_controllo' => 'data',
            ],
            'pmp' => [
                'approccio' => ['predittivo', 'adattivo', 'ibrido'], 'approccio_motivo' => 10000, 'complessita' => ['bassa', 'media', 'alta'],
                'dimensione' => ['piccolo', 'medio', 'grande'], 'ambito_accordo_il' => 'data', 'ambito_accordo_chi' => 2000,
                'gruppo_regole' => 10000, 'gruppo_stile' => 2000, 'governo_regole' => 10000, 'metriche_successo' => 10000,
                'chiusura_approvazione' => 2000, 'chiusura_criteri' => 10000, 'chiusura_passaggio' => 10000,
            ],
            'prince2' => ['mandato' => 10000, 'brief' => 10000, 'business_case' => 10000] + $approcci + ['tolleranze' => 'tolleranze'],
            default => throw new LogicException("Un progetto «{$tipo}» non ha un metodo."),
        };
    }

    /** @return array<string, array{mixed, string|list<string>|int}> i campi scritti di una riga: [partenza, regola]; il primo è obbligatorio */
    private static function colonneDelMetodo(string $tabella, string $tipo): array
    {
        $testo = [null, 2000];
        $segno = [false, 'segno'];
        $scelta = fn (string $partenza, array $ammessi) => [$partenza, $ammessi];

        return match ($tabella) {
            'benefici' => ['testo' => $testo, 'quando' => $testo, 'monitoraggio' => $testo, 'verificato' => $segno],
            'comunicazioni' => ['piano' => $testo, 'distribuzione' => $testo, 'impatto' => $testo],
            'approvvigionamenti' => ['testo' => $testo] + ($tipo === 'pmp' ? ['tipo_contratto' => $testo, 'valore' => [null, 'denaro'], 'valutazione' => $testo] : []),
            'conformita' => ['minaccia' => $testo, 'categoria' => $scelta('normativa', ['sicurezza', 'salute_sicurezza', 'sostenibilita', 'normativa']), 'misura' => $testo],
            'escalation' => ['soglia' => $testo, 'a_chi' => $testo],
            'ambiente' => ['testo' => $testo, 'tipo' => $scelta('norme', ['norme', 'tecnologia', 'mercato']), 'effetto' => $testo],
            'impedimenti' => ['testo' => $testo, 'stato' => $scelta('aperto', ['aperto', 'rimosso'])],
            'artefatti' => ['testo' => $testo, 'creato' => $segno, 'rivisto' => $segno, 'aggiornato' => $segno, 'accessibile' => $segno],
            'piani' => ['testo' => $testo, 'livello' => $scelta('fase', ['progetto', 'fase', 'team', 'eccezione']), 'tolleranze' => $testo],
            default => ['testo' => $testo],
        };
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function formaDeiCampi(array $progetto, string $accesso): array
    {
        $riga = $this->campiDelMetodoScritti($progetto['id']);
        $letti = array_flip(self::campiDelMetodoLetti($accesso, $progetto['tipo']));
        $dati = [];

        foreach (self::campiDelMetodo($progetto['tipo']) as $campo => $regola) {
            $dati[$campo] = ! isset($letti[$campo]) ? null : match ($regola) {
                'denaro' => self::denaroDiProject($progetto, self::bacDiProject($progetto)),
                'tolleranze' => array_map(fn (string $area) => ['area' => $area] + array_replace(
                    array_fill_keys(self::DI_UNA_TOLLERANZA, null),
                    array_intersect_key((array) ($riga['dati']["tolleranza_{$area}"] ?? []), array_flip(self::DI_UNA_TOLLERANZA)),
                ), self::AREE_DELLE_TOLLERANZE),
                default => $riga['dati'][$campo] ?? null,
            };
        }

        return $dati;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $riga
     * @return array<string, mixed>
     */
    private function formaDellaRigaDelMetodo(array $progetto, array $riga, string $accesso): array
    {
        $tabella = $riga['tabella'];
        $persona = self::PERSONA_DEL_METODO[$tabella] ?? null;
        $dati = ['id' => $riga['id']];

        foreach (array_keys(self::colonneDelMetodo($tabella, $progetto['tipo'])) as $indice => $campo) {
            $valore = $riga['dati'][$campo] ?? null;
            $dati[$campo] = $campo !== 'valore' ? $valore
                : ($valore !== null && in_array($accesso, ['gestisce', 'sponsor'], true) ? ['importo' => $valore['importo'], 'valuta' => $valore['valuta']] : null);

            // La persona sta dopo il primo campo (o dopo «quando» di un beneficio), come nella spec.
            if ($persona !== null && $indice === ($tabella === 'benefici' ? 1 : 0)) {
                $dati[$persona] = $this->nomeDelNominativo($riga['responsabile_id'], $progetto['workspace']);
            }
        }

        if ($tabella === 'benefici') {
            $dati['verificato_da'] = $this->nomeDelNominativo($riga['dati']['verificato_da'] ?? null, $progetto['workspace']);
            $dati['verificato_il'] = $riga['dati']['verificato_il'] ?? null;
        }

        return $dati + ['creato_il' => self::iso($riga['creata_il']), 'aggiornato_il' => self::iso($riga['aggiornata_il'])];
    }

    /** @return array<string, list<mixed>> */
    private static function regoleDeiCampiDelMetodo(string $tipo): array
    {
        $testo = fn (int $massimo) => ['bail', 'sometimes', 'nullable', 'string', 'max:'.$massimo];
        $regole = [];

        foreach (self::campiDelMetodo($tipo) as $campo => $regola) {
            if ($regola === 'denaro') {
                continue;
            }

            if ($regola === 'tolleranze') {
                $regole[$campo] = ['bail', 'sometimes', 'required', 'array', 'list', 'max:'.count(self::AREE_DELLE_TOLLERANZE)];
                $regole["{$campo}.*"] = ['bail', 'array'];
                $regole["{$campo}.*.area"] = ['bail', 'required', 'string', Rule::in(self::AREE_DELLE_TOLLERANZE)];

                foreach (self::DI_UNA_TOLLERANZA as $di) {
                    $regole["{$campo}.*.{$di}"] = $testo(2000);
                }

                continue;
            }

            $regole[$campo] = match (true) {
                is_int($regola) => $testo($regola),
                $regola === 'data' => ['bail', 'sometimes', 'nullable', 'date_format:Y-m-d'],
                default => ['bail', 'sometimes', 'nullable', 'string', Rule::in((array) $regola)],
            };
        }

        return $regole;
    }

    /** @param list<array<string, mixed>> $voci */
    private function tolleranzeAmmesse(array $voci): void
    {
        $viste = [];

        foreach ($voci as $indice => $voce) {
            if (in_array($voce['area'], $viste, true)) {
                $dove = "tolleranze.{$indice}.area";

                throw $this->erroreCrm($dove, 'regole.area_una_volta', 'valore_non_ammesso', ['attribute' => $dove]);
            }

            $viste[] = $voce['area'];

            foreach (['valore_pianificato', 'tolleranza'] as $campo) {
                if (in_array($voce['area'], self::AREE_DELLA_DELEGA, true) && array_key_exists($campo, $voce)) {
                    $dove = "tolleranze.{$indice}.{$campo}";

                    throw $this->erroreCrm($dove, 'regole.tolleranza_della_delega', 'campo_vietato', ['attribute' => $dove]);
                }
            }
        }
    }

    /**
     * Alla creazione il primo campo è obbligatorio e «verificato» non c'è.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array<string, list<mixed>>
     */
    private static function regoleDellaRigaDelMetodo(array $corpo, string $tabella, string $tipo, bool $nuova): array
    {
        $colonne = self::colonneDelMetodo($tabella, $tipo);
        $primo = array_key_first($colonne);
        $regole = [];

        foreach ($colonne as $campo => [$partenza, $regola]) {
            if ($campo === 'verificato' && $nuova) {
                continue;
            }

            if ($regola === 'denaro') {
                $regole += self::regoleDegliImporti($corpo, [$campo]);

                continue;
            }

            $presente = $campo === $primo && $nuova ? [] : ['sometimes'];
            $vuoto = $campo === $primo || $partenza !== null ? 'required' : 'nullable';
            $regole[$campo] = ['bail', ...$presente, $vuoto, ...match (true) {
                is_int($regola) => ['string', 'max:'.$regola],
                $regola === 'segno' => ['boolean:strict'],
                default => ['string', Rule::in((array) $regola)],
            }];
        }

        $persona = self::PERSONA_DEL_METODO[$tabella] ?? null;

        if ($persona !== null) {
            $regole[$persona] = ['bail', 'sometimes', 'nullable', 'array'];
            $regole["{$persona}.utente_id"] = ['bail', 'nullable', 'string', 'max:64'];
            $regole["{$persona}.risorsa_id"] = ['bail', 'nullable', 'string', 'max:64'];
        }

        return $regole;
    }
}
