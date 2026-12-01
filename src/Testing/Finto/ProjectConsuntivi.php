<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * Le voci di un'attività e i loro consuntivi nel backoffice finto (#4597, zr-project R-14): `project.progetti.righe.voci.elenca` e
 * `.consuntivi.crea` e `project.progetti.consuntivi.elenca`, con le regole di ConsuntiviController e di App\Project\VociDiConsuntivo. Stanno nel progetto, in
 * `consuntivi`, per id, il solo ultimo di ogni voce; restano anche quando la riga è eliminata. Il finto non emette gli eventi.
 */
trait ProjectConsuntivi
{
    private const CONSUNTIVI_PER_ATTO = 52;

    private const MOTIVO_DEL_CONSUNTIVO = 500;

    /** @return array{int, array<string, mixed>} */
    private function elencaVociDiConsuntivo(Request $richiesta, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $tutte = (self::query($richiesta)['tutte'] ?? null) === 'true';
        [$stato, $pagina] = $this->pagina(
            $richiesta, "project.progetti.righe.voci.elenca:{$suo['id']}:{$riga}:".($tutte ? 'tutte' : 'mie'), 'ordine',
            function () use ($suo, $riga, $chi, $tutte) {
                $suo = $this->progettoColPiano($chi['workspace'], $suo['id']);
                $sua = self::rigaDelProgetto($suo, $riga);

                if ($tutte) {
                    $this->soloChiGestisceIlProgetto($suo, $chi);
                }

                $voci = self::vociDellaRiga($suo, $sua);

                return $tutte ? $voci : self::vociDi($voci, $chi['persona']);
            },
            fn (array $voce) => [$voce['ordine']], fn (string $ordine) => [$ordine],
            regole: ['tutte' => ['sometimes', 'string', 'in:true,false']],
        );
        $pagina['data'] = array_map(fn (array $voce) => $this->voceDiConsuntivo($suo, strtolower($riga), $voce, $chi), $pagina['data']);

        return [$stato, $pagina];
    }

    /** @return array{int, array<string, mixed>} */
    private function elencaConsuntivi(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        [$stato, $pagina] = $this->pagina(
            $richiesta, "project.progetti.consuntivi.elenca:{$suo['id']}", 'id',
            function () use ($suo, $chi) {
                $suo = $this->progettoColPiano($chi['workspace'], $suo['id']);
                $this->soloChiGestisceIlProgetto($suo, $chi);

                return array_values($suo['consuntivi'] ?? []);
            },
            fn (array $consuntivo) => [$consuntivo['id']], fn (string $id) => [$id],
        );
        $suo = $this->progettiDiProject[$suo['id']];
        $denaro = fn (array $importi) => self::denaroDiProject($suo, self::sommaDiProject($importi) ?? 0);
        $previsti = [];

        foreach (array_unique(array_column($suo['consuntivi'] ?? [], 'riga_id')) as $riga) {
            $previsti += self::previstiDeiConsuntivi($suo, $riga);
        }

        // Il previsto è quello di oggi: cambia col responsabile.
        $diOggi = fn (array $c) => [...$c, 'quantita_prevista' => $previsti[$c['id']]['quantita'], 'importo_previsto' => $previsti[$c['id']]['importo']];
        $tutti = array_map($diOggi, array_values($suo['consuntivi'] ?? []));
        $pagina['data'] = array_map(function (array $c) use ($suo, $chi, $denaro, $diOggi) {
            $c = $diOggi($c);
            $viva = $suo['righe'][$c['riga_id']] ?? null;

            return $this->voceDiConsuntivo($suo, $c['riga_id'], [...$c, 'consuntivo' => $c], $chi) + [
                'scostamento' => $denaro([$c['importo'] - $c['importo_previsto']]),
                'riga' => ['nome' => $viva['nome'] ?? $c['riga_nome'], 'eliminata' => $viva === null],
            ];
        }, $pagina['data']);

        return [$stato, $pagina + ['totali' => [
            'importo_previsto' => $denaro(array_column($tutti, 'importo_previsto')),
            'importo' => $denaro(array_column($tutti, 'importo')),
            'scostamento' => $denaro(array_map(fn (array $c) => $c['importo'] - $c['importo_previsto'], $tutti)),
        ]]];
    }

