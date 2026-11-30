<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * La cronologia dei dati di un progetto del backoffice finto (#4547): project.progetti.cronologia.elenca. Nel vero ogni scrittura
 * annota la sua voce; qui le voci nascono in un punto solo, dal confronto fra il progetto di prima e quello che si salva. Di un nome
 * di nomina o di risorsa resta il nominativo, che si risolve alla lettura.
 */
trait ProjectCronologia
{
    private const REGISTRATI_DEL_PROGETTO = [
        'nome' => null, 'decide' => null, 'inizio' => 'tempi', 'chiusure' => 'tempi', 'obiettivo' => 'obiettivi', 'perche' => 'obiettivi',
        'fine_desiderata' => 'obiettivi', 'budget_massimo' => 'obiettivi',
    ];

    private const REGISTRATI_DELLA_RIGA = [
        'nome' => null, 'deliverable' => 'ambito', 'dizionario' => 'ambito', 'requisiti_qualita' => null, 'durata' => 'tempi',
        'inizio_fissato' => 'tempi', 'predecessori' => 'tempi',
    ];

    /** @var array<string, list<array<string, mixed>>> le voci di ogni progetto, in ordine di nascita */
    private array $cronologieDiProject = [];

    /** @var array<string, array{string, string}> chi sta dietro un nominativo: il campo e il valore, per id */
    private array $nominativiDiProject = [];

    /** @var array<string, string> l'id del nominativo di ogni campo e valore, per progetto */
    private array $idDeiNominativi = [];

    /** @var array<string, string> il workspace di ogni progetto con nominativi: la ricerca trova anche quelli di un progetto eliminato */
    private array $workspaceDeiNominativi = [];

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
            'oggetto_tipo' => ['sometimes', 'string', Rule::in(['progetto', 'nomina', 'risorsa', 'riga'])],
            'oggetto_id' => ['sometimes', 'string', 'max:64'],
        ]);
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
            'progetto' => ! in_array($voce['dato'], match ($accesso) {
                'membro' => ['budget_massimo'], 'lettura' => ['obiettivo', 'perche', 'budget_massimo'], default => [],
            }, true),
            'risorsa' => $accesso === 'gestisce' || $voce['dato'] !== 'prezzo',
            'nomina' => $accesso !== 'lettura',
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
            'valori_nascosti' => ! $vede, 'motivo' => null, 'via' => 'libero', 'richiesta_id' => null, 'decisore_gestisce' => null,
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
        $this->progettiDiProject[$dopo['id']] = $dopo;
        $annota = function (string $tipo, string $id, ?string $nomeOggetto, string $dato, ?string $gruppo, mixed $da, mixed $a, ?string $nominativo = null) use ($dopo, $chi): void {
            $this->cronologieDiProject[$dopo['id']][] = [
                'id' => self::id(), 'creata_il' => now()->toImmutable()->startOfMillisecond(), 'autore_id' => $chi['persona'],
                'oggetto_tipo' => $tipo, 'oggetto_id' => $id, 'oggetto_nome' => $nomeOggetto, 'nominativo' => $nominativo,
                'dato' => $dato, 'gruppo' => $gruppo, 'prima' => $da, 'dopo' => $a,
            ];
        };
        $this->workspaceDeiNominativi[$dopo['id']] = $dopo['workspace'];
        $nominativo = function (string $campo, string $valore) use ($dopo): string {
            $chiave = $dopo['id'].'|'.$campo.'|'.$valore;

            if (! isset($this->idDeiNominativi[$chiave])) {
                $this->idDeiNominativi[$chiave] = self::id();
                $this->nominativiDiProject[$this->idDeiNominativi[$chiave]] = [$campo, $valore];
            }

            return $this->idDeiNominativi[$chiave];
        };
        $diRisorsa = function (array $risorsa) use ($nominativo): string {
            $campo = (string) array_key_first($risorsa['nominato']);

            return $nominativo($campo, $risorsa['nominato'][$campo]);
        };
        $budget = fn (array $p) => $p['budget_massimo'] === null ? null : ['importo' => $p['budget_massimo'], 'valuta' => $p['valuta']];

        if ($prima === null) {
            $annota('progetto', $dopo['id'], $dopo['nome'], 'nome', null, null, $dopo['nome']);
        } else {
            foreach (self::REGISTRATI_DEL_PROGETTO as $dato => $gruppo) {
                $da = $dato === 'budget_massimo' ? $budget($prima) : ($prima[$dato] === [] ? null : $prima[$dato]);
                $a = $dato === 'budget_massimo' ? $budget($dopo) : ($dopo[$dato] === [] ? null : $dopo[$dato]);

                if ($da != $a) {
                    $annota('progetto', $dopo['id'], $dopo['nome'], $dato, $gruppo, $da, $a);
                }
            }
        }

        $nomina = fn (array $n) => ['funzione' => $n['funzione'], 'nominativo_id' => $nominativo($n['campo'], $n['valore'])];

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

        return $dopo;
    }
}
