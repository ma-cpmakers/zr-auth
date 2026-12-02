<?php

namespace Zeiras\Auth\Testing\Finto;

/**
 * Copia di App\Project\Piano del backoffice (#4552): il finto calcola il piano come il vero. Non si cambia qui.
 *
 * Il calcolo del piano di un progetto (#4552, zr-project R-07, file 02 §1-§2): codici, date, margine, percorso critico, conflitti e
 * avanzamenti. Calcola solo il server, e qui non si legge né si scrive niente.
 *
 * Il grafo ha un nodo per riga. Un riepilogo è alimentato dalle sue figlie, quindi un legame con lui vale per tutte le sue foglie
 * senza ripeterlo per ognuna: giri, date e margini restano lineari. I predecessori scritti su un riepilogo non contano.
 *
 * I conti si fanno in indici di giorni lavorativi: `I` è l'inizio, `F = I + durata` il primo giorno dopo la fine. Una milestone, e
 * ogni voce di durata 0, ha `I = F` e si mostra il giorno `I - 1`.
 *
 * @phpstan-type Riga array{id: string, padre_id: string|null, posizione: int, genere: string, tipo: string|null, durata: int|null,
 *     inizio_fissato: string|null, predecessori: list<array{riga_id: string, tipo: string, scarto: int}>, avanzamento: int|null,
 *     raggiunta_il: string|null}
 */
final class PianoDiProject
{
    /** @var array<string, array<string, mixed>> le righe per id, nell'ordine dell'albero */
    private array $righe = [];

    /** @var array<string, string> id => codice WBS */
    private array $codici = [];

    /** @var array<string, list<string>> id => figlie in ordine */
    private array $figlie = [];

    /** @var array<string, list<array{0: string, 1: string, 2: int}>> da chi dipende un nodo: [origine, tipo, scarto] */
    private array $entrate = [];

    /** @var array<string, list<string>> chi dipende da un nodo, legami e figlia → riepilogo */
    private array $uscite = [];

    /** @param list<Riga> $righe */
    private function __construct(array $righe)
    {
        $perPadre = [];

        foreach ($righe as $riga) {
            $perPadre[$riga['padre_id'] ?? ''][] = $riga;
        }

        $this->ordina($perPadre, '', '');

        foreach ($this->righe as $id => $riga) {
            foreach ($this->figlie[$id] ?? [] as $figlia) {
                $this->uscite[$figlia][] = $id;
            }

            if (isset($this->figlie[$id])) {
                continue;
            }

            foreach ($riga['predecessori'] as $legame) {
                if (isset($this->righe[$legame['riga_id']])) {
                    $this->collega($legame['riga_id'], $id, $legame['tipo'], $legame['scarto']);
                }
            }
        }
    }

    /** @param list<Riga> $righe */
    public static function haUnGiro(array $righe): bool
    {
        $piano = new self($righe);

        return count($piano->ordineTopologico()) < count($piano->righe);
    }

    /**
     * I calcolati di un piano senza giri.
     *
     * @param  list<Riga>  $righe
     * @return array{righe: array<string, array<string, mixed>>, fine_prevista: string|null, avanzamento: int|null}
     */
    public static function calcola(array $righe, ?string $inizio, CalendarioDiProject $calendario): array
    {
        $piano = new self($righe);
        $piano->collegaIGate();
        $ordine = $piano->ordineTopologico();
        [$tempi, $conflitti] = $inizio === null ? [[], []] : $piano->avanti($ordine, $inizio, $calendario);
        $margini = $piano->indietro($ordine, $tempi);

        return $piano->esito($inizio, $calendario, $tempi, $conflitti, $margini);
    }

    /** @param array<string, list<Riga>> $perPadre */
    private function ordina(array $perPadre, string $padre, string $codice): void
    {
        $sorelle = $perPadre[$padre] ?? [];
        usort($sorelle, fn (array $a, array $b) => [$a['posizione'], $a['id']] <=> [$b['posizione'], $b['id']]);

        foreach ($sorelle as $n => $riga) {
            $id = $riga['id'];
            $this->righe[$id] = $riga;
            $this->codici[$id] = ltrim($codice.'.'.($n + 1), '.');

            if ($padre !== '') {
                $this->figlie[$padre][] = $id;
            }

            $this->ordina($perPadre, $id, $this->codici[$id]);
        }
    }

    private function collega(string $origine, string $destinazione, string $tipo, int $scarto): void
    {
        $this->entrate[$destinazione][] = [$origine, $tipo, $scarto];
        $this->uscite[$origine][] = $destinazione;
    }

