<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\Uid\Ulid;
use Throwable;

/**
 * I sette registri di un progetto (#4584): `project.progetti.{stakeholder,rischi,questioni,decisioni,lezioni,qualita,diario}.
 * {elenca,crea,modifica,elimina}` e il loro annullamento, come RegistriController, App\Project\Registri, Stakeholder e
 * AnnullamentoDeiRegistri del backoffice. Una riga eliminata resta, segnata `archiviata`.
 */
trait ProjectRegistri
{
    private const RIGHE_PER_REGISTRO = 1000;

    private const REGISTRI_NUMERATI = ['rischi', 'questioni'];

    private const REGISTRI_DI_PRINCE2 = ['qualita', 'diario'];

    /** Il campo della persona del workspace o della risorsa, per registro. */
    private const PERSONA_DEL_REGISTRO = ['stakeholder' => 'responsabile', 'rischi' => 'responsabile', 'questioni' => 'responsabile', 'lezioni' => 'chi', 'diario' => 'chi'];

    private const RIGA_DEL_REGISTRO = ['rischi' => 'riga_id', 'lezioni' => 'fase_id'];

    private const PARTENZA_DELLA_DERIVATA = ['interesse' => 'alto', 'influenza' => 'alto', 'coinvolgimento' => null, 'committente' => false];

    private const COLONNE_DELLA_VOCE = ['nominato_id', 'responsabile_id', 'riga_id'];

    /** @var array<string, array<string, mixed>> le righe scritte di tutti i registri per id, in ordine di nascita */
    private array $vociDiRegistro = [];

    /**
     * Il progetto del metodo, dopo i controlli comuni: quelli di PRINCE2 negli altri tipi non ci sono, e li usa chi gestisce.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function progettoDelRegistro(array $chi, string $progetto, string $registro): array
    {
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);

        if (in_array($registro, self::REGISTRI_DI_PRINCE2, true) && $suo['tipo'] !== 'prince2') {
            throw new Problema('non_trovato');
        }

        $this->soloChiGestisceIlProgetto($suo, $chi);

        return $suo;
    }

    /**
     * I numeri dei registri (#5089): le righe di stakeholder.elenca (derivate comprese), i rischi e le questioni vivi, e i rischi alti
     * (punteggio da 12) che non sono né chiusi né avvenuti. Li legge chi gestisce il progetto, come le tre elenca.
     *
     * @return array{int, array<string, mixed>}
     */
    private function conteggiDeiRegistri(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $rischi = $this->vociDelRegistro($suo['id'], 'rischi');
        $alti = array_filter($rischi, fn (array $voce) => (int) ($voce['dati']['probabilita'] ?? 0) * (int) ($voce['dati']['impatto'] ?? 0) >= 12
            && ! in_array($voce['dati']['stato'] ?? null, ['chiuso', 'avvenuto'], true));

        return [200, ['data' => [
            'stakeholder' => count($this->listaDegliStakeholder($suo)),
            'rischi' => count($rischi),
            'rischi_alti' => count($alti),
            'questioni' => count($this->vociDelRegistro($suo['id'], 'questioni')),
        ]]];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaRegistro(Request $richiesta, string $progetto, string $registro): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelRegistro($chi, $progetto, $registro);
        $voci = function () use ($suo, $registro) {
            if ($registro === 'stakeholder') {
                $lista = [];

                foreach ($this->listaDegliStakeholder($suo) as $chiave => $voce) {
                    $lista[] = [...$voce, '_ordine' => (string) $chiave];
                }

                return $lista;
            }

            return array_values(array_map(fn (array $voce) => [
                ...$this->formaDellaVoce($suo, $voce),
                '_ordine' => in_array($registro, self::REGISTRI_NUMERATI, true) ? str_pad((string) $voce['numero'], 10, '0', STR_PAD_LEFT) : $voce['id'],
            ], $this->vociDelRegistro($suo['id'], $registro)));
        };
        $risposta = $this->pagina($richiesta, "project.progetti.{$registro}.elenca:{$suo['id']}", '_ordine', $voci,
            fn (array $voce) => [$voce['_ordine']], fn (string $chiave) => [$chiave]);
        $risposta[1]['data'] = array_map(fn (array $voce) => array_diff_key($voce, ['_ordine' => true]), $risposta[1]['data']);

        return $risposta;
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaVoceDiRegistro(Request $richiesta, array $corpo, string $progetto, string $registro): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        // Anche la ripetizione di una crea vuole chi gestisce.
        $this->progettoDelRegistro($chi, $progetto, $registro);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, "project.progetti.{$registro}.crea", $chi, $impronta, function () use ($chi, $corpo, $progetto, $registro) {
            $suo = $this->progettoDelRegistro($chi, $progetto, $registro);
            $oggi = $this->oggiDi($chi['persona']);
            $regole = self::regoleDelRegistroDiProject($registro, $suo, $oggi, true);

            if ($registro === 'questioni') {
                $regole['origine'] = ['bail', 'sometimes', 'string', Rule::in(['mano', 'scostamento'])];
                $regole['riga_id'] = ['bail', 'sometimes', 'nullable', 'string', 'max:64'];

                // Il testo di uno scostamento lo compone chi lo mostra, dai dati: si può non mandare.
                if (($corpo['origine'] ?? null) === 'scostamento') {
                    array_unshift($regole['testo'], 'sometimes');
                }
            }

            $campi = $this->testi->validaCorpo($corpo, $regole);

            return $this->interaONiente(function () use ($chi, $suo, $registro, $campi, $oggi) {
                if (count(array_filter($this->vociDelRegistro($suo['id'], $registro), fn (array $voce) => ! $voce['derivata'])) >= self::RIGHE_PER_REGISTRO) {
                    throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_REGISTRO], limite: 'righe_per_registro');
                }

                $definiti = self::campiDelRegistro($registro, $suo, $oggi);
                $ora = now()->toImmutable()->startOfMillisecond();
                $voce = self::voceVuota($suo['id'], $registro, self::id());
                $voce['dati'] = array_replace(array_map(fn (array $campo) => $campo[0], $definiti), array_intersect_key($campi, $definiti));
                $voce['origine'] = in_array($registro, ['questioni', 'decisioni'], true) ? ($campi['origine'] ?? 'mano') : null;
                $voce['creata_il'] = $voce['aggiornata_il'] = $ora;

                if (in_array($registro, self::REGISTRI_NUMERATI, true)) {
                    // Anche le eliminate: un numero non si riusa.
                    $voce['numero'] = 1 + max([0, ...array_column($this->vociDelRegistro($suo['id'], $registro, true), 'numero')]);
                }

                if ($voce['origine'] === 'scostamento') {
                    $voce = $this->daUnoScostamento($suo, $voce, $campi, $oggi);
                } elseif ($registro === 'questioni' && ($campi['riga_id'] ?? null) !== null) {
                    throw $this->erroreCrm('riga_id', 'regole.riga_del_solo_scostamento', 'campo_vietato', ['attribute' => 'riga_id']);
                }

                if ($registro === 'stakeholder') {
                    $voce['nominato_id'] = $this->nominatoDelRegistro($suo, $voce, $campi, '');
                }

                $voce = $this->riferimentiDellaVoce($suo, $voce, $campi);
                $voce = $this->risoltaIl($voce, $campi, null, $oggi);
                $this->vociDiRegistro[$voce['id']] = $voce;
                $cambi = [['cosa' => 'registro', 'riga_id' => $voce['id'], 'azione' => 'nata', 'valori' => self::fotoDellaVoce($voce)], ...$this->unSoloCommittente($voce)];
                $header = $this->ricordaScritturaDiRegistro($suo, $chi, $cambi);

                return [201, ['data' => $this->voceRiletta($suo, $voce['id'])],
                    ['Location' => "/v1/project/progetti/{$suo['id']}/{$registro}/{$voce['id']}", ...$header]];
            });
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaVoceDiRegistro(Request $richiesta, array $corpo, string $progetto, string $id, string $registro): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelRegistro($chi, $progetto, $registro);
        $oggi = $this->oggiDi($chi['persona']);
        $campi = $this->modificaCrm($corpo, self::regoleDelRegistroDiProject($registro, $suo, $oggi, false));

