<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I promemoria di una riga del piano nel backoffice finto (#4575, zr-project R-12): `project.progetti.righe.promemoria.elenca`,
 * `.crea` ed `.elimina`, con le regole di RighePromemoriaController. Stanno nel progetto, in `promemoria_delle_righe`. L'istante
 * segue il piano e il promemoria di partenza nasce quando i promemoria della riga si leggono o si scrivono. Il finto non manda:
 * niente `inviato` e niente notifica `project.promemoria`.
 */
trait ProjectRighePromemoria
{
    private const PROMEMORIA_PER_PERSONA = 20;

    private const PROMEMORIA_ANTICIPI = [0, 10, 60, 1440];

    private const PROMEMORIA_ISTANTE = 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z';

    /** @return array{int, array<string, mixed>} */
    private function elencaPromemoriaDiRiga(Request $richiesta, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = self::rigaDelProgetto($suo, $riga);
        $this->allineaIPromemoriaDellaRiga($suo['id'], $sua['id'], $chi['workspace']);
        $voci = array_values(array_map(fn (array $promemoria) => self::voceDelPromemoria($promemoria), $this->mieiPromemoriaDellaRiga($suo['id'], $sua['id'], $chi['persona'])));

        return $this->pagina($richiesta, 'project.progetti.righe.promemoria.elenca', 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaPromemoriaDiRiga(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        self::rigaDaRicordare($suo, self::rigaDelProgetto($suo, $riga));
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.righe.promemoria.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $sua = self::rigaDelProgetto($suo, $riga);
            $fine = self::rigaDaRicordare($suo, $sua);
            $campi = $this->testi->validaStretta($corpo, [
                'utente_id' => ['sometimes', 'string'],
                'anticipo' => ['sometimes', 'integer:strict', Rule::in(self::PROMEMORIA_ANTICIPI)],
                'il' => ['bail', 'sometimes', 'string', self::PROMEMORIA_ISTANTE],
            ]);
            $anticipo = $campi['anticipo'] ?? null;
            $il = isset($campi['il']) ? CarbonImmutable::parse($campi['il'])->utc() : null;
            $rifiuta = fn (string $campo, string $messaggio, array $dati, string $regola) => new Problema('dati_non_validi', [
                ['detail' => $this->testi->testo($messaggio, $dati), 'regola' => $regola, 'pointer' => "#/{$campo}"],
            ]);

            if ($anticipo === null && $il === null) {
                throw $rifiuta('anticipo', 'validation.required', ['attribute' => 'anticipo'], 'obbligatorio');
            }

            if ($anticipo !== null && $il !== null) {
                throw $rifiuta('il', 'validation.prohibited', ['attribute' => 'il'], 'campo_estraneo');
            }

            $destinatario = (string) ($campi['utente_id'] ?? $chi['persona']);

            if (! in_array($this->membri[$chi['workspace']][$destinatario] ?? null, self::RUOLI_DI_PROJECT, true)) {
                throw $rifiuta('utente_id', 'regole.non_trovato', [], 'non_trovato');
            }

            if ($anticipo !== null && $fine === null) {
                throw $rifiuta('anticipo', 'validation.in', ['attribute' => 'anticipo'], 'valore_non_ammesso');
            }

            if ($il !== null && ! $il->isFuture()) {
                throw $rifiuta('il', 'validation.after', ['attribute' => 'il', 'date' => 'now'], 'fuori_intervallo');
            }

            if ($il !== null && $il->year >= 2100) {
                throw $rifiuta('il', 'validation.before', ['attribute' => 'il', 'date' => '2100-01-01'], 'fuori_intervallo');
            }

            $this->allineaIPromemoriaDellaRiga($suo['id'], $sua['id'], $chi['workspace']);
            $vivi = array_filter($this->progettiDiProject[$suo['id']]['promemoria_delle_righe'] ?? [], fn (array $p) => $p['riga_id'] === $sua['id'] && ! $p['tolto']);

            if ($anticipo !== null && array_filter($vivi, fn (array $p) => $p['utente_id'] === $destinatario && $p['anticipo'] === $anticipo) !== []) {
                throw new Problema('promemoria_gia_presente');
            }

            if (count(array_filter($vivi, fn (array $p) => $p['creato_da'] === $chi['persona'])) >= self::PROMEMORIA_PER_PERSONA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::PROMEMORIA_PER_PERSONA], limite: 'promemoria_per_riga');
            }

            $nato = self::promemoriaNuovo($sua['id'], $destinatario, $chi['persona'], $anticipo, $il);

            if ($anticipo !== null) {
                $nato = self::allineaIlPromemoria($nato, $fine, $this->istanteDelPromemoria($fine, $destinatario, $anticipo));
            }

            $this->progettiDiProject[$suo['id']]['promemoria_delle_righe'][$nato['id']] = $nato;

            return [201, ['data' => self::voceDelPromemoria($nato)], ['Location' => "/v1/project/progetti/{$suo['id']}/righe/{$sua['id']}/promemoria/{$nato['id']}"]];
        });
    }

    /** @return array{int, null} */
    private function eliminaPromemoriaDiRiga(Request $richiesta, string $progetto, string $riga, string $promemoria): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = self::rigaDelProgetto($suo, $riga);
        $this->allineaIPromemoriaDellaRiga($suo['id'], $sua['id'], $chi['workspace']);

        if (! isset($this->mieiPromemoriaDellaRiga($suo['id'], $sua['id'], $chi['persona'])[$promemoria])) {
            throw new Problema('non_trovato');
        }

        $this->progettiDiProject[$suo['id']]['promemoria_delle_righe'][$promemoria]['tolto'] = true;

        return [204, null];
    }

    /** @return array<string, array<string, mixed>> quelli vivi della riga che la persona riceve o ha creato, in ordine di nascita */
    private function mieiPromemoriaDellaRiga(string $progetto, string $riga, string $persona): array
    {
        return array_filter($this->progettiDiProject[$progetto]['promemoria_delle_righe'] ?? [], fn (array $p) => $p['riga_id'] === $riga && ! $p['tolto']
            && ($p['utente_id'] === $persona || $p['creato_da'] === $persona));
    }

    /**
     * La fine di oggi di un'attività o di una milestone, o null; una fase, un riepilogo o un'altra voce è 404.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array<string, mixed>  $riga
     */
    private static function rigaDaRicordare(array $progetto, array $riga): ?string
    {
        $siRicorda = $riga['genere'] === 'milestone' || ($riga['genere'] === 'voce' && $riga['tipo'] === 'attivita');

        if (! $siRicorda || (new AlberoDiProject($progetto['righe']))->haFiglie($riga['id'])) {
            throw new Problema('non_trovato');
        }

        return self::calcoloDelPiano($progetto)['righe'][$riga['id']]['fine'] ?? null;
    }

    /** Porta i promemoria con anticipo sulla fine di oggi e fa nascere quello di partenza, una volta sola. */
    private function allineaIPromemoriaDellaRiga(string $progetto, string $riga, string $workspace): void
    {
        $suo = $this->progettiDiProject[$progetto];
        $sua = self::rigaDelProgetto($suo, $riga);
        // Un riepilogo, o una voce che non è più un'attività, non si ricorda: i suoi restano senza un momento.
        $siRicorda = ($sua['genere'] === 'milestone' || ($sua['genere'] === 'voce' && $sua['tipo'] === 'attivita')) && ! (new AlberoDiProject($suo['righe']))->haFiglie($riga);
        $fine = $siRicorda ? (self::calcoloDelPiano($suo)['righe'][$riga]['fine'] ?? null) : null;

        foreach ($suo['promemoria_delle_righe'] ?? [] as $id => $p) {
            if ($p['riga_id'] === $riga && ! $p['tolto'] && $p['anticipo'] !== null) {
                $this->progettiDiProject[$progetto]['promemoria_delle_righe'][$id] = self::allineaIlPromemoria($p, $fine, $this->istanteDelPromemoria($fine, $p['utente_id'], $p['anticipo']));
            }
        }

        $anticipo = ($this->impostazioniDiProject[$workspace] ?? self::IMPOSTAZIONI_DI_PROJECT)['promemoria_di_partenza'];
        $utente = $suo['risorse'][$sua['responsabile_risorsa_id'] ?? '']['nominato']['utente_id'] ?? null;

        if ($sua['tipo'] !== 'attivita' || $fine === null || $anticipo === null || $utente === null || ! in_array($this->membri[$workspace][$utente] ?? null, self::RUOLI_DI_PROJECT, true)) {
            return;
        }

        foreach ($this->progettiDiProject[$progetto]['promemoria_delle_righe'] ?? [] as $p) {
            if ($p['riga_id'] === $riga && ($p['creato_da'] === null || (! $p['tolto'] && $p['utente_id'] === $utente && $p['anticipo'] === $anticipo))) {
                return;
            }
        }

        $nato = self::allineaIlPromemoria(self::promemoriaNuovo($riga, $utente, null, $anticipo, null), $fine, $this->istanteDelPromemoria($fine, $utente, $anticipo));
        $this->progettiDiProject[$progetto]['promemoria_delle_righe'][$nato['id']] = $nato;
    }

    /** @return array<string, mixed> */
    private static function promemoriaNuovo(string $riga, string $utente, ?string $creatoDa, ?int $anticipo, ?CarbonImmutable $il): array
    {
        return [
            'id' => self::id(), 'riga_id' => $riga, 'utente_id' => $utente, 'creato_da' => $creatoDa, 'anticipo' => $anticipo, 'il' => $il,
            'giorno' => null, 'invio_il' => $il, 'saltato' => false, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'tolto' => false,
        ];
    }

    /** Le 09:00 del giorno di fine nel fuso di chi riceve, meno l'anticipo. */
    private function istanteDelPromemoria(?string $fine, string $utente, int $anticipo): ?CarbonImmutable
    {
        return $fine === null ? null : CarbonImmutable::parse($fine.' 09:00:00', $this->persone[$utente]['fuso_orario'] ?? 'UTC')->utc()->subMinutes($anticipo);
    }

    /**
     * @param  array<string, mixed>  $promemoria
     * @return array<string, mixed>
     */
    private static function allineaIlPromemoria(array $promemoria, ?string $giorno, ?CarbonImmutable $istante): array
    {
        $promemoria['giorno'] = $giorno;
        $prima = $promemoria['invio_il'];

        if ($istante === null ? $prima === null : $prima !== null && $istante->equalTo($prima)) {
            return $promemoria;
        }

        return [...$promemoria, 'invio_il' => $istante, 'saltato' => $istante !== null && ! $istante->isFuture()];
    }

    /**
     * @param  array<string, mixed>  $promemoria
     * @return array<string, mixed>
     */
    private static function voceDelPromemoria(array $promemoria): array
    {
        return [
            'id' => $promemoria['id'], 'utente_id' => $promemoria['utente_id'], 'creato_da' => $promemoria['creato_da'], 'anticipo' => $promemoria['anticipo'],
            'il' => $promemoria['il'] === null ? null : self::iso($promemoria['il']),
            'invio_il' => $promemoria['invio_il'] === null ? null : self::iso($promemoria['invio_il']),
            'stato' => $promemoria['saltato'] ? 'saltato' : 'in_attesa', 'creato_il' => self::iso($promemoria['creato_il']),
        ];
    }
}
