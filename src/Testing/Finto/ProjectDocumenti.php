<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I documenti di un progetto nel backoffice finto (#4588, zr-project R-24): `project.progetti.documenti.elenca`, `.crea`, `.mostra`,
 * `.modifica` ed `.elimina`, con le parti materializzate dal modello del workspace e le scadenze calcolate come nel backoffice.
 */
trait ProjectDocumenti
{
    private const CAMPI_DI_UNA_PARTE_DI_DOCUMENTO = ['id', 'codice', 'genere', 'fonte', 'forma', 'titolo', 'testo', 'indicazione', 'tolta', 'origine'];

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
                'modificato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_da' => $chi['persona'],
                'parti' => array_map(fn (string $codice) => ['id' => self::id(), 'codice' => $codice, 'per_lingua' => array_map(fn (array $parti) => $parti[$codice], $perLingua)], array_map('strval', array_keys($perLingua['it']))),
            ];

            return [201, ['data' => ['id' => $id]], ['Location' => "/v1/project/progetti/{$suo['id']}/documenti/{$id}"]];
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraDocumentoDiProject(Request $richiesta, string $progetto, string $documento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        parse_str((string) parse_url($richiesta->url(), PHP_URL_QUERY), $query);
        $campi = $this->testi->validaCorpo($query, ['lingua' => self::regolaDellaLinguaDelModello()]);
        $uno = $this->suoDocumento($suo['id'], $documento);

        return [200, ['data' => [
            ...$this->voceDiDocumento($suo, $uno['modello'], $campi['lingua'] ?? $uno['lingua']),
            'riferimento' => self::modelliDiBase()[$uno['modello']]['riferimento'],
            'parti' => array_map(fn (array $parte) => array_replace(
                array_fill_keys(self::CAMPI_DI_UNA_PARTE_DI_DOCUMENTO, null),
                array_intersect_key($parte['per_lingua'][$uno['lingua']], array_flip(self::CAMPI_DI_UNA_PARTE_DI_DOCUMENTO)),
                ['id' => $parte['id']],
            ), $uno['parti']),
        ]]];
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
            : array_map(fn (array $parte) => $parte['per_lingua'][$uno['lingua']], $uno['parti']);
        $autore = null;

        if ($uno !== null) {
            $nome = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => 'utente_id', 'valore' => $uno['modificato_da']], $progetto['workspace'])['nome_visualizzato'];
            $autore = ['il' => $uno['modificato_il']->utc()->format('Y-m-d\TH:i:s.v\Z'), 'autore' => ['nome' => $nome, 'rimosso' => $nome === null]];
        }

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
            'in_ritardo' => $scadenza !== null && $scadenza < $oggi,
            'a_posto' => false,
            'superato' => false,
            'ultima_modifica' => $autore,
            'emissione' => null,
            'approvazione' => null,
            'parti_dal_progetto' => count(array_filter($parti, fn (array $parte) => $parte['genere'] === 'blocco' && ! $parte['tolta'])),
        ];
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
}