    /** I consuntivi di righe che stanno per essere tolte ne tengono ciò che l'elenco del progetto legge ancora: nome, responsabile e ore. */
    private static function conIlNomeDelleRighe(array $progetto, array $tolte): array
    {
        foreach ($progetto['consuntivi'] ?? [] as $id => $consuntivo) {
            if (isset($tolte[$consuntivo['riga_id']])) {
                $tolta = $progetto['righe'][$consuntivo['riga_id']];
                $progetto['consuntivi'][$id]['riga_nome'] = $tolta['nome'];
                $progetto['consuntivi'][$id]['riga_responsabile'] = $tolta['responsabile_risorsa_id'] ?? null;
                $progetto['consuntivi'][$id]['riga_ore'] = self::orePrincipaliDellaRiga($tolta);
            }
        }

        return $progetto;
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaConsuntivi(Request $richiesta, array $corpo, string $progetto, string $riga): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        self::rigaDelProgetto($this->progettoColPiano($chi['workspace'], $progetto), $riga);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto, 'riga' => $riga]];

        return $this->conIdempotenza($richiesta, 'project.progetti.righe.consuntivi.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto, $riga) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $sua = self::rigaDelProgetto($suo, $riga);
            $mie = self::vociDi(self::vociDellaRiga($suo, $sua), $chi['persona']);

            if ($mie === []) {
                throw new Problema('permesso_negato');
            }

            $campi = $this->testi->validaCorpo($corpo, [
                'consuntivi' => ['bail', 'required', 'array', 'list', 'min:1', 'max:'.self::CONSUNTIVI_PER_ATTO],
                'consuntivi.*' => ['array'],
                'consuntivi.*.voce' => ['bail', 'required', 'string', 'in:ore,altri_costi,assegnazione'],
                'consuntivi.*.assegnazione_id' => ['bail', 'nullable', 'string', 'max:64'],
                'consuntivi.*.esito' => ['bail', 'required', 'string', 'in:confermato,modificato'],
                'consuntivi.*.quantita' => [],
                'consuntivi.*.motivo' => ['bail', 'nullable', 'string', 'max:'.self::MOTIVO_DEL_CONSUNTIVO],
            ]);

            // Prima si controllano tutte, poi si scrive.
            $scritti = [];

            foreach ($campi['consuntivi'] as $n => $uno) {
                $voce = $this->voceDaConsuntivare($mie, (int) $n, $uno);

                if (isset($scritti[$voce['ordine']])) {
                    throw $this->consuntivoRifiutato((int) $n, 'voce', 'regole.voce_una_volta', 'valore_non_ammesso');
                }

                $scritti[$voce['ordine']] = [$voce, $this->valoriDelConsuntivo($suo, $voce, (int) $n, $uno)];
            }

            $nati = [];

            foreach ($scritti as [$voce, $valori]) {
                if ($voce['consuntivo'] !== null) {
                    unset($this->progettiDiProject[$suo['id']]['consuntivi'][$voce['consuntivo']['id']]);
                }

                $id = self::id();
                $nato = [
                    'id' => $id, 'riga_id' => $sua['id'], 'riga_nome' => $sua['nome'], 'voce' => $voce['voce'], 'assegnazione_id' => $voce['assegnazione_id'],
                    'risorsa_id' => $voce['risorsa_id'], 'nominativo_id' => $voce['nominativo_id'], 'misura' => $voce['misura'],
                    'divisore' => $voce['divisore'], 'prezzo_unitario' => $voce['prezzo_unitario'],
                    'quantita_prevista' => $voce['quantita_prevista'], 'importo_previsto' => $voce['importo_previsto'], ...$valori,
                    'autore' => $chi['persona'], 'istante' => self::iso(now()->toImmutable()->startOfMillisecond()),
                ];
                $this->progettiDiProject[$suo['id']]['consuntivi'][$id] = $nato;
                $nati[] = [...$voce, 'consuntivo' => $nato];
            }

            $suo = $this->progettiDiProject[$suo['id']];

            return [201, ['data' => array_map(fn (array $voce) => $this->voceDiConsuntivo($suo, $sua['id'], $voce, $chi), $nati)], []];
        });
    }

    private static function chiaveDelConsuntivo(string $voce, ?string $assegnazione, ?string $risorsa): string
    {
        return match ($voce) {
            'ore' => 'ore:'.$risorsa,
            'assegnazione' => 'assegnazione:'.$assegnazione,
            default => $voce,
        };
    }

    /** @return array<string, array<string, mixed>> i consuntivi vivi della riga, per chiave della voce */
    private static function consuntiviDellaRigaDelPiano(array $progetto, string $riga): array
    {
        $suoi = [];

        foreach ($progetto['consuntivi'] ?? [] as $consuntivo) {
            if ($consuntivo['riga_id'] === $riga) {
                $suoi[self::chiaveDelConsuntivo($consuntivo['voce'], $consuntivo['assegnazione_id'], $consuntivo['risorsa_id'])] = $consuntivo;
            }
        }

        return $suoi;
    }

    /** La spesa di una riga: quella scritta a mano, o la somma dei suoi consuntivi. */
    private static function spesoDellaRiga(array $progetto, array $riga): ?int
    {
        return $riga['costo_effettivo_manuale'] ?? self::sommaDiProject(array_column(self::consuntiviDellaRigaDelPiano($progetto, $riga['id']), 'importo'));
    }

    private static function scostamentoDeiConsuntivi(array $progetto, string $riga): ?int
    {
        $previsti = self::previstiDeiConsuntivi($progetto, $riga);

        return self::sommaDiProject(array_map(fn (array $c) => $c['importo'] - $previsti[$c['id']]['importo'], array_values(self::consuntiviDellaRigaDelPiano($progetto, $riga))));
    }

    /** Le Ore di lavoro previste di un'attività, in centesimi di ora. */
    private static function orePrincipaliDellaRiga(array $riga): int
    {
        return (int) $riga['durata'] * self::ORE_AL_GIORNO_DI_PROJECT * ($riga['impegno'] ?? self::IMPEGNO_DI_PARTENZA);
    }

    /**
     * Il previsto di oggi di ogni consuntivo di una riga, con la regola di App\Project\PrevistoDeiConsuntivi: quello fermato, salvo
     * per le Ore di lavoro quando cambia il responsabile. Chi è uscito ha ciò che ha consuntivato, mai più del fermato; chi torna,
     * le ore del piano meno quelle di chi c'è stato in mezzo.
     *
     * @return array<string, array{quantita: int, importo: int}>
     */
    private static function previstiDeiConsuntivi(array $progetto, string $riga): array
    {
        $suoi = array_values(self::consuntiviDellaRigaDelPiano($progetto, $riga));
        $viva = $progetto['righe'][$riga] ?? null;
        $ore = array_values(array_filter($suoi, fn (array $c) => $c['voce'] === 'ore'));
        $previsti = [];

        foreach ($suoi as $c) {
            $previsti[$c['id']] = ['quantita' => $c['quantita_prevista'], 'importo' => $c['importo_previsto']];
        }

        foreach ($ore as $c) {
            $responsabile = $viva === null ? ($c['riga_responsabile'] ?? null) : ($viva['responsabile_risorsa_id'] ?? null);
            $altri = array_filter($ore, fn (array $altro) => $altro['risorsa_id'] !== $c['risorsa_id']);

            if ($c['risorsa_id'] !== $responsabile) {
                $quantita = min($c['quantita'], $c['quantita_prevista']);
            } elseif (array_filter($altri, fn (array $altro) => $altro['id'] > $c['id']) !== []) {
                $piano = $viva === null ? ($c['riga_ore'] ?? 0) : self::orePrincipaliDellaRiga($viva);
                $quantita = min($c['quantita_prevista'], max(0, $piano - (int) array_sum(array_column($altri, 'quantita'))));
            } else {
                continue;
            }

            if ($quantita !== $c['quantita_prevista']) {
                $previsti[$c['id']] = ['quantita' => $quantita, 'importo' => self::perDiProject((int) $c['prezzo_unitario'], $quantita, $c['divisore'])];
            }
        }

        return $previsti;
    }

    /** @return list<array<string, mixed>> le voci di un'attività com'è adesso, con di chi è ciascuna: ore, altri costi, assegnazioni per id */
    private static function vociDellaRiga(array $progetto, array $riga): array
    {
        $albero = new AlberoDiProject($progetto['righe']);

        if (! self::eUnAttivita($albero, $riga)) {
            return [];
        }

        $consuntivi = self::consuntiviDellaRigaDelPiano($progetto, $riga['id']);
        $responsabile = $progetto['risorse'][$riga['responsabile_risorsa_id'] ?? ''] ?? null;
        // La persona del team dietro una risorsa; `null` per un esterno e per ciò che non è una persona.
        $delTeam = fn (?array $r) => ($r['tipo'] ?? null) === 'membro' ? ($r['nominato']['utente_id'] ?? null) : null;
        $delResponsabile = $delTeam($responsabile);

        $previsti = self::previstiDeiConsuntivi($progetto, $riga['id']);

        $voce = function (string $ordine, string $voce, ?string $assegnazione, ?array $risorsa, ?string $utente, array $previsto) use ($consuntivi, $previsti) {
            $suo = $consuntivi[self::chiaveDelConsuntivo($voce, $assegnazione, $risorsa['id'] ?? null)] ?? null;

            if ($suo !== null) {
                $previsto = [$suo['misura'], $suo['divisore'], $suo['prezzo_unitario'], $previsti[$suo['id']]['quantita'], $previsti[$suo['id']]['importo']];
            }

            return [
                'ordine' => $ordine, 'voce' => $voce, 'assegnazione_id' => $assegnazione, 'risorsa_id' => $risorsa['id'] ?? null,
                'nominativo_id' => $risorsa['nominativo_id'] ?? null, 'utente_id' => $utente, 'misura' => $previsto[0], 'divisore' => $previsto[1],
                'prezzo_unitario' => $previsto[2], 'quantita_prevista' => $previsto[3], 'importo_previsto' => $previsto[4], 'consuntivo' => $suo,
            ];
        };
        $voci = [];

        if ($responsabile !== null) {
            // Ciò che hanno già consuntivato i responsabili di prima non si prevede due volte.
            $diPrima = array_sum(array_map(fn (array $c) => $c['voce'] === 'ore' && $c['risorsa_id'] !== $responsabile['id'] ? $c['quantita'] : 0, array_values($consuntivi)));
            $ore = max(0, (int) $riga['durata'] * self::ORE_AL_GIORNO_DI_PROJECT * ($riga['impegno'] ?? self::IMPEGNO_DI_PARTENZA) - $diPrima);
            $prezzo = (int) $responsabile['prezzo'];
            $voci[] = $voce('0', 'ore', null, $responsabile, $delResponsabile, ['ore', 100, $prezzo, $ore, self::perDiProject($prezzo, $ore)]);
        }

        if ($riga['altri_costi'] !== null) {
            $voci[] = $voce('1', 'altri_costi', null, null, $delResponsabile, ['importo', 100, null, $riga['altri_costi'], $riga['altri_costi']]);
        }

        foreach (self::assegnazioniDellaRiga($progetto, $albero, $riga) as $assegnazione) {
            $risorsa = $progetto['risorse'][$assegnazione['risorsa_id']] ?? null;

            if ($risorsa === null) {
                continue;
            }

            $importo = self::costoDellAssegnazione($progetto, $assegnazione);
            $prezzo = (int) $risorsa['prezzo'];
            $previsto = match ($risorsa['tipo']) {
                'costo' => ['importo', 100, null, $importo, $importo],
                'materiale' => ['unita', 100, $prezzo, (int) $assegnazione['quantita'], $importo],
                default => ['ore', $risorsa['tipo'] === 'attrezzatura' && $risorsa['unita'] === 'giorno' ? 100 * self::ORE_AL_GIORNO_DI_PROJECT : 100, $prezzo, (int) $assegnazione['quantita'], $importo],
            };
            $voci[] = $voce('2:'.$assegnazione['id'], 'assegnazione', $assegnazione['id'], $risorsa,
                $risorsa['tipo'] === 'membro' ? $delTeam($risorsa) : $delResponsabile, $previsto);
        }

        return $voci;
    }

    /**
     * @param  list<array<string, mixed>>  $voci
     * @return list<array<string, mixed>>
     */
    private static function vociDi(array $voci, string $persona): array
    {
        return array_values(array_filter($voci, fn (array $v) => $v['utente_id'] === $persona));
    }

    /**
     * Lo schema `VoceDiConsuntivo`: chi non gestisce non legge il denaro di una voce in ore.
     *
     * @return array<string, mixed>
     */
    private function voceDiConsuntivo(array $progetto, string $riga, array $voce, array $chi): array
    {
        $vedeIlDenaro = $voce['misura'] !== 'ore' || $this->accessoAlProgetto($progetto, $chi) === 'gestisce';
        $quantita = fn (int $quanta) => $voce['misura'] === 'importo' ? self::denaroDiProject($progetto, $quanta) : self::quantitaDiProject($quanta);
        $importo = fn (?int $suo) => $vedeIlDenaro ? self::denaroDiProject($progetto, $suo) : null;
        $consuntivo = $voce['consuntivo'];
        $autore = $consuntivo === null ? null : $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => 'utente_id', 'valore' => $consuntivo['autore']], $progetto['workspace']);

        return [
            'riga_id' => $riga,
            'voce' => $voce['voce'],
            'assegnazione_id' => $voce['assegnazione_id'],
            'risorsa_id' => $voce['risorsa_id'],
            'risorsa' => $this->nomeDelNominativo($voce['nominativo_id'], $progetto['workspace']),
            'quantita_prevista' => $quantita($voce['quantita_prevista']),
            'importo_previsto' => $importo($voce['importo_previsto']),
            'prezzo_unitario' => $importo($voce['prezzo_unitario']),
            'quantita' => $consuntivo === null ? null : $quantita($consuntivo['quantita']),
            'importo' => $consuntivo === null ? null : $importo($consuntivo['importo']),
            'esito' => $consuntivo['esito'] ?? null,
            'motivo' => $consuntivo['motivo'] ?? null,
            'autore' => $consuntivo === null ? null : ['utente_id' => $consuntivo['autore'], 'nome' => $autore['nome_visualizzato'], 'attiva' => $autore['attiva']],
            'istante' => $consuntivo['istante'] ?? null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $mie
     * @param  array<string, mixed>  $uno
     * @return array<string, mixed>
     */
    private function voceDaConsuntivare(array $mie, int $n, array $uno): array
    {
        $assegnazione = isset($uno['assegnazione_id']) ? strtolower($uno['assegnazione_id']) : null;

        if (($uno['voce'] === 'assegnazione') !== ($assegnazione !== null)) {
            throw $this->consuntivoRifiutato($n, 'assegnazione_id', 'regole.assegnazione_del_consuntivo', 'valore_non_ammesso');
        }

        foreach ($mie as $voce) {
            if ($voce['voce'] === $uno['voce'] && $voce['assegnazione_id'] === $assegnazione) {
                return $voce;
            }
        }

        throw $this->consuntivoRifiutato($n, 'voce', 'regole.voce_tua', 'non_trovato');
    }

    /**
     * @param  array<string, mixed>  $uno
     * @return array{esito: string, motivo: string|null, quantita: int, importo: int}
     */
    private function valoriDelConsuntivo(array $progetto, array $voce, int $n, array $uno): array
    {
        $modificato = $uno['esito'] === 'modificato';
        $motivo = $uno['motivo'] ?? null;

        if ($modificato !== ($motivo !== null)) {
            throw $this->consuntivoRifiutato($n, 'motivo', $modificato ? 'regole.motivo_del_consuntivo' : 'regole.motivo_solo_se_modificato', $modificato ? 'obbligatorio' : 'valore_non_ammesso');
        }

        $quantita = isset($uno['quantita']) ? $this->quantitaDelConsuntivo($progetto, $voce['misura'], $n, $uno['quantita']) : null;

        if ($modificato && $quantita === null) {
            throw $this->consuntivoRifiutato($n, 'quantita', 'regole.quantita_del_consuntivo', 'obbligatorio');
        }

        if (! $modificato && $quantita !== null && $quantita !== $voce['quantita_prevista']) {
            throw $this->consuntivoRifiutato($n, 'quantita', 'regole.quantita_del_previsto', 'valore_non_ammesso');
        }

        $quantita ??= $voce['quantita_prevista'];

        return [
            'esito' => $uno['esito'],
            'motivo' => $motivo,
            'quantita' => $quantita,
            'importo' => match (true) {
                ! $modificato => $voce['importo_previsto'],
                $voce['misura'] === 'importo' => $quantita,
                default => self::perDiProject((int) $voce['prezzo_unitario'], $quantita, $voce['divisore']),
            },
        ];
    }

    private function quantitaDelConsuntivo(array $progetto, string $misura, int $n, mixed $scritta): int
    {
        if ($misura === 'importo') {
            $va = is_array($scritta) && count($scritta) === 2 && is_int($scritta['importo'] ?? null)
                && $scritta['importo'] >= 0 && $scritta['importo'] <= 1_000_000_000_000 && ($scritta['valuta'] ?? null) === $progetto['valuta'];

            return $va ? $scritta['importo'] : throw $this->consuntivoRifiutato($n, 'quantita', 'regole.importo_del_consuntivo', 'formato');
        }

        $va = (is_int($scritta) || is_float($scritta)) && $scritta >= 0 && $scritta <= self::QUANTITA_DI_PROJECT && abs($scritta * 100 - round($scritta * 100)) <= 1e-6;

        return $va ? (int) round($scritta * 100) : throw $this->consuntivoRifiutato($n, 'quantita', 'regole.numero_del_consuntivo', 'formato');
    }

    private function consuntivoRifiutato(int $n, string $campo, string $chiave, string $regola): Problema
    {
        return $this->erroreCrm("consuntivi.{$n}.{$campo}", $chiave, $regola, ['attribute' => "consuntivi.{$n}.{$campo}", 'max' => self::QUANTITA_DI_PROJECT]);
    }
}
