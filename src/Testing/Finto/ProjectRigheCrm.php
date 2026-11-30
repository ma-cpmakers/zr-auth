<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I collegamenti di una riga del piano a un record del CRM nel backoffice finto (#4572, zr-project R-09):
 * `project.progetti.righe.crm.elenca`, `.crea` ed `.elimina`, con le regole di RigheCrmController e la voce di quelli di una scheda
 * (SchedeCrm), senza il ruolo. Stanno nel progetto, in `collegamenti_crm`: seguono la riga e non cambiano la versione del piano.
 * Il finto non emette gli eventi.
 */
trait ProjectRigheCrm
{
    /** @return array{int, array<string, mixed>} */
    private function elencaRigheCrm(Request $richiesta, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = self::rigaDelProgetto($suo, $riga);
        $voci = array_values(array_map(
            fn (array $collegamento) => $this->voceSchedaCrm($collegamento, $chi['workspace']),
            self::collegamentiDellaRiga($suo, $sua['id']),
        ));

        return $this->pagina($richiesta, 'project.progetti.righe.crm.elenca', 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRigaCrm(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        self::rigaDelProgetto($suo, $riga);
        $this->soloChiCollaboraAlProgetto($suo, $chi);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.righe.crm.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga) {
            $this->frena('schede.crm.crea:persona:'.$chi['persona'], self::FRENI['board_crm_persona'], self::MINUTO);
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $sua = self::rigaDelProgetto($suo, $riga);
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

            $vivi = self::collegamentiDellaRiga($suo, $sua['id']);

            if (array_filter($vivi, fn (array $collegamento) => $collegamento['tipo'] === $tipo && $collegamento['record'] === $record) !== []) {
                throw new Problema('record_gia_collegato');
            }

            if (count($vivi) >= self::SCHEDE_CRM_TETTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::SCHEDE_CRM_TETTO], limite: 'collegamenti_crm_per_riga');
            }

            $id = self::id();
            $nato = ['id' => $id, 'riga_id' => $sua['id'], 'tipo' => $tipo, 'record' => $record, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'creato_da' => $chi['persona']];
            $this->progettiDiProject[$suo['id']]['collegamenti_crm'][$id] = $nato;

            return [201, ['data' => $this->voceSchedaCrm($nato, $chi['workspace'])], ['Location' => "/v1/project/progetti/{$suo['id']}/righe/{$sua['id']}/crm/{$id}"]];
        });
    }

    /** @return array{int, null} */
    private function eliminaRigaCrm(Request $richiesta, string $progetto, string $riga, string $collegamento): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = self::rigaDelProgetto($suo, $riga);
        $this->soloChiCollaboraAlProgetto($suo, $chi);

        if (! isset(self::collegamentiDellaRiga($suo, $sua['id'])[$collegamento])) {
            throw new Problema('non_trovato');
        }

        unset($this->progettiDiProject[$suo['id']]['collegamenti_crm'][$collegamento]);

        return [204, null];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>> i collegamenti vivi della riga, per id
     */
    private static function collegamentiDellaRiga(array $progetto, string $riga): array
    {
        return array_filter($progetto['collegamenti_crm'] ?? [], fn (array $collegamento) => $collegamento['riga_id'] === $riga);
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
