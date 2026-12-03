<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * La Sprint Review del backoffice finto (#4616, zr-project R-36): project.progetti.sprint.revisione.*. Sta nel progetto, in
 * `revisioni`, per id di Sprint; nasce alla prima scrittura.
 */
trait ProjectRevisione
{
    private const REVISIONE_VUOTA = ['nota_increment' => null, 'verbale' => null, 'esito_product_goal' => null, 'partecipanti' => []];

    private const CHIAVI_DEL_PARTECIPANTE = ['utente_id', 'crm_persona_id', 'nominativo_id', 'nome'];

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function mostraRevisioneDiScrum(Request $richiesta, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $uno = self::sprintDellaRevisione($suo, $sprint);

        return $this->rispostaDellaRevisione($suo, $uno, $suo['revisioni'][$uno['id']] ?? self::REVISIONE_VUOTA);
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function modificaRevisioneDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $se = $this->ifMatchDelPiano($richiesta);
        $campi = $this->modificaCrm($corpo, [
            'nota_increment' => ['bail', 'nullable', 'string', 'max:10000'],
            'verbale' => ['bail', 'nullable', 'string', 'max:10000'],
            'esito_product_goal' => ['bail', 'nullable', 'string', Rule::in(['continua', 'raggiunto', 'abbandonato'])],
            'partecipanti' => ['bail', 'array', 'list', 'max:100'],
            'partecipanti.*' => ['bail', 'required', 'array:'.implode(',', self::CHIAVI_DEL_PARTECIPANTE)],
            'partecipanti.*.utente_id' => ['bail', 'filled', 'string', 'max:64'],
            'partecipanti.*.crm_persona_id' => ['bail', 'filled', 'string', 'max:64'],
            'partecipanti.*.nominativo_id' => ['bail', 'filled', 'string', 'max:64'],
            'partecipanti.*.nome' => ['bail', 'filled', 'string', 'max:160', new NomeScritto],
        ]);
        $uno = self::sprintDellaRevisione($suo, $sprint);
        $prima = $suo['revisioni'][$uno['id']] ?? self::REVISIONE_VUOTA;

        if ($se !== null && ! self::trovaEtagCrm($se, self::etagDellaRevisione($uno, $prima), false)) {
            throw new Problema('precondizione_fallita');
        }

        $esito = $campi['esito_product_goal'] ?? null;
        $cambiato = false;

        if ($esito !== null && $esito !== $prima['esito_product_goal']) {
            $scrum = $suo['scrum'] ?? self::SCRUM_DI_PARTENZA;

            if ($scrum['goal_testo'] === null) {
                if ($esito !== 'continua') {
                    throw $this->erroreCrm('esito_product_goal', 'regole.stato_senza_product_goal', 'valore_non_ammesso', ['attribute' => 'esito_product_goal']);
                }
            } else {
                $stato = $esito === 'continua' ? 'in_corso' : $esito;
                $cambiato = $stato !== $scrum['goal_stato'];
                $suo['scrum'] = [...$scrum, 'goal_stato' => $stato];
            }
        }

        $dopo = [...$prima, ...array_diff_key($campi, ['partecipanti' => true])];

        if (array_key_exists('partecipanti', $campi)) {
            $dopo['partecipanti'] = $this->partecipantiDellaRevisione($suo, $uno['id'], $prima['partecipanti'], $campi['partecipanti']);
        }

        if ($dopo !== $prima || $cambiato) {
            if ($dopo !== $prima) {
                $suo['revisioni'][$uno['id']] = $dopo;
            }

            $suo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
            $this->salvaProgetto($suo, $chi);
        }

        return $this->rispostaDellaRevisione($suo, $uno, $dopo);
    }

    /**
     * project.progetti.sprint.revisione.rientri.crea: una voce finita dello Sprint torna in cima al Product Backlog; di uno Sprint
     * chiuso si ricalcolano completate, velocità e non completate.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function rientraDallaRevisioneDiScrum(Request $richiesta, array $corpo, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $campi = $this->testi->validaCorpo($corpo, ['voce_id' => ['bail', 'required', 'string', 'max:64']]);
        $uno = self::sprintDellaRevisione($suo, $sprint);
        $voce = self::vociDelloSprintDiScrum($suo, $uno['id'])[strtolower($campi['voce_id'])] ?? null;

        if ($voce === null || $voce['stato'] !== 'fatto') {
            throw $this->erroreCrm('voce_id', 'regole.voce_finita_dello_sprint', 'non_trovato', ['attribute' => 'voce_id']);
        }

        self::pretendiNonRilasciateDiScrum($suo, [$voce]);
        $suo = self::vociFuoriDalloSprint($suo, [[...$voce, 'tornata_da_sprint_id' => $uno['id']]], null);

        if ($uno['stato'] === 'chiuso') {
            $valore = $uno['velocita_unita'] === 'punti' ? (int) $voce['punti'] : 1;
            $this->salvaLoSprintDiScrum($suo, $uno, [
                ...$uno, 'velocita' => $uno['velocita'] - $valore, 'completate' => $uno['completate'] - $valore,
                'non_completate' => $uno['non_completate'] + $valore,
                'non_completate_elenco' => [...$uno['non_completate_elenco'], ['voce_id' => $voce['id'], 'punti' => $voce['punti'], 'destinazione' => 'backlog', 'per_dod' => true]],
            ], $chi);
        } else {
            $this->salvaProgetto($suo, $chi);
        }

        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return [201, ['data' => self::formaDelloSprintDiScrum($suo, self::sprintDelProgettoDiScrum($suo, $uno['id']))], ['Location' => "/v1/project/progetti/{$suo['id']}/sprint/{$uno['id']}"]];
    }

    /** @return array<string, mixed> lo Sprint attivo o chiuso del percorso */
    private static function sprintDellaRevisione(array $progetto, string $id): array
    {
        $sprint = self::sprintDelProgettoDiScrum($progetto, $id);

        return in_array($sprint['stato'], ['attivo', 'chiuso'], true) ? $sprint : throw new Problema('revisione_non_ammessa');
    }

    /**
     * Chi c'è già resta; chi entra si controlla. I nomi nascono dopo aver controllato tutta la lista.
     *
     * @param  array<string, mixed>  $progetto
     * @param  list<array<string, string>>  $prima
     * @param  list<array<string, string>>  $mandati
     * @return list<array<string, string>>
     */
    private function partecipantiDellaRevisione(array $progetto, string $sprint, array $prima, array $mandati): array
    {
        $cErano = array_map(fn (array $uno) => array_key_first($uno).':'.reset($uno), $prima);
        $visti = [];
        $righe = [];

        foreach ($mandati as $i => $mandato) {
            $dove = "partecipanti.{$i}";

            if (count($mandato) !== 1) {
                throw $this->erroreCrm($dove, 'regole.partecipante_con_una_chiave', 'formato', ['attribute' => $dove]);
            }

            $chiave = (string) array_key_first($mandato);
            $valore = $chiave === 'nome' ? $mandato[$chiave] : strtolower($mandato[$chiave]);
            $segno = $chiave.':'.mb_strtolower($valore);

            if (isset($visti[$segno])) {
                throw $this->erroreCrm($dove, 'validation.distinct', 'duplicato', ['attribute' => $dove]);
            }

            $visti[$segno] = true;

            if ($chiave !== 'nome' && ! in_array($segno, $cErano, true)) {
                $rifiuto = $chiave === 'nominativo_id'
                    ? ($this->nomeScrittoDelProgetto($progetto['id'], $valore) ? null : 'regole.nome_del_progetto')
                    : $this->rifiutoDelNominato($progetto['workspace'], $chiave, $valore);

                if ($rifiuto !== null) {
                    throw $this->erroreCrm("{$dove}.{$chiave}", $rifiuto, 'non_trovato', ['attribute' => "{$dove}.{$chiave}"]);
                }
            }

            $righe[] = [$chiave => $valore];
        }

        return array_map(function (array $riga) use ($progetto, $sprint): array {
            if (! isset($riga['nome'])) {
                return $riga;
            }

            $id = self::id();
            $this->nominativiDiProject[$id] = ['nome', $riga['nome'], $progetto['id'], $progetto['workspace'], 'partecipante', $sprint];

            return ['nominativo_id' => $id];
        }, $righe);
    }

    private function nomeScrittoDelProgetto(string $progetto, string $id): bool
    {
        $suo = $this->nominativiDiProject[$id] ?? null;

        return $suo !== null && $suo[0] === 'nome' && $suo[2] === $progetto && ! str_starts_with($suo[1], self::NOME_TOLTO);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $sprint
     * @param  array<string, mixed>  $revisione
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function rispostaDellaRevisione(array $progetto, array $sprint, array $revisione): array
    {
        return [200, ['data' => [
            'sprint_id' => $sprint['id'],
            'resoconto' => self::resocontoDelloSprintDiScrum($progetto, $sprint),
            'nota_increment' => $revisione['nota_increment'],
            'verbale' => $revisione['verbale'],
            'esito_product_goal' => $revisione['esito_product_goal'],
            'partecipanti' => array_map(fn (array $uno) => $this->partecipanteDellaRevisione($progetto['workspace'], $uno), $revisione['partecipanti']),
        ]], ['ETag' => self::etagDellaRevisione($sprint, $revisione)]];
    }

    /**
     * @param  array<string, mixed>  $sprint
     * @param  array<string, mixed>  $revisione
     */
    private static function etagDellaRevisione(array $sprint, array $revisione): string
    {
        return '"'.hash('xxh128', (string) json_encode([$sprint['id'], $revisione])).'"';
    }

    /**
     * @param  array<string, string>  $uno
     * @return array<string, mixed>
     */
    private function partecipanteDellaRevisione(string $workspace, array $uno): array
    {
        [$campo, $valore] = isset($uno['nominativo_id']) ? $this->nominativiDiProject[$uno['nominativo_id']] : [(string) array_key_first($uno), (string) reset($uno)];
        $nome = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => $campo, 'valore' => $valore], $workspace)['nome_visualizzato'];
        $azienda = isset($uno['crm_persona_id']) ? $this->crm['persone'][$uno['crm_persona_id']]['organizzazione_id'] ?? null : null;

        return [
            'utente_id' => $uno['utente_id'] ?? null,
            'crm_persona_id' => $uno['crm_persona_id'] ?? null,
            'nominativo_id' => $uno['nominativo_id'] ?? null,
            'nome' => $nome,
            'organizzazione' => $nome === null || $azienda === null ? null : $this->crm['organizzazioni'][$azienda]['nome'] ?? null,
            'rimosso' => $nome === null,
        ];
    }

    /**
     * Come il resoconto del vero: l'ultimo giorno dell'andamento, con le ristime a parte.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $sprint
     * @return array<string, mixed>
     */
    private static function resocontoDelloSprintDiScrum(array $progetto, array $sprint): array
    {
        $movimenti = array_values(array_filter($progetto['movimenti'] ?? [], fn (array $m) => $m['sprint_id'] === $sprint['id'] && $m['genere'] !== 'chiusura'));
        $chiuso = $sprint['stato'] === 'chiuso';
        $punti = $chiuso ? $sprint['velocita_unita'] === 'punti' : array_filter($movimenti, fn (array $m) => $m['punti'] !== null) !== [];
        $giorni = $sprint['avviato_il'] === null ? [] : self::serieDelloSprintDiScrum($sprint, $movimenti, $punti, true);
        $oggi = $giorni === [] ? array_fill_keys(['pianificato', 'aggiunto', 'rimosso', 'completato', 'cali_di_stima', 'aumenti_di_stima'], 0) : $giorni[count($giorni) - 1];
        $ristimate = array_filter($movimenti, fn (array $m) => $m['genere'] === 'stima' && $sprint['avviato_il'] !== null && $m['il']->greaterThan($sprint['avviato_il']));

        return [
            'unita' => $punti ? 'punti' : 'voci',
            'completate' => $chiuso ? (int) $sprint['completate'] : $oggi['completato'],
            'ambito' => $chiuso ? (int) $sprint['pianificate'] : $oggi['pianificato'] + $oggi['aggiunto'] - $oggi['rimosso'],
            'impegno_avvio' => $punti ? $sprint['impegno_avvio'] : $sprint['voci_avvio'],
            'aggiunte' => $oggi['aggiunto'] - $oggi['aumenti_di_stima'],
            'rimosse' => $oggi['rimosso'] - $oggi['cali_di_stima'],
            'ristime' => $oggi['aumenti_di_stima'] - $oggi['cali_di_stima'],
            'voci_ristimate' => count(array_unique(array_column($ristimate, 'voce_id'))),
            'non_completate' => $chiuso ? $sprint['non_completate'] : null,
            'obiettivo' => $sprint['obiettivo'],
            'obiettivo_raggiunto' => $sprint['obiettivo_raggiunto'],
        ];
    }
}
