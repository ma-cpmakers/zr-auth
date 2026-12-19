<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * I prezzi per mercato delle voci del catalogo nel backoffice finto (#5299, CRM Mercati M2b): `crm.catalogo.prezzi.elenca`, `crea`, `modifica` e
 * `elimina`, con le regole, i pointer e i limiti di `PrezziDelCatalogoController` del backoffice. Un prezzo è un importo intero in unità minori
 * della valuta del suo mercato (mai convertito, la valuta non si scrive), uno solo per voce e mercato (409 `prezzo_esistente` con `prezzo_id`).
 * Li leggono tutti i ruoli, li scrivono il proprietario e l'amministratore. Ogni scrittura è anche una modifica della voce: il suo `aggiornata_il`
 * cambia (e con lui l'ETag) e la cronologia ha una riga `modificata` col solo campo `prezzi`. Toglierlo lo toglie dalla voce, che da lì lo dà 404.
 */
trait CrmPrezzi
{
    /** Il tetto di un importo (PrezzoDiMercato::TETTO). */
    private const CRM_PREZZI_TETTO = 1000000000000;

    /**
     * crm.catalogo.prezzi.elenca: i prezzi vivi della voce, in una risposta sola, per creazione e id. Una voce di un altro workspace è 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaPrezziCrm(Request $richiesta, string $voce): array
    {
        $chi = $this->conCrm($richiesta);
        $riga = $this->rigaCrm('catalogo', $chi['workspace'], $voce);

        return [200, ['data' => $this->prezziDellaVoceCrm($riga['id'])]];
    }

    /**
     * crm.catalogo.prezzi.crea: `mercato_id` (un mercato del workspace, anche archiviato, o 422 `non_trovato`), `importo` (intero da 0 al tetto) e
     * `imposte_incluse` (booleano), tutti obbligatori; un campo che qui non c'è (la `valuta`) è 422. Un prezzo già vivo per quel mercato è 409
     * `prezzo_esistente` con `prezzo_id`.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaPrezzoCrm(Request $richiesta, array $corpo, string $voce): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->rigaCrm('catalogo', $chi['workspace'], $voce);

        return $this->conIdempotenza($richiesta, 'crm.catalogo.prezzi.crea', $chi, $corpo, function () use ($chi, $corpo, $riga) {
            $campi = $this->testi->validaCorpo($corpo, [
                'mercato_id' => ['required', ...$this->regolaDelMercatoCrm($chi['workspace'])],
                'importo' => $this->regoleImportoPrezzoCrm('required'),
                'imposte_incluse' => ['bail', 'required', 'boolean:strict'],
            ]);
            $mercato = strtolower((string) $campi['mercato_id']);

            foreach ($this->righeCrm('prezzi', $chi['workspace']) as $altro) {
                if ($altro['voce_id'] === $riga['id'] && $altro['mercato_id'] === $mercato) {
                    throw new Problema('prezzo_esistente', estensioni: ['prezzo_id' => $altro['id']]);
                }
            }

            $id = self::id();
            $ora = self::adessoCrm();
            $this->crm['prezzi'][$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'voce_id' => $riga['id'], 'mercato_id' => $mercato, 'importo' => $campi['importo'],
                'imposte_incluse' => $campi['imposte_incluse'], 'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];
            $this->toccaLaVoceCrm($riga['id'], $chi['persona']);

            return [201, ['data' => $this->vocePrezzoCrm($this->crm['prezzi'][$id])], ['Location' => "/v1/crm/catalogo/{$riga['id']}/prezzi/{$id}"]];
        });
    }

    /**
     * crm.catalogo.prezzi.modifica: JSON Merge Patch di `importo` e `imposte_incluse`; il mercato e la valuta non si cambiano (campi estranei, 422).
     * Una modifica che non cambia niente risponde 200 e non tocca né il prezzo né la voce. Un prezzo di un'altra voce è 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function modificaPrezzoCrm(Request $richiesta, array $corpo, string $voce, string $id): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->rigaCrm('catalogo', $chi['workspace'], $voce);
        $prezzo = $this->prezzoDellaVoceCrm($chi['workspace'], $riga['id'], $id);
        $campi = $this->modificaCrm($corpo, ['importo' => $this->regoleImportoPrezzoCrm('filled'), 'imposte_incluse' => ['bail', 'filled', 'boolean:strict']]);

        if ($this->salvaCrm('prezzi', $prezzo['id'], $campi)) {
            $this->toccaLaVoceCrm($riga['id'], $chi['persona']);
        }

        return [200, ['data' => $this->vocePrezzoCrm($this->crm['prezzi'][$prezzo['id']])]];
    }

    /**
     * crm.catalogo.prezzi.elimina: toglie il prezzo (da lì è 404) e risponde 204; per quel mercato la voce torna senza prezzo.
     *
     * @return array{int, null}
     */
    private function eliminaPrezzoCrm(Request $richiesta, string $voce, string $id): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->rigaCrm('catalogo', $chi['workspace'], $voce);
        $prezzo = $this->prezzoDellaVoceCrm($chi['workspace'], $riga['id'], $id);
        $this->crm['prezzi'][$prezzo['id']]['eliminata'] = true;
        $this->toccaLaVoceCrm($riga['id'], $chi['persona']);

        return [204, null];
    }

    /**
     * I prezzi vivi di una voce nella forma dell'API (Forme::prezzoDiMercato), per creazione e id: una voce senza prezzi ha una lista vuota.
     *
     * @return list<array<string, mixed>>
     */
    private function prezziDellaVoceCrm(string $voce): array
    {
        $righe = array_values(array_filter($this->crm['prezzi'], fn (array $riga) => $riga['voce_id'] === $voce && ! ($riga['eliminata'] ?? false)));
        usort($righe, fn (array $una, array $altra) => [$una['creato_il']->format('Y-m-d H:i:s.u'), $una['id']] <=> [$altra['creato_il']->format('Y-m-d H:i:s.u'), $altra['id']]);

        return array_map(fn (array $riga) => $this->vocePrezzoCrm($riga), $righe);
    }

    /**
     * Il prezzo di un mercato fra quelli di una voce, o null: per un mercato senza prezzo la voce non ripiega mai sul prezzo base.
     *
     * @return array{importo: int, valuta: string, imposte_incluse: bool}|null
     */
    private function prezzoDelMercatoCrm(string $voce, string $mercato): ?array
    {
        foreach ($this->prezziDellaVoceCrm($voce) as $prezzo) {
            if ($prezzo['mercato_id'] === $mercato) {
                return ['importo' => $prezzo['importo'], 'valuta' => $prezzo['valuta'], 'imposte_incluse' => $prezzo['imposte_incluse']];
            }
        }

        return null;
    }

    /**
     * Il `mercato_id` della query di una lettura (`crm.catalogo.mostra`): l'id in minuscolo di un mercato del workspace, o null senza parametro.
     * Uno che non c'è, di un altro workspace o che non è un testo è 422 `non_trovato` su `#/mercato_id`.
     */
    private function mercatoDellaQueryCrm(Request $richiesta, string $workspace): ?string
    {
        $id = self::query($richiesta)['mercato_id'] ?? null;

        if ($id === null) {
            return null;
        }

        if (! is_string($id) || strlen($id) > 64 || ! $this->mercatoEsisteCrm($workspace, $id)) {
            throw $this->erroreCrm('mercato_id', 'regole.mercato_non_esiste', Regola::NON_TROVATO);
        }

        return strtolower($id);
    }

    /** @return array<string, mixed> lo schema PrezzoDiMercato (Forme::prezzoDiMercato) */
    private function vocePrezzoCrm(array $riga): array
    {
        return [
            'id' => $riga['id'],
            'mercato_id' => $riga['mercato_id'],
            'importo' => $riga['importo'],
            'valuta' => $this->crm['mercati'][$riga['mercato_id']]['valuta'] ?? '',
            'imposte_incluse' => $riga['imposte_incluse'],
            'creato_il' => self::iso($riga['creato_il']),
            'aggiornato_il' => self::iso($riga['aggiornato_il']),
        ];
    }

    /** @return array<string, mixed> un prezzo vivo di quella voce; di un'altra voce, già tolto o che non c'è è 404 */
    private function prezzoDellaVoceCrm(string $workspace, string $voce, string $id): array
    {
        $riga = $this->rigaCrm('prezzi', $workspace, $id);

        return $riga['voce_id'] === $voce ? $riga : throw new Problema('non_trovato');
    }

    /** @return list<mixed> */
    private function regoleImportoPrezzoCrm(string $presenza): array
    {
        return ['bail', $presenza, 'integer:strict', 'min:0', 'max:'.self::CRM_PREZZI_TETTO];
    }

    /** La voce cambia con i suoi prezzi: `aggiornata_il` nuovo (e con lui l'ETag) e una riga `modificata` col solo nome `prezzi`. */
    private function toccaLaVoceCrm(string $voce, ?string $persona): void
    {
        $this->crm['catalogo'][$voce]['aggiornata_il'] = self::dopoCrm($this->crm['catalogo'][$voce]['aggiornata_il']);
        $this->cambioCrm('catalogo', $voce, $persona, 'modificata', [['campo' => 'prezzi']]);
    }
}
