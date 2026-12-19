<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I mercati del CRM nel backoffice finto (#5280, M1.1): `crm.mercati.elenca`, `mostra`, `crea` e `modifica`, con le regole, i pointer,
 * l'ordine e i limiti di `MercatiController` del backoffice. Un mercato ha un codice (unico nel workspace, archiviati compresi, mai
 * modificabile), il nome in tre lingue (`it` obbligatorio), i paesi ISO e una valuta fra quelle ammesse; uno solo è il predefinito, che non
 * si archivia e non si toglie da solo; al più 50 vivi. Il predefinito nasce la prima volta che il workspace usa i mercati, una volta sola
 * (il backoffice lo dà alla prima attivazione di `crm`; nel finto il CRM è sempre attivo), con la valuta del CRM del workspace.
 */
trait CrmMercati
{
    private const CRM_MERCATI_TETTO = 50;

    /** Le valute che un mercato accetta (App\Crm\Valute::AMMESSE). */
    private const CRM_MERCATI_VALUTE = ['EUR', 'MXN', 'ARS', 'COP', 'CLP', 'PEN', 'USD'];

    /** @var array<string, true> i workspace che hanno già avuto il mercato predefinito */
    private array $crmMercatiSeminati = [];

    /**
     * crm.mercati.crea (MercatiController::crea): il corpo, poi il tetto dei vivi (409 `limite_raggiunto`) e il codice unico (422
     * `duplicato` su `#/codice`). `predefinito: true` toglie il predefinito di prima.
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaMercatoCrm(Request $richiesta, array $corpo): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'crm.mercati.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'codice' => ['bail', 'required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/'],
                'nome' => ['bail', 'required', 'array'],
                'nome.it' => $this->regoleNomeMercatoCrm(true),
                'nome.en' => $this->regoleNomeMercatoCrm(false),
                'nome.es' => $this->regoleNomeMercatoCrm(false),
                'paesi' => ['sometimes', 'array', 'list', 'max:250'],
                'paesi.*' => ['bail', 'string', 'regex:/^[A-Z]{2}$/', 'distinct:strict'],
                'valuta' => ['bail', 'required', 'string', Rule::in(self::CRM_MERCATI_VALUTE)],
                'predefinito' => ['sometimes', 'boolean:strict'],
            ]);
            $this->seminaMercatiCrm($chi['workspace']);

            if (count($this->mercatiViviCrm($chi['workspace'])) >= self::CRM_MERCATI_TETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRM_MERCATI_TETTO], limite: 'mercati_per_workspace');
            }

            foreach ($this->righeCrm('mercati', $chi['workspace']) as $altro) {
                if ($altro['codice'] === $campi['codice']) {
                    throw $this->erroreCrm('codice', 'regole.mercato_codice_duplicato', Regola::DUPLICATO);
                }
            }

            $predefinito = ($campi['predefinito'] ?? false) === true;

            if ($predefinito) {
                $this->togliIlMercatoPredefinitoCrm($chi['workspace'], null);
            }

            $id = self::id();
            $ora = self::adessoCrm();
            $this->crm['mercati'][$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'codice' => $campi['codice'], 'nome_it' => $campi['nome']['it'],
                'nome_en' => $this->linguaMercatoCrm($campi['nome']['en'] ?? null), 'nome_es' => $this->linguaMercatoCrm($campi['nome']['es'] ?? null),
                'paesi' => $campi['paesi'] ?? [], 'valuta' => $campi['valuta'], 'predefinito' => $predefinito,
                'archiviata_il' => null, 'creato_il' => $ora, 'aggiornato_il' => $ora,
            ];

            return [201, ['data' => $this->voceMercatoCrm($this->crm['mercati'][$id])], ['Location' => "/v1/crm/mercati/{$id}"]];
        });
    }

    /**
     * crm.mercati.modifica (MercatiController::modifica): JSON Merge Patch di `nome` (qualunque sottoinsieme delle lingue; `null` su `en` o
     * `es` toglie la lingua), `paesi`, `valuta`, `predefinito` e `archiviato`; il `codice` è 422 `campo_vietato`. Il predefinito non si
     * archivia (422 su `#/archiviato`) e non si toglie da solo (422 su `#/predefinito`), un archiviato non lo diventa; ripristinare conta nel
     * tetto dei vivi. Una modifica che non cambia niente non tocca `aggiornato_il`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function modificaMercatoCrm(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conCrm($richiesta, ['proprietario', 'amministratore']);
        $this->seminaMercatiCrm($chi['workspace']);
        $riga = $this->rigaCrm('mercati', $chi['workspace'], $id);
        $campi = $this->modificaCrm($corpo, [
            'codice' => ['prohibited'],
            'nome' => ['filled', 'array'],
            'nome.it' => ['sometimes', 'string', 'max:60', new NomeScritto],
            'nome.en' => $this->regoleNomeMercatoCrm(false),
            'nome.es' => $this->regoleNomeMercatoCrm(false),
            'paesi' => ['filled', 'sometimes', 'array', 'list', 'max:250'],
            'paesi.*' => ['bail', 'string', 'regex:/^[A-Z]{2}$/', 'distinct:strict'],
            'valuta' => ['filled', 'string', Rule::in(self::CRM_MERCATI_VALUTE)],
            'predefinito' => ['filled', 'boolean:strict'],
            'archiviato' => ['filled', 'boolean:strict'],
        ]);
        $nuovi = [];
        $nome = $campi['nome'] ?? [];

        foreach (['it' => 'nome_it', 'en' => 'nome_en', 'es' => 'nome_es'] as $lingua => $colonna) {
            if (array_key_exists($lingua, $nome) && $this->linguaMercatoCrm($nome[$lingua]) !== $riga[$colonna]) {
                $nuovi[$colonna] = $this->linguaMercatoCrm($nome[$lingua]);
            }
        }

        foreach (['paesi', 'valuta'] as $campo) {
            if (array_key_exists($campo, $campi) && $campi[$campo] !== $riga[$campo]) {
                $nuovi[$campo] = $campi[$campo];
            }
        }

        $archiviato = $riga['archiviata_il'] !== null;

        if (array_key_exists('predefinito', $campi) && $campi['predefinito'] !== $riga['predefinito']) {
            if (! $campi['predefinito'] || $archiviato) {
                throw $this->erroreCrm('predefinito', 'regole.mercato_predefinito_fisso', Regola::VALORE_NON_AMMESSO);
            }

            $this->togliIlMercatoPredefinitoCrm($chi['workspace'], $riga['id']);
            $nuovi['predefinito'] = true;
        }

        if (array_key_exists('archiviato', $campi) && $campi['archiviato'] !== $archiviato) {
            if ($campi['archiviato']) {
                if ($riga['predefinito']) {
                    throw $this->erroreCrm('archiviato', 'regole.mercato_predefinito_fisso', Regola::VALORE_NON_AMMESSO);
                }

                $nuovi['archiviata_il'] = self::adessoCrm();
            } else {
                if (count($this->mercatiViviCrm($chi['workspace'])) >= self::CRM_MERCATI_TETTO) {
                    throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRM_MERCATI_TETTO], limite: 'mercati_per_workspace');
                }

                $nuovi['archiviata_il'] = null;
            }
        }

        // Come la valuta del workspace (M1.7): con una trattativa del mercato con un importo sopra zero, o con un prezzo vivo, la valuta non si
        // cambia e non si scrive niente (MercatiController: Mercato::haValori).
        if (array_key_exists('valuta', $nuovi) && $this->mercatoConValoriCrm($chi['workspace'], $riga['id'])) {
            throw new Problema('valuta_in_uso');
        }

        $this->salvaCrm('mercati', $riga['id'], $nuovi);

        return [200, ['data' => $this->voceMercatoCrm($this->crm['mercati'][$riga['id']])]];
    }

    /** crm.mercati.mostra: un mercato del workspace, vivo o archiviato; un altro workspace o un id che non c'è è 404. */
    private function mostraMercatoCrm(Request $richiesta, string $id): array
    {
        $chi = $this->conCrm($richiesta);
        $this->seminaMercatiCrm($chi['workspace']);

        return [200, ['data' => $this->voceMercatoCrm($this->rigaCrm('mercati', $chi['workspace'], $id))]];
    }

