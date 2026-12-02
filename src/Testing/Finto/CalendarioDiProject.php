<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;


/**
 * Copia di App\Project\Calendario del backoffice (#4552), con le sole festività italiane: `paese` accetta solo `IT`.
 *
 * Il calendario di un progetto (#4552, file 02 §2): da lunedì a venerdì, meno le festività nazionali del paese e le chiusure del
 * progetto. I giorni sono stringhe `AAAA-MM-GG`. Il calcolo del piano conta in indici: 0 è il primo giorno lavorativo dall'inizio.
 */
final class CalendarioDiProject
{
    /** Oltre questi giorni lavorativi dall'inizio (circa cento anni) una voce non ha date: un piano non fa contare il server per secoli. */
    public const ORIZZONTE = 26000;

    private const GIORNO = 86400;

    /** @var array<int, array<string, string>> per anno, giorno => chiave del nome della festività */
    private array $feste = [];

    /** @var array<string, array{giorni: list<string>, prossimo: int}> per inizio, i giorni lavorativi contati finora */
    private array $contati = [];

    /** @param list<array{da: string, a: string, nome: string}> $chiusure */
    public function __construct(private readonly string $paese, private readonly array $chiusure = []) {}

    /** L'indice del primo giorno lavorativo da `$giorno` in poi; 0 se è prima dell'inizio, `ORIZZONTE + 1` se è oltre l'orizzonte. */
    public function indice(string $inizio, string $giorno): int
    {
        $this->contaFinche($inizio, fn (array $giorni) => $giorni !== [] && end($giorni) >= $giorno);

        $giorni = $this->contati[$inizio]['giorni'];
        $da = 0;
        $a = count($giorni);

        while ($da < $a) {
            $mezzo = intdiv($da + $a, 2);
            [$da, $a] = $giorni[$mezzo] < $giorno ? [$mezzo + 1, $a] : [$da, $mezzo];
        }

        return $da;
    }

    /** I giorni lavorativi da un giorno a un altro; negativi se il secondo viene prima. */
    public function distanza(string $da, string $a): int
    {
        $base = min($da, $a);

        return $this->indice($base, $a) - $this->indice($base, $da);
    }

    /** Il giorno lavorativo di indice `$indice`, o null oltre l'orizzonte. */
    public function giorno(string $inizio, int $indice): ?string
    {
        if ($indice > self::ORIZZONTE) {
            return null;
        }

        $this->contaFinche($inizio, fn (array $giorni) => count($giorni) > $indice);

        return $this->contati[$inizio]['giorni'][$indice] ?? null;
    }

    /** Il `$quanti`-esimo giorno lavorativo prima di `$giorno`; con 0 è `$giorno`. */
    public function prima(string $giorno, int $quanti): string
    {
        $istante = self::istante($giorno);

        // Il tetto ferma anche un calendario tutto chiuso.
        for ($passi = 0; $quanti > 0 && $passi < self::ORIZZONTE * 3; $passi++) {
            $istante -= self::GIORNO;
            $quanti -= $this->motivo($istante) === null ? 1 : 0;
        }

        return gmdate('Y-m-d', $istante);
    }

    /**
     * I giorni non lavorativi fra `$dal` e `$al`, compresi, col motivo. Il `nome` è la chiave della festività (la traduce chi risponde),
     * il nome della chiusura, o null per il fine settimana.
     *
     * @return list<array{giorno: string, motivo: string, nome: string|null}>
     */
    public function nonLavorativi(string $dal, string $al): array
    {
        $elenco = [];

        for ($istante = self::istante($dal), $fine = self::istante($al); $istante <= $fine; $istante += self::GIORNO) {
            $motivo = $this->motivo($istante);

            if ($motivo !== null) {
                $elenco[] = ['giorno' => gmdate('Y-m-d', $istante), 'motivo' => $motivo[0], 'nome' => $motivo[1]];
            }
        }

        return $elenco;
    }

    /** @param callable(list<string>): bool $basta */
    private function contaFinche(string $inizio, callable $basta): void
    {
        $this->contati[$inizio] ??= ['giorni' => [], 'prossimo' => self::istante($inizio)];
        $stato = &$this->contati[$inizio];
        // Il tetto sui giorni di calendario ferma anche un calendario tutto chiuso.
        $ultimo = self::istante($inizio) + (self::ORIZZONTE * 3) * self::GIORNO;

        while (count($stato['giorni']) <= self::ORIZZONTE && $stato['prossimo'] <= $ultimo && ! $basta($stato['giorni'])) {
            if ($this->motivo($stato['prossimo']) === null) {
                $stato['giorni'][] = gmdate('Y-m-d', $stato['prossimo']);
            }

            $stato['prossimo'] += self::GIORNO;
        }
    }

    /** @return array{0: string, 1: string|null}|null perché il giorno non è lavorativo: la festività prima della chiusura, poi il fine settimana */
    private function motivo(int $istante): ?array
    {
        $giorno = gmdate('Y-m-d', $istante);
        $anno = (int) substr($giorno, 0, 4);
        $this->feste[$anno] ??= array_column(self::festivita($anno), 1, 0);

        if (isset($this->feste[$anno][$giorno])) {
            return ['festivita', $this->feste[$anno][$giorno]];
        }

        foreach ($this->chiusure as $chiusura) {
            if ($giorno >= $chiusura['da'] && $giorno <= $chiusura['a']) {
                return ['chiusura', $chiusura['nome']];
            }
        }

        return (int) gmdate('N', $istante) >= 6 ? ['fine_settimana', null] : null;
    }

    private static function istante(string $giorno): int
    {
        return (int) gmmktime(0, 0, 0, (int) substr($giorno, 5, 2), (int) substr($giorno, 8, 2), (int) substr($giorno, 0, 4));
    }

    /** @return list<array{0: string, 1: string}> le festività italiane dell'anno (App\Bookings\Festivita), in ordine di data */
    private static function festivita(int $anno): array
    {
        $pasqua = self::pasqua($anno);
        $giorno = fn (int $mese, int $giorno): CarbonImmutable => CarbonImmutable::create($anno, $mese, $giorno, 0, 0, 0, 'UTC');
        $feste = [
            [$giorno(1, 1), 'capodanno'], [$giorno(1, 6), 'epifania'], [$pasqua, 'pasqua'], [$pasqua->addDay(), 'lunedi_dell_angelo'],
            [$giorno(4, 25), 'liberazione'], [$giorno(5, 1), 'lavoro'], [$giorno(6, 2), 'repubblica'], [$giorno(8, 15), 'ferragosto'],
            [$giorno(11, 1), 'ognissanti'], [$giorno(12, 8), 'immacolata'], [$giorno(12, 25), 'natale'], [$giorno(12, 26), 'santo_stefano'],
        ];
        usort($feste, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return array_map(fn (array $f) => [$f[0]->format('Y-m-d'), $f[1]], $feste);
    }

    /** La domenica di Pasqua (calendario gregoriano, algoritmo di Meeus/Jones/Butcher). */
    private static function pasqua(int $anno): CarbonImmutable
    {
        $a = $anno % 19;
        $b = intdiv($anno, 100);
        $c = $anno % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mese = intdiv($h + $l - 7 * $m + 114, 31);
        $giorno = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($anno, $mese, $giorno, 0, 0, 0, 'UTC');
    }
}
