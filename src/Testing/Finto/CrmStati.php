<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Gli stati configurabili del CRM nel backoffice finto (#4686): `crm.stati.elenca`, `crea`, `modifica` ed `elimina`, con le regole, i pointer e
 * l'ordine di `StatiController` del backoffice. Per oggetto (`persona` o `organizzazione`) e categoria: il nome `it` è unico fra i vivi dello
 * stesso oggetto (senza maiuscole né accenti), al più 50 per oggetto archiviati compresi, uno solo è il predefinito di una categoria; categoria e
 * chiave non cambiano (422 `campo_vietato`); eliminare archivia (204) e un archiviato è 404. Il finto non ha estensioni: `estensione` è sempre
 * `null`. Come per i motivi, rinumera i vivi della categoria a passo pieno invece di collocare a metà: l'ordine è lo stesso.
 */
trait CrmStati
{
    private const CRM_STATI_OGGETTI = ['persona', 'organizzazione'];

    private const CRM_STATI_CATEGORIE = ['lead', 'qualificato', 'cliente', 'perso'];

    private const CRM_STATI_TETTO = 50;

    /**
     * crm.stati.crea (StatiController::crea): in fondo alla sua categoria; il tetto di 50 per oggetto (archiviati compresi), poi il nome `it`
     * unico fra i vivi (422 `duplicato` su `#/nome/it`); `predefinito: true` toglie quello di prima nella categoria.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaStatoCrm(Request $richiesta, array $corpo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'crm.stati.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'oggetto' => ['bail', 'required', 'string', Rule::in(self::CRM_STATI_OGGETTI)],
                'nome' => ['bail', 'required', 'array'],
                'nome.it' => ['bail', 'required', 'string', 'max:60', new NomeScritto],
                'nome.en' => ['sometimes', 'nullable', 'string', 'max:60', new NomeScritto],
                'nome.es' => ['sometimes', 'nullable', 'string', 'max:60', new NomeScritto],
                'categoria' => ['bail', 'required', 'string', Rule::in(self::CRM_STATI_CATEGORIE)],
                'predefinito' => ['sometimes', 'boolean:strict'],
            ]);
            $oggetto = $campi['oggetto'];

            if (count($this->statiDiUnOggettoCrm($chi['workspace'], $oggetto)) >= self::CRM_STATI_TETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRM_STATI_TETTO], limite: 'stati_per_oggetto');
            }

            $this->statoUnicoCrm($chi['workspace'], $oggetto, $campi['nome']['it'], null);
            $predefinito = ($campi['predefinito'] ?? false) === true;

            if ($predefinito) {
                $this->togliIlPredefinitoCrm($chi['workspace'], $oggetto, $campi['categoria'], null);
            }

            $vivi = array_values(array_filter($this->statiViviCrm($chi['workspace'], $oggetto), fn (array $riga) => $riga['categoria'] === $campi['categoria']));
            $id = self::id();
            $ora = self::adessoCrm();
            $this->crm['stati'][$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'oggetto' => $oggetto, 'chiave' => $this->chiaveDelloStatoCrm($chi['workspace'], $oggetto, $campi['nome']['it']),
                'nome' => ['it' => $campi['nome']['it'], 'en' => $this->linguaDelloStatoCrm($campi['nome']['en'] ?? null), 'es' => $this->linguaDelloStatoCrm($campi['nome']['es'] ?? null)],
                'categoria' => $campi['categoria'], 'predefinito' => $predefinito,
                'posizione' => $vivi === [] ? self::CRM_PASSO : end($vivi)['posizione'] + self::CRM_PASSO,
                'archiviata_il' => null, 'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];

            return [201, ['data' => $this->voceStatoCrm($this->crm['stati'][$id])], ['Location' => "/v1/crm/stati/{$id}"]];
        });
    }

    /**
     * crm.stati.modifica (StatiController::modifica): JSON Merge Patch di `nome`, `posizione` (il posto nella categoria) e `predefinito`; `categoria` e
     * `chiave` sono 422 `campo_vietato`; uno stato archiviato o di un altro workspace è 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function modificaStatoCrm(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->rigaCrm('stati', $chi['workspace'], $id);
        $campi = $this->modificaCrm($corpo, [
            'categoria' => ['prohibited'],
            'chiave' => ['prohibited'],
            'nome' => ['filled', 'array'],
            'nome.it' => ['sometimes', 'string', 'max:60', new NomeScritto],
            'nome.en' => ['sometimes', 'nullable', 'string', 'max:60', new NomeScritto],
            'nome.es' => ['sometimes', 'nullable', 'string', 'max:60', new NomeScritto],
            'posizione' => ['filled', 'integer:strict', 'min:1'],
            'predefinito' => ['filled', 'boolean:strict'],
        ]);

        if ($riga['archiviata_il'] !== null) {
            throw new Problema('non_trovato');
        }

        $nome = $campi['nome'] ?? [];
        $nuovi = [];

        if (array_key_exists('it', $nome) && $nome['it'] !== $riga['nome']['it']) {
            $this->statoUnicoCrm($chi['workspace'], $riga['oggetto'], $nome['it'], $riga['id']);
            $nuovi['nome'] = ['it' => $nome['it']] + $riga['nome'];
        }

        foreach (['en', 'es'] as $lingua) {
            if (array_key_exists($lingua, $nome) && $this->linguaDelloStatoCrm($nome[$lingua]) !== $riga['nome'][$lingua]) {
                $nuovi['nome'] = ($nuovi['nome'] ?? $riga['nome']);
                $nuovi['nome'][$lingua] = $this->linguaDelloStatoCrm($nome[$lingua]);
            }
        }

        if (array_key_exists('predefinito', $campi) && $campi['predefinito'] !== $riga['predefinito']) {
            if ($campi['predefinito']) {
                $this->togliIlPredefinitoCrm($chi['workspace'], $riga['oggetto'], $riga['categoria'], $riga['id']);
            }

            $nuovi['predefinito'] = $campi['predefinito'];
        }

        if (array_key_exists('posizione', $campi)) {
            $altri = array_values(array_filter($this->statiViviCrm($chi['workspace'], $riga['oggetto']), fn (array $altro) => $altro['categoria'] === $riga['categoria'] && $altro['id'] !== $riga['id']));
            $posto = min($campi['posizione'], count($altri) + 1);

            if ($this->postoDelloStatoCrm($riga) !== $posto) {
                array_splice($altri, $posto - 1, 0, [$riga]);

                foreach ($altri as $i => $stato) {
                    if ($stato['id'] !== $riga['id']) {
                        $this->crm['stati'][$stato['id']]['posizione'] = self::CRM_PASSO * ($i + 1);
                    } else {
                        $nuovi['posizione'] = self::CRM_PASSO * ($i + 1);
                    }
                }
            }
        }

        $this->salvaCrm('stati', $riga['id'], $nuovi);

        return [200, ['data' => $this->voceStatoCrm($this->crm['stati'][$riga['id']])]];
    }

    /**
     * crm.stati.elimina (StatiController::elimina): archivia (204); uno archiviato o di un altro workspace è 404.
     *
     * @return array{int, null}
     */
    private function eliminaStatoCrm(Request $richiesta, string $id): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $riga = $this->rigaCrm('stati', $chi['workspace'], $id);

        if ($riga['archiviata_il'] !== null) {
            throw new Problema('non_trovato');
        }

        $this->salvaCrm('stati', $riga['id'], ['archiviata_il' => self::adessoCrm(), 'predefinito' => false]);

        return [204, null];
    }

    /**
     * crm.stati.elenca: per categoria e posto, a cursore; senza `archiviati` (o con `false`) i non archiviati, con `true` gli archiviati; `oggetto`
     * è obbligatorio. Un cursore preso con un altro oggetto o con `archiviati` diverso non vale.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaStatiCrm(Request $richiesta): array
    {
        $chi = $this->conCrm($richiesta);
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'oggetto' => ['bail', 'required', 'string', Rule::in(self::CRM_STATI_OGGETTI)],
            'archiviati' => ['sometimes', 'string', Rule::in(['true', 'false'])],
        ]);
        $archiviati = ($query['archiviati'] ?? null) === 'true';
        $righe = array_values(array_filter($this->statiDiUnOggettoCrm($chi['workspace'], $query['oggetto']), fn (array $riga) => ($riga['archiviata_il'] !== null) === $archiviati));
        $categorie = self::CRM_STATI_CATEGORIE;

        return $this->paginaCrm(
            $richiesta,
            'crm.stati.elenca:'.$query['oggetto'].($archiviati ? ':archiviati' : ''),
            $righe,
            fn (array $una, array $altra) => [array_search($una['categoria'], $categorie, true), $una['posizione'], $una['id']] <=> [array_search($altra['categoria'], $categorie, true), $altra['posizione'], $altra['id']],
            fn (array $riga) => $this->voceStatoCrm($riga),
        );
    }

    /** @return array<string, mixed> lo schema Stato (Forme::stato) */
    private function voceStatoCrm(array $riga): array
    {
        return [
            'id' => $riga['id'],
            'oggetto' => $riga['oggetto'],
            'chiave' => $riga['chiave'],
            'estensione' => null,
            'nome' => $riga['nome'],
            'categoria' => $riga['categoria'],
            'posizione' => $this->postoDelloStatoCrm($riga),
            'predefinito' => $riga['predefinito'],
            'creato_il' => self::iso($riga['creato_il']),
            'aggiornato_il' => self::iso($riga['aggiornato_il']),
            'archiviato_il' => self::isoCrm($riga['archiviata_il']),
        ];
    }

    /** @return list<array<string, mixed>> gli stati di un oggetto del workspace, archiviati compresi */
    private function statiDiUnOggettoCrm(string $workspace, string $oggetto): array
    {
        return array_values(array_filter($this->righeCrm('stati', $workspace), fn (array $riga) => $riga['oggetto'] === $oggetto));
    }

    /** @return list<array<string, mixed>> i non archiviati di un oggetto, per posizione */
    private function statiViviCrm(string $workspace, string $oggetto): array
    {
        $vivi = array_values(array_filter($this->statiDiUnOggettoCrm($workspace, $oggetto), fn (array $riga) => $riga['archiviata_il'] === null));
        usort($vivi, fn (array $una, array $altra) => [$una['posizione'], $una['id']] <=> [$altra['posizione'], $altra['id']]);

        return $vivi;
    }

    /** Il posto da 1 di uno stato nella sua categoria, fra i vivi che lo precedono (per un archiviato conta chi sta davanti). */
    private function postoDelloStatoCrm(array $riga): int
    {
        $davanti = array_filter(
            $this->statiViviCrm($riga['workspace'], $riga['oggetto']),
            fn (array $altro) => $altro['categoria'] === $riga['categoria'] && $altro['id'] !== $riga['id']
                && ([$altro['posizione'], $altro['id']] <=> [$riga['posizione'], $riga['id']]) < 0,
        );

        return count($davanti) + 1;
    }

    private function statoUnicoCrm(string $workspace, string $oggetto, string $nome, ?string $tranne): void
    {
        foreach ($this->statiViviCrm($workspace, $oggetto) as $altro) {
            if ($altro['id'] !== $tranne && self::nomeSimileCrm($altro['nome']['it'], null) === self::nomeSimileCrm($nome, null)) {
                throw $this->erroreCrm('nome.it', 'regole.stato_duplicato', Regola::DUPLICATO);
            }
        }
    }

    private function togliIlPredefinitoCrm(string $workspace, string $oggetto, string $categoria, ?string $tranne): void
    {
        foreach ($this->statiViviCrm($workspace, $oggetto) as $altro) {
            if ($altro['categoria'] === $categoria && $altro['id'] !== $tranne && $altro['predefinito']) {
                $this->salvaCrm('stati', $altro['id'], ['predefinito' => false]);
            }
        }
    }

    /** La chiave nata dal nome `it` (minuscole, senza accenti, `_`, al più 40 caratteri), con `_2`, `_3` se c'è già nell'oggetto, archiviati compresi. */
    private function chiaveDelloStatoCrm(string $workspace, string $oggetto, string $nome): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($nome))), '_');
        $base = $base === '' ? 'stato' : substr($base, 0, 40);
        $prese = array_column($this->statiDiUnOggettoCrm($workspace, $oggetto), 'chiave');
        $chiave = $base;

        for ($n = 2; in_array($chiave, $prese, true); $n++) {
            $chiave = substr($base, 0, 40 - strlen("_{$n}"))."_{$n}";
        }

        return $chiave;
    }

    private function linguaDelloStatoCrm(mixed $nome): ?string
    {
        return is_string($nome) && $nome !== '' ? $nome : null;
    }
}
