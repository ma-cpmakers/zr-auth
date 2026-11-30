<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I prodotti di PRINCE2 (#4609, zr-project R-29): `project.progetti.prodotti.{elenca,crea,modifica,elimina}`, come
 * ProdottiController e App\Project\Prodotti del backoffice. Sono righe del metodo con la tabella `prodotti`.
 */
trait ProjectProdotti
{
    private const STATI_DEL_PRODOTTO = ['descrizione_da_approvare', 'descrizione_approvata', 'in_lavorazione', 'consegnato', 'accettato'];

    private const PARTI_DEI_PRODOTTI_PER_PROGETTO = 5000;

    private const PARTENZE_DEL_PRODOTTO = [
        'scopo' => null, 'derivazione' => null, 'criteri_qualita' => null, 'stato' => 'descrizione_da_approvare', 'versione' => null,
    ];

    /** @return array{int, array<string, mixed>} */
    private function elencaProdotti(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoCoiProdotti($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);

        if ($accesso === 'membro') {
            throw new Problema('permesso_negato');
        }

        return $this->pagina($richiesta, "project.progetti.prodotti.elenca:{$suo['id']}", 'id',
            fn () => array_values(array_map(fn (array $riga) => $this->formaDelProdotto($suo, $riga, $accesso), $this->righeDellaTabella($suo['id'], 'prodotti'))),
            fn (array $riga) => [$riga['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaProdotto(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        // Anche la ripetizione di una crea vuole chi gestisce.
        $this->soloChiGestisceIlProgetto($this->progettoCoiProdotti($chi['workspace'], $progetto), $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.prodotti.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoCoiProdotti($chi['workspace'], $progetto);
            $campi = $this->testi->validaCorpo($corpo, self::regoleDelProdotto(true));
            $vivi = $this->righeDellaTabella($suo['id'], 'prodotti');

            if (count($vivi) >= self::RIGHE_PER_TABELLA_DEL_METODO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_TABELLA_DEL_METODO], limite: 'righe_per_tabella_del_metodo');
            }

            $riga = self::rigaVuotaDelMetodo($suo['id'], 'prodotti', self::id());
            $riga['dati'] = ['nome' => $campi['nome']] + self::PARTENZE_DEL_PRODOTTO + ['composizione' => []];
            $riga['creata_il'] = $riga['aggiornata_il'] = now()->toImmutable()->startOfMillisecond();
            [$riga, $legati] = $this->applicaAlProdotto($suo, $vivi, $riga, $campi, true);
            $this->righeDelMetodo[$riga['id']] = $riga;
            $nata = ['cosa' => 'metodo', 'riga_id' => $riga['id'], 'azione' => 'nata', 'valori' => self::fotoDelMetodo($riga)];
            $header = $this->ricordaScritturaDiRegistro($suo, $chi, [$nata, ...$this->salvaILegati($legati)]);

            return [201, ['data' => $this->formaDelProdotto($suo, $riga, 'gestisce')],
                ['Location' => "/v1/project/progetti/{$suo['id']}/prodotti/{$riga['id']}", ...$header]];
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaProdotto(Request $richiesta, array $corpo, string $progetto, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoCoiProdotti($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, self::regoleDelProdotto(false));
        $vivi = $this->righeDellaTabella($suo['id'], 'prodotti');
        $riga = $vivi[strtolower($id)] ?? throw new Problema('non_trovato');
        $prima = self::fotoDelMetodo($riga);
        [$riga, $legati] = $this->applicaAlProdotto($suo, $vivi, $riga, $campi, false);

        $cambi = $this->cambiDellaRiga($riga, $prima);
        $suoi = $cambi === [] ? [] : [$cambi];
        $cambiati = [...$suoi, ...$this->salvaILegati($legati)];
        $header = $cambiati === [] ? [] : $this->ricordaScritturaDiRegistro($suo, $chi, $cambiati);

        return [200, ['data' => $this->formaDelProdotto($suo, $this->righeDelMetodo[$riga['id']], 'gestisce')], $header];
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaProdotto(Request $richiesta, string $progetto, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoCoiProdotti($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $riga = $this->righeDellaTabella($suo['id'], 'prodotti')[strtolower($id)] ?? throw new Problema('non_trovato');
        $this->righeDelMetodo[$riga['id']]['archiviata'] = true;

        return [204, null, $this->ricordaScritturaDiRegistro($suo, $chi, [['cosa' => 'metodo', 'riga_id' => $riga['id'], 'azione' => 'tolta']])];
    }

    /** @return array<string, mixed> */
    private function progettoCoiProdotti(string $workspace, string $id): array
    {
        $progetto = $this->progettoDelWorkspace($workspace, $id);

        return $progetto['tipo'] === 'prince2' ? $progetto : throw new Problema('non_trovato');
    }

    /** @return array<string, list<mixed>> */
    private static function regoleDelProdotto(bool $nuova): array
    {
        $testo = fn (int $massimo) => ['bail', 'sometimes', 'nullable', 'string', 'max:'.$massimo];

        return [
            'nome' => ['bail', ...($nuova ? [] : ['sometimes']), 'required', 'string', 'max:200', new NomeScritto],
            'scopo' => $testo(2000),
            'derivazione' => $testo(2000),
            'criteri_qualita' => $testo(2000),
            'versione' => $testo(50),
            'stato' => ['bail', 'sometimes', 'required', 'string', Rule::in(self::STATI_DEL_PRODOTTO)],
            'composizione' => ['bail', 'sometimes', 'present', 'array', 'list', 'max:100'],
            'composizione.*' => ['bail', 'array'],
            'composizione.*.prodotto_id' => ['bail', 'nullable', 'string', 'max:64'],
            'composizione.*.nome' => ['bail', 'nullable', 'string', 'max:200', new NomeScritto],
            'responsabile' => ['bail', 'sometimes', 'nullable', 'array'],
            'responsabile.utente_id' => ['bail', 'nullable', 'string', 'max:64'],
            'responsabile.risorsa_id' => ['bail', 'nullable', 'string', 'max:64'],
        ];
    }

    /** @param array<string, array<string, mixed>> $vivi  come saranno */
    private static function entroLeParti(array $vivi): void
    {
        if (array_sum(array_map(fn (array $riga) => count($riga['dati']['composizione']), $vivi)) > self::PARTI_DEI_PRODOTTI_PER_PROGETTO) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::PARTI_DEI_PRODOTTI_PER_PROGETTO], limite: 'parti_dei_prodotti_per_progetto');
        }
    }

    private static function chiaveDelProdotto(string $nome): string
    {
        return mb_strtolower(trim($nome));
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, array<string, mixed>>  $vivi  per id
     * @param  array<string, mixed>  $riga
     * @param  array<string, mixed>  $campi
     * @return array{array<string, mixed>, list<array<string, mixed>>} la riga e gli altri da salvare
     */
    private function applicaAlProdotto(array $progetto, array $vivi, array $riga, array $campi, bool $nuova): array
    {
        $nomeDiPrima = $nuova ? null : $riga['dati']['nome'];
        $riga['dati'] = array_replace($riga['dati'], array_intersect_key($campi, ['nome' => 0] + self::PARTENZE_DEL_PRODOTTO));

        if (self::nomeDiProdottoPreso($vivi, $riga['dati']['nome'], $riga['id'])) {
            throw $this->erroreCrm('nome', 'regole.prodotto_doppio', 'duplicato', ['attribute' => 'nome']);
        }

        $vivi[$riga['id']] = $riga;

        if (array_key_exists('composizione', $campi)) {
            $riga['dati']['composizione'] = $this->partiDelProdotto($vivi, $campi['composizione']);
            $vivi[$riga['id']] = $riga;
            self::entroLeParti($vivi);
        }

        if (self::cicloDiProdotti($vivi)) {
            throw $this->erroreCrm('composizione', 'regole.composizione_in_giro', 'valore_non_ammesso', ['attribute' => 'composizione']);
        }

        if (array_key_exists('responsabile', $campi)) {
            $riga['responsabile_id'] = $campi['responsabile'] === null ? null : $this->personaDelRegistro($progetto, $riga, 'responsabile', $campi['responsabile']);
            $vivi[$riga['id']] = $riga;
        }

        if (! $nuova && self::chiaveDelProdotto($riga['dati']['nome']) === self::chiaveDelProdotto((string) $nomeDiPrima)) {
            return [$riga, []];
        }

        [$vivi, $legati] = $this->legaIProdotti($progetto['id'], $vivi, [self::chiaveDelProdotto($riga['dati']['nome']) => $riga['id']]);

        if (self::cicloDiProdotti($vivi)) {
            throw $this->erroreCrm('nome', 'regole.composizione_in_giro', 'valore_non_ammesso', ['attribute' => 'nome']);
        }

        return [$riga, $legati];
    }

    /**
     * @param  array<string, array<string, mixed>>  $vivi
     * @param  list<array<string, string|null>>  $parti
     * @return list<array{prodotto_id: string|null, nome: string|null}>
     */
    private function partiDelProdotto(array $vivi, array $parti): array
    {
        $perNome = [];

        foreach ($vivi as $id => $altro) {
            $perNome[self::chiaveDelProdotto($altro['dati']['nome'])] = (string) $id;
        }

        $tenute = [];

        foreach ($parti as $indice => $parte) {
            $id = $parte['prodotto_id'] ?? null;
            $nome = $parte['nome'] ?? null;

            if (($id === null) === ($nome === null)) {
                $dove = "composizione.{$indice}";

                throw $this->erroreCrm($dove, 'regole.parte_della_composizione', 'valore_non_ammesso', ['attribute' => $dove]);
            }

            if ($id !== null) {
                $id = strtolower($id);

                if (! isset($vivi[$id])) {
                    $dove = "composizione.{$indice}.prodotto_id";

                    throw $this->erroreCrm($dove, 'regole.prodotto_del_progetto', 'non_trovato', ['attribute' => $dove]);
                }

                $tenute[] = ['prodotto_id' => $id, 'nome' => null];

                continue;
            }

            $legato = $perNome[self::chiaveDelProdotto($nome)] ?? null;
            $tenute[] = $legato === null ? ['prodotto_id' => null, 'nome' => $nome] : ['prodotto_id' => $legato, 'nome' => null];
        }

        return $tenute;
    }

    /**
     * @param  array{prodotto_id: string|null, nome: string|null}  $parte
     * @return array{prodotto_id: string|null, nome: string}
     */
    private function parteDelProdotto(string $progetto, array $parte): array
    {
        $id = $parte['prodotto_id'];

        if ($id === null) {
            return ['prodotto_id' => null, 'nome' => (string) $parte['nome']];
        }

        $altro = $this->righeDelMetodo[$id] ?? null;
        $suo = $altro !== null && $altro['progetto'] === $progetto;

        return ['prodotto_id' => $suo && ! $altro['archiviata'] ? $id : null, 'nome' => $suo ? $altro['dati']['nome'] : ''];
    }

    /**
     * Lega le parti scritte per nome ai prodotti di `perNome`, le proprie comprese: lì il legame è un giro.
     *
     * @param  array<string, array<string, mixed>>  $vivi
     * @param  array<array-key, string>  $perNome  l'id del prodotto per la chiave del suo nome
     * @return array{array<string, array<string, mixed>>, list<array<string, mixed>>} i vivi come diventano e i cambiati
     */
    private function legaIProdotti(string $progetto, array $vivi, array $perNome): array
    {
        $cambiati = [];

        foreach ($vivi as $altroId => $altro) {
            $parti = array_map(function (array $parte) use ($progetto, $perNome) {
                $letta = $this->parteDelProdotto($progetto, $parte);
                $id = $letta['prodotto_id'] === null ? ($perNome[self::chiaveDelProdotto($letta['nome'])] ?? null) : null;

                return $id === null ? $parte : ['prodotto_id' => $id, 'nome' => null];
            }, $altro['dati']['composizione']);

            if ($parti !== $altro['dati']['composizione']) {
                $altro['dati']['composizione'] = $parti;
                $vivi[$altroId] = $cambiati[] = $altro;
            }
        }

        return [$vivi, $cambiati];
    }

    /** @param array<string, array<string, mixed>> $vivi */
    private static function cicloDiProdotti(array $vivi): bool
    {
        $stato = [];
        $visita = function (string $id) use (&$visita, &$stato, $vivi): bool {
            if (isset($stato[$id])) {
                return $stato[$id] === 'aperto';
            }

            $stato[$id] = 'aperto';

            foreach ($vivi[$id]['dati']['composizione'] as $parte) {
                if ($parte['prodotto_id'] !== null && isset($vivi[$parte['prodotto_id']]) && $visita($parte['prodotto_id'])) {
                    return true;
                }
            }

            $stato[$id] = 'chiuso';

            return false;
        };

        foreach (array_keys($vivi) as $id) {
            if ($visita((string) $id)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, array<string, mixed>> $vivi */
    private static function nomeDiProdottoPreso(array $vivi, string $nome, string $tranne): bool
    {
        foreach ($vivi as $id => $altro) {
            if ((string) $id !== $tranne && self::chiaveDelProdotto($altro['dati']['nome']) === self::chiaveDelProdotto($nome)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $righe  gli altri come diventano
     * @return list<array<string, mixed>> i cambi per l'Annulla
     */
    private function salvaILegati(array $righe): array
    {
        return array_map(fn (array $riga) => $this->cambiDellaRiga($riga, self::fotoDelMetodo($this->righeDelMetodo[$riga['id']])), $righe);
    }

    /**
     * Dopo l'annullamento i prodotti passano le regole di una scrittura nuova.
     *
     * @param  list<string>  $nati
     */
    private function prodottiInRegola(string $progetto, array $nati): void
    {
        $vivi = $this->righeDellaTabella($progetto, 'prodotti');

        foreach ($this->vociDelRegistro($progetto, 'qualita') as $voce) {
            if (in_array($voce['dati']['prodotto_id'] ?? null, $nati, true)) {
                throw new Problema('modificato_dopo');
            }
        }

        $perNome = [];

        foreach ($vivi as $id => $riga) {
            if (self::nomeDiProdottoPreso($vivi, $riga['dati']['nome'], (string) $id)) {
                throw new Problema('modificato_dopo');
            }

            foreach (array_column($riga['dati']['composizione'], 'prodotto_id') as $parte) {
                if (in_array($parte, $nati, true)) {
                    throw new Problema('modificato_dopo');
                }
            }

            $perNome[self::chiaveDelProdotto($riga['dati']['nome'])] = (string) $id;
        }

        self::entroLeParti($vivi);
        [$vivi, $legati] = $this->legaIProdotti($progetto, $vivi, $perNome);

        if (self::cicloDiProdotti($vivi)) {
            throw new Problema('modificato_dopo');
        }

        foreach ($legati as $altro) {
            $this->righeDelMetodo[$altro['id']] = ['aggiornata_il' => now()->toImmutable()->startOfMillisecond()] + $altro;
        }
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $riga
     * @return array<string, mixed>
     */
    private function formaDelProdotto(array $progetto, array $riga, string $accesso): array
    {
        $registro = $accesso === 'gestisce';
        $dati = $riga['dati'];

        return [
            'id' => $riga['id'],
            'nome' => $dati['nome'],
            'scopo' => $dati['scopo'],
            'composizione' => array_map(fn (array $parte) => $this->parteDelProdotto($progetto['id'], $parte), $dati['composizione']),
            'derivazione' => $dati['derivazione'],
            'criteri_qualita' => $dati['criteri_qualita'],
            'stato' => $registro ? $dati['stato'] : null,
            'responsabile' => $registro ? $this->nomeDelNominativo($riga['responsabile_id'], $progetto['workspace']) : null,
            'versione' => $registro ? $dati['versione'] : null,
            'creato_il' => self::iso($riga['creata_il']),
            'aggiornato_il' => self::iso($riga['aggiornata_il']),
        ];
    }
}