        return $this->interaONiente(function () use ($chi, $suo, $registro, $campi, $oggi, $id) {
            [$voce, $derivata, $scritta] = $this->suaVoce($suo, $registro, strtolower($id));

            if ($derivata && array_intersect_key($campi, array_flip([...self::NOMINATI, 'ruolo'])) !== []) {
                throw new Problema('riga_derivata');
            }

            self::soloVociScritte($voce);

            // Una derivata alla prima scrittura non c'è ancora: prima valeva le partenze.
            if (! $scritta) {
                $voce['dati'] = self::PARTENZA_DELLA_DERIVATA;
            }

            $prima = self::fotoDellaVoce($voce);
            $statoDiPrima = $voce['dati']['stato'] ?? null;
            $voce['dati'] = array_replace($voce['dati'], array_intersect_key($campi, self::campiDelRegistro($registro, $suo, $oggi)));

            if ($registro === 'stakeholder' && ! $derivata && array_intersect_key($campi, array_flip(self::NOMINATI)) !== []) {
                $voce['nominato_id'] = $this->nominatoDelRegistro($suo, $voce, $campi, '');
            }

            $voce = $this->riferimentiDellaVoce($suo, $voce, $campi);
            $voce = $this->risoltaIl($voce, $campi, $statoDiPrima, $oggi);
            $cambio = self::cambioDellaVoce($voce, $prima);
            $cambi = [];

            if ($cambio !== null) {
                $ora = now()->toImmutable()->startOfMillisecond();
                $voce['creata_il'] ??= $ora;
                $voce['aggiornata_il'] = $ora;
                $this->vociDiRegistro[$voce['id']] = $voce;
                $cambi = [$cambio, ...$this->unSoloCommittente($voce)];
            }

            return [200, ['data' => $this->voceRiletta($suo, $voce['id'])], $this->ricordaScritturaDiRegistro($suo, $chi, $cambi)];
        });
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaVoceDiRegistro(Request $richiesta, string $progetto, string $id, string $registro): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelRegistro($chi, $progetto, $registro);
        [$voce, $derivata] = $this->suaVoce($suo, $registro, strtolower($id));

        if ($derivata) {
            throw new Problema('riga_derivata');
        }

        self::soloVociScritte($voce);
        $this->vociDiRegistro[$voce['id']]['archiviata'] = true;