    /**
     * crm.mercati.elenca: in cima il predefinito, poi per codice, a cursore; senza `archiviati` (o con `false`) i vivi, con `true` gli
     * archiviati. Un cursore che questa lista non dà più (il mercato archiviato o ripristinato nel frattempo) è 422 su `#/cursore`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaMercatiCrm(Request $richiesta): array
    {
        $chi = $this->conCrm($richiesta);
        $this->seminaMercatiCrm($chi['workspace']);
        $query = $this->testi->validaQuery(self::query($richiesta), ['archiviati' => ['sometimes', 'string', Rule::in(['true', 'false'])]]);
        $archiviati = ($query['archiviati'] ?? null) === 'true';
        $righe = array_values(array_filter($this->righeCrm('mercati', $chi['workspace']), fn (array $riga) => ($riga['archiviata_il'] !== null) === $archiviati));
        $lista = 'crm.mercati.elenca'.($archiviati ? ':archiviati' : '');
        $cursore = self::query($richiesta)['cursore'] ?? null;

        if (is_string($cursore) && ($dopo = $this->leggiCursore($lista, 'id', $cursore)) !== null && ! in_array($dopo, array_column($righe, 'id'), true)) {
            throw $this->erroreCrm('cursore', 'regole.cursore', Regola::FORMATO, ['attribute' => $this->testi->nome('cursore')]);
        }

        return $this->paginaCrm($richiesta, $lista, $righe, fn (array $una, array $altra) => [! $una['predefinito'], $una['codice']] <=> [! $altra['predefinito'], $altra['codice']], fn (array $riga) => $this->voceMercatoCrm($riga));
    }

    /** @return array<string, mixed> lo schema Mercato (Forme::mercato) */
    private function voceMercatoCrm(array $riga): array
    {
        return [
            'id' => $riga['id'],
            'codice' => $riga['codice'],
            'nome' => ['it' => $riga['nome_it'], 'en' => $riga['nome_en'], 'es' => $riga['nome_es']],
            'paesi' => $riga['paesi'],
            'valuta' => $riga['valuta'],
            'predefinito' => $riga['predefinito'],
            'creato_il' => self::iso($riga['creato_il']),
            'aggiornato_il' => self::iso($riga['aggiornato_il']),
            'archiviato_il' => self::isoCrm($riga['archiviata_il']),
        ];
    }

