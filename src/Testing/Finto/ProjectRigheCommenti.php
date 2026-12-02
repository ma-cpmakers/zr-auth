<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * I commenti di una riga del piano (#4572, zr-project R-09) e di una voce di Scrum (#4617, R-34) nel backoffice finto:
 * `project.progetti.righe.commenti.*` e `project.progetti.voci.commenti.*`, con le regole di RigheCommentiController. Stanno nel
 * progetto, in `commenti_delle_righe` e `commenti_delle_voci`: seguono il padre e non cambiano la sua versione. Il finto non emette
 * gli eventi e non fa nascere la notifica della menzione.
 */
trait ProjectRigheCommenti
{
    private const COMMENTO_TESTO = 5000;

    private const COMMENTO_MENZIONI = 20;

    /** @return array{int, array<string, mixed>} */
    private function elencaCommentiDiRiga(Request $richiesta, string $progetto, string $riga, string $di = 'righe'): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $voci = array_values(array_map(fn (array $commento) => $this->voceCommentoDiRiga($commento), self::commentiDellaRigaDelPiano($suo, $sua['id'], $di)));

        return $this->pagina($richiesta, "project.progetti.{$di}.commenti.elenca", 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaCommentoDiRiga(Request $richiesta, array $corpo, string $progetto, string $riga, string $di = 'righe'): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $this->soloChiAggiungeLaParte($suo, $chi, $di);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, self::unPadre($di) => $riga]];

        return $this->conIdempotenza($richiesta, "project.progetti.{$di}.commenti.crea", $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga, $di) {
            [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);
            $campi = $this->testi->validaStretta($corpo, ['testo' => ['required', 'string', 'max:'.self::COMMENTO_TESTO], ...self::regoleDelleMenzioniDiRiga()]);
            $id = self::id();
            $nato = [
                'id' => $id, self::colonnaDelPadre($di) => $sua['id'], 'autore' => $chi['persona'], 'testo' => (string) $campi['testo'],
                'menzioni' => $this->menzionatiNellaRiga($campi, $chi['workspace'], []), 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'modificato_il' => null,
            ];
            $this->progettiDiProject[$suo['id']]["commenti_delle_{$di}"][$id] = $nato;

            return [201, ['data' => $this->voceCommentoDiRiga($nato)], ['Location' => "/v1/project/progetti/{$suo['id']}/{$di}/{$sua['id']}/commenti/{$id}"]];
        });
    }

    /**
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaCommentoDiRiga(Request $richiesta, array $corpo, string $progetto, string $riga, string $commento, string $di = 'righe'): array
    {
        [$suo, $chi, $mio] = $this->mioCommentoDiRiga($richiesta, $progetto, $riga, $commento, $di);
        $soloMenzioni = ! array_key_exists('testo', $corpo) && array_key_exists('menzioni', $corpo);
        $campi = $this->testi->validaStretta($corpo, [
            ...($soloMenzioni ? [] : ['testo' => ['required', 'string', 'max:'.self::COMMENTO_TESTO]]),
            ...self::regoleDelleMenzioniDiRiga(),
        ]);

        if (array_key_exists('menzioni', $campi)) {
            $nuove = $this->menzionatiNellaRiga($campi, $chi['workspace'], $mio['menzioni']);
            // Chi c'era resta al suo posto, i nuovi vanno in coda: l'ordine è quello in cui sono stati menzionati.
            $mio['menzioni'] = [...array_values(array_intersect($mio['menzioni'], $nuove)), ...array_values(array_diff($nuove, $mio['menzioni']))];
        }

        if (isset($campi['testo']) && $mio['testo'] !== $campi['testo']) {
            $mio['testo'] = (string) $campi['testo'];
            $mio['modificato_il'] = now()->toImmutable()->startOfMillisecond();
        }

        $this->progettiDiProject[$suo['id']]["commenti_delle_{$di}"][$commento] = $mio;

        return [200, ['data' => $this->voceCommentoDiRiga($mio)]];
    }

    /** @return array{int, null} */
    private function eliminaCommentoDiRiga(Request $richiesta, string $progetto, string $riga, string $commento, string $di = 'righe'): array
    {
        [$suo] = $this->mioCommentoDiRiga($richiesta, $progetto, $riga, $commento, $di);
        unset($this->progettiDiProject[$suo['id']]["commenti_delle_{$di}"][$commento]);

        return [204, null];
    }

    /** @return array{array<string, mixed>, array{persona: string, accesso: string, workspace: string}, array<string, mixed>} */
    private function mioCommentoDiRiga(Request $richiesta, string $progetto, string $riga, string $commento, string $di): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $mio = self::commentiDellaRigaDelPiano($suo, $sua['id'], $di)[$commento] ?? throw new Problema('non_trovato');

        if ($mio['autore'] !== $chi['persona']) {
            throw new Problema('permesso_negato');
        }

        return [$suo, $chi, $mio];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>> i commenti vivi del padre, per id, in ordine di nascita
     */
    private static function commentiDellaRigaDelPiano(array $progetto, string $riga, string $di = 'righe'): array
    {
        return array_filter($progetto["commenti_delle_{$di}"] ?? [], fn (array $commento) => $commento[self::colonnaDelPadre($di)] === $riga);
    }

    /** @return array<string, list<string>> */
    private static function regoleDelleMenzioniDiRiga(): array
    {
        return ['menzioni' => ['sometimes', 'array', 'list', 'max:'.self::COMMENTO_MENZIONI], 'menzioni.*' => ['string']];
    }

    /**
     * Si menziona chi legge il progetto: un membro del workspace con un ruolo che usa Project. Chi c'era già resta valido.
     *
     * @param  array<string, mixed>  $campi
     * @param  list<string>  $cErano
     * @return list<string>
     */
    private function menzionatiNellaRiga(array $campi, string $workspace, array $cErano): array
    {
        $errori = [];

        foreach ($campi['menzioni'] ?? [] as $i => $persona) {
            if (! in_array($persona, $cErano, true) && ! in_array($this->membri[$workspace][$persona] ?? null, self::RUOLI_DI_PROJECT, true)) {
                $errori[] = ['detail' => $this->testi->testo('regole.utente_del_workspace'), 'regola' => 'non_trovato', 'pointer' => "#/menzioni/{$i}"];
            }
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        return array_values(array_unique($campi['menzioni'] ?? []));
    }

    /**
     * @param  array<string, mixed>  $commento
     * @return array<string, mixed>
     */
    private function voceCommentoDiRiga(array $commento): array
    {
        return [
            'id' => $commento['id'], 'tipo' => 'commento',
            'autore' => ['tipo' => 'persona', 'id' => $commento['autore'], 'nome' => $this->persone[$commento['autore']]['nome'] ?? ''],
            'creata_il' => self::iso($commento['creato_il']),
            'dati' => [
                'testo' => $commento['testo'], 'modificato_il' => $commento['modificato_il'] === null ? null : self::iso($commento['modificato_il']),
                'eliminato' => false, 'menzioni' => $commento['menzioni'],
            ],
        ];
    }
}
