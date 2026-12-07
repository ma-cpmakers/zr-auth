<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * Le scritture del piano di Project che si possono annullare (#4571, zr-project R-08): ciò che App\Project\Scritture ricorda di una
 * scrittura delle righe, riga per riga, e project.progetti.scritture.annullamento.crea con le regole di AnnullamentoDelPiano.
 */
trait ProjectScritture
{
    private const MINUTI_PER_ANNULLARE_DI_PROJECT = 15;

    /** Le scritture che non cambiano il piano: la versione resta, la risposta non ha l'ETag. */
    private const SCRITTURE_FUORI_DAL_PIANO = ['registro', 'gate', 'rapporto', 'metodo', 'documento', 'link'];

    /** I dati di una riga che un annullamento rimette (Scritture::CAMPI). */
    private const CAMPI_ANNULLABILI_DI_PROJECT = [
        'tipo', 'nome', 'deliverable', 'dizionario', 'requisiti_qualita', 'durata', 'inizio_fissato', 'predecessori',
        'responsabile_risorsa_id', 'avanzamento', 'raggiunta_il', 'stato_pacchetto', 'completata_il', 'impegno', 'altri_costi', 'budget_manuale', 'riserva',
        'costo_effettivo_manuale',
    ];

    /** @var array<string, array<string, mixed>> le scritture del piano per id, in ordine di nascita */
    private array $scrittureDiProject = [];

    /**
     * Ricorda la scrittura appena fatta e dà l'header che la riferisce; niente se le righe non sono cambiate.
     *
     * @param  array<string, mixed>  $prima  il progetto com'era
     * @param  array<string, mixed>  $dopo  il progetto salvato
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  string|null  $spostata  la riga che la scrittura ha mosso
     * @return array<string, string>
     */
    private function annullabileDiProject(array $prima, array $dopo, array $chi, ?string $spostata = null): array
    {
        $albero = new AlberoDiProject($prima['righe']);
        $cambi = [];

        foreach (array_diff_key($prima['righe'], $dopo['righe']) as $id => $tolta) {
            $cambi[] = ['riga_id' => (string) $id, 'cosa' => 'tolta', 'riga' => $tolta, 'posto' => self::postoDiPrima($albero, $tolta)];
        }

        foreach ($dopo['righe'] as $id => $riga) {
            $era = $prima['righe'][$id] ?? null;

            if ($era === null) {
                $cambi[] = ['riga_id' => (string) $id, 'cosa' => 'nata', 'padre_id' => $riga['padre_id'], 'valori' => array_intersect_key($riga, array_flip(self::CAMPI_ANNULLABILI_DI_PROJECT))];

                continue;
            }

            $campi = [];

            foreach (self::CAMPI_ANNULLABILI_DI_PROJECT as $campo) {
                if (! self::ugualiInProject($era[$campo], $riga[$campo])) {
                    $campi[$campo] = [$era[$campo], $riga[$campo]];
                }
            }

            if ($campi !== []) {
                $cambi[] = ['riga_id' => (string) $id, 'cosa' => 'cambiata', 'campi' => $campi, 'valuta' => $dopo['valuta']];
            }

            if ((string) $id === $spostata) {
                $cambi[] = ['riga_id' => (string) $id, 'cosa' => 'spostata', 'da' => self::postoDiPrima($albero, $era), 'a' => $riga['padre_id']];
            }
        }

        if ($cambi === []) {
            return [];
        }

        $id = self::id();
        $this->scrittureDiProject[$id] = [
            'id' => $id, 'progetto' => $dopo['id'], 'autore' => $chi['persona'], 'versione' => $dopo['versione_piano'],
            'creata_il' => now()->toImmutable()->startOfMillisecond(), 'cambi' => $cambi, 'annullata_il' => null,
        ];

        return ['Annullamento' => $id];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function annullaScritturaDiProject(Request $richiesta, array $corpo, string $progetto, string $scrittura): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'scrittura' => $scrittura]];

        return $this->conIdempotenza($richiesta, 'project.progetti.scritture.annullamento.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $scrittura) {
            $this->testi->validaCorpo($corpo, []);
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $sua = $this->scrittureDiProject[strtolower($scrittura)] ?? null;

            // Di un altro progetto, di un'altra persona o che non c'è è 404.
            if ($sua === null || $sua['progetto'] !== $suo['id'] || $sua['autore'] !== $chi['persona']) {
                throw new Problema('non_trovato');
            }

            // A progetto chiuso si annulla solo la verifica di un beneficio (#4863), anche ripetendo un annullamento.
            if (($suo['chiuso_il'] ?? null) !== null && ! self::diSoleVerificheDiProject($sua)) {
                throw new Problema('progetto_chiuso');
            }

            if ($sua['annullata_il'] === null) {
                // Un registro non è il piano: li scrive chi gestisce, e la versione del piano resta.
                $cosa = $sua['cambi'][0]['cosa'];
                // Nemmeno la richiesta di un gate è il piano, e la annulla chi gestisce.
                // Il permesso di un link lo guarda la sua annullazione: chi gestisce, o il membro per un link suo.
                if ($cosa !== 'link') {
                    in_array($cosa, self::SCRITTURE_FUORI_DAL_PIANO, true) ? $this->soloChiGestisceIlProgetto($suo, $chi) : $this->puoAncoraScrivereInProject($suo, $chi, $sua);
                }

                if ($sua['creata_il']->addMinutes(self::MINUTI_PER_ANNULLARE_DI_PROJECT)->lt(now())) {
                    throw new Problema('annullamento_scaduto');
                }

                if ($cosa === 'registro') {
                    $this->annullaScritturaDiRegistro($suo, $sua);
                } elseif ($cosa === 'link') {
                    $this->annullaScritturaDiLinkDiProject($suo, $sua, $chi);
                } elseif ($cosa === 'documento') {
                    $this->annullaScritturaDiDocumento($suo, $sua, $chi);
                } elseif ($cosa === 'rapporto') {
                    $this->annullaScritturaDiRapporto($suo, $sua);
                } elseif ($cosa === 'metodo') {
                    $this->annullaScritturaDelMetodo($suo, $sua);
                } elseif ($cosa === 'gate') {
                    $suo = $this->annullaScritturaDiGate($suo, $sua, $chi);
                } else {
                    $suo = $this->applicaLAnnullamento($suo, $sua, $chi);
                }

                $sua['annullata_il'] = $this->scrittureDiProject[$sua['id']]['annullata_il'] = now()->toImmutable()->startOfMillisecond();
            }

            return [200, ['data' => ['scrittura_id' => $sua['id'], 'annullata_il' => self::iso($sua['annullata_il'])], 'versione_piano' => $suo['versione_piano']],
                in_array($sua['cambi'][0]['cosa'], self::SCRITTURE_FUORI_DAL_PIANO, true) ? [] : ['ETag' => self::etagDelPiano($suo)]];
        });
    }

    /** @param array<string, mixed> $scrittura */
    private static function diSoleVerificheDiProject(array $scrittura): bool
    {
        foreach ($scrittura['cambi'] as $cambio) {
            if ($cambio['cosa'] !== 'metodo' || $cambio['azione'] !== 'cambiata'
                || array_diff(array_keys($cambio['campi']), ['dati.verificato', 'dati.verificato_da', 'dati.verificato_il']) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Chi gestisce annulla; il responsabile di una voce, il solo avanzamento che può ancora scrivere.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, mixed>  $scrittura
     */
    private function puoAncoraScrivereInProject(array $progetto, array $chi, array $scrittura): void
    {
        if ($this->accessoAlProgetto($progetto, $chi) === 'gestisce') {
            return;
        }

        $cambi = $scrittura['cambi'];
        $solo = count($cambi) === 1 && $cambi[0]['cosa'] === 'cambiata' && array_diff(array_keys($cambi[0]['campi']), ['avanzamento', 'completata_il']) === [];
        $riga = $solo ? $progetto['righe'][$cambi[0]['riga_id']] ?? null : null;

        if (($progetto['risorse'][$riga['responsabile_risorsa_id'] ?? '']['nominato']['utente_id'] ?? null) !== $chi['persona']) {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * Tutto o niente: si guarda che ciò che tornerebbe non sia cambiato dopo, si prepara il piano, se ne controlla la forma e solo
     * allora si salva.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $scrittura
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed> il progetto salvato
     */
    private function applicaLAnnullamento(array $progetto, array $scrittura, array $chi): array
    {
        $righe = $progetto['righe'];
        $albero = new AlberoDiProject($righe);
        $cambiato = fn () => new Problema('modificato_dopo');
        $per = fn (string $cosa) => array_filter($scrittura['cambi'], fn (array $cambio) => $cambio['cosa'] === $cosa);
        $tolte = $nate = $valori = $posti = [];

        foreach ($per('tolta') as $cambio) {
            if (isset($righe[$cambio['riga_id']])) {
                throw $cambiato();
            }

            $tolte[$cambio['riga_id']] = $cambio;
        }

        foreach ($per('nata') as $cambio) {
            $riga = $righe[$cambio['riga_id']] ?? throw $cambiato();
            $intatta = $riga['padre_id'] === $cambio['padre_id'] && ! $albero->haFiglie($riga['id'])
                && ! $this->spostataDopoInProject($scrittura, $riga['id'])
                && array_filter($progetto['assegnazioni'] ?? [], fn (array $a) => $a['riga_id'] === $riga['id']) === []
                && self::collegamentiDellaRiga($progetto, $riga['id']) === []
                && self::consuntiviDellaRigaDelPiano($progetto, $riga['id']) === []
                && array_filter($progetto['registrazioni'] ?? [], fn (array $r) => $r['riga_id'] === $riga['id']) === []
                && self::commentiDellaRigaDelPiano($progetto, $riga['id']) === []
                && self::allegatiDellaRigaDelPiano($progetto, $riga['id']) === [];

            foreach ($cambio['valori'] as $campo => $valore) {
                $intatta = $intatta && self::ugualiInProject($riga[$campo], $valore);
            }

            foreach ($righe as $altra) {
                $intatta = $intatta && ! in_array($riga['id'], array_column($altra['predecessori'], 'riga_id'), true);
            }

            if (! $intatta) {
                throw $cambiato();
            }

            $nate[$riga['id']] = true;
        }

        foreach ($per('cambiata') as $cambio) {
            $riga = $righe[$cambio['riga_id']] ?? throw $cambiato();

            foreach ($cambio['campi'] as $campo => [$prima, $dopo]) {
                if (! self::ugualiInProject($riga[$campo], $dopo)) {
                    throw $cambiato();
                }

                // Un importo scritto in un'altra valuta non torna: cambierebbe valore.
                if ($prima !== null && in_array($campo, self::IMPORTI_DELLA_RIGA, true) && $cambio['valuta'] !== $progetto['valuta']) {
                    throw $cambiato();
                }

                $valori[$cambio['riga_id']][$campo] = $prima;
            }

            if (array_key_exists('tipo', $valori[$cambio['riga_id']] ?? []) && self::eUnGateApprovato($riga)) {
                throw $cambiato();
            }

            // Una riga che torna gate non dev'essere stata mossa dopo: il suo posto non è più quello che aveva da gate.
            if (($valori[$cambio['riga_id']]['tipo'] ?? null) === 'gate' && $this->spostataDopoInProject($scrittura, $cambio['riga_id'])) {
                throw $cambiato();
            }
        }

        foreach ($per('spostata') as $cambio) {
            $riga = $righe[$cambio['riga_id']] ?? throw $cambiato();

            if ($riga['padre_id'] !== $cambio['a'] || $this->spostataDopoInProject($scrittura, $riga['id'])
                || (self::eUnGateApprovato($riga) && $cambio['da']['padre_id'] !== $riga['padre_id'])) {
                throw $cambiato();
            }

            $posti[$riga['id']] = $cambio['da'];
        }

        if ($tolte !== [] && count($righe) + count($tolte) > self::RIGHE_PER_PROGETTO) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_PROGETTO], limite: 'righe_per_progetto');
        }

        // Il piano come sarà. Le righe che tornano stanno davanti: la cronologia le annota per prime, come il backoffice.
        $ora = now()->toImmutable()->startOfMillisecond();
        $nuove = array_map(fn (array $cambio) => [...$cambio['riga'], 'aggiornata_il' => $ora], $tolte) + array_diff_key($righe, $nate);

        foreach ($valori as $id => $campi) {
            $nuove[$id] = [...$nuove[$id], ...$campi, 'aggiornata_il' => $ora];
        }

        foreach ($posti as $id => $posto) {
            $nuove[$id] = [...$nuove[$id], 'padre_id' => $posto['padre_id'], 'aggiornata_il' => $ora];
        }

        $this->formaDelPianoAnnullato($progetto, $nuove, [...array_keys($tolte), ...array_keys($posti), ...array_keys($valori)], $tolte, $valori);

        // Il posto si ridà alle righe spostate e alle radici di ciò che torna: le figlie tornate tengono il loro.
        $daMettere = $posti;

        foreach ($tolte as $id => $cambio) {
            if (! isset($tolte[$cambio['riga']['padre_id'] ?? ''])) {
                $daMettere[$id] = $cambio['posto'];
            }
        }

        foreach ($daMettere as $id => $posto) {
            $albero = new AlberoDiProject($nuove);
            $nuove = self::righeColPosto($nuove, $albero, $nuove[$id], $posto['padre_id'], self::primaDiNellAnnullamento($albero, (string) $id, $posto));
        }

        // Il gate è l'ultima figlia della sua fase: chi torna gate rimettendo il tipo resta dov'è.
        $albero = new AlberoDiProject($nuove);

        foreach ($valori as $id => $campi) {
            if (($campi['tipo'] ?? null) === 'gate') {
                $sorelle = array_column($albero->figlie($nuove[$id]['padre_id']), 'id');

                if ((string) end($sorelle) !== (string) $id) {
                    throw $cambiato();
                }
            }
        }

        $dopo = [...$progetto, 'righe' => $nuove];
        $this->senzaGiri($dopo);

        return $this->pianoScritto($dopo, $chi, $posti === [] ? null : (string) array_key_first($posti));
    }

    /**
     * La forma del piano come sarà (AnnullamentoDelPiano::formaAmmessa): ciò che non torna così è cambiato dopo.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, array<string, mixed>>  $righe
     * @param  list<int|string>  $toccate
     * @param  array<string, mixed>  $tolte
     * @param  array<string, array<string, mixed>>  $cambiate
     */
    private function formaDelPianoAnnullato(array $progetto, array $righe, array $toccate, array $tolte, array $cambiate): void
    {
        $cambiato = fn () => new Problema('modificato_dopo');

        // Prima i padri, risalendo: su un anello l'albero non si può nemmeno costruire.
        foreach ($toccate as $id) {
            $visti = [];

            for ($riga = $righe[$id]; $riga['padre_id'] !== null; $riga = $righe[$riga['padre_id']] ?? throw $cambiato()) {
                if (isset($visti[$riga['id']])) {
                    throw $cambiato();
                }

                $visti[$riga['id']] = true;
            }
        }

        $albero = new AlberoDiProject($righe);

        // Le assegnazioni di ciò che torna hanno ancora la forma della loro risorsa: di una costo l'importo, delle altre la quantità.
        foreach ($progetto['assegnazioni'] ?? [] as $assegnazione) {
            if (isset($tolte[$assegnazione['riga_id']])
                && (($progetto['risorse'][$assegnazione['risorsa_id']]['tipo'] ?? null) === 'costo') !== ($assegnazione['quantita'] === null)) {
                throw $cambiato();
            }
        }

        foreach (array_unique($toccate) as $id) {
            $riga = $righe[$id];
            $padre = $albero->riga($riga['padre_id']);

            if (($padre['genere'] ?? null) === 'milestone' || $albero->livello($riga['id']) + $albero->altezza($riga['id']) - 1 > 11) {
                throw $cambiato();
            }

            if ($riga['tipo'] === 'gate' && ($padre === null || $padre['genere'] !== 'fase' || $albero->haUnGate($padre['id'], $riga['id']))) {
                throw $cambiato();
            }

            if ((isset($tolte[$id]) || isset($cambiate[$id]['predecessori'])) && array_diff(array_column($riga['predecessori'], 'riga_id'), array_keys($righe)) !== []) {
                throw $cambiato();
            }

            // Un predecessore rimesso segue le regole di uno nuovo, salvo che torni insieme alla riga che aspetta.
            foreach (array_key_exists('predecessori', $cambiate[$id] ?? []) ? $riga['predecessori'] : [] as $legame) {
                $altra = $righe[$legame['riga_id']];

                if (! isset($tolte[$altra['id']]) && ! in_array($legame, $progetto['righe'][$id]['predecessori'])
                    && ($albero->haFiglie($riga['id']) || $altra['genere'] === 'fase' || $albero->haFiglie($altra['id']))) {
                    throw $cambiato();
                }
            }

            // Il responsabile di una riga che torna è ancora una persona; quello rimesso su una riga viva è anche attivo.
            $rimesso = isset($cambiate[$id]['responsabile_risorsa_id']);

            if (($rimesso || isset($tolte[$id])) && $riga['responsabile_risorsa_id'] !== null) {
                $risorsa = $progetto['risorse'][$riga['responsabile_risorsa_id']] ?? null;

                if (! in_array($risorsa['tipo'] ?? null, self::RISORSE_PERSONE, true) || ($rimesso && ! $this->risorsaAttiva($risorsa, $progetto))) {
                    throw $cambiato();
                }
            }
        }
    }

    /**
     * La sorella davanti a cui la riga torna: quella che segue la sua vicina di prima, o la vicina che seguiva; `null` in fondo.
     *
     * @param  array{padre_id: string|null, dopo_di: string|null, prima_di: string|null}  $posto
     */
    private static function primaDiNellAnnullamento(AlberoDiProject $albero, string $riga, array $posto): ?string
    {
        $sorelle = array_values(array_diff(array_column($albero->figlie($posto['padre_id']), 'id'), [$riga]));

        if ($posto['dopo_di'] === null) {
            return $sorelle[0] ?? null;
        }

        $vicina = array_search($posto['dopo_di'], $sorelle, true);

        if ($vicina !== false) {
            return $sorelle[$vicina + 1] ?? null;
        }

        return in_array($posto['prima_di'], $sorelle, true) ? $posto['prima_di'] : null;
    }

    /**
     * Di una riga restano il padre e le due vicine: la posizione grezza si rinumera senza che nessuno la muova.
     *
     * @param  array<string, mixed>  $riga
     * @return array{padre_id: string|null, dopo_di: string|null, prima_di: string|null}
     */
    private static function postoDiPrima(AlberoDiProject $albero, array $riga): array
    {
        $sorelle = array_column($albero->figlie($riga['padre_id']), 'id');
        $qui = (int) array_search($riga['id'], $sorelle, true);

        return ['padre_id' => $riga['padre_id'], 'dopo_di' => $sorelle[$qui - 1] ?? null, 'prima_di' => $sorelle[$qui + 1] ?? null];
    }

    /** @param array<string, mixed> $scrittura se una scrittura più recente, non annullata, ha mosso la riga */
    private function spostataDopoInProject(array $scrittura, string $riga): bool
    {
        foreach ($this->scrittureDiProject as $dopo) {
            if ($dopo['progetto'] === $scrittura['progetto'] && $dopo['versione'] > $scrittura['versione'] && $dopo['annullata_il'] === null) {
                foreach ($dopo['cambi'] as $cambio) {
                    if ($cambio['cosa'] === 'spostata' && $cambio['riga_id'] === $riga) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** Istanti per valore; il resto stretto, anche in una lista ("1.5" non è "1.50"), senza contare l'ordine delle chiavi. */
    private static function ugualiInProject(mixed $uno, mixed $altro): bool
    {
        if (! is_array($uno) || ! is_array($altro)) {
            return is_object($uno) && is_object($altro) ? $uno == $altro : $uno === $altro;
        }

        if (count($uno) !== count($altro)) {
            return false;
        }

        foreach ($uno as $chiave => $valore) {
            if (! array_key_exists($chiave, $altro) || ! self::ugualiInProject($valore, $altro[$chiave])) {
                return false;
            }
        }

        return true;
    }
}