    /** @return list<array<string, mixed>> i mercati non archiviati del workspace */
    private function mercatiViviCrm(string $workspace): array
    {
        return array_values(array_filter($this->righeCrm('mercati', $workspace), fn (array $riga) => $riga['archiviata_il'] === null));
    }

    /** @return list<mixed> le regole di un nome: `it` è obbligatorio alla creazione; `en` ed `es` si possono togliere con `null` */
    private function regoleNomeMercatoCrm(bool $obbligatorio): array
    {
        return $obbligatorio
            ? ['bail', 'required', 'string', 'max:60', new NomeScritto]
            : ['sometimes', 'nullable', 'string', 'max:60', new NomeScritto];
    }

    private function linguaMercatoCrm(mixed $nome): ?string
    {
        return is_string($nome) && $nome !== '' ? $nome : null;
    }

    /** Toglie il predefinito a chi lo ha (non a `$tranne`): uno solo per workspace. */
    private function togliIlMercatoPredefinitoCrm(string $workspace, ?string $tranne): void
    {
        foreach ($this->righeCrm('mercati', $workspace) as $altro) {
            if ($altro['predefinito'] && $altro['id'] !== $tranne) {
                $this->salvaCrm('mercati', $altro['id'], ['predefinito' => false]);
            }
        }
    }

