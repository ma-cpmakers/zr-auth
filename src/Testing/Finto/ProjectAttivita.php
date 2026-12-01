<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;

/**
 * project.attivita.elenca nel backoffice finto (#4574, zr-project R-11): le regole di App\Project\MieAttivita.
 */
trait ProjectAttivita
{
    /** I giorni lavorativi di una finestra, al più (App\Http\Requests\MieAttivitaRequest). */
    private const GIORNI_DELLE_MIE_ATTIVITA = 260;

    /** @return array{int, array<string, mixed>} */
    private function elencaLeMieAttivita(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $query = self::query($richiesta);
        $lista = 'project.attivita.elenca:'.json_encode(array_map(fn (string $filtro) => $query[$filtro] ?? null, ['stato', 'progetto_id', 'parte', 'partono_entro', 'fatte_negli_ultimi']));
        $giorni = ['sometimes', 'integer', 'between:0,'.self::GIORNI_DELLE_MIE_ATTIVITA];
        // La posizione è il giorno su cui la lista è ordinata e l'id.
        $posizione = fn (string $segnaposto) => explode('/', $segnaposto) + [1 => ''];

        [$stato, $pagina] = $this->pagina($richiesta, $lista, 'segnaposto', fn () => $this->mieAttivitaDiProject($chi, $query),
            fn (array $voce) => $posizione($voce['segnaposto']), $posizione, regole: [
                'stato' => ['sometimes', 'string', 'in:aperte,fatte'],
                'progetto_id' => ['sometimes', 'string', 'max:64'],
                'parte' => ['sometimes', 'string', 'in:responsabile,assegnato'],
                'partono_entro' => $giorni,
                'fatte_negli_ultimi' => $giorni,
            ]);
        $pagina['data'] = array_map(fn (array $voce) => array_diff_key($voce, ['segnaposto' => true]), $pagina['data']);

        return [$stato, $pagina];
    }

