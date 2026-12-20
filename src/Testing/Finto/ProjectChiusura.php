<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * La chiusura di un progetto (#4586, zr-project R-22): `project.progetti.chiusura.*`. Tutti gli effetti dipendono da `chiuso_il`, non
 * dallo stato: un progetto «chiuso» dai soli gate si scrive ancora.
 */
trait ProjectChiusura
{
    /**
     * Ciò che si scrive anche a progetto chiuso: eliminarlo, riaprirlo, e la ricerca delle voci, che legge; revocare un link, e crearne uno (che a
     * progetto chiuso è ammesso solo su un documento emesso: lo guarda `creaLinkDiProject`, dopo il corpo, come il backoffice). La verifica di un
     * beneficio e il suo annullamento (#4863): il resto lo rifiutano `modificaRigaDelMetodo` e `annullaScritturaDiProject`.
     */
    private const SCRIVONO_ANCHE_A_PROGETTO_CHIUSO = [
        'project.progetti.elimina', 'project.progetti.chiusura.conferma.elimina', 'project.progetti.voci.ricerca.crea',
        'project.progetti.link.crea', 'project.progetti.link.elimina',
        'project.progetti.benefici.modifica', 'project.progetti.scritture.annullamento.crea',
    ];

    /**
     * Il middleware `ProgettoAperto` del backoffice: a progetto chiuso ogni scrittura di `project.progetti.{progetto}.*` è 409. La
     * ripetizione di una creazione già riuscita ritrova la sua risposta.
     *
     * @param  array<string, mixed>  $progetto
     */
    private function pretendiProgettoAperto(array $progetto): void
    {
        $operazione = (string) $this->operazioneInCorso;

        if (($progetto['chiuso_il'] ?? null) === null || $this->metodoInCorso === 'GET' || ! str_starts_with($operazione, 'project.progetti.')
            || in_array($operazione, self::SCRIVONO_ANCHE_A_PROGETTO_CHIUSO, true) || $this->eUnaRipetizione($operazione, $progetto['workspace'])) {
            return;
        }

        throw new Problema('progetto_chiuso');
    }

    private function eUnaRipetizione(string $operazione, string $workspace): bool
    {
        if ($this->chiaveInCorso === null || $this->richiestaInCorso === null) {
            return false;
        }

        // La risposta ricordata è di chi l'ha avuta e finché non scade: un altro con la stessa chiave scriverebbe davvero.
        $nome = implode(':', [$this->autentica($this->richiestaInCorso)['persona'], $operazione, $workspace, hash('sha256', $this->chiaveInCorso)]);

        return ($this->ricordate[$nome]['scade'] ?? 0) > now()->getTimestamp();
    }

    /** @return array{0: array<string, mixed>, 1: array{persona: string, accesso: string, workspace: string}} il progetto col piano, per chi lo gestisce */
    private function chiusuraDiChiGestisce(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);

        return [$suo, $chi];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraChiusuraDiProject(Request $richiesta, string $progetto): array
    {
        [$suo, $chi] = $this->chiusuraDiChiGestisce($richiesta, $progetto);

        return [200, ['data' => $this->vistaDellaChiusura($suo, $chi)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaChiusuraDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        [$suo, $chi] = $this->chiusuraDiChiGestisce($richiesta, $progetto);
        $campi = $this->modificaCrm($corpo, ['costi_consuntivati' => ['bail', 'required', 'boolean:strict']]);

        // Messo di nuovo sugli stessi costi non cambia niente. Tolto si cancella sempre: anche caduto, non deve tornare.
        if (! $campi['costi_consuntivati'] || ! self::costiConsuntivatiDiProject($suo)) {
            $suo['costi_consuntivati'] = $campi['costi_consuntivati'] ? self::improntaDeiCosti($suo) : null;
            $suo = $this->salvaProgetto($suo, $chi);
        }

        return [200, ['data' => $this->vistaDellaChiusura($suo, $chi)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function accettaDeliverableDiProject(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoColPiano($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.chiusura.accettazione.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoColPiano($chi['workspace'], $progetto);
            $this->soloChiRegistraAiGate($suo, $chi);
            $this->testi->validaCorpo($corpo, []);

            // Registrata, resta com'è.
            if (($suo['accettazione'] ?? null) === null) {
                $nomine = self::chiDecideAiGate($suo);

                if ($nomine === []) {
                    throw new Problema('gate_senza_approvatore');
                }

                $comitato = $suo['decide'] === 'comitato';
                $sua = array_values(array_filter($nomine, fn (array $n) => $n['campo'] === 'utente_id' && $n['valore'] === $chi['persona']))[0] ?? null;
                $nomina = $comitato ? $sua : ($sua ?? $nomine[0]);
                $utente = ($nomina['campo'] ?? null) === 'utente_id' ? $nomina['valore'] : null;
                $decisore = $comitato ? null : $nomina['nominativo_id'];
                $oggi = $this->oggiDi($chi['persona']);
                $sue = array_filter($this->vociDelRegistro($suo['id'], 'decisioni'), fn (array $voce) => $voce['origine'] === 'accettazione');
                $ultima = $sue === [] ? null : $sue[max(array_keys($sue))];
                // Tolta e rimessa nello stesso giorno dallo stesso decisore, la riga che c'è basta.
                $giaScritta = $ultima !== null && $ultima['nominato_id'] === $decisore && $ultima['dati']['data'] === $oggi && $ultima['dati']['esito']['comitato'] === $comitato;

                if (! $giaScritta && count(array_filter($this->vociDelRegistro($suo['id'], 'decisioni'), fn (array $voce) => ! $voce['derivata'])) >= self::RIGHE_PER_REGISTRO) {
                    throw new Problema('limite_raggiunto', estensioni: ['limite' => self::RIGHE_PER_REGISTRO], limite: 'righe_per_registro');
                }

                $suo['accettazione'] = [
                    'il' => now()->toImmutable()->startOfMillisecond(), 'decisore_id' => $decisore, 'comitato' => $comitato,
                    'decisore_gestisce' => $utente !== null && in_array($this->membri[$chi['workspace']][$utente] ?? null, self::RUOLI_DI_PROJECT, true)
                        && $this->accessoAlProgetto($suo, [...$chi, 'persona' => $utente]) === 'gestisce',
                    'registrata_da' => $comitato || $sua === null ? $chi['persona'] : null,
                ];
                $suo = $this->salvaProgetto($suo, $chi);

                if (! $giaScritta) {
                    $this->rigaDiRegistroNataDaSola($suo, 'decisioni', ['nominato_id' => $decisore], [
                        'testo' => null, 'data' => $oggi, 'riferimento' => null, 'esito' => ['comitato' => $comitato],
                    ], origine: 'accettazione');
                }
            }

            return [201, ['data' => ['il' => self::iso($suo['accettazione']['il'])]], []];
        });
    }

    /** La toglie chi può registrarla. La riga nelle Decisioni resta: è stata. @return array{int, null} */
    private function togliAccettazioneDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoColPiano($chi['workspace'], $progetto);
        $this->soloChiRegistraAiGate($suo, $chi);
        $suo['accettazione'] = null;
        $this->salvaProgetto($suo, $chi);

        return [204, null];
    }

    /**
     * Chiude in un atto solo: con le cinque voci a posto (in Scrum senza condizioni), ritira le richieste aperte e rimette in
     * preparazione i gate richiesti.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function chiudiProgetto(Request $richiesta, array $corpo, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $impronta = ['corpo' => $corpo, 'percorso' => ['progetto' => $progetto]];

        return $this->conIdempotenza($richiesta, 'project.progetti.chiusura.conferma.crea', $chi, $impronta, function () use ($chi, $corpo, $progetto) {
            $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $this->testi->validaCorpo($corpo, []);
            $ora = now()->toImmutable()->startOfMillisecond();

            if ($suo['tipo'] !== 'scrum') {
                $manca = array_keys(array_filter($this->vistaDellaChiusura($suo, $chi)['voci'], fn (array $voce) => ! $voce['a_posto']));

                if ($manca !== []) {
                    throw new Problema('chiusura_non_pronta', estensioni: ['manca' => $manca]);
                }

                foreach ($this->richiesteDiProject as $id => $una) {
                    if ($una['progetto'] === $suo['id'] && in_array($una['stato'], self::RICHIESTE_APERTE, true)) {
                        $this->richiesteDiProject[$id]['stato'] = 'ritirata';
                    }
                }

                foreach ($suo['righe'] as $id => $riga) {
                    if ($riga['tipo'] === 'gate' && ($riga['gate_stato'] ?? null) === 'richiesto') {
                        $suo['righe'][$id] = [...$riga, ...self::CAMPI_DEL_GATE, 'aggiornata_il' => $ora];
                    }
                }
            } elseif (array_filter($suo['sprint'] ?? [], fn (array $s) => $s['stato'] === 'attivo') !== []) {
                // Uno Sprint attivo si chiude prima (#4718): il progetto resta aperto e non si scrive niente.
                throw new Problema('sprint_attivo');
            }

            // I voti sulla stima ancora aperti si chiudono senza stima: la riapertura non li riporta.
            $suo['stime'] = [];
            $suo = [...$suo, 'chiuso_il' => $ora, 'chiuso_da' => $chi['persona'], 'riaperto_il' => null];

            if ($suo['tipo'] === 'scrum') {
                $suo['stato'] = 'chiuso';
            }

            $suo = $this->salvaProgetto($suo, $chi);
            $this->chiusuraInCronologia($suo, $chi, null, true);

            return [201, ['data' => ['chiuso_il' => self::iso($ora)]], []];
        });
    }

    /** Riapre. Su un progetto che non è chiuso non c'è niente da fare. @return array{int, null} */
    private function riapriProgetto(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);

        if (($suo['chiuso_il'] ?? null) !== null) {
            $suo = [...$suo, 'chiuso_il' => null, 'chiuso_da' => null, 'riaperto_il' => now()->toImmutable()->startOfMillisecond()];

            // Lo stato di Scrum viene dagli Sprint.
            if ($suo['tipo'] === 'scrum') {
                $suo['stato'] = 'nessuno_sprint';
            }

            $suo = $this->salvaProgetto($suo, $chi);
            $this->chiusuraInCronologia($suo, $chi, true, null);
        }

        return [204, null];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function chiusuraInCronologia(array $progetto, array $chi, ?bool $prima, ?bool $dopo): void
    {
        $this->cronologieDiProject[$progetto['id']][] = [
            'id' => self::id(), 'creata_il' => now()->toImmutable()->startOfMillisecond(), 'autore_id' => $chi['persona'],
            'oggetto_tipo' => 'progetto', 'oggetto_id' => $progetto['id'], 'oggetto_nome' => $progetto['nome'], 'nominativo' => null,
            'dato' => 'chiusura', 'gruppo' => null, 'prima' => $prima, 'dopo' => $dopo, 'via' => 'libero',
        ];
    }

    /**
     * Registra, o toglie, chi decide ai gate, o chi gestisce a nome suo.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function puoRegistrareAiGate(array $progetto, array $chi): bool
    {
        return self::puoDecidereAiGate($progetto, $chi['persona']) || $this->accessoAlProgetto($progetto, $chi) === 'gestisce';
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function soloChiRegistraAiGate(array $progetto, array $chi): void
    {
        if (! $this->puoRegistrareAiGate($progetto, $chi)) {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * «Deliverable accettati», nella vista e sul gate di chiusura.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function voceAccettazioneDeiDeliverable(array $progetto, array $chi): array
    {
        $sua = $progetto['accettazione'] ?? null;

        return [
            'a_posto' => $sua !== null,
            'il' => $sua === null ? null : self::iso($sua['il']),
            'decisore' => $this->nomeDelNominativo($sua['decisore_id'] ?? null, $progetto['workspace']),
            'comitato' => $sua['comitato'] ?? false,
            'registrata_da' => $this->personaDiUnProgetto($progetto['workspace'], $sua['registrata_da'] ?? null),
            'decisore_gestisce' => $sua['decisore_gestisce'] ?? false,
            'posso_registrare' => ($progetto['chiuso_il'] ?? null) === null && $this->puoRegistrareAiGate($progetto, $chi),
        ];
    }

    /** La riga del gate dell'ultima fase, com'è il piano adesso. @param array<string, mixed> $progetto */
    private static function gateDiChiusuraDiProject(array $progetto): ?string
    {
        $fasi = self::fasiDiProject(new AlberoDiProject($progetto['righe']));

        return $fasi === [] ? null : (self::gatePerFase($progetto)[$fasi[count($fasi) - 1]] ?? null);
    }

    /** I costi effettivi riga per riga, eliminate comprese: cambia se cambia un costo. @param array<string, mixed> $progetto */
    private static function improntaDeiCosti(array $progetto): string
    {
        $spese = [];

        foreach ($progetto['righe'] + ($progetto['righe_eliminate'] ?? []) as $id => $riga) {
            $speso = self::spesoDellaRiga($progetto, $riga);

            if ($speso !== null) {
                $spese[$id] = $speso;
            }
        }

        ksort($spese);

        return hash('sha256', (string) json_encode($spese));
    }

    /** Il segno vale finché i costi effettivi sono quelli di quando fu messo. @param array<string, mixed> $progetto */
    private static function costiConsuntivatiDiProject(array $progetto): bool
    {
        return ($progetto['costi_consuntivati'] ?? null) !== null && $progetto['costi_consuntivati'] === self::improntaDeiCosti($progetto);
    }

    /**
     * La vista «Chiusura»: le cinque voci e ciò che chiudendo si ritira.
     *
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array{voci: array<string, array<string, mixed>>, si_ritirano: array<string, list<array<string, mixed>>>}
     */
    private function vistaDellaChiusura(array $progetto, array $chi): array
    {
        $albero = new AlberoDiProject($progetto['righe']);
        $rischi = $this->vociDelRegistro($progetto['id'], 'rischi');
        $questioni = $this->vociDelRegistro($progetto['id'], 'questioni');
        $scritte = count($rischi) + count($questioni);
        $aperte = count(array_filter($rischi, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'chiuso'))
            + count(array_filter($questioni, fn (array $voce) => ($voce['dati']['stato'] ?? null) !== 'risolta'));
        $lezioni = count($this->vociDelRegistro($progetto['id'], 'lezioni'));
        $eliminata = self::spesaEliminataDiProject($progetto);
        $radici = array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga), $albero->figlie(null));
        $attivita = array_filter($progetto['righe'], fn (array $riga) => self::eUnAttivita($albero, $riga));
        $bac = (int) self::sommaDiProject([
            (int) self::sommaDiProject(array_map(fn (array $riga) => self::contiDellaRiga($progetto, $albero, $riga)['budget'], array_values($attivita))),
            $progetto['riserva'], ...self::riserveDelleRighe($progetto, $albero),
        ]);
        $gate = self::gateDiChiusuraDiProject($progetto);
        $denaro = fn (?int $importo) => self::denaroDiProject($progetto, $importo);
        $senzaCosto = $inAttesa = [];

        foreach ($albero->ordine() as $id) {
            $riga = $progetto['righe'][$id];

            if (self::eUnAttivita($albero, $riga) && self::contiDellaRiga($progetto, $albero, $riga)['effettivo'] === null) {
                $senzaCosto[] = ['riga_id' => $id, 'codice' => $albero->codice($id), 'nome' => $riga['nome']];
            }

            if ($riga['tipo'] === 'gate' && ($riga['gate_stato'] ?? null) === 'richiesto') {
                $inAttesa[] = ['riga_id' => $id, 'nome' => $riga['nome']];
            }
        }

        $aperteDaRitirare = array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $progetto['id'] && in_array($r['stato'], self::RICHIESTE_APERTE, true));
        $numeri = array_column($aperteDaRitirare, 'numero');
        sort($numeri);

        return [
            'voci' => [
                'deliverable' => $this->voceAccettazioneDeiDeliverable($progetto, $chi),
                'registri' => ['a_posto' => $scritte > 0 && $aperte === 0, 'aperte' => $aperte, 'scritte' => $scritte],
                'lezioni' => ['a_posto' => $lezioni > 0, 'quante' => $lezioni],
                'costi' => [
                    'a_posto' => self::costiConsuntivatiDiProject($progetto),
                    'ac' => $denaro(self::sommaDiProject([...array_column($radici, 'effettivo'), $eliminata])),
                    'bac' => $denaro($bac),
                    'scostamento' => $denaro(self::sommaDiProject([...array_column($radici, 'scostamento'), $eliminata])),
                    'senza_costo' => $senzaCosto,
                ],
                'gate' => [
                    'a_posto' => $gate !== null && ($progetto['righe'][$gate]['gate_stato'] ?? null) === 'approvato',
                    'riga_id' => $gate,
                    'nome' => $gate === null ? null : $progetto['righe'][$gate]['nome'],
                ],
            ],
            'si_ritirano' => [
                'richieste' => array_map(fn (int $numero) => ['numero' => $numero], $numeri),
                'gate' => $inAttesa,
            ],
        ];
    }
}
