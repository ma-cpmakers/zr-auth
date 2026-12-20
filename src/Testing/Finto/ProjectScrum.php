<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I metodi di Scrum del backoffice finto (#4580, zr-project R-32): project.progetti.scrum.* e project.progetti.dod.*. Su un progetto
 * di un altro tipo sono 404; piano, risorse e calendario di un progetto Scrum anche. I dati stanno nel progetto: `scrum` (i soli
 * cambiati), `goal_precedenti` e `dod`.
 */
trait ProjectScrum
{
    private const RESPONSABILITA_DI_SCRUM = ['product_owner', 'scrum_master', 'developer'];

    /** Le responsabilità di chi cambia la scala di stima: ne basta una. */
    private const PER_LA_SCALA = ['developer', 'scrum_master'];

    /** I campi del piano: di un progetto Scrum non si scrivono e valgono `null`, salvo `attivita_totali`, che conta le sue voci. `avvio_chiuso_il` no: la procedura di avvio c'è anche in Scrum. */
    private const CAMPI_DEL_PIANO = [
        'obiettivo', 'perche', 'inizio', 'fine_desiderata', 'budget_massimo', 'valuta', 'decide', 'attivita_totali',
        'versione_piano', 'fine_prevista', 'avanzamento', 'fase_corrente', 'chiusure', 'stato_piano', 'piano_iniziale_in_vigore',
        'slittamento', 'posso_decidere', 'richieste_da_decidere', 'delega', 'paese', 'indici_accesi', 'spi', 'cpi',
    ];

    private const SCRUM_DI_PARTENZA = [
        'durata_sprint' => null, 'goal_testo' => null, 'goal_stato' => null, 'scala_tipo' => 'punti', 'scala_nome' => null,
        'obiettivo_richiesto' => true, 'ordine_solo_po' => false, 'dod_richiesta' => true, 'stima_solo_developer' => false,
    ];

    private const REGOLE_DI_SCRUM = ['obiettivo_richiesto', 'ordine_solo_po', 'dod_richiesta', 'stima_solo_developer'];

    private const CRITERI_DELLA_DOD = 20;

    private const PRECEDENTI_DEL_GOAL = 50;

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function mostraScrum(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);

        return self::rispostaDelloScrum($this->progettoScrum($chi['workspace'], $progetto));
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaScrum(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $se = $this->ifMatchDelPiano($richiesta);
        $campi = $this->modificaCrm($corpo, [
            'durata_sprint' => ['bail', 'nullable', 'integer:strict', 'between:1,4'],
            'product_goal' => ['bail', 'filled', 'array'],
            'product_goal.testo' => ['bail', 'filled', 'string', 'max:2000'],
            'product_goal.stato' => ['bail', 'filled', 'string', Rule::in(['in_corso', 'raggiunto', 'abbandonato'])],
            'scala' => ['bail', 'filled', 'array'],
            'scala.tipo' => ['bail', 'filled', 'string', Rule::in(['punti', 'taglie', 'propria'])],
            'scala.nome' => ['bail', 'nullable', 'string', 'max:40', new NomeScritto],
            'regole' => ['bail', 'filled', 'array'],
            ...array_fill_keys(array_map(fn (string $regola) => "regole.{$regola}", self::REGOLE_DI_SCRUM), ['filled', 'boolean:strict']),
        ]);

        if ($se !== null && ! self::trovaEtagCrm($se, self::etagDelloScrum(self::formaDelloScrum($suo)), false)) {
            throw new Problema('precondizione_fallita');
        }

        $prima = $suo['scrum'] ?? self::SCRUM_DI_PARTENZA;
        $dopo = $prima;

        if (array_key_exists('durata_sprint', $campi)) {
            $dopo['durata_sprint'] = $campi['durata_sprint'];
        }

        $dopo = [...$dopo, ...($campi['regole'] ?? [])];
        $dopo = $this->colProductGoal($dopo, $campi['product_goal'] ?? []);
        $dopo = $this->conLaScala($dopo, $campi['scala'] ?? []);

        if ($dopo === $prima) {
            return self::rispostaDelloScrum($suo);
        }

        if ([$dopo['scala_tipo'], $dopo['scala_nome']] !== [$prima['scala_tipo'], $prima['scala_nome']]
            && array_intersect(self::funzioniNelProgetto($suo, $chi['persona']), self::PER_LA_SCALA) === []) {
            throw new Problema('responsabilita_richiesta', estensioni: ['responsabilita' => self::PER_LA_SCALA]);
        }

        $ora = now()->toImmutable()->startOfMillisecond();

        if ($prima['goal_testo'] !== null && $dopo['goal_testo'] !== $prima['goal_testo']) {
            array_unshift($suo['goal_precedenti'], ['testo' => $prima['goal_testo'], 'stato' => $prima['goal_stato'], 'sostituito_il' => self::iso($ora)]);
        }

        $suo['scrum'] = $dopo;
        $suo['aggiornato_il'] = $ora;
        $this->salvaProgetto($suo, $chi);

        return self::rispostaDelloScrum($suo);
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaDod(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $posizione = fn (int $posto, string $id) => [sprintf('%05d', $posto), $id];

        return $this->pagina($richiesta, 'project.progetti.dod.elenca:'.$suo['id'], 'id',
            fn () => self::criteriInOrdine($suo['dod']),
            fn (array $voce) => $posizione($voce['posizione'], $voce['id']),
            // Il cursore di un criterio che non c'è più non vale.
            fn (string $id) => isset($suo['dod'][$id]) ? $posizione($suo['dod'][$id]['posizione'], $id) : null);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaCriterio(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoScrum($chi['workspace'], $progetto);

        [$stato, $dati, $intestazioni] = $this->conIdempotenza($richiesta, 'project.progetti.dod.crea', $chi, $corpo, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $campi = $this->testi->validaCorpo($corpo, [
                'testo' => ['bail', 'required', 'string', 'max:300', new NomeScritto],
                'prima_di_id' => ['bail', 'nullable', 'string', 'max:64'],
            ]);
            $criteri = self::criteriInOrdine($suo['dod']);

            if (count($criteri) >= self::CRITERI_DELLA_DOD) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CRITERI_DELLA_DOD], limite: 'criteri_della_dod');
            }

            $posto = $this->postoDelCriterio($criteri, $campi['prima_di_id'] ?? null);
            $id = self::id();
            array_splice($criteri, $posto, 0, [['id' => $id, 'testo' => $campi['testo'], 'posizione' => 0]]);
            $suo = $this->salvaLaDod($suo, $criteri, $chi);

            return [201, ['data' => $suo['dod'][$id]], ['Location' => "/v1/project/progetti/{$suo['id']}/dod/{$id}"]];
        });

        // Chi ripete la creazione rilegge il criterio com'è adesso, e 404 se non c'è più.
        $criterio = $this->progettoScrum($chi['workspace'], $progetto)['dod'][$dati['data']['id']] ?? throw new Problema('non_trovato');

        return [$stato, ['data' => $criterio], $intestazioni];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaCriterio(Request $richiesta, array $corpo, string $progetto, string $criterio): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->modificaCrm($corpo, [
            'testo' => ['bail', 'filled', 'string', 'max:300', new NomeScritto],
            'prima_di_id' => ['bail', 'nullable', 'string', 'max:64'],
        ]);
        $voce = $suo['dod'][strtolower($criterio)] ?? throw new Problema('non_trovato');
        $voce['testo'] = $campi['testo'] ?? $voce['testo'];
        $criteri = self::criteriInOrdine($suo['dod']);
        $posto = (int) array_search($voce['id'], array_column($criteri, 'id'), true);
        array_splice($criteri, $posto, 1);

        if (array_key_exists('prima_di_id', $campi)) {
            $posto = $this->postoDelCriterio($criteri, $campi['prima_di_id']);
        }

        array_splice($criteri, $posto, 0, [$voce]);

        if (self::numerati($criteri) !== $suo['dod']) {
            $suo = $this->salvaLaDod($suo, $criteri, $chi);
        }

        return [200, ['data' => $suo['dod'][$voce['id']]]];
    }

    /** @return array{int, null} */
    private function eliminaCriterio(Request $richiesta, string $progetto, string $criterio): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $voce = $suo['dod'][strtolower($criterio)] ?? throw new Problema('non_trovato');
        $this->salvaLaDod($suo, array_values(array_filter(self::criteriInOrdine($suo['dod']), fn (array $c) => $c['id'] !== $voce['id'])), $chi);

        return [204, null];
    }

    /** @return array<string, mixed> un progetto Scrum del workspace: di un altro tipo è 404 */
    private function progettoScrum(string $workspace, string $id): array
    {
        $progetto = $this->progettoDelWorkspace($workspace, $id);

        return $progetto['tipo'] === 'scrum' ? $progetto : throw new Problema('non_trovato');
    }

    /** @return array<string, mixed> un progetto col piano: di un progetto Scrum piano, risorse e calendario sono 404 */
    private function progettoColPiano(string $workspace, string $id): array
    {
        $progetto = $this->progettoDelWorkspace($workspace, $id);

        return $progetto['tipo'] === 'scrum' ? throw new Problema('non_trovato') : $progetto;
    }

    /**
     * Un testo nuovo parte `in_corso`; senza nessun testo non c'è uno stato da scrivere.
     *
     * @param  array<string, mixed>  $valori
     * @param  array<string, string>  $goal
     * @return array<string, mixed>
     */
    private function colProductGoal(array $valori, array $goal): array
    {
        $nuovo = isset($goal['testo']) && $goal['testo'] !== $valori['goal_testo'];

        if ($nuovo) {
            $valori['goal_testo'] = $goal['testo'];
            $valori['goal_stato'] = 'in_corso';
        }

        if (isset($goal['stato'])) {
            $rifiuto = match (true) {
                $valori['goal_testo'] === null => 'regole.stato_senza_product_goal',
                $nuovo && $goal['stato'] !== 'in_corso' => 'regole.product_goal_nuovo_in_corso',
                default => null,
            };

            if ($rifiuto !== null) {
                throw $this->erroreCrm('product_goal.stato', $rifiuto, 'valore_non_ammesso', ['attribute' => 'product_goal.stato']);
            }

            $valori['goal_stato'] = $goal['stato'];
        }

        return $valori;
    }

    /**
     * Il nome sta con la sola scala `propria`, dove è obbligatorio; passando a un'altra se ne va.
     *
     * @param  array<string, mixed>  $valori
     * @param  array<string, string|null>  $scala
     * @return array<string, mixed>
     */
    private function conLaScala(array $valori, array $scala): array
    {
        $tipo = $scala['tipo'] ?? $valori['scala_tipo'];
        $nome = array_key_exists('nome', $scala) ? $scala['nome'] : ($tipo === 'propria' ? $valori['scala_nome'] : null);
        $nome = $nome === '' ? null : $nome;

        if (($tipo === 'propria') !== ($nome !== null)) {
            [$chiave, $regola] = $nome === null ? ['validation.required', 'obbligatorio'] : ['regole.nome_della_sola_scala_propria', 'campo_vietato'];

            throw $this->erroreCrm('scala.nome', $chiave, $regola, ['attribute' => 'scala.nome']);
        }

        return [...$valori, 'scala_tipo' => $tipo, 'scala_nome' => $nome];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed> lo schema `Scrum`
     */
    private static function formaDelloScrum(array $progetto): array
    {
        $valori = $progetto['scrum'] ?? self::SCRUM_DI_PARTENZA;

        return [
            'durata_sprint' => $valori['durata_sprint'],
            'product_goal' => ['testo' => $valori['goal_testo'], 'stato' => $valori['goal_stato']],
            'product_goal_precedenti' => array_slice($progetto['goal_precedenti'], 0, self::PRECEDENTI_DEL_GOAL),
            'scala' => ['tipo' => $valori['scala_tipo'], 'nome' => $valori['scala_nome']],
            'regole' => array_combine(self::REGOLE_DI_SCRUM, array_map(fn (string $regola) => $valori[$regola], self::REGOLE_DI_SCRUM)),
            ...self::lettureDelloScrum($progetto),
        ];
    }

    /**
     * I conti della vista Progetto, sulle voci e sugli Sprint di adesso.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private static function lettureDelloScrum(array $progetto): array
    {
        $chiusi = self::sprintChiusiDiScrum($progetto);
        $ultimo = $chiusi[0] ?? null;
        $nellUnita = $ultimo === null ? [] : array_filter($chiusi, fn (array $s) => $s['velocita_unita'] === $ultimo['velocita_unita']);
        $backlog = self::backlogDelProgetto($progetto);
        $punti = fn (array $voci) => (int) array_sum(array_column($voci, 'punti'));
        $pronte = array_filter($backlog, fn (array $v) => $v['pronta']);
        $senzaEpica = array_filter($backlog, fn (array $v) => $v['epica_id'] === null);
        $usciti = array_filter($progetto['rilasci'] ?? [], fn (array $r) => self::rilascioEUscitoDiScrum($r));
        $prossimo = array_values(array_filter(self::rilasciInOrdineDiScrum($progetto), fn (array $r) => ! self::rilascioEUscitoDiScrum($r)))[0] ?? null;

        return [
            'consegnato' => [
                'sprint_chiusi' => count($nellUnita), 'completate' => (int) array_sum(array_column($nellUnita, 'completate')),
                'unita' => $ultimo['velocita_unita'] ?? null, 'rilasci_usciti' => count($usciti), 'prossimo_rilascio' => $prossimo === null ? null : self::prossimoRilascioDiScrum($progetto, $prossimo),
            ],
            'backlog' => [
                'voci' => count($backlog), 'punti' => $punti($backlog), 'pronte' => count($pronte), 'punti_pronte' => $punti($pronte),
                'senza_stima' => count(array_filter($backlog, fn (array $v) => in_array($v['tipo'], ['storia', 'bug'], true) && $v['punti'] === null)),
                'senza_epica' => ['voci' => count($senzaEpica), 'punti' => $punti($senzaEpica)],
            ],
            'oggi' => self::oggiAcquistoCrm(),
            'chiusura' => [
                'ultimo_sprint' => $ultimo === null ? null
                    : ['id' => $ultimo['id'], 'numero' => $ultimo['numero'], 'nome' => $ultimo['nome'], 'chiuso_il' => self::iso($ultimo['chiuso_il'])],
                'revisione_fatta' => $ultimo !== null && ($progetto['revisioni'][$ultimo['id']]['verbale'] ?? null) !== null, 'retrospettiva_fatta' => $ultimo !== null && ($progetto['retrospettive'][$ultimo['id']]['schede'] ?? []) !== [], 'rilascio_finale' => $usciti !== [] && $prossimo === null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $rilascio
     * @return array{id: string, nome: string, data: string|null, previsione: array<string, mixed>|null}
     */
    private static function prossimoRilascioDiScrum(array $progetto, array $rilascio): array
    {
        $forma = self::formaDelRilascioDiScrum($progetto, $rilascio);

        return ['id' => $forma['id'], 'nome' => $forma['nome'], 'data' => $forma['data'], 'previsione' => $forma['previsione']];
    }

    /** @param array<string, mixed> $forma */
    private static function etagDelloScrum(array $forma): string
    {
        // L'ETag guarda i soli dati che `modifica` cambia, coi Product Goal di prima.
        $scritti = ['durata_sprint', 'product_goal', 'product_goal_precedenti', 'scala', 'regole'];

        return '"'.hash('xxh128', (string) json_encode(array_intersect_key($forma, array_flip($scritti)))).'"';
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private static function rispostaDelloScrum(array $progetto): array
    {
        $forma = self::formaDelloScrum($progetto);

        return [200, ['data' => $forma], ['ETag' => self::etagDelloScrum($forma)]];
    }

    /**
     * @param  array<string, array<string, mixed>>  $dod
     * @return list<array<string, mixed>>
     */
    private static function criteriInOrdine(array $dod): array
    {
        usort($dod, fn (array $a, array $b) => [$a['posizione'], $a['id']] <=> [$b['posizione'], $b['id']]);

        return $dod;
    }

    /** @param list<array<string, mixed>> $criteri l'indice a cui va un criterio che sta prima di `$primaDi`; senza, in fondo */
    private function postoDelCriterio(array $criteri, ?string $primaDi): int
    {
        if ($primaDi === null) {
            return count($criteri);
        }

        $posto = array_search(strtolower($primaDi), array_column($criteri, 'id'), true);

        return $posto !== false ? $posto : throw $this->erroreCrm('prima_di_id', 'regole.criterio_del_progetto', 'non_trovato', ['attribute' => 'prima_di_id']);
    }

    /**
     * @param  list<array<string, mixed>>  $criteri  nell'ordine voluto
     * @return array<string, array<string, mixed>> per id, con le posizioni da 1
     */
    private static function numerati(array $criteri): array
    {
        $dod = [];

        foreach ($criteri as $i => $criterio) {
            $dod[$criterio['id']] = [...$criterio, 'posizione' => $i + 1];
        }

        ksort($dod);

        return $dod;
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  list<array<string, mixed>>  $criteri
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function salvaLaDod(array $progetto, array $criteri, array $chi): array
    {
        $progetto['dod'] = self::numerati($criteri);
        $progetto['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();

        return $this->salvaProgetto($progetto, $chi);
    }
}