    /**
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, mixed>  $filtri  la query, già validata
     * @return list<array<string, mixed>>
     */
    private function mieAttivitaDiProject(array $chi, array $filtri): array
    {
        $fuso = $this->persone[$chi['persona']]['fuso_orario'] ?? 'Europe/Rome';
        $oggi = now()->toImmutable()->setTimezone($fuso)->toDateString();
        $parte = $filtri['parte'] ?? null;
        $voluto = $filtri['stato'] ?? null;
        $suo = isset($filtri['progetto_id']) ? strtolower($filtri['progetto_id']) : null;
        $uscite = [];

        foreach ($this->progettiDiProject as $id => $progetto) {
            if ($progetto['workspace'] !== $chi['workspace'] || ($progetto['chiuso_il'] ?? null) !== null || ($suo !== null && $suo !== (string) $id)) {
                continue;
            }

            $calendario = new CalendarioDiProject('IT', $progetto['chiusure']);
            $parteEntro = function (string $giorno) use ($filtri, $oggi, $calendario): bool {
                if (! isset($filtri['partono_entro']) || $giorno <= $oggi) {
                    return true;
                }

                $quanti = (int) $filtri['partono_entro'];
                $ultimo = $quanti === 0 ? $oggi : $calendario->giorno(CarbonImmutable::parse($oggi, 'UTC')->addDay()->toDateString(), $quanti - 1);

                return $ultimo === null || $giorno <= $ultimo;
            };
            $forma = fn (string $giorno, array $campi) => [
                'id' => $campi['id'], 'nome' => $campi['nome'], 'codice' => $campi['codice'],
                'progetto' => ['id' => $progetto['id'], 'nome' => $progetto['nome'], 'tipo' => $progetto['tipo']],
                'parte' => $campi['parte'], 'inizio' => $campi['inizio'], 'fine' => $campi['fine'], 'avanzamento' => $campi['avanzamento'],
                'completata_il' => $campi['completata_il'], 'ore_previste' => $campi['ore_previste'],
                'ore_registrate' => $campi['ore_registrate'] ?? null, 'consuntivo' => $campi['consuntivo'] ?? null,
                'segnaposto' => $giorno.'/'.$campi['id'],
            ];

            if ($progetto['tipo'] === 'scrum') {
                foreach ($parte === 'responsabile' ? [] : self::vociVive($progetto) as $voce) {
                    $fatta = $voce['stato'] === 'fatto';
                    $completata = $voce['completata_il'] ?? null;

                    if (! in_array($chi['persona'], $voce['assegnatari'], true) || $voce['padre_id'] !== null || $voce['tipo'] === 'epica' || $voce['scadenza'] === null
                        || ($voluto === 'aperte' && $fatta) || ($voluto === 'fatte' && ! $fatta)
                        || ($fatta ? isset($filtri['fatte_negli_ultimi']) && ($completata === null
                            || $completata->setTimezone($fuso)->toDateString() < $calendario->prima($oggi, (int) $filtri['fatte_negli_ultimi']))
                            : ! $parteEntro($voce['scadenza']))) {
                        continue;
                    }

                    $uscite[] = $forma($voce['scadenza'], [
                        'id' => $voce['id'], 'nome' => $voce['titolo'], 'codice' => null, 'parte' => 'assegnato', 'inizio' => null,
                        'fine' => $voce['scadenza'], 'avanzamento' => null,
                        'completata_il' => $completata === null ? null : self::iso($completata), 'ore_previste' => null,
                    ]);
                }

                continue;
            }

            $risorse = array_filter($progetto['risorse'], fn (array $risorsa) => ($risorsa['nominato']['utente_id'] ?? null) === $chi['persona']);

            if ($risorse === []) {
                continue;
            }

            $albero = new AlberoDiProject($progetto['righe']);
            $calcolo = self::calcoloDelPiano($progetto)['righe'];

            foreach ($progetto['righe'] as $riga) {
                $assegnazioni = array_filter($progetto['assegnazioni'] ?? [], fn (array $a) => $a['riga_id'] === $riga['id'] && isset($risorse[$a['risorsa_id']]));
                $responsabile = isset($risorse[$riga['responsabile_risorsa_id'] ?? '']);
                $sua = $responsabile ? 'responsabile' : 'assegnato';
                $calcolati = $calcolo[$riga['id']];
                $completata = $riga['completata_il'];

                if ($riga['genere'] !== 'voce' || $albero->haFiglie($riga['id']) || (! $responsabile && $assegnazioni === []) || $calcolati['inizio'] === null
                    || ($parte !== null && $parte !== $sua) || ($voluto === 'aperte' && $completata !== null) || ($voluto === 'fatte' && $completata === null)) {
                    continue;
                }

                if ($completata === null ? ! $parteEntro($calcolati['inizio']) : isset($filtri['fatte_negli_ultimi'])
                    && $completata->setTimezone($fuso)->toDateString() < $calendario->prima($oggi, (int) $filtri['fatte_negli_ultimi'])) {
                    continue;
                }

                // La parte di chi chiama: le ore principali se è responsabile, le sue assegnazioni a ore se no.
                $centesimi = $responsabile
                    ? (int) $riga['durata'] * self::ORE_AL_GIORNO_DI_PROJECT * ($riga['impegno'] ?? self::IMPEGNO_DI_PARTENZA)
                    : array_sum(array_map(fn (array $a) => in_array($risorse[$a['risorsa_id']]['tipo'], ['materiale', 'costo'], true) ? 0 : (int) $a['quantita'], $assegnazioni));

                $uscite[] = $forma($calcolati['inizio'], [
                    'id' => $riga['id'], 'nome' => $riga['nome'], 'codice' => $calcolati['codice'], 'parte' => $sua,
                    'inizio' => $calcolati['inizio'], 'fine' => $calcolati['fine'], 'avanzamento' => (int) $riga['avanzamento'],
                    'completata_il' => $completata === null ? null : self::iso($completata), 'ore_previste' => self::quantitaDiProject($centesimi),
                    // La parte di chi chiama (R-14): le ore che ha registrato e le sue voci di consuntivo.
                    'ore_registrate' => self::quantitaDiProject(self::oreRegistrateSullaRiga($progetto, $riga['id'], $chi['persona'])),
                    'consuntivo' => ['fatte' => count(array_filter($mie = self::vociDi(self::vociDellaRiga($progetto, $riga), $chi['persona']), fn (array $v) => $v['consuntivo'] !== null)), 'totali' => count($mie)],
                ]);
            }
        }

        return $uscite;
    }
}