        return [204, null, $this->ricordaScritturaDiRegistro($suo, $chi, [['cosa' => 'registro', 'riga_id' => $voce['id'], 'azione' => 'tolta']])];
    }

    /**
     * Ciò che un errore lascia a metà non resta: righe e nomi scritti tornano com'erano.
     *
     * @template T
     *
     * @param  \Closure(): T  $scrive
     * @return T
     */
    /**
     * La riga che il server scrive nello stesso atto di ciò che la causa (App\Project\RigheNateDaSole): salva dati, mai frasi.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, string|null>  $colonne  `nominato_id`, `responsabile_id`, `riga_id`, e `origine` se non è un gate
     * @param  array<string, mixed>  $dati
     * @param  string|null  $oggi  col giorno di chi scrive, i campi che non si danno partono come in una riga scritta a mano
     */
    private function rigaDiRegistroNataDaSola(array $progetto, string $registro, array $colonne, array $dati, ?string $oggi = null, string $origine = 'gate'): void
    {
        $partenze = $oggi === null ? [] : array_map(fn (array $campo) => $campo[0], self::campiDelRegistro($registro, $progetto, $oggi));
        $voce = [...self::voceVuota($progetto['id'], $registro, self::id()), 'origine' => $origine, ...$colonne];
        $voce['dati'] = array_replace($partenze, $dati);
        $voce['creata_il'] = $voce['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();

        if (in_array($registro, self::REGISTRI_NUMERATI, true)) {
            $voce['numero'] = 1 + max([0, ...array_column($this->vociDelRegistro($progetto['id'], $registro, true), 'numero')]);
        }

        $this->vociDiRegistro[$voce['id']] = $voce;
    }

    private function interaONiente(\Closure $scrive): mixed
    {
        $prima = [$this->vociDiRegistro, $this->nominativiDiProject];

        try {
            return $scrive();
        } catch (Throwable $errore) {
            [$this->vociDiRegistro, $this->nominativiDiProject] = $prima;

            throw $errore;
        }
    }

    private function oggiDi(string $persona): string
    {
        return now()->toImmutable()->setTimezone($this->persone[$persona]['fuso_orario'] ?? 'Europe/Rome')->toDateString();
    }

    /** @return array<string, array<string, mixed>> le righe in tabella di un registro, per id; le eliminate solo se chieste */
    private function vociDelRegistro(string $progetto, string $registro, bool $ancheEliminate = false): array
    {
        return array_filter($this->vociDiRegistro, fn (array $voce) => $voce['progetto'] === $progetto && $voce['registro'] === $registro
            && ($ancheEliminate || ! $voce['archiviata']));
    }

    /** @return array<string, mixed> */
    private static function voceVuota(string $progetto, string $registro, string $id): array
    {
        return [
            'id' => $id, 'progetto' => $progetto, 'registro' => $registro, 'numero' => null, 'origine' => null, 'nominato_id' => null,
            'responsabile_id' => null, 'riga_id' => null, 'derivata' => false, 'archiviata' => false, 'dati' => [],
            'creata_il' => null, 'aggiornata_il' => null,
        ];
    }

    /**
     * La riga viva di quel registro, o 404. Una derivata c'è finché ha un'origine, anche se ancora non è scritta.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{array<string, mixed>, bool, bool} la riga, se è derivata e se è già scritta
     */
    private function suaVoce(array $progetto, string $registro, string $id): array
    {
        $righe = $this->vociDelRegistro($progetto['id'], $registro);

        if ($registro === 'stakeholder' && isset($this->stakeholderDerivati($progetto)[$id])) {
            return [$righe[$id] ?? [...self::voceVuota($progetto['id'], $registro, $id), 'derivata' => true], true, isset($righe[$id])];
        }

        $voce = $righe[$id] ?? null;

        return $voce !== null && ! $voce['derivata'] ? [$voce, false, true] : throw new Problema('non_trovato');
    }

    /** @param array<string, mixed> $voce le decisioni che scrive il server non si cambiano e non si eliminano */
    private static function soloVociScritte(array $voce): void
    {
        if ($voce['registro'] === 'decisioni' && $voce['origine'] !== 'mano') {
            throw new Problema('decisione_automatica');
        }
    }

    /**
     * I campi di `dati`, con la partenza e le regole oltre a `sometimes`.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, array{mixed, list<mixed>}>
     */
    private static function campiDelRegistro(string $registro, array $progetto, string $oggi): array
    {
        $obbligatorio = fn (int $massimo) => [null, ['bail', 'required', 'string', 'max:'.$massimo]];
        $testo = fn (int $massimo) => [null, ['bail', 'nullable', 'string', 'max:'.$massimo]];
        $scelta = fn (?string $partenza, array $ammessi) => [$partenza, ['bail', 'required', 'string', Rule::in($ammessi)]];
        $voto = [3, ['bail', 'required', 'integer:strict', 'between:1,5']];
        $data = fn (?string $partenza) => [$partenza, ['bail', $partenza === null ? 'nullable' : 'required', 'date_format:Y-m-d']];
        $livelli = ['alto', 'medio', 'basso'];

        return match ($registro) {
            'stakeholder' => [
                // Il ruolo è un nome che si mostra: niente caratteri di controllo né di direzione del testo, come il nome (Registri del backoffice).
                'ruolo' => [null, ['bail', 'nullable', 'string', 'max:160', new NomeScritto]], 'interesse' => $scelta('medio', $livelli), 'influenza' => $scelta('medio', $livelli),
                'coinvolgimento' => $testo(1000), 'committente' => [false, ['bail', 'required', 'boolean:strict']],
            ] + ($progetto['tipo'] === 'pmp' ? ['categoria' => $testo(160), 'aspettative' => $testo(1000)] : []),
            'rischi' => [
                'testo' => $obbligatorio(1000), 'probabilita' => $voto, 'impatto' => $voto, 'risposta' => $testo(2000),
                'stato' => $scelta('aperto', ['aperto', 'in_trattamento', 'avvenuto', 'chiuso']),
            ],
            'questioni' => [
                'testo' => $obbligatorio(2000), 'priorita' => $scelta('media', ['alta', 'media', 'bassa']),
                'stato' => $scelta('aperta', ['aperta', 'in_lavorazione', 'risolta']), 'aperta_il' => $data($oggi), 'risolta_il' => $data(null),
            ] + ($progetto['tipo'] === 'prince2' ? ['tipo' => $scelta('problema', ['problema', 'preoccupazione', 'evento_esterno', 'opportunita', 'fuori_specifica'])] : []),
            'decisioni' => ['testo' => $obbligatorio(2000), 'data' => $data($oggi)],
            'lezioni' => ['testo' => $obbligatorio(2000), 'tipo' => $scelta('da_rifare', ['da_rifare', 'da_evitare'])],
            'qualita' => [
                'testo' => $obbligatorio(2000), 'prodotto_id' => $testo(64), 'prodotto' => $testo(200), 'pianificata_il' => $data(null), 'fatta_il' => $data(null),
                'esito' => $scelta('da_fare', ['da_fare', 'superata', 'da_rifare']),
            ],
            default => ['testo' => $obbligatorio(2000), 'data' => $data($oggi)],
        };
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, list<mixed>>
     */
    private static function regoleDelRegistroDiProject(string $registro, array $progetto, string $oggi, bool $nuova): array
    {
        $regole = [];

        foreach (self::campiDelRegistro($registro, $progetto, $oggi) as $campo => [, $sue]) {
            $regole[$campo] = $nuova && $campo === 'testo' ? $sue : ['sometimes', ...$sue];
        }

        if (isset(self::PERSONA_DEL_REGISTRO[$registro])) {
            $persona = self::PERSONA_DEL_REGISTRO[$registro];
            $regole[$persona] = ['bail', 'sometimes', 'nullable', 'array'];
            $regole["{$persona}.utente_id"] = ['bail', 'nullable', 'string', 'max:64'];
            $regole["{$persona}.risorsa_id"] = ['bail', 'nullable', 'string', 'max:64'];
        }

        if (isset(self::RIGA_DEL_REGISTRO[$registro])) {
            $regole[self::RIGA_DEL_REGISTRO[$registro]] = ['bail', 'sometimes', 'nullable', 'string', 'max:64'];
        }

        if (in_array($registro, ['stakeholder', 'decisioni'], true)) {
            $prefisso = $registro === 'decisioni' ? 'chi.' : '';

            if ($prefisso !== '') {
                $regole['chi'] = ['bail', 'sometimes', 'nullable', 'array'];
            }

            foreach (self::NOMINATI as $campo) {
                $regole[$prefisso.$campo] = ['bail', 'nullable', 'string', ...($campo === 'nome' ? ['max:160', new NomeScritto] : ['max:64'])];
            }
        }

        return $regole;
    }

    /**
     * Il responsabile (o `chi`), il `chi` di una decisione e la riga del piano, se il corpo li manda.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function riferimentiDellaVoce(array $progetto, array $voce, array $campi): array
    {
        $persona = self::PERSONA_DEL_REGISTRO[$voce['registro']] ?? null;

        if ($persona !== null && array_key_exists($persona, $campi)) {
            $voce['responsabile_id'] = $campi[$persona] === null ? null : $this->personaDelRegistro($progetto, $voce, $persona, $campi[$persona]);
        }

        if ($voce['registro'] === 'decisioni' && array_key_exists('chi', $campi)) {
            $voce['nominato_id'] = $campi['chi'] === null ? null : $this->nominatoDelRegistro($progetto, $voce, $campi['chi'], 'chi');
        }

        if ($voce['registro'] === 'qualita') {
            $voce = $this->prodottoDellaVerifica($progetto, $voce, $campi);
        }

        $campo = self::RIGA_DEL_REGISTRO[$voce['registro']] ?? null;

        if ($campo !== null && array_key_exists($campo, $campi)) {
            $id = $campi[$campo] === null ? null : strtolower($campi[$campo]);

            if ($id !== null && ! self::rigaAmmessaNelRegistro($progetto, $id, $campo === 'fase_id')) {
                throw $this->erroreCrm($campo, $campo === 'fase_id' ? 'regole.fase_del_progetto' : 'regole.riga_del_progetto', 'non_trovato', ['attribute' => $campo]);
            }

            $voce['riga_id'] = $id;
        }

        return $voce;
    }

    /**
     * Una verifica dice il prodotto per id o a testo, mai tutti e due: quello che arriva toglie l'altro (#4609, R-29.6).
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function prodottoDellaVerifica(array $progetto, array $voce, array $campi): array
    {
        if (($campi['prodotto_id'] ?? null) === null) {
            if (array_key_exists('prodotto', $campi)) {
                $voce['dati']['prodotto_id'] = null;
            }

            return $voce;
        }

        if (($campi['prodotto'] ?? null) !== null) {
            throw $this->erroreCrm('prodotto_id', 'regole.prodotto_per_id_o_a_testo', 'campo_vietato', ['attribute' => 'prodotto_id']);
        }

        $id = strtolower($campi['prodotto_id']);

        if (! isset($this->righeDellaTabella($progetto['id'], 'prodotti')[$id])) {
            throw $this->erroreCrm('prodotto_id', 'regole.prodotto_del_progetto', 'non_trovato', ['attribute' => 'prodotto_id']);
        }

        $voce['dati'] = ['prodotto_id' => $id, 'prodotto' => null] + $voce['dati'];

        return $voce;
    }

    /** @param array<string, mixed> $progetto */
    private static function rigaAmmessaNelRegistro(array $progetto, string $id, bool $fase): bool
    {
        $riga = $progetto['righe'][$id] ?? null;

        return $riga !== null && (! $fase || $riga['genere'] === 'fase');
    }

    /**
     * `{utente_id}` o `{risorsa_id}`: una persona del workspace non ospite, o una persona fra le risorse ancora attiva.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, string|null>  $valore
     */
    private function personaDelRegistro(array $progetto, array $voce, string $campo, array $valore): string
    {
        $mandati = array_filter($valore, fn (?string $id) => $id !== null);

        if (count($mandati) !== 1) {
            throw $this->erroreCrm($campo, 'regole.persona_del_registro', 'valore_non_ammesso', ['attribute' => $campo]);
        }

        $id = strtolower((string) reset($mandati));

        if (key($mandati) === 'risorsa_id') {
            $risorsa = $progetto['risorse'][$id] ?? null;

            if ($risorsa === null || ! in_array($risorsa['tipo'], self::RISORSE_PERSONE, true) || ! $this->risorsaAmmessaNeiRegistri($risorsa, $progetto)) {
                throw $this->erroreCrm("{$campo}.risorsa_id", 'regole.persona_del_registro', 'non_trovato', ['attribute' => "{$campo}.risorsa_id"]);
            }

            return $risorsa['nominativo_id'];
        }

        if (($this->membri[$progetto['workspace']][$id] ?? 'ospite') === 'ospite') {
            throw $this->erroreCrm("{$campo}.utente_id", 'regole.persona_del_registro', 'non_trovato', ['attribute' => "{$campo}.utente_id"]);
        }

        $attuale = $this->nominativiDiProject[$voce['responsabile_id'] ?? ''] ?? null;

        if ($attuale !== null && $attuale[0] === 'utente_id' && $attuale[1] === $id) {
            return $voce['responsabile_id'];
        }

        $nuovo = self::id();
        $this->nominativiDiProject[$nuovo] = ['utente_id', $id, $progetto['id'], $progetto['workspace'], 'persona', $voce['id']];

        return $nuovo;
    }

    /**
     * Un membro del workspace che non è un ospite, oppure un esterno ancora attivo.
     *
     * @param  array<string, mixed>  $risorsa
     * @param  array<string, mixed>  $progetto
     */
    private function risorsaAmmessaNeiRegistri(array $risorsa, array $progetto): bool
    {
        [$campo, $valore] = $this->nominativiDiProject[$risorsa['nominativo_id']];

        return $campo === 'utente_id'
            ? ($this->membri[$progetto['workspace']][$valore] ?? 'ospite') !== 'ospite'
            : $this->risorsaAttiva($risorsa, $progetto);
    }

    /**
     * Il nominato di uno stakeholder o di una decisione: un campo solo.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $valore
     * @param  string  $dentro  l'oggetto del corpo che lo contiene, o '' se sta in cima
     */
    private function nominatoDelRegistro(array $progetto, array $voce, array $valore, string $dentro): string
    {
        $mandati = array_values(array_filter(self::NOMINATI, fn (string $campo) => ($valore[$campo] ?? null) !== null));
        $percorso = fn (string $campo) => $dentro === '' ? $campo : "{$dentro}.{$campo}";

        if ($mandati === []) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.un_solo_nominato', ['attribute' => $dentro]), 'regola' => 'obbligatorio',
                'pointer' => $dentro === '' ? '#' : "#/{$dentro}",
            ]]);
        }

        if (count($mandati) > 1) {
            throw $this->erroreCrm($percorso($mandati[1]), 'regole.un_solo_nominato', 'campo_vietato', ['attribute' => $percorso($mandati[1])]);
        }

        $campo = $mandati[0];
        $cosa = $campo === 'nome' ? (string) $valore[$campo] : strtolower((string) $valore[$campo]);

        if ($campo !== 'nome' && ($rifiuto = $this->rifiutoDelNominato($progetto['workspace'], $campo, $cosa)) !== null) {
            throw $this->erroreCrm($percorso($campo), $rifiuto, 'non_trovato', ['attribute' => $percorso($campo)]);
        }

        $attuale = $this->nominativiDiProject[$voce['nominato_id'] ?? ''] ?? null;

        if ($attuale !== null && $attuale[0] === $campo && $attuale[1] === $cosa) {
            return $voce['nominato_id'];
        }

        $nuovo = self::id();
        $this->nominativiDiProject[$nuovo] = [$campo, $cosa, $progetto['id'], $progetto['workspace'], $voce['registro'] === 'decisioni' ? 'decisione' : 'stakeholder', $voce['id']];

        return $nuovo;
    }

    /** Come App\Project\Nominativi::rifiuto: la chiave del messaggio, o null se ciò che si riferisce si può nominare adesso. */
    private function rifiutoDelNominato(string $workspace, string $campo, string $id): ?string
    {
        [$va, $messaggio] = match ($campo) {
            'utente_id' => [($this->membri[$workspace][$id] ?? 'ospite') !== 'ospite', 'regole.nominato_utente'],
            'crm_persona_id' => [$this->contattoDiProject('persone', $workspace, $id, ['archiviata_il', 'anonimizzata_il']), 'regole.nominato_contatto'],
            default => [$this->contattoDiProject('organizzazioni', $workspace, $id, ['archiviata_il']), 'regole.nominato_azienda'],
        };

        return $va ? null : $messaggio;
    }

    /**
     * «Apri una questione» su un'attività in ritardo.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function daUnoScostamento(array $progetto, array $voce, array $campi, string $oggi): array
    {
        foreach (['priorita', 'responsabile'] as $campo) {
            if (array_key_exists($campo, $campi)) {
                throw $this->erroreCrm($campo, 'regole.dello_scostamento', 'campo_vietato', ['attribute' => $campo]);
            }
        }

        $albero = new AlberoDiProject($progetto['righe']);
        $riga = isset($campi['riga_id']) ? $progetto['righe'][strtolower($campi['riga_id'])] ?? null : null;
        $calcolata = $riga !== null && $riga['genere'] === 'voce' && $riga['tipo'] === 'attivita' && ! $albero->haFiglie($riga['id'])
            ? self::calcoloDelPiano($progetto)['righe'][$riga['id']] : null;

        if ($calcolata === null || $calcolata['fine'] === null || $calcolata['fine'] >= $oggi || $calcolata['avanzamento_calcolato'] >= 100) {
            throw $this->erroreCrm('riga_id', 'regole.attivita_in_ritardo', 'valore_non_ammesso', ['attribute' => 'riga_id']);
        }

        $dal = CarbonImmutable::parse($calcolata['fine'])->addDay();
        $fermi = count((new CalendarioDiProject('IT', $progetto['chiusure']))->nonLavorativi($dal->toDateString(), $oggi));
        $voce['riga_id'] = $riga['id'];
        $risorsa = $progetto['risorse'][$riga['responsabile_risorsa_id'] ?? ''] ?? null;
        $voce['responsabile_id'] = $risorsa !== null && in_array($risorsa['tipo'], self::RISORSE_PERSONE, true) && $this->risorsaAmmessaNeiRegistri($risorsa, $progetto)
            ? $risorsa['nominativo_id'] : null;
        $voce['dati'] = [...$voce['dati'], 'priorita' => 'alta', 'giorni' => (int) $dal->diffInDays(CarbonImmutable::parse($oggi)) + 1 - $fermi];

        return $voce;
    }

    /**
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function risoltaIl(array $voce, array $campi, ?string $statoDiPrima, string $oggi): array
    {
        if ($voce['registro'] !== 'questioni') {
            return $voce;
        }

        if ($voce['dati']['stato'] !== 'risolta') {
            if (($campi['risolta_il'] ?? null) !== null) {
                throw $this->erroreCrm('risolta_il', 'regole.risolta_il_da_risolta', 'campo_vietato', ['attribute' => 'risolta_il']);
            }

            $voce['dati'] = [...$voce['dati'], 'risolta_il' => null];
        } elseif (($voce['dati']['risolta_il'] ?? null) === null || ($statoDiPrima !== 'risolta' && ($campi['risolta_il'] ?? null) === null)) {
            $voce['dati'] = [...$voce['dati'], 'risolta_il' => $oggi];
        }

        return $voce;
    }

    /**
     * Segnare un committente toglie il segno all'altra riga, nella stessa scrittura.
     *
     * @param  array<string, mixed>  $voce
     * @return list<array<string, mixed>>
     */
    private function unSoloCommittente(array $voce): array
    {
        if ($voce['registro'] !== 'stakeholder' || ($voce['dati']['committente'] ?? false) !== true) {
            return [];
        }

        $cambi = [];

        foreach ($this->vociDelRegistro($voce['progetto'], 'stakeholder') as $id => $altra) {
            if ($id !== $voce['id'] && ($altra['dati']['committente'] ?? false) === true) {
                $prima = self::fotoDellaVoce($altra);
                $altra['dati']['committente'] = false;
                $altra['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
                $this->vociDiRegistro[$id] = $altra;
                $cambi[] = self::cambioDellaVoce($altra, $prima);
            }
        }

        return array_values(array_filter($cambi));
    }

    /**
     * @param  array<string, mixed>  $voce
     * @return array<string, mixed> le colonne che un annullamento rimette e `dati.<campo>`
     */
    private static function fotoDellaVoce(array $voce): array
    {
        $foto = array_intersect_key($voce, array_flip(self::COLONNE_DELLA_VOCE));

        foreach ($voce['dati'] as $campo => $valore) {
            $foto["dati.{$campo}"] = $valore;
        }

        return $foto;
    }

    /**
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $prima
     * @return array<string, mixed>|null
     */
    private static function cambioDellaVoce(array $voce, array $prima): ?array
    {
        $adesso = self::fotoDellaVoce($voce);
        $campi = [];

        foreach (array_keys($prima + $adesso) as $campo) {
            if (! self::ugualiInProject($prima[$campo] ?? null, $adesso[$campo] ?? null)) {
                $campi[$campo] = [$prima[$campo] ?? null, $adesso[$campo] ?? null];
            }
        }

        // I due campi del prodotto dicono la stessa cosa: se ne cambia uno, l'Annulla li guarda tutti e due.
        if (array_intersect_key($campi, ['dati.prodotto_id' => 0, 'dati.prodotto' => 0]) !== []) {
            foreach (['dati.prodotto_id', 'dati.prodotto'] as $campo) {
                $campi[$campo] ??= [$prima[$campo] ?? null, $adesso[$campo] ?? null];
            }
        }

        return $campi === [] ? null : ['cosa' => 'registro', 'riga_id' => $voce['id'], 'azione' => 'cambiata', 'campi' => $campi];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  list<array<string, mixed>>  $cambi
     * @return array<string, string> l'header `Annullamento`, se è cambiato qualcosa
     */
    private function ricordaScritturaDiRegistro(array $progetto, array $chi, array $cambi): array
    {
        if ($cambi === []) {
            return [];
        }

        $id = self::id();
        $this->scrittureDiProject[$id] = [
            'id' => $id, 'progetto' => $progetto['id'], 'autore' => $chi['persona'], 'versione' => $progetto['versione_piano'],
            'creata_il' => now()->toImmutable()->startOfMillisecond(), 'cambi' => $cambi, 'annullata_il' => null,
        ];

        return ['Annullamento' => $id];
    }

    /**
     * Tutto o niente: ciò che tornerebbe non è cambiato dopo e passa le regole di una scrittura nuova.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $scrittura
     */
    private function annullaScritturaDiRegistro(array $progetto, array $scrittura): void
    {
        $cambiato = fn () => new Problema('modificato_dopo');
        $dopo = $this->vociDiRegistro;
        $scritte = [];
        $nate = [];
        $tornano = [];

        $derivate = $this->stakeholderDerivati($progetto);

        foreach ($scrittura['cambi'] as $cambio) {
            $voce = $dopo[$cambio['riga_id']] ?? throw $cambiato();

            // Una derivata senza più origini non si scrive: nemmeno per rimetterla com'era.
            if ($voce['archiviata'] !== ($cambio['azione'] === 'tolta') || ($voce['derivata'] && ! isset($derivate[$voce['id']]))) {
                throw $cambiato();
            }

            if ($cambio['azione'] === 'tolta') {
                $this->riferimentiAncoraAmmessi($progetto, $voce, self::COLONNE_DELLA_VOCE) || throw $cambiato();
                $voce['archiviata'] = false;
                $tornano[] = $voce['registro'];
                $dopo[$voce['id']] = $voce;
                $scritte[$voce['id']] = true;

                continue;
            }

            $adesso = self::fotoDellaVoce($voce);
            $attesi = $cambio['azione'] === 'nata' ? $cambio['valori'] : array_map(fn (array $c) => $c[1], $cambio['campi']);

            foreach ($attesi as $campo => $valore) {
                self::ugualiInProject($adesso[$campo] ?? null, $valore) || throw $cambiato();
            }

            if ($cambio['azione'] === 'nata') {
                $dopo[$voce['id']]['archiviata'] = true;
                $nate[$voce['id']] = true;

                continue;
            }

            foreach ($cambio['campi'] as $campo => [$prima]) {
                if (str_starts_with($campo, 'dati.')) {
                    $voce['dati'][substr($campo, 5)] = $prima;
                } else {
                    $voce[$campo] = $prima;
                }
            }

            $this->riferimentiAncoraAmmessi($progetto, $voce, array_values(array_intersect(self::COLONNE_DELLA_VOCE, array_keys($cambio['campi'])))) || throw $cambiato();
            // Un legame che torna è come uno scritto adesso: il prodotto è vivo.
            [$prima, $poi] = $cambio['campi']['dati.prodotto_id'] ?? [null, null];
            $prima === null || $prima === $poi || isset($this->righeDellaTabella($progetto['id'], 'prodotti')[$prima]) || throw $cambiato();

            $voce['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
            $dopo[$voce['id']] = $voce;
            $scritte[$voce['id']] = true;
        }

        $committenti = array_filter($dopo, fn (array $voce, string $id) => $voce['progetto'] === $progetto['id'] && $voce['registro'] === 'stakeholder'
            && (isset($scritte[$id]) || (! isset($nate[$id]) && ! $voce['archiviata'])) && ($voce['dati']['committente'] ?? false) === true, ARRAY_FILTER_USE_BOTH);

        if (count($committenti) > 1) {
            throw $cambiato();
        }

        foreach (array_count_values($tornano) as $registro => $quante) {
            if (count(array_filter($this->vociDelRegistro($progetto['id'], $registro), fn (array $voce) => ! $voce['derivata'])) + $quante > self::RIGHE_PER_REGISTRO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_REGISTRO], limite: 'righe_per_registro');
            }
        }

        $this->vociDiRegistro = $dopo;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce
     * @param  list<string>  $riferimenti
     */
    private function riferimentiAncoraAmmessi(array $progetto, array $voce, array $riferimenti): bool
    {
        foreach ($riferimenti as $riferimento) {
            $id = $voce[$riferimento];

            if ($id === null) {
                continue;
            }

            if ($riferimento === 'riga_id') {
                $va = self::rigaAmmessaNelRegistro($progetto, $id, $voce['registro'] === 'lezioni');
            } else {
                [$campo, $valore] = $this->nominativiDiProject[$id];

                if ($campo === 'nome') {
                    // Un nome scritto vale come nominato finché non è anonimizzato; come persona, solo se è di una risorsa viva.
                    $va = ! str_starts_with($valore, self::NOME_TOLTO);
                } else {
                    $va = $this->rifiutoDelNominato($progetto['workspace'], $campo, $valore) === null;
                }

                if ($riferimento === 'responsabile_id' && $campo !== 'utente_id') {
                    $risorse = array_filter($progetto['risorse'], fn (array $r) => in_array($r['tipo'], self::RISORSE_PERSONE, true) && $r['nominativo_id'] === $id);
                    $va = $risorse !== [] && $this->risorsaAttiva(reset($risorse), $progetto);
                }
            }

            if (! $va) {
                return false;
            }
        }

        return true;
    }

    /** @return array{nominativo_id: string, nome: string|null, rimosso: bool}|null il nome di un nominativo, risolto adesso */
    private function nomeDelNominativo(?string $id, string $workspace): ?array
    {
        if ($id === null) {
            return null;
        }

        [$campo, $valore] = $this->nominativiDiProject[$id];
        $nome = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => $campo, 'valore' => $valore], $workspace)['nome_visualizzato'];

        return ['nominativo_id' => $id, 'nome' => $nome, 'rimosso' => $nome === null];
    }

    /**
     * Chi risponde di una riga (`responsabile`, o `chi` di lezioni e diario): il nome, con la persona del workspace e la risorsa del
     * progetto che è. Di un nome non più leggibile non esce nessuna delle due.
     *
     * @param  array<string, mixed>  $progetto
     * @return array{nominativo_id: string, nome: string|null, rimosso: bool, utente_id: string|null, risorsa_id: string|null}|null
     */
    private function responsabileDelRegistro(?string $id, array $progetto): ?array
    {
        $chi = $this->nomeDelNominativo($id, $progetto['workspace']);

        if ($chi === null) {
            return null;
        }

        [$campo, $valore] = $this->nominativiDiProject[$id];
        $utente = ! $chi['rimosso'] && $campo === 'utente_id' ? $valore : null;
        $risorse = $progetto['risorse'];
        ksort($risorse);
        $sua = null;

        // La risorsa di una persona del workspace o di un contatto del CRM la riconosce il suo id, anche se la risorsa è stata rifatta.
        foreach ($chi['rimosso'] ? [] : $risorse as $risorsa) {
            [$suoCampo, $suoValore] = $this->nominativiDiProject[$risorsa['nominativo_id']];
            $uguale = match (true) {
                $utente !== null => $suoCampo === 'utente_id' && $suoValore === $utente,
                $campo === 'crm_persona_id' => $suoCampo === 'crm_persona_id' && $suoValore === $valore,
                default => $risorsa['nominativo_id'] === $id,
            };

            if ($uguale && in_array($risorsa['tipo'], self::RISORSE_PERSONE, true)) {
                $sua = $risorsa['id'];
            }
        }

        return $chi + ['utente_id' => $utente, 'risorsa_id' => $sua];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed> la riga come la dà il backoffice dopo una scrittura
     */
    private function voceRiletta(array $progetto, string $id): array
    {
        $voce = $this->vociDiRegistro[$id] ?? null;

        if ($voce !== null && $voce['registro'] !== 'stakeholder') {
            return $this->formaDellaVoce($progetto, $voce);
        }

        return array_column($this->listaDegliStakeholder($progetto), null, 'id')[$id];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $voce  di un registro che non sia `stakeholder`
     * @return array<string, mixed>
     */
    private function formaDellaVoce(array $progetto, array $voce): array
    {
        $dato = fn (string $campo) => $voce['dati'][$campo] ?? null;
        $nome = fn (?string $id) => $this->nomeDelNominativo($id, $progetto['workspace']);
        $di = fn (?string $id) => $this->responsabileDelRegistro($id, $progetto);
        $punteggio = (int) $dato('probabilita') * (int) $dato('impatto');

        return ['id' => $voce['id']] + match ($voce['registro']) {
            'rischi' => [
                'numero' => $voce['numero'], 'testo' => $dato('testo'), 'probabilita' => $dato('probabilita'), 'impatto' => $dato('impatto'),
                'punteggio' => $punteggio, 'livello' => $punteggio >= 12 ? 'alto' : ($punteggio >= 6 ? 'medio' : 'basso'), 'risposta' => $dato('risposta'),
                'responsabile' => $di($voce['responsabile_id']), 'stato' => $dato('stato'), 'riga_id' => $voce['riga_id'],
            ],
            'questioni' => [
                'numero' => $voce['numero'], 'testo' => $dato('testo'), 'tipo' => $progetto['tipo'] === 'prince2' ? $dato('tipo') : null,
                'priorita' => $dato('priorita'), 'responsabile' => $di($voce['responsabile_id']), 'stato' => $dato('stato'),
                'aperta_il' => $dato('aperta_il'), 'risolta_il' => $dato('risolta_il'), 'origine' => $voce['origine'],
                'riga_id' => $voce['riga_id'], 'gate_id' => $dato('gate_id'), 'giorni' => $dato('giorni'),
            ],
            'decisioni' => [
                'testo' => $dato('testo'), 'chi' => $nome($voce['nominato_id']), 'data' => $dato('data'), 'origine' => $voce['origine'],
                'riferimento' => $dato('riferimento'),
                'dati' => $voce['origine'] === 'sovraccarico' ? ['risorsa_nome' => $nome($dato('nominativo_della_risorsa'))['nome'] ?? null] : $dato('esito'),
            ],
            'lezioni' => ['testo' => $dato('testo'), 'tipo' => $dato('tipo'), 'fase_id' => $voce['riga_id'], 'chi' => $di($voce['responsabile_id'])],
            'qualita' => [
                'testo' => $dato('testo'), ...$this->prodottoComeEsce($progetto['id'], $dato('prodotto_id'), $dato('prodotto')),
                'pianificata_il' => $dato('pianificata_il'),
                'fatta_il' => $dato('fatta_il'), 'esito' => $dato('esito'),
            ],
            default => ['testo' => $dato('testo'), 'data' => $dato('data'), 'chi' => $di($voce['responsabile_id'])],
        } + ['creato_il' => self::iso($voce['creata_il']), 'aggiornato_il' => self::iso($voce['aggiornata_il'])];
    }

    /**
     * Legata, il prodotto è il suo nome di oggi; eliminato lui, resta il nome senza id.
     *
     * @return array{prodotto_id: string|null, prodotto: string|null}
     */
    private function prodottoComeEsce(string $progetto, ?string $id, ?string $testo): array
    {
        if ($id === null) {
            return ['prodotto_id' => null, 'prodotto' => $testo];
        }

        $letto = $this->parteDelProdotto($progetto, ['prodotto_id' => $id, 'nome' => null]);

        return ['prodotto_id' => $letto['prodotto_id'], 'prodotto' => $letto['nome']];
    }

    /**
     * Le righe derivate da sponsor responsabile, project manager responsabile e persone fra le risorse, una per persona.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, array{ordine: string, nominativo_id: string, origini: list<array<string, string|null>>}>
     */
    private function stakeholderDerivati(array $progetto): array
    {
        $origini = [];

        foreach ($progetto['nomine'] as $nomina) {
            $ordine = ['sponsor_responsabile' => 0, 'pm_responsabile' => 1][$nomina['funzione']] ?? null;

            if ($ordine !== null) {
                $origini[] = [$ordine, $nomina['id'], $nomina['nominativo_id'], ['tipo' => 'nomina', 'id' => $nomina['id'], 'funzione' => $nomina['funzione']]];
            }
        }

        foreach ($progetto['risorse'] as $risorsa) {
            if (in_array($risorsa['tipo'], self::RISORSE_PERSONE, true)) {
                $origini[] = [2, $risorsa['id'], $risorsa['nominativo_id'], ['tipo' => 'risorsa', 'id' => $risorsa['id'], 'ruolo' => $risorsa['ruolo']]];
            }
        }

        usort($origini, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $righe = [];

        foreach ($origini as [$ordine, $id, $nominativo, $origine]) {
            [$campo, $valore] = $this->nominativiDiProject[$nominativo];
            // Un nome scritto sta nel gruppo del primo nominativo di quel nome; tolto il nome, il gruppo è quello ricordato.
            $gruppo = $campo !== 'nome' || str_starts_with($valore, self::NOME_TOLTO)
                ? $this->gruppiDegliStakeholder[$nominativo] ?? null
                : $this->omonimiDi($progetto['id'], $valore)[0] ?? $nominativo;
            $persona = match (true) {
                $campo !== 'nome' => "{$campo}:{$valore}",
                $gruppo !== null => "gruppo:{$gruppo}",
                default => "tolto:{$nominativo}",
            };
            $sua = strtolower(Ulid::fromBinary(substr(hash('sha256', "stakeholder|{$progetto['id']}|{$persona}", true), 0, 16))->toBase32());
            $righe[$sua] ??= ['ordine' => "0:{$ordine}:{$id}", 'nominativo_id' => $nominativo, 'origini' => []];
            $righe[$sua]['origini'][] = $origine;
        }

        return $righe;
    }

    /** @return list<string> i nominativi scritti a mano di quel progetto con quel nome, non nati in un registro, dal più vecchio */
    private function omonimiDi(string $progetto, string $nome): array
    {
        $chiave = mb_strtolower(trim($nome));

        return array_keys(array_filter($this->nominativiDiProject, fn (array $n) => $n[0] === 'nome' && $n[2] === $progetto
            && ! in_array($n[4], ['stakeholder', 'decisione', 'partecipante'], true) && ! str_starts_with($n[1], self::NOME_TOLTO) && mb_strtolower(trim($n[1])) === $chiave));
    }

    /**
     * Prima le derivate e poi le scritte in ordine di nascita, ognuna con la sua chiave d'ordine.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>>
     */
    private function listaDegliStakeholder(array $progetto): array
    {
        $voci = $this->vociDelRegistro($progetto['id'], 'stakeholder');
        ksort($voci);
        $lista = [];

        foreach ($this->stakeholderDerivati($progetto) as $id => $derivata) {
            $lista[$derivata['ordine']] = $this->formaDelloStakeholder($progetto, $id, $voci[$id] ?? null, $derivata);
        }

        foreach ($voci as $id => $voce) {
            if (! $voce['derivata']) {
                $lista["1:{$id}"] = $this->formaDelloStakeholder($progetto, $id, $voce, null);
            }
        }

        return $lista;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>|null  $voce
     * @param  array{ordine: string, nominativo_id: string, origini: list<array<string, string|null>>}|null  $derivata
     * @return array<string, mixed>
     */
    private function formaDelloStakeholder(array $progetto, string $id, ?array $voce, ?array $derivata): array
    {
        $dati = ($voce['dati'] ?? []) + ($derivata === null ? [] : self::PARTENZA_DELLA_DERIVATA);
        $nome = fn (?string $nominativo) => $this->nomeDelNominativo($nominativo, $progetto['workspace']);
        $pmp = $progetto['tipo'] === 'pmp';

        return [
            'id' => $id,
            'derivata' => $derivata !== null,
            'origini' => $derivata['origini'] ?? [],
            'nominato' => $nome($derivata['nominativo_id'] ?? $voce['nominato_id'] ?? null),
            'ruolo' => $derivata === null ? ($dati['ruolo'] ?? null) : null,
            'interesse' => $dati['interesse'],
            'influenza' => $dati['influenza'],
            'coinvolgimento' => $dati['coinvolgimento'] ?? null,
            'responsabile' => $this->responsabileDelRegistro($voce['responsabile_id'] ?? null, $progetto),
            'committente' => $dati['committente'],
            'categoria' => $pmp ? ($dati['categoria'] ?? null) : null,
            'aspettative' => $pmp ? ($dati['aspettative'] ?? null) : null,
            'creato_il' => $derivata !== null || $voce === null ? null : self::iso($voce['creata_il']),
            'aggiornato_il' => $voce === null ? null : self::iso($voce['aggiornata_il']),
        ];
    }
}
