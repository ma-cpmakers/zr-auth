<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I collegamenti a un record del CRM di una riga del piano (#4572, zr-project R-09) e di una voce di Scrum (#4617, R-34) nel
 * backoffice finto: `project.progetti.righe.crm.*` e `project.progetti.voci.crm.*`, con le regole di RigheCrmController e la voce
 * di quelli di una scheda (SchedeCrm), senza il ruolo. Stanno nel progetto, in `collegamenti_crm` e `collegamenti_crm_delle_voci`:
 * seguono il padre e non cambiano la sua versione. Il finto non emette gli eventi.
 */
trait ProjectRigheCrm
{
    /** @return array{int, array<string, mixed>} */
    private function elencaRigheCrm(Request $richiesta, string $progetto, string $riga, string $di = 'righe'): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $voci = array_values(array_map(
            fn (array $collegamento) => $this->voceSchedaCrm($collegamento, $chi['workspace']),
            self::collegamentiDellaRiga($suo, $sua['id'], $di),
        ));

        return $this->pagina($richiesta, "project.progetti.{$di}.crm.elenca", 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRigaCrm(Request $richiesta, array $corpo, string $progetto, string $riga, string $di = 'righe'): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $this->soloChiAggiungeLaParte($suo, $chi, $di);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, self::unPadre($di) => $riga]];

        return $this->conIdempotenza($richiesta, "project.progetti.{$di}.crm.crea", $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga, $di) {
            $this->frena('schede.crm.crea:persona:'.$chi['persona'], self::FRENI['board_crm_persona'], self::MINUTO);
            [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);
            $campi = $this->testi->validaStretta($corpo, [
                'tipo' => ['bail', 'required', 'string', Rule::in(array_keys(self::SCHEDE_CRM_TIPI))],
                'id' => ['bail', 'required', 'string', 'ulid'],
            ]);
            $tipo = (string) $campi['tipo'];

            if (! $this->appAttiva($chi['workspace'], 'crm')) {
                throw new Problema('app_non_attiva');
            }

            $record = strtolower((string) $campi['id']);

            if (! $this->esisteCrm(self::SCHEDE_CRM_TIPI[$tipo], $chi['workspace'], $record)) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.record_del_crm'), 'regola' => 'non_trovato', 'pointer' => '#/id']]);
            }

            $vivi = self::collegamentiDellaRiga($suo, $sua['id'], $di);

            if (array_filter($vivi, fn (array $collegamento) => $collegamento['tipo'] === $tipo && $collegamento['record'] === $record) !== []) {
                throw new Problema('record_gia_collegato');
            }

            if (count($vivi) >= self::SCHEDE_CRM_TETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::SCHEDE_CRM_TETTO], limite: 'collegamenti_crm_per_'.self::unPadre($di));
            }

            $id = self::id();
            $nato = ['id' => $id, self::colonnaDelPadre($di) => $sua['id'], 'tipo' => $tipo, 'record' => $record, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'creato_da' => $chi['persona']];
            $this->progettiDiProject[$suo['id']][self::chiaveDeiCollegamenti($di)][$id] = $nato;

            return [201, ['data' => $this->voceSchedaCrm($nato, $chi['workspace'])], ['Location' => "/v1/project/progetti/{$suo['id']}/{$di}/{$sua['id']}/crm/{$id}"]];
        });
    }

    /** @return array{int, null} */
    private function eliminaRigaCrm(Request $richiesta, string $progetto, string $riga, string $collegamento, string $di = 'righe'): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $this->soloChiAggiungeLaParte($suo, $chi, $di);

        if (! isset(self::collegamentiDellaRiga($suo, $sua['id'], $di)[$collegamento])) {
            throw new Problema('non_trovato');
        }

        unset($this->progettiDiProject[$suo['id']][self::chiaveDeiCollegamenti($di)][$collegamento]);

        return [204, null];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>> i collegamenti vivi del padre, per id
     */
    private static function collegamentiDellaRiga(array $progetto, string $riga, string $di = 'righe'): array
    {
        return array_filter($progetto[self::chiaveDeiCollegamenti($di)] ?? [], fn (array $collegamento) => $collegamento[self::colonnaDelPadre($di)] === $riga);
    }

    private static function chiaveDeiCollegamenti(string $di): string
    {
        return $di === 'voci' ? 'collegamenti_crm_delle_voci' : 'collegamenti_crm';
    }

    /**
     * Commenti, file e collegamenti di una riga li scrivono chi gestisce e il membro (Permessi::collabora).
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function soloChiCollaboraAlProgetto(array $progetto, array $chi): void
    {
        if (! in_array($this->accessoAlProgetto($progetto, $chi), ['gestisce', 'membro'], true)) {
            throw new Problema('permesso_negato');
        }
    }
}