    /** Il mercato predefinito, una volta sola per workspace e solo se non ha già un mercato (Mercati::semina): la valuta è quella del CRM. */
    private function seminaMercatiCrm(string $workspace): void
    {
        if (isset($this->crmMercatiSeminati[$workspace])) {
            return;
        }

        $this->crmMercatiSeminati[$workspace] = true;

        if ($this->righeCrm('mercati', $workspace) !== []) {
            return;
        }

        $id = self::id();
        $ora = self::adessoCrm();
        $this->crm['mercati'][$id] = [
            'id' => $id, 'workspace' => $workspace, 'codice' => 'predefinito', 'nome_it' => 'Predefinito', 'nome_en' => 'Default',
            'nome_es' => 'Predeterminado', 'paesi' => [], 'valuta' => $this->valutaCrm($workspace), 'predefinito' => true,
            'archiviata_il' => null, 'creato_il' => $ora, 'aggiornato_il' => $ora,
        ];
    }

    /** L'id del mercato predefinito del workspace (Mercati::predefinito): quello di un acquisto senza mercato e senza contatto con un mercato. */
    private function mercatoPredefinitoCrm(string $workspace): ?string
    {
        $this->seminaMercatiCrm($workspace);

        foreach ($this->righeCrm('mercati', $workspace) as $riga) {
            if ($riga['predefinito']) {
                return $riga['id'];
            }
        }

        return null;
    }

    /** Un mercato del workspace, archiviato compreso (il predefinito nasce prima, come all'attivazione del CRM). */
    private function mercatoEsisteCrm(string $workspace, string $id): bool
    {
        $this->seminaMercatiCrm($workspace);

        return $this->esisteCrm('mercati', $workspace, $id);
    }

    /** Il mercato ha una trattativa con un importo sopra zero o un prezzo vivo (Mercato::haValori). */
    private function mercatoConValoriCrm(string $workspace, string $mercato): bool
    {
        foreach ($this->crm['trattative'] as $trattativa) {
            if ($trattativa['workspace'] === $workspace && ($trattativa['mercato_id'] ?? null) === $mercato && ($trattativa['importo'] ?? 0) > 0) {
                return true;
            }
        }

        foreach ($this->crm['prezzi'] as $prezzo) {
            if ($prezzo['workspace'] === $workspace && $prezzo['mercato_id'] === $mercato && ! ($prezzo['eliminata'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    /**
     * La valuta in cui si scrive il valore di una trattativa del mercato dato (Trattative::valutaDelMercato, M1.4): quella del mercato, anche
     * archiviato; senza mercato, o con uno che non c'è o è di un altro workspace (il suo 422 lo dà la regola di `mercato_id`), quella del workspace.
     */
    private function valutaDelMercatoCrm(string $workspace, ?string $mercatoId): string
    {
        if ($mercatoId !== null) {
            $this->seminaMercatiCrm($workspace);
            $riga = $this->crm['mercati'][$mercatoId] ?? null;

            if ($riga !== null && $riga['workspace'] === $workspace) {
                return $riga['valuta'];
            }
        }

        return $this->valutaCrm($workspace);
    }

    /**
     * Le regole di `mercato_id` in un contatto, un'azienda o una trattativa (Mercati::regola): un mercato del workspace del gettone; un id
     * che non c'è e uno di un altro workspace hanno lo stesso 422 `non_trovato` su `#/mercato_id`.
     *
     * @return list<mixed>
     */
    private function regolaDelMercatoCrm(string $workspace): array
    {
        return ['bail', 'nullable', 'string', 'max:64', function (string $campo, mixed $id, Closure $fail) use ($workspace) {
            if (! $this->mercatoEsisteCrm($workspace, (string) $id)) {
                $this->rifiutaCrm($fail, $campo, Regola::NON_TROVATO, 'regole.mercato_non_esiste');
            }
        }];
    }
}
