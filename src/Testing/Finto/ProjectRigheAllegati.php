<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * I file di una riga del piano (#4572, zr-project R-09) e di una voce di Scrum (#4617, R-34) nel backoffice finto:
 * `project.progetti.righe.allegati.*` e `project.progetti.voci.allegati.*`, con i permessi, la visibilità, il tetto di 25 MB e i 50
 * file per padre di RigheAllegatiController. Stanno nel progetto, in `allegati_delle_righe` e `allegati_delle_voci`: seguono il
 * padre e non cambiano la sua versione. Il finto non ha antivirus
 * (ogni file è `non_scansionato`), non rifiuta eseguibili e script, non conta la quota del workspace e non emette gli eventi.
 */
trait ProjectRigheAllegati
{
    private const ALLEGATI_PER_RIGA = 50;

    private const ALLEGATO_BYTE = 25 * 1024 * 1024;

    /** @return array{int, array<string, mixed>} */
    private function elencaAllegatiDiRiga(Request $richiesta, string $progetto, string $riga, string $di = 'righe'): array
    {
        [, , , $visibili] = $this->allegatiVisibiliDellaRiga($richiesta, $progetto, $riga, $di);
        $voci = array_values(array_map(fn (array $allegato) => $this->voceAllegatoDiRiga($allegato), $visibili));

        return $this->pagina($richiesta, "project.progetti.{$di}.allegati.elenca", 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function creaAllegatoDiRiga(Request $richiesta, string $progetto, string $riga, string $di = 'righe'): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo] = $this->padreDellaParte($chi, $progetto, $riga, $di);
        $this->soloChiAggiungeLaParte($suo, $chi, $di);
        [$nome, $contenuto, $campi] = $this->formDellAllegato($richiesta);
        $impronta = ['corpo' => ['file' => hash('sha256', $contenuto)] + $campi, 'percorso' => ['progetto' => $progetto, self::unPadre($di) => $riga]];

        return $this->conIdempotenza($richiesta, "project.progetti.{$di}.allegati.crea", $chi, $impronta, function () use ($chi, $progetto, $riga, $nome, $contenuto, $campi, $di) {
            [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);

            if (count(self::allegatiDellaRigaDelPiano($suo, $sua['id'], $di)) >= self::ALLEGATI_PER_RIGA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::ALLEGATI_PER_RIGA], limite: 'allegati_per_'.self::unPadre($di));
            }

            $id = self::id();
            $tipo = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenuto);
            $nato = [
                'id' => $id, self::colonnaDelPadre($di) => $sua['id'], 'autore' => $chi['persona'], 'nome' => $nome, 'contenuto' => $contenuto,
                'mime' => is_string($tipo) && $tipo !== '' ? strtolower($tipo) : 'application/octet-stream',
                'visibilita' => $campi['visibilita'] ?? 'workspace', 'creato_il' => now()->toImmutable()->startOfMillisecond(),
            ];
            $this->progettiDiProject[$suo['id']]["allegati_delle_{$di}"][$id] = $nato;

            // Come il backoffice: niente Location, al GET non c'è un file solo.
            return [201, ['data' => $this->voceAllegatoDiRiga($nato)], []];
        });
    }

    /** @return array{int, string, array<string, string>} */
    private function contenutoAllegatoDiRiga(Request $richiesta, string $progetto, string $riga, string $allegato, string $di = 'righe'): array
    {
        [, , , $visibili] = $this->allegatiVisibiliDellaRiga($richiesta, $progetto, $riga, $di);
        $suo = $visibili[$allegato] ?? throw new Problema('non_trovato');

        return [200, $suo['contenuto'], [
            'Content-Type' => 'application/octet-stream', 'Content-Length' => (string) strlen($suo['contenuto']),
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '\\'], '_', $suo['nome']).'"',
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]];
    }

    /** @return array{int, null} */
    private function eliminaAllegatoDiRiga(Request $richiesta, string $progetto, string $riga, string $allegato, string $di = 'righe'): array
    {
        [$suo, $chi, , $visibili] = $this->allegatiVisibiliDellaRiga($richiesta, $progetto, $riga, $di);
        $mio = $visibili[$allegato] ?? throw new Problema('non_trovato');

        if ($mio['autore'] !== $chi['persona'] && $this->accessoAlProgetto($suo, $chi) !== 'gestisce') {
            throw new Problema('permesso_negato');
        }

        unset($this->progettiDiProject[$suo['id']]["allegati_delle_{$di}"][$allegato]);

        return [204, null];
    }

    /** @return array{array<string, mixed>, array{persona: string, accesso: string, workspace: string}, array<string, mixed>, array<string, array<string, mixed>>} */
    private function allegatiVisibiliDellaRiga(Request $richiesta, string $progetto, string $riga, string $di): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        [$suo, $sua] = $this->padreDellaParte($chi, $progetto, $riga, $di);

        return [$suo, $chi, $sua, array_filter(self::allegatiDellaRigaDelPiano($suo, $sua['id'], $di), fn (array $allegato) => $this->vedeAllegato($allegato, $chi))];
    }

    /**
     * @param  array<string, mixed>  $allegato
     * @param  array{persona: string, workspace: string}  $chi
     */
    private function vedeAllegato(array $allegato, array $chi): bool
    {
        return $allegato['visibilita'] === 'workspace' || $allegato['autore'] === $chi['persona']
            || in_array($this->membri[$chi['workspace']][$chi['persona']] ?? null, ['proprietario', 'amministratore'], true);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, mixed>> i file vivi del padre, per id, in ordine di nascita
     */
    private static function allegatiDellaRigaDelPiano(array $progetto, string $riga, string $di = 'righe'): array
    {
        return array_filter($progetto["allegati_delle_{$di}"] ?? [], fn (array $allegato) => $allegato[self::colonnaDelPadre($di)] === $riga);
    }

    /** @return array{string, string, array<string, string>} il nome, i byte e i campi di testo del corpo multipart */
    private function formDellAllegato(Request $richiesta): array
    {
        $file = null;
        $campi = [];
        $errori = [];
        $lette = $richiesta->method() === 'POST' && $richiesta->isMultipart() ? $richiesta->data() : [];

        foreach ($lette as $parte) {
            if (! is_array($parte) || ! isset($parte['name']) || $parte['name'] === '_method') {
                continue;
            }

            $contenuto = $parte['contents'] ?? '';
            $contenuto = is_resource($contenuto) ? (string) stream_get_contents($contenuto) : (string) $contenuto;

            if ($parte['name'] === 'file' && isset($parte['filename'])) {
                $nome = trim(mb_substr(basename(str_replace('\\', '/', (string) $parte['filename'])), 0, 255));
                $file = [$nome === '' ? 'file' : $nome, $contenuto];
            } elseif ($parte['name'] === 'visibilita') {
                $campi['visibilita'] = $contenuto;
            } else {
                $errori[] = ['detail' => $this->testi->testo('validation.prohibited', ['attribute' => $this->testi->nome((string) $parte['name'])]), 'regola' => 'campo_estraneo', 'pointer' => '#/'.$parte['name']];
            }
        }

        if ($file !== null && strlen($file[1]) > self::ALLEGATO_BYTE) {
            throw new Problema('file_troppo_grande');
        }

        if ($file === null) {
            $errori[] = ['detail' => $this->testi->testo('validation.required', ['attribute' => $this->testi->nome('file')]), 'regola' => 'obbligatorio', 'pointer' => '#/file'];
        }

        if ($errori !== [] || $file === null) {
            throw new Problema('dati_non_validi', $errori);
        }

        $this->testi->validaStretta($campi, ['visibilita' => ['sometimes', 'string', 'in:workspace,riservato']]);

        return [$file[0], $file[1], $campi];
    }

    /**
     * @param  array<string, mixed>  $allegato
     * @return array<string, mixed>
     */
    private function voceAllegatoDiRiga(array $allegato): array
    {
        return [
            'id' => $allegato['id'], 'nome' => $allegato['nome'], 'dimensione' => strlen($allegato['contenuto']), 'mime' => $allegato['mime'],
            'autore' => ['id' => $allegato['autore'], 'nome' => $this->persone[$allegato['autore']]['nome'] ?? ''],
            'creato_il' => self::iso($allegato['creato_il']), 'stato' => 'non_scansionato', 'visibilita' => $allegato['visibilita'],
        ];
    }
}
