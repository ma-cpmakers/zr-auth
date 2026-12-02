<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * La cronologia dei dati di un progetto del backoffice finto (#4547): project.progetti.cronologia.elenca e .modifica. Nel vero ogni scrittura
 * annota la sua voce; qui le voci nascono in un punto solo, dal confronto fra il progetto di prima e quello che si salva. Di un nome
 * di nomina o di risorsa resta il nominativo, che si risolve alla lettura.
 */
trait ProjectCronologia
{
    private const REGISTRATI_DEL_PROGETTO = [
        'nome' => null, 'decide' => null, 'inizio' => 'tempi', 'chiusure' => 'tempi', 'obiettivo' => 'obiettivi', 'perche' => 'obiettivi',
        'fine_desiderata' => 'obiettivi', 'budget_massimo' => 'obiettivi', 'riserva' => 'costi', 'indici_accesi' => null,
    ];

    private const REGISTRATI_DELLA_RIGA = [
        'nome' => null, 'deliverable' => 'ambito', 'dizionario' => 'ambito', 'requisiti_qualita' => null, 'durata' => 'tempi',
        'inizio_fissato' => 'tempi', 'predecessori' => 'tempi',
    ];

    /** @var array<string, list<array<string, mixed>>> le voci di ogni progetto, in ordine di nascita */
    private array $cronologieDiProject = [];

    /** @var array<string, array{string, string, string, string, string, string}> campo, valore, progetto, workspace, tipo e id della riga in cui è nato, per nominativo: anche di un progetto eliminato */
    private array $nominativiDiProject = [];

    /** @return array{int, array<string, mixed>} */
    private function elencaCronologiaDiProject(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $query = self::query($richiesta);
        $filtri = ['tipo' => $query['oggetto_tipo'] ?? null, 'id' => $query['oggetto_id'] ?? null];
        $lista = 'project.progetti.cronologia.elenca:'.$suo['id'].':'.json_encode(array_values($filtri));

        return $this->pagina($richiesta, $lista, 'id', function () use ($suo, $chi, $filtri) {
            $voci = array_filter($this->cronologieDiProject[$suo['id']] ?? [], fn (array $v) => ($filtri['tipo'] === null || $v['oggetto_tipo'] === $filtri['tipo'])
                && ($filtri['id'] === null || $v['oggetto_id'] === strtolower((string) $filtri['id'])));

            return array_values(array_map(fn (array $voce) => $this->voceDiCronologia($voce, $suo, $chi), $voci));
        }, fn (array $voce) => [$voce['id']], fn (string $id) => [$id], true, regole: [
            'oggetto_tipo' => ['sometimes', 'string', Rule::in(['progetto', 'nomina', 'risorsa', 'riga', 'assegnazione'])],
            'oggetto_id' => ['sometimes', 'string', 'max:64'],
        ]);
    }

    /**
     * Il motivo di una modifica passata per delega, una volta sola.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaCronologiaDiProject(Request $richiesta, array $corpo, string $progetto, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);

        if ($this->accessoAlProgetto($suo, $chi) !== 'gestisce') {
            throw new Problema('permesso_negato');
        }

        $indice = array_search(strtolower($id), array_column($this->cronologieDiProject[$suo['id']] ?? [], 'id'), true);

        if ($indice === false) {
            throw new Problema('non_trovato');
        }

        $motivo = $this->testi->validaCorpo($corpo, ['motivo' => ['bail', 'required', 'string', 'max:2000']])['motivo'];
        $voce = $this->cronologieDiProject[$suo['id']][$indice];

        if (($voce['via'] ?? 'libero') !== 'delega' || ($voce['motivo'] ?? null) !== null) {
            throw new Problema('motivo_non_modificabile');
        }

        $this->cronologieDiProject[$suo['id']][$indice]['motivo'] = $motivo;

        return [200, ['data' => $this->voceDiCronologia($this->cronologieDiProject[$suo['id']][$indice], $suo, $chi)]];
    }

    /** @return list<string> i dati del progetto che chi ha quell'accesso non legge */
    private static function datiNascostiDelProgetto(string $accesso): array
    {
        return match ($accesso) {
            'sponsor' => self::COSTI_DI_CHI_GESTISCE, 'membro' => ['budget_massimo', 'delega_budget_cambiamenti', ...self::COSTI_DI_CHI_GESTISCE, ...self::TOTALI_DEL_PROGETTO],
            'lettura' => ['descrizione', 'obiettivo', 'perche', 'budget_massimo', 'delega_budget_cambiamenti', ...self::COSTI_DI_CHI_GESTISCE, ...self::TOTALI_DEL_PROGETTO], default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $voce
     * @param  array<string, mixed>  $progetto
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function voceDiCronologia(array $voce, array $progetto, array $chi): array
    {
        $accesso = $this->accessoAlProgetto($progetto, $chi);
        $vede = match ($voce['oggetto_tipo']) {
            'progetto' => ! in_array($voce['dato'], self::datiNascostiDelProgetto($accesso), true),
            'riga' => $accesso === 'gestisce' || ! in_array($voce['dato'], self::COSTI_NASCOSTI_DELLA_RIGA, true),
            'assegnazione' => $accesso === 'gestisce',
            'risorsa' => $accesso === 'gestisce' || $voce['dato'] !== 'prezzo',
            'nomina' => $progetto['tipo'] === 'scrum' || $accesso !== 'lettura',
            default => true,
        };
        $nome = function (string $id) use ($progetto): array {
            [$campo, $valore] = $this->nominativiDiProject[$id];
            $letto = $this->voceNomina(['id' => '', 'funzione' => '', 'campo' => $campo, 'valore' => $valore], $progetto['workspace'])['nome_visualizzato'];

            return ['nominativo_id' => $id, 'nome' => $letto, 'rimosso' => $letto === null];
        };
        $valore = fn (mixed $v) => is_array($v) && isset($v['nominativo_id']) ? [...$v, ...$nome($v['nominativo_id'])] : $v;
        $diUnNominativo = in_array($voce['oggetto_tipo'], ['nomina', 'risorsa'], true);

        return [
            'id' => $voce['id'], 'creata_il' => self::iso($voce['creata_il']), 'autore_id' => $voce['autore_id'], 'agente' => null,
            'oggetto' => [
                'tipo' => $voce['oggetto_tipo'], 'id' => $voce['oggetto_id'],
                'nome' => match (true) {
                    ! $diUnNominativo => $voce['oggetto_nome'],
                    $voce['oggetto_tipo'] === 'nomina' && ! $vede => null,
                    default => $nome($voce['nominativo']),
                },
            ],
            'dato' => $voce['dato'], 'gruppo' => $voce['gruppo'],
            'prima' => $vede ? $valore($voce['prima']) : null, 'dopo' => $vede ? $valore($voce['dopo']) : null,
            'valori_nascosti' => ! $vede, 'motivo' => $voce['motivo'] ?? null, 'via' => $voce['via'] ?? 'libero', 'richiesta_id' => $voce['richiesta_id'] ?? null, 'decisore_gestisce' => $voce['decisore_gestisce'] ?? null,
        ];
    }

    /**
     * L'unico punto in cui un progetto si salva: annota ciò che è cambiato. `$spostata` è la riga di uno spostamento, la sola
     * scrittura che annota la posizione.
     *
     * @param  array<string, mixed>  $dopo
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function salvaProgetto(array $dopo, array $chi, ?string $spostata = null): array
    {
        $prima = $this->progettiDiProject[$dopo['id']] ?? null;
        $dopo = self::annotaMovimentiDiSprint($prima, $this->chiudiIVotiDelleVoci($prima, $dopo, $chi));
        $this->progettiDiProject[$dopo['id']] = $dopo;
        $annota = function (string $tipo, string $id, ?string $nomeOggetto, string $dato, ?string $gruppo, mixed $da, mixed $a, ?string $nominativo = null) use ($dopo, $chi): void {
            $this->cronologieDiProject[$dopo['id']][] = [
                'id' => self::id(), 'creata_il' => now()->toImmutable()->startOfMillisecond(), 'autore_id' => $chi['persona'],
                'oggetto_tipo' => $tipo, 'oggetto_id' => $id, 'oggetto_nome' => $nomeOggetto, 'nominativo' => $nominativo,
                'dato' => $dato, 'gruppo' => $gruppo, 'prima' => $da, 'dopo' => $a,
                // A piano approvato un dato controllato è passato per delega. Il 409 `fuori_delega` il finto non lo calcola.
                'via' => $gruppo !== null && isset($this->pianiInizialiDiProject[$dopo['id']]) ? 'delega' : 'libero',
                // Ciò che una richiesta autorizzata scrive, dato controllato o no, è suo.
                ...($this->richiestaCheScrive === null ? [] : ['via' => 'richiesta', 'richiesta_id' => $this->richiestaCheScrive[0], 'decisore_gestisce' => $this->richiestaCheScrive[1]]),
            ];
        };
        // Un nominativo per nomina o risorsa, come nel backoffice: lo porta la voce, e solo la coppia del responsabile nata insieme lo condivide.
        foreach (['nomina' => $dopo['nomine'], 'risorsa' => $dopo['risorse']] as $tipo => $righe) {
            foreach ($righe as $voce) {
                $campo = (string) ($voce['campo'] ?? array_key_first($voce['nominato']));
                $this->nominativiDiProject[$voce['nominativo_id']] ??= [$campo, $voce['valore'] ?? $voce['nominato'][$campo], $dopo['id'], $dopo['workspace'], $tipo, $voce['id']];
            }
        }

        $diRisorsa = fn (array $risorsa): string => $risorsa['nominativo_id'];
        // La spesa e gli importi di una riga eliminata contano ancora.
        $tolteDalPiano = array_diff_key($prima['righe'] ?? [], $dopo['righe']);

        if ($tolteDalPiano !== []) {
            $dopo['righe_eliminate'] = array_replace($dopo['righe_eliminate'] ?? [], $tolteDalPiano);
            $this->progettiDiProject[$dopo['id']] = $dopo;
        }

        if ($prima === null) {
            $annota('progetto', $dopo['id'], $dopo['nome'], 'nome', null, null, $dopo['nome']);
        } else {
            foreach (self::REGISTRATI_DEL_PROGETTO as $dato => $gruppo) {
                $diDenaro = in_array($dato, ['budget_massimo', 'riserva'], true);
                $valoreDi = fn (array $p) => $diDenaro ? self::denaroDiProject($p, $p[$dato]) : ($p[$dato] === [] ? null : $p[$dato]);
                $da = $valoreDi($prima);
                $a = $valoreDi($dopo);

                if ($da != $a) {
                    $annota('progetto', $dopo['id'], $dopo['nome'], $dato, $gruppo, $da, $a);
                }
            }

            $limitiPrima = self::delegaInCronologia($prima);

            foreach (self::delegaInCronologia($dopo) as $dato => $a) {
                $da = $limitiPrima[$dato];

                if ($da != $a) {
                    $persona = $dato === 'delega_autorita' ? ($a ?? $da)['nominativo_id'] : null;
                    $annota('progetto', $dopo['id'], $dopo['nome'], $dato, null, $da, $a, $persona);
                }
            }
        }

        $nomina = fn (array $n) => ['funzione' => $n['funzione'], 'nominativo_id' => $n['nominativo_id']];

        foreach (array_diff_key($prima['nomine'] ?? [], $dopo['nomine']) as $id => $tolta) {
            $annota('nomina', $id, null, 'nomina', null, $nomina($tolta), null, $nomina($tolta)['nominativo_id']);
        }

        foreach (array_diff_key($dopo['nomine'], $prima['nomine'] ?? []) as $id => $nata) {
            $annota('nomina', $id, null, 'nomina', null, null, $nomina($nata), $nomina($nata)['nominativo_id']);
        }

        foreach (array_diff_key($dopo['risorse'], $prima['risorse'] ?? []) as $id => $nata) {
            $annota('risorsa', $id, null, 'risorsa', 'costi', null, ['tipo' => $nata['tipo'], 'nominativo_id' => $diRisorsa($nata)], $diRisorsa($nata));
        }

        $righePrima = $prima['righe'] ?? [];
        $intera = fn (array $r) => ['genere' => $r['genere'], 'nome' => $r['nome']];

        foreach (array_diff_key($righePrima, $dopo['righe']) as $id => $tolta) {
            $annota('riga', $id, $tolta['nome'], 'riga', 'ambito', $intera($tolta), null);
        }

        $responsabile = function (?string $id) use ($prima, $dopo, $diRisorsa): ?array {
            return $id === null ? null : ['risorsa_id' => $id, 'nominativo_id' => $diRisorsa($dopo['risorse'][$id] ?? $prima['risorse'][$id])];
        };

        foreach ($dopo['righe'] as $id => $riga) {
            $era = $righePrima[$id] ?? null;

            if ($era === null) {
                $annota('riga', $id, $riga['nome'], 'riga', 'ambito', null, $intera($riga));

                continue;
            }

            if ($id === $spostata) {
                $codice = fn (array $righe) => (new AlberoDiProject($righe))->codice($id);
                $annota('riga', $id, $riga['nome'], 'posizione', 'ambito', ['padre_id' => $era['padre_id'], 'codice' => $codice($righePrima)], ['padre_id' => $riga['padre_id'], 'codice' => $codice($dopo['righe'])]);
            }

            if ($era['tipo'] !== $riga['tipo']) {
                $annota('riga', $id, $riga['nome'], 'tipo', in_array('gate', [$era['tipo'], $riga['tipo']], true) ? 'ambito' : null, $era['tipo'], $riga['tipo']);
            }

            foreach (self::REGISTRATI_DELLA_RIGA as $dato => $gruppo) {
                if (is_array($riga[$dato]) ? $era[$dato] != $riga[$dato] : $era[$dato] !== $riga[$dato]) {
                    $annota('riga', $id, $riga['nome'], $dato, $gruppo, $era[$dato], $riga[$dato]);
                }
            }

            if ($era['impegno'] !== $riga['impegno']) {
                $annota('riga', $id, $riga['nome'], 'impegno', 'costi', $era['impegno'], $riga['impegno']);
            }

            foreach (self::IMPORTI_DELLA_RIGA as $dato) {
                if ($era[$dato] !== $riga[$dato]) {
                    $annota('riga', $id, $riga['nome'], $dato, 'costi', self::denaroDiProject($dopo, $era[$dato]), self::denaroDiProject($dopo, $riga[$dato]));
                }
            }

            if ($era['responsabile_risorsa_id'] !== $riga['responsabile_risorsa_id']) {
                $da = $responsabile($era['responsabile_risorsa_id']);
                $a = $responsabile($riga['responsabile_risorsa_id']);
                $annota('riga', $id, $riga['nome'], 'responsabile', 'costi', $da, $a, ($a ?? $da)['nominativo_id']);
            }
        }

        foreach ($dopo['risorse'] as $id => $risorsa) {
            $era = $prima['risorse'][$id] ?? null;

            if ($era === null) {
                continue;
            }

            if ($era['nominato'] !== $risorsa['nominato']) {
                $annota('risorsa', $id, null, 'nome', null, ['nominativo_id' => $diRisorsa($era)], ['nominativo_id' => $diRisorsa($risorsa)], $diRisorsa($risorsa));
            }

            if ($era['prezzo'] !== $risorsa['prezzo']) {
                $importo = fn (?int $importo) => $importo === null ? null : ['importo' => $importo, 'valuta' => $dopo['valuta']];
                $annota('risorsa', $id, null, 'prezzo', 'costi', $importo($era['prezzo']), $importo($risorsa['prezzo']), $diRisorsa($risorsa));
            }
        }

        foreach (array_diff_key($prima['risorse'] ?? [], $dopo['risorse']) as $id => $tolta) {
            $annota('risorsa', $id, null, 'risorsa', 'costi', ['tipo' => $tolta['tipo'], 'nominativo_id' => $diRisorsa($tolta)], null, $diRisorsa($tolta));
        }

        // Le assegnazioni: di quelle che se ne vanno con la loro risorsa non resta una voce.
        $scritta = function (array $assegnazione, array $progetto): array {
            $voce = self::voceAssegnazione($progetto, $assegnazione);

            return ['risorsa_id' => $voce['risorsa_id'], 'quantita' => $voce['quantita']];
        };
        $nomeDellaRiga = fn (string $id) => $dopo['righe'][$id]['nome'] ?? null;
        $erano = $prima['assegnazioni'] ?? [];
        $sono = $dopo['assegnazioni'] ?? [];

        foreach (array_diff_key($erano, $sono) as $id => $tolta) {
            if (isset($dopo['risorse'][$tolta['risorsa_id']])) {
                $annota('assegnazione', $id, $nomeDellaRiga($tolta['riga_id']), 'assegnazione', 'costi', $scritta($tolta, $prima), null);
            }
        }

        foreach ($sono as $id => $assegnazione) {
            $era = $erano[$id] ?? null;

            if ($era !== $assegnazione) {
                $annota('assegnazione', $id, $nomeDellaRiga($assegnazione['riga_id']), 'assegnazione', 'costi', $era === null ? null : $scritta($era, $prima), $scritta($assegnazione, $dopo));
            }
        }

        return $dopo;
    }
}