    /**
     * Un gate senza predecessori né data fissata cade alla fine della sua fase: dipende da tutto il resto della fase, meno ciò che
     * dipende già da lui. I gate si collegano uno alla volta, così nemmeno due insieme chiudono un giro.
     */
    private function collegaIGate(): void
    {
        foreach ($this->righe as $id => $riga) {
            if ($riga['tipo'] !== 'gate' || $riga['predecessori'] !== [] || $riga['inizio_fissato'] !== null || $riga['padre_id'] === null) {
                continue;
            }

            $dopo = [$id => true];
            $coda = [$id];

            while ($coda !== []) {
                foreach ($this->uscite[array_pop($coda)] ?? [] as $nodo) {
                    if (! isset($dopo[$nodo])) {
                        $dopo[$nodo] = true;
                        $coda[] = $nodo;
                    }
                }
            }

            $daGuardare = array_values(array_diff($this->figlie[$riga['padre_id']] ?? [], [$id]));

            while ($daGuardare !== []) {
                $nodo = array_pop($daGuardare);

                if (! isset($dopo[$nodo])) {
                    $this->collega($nodo, $id, 'FI', 0);
                } else {
                    array_push($daGuardare, ...($this->figlie[$nodo] ?? []));
                }
            }
        }
    }

    /** @return list<string> i nodi in ordine di dipendenza; quelli di un giro, e chi li segue, mancano */
    private function ordineTopologico(): array
    {
        $attese = array_fill_keys(array_keys($this->righe), 0);

        foreach ($this->uscite as $destinazioni) {
            foreach ($destinazioni as $destinazione) {
                $attese[$destinazione]++;
            }
        }

        $ordine = array_keys(array_filter($attese, fn (int $n) => $n === 0));

        for ($i = 0; $i < count($ordine); $i++) {
            foreach ($this->uscite[$ordine[$i]] ?? [] as $destinazione) {
                if (--$attese[$destinazione] === 0) {
                    $ordine[] = (string) $destinazione;
                }
            }
        }

        return array_map(strval(...), $ordine);
    }

    /**
     * Il calcolo in avanti.
     *
     * @param  list<string>  $ordine
     * @return array{0: array<string, array{0: int, 1: int}>, 1: array<string, true>} per ogni riga con date [I, F], e i conflitti
     */
    private function avanti(array $ordine, string $inizio, CalendarioDiProject $calendario): array
    {
        $tempi = [];
        $conflitti = [];

        foreach ($ordine as $id) {
            $riga = $this->righe[$id];

            if (isset($this->figlie[$id])) {
                $delle = array_values(array_intersect_key($tempi, array_flip($this->figlie[$id])));

                if ($delle !== []) {
                    // L'inizio di un riepilogo è il primo giorno mostrato delle figlie: di una milestone è `I - 1`.
                    $tempi[$id] = [
                        min(array_map(fn (array $t) => $t[0] === $t[1] ? max($t[0] - 1, 0) : $t[0], $delle)),
                        max(array_column($delle, 1)),
                    ];
                }

                continue;
            }

            $durata = self::durata($riga);

            if ($riga['genere'] === 'fase' || $durata === null) {
                continue;
            }

            $minimo = null;

            foreach ($this->entrate[$id] ?? [] as [$origine, $tipo, $scarto]) {
                if (isset($tempi[$origine])) {
                    [$i, $f] = $tempi[$origine];
                    $da = match ($tipo) {
                        'FI' => $f + $scarto,
                        'II' => $i + $scarto,
                        'FF' => $f + $scarto - $durata,
                        default => $i + $scarto - $durata,
                    };
                    $minimo = max($minimo ?? $da, $da);
                }
            }

            if ($riga['inizio_fissato'] !== null) {
                $i = $calendario->indice($inizio, $riga['inizio_fissato']) + ($durata === 0 ? 1 : 0);

                if ($minimo !== null && $i < $minimo) {
                    $conflitti[$id] = true;
                }
            } elseif ($durata === 0 && $riga['genere'] === 'milestone' && $minimo === null) {
                continue;
            } else {
                $i = max($minimo ?? 0, 0);
            }

            $tempi[$id] = [$i, $i + $durata];
        }

        return [$tempi, $conflitti];
    }

