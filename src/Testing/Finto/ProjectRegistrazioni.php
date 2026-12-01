<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * Le ore registrate nel backoffice finto (#4597, zr-project R-14): `project.progetti.registrazioni.elenca` e
 * `project.progetti.righe.registrazioni.crea` ed `.elimina`, con le regole di RegistrazioniController. Stanno nel progetto, in
 * `registrazioni`, per id; di una riga eliminata restano e non si vedono. Il finto non emette gli eventi.
 */
trait ProjectRegistrazioni
{
    private const REGISTRAZIONI_PER_RIGA = 1000;

    /** @return array{int, array<string, mixed>} */
    private function elencaRegistrazioni(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $riga = self::query($richiesta)['riga_id'] ?? null;
        $riga = is_string($riga) ? strtolower($riga) : null;
        $voci = function () use ($suo, $chi, $riga) {
            $suo = $this->progettoColPiano($chi['workspace'], $suo['id']);
            $gestisce = $this->accessoAlProgetto($suo, $chi) === 'gestisce';

            return array_values(array_filter($suo['registrazioni'] ?? [], fn (array $r) => isset($suo['righe'][$r['riga_id']])
                && ($gestisce || $r['autore'] === $chi['persona']) && ($riga === null || $r['riga_id'] === $riga)));
        };
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'limite' => ['sometimes', 'integer', 'between:1,'.self::LIMITE_MASSIMO],
            'cursore' => ['sometimes', 'string', function (string $attributo, mixed $valore, \Closure $fail) use ($suo) {
                if ($this->leggiPosizione("project.progetti.registrazioni.elenca:{$suo['id']}", ['data', 'id'], $valore) === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.cursore')->translate();
                }
            }],
            'riga_id' => ['sometimes', 'string', 'max:64'],
        ]);
        $tutte = $voci();
        // Per data e poi id, dalle più recenti.
        usort($tutte, fn (array $una, array $altra) => [$altra['data'], $altra['id']] <=> [$una['data'], $una['id']]);

        if (isset($query['cursore'])) {
            $dopo = $this->leggiPosizione("project.progetti.registrazioni.elenca:{$suo['id']}", ['data', 'id'], $query['cursore']);
            $tutte = array_values(array_filter($tutte, fn (array $r) => [$r['data'], $r['id']] < [$dopo['data'] ?? '', $dopo['id'] ?? '']));
        }

        $limite = (int) ($query['limite'] ?? self::LIMITE_PREDEFINITO);
        $pagina = array_slice($tutte, 0, $limite);
        $ultima = $pagina === [] ? null : $pagina[count($pagina) - 1];

        return [200, [
            'data' => array_map(fn (array $r) => $this->registrazioneDiOre($suo, $r), $pagina),
            'successivo' => count($tutte) > $limite && $ultima !== null
                ? $this->firmaCursore("project.progetti.registrazioni.elenca:{$suo['id']}", ['data' => $ultima['data'], 'id' => $ultima['id']])
                : null,
        ]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRegistrazione(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        self::rigaDelProgetto($this->progettoColPiano($chi['workspace'], $progetto), $riga);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.righe.registrazioni.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $sua = self::rigaDelProgetto($suo, $riga);
            $albero = new AlberoDiProject($suo['righe']);

            if (! self::eUnAttivita($albero, $sua)) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.registrazione_non_su_attivita', ['attribute' => '']), 'regola' => 'valore_non_ammesso', 'pointer' => '#']]);
            }

            $risorsa = self::risorsaSullAttivita($suo, $albero, $sua, $chi['persona']) ?? throw new Problema('permesso_negato');
            $campi = $this->testi->validaCorpo($corpo, [
                'data' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
                'ore' => ['bail', 'required'],
                'nota' => ['bail', 'nullable', 'string', 'max:500'],
            ]);
            $ore = $campi['ore'];

            if (! ((is_int($ore) || is_float($ore)) && $ore > 0 && $ore <= 24 && abs($ore * 100 - round($ore * 100)) <= 1e-6 && round($ore * 100) >= 1)) {
                throw $this->erroreCrm('ore', 'regole.ore_registrate', 'formato', ['attribute' => 'ore', 'max' => 24]);
            }

            if (count(array_filter($suo['registrazioni'] ?? [], fn (array $r) => $r['riga_id'] === $sua['id'])) >= self::REGISTRAZIONI_PER_RIGA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::REGISTRAZIONI_PER_RIGA], limite: 'registrazioni_per_riga');
            }

            $id = self::id();
            $nata = [
                'id' => $id, 'riga_id' => $sua['id'], 'risorsa_id' => $risorsa['id'], 'nominativo_id' => $risorsa['nominativo_id'],
                'data' => $campi['data'], 'ore' => (int) round($ore * 100), 'nota' => $campi['nota'] ?? null,
                'autore' => $chi['persona'], 'creata_il' => self::iso(now()->toImmutable()->startOfMillisecond()),
            ];
            $this->progettiDiProject[$suo['id']]['registrazioni'][$id] = $nata;

            return [201, ['data' => $this->registrazioneDiOre($suo, $nata)], ['Location' => "/v1/project/progetti/{$suo['id']}/righe/{$sua['id']}/registrazioni/{$id}"]];
        });
    }

    /** @return array{int, null, array<string, string>} */
    private function eliminaRegistrazione(Request $richiesta, string $progetto, string $riga, string $registrazione): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $sua = self::rigaDelProgetto($suo, $riga);
        $id = strtolower($registrazione);
        $voce = $suo['registrazioni'][$id] ?? null;

        if ($voce === null || $voce['riga_id'] !== $sua['id'] || $voce['autore'] !== $chi['persona']) {
            throw new Problema('non_trovato');
        }

        unset($this->progettiDiProject[$suo['id']]['registrazioni'][$id]);

        return [204, null, []];
    }

    /** I centesimi di ora registrati su una riga. */
    private static function oreRegistrateSullaRiga(array $progetto, string $riga): int
    {
        return (int) array_sum(array_map(fn (array $r) => $r['riga_id'] === $riga ? $r['ore'] : 0, array_values($progetto['registrazioni'] ?? [])));
    }

    /** @return array<string, mixed>|null la risorsa di quella persona con cui ha l'attività */
    private static function risorsaSullAttivita(array $progetto, AlberoDiProject $albero, array $riga, string $persona): ?array
    {
        $risorse = [$riga['responsabile_risorsa_id'] ?? null, ...array_column(self::assegnazioniDellaRiga($progetto, $albero, $riga), 'risorsa_id')];

        foreach ($risorse as $id) {
            $risorsa = $id === null ? null : ($progetto['risorse'][$id] ?? null);

            if ($risorsa !== null && $risorsa['tipo'] === 'membro' && ($risorsa['nominato']['utente_id'] ?? null) === $persona) {
                return $risorsa;
            }
        }

        return null;
    }

    /** @return array<string, mixed> lo schema `RegistrazioneDiOre` */
    private function registrazioneDiOre(array $progetto, array $r): array
    {
        $autore = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => 'utente_id', 'valore' => $r['autore']], $progetto['workspace']);

        return [
            'id' => $r['id'], 'riga_id' => $r['riga_id'], 'risorsa_id' => $r['risorsa_id'],
            'risorsa' => $this->nomeDelNominativo($r['nominativo_id'], $progetto['workspace']),
            'data' => $r['data'], 'ore' => self::quantitaDiProject($r['ore']), 'nota' => $r['nota'],
            'autore' => ['utente_id' => $r['autore'], 'nome' => $autore['nome_visualizzato'], 'attiva' => $autore['attiva']],
            'creata_il' => $r['creata_il'],
        ];
    }
}
