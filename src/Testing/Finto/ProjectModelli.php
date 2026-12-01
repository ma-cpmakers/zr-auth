<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * I modelli di documento di Project (#4587): `project.modelli-documento.elenca`, `.mostra`, `.parti.crea`, `.parti.modifica`, `.parti.elimina` e
 * `.ripristino.crea`, come ModelliDiDocumentoController e App\Project\ModelliDiDocumento del backoffice. I modelli di base sono la copia di
 * `resources/project/modelli-documento.json` del backoffice; di un workspace si tiene ciò che ha cambiato.
 */
trait ProjectModelli
{
    private const PARTI_PER_MODELLO = 100;

    private const LINGUE_DEI_MODELLI = ['it', 'en', 'es'];

    /** Il campo di testo di una parte => dove stanno i testi cambiati. */
    private const TESTI_DEL_MODELLO = ['titolo' => 'titoli', 'testo' => 'testi', 'indicazione' => 'indicazioni'];

    /** @var array<string, array<string, array<string, array<string, mixed>>>> le righe cambiate: per workspace, modello e codice di parte, in ordine di nascita */
    private array $modelliDiProject = [];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $modelliDiBase = null;

    /** @return array<string, array<string, mixed>> i modelli di base per codice, nell'ordine del file */
    private static function modelliDiBase(): array
    {
        return self::$modelliDiBase ??= array_column(json_decode((string) file_get_contents(__DIR__.'/../../../resources/project/modelli-documento.json'), true, flags: JSON_THROW_ON_ERROR)['modelli'], null, 'codice');
    }

    /** La lingua della risposta quando nessuno ne chiede una (quella della persona o dell'Accept-Language), o l'italiano. */
    private function linguaDeiModelli(): string
    {
        return in_array($this->testi->lingua(), self::LINGUE_DEI_MODELLI, true) ? $this->testi->lingua() : 'it';
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaModelli(Request $richiesta): array
    {
        $workspace = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT)['workspace'];
        $codici = array_keys(self::modelliDiBase());
        $posti = array_flip($codici);
        $voci = function () use ($richiesta, $workspace, $codici) {
            $lingua = self::query($richiesta)['lingua'] ?? $this->linguaDeiModelli();

            return array_map(function (string $codice) use ($workspace, $lingua) {
                $righe = $this->modelliDiProject[$workspace][$codice] ?? [];

                return [
                    ...self::testataDelModello($codice, $lingua),
                    'livello' => self::livelloDelModello($codice, $righe),
                    'parti' => count(array_filter(self::partiDelModello($codice, $lingua, $righe), fn (array $parte) => ! $parte['tolta'])),
                ];
            }, $codici);
        };

        return $this->pagina($richiesta, 'project.modelli-documento.elenca', 'codice', $voci,
            fn (array $voce) => [sprintf('%03d', $posti[$voce['codice']])],
            fn (string $codice) => isset($posti[$codice]) ? [sprintf('%03d', $posti[$codice])] : null,
            regole: ['lingua' => ['sometimes', 'bail', 'string', Rule::in(self::LINGUE_DEI_MODELLI)]]);
    }

    /** @return array{int, array<string, mixed>} */
    /** Il modello coi dati di un progetto: il finto non ne ha, quindi i blocchi e i testi non portano né dati né valori. */
    private function anteprimaDelModello(Request $richiesta, string $modello): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'progetto_id' => ['bail', 'required', 'string', 'max:26'],
            'lingua' => ['sometimes', 'bail', 'string', Rule::in(self::LINGUE_DEI_MODELLI)],
        ]);
        self::modelloCheCe($modello);
        $suo = $this->progettoColPiano($chi['workspace'], $query['progetto_id']);
        $intero = $this->modelloIntero($chi['workspace'], $modello, $query['lingua'] ?? $this->linguaDeiModelli());

        return [200, ['data' => [
            ...array_diff_key($intero, ['parti' => true, 'livello' => true]),
            'progetto_id' => $suo['id'],
            'parti' => array_map(fn (array $parte) => [
                'id' => $parte['codice'], 'codice' => $parte['codice'], 'genere' => $parte['genere'], 'fonte' => $parte['fonte'], 'forma' => $parte['forma'],
                'titolo' => $parte['titolo'], 'testo' => $parte['testo'], 'indicazione' => $parte['indicazione'], 'tolta' => $parte['tolta'], 'origine' => $parte['origine'],
                'riservata' => false, 'valori' => null, 'dati' => null, 'file' => null, 'all_origine' => null,
            ], $intero['parti']),
        ]]];
    }

    private function mostraModello(Request $richiesta, string $modello): array
    {
        $workspace = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT)['workspace'];
        $query = $this->testi->validaQuery(self::query($richiesta), ['lingua' => ['sometimes', 'bail', 'string', Rule::in(self::LINGUE_DEI_MODELLI)]]);
        self::modelloCheCe($modello);

        return [200, ['data' => $this->modelloIntero($workspace, $modello, $query['lingua'] ?? $this->linguaDeiModelli())]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaParteDiModello(Request $richiesta, array $corpo, string $modello): array
    {
        $chi = $this->conAppProject($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'project.modelli-documento.parti.crea', $chi, $corpo, function () use ($chi, $corpo, $modello) {
            self::modelloCheCe($modello);
            $this->frenaIModelli($chi['persona']);
            $campi = $this->testi->validaCorpo($corpo, [
                'genere' => ['bail', 'required', 'string', Rule::in(['testo', 'proprio'])],
                'forma' => ['bail', 'required', 'string', Rule::in(['paragrafo', 'titolo', 'elenco', 'tabella', 'nota'])],
                'titolo' => ['bail', 'required', 'string', 'max:200', new NomeScritto],
                'testo' => ['bail', 'nullable', 'string', 'max:5000'],
                'indicazione' => ['bail', 'nullable', 'string', 'max:1000'],
                'posizione' => ['bail', 'nullable', 'integer:strict', 'min:1'],
                'lingua' => self::regolaDellaLinguaDelModello(),
            ]);
            $lingua = $campi['lingua'] ?? $this->linguaDeiModelli();
            $righe = $this->modelliDiProject[$chi['workspace']][$modello] ?? [];
            $ordine = self::ordineDelModello($modello, $righe);

            if (count($ordine) >= self::PARTI_PER_MODELLO) {
                throw new Problema('limite_raggiunto', limite: 'parti_per_modello_di_documento', estensioni: ['limite' => self::PARTI_PER_MODELLO]);
            }

            $posizione = $campi['posizione'] ?? count($ordine) + 1;
            $this->posizioneDentro($posizione, count($ordine) + 1);
            $codice = strtolower((string) Str::ulid());
            $righe[$codice] = [...self::rigaVuotaDelModello($codice), 'aggiunta' => true, 'genere' => $campi['genere'], 'forma' => $campi['forma'], 'lingua' => $lingua];

            foreach (self::TESTI_DEL_MODELLO as $campo => $colonna) {
                $righe[$codice][$colonna] = [$lingua => $campi[$campo] ?? null];
            }

            array_splice($ordine, $posizione - 1, 0, [$codice]);
            $this->modelliDiProject[$chi['workspace']][$modello] = self::conLOrdine($modello, $righe, $ordine);
            $parte = collect(self::partiDelModello($modello, $lingua, $this->modelliDiProject[$chi['workspace']][$modello]))->firstWhere('codice', $codice);

            return [201, ['data' => $parte], []];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaParteDiModello(Request $richiesta, array $corpo, string $modello, string $parte): array
    {
        $chi = $this->conAppProject($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];
        self::modelloCheCe($modello);
        $this->frenaIModelli($chi['persona']);
        $campi = $this->modificaCrm($corpo, [
            'titolo' => ['bail', 'filled', 'string', 'max:200', new NomeScritto],
            'testo' => ['bail', 'nullable', 'string', 'max:5000'],
            'indicazione' => ['bail', 'nullable', 'string', 'max:1000'],
            'posizione' => ['bail', 'filled', 'integer:strict', 'min:1'],
            'tolta' => ['filled', 'boolean:strict'],
            'lingua' => self::regolaDellaLinguaDelModello(),
        ]);
        $lingua = $campi['lingua'] ?? $this->linguaDeiModelli();

        if (array_diff_key($campi, ['lingua' => true]) === []) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => 'titolo, testo, indicazione, posizione, tolta']), 'regola' => 'obbligatorio', 'pointer' => '#']]);
        }

        $righe = $this->modelliDiProject[$workspace][$modello] ?? [];
        $ordine = self::ordineDelModello($modello, $righe);

        if (! in_array($parte, $ordine, true)) {
            throw new Problema('non_trovato');
        }

        $base = self::parteDiBaseDelModello($modello, $parte);
        $riga = $righe[$parte] ?? self::rigaVuotaDelModello($parte);

        if (($base['genere'] ?? null) === 'blocco') {
            foreach (['testo', 'indicazione'] as $campo) {
                if (array_key_exists($campo, $campi)) {
                    throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.parte_blocco', ['attribute' => $campo]), 'regola' => 'campo_estraneo', 'pointer' => '#/'.$campo]]);
                }
            }
        }

        foreach (array_intersect_key($campi, self::TESTI_DEL_MODELLO) as $campo => $valore) {
            $colonna = self::TESTI_DEL_MODELLO[$campo];
            $scritti = $riga[$colonna] ?? [];

            if ($base !== null && $valore === ($base[$campo][$lingua] ?? null)) {
                unset($scritti[$lingua]);
            } else {
                $scritti[$lingua] = $valore;
            }

            $riga[$colonna] = $scritti === [] ? null : $scritti;
        }

        $riga['tolta'] = $campi['tolta'] ?? $riga['tolta'];

        if (isset($righe[$parte]) || $riga !== self::rigaVuotaDelModello($parte)) {
            $righe[$parte] = $riga;
        }

        if (isset($campi['posizione'])) {
            $this->posizioneDentro($campi['posizione'], count($ordine));
            $adesso = (int) array_search($parte, $ordine, true);

            if ($campi['posizione'] !== $adesso + 1) {
                array_splice($ordine, $adesso, 1);
                array_splice($ordine, $campi['posizione'] - 1, 0, [$parte]);
                $righe[$parte] = [...$riga, 'spostata' => $base !== null];
            }
        }

        $this->modelliDiProject[$workspace][$modello] = self::conLOrdine($modello, $righe, $ordine);

        return [200, ['data' => $this->modelloIntero($workspace, $modello, $lingua)]];
    }

    /** @return array{int, null} */
    private function eliminaParteDiModello(Request $richiesta, string $modello, string $parte): array
    {
        $chi = $this->conAppProject($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];
        self::modelloCheCe($modello);
        $this->frenaIModelli($chi['persona']);

        if (self::parteDiBaseDelModello($modello, $parte) !== null) {
            throw new Problema('parte_di_base');
        }

        $righe = $this->modelliDiProject[$workspace][$modello] ?? [];

        if (! ($righe[$parte]['aggiunta'] ?? false)) {
            throw new Problema('non_trovato');
        }

        $ordine = array_values(array_diff(self::ordineDelModello($modello, $righe), [$parte]));
        unset($righe[$parte]);
        $this->modelliDiProject[$workspace][$modello] = self::conLOrdine($modello, $righe, $ordine);

        return [204, null];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function ripristinaModello(Request $richiesta, array $corpo, string $modello): array
    {
        $chi = $this->conAppProject($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];
        self::modelloCheCe($modello);
        $this->frenaIModelli($chi['persona']);
        $diBase = array_column(self::modelliDiBase()[$modello]['parti'], 'codice');
        $campi = $this->testi->validaCorpo($corpo, [
            'parte' => ['bail', 'nullable', 'string', Rule::in($diBase)],
            'lingua' => self::regolaDellaLinguaDelModello(),
        ]);
        $parte = $campi['parte'] ?? null;

        if (is_string($corpo['parte'] ?? null) && Str::trim($corpo['parte']) === '') {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.in', ['attribute' => 'parte']), 'regola' => 'valore_non_ammesso', 'pointer' => '#/parte']]);
        }

        if ($parte === null) {
            unset($this->modelliDiProject[$workspace][$modello]);
        } else {
            $righe = $this->modelliDiProject[$workspace][$modello] ?? [];
            $ordine = self::ordineDelModello($modello, $righe);

            if ($righe[$parte]['spostata'] ?? false) {
                $spostate = array_map('strval', array_keys(array_filter($righe, fn (array $riga) => $riga['spostata'])));
                $ordine = self::alSuoPostoNelModello($ordine, $parte, $diBase, $spostate);
            }

            if (isset($righe[$parte])) {
                $righe[$parte] = [...$righe[$parte], 'titoli' => null, 'testi' => null, 'indicazioni' => null, 'tolta' => false, 'spostata' => false];
            }

            $this->modelliDiProject[$workspace][$modello] = self::conLOrdine($modello, $righe, $ordine);
        }

        return [200, ['data' => $this->modelloIntero($workspace, $modello, $campi['lingua'] ?? $this->linguaDeiModelli())]];
    }

    /**
     * @param  list<string>  $ordine
     * @param  list<string>  $diBase
     * @param  list<string>  $spostate
     * @return list<string>
     */
    private static function alSuoPostoNelModello(array $ordine, string $parte, array $diBase, array $spostate): array
    {
        $indice = (int) array_search($parte, $diBase, true);
        $ordine = array_values(array_diff($ordine, [$parte]));
        $ferme = array_values(array_diff($diBase, $spostate, [$parte]));
        $prima = array_values(array_intersect($ferme, array_slice($diBase, 0, $indice)));
        $dopo = array_values(array_intersect($ferme, array_slice($diBase, $indice + 1)));
        $posto = match (true) {
            $prima !== [] => (int) array_search($prima[array_key_last($prima)], $ordine, true) + 1,
            $dopo !== [] => (int) array_search($dopo[0], $ordine, true),
            default => $indice,
        };
        array_splice($ordine, $posto, 0, [$parte]);

        return $ordine;
    }

    /** @return list<mixed> */
    private static function regolaDellaLinguaDelModello(): array
    {
        return ['bail', 'filled', 'string', Rule::in(self::LINGUE_DEI_MODELLI)];
    }

    private function frenaIModelli(string $persona): void
    {
        $this->frena('freni:persona:project.modelli-documento:'.$persona, self::FRENI['project_modelli'], self::ORA);
    }

    private static function modelloCheCe(string $modello): void
    {
        if (! isset(self::modelliDiBase()[$modello])) {
            throw new Problema('non_trovato');
        }
    }

    private function posizioneDentro(int $posizione, int $ultima): void
    {
        if ($posizione > $ultima) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.max.numeric', ['attribute' => 'posizione', 'max' => (string) $ultima]), 'regola' => 'valore_non_ammesso', 'pointer' => '#/posizione']]);
        }
    }

    /** @return array<string, mixed> ciò che un workspace tiene di una parte che non ha ancora cambiato */
    private static function rigaVuotaDelModello(string $parte): array
    {
        return ['parte' => $parte, 'aggiunta' => false, 'genere' => null, 'forma' => null, 'posizione' => null, 'spostata' => false, 'tolta' => false, 'titoli' => null, 'testi' => null, 'indicazioni' => null, 'lingua' => null];
    }

    /** @return array<string, mixed>|null */
    private static function parteDiBaseDelModello(string $modello, string $parte): ?array
    {
        return array_column(self::modelliDiBase()[$modello]['parti'], null, 'codice')[$parte] ?? null;
    }

    /**
     * Le righe con le posizioni dell'ordine dato: si scrivono solo se l'ordine non è quello di base, e con le parti di base fra loro in ordine
     * nessuna risulta spostata.
     *
     * @param  array<string, array<string, mixed>>  $righe
     * @param  list<string>  $ordine
     * @return array<string, array<string, mixed>>
     */
    private static function conLOrdine(string $modello, array $righe, array $ordine): array
    {
        $diBase = array_column(self::modelliDiBase()[$modello]['parti'], 'codice');
        $intatto = $ordine === $diBase;

        foreach ($ordine as $indice => $parte) {
            if (! isset($righe[$parte])) {
                if ($intatto || ($diBase[$indice] ?? null) === $parte) {
                    continue;
                }

                $righe[$parte] = self::rigaVuotaDelModello($parte);
            }

            $righe[$parte]['posizione'] = $intatto || (! $righe[$parte]['aggiunta'] && ($diBase[$indice] ?? null) === $parte) ? null : $indice + 1;
        }

        foreach ($ordine as $parte) {
            if (! ($righe[$parte]['spostata'] ?? false)) {
                continue;
            }

            $altre = array_keys(array_filter($righe, fn (array $riga, int|string $codice) => $riga['spostata'] && (string) $codice !== $parte, ARRAY_FILTER_USE_BOTH));
            $ferme = array_diff($diBase, array_map('strval', $altre));

            if (array_values(array_intersect($ordine, $ferme)) === array_values(array_intersect($diBase, $ferme))) {
                $righe[$parte]['spostata'] = false;
            }
        }

        return $righe;
    }

    /**
     * @param  array<string, array<string, mixed>>  $righe
     * @return list<string>
     */
    private static function ordineDelModello(string $modello, array $righe): array
    {
        $posizioni = array_column(self::modelliDiBase()[$modello]['parti'], 'posizione', 'codice');

        foreach ($righe as $parte => $riga) {
            if ($riga['posizione'] !== null && ($riga['aggiunta'] || isset($posizioni[$parte]))) {
                $posizioni[$parte] = $riga['posizione'];
            }
        }

        asort($posizioni);

        return array_map('strval', array_keys($posizioni));
    }

    /**
     * @param  array<string, array<string, mixed>>  $righe
     * @return list<array<string, mixed>>
     */
    private static function partiDelModello(string $modello, string $lingua, array $righe): array
    {
        $parti = [];

        foreach (self::ordineDelModello($modello, $righe) as $indice => $parte) {
            $riga = $righe[$parte] ?? null;
            $base = self::parteDiBaseDelModello($modello, $parte);
            $testi = [];

            foreach (self::TESTI_DEL_MODELLO as $campo => $colonna) {
                $scritti = $riga[$colonna] ?? [];
                $testi[$campo] = array_key_exists($lingua, $scritti) ? $scritti[$lingua]
                    : ($base === null ? ($scritti[$riga['lingua'] ?? ''] ?? null) : ($base[$campo][$lingua] ?? null));
            }

            $modificati = [];

            if ($base !== null && $riga !== null) {
                $modificati = array_keys(array_filter(self::TESTI_DEL_MODELLO, fn (string $colonna) => array_key_exists($lingua, $riga[$colonna] ?? [])));
                $modificati = [...$modificati, ...($riga['tolta'] ? ['tolta'] : []), ...($riga['spostata'] ? ['posizione'] : [])];
            }

            $parti[] = [
                'codice' => $parte,
                'genere' => $base['genere'] ?? $riga['genere'] ?? null,
                'fonte' => $base['fonte'] ?? null,
                'forma' => $base === null ? ($riga['forma'] ?? null) : $base['forma'],
                'posizione' => $indice + 1,
                ...$testi,
                'tolta' => $riga !== null && $riga['tolta'],
                'origine' => $base === null ? 'workspace' : 'azienda',
                'modificati' => $modificati,
            ];
        }

        return $parti;
    }

    /** @return array<string, mixed> */
    private static function testataDelModello(string $modello, string $lingua): array
    {
        $base = self::modelliDiBase()[$modello];

        return [
            'codice' => $base['codice'],
            'titolo' => $base['titolo'][$lingua],
            'titoli_per_metodo' => (object) array_map(fn (array $titolo) => $titolo[$lingua], $base['titoli_per_metodo'] ?? []),
            'riferimento' => $base['riferimento'],
            'metodi' => $base['metodi'],
            'momento' => $base['momento'],
        ];
    }

    /** @param  array<string, array<string, mixed>>  $righe */
    private static function livelloDelModello(string $modello, array $righe): string
    {
        foreach ($righe as $parte => $riga) {
            $base = self::parteDiBaseDelModello($modello, (string) $parte);

            if ($riga['aggiunta'] || ($base !== null && ($riga['tolta'] || $riga['spostata'] || array_filter([$riga['titoli'], $riga['testi'], $riga['indicazioni']]) !== []))) {
                return 'workspace';
            }
        }

        return 'azienda';
    }

    /** @return array<string, mixed> */
    private function modelloIntero(string $workspace, string $modello, string $lingua): array
    {
        $righe = $this->modelliDiProject[$workspace][$modello] ?? [];

        return [
            ...self::testataDelModello($modello, $lingua),
            'livello' => self::livelloDelModello($modello, $righe),
            'lingua' => $lingua,
            'parti' => self::partiDelModello($modello, $lingua, $righe),
        ];
    }
}