    /**
     * Il calcolo all'indietro, rispetto alla fine più tarda del progetto. Di ogni nodo si tiene il limite sulla fine e quello
     * sull'inizio; un riepilogo li passa alle figlie. Un successore con inizio fissato non limita chi lo precede.
     *
     * @param  list<string>  $ordine
     * @param  array<string, array{0: int, 1: int}>  $tempi
     * @return array<string, int> il margine delle foglie con date, mai sotto zero
     */
    private function indietro(array $ordine, array $tempi): array
    {
        if ($tempi === []) {
            return [];
        }

        $fine = max(array_column($tempi, 1));
        $suFine = [];
        $suInizio = [];
        $margini = [];

        foreach (array_reverse($ordine) as $id) {
            if (! isset($tempi[$id])) {
                continue;
            }

            if (isset($this->figlie[$id])) {
                foreach ($this->figlie[$id] as $figlia) {
                    $suFine[$figlia] = min($suFine[$figlia] ?? $fine, $suFine[$id] ?? $fine);

                    if (isset($suInizio[$id])) {
                        $suInizio[$figlia] = min($suInizio[$figlia] ?? $suInizio[$id], $suInizio[$id]);
                    }
                }

                continue;
            }

            [$i, $f] = $tempi[$id];
            $durata = $f - $i;
            $ultimaFine = min($suFine[$id] ?? $fine, isset($suInizio[$id]) ? $suInizio[$id] + $durata : $fine, $fine);
            $margini[$id] = max($ultimaFine - $f, 0);

            if ($this->righe[$id]['inizio_fissato'] !== null) {
                continue;
            }

            foreach ($this->entrate[$id] ?? [] as [$origine, $tipo, $scarto]) {
                $limite = ($tipo === 'FI' || $tipo === 'II' ? $ultimaFine - $durata : $ultimaFine) - $scarto;

                if ($tipo === 'FI' || $tipo === 'FF') {
                    $suFine[$origine] = min($suFine[$origine] ?? $limite, $limite);
                } else {
                    $suInizio[$origine] = min($suInizio[$origine] ?? $limite, $limite);
                }
            }
        }

        return $margini;
    }

    /**
     * @param  array<string, array{0: int, 1: int}>  $tempi
     * @param  array<string, true>  $conflitti
     * @param  array<string, int>  $margini
     * @return array{righe: array<string, array<string, mixed>>, fine_prevista: string|null, avanzamento: int|null}
     */
    private function esito(?string $inizio, CalendarioDiProject $calendario, array $tempi, array $conflitti, array $margini): array
    {
        $esito = [];
        $critiche = [];
        // Per riga: [somma pesata degli avanzamenti, somma dei pesi] delle foglie che non sono milestone.
        $somme = [];
        $finePrevista = null;
        $progetto = [0, 0];

        // Dal fondo: le figlie vengono prima del loro riepilogo.
        foreach (array_reverse(array_keys($this->righe)) as $id) {
            $riga = $this->righe[$id];
            $riepilogo = isset($this->figlie[$id]);
            $date = [null, null];

            if ($inizio !== null && isset($tempi[$id])) {
                [$i, $f] = $tempi[$id];
                $zero = ! $riepilogo && $i === $f;
                $primo = $zero ? ($riga['inizio_fissato'] !== null ? $i - 1 : max($i - 1, 0)) : $i;
                $date = [$calendario->giorno($inizio, $primo), $calendario->giorno($inizio, max($f - 1, $primo))];
                $date = in_array(null, $date, true) ? [null, null] : $date;
            }

            $margine = $date[0] === null ? null : ($margini[$id] ?? null);

            if (! $riepilogo && $riga['genere'] !== 'fase') {
                $critiche[$id] = $margine === 0;
                $avanzamento = $riga['genere'] === 'milestone' ? ($riga['raggiunta_il'] === null ? 0 : 100) : (int) $riga['avanzamento'];

                if ($riga['genere'] === 'voce') {
                    $peso = max((int) $riga['durata'], 1);
                    $somme[$id] = [$avanzamento * $peso, $peso];
                    $progetto = [$progetto[0] + $somme[$id][0], $progetto[1] + $peso];
                }

                $finePrevista = $date[1] !== null && $date[1] > $finePrevista ? $date[1] : $finePrevista;
            } else {
                $critiche[$id] = false;

                foreach ($this->figlie[$id] ?? [] as $figlia) {
                    $critiche[$id] = $critiche[$id] || $critiche[$figlia];

                    if (isset($somme[$figlia])) {
                        $somme[$id] = [($somme[$id][0] ?? 0) + $somme[$figlia][0], ($somme[$id][1] ?? 0) + $somme[$figlia][1]];
                    }
                }

                $avanzamento = self::media($somme[$id] ?? [0, 0]);
            }

            $esito[$id] = [
                'codice' => $this->codici[$id],
                'riepilogo' => $riepilogo,
                'inizio' => $date[0],
                'fine' => $date[1],
                'durata_calcolata' => $riepilogo
                    ? ($date[0] === null ? null : $tempi[$id][1] - $tempi[$id][0])
                    : ($riga['genere'] === 'fase' ? null : self::durata($riga)),
                'margine' => $riepilogo ? null : $margine,
                'critica' => $critiche[$id],
                'conflitto' => isset($conflitti[$id]),
                'avanzamento_calcolato' => $avanzamento,
            ];
        }

        return ['righe' => array_reverse($esito, true), 'fine_prevista' => $finePrevista, 'avanzamento' => self::media($progetto)];
    }

    /** @param Riga|array<string, mixed> $riga */
    private static function durata(array $riga): ?int
    {
        return $riga['genere'] === 'milestone' ? 0 : $riga['durata'];
    }

    /** @param array{0: int, 1: int} $somma */
    private static function media(array $somma): ?int
    {
        return $somma[1] === 0 ? null : (int) round($somma[0] / $somma[1]);
    }
}
