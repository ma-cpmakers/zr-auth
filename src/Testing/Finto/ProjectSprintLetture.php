<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;

/** Andamento, Daily e previsione di uno Sprint di Scrum (#4615), con le formule del backoffice. */
trait ProjectSprintLetture
{
    /**
     * Il registro dei movimenti, ricavato da come cambiano le voci di primo livello a ogni salvataggio del progetto. Le uscite
     * fatte da una chiusura o da un annullamento non entrano nella serie.
     *
     * @param  array<string, mixed>|null  $prima
     * @param  array<string, mixed>  $dopo
     * @return array<string, mixed> il progetto coi movimenti nuovi
     */
    private static function annotaMovimentiDiSprint(?array $prima, array $dopo): array
    {
        foreach ($dopo['voci'] ?? [] as $id => $voce) {
            if ($voce['padre_id'] !== null) {
                continue;
            }

            $era = $prima['voci'][$id] ?? null;
            $da = $era === null || $era['eliminata'] ? null : $era['sprint_id'];
            $a = $voce['eliminata'] ? null : $voce['sprint_id'];
            $annota = function (string $sprint, string $genere) use (&$dopo, $id, $voce): void {
                $dopo['movimenti'][] = [
                    'sprint_id' => $sprint, 'voce_id' => $voce['id'] ?? $id, 'genere' => $genere, 'punti' => $voce['punti'],
                    'stato' => in_array($genere, ['uscita', 'chiusura'], true) ? null : $voce['stato'], 'il' => now()->toImmutable()->startOfMillisecond(),
                ];
            };

            if ($da !== $a) {
                if ($da !== null) {
                    // Da uno Sprint finito si esce solo con la chiusura, l'annullamento o il rientro dalla Review: la serie resta ferma.
                    $finito = in_array($dopo['sprint'][$da]['stato'] ?? null, ['chiuso', 'annullato'], true);
                    $annota($da, $finito ? 'chiusura' : 'uscita');
                }

                if ($a !== null) {
                    $annota($a, 'entrata');
                }

                continue;
            }

            if ($a === null) {
                continue;
            }

            if ($voce['punti'] !== $era['punti']) {
                $annota($a, 'stima');
            }

            if ($voce['stato'] !== $era['stato']) {
                $annota($a, 'stato');
            }
        }

        return $dopo;
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraAndamentoDiScrum(Request $richiesta, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $uno = self::sprintDelProgettoDiScrum($suo, $sprint);
        $movimenti = array_values(array_filter($suo['movimenti'] ?? [], fn (array $m) => $m['sprint_id'] === $uno['id'] && $m['genere'] !== 'chiusura'));
        $punti = $uno['stato'] === 'chiuso' ? $uno['velocita_unita'] === 'punti'
            : array_filter($movimenti, fn (array $m) => $m['punti'] !== null) !== [];
        $giorni = [];

        if (in_array($uno['stato'], ['attivo', 'chiuso'], true) && $uno['avviato_il'] !== null) {
            $giorni = self::serieDelloSprintDiScrum($uno, $movimenti, $punti);
        }

        return [200, ['data' => [
            'sprint_id' => $uno['id'], 'unita' => $punti ? 'punti' : 'voci', 'inizio' => $uno['inizio'],
            'fine' => CarbonImmutable::parse($uno['inizio'])->addDays($uno['durata_settimane'] * 7 - 1)->toDateString(), 'giorni' => $giorni,
        ]]];
    }

    /**
     * @param  array<string, mixed>  $sprint
     * @param  list<array<string, mixed>>  $movimenti
     * @param  bool  $totali  una riga sola coi conti fino all'ultimo giorno, senza il tetto della serie
     * @return list<array<string, int|string>>
     */
    private static function serieDelloSprintDiScrum(array $sprint, array $movimenti, bool $punti, bool $totali = false): array
    {
        $giornoDi = fn (CarbonImmutable $il) => $il->setTimezone(self::CRM_ACQUISTI_FUSO)->toDateString();
        $ultimo = $giornoDi($sprint['chiuso_il'] ?? now()->toImmutable());
        $perVoce = [];

        foreach ($movimenti as $m) {
            $perVoce[$m['voce_id']][] = $m;
        }

        $serie = [];
        $giorno = CarbonImmutable::parse($totali ? $ultimo : $giornoDi($sprint['avviato_il']), self::CRM_ACQUISTI_FUSO);

        for ($n = 0; $giorno->toDateString() <= $ultimo && $n < 100; $giorno = $giorno->addDay(), $n++) {
            $fine = $giorno->addDay();
            $riga = array_fill_keys(['pianificato', 'aggiunto', 'rimosso', 'ristimato', 'aggiunte_n', 'completato', 'rimasto', 'cali_di_stima', 'aumenti_di_stima', 'da_fare', 'in_corso', 'in_revisione', 'fatto'], 0);

            foreach ($perVoce as $suoi) {
                $ora = ['dentro' => false, 'valore' => 0, 'stato' => null];
                $allAvvio = 0;
                $diSempre = false;

                foreach ($suoi as $m) {
                    if ($m['il']->greaterThanOrEqualTo($fine)) {
                        break;
                    }

                    $dentro = $m['genere'] !== 'uscita';
                    $valore = $dentro ? ($punti ? (int) $m['punti'] : 1) : 0;

                    if ($m['il']->lessThanOrEqualTo($sprint['avviato_il'])) {
                        $allAvvio = $valore;
                        $diSempre = $dentro;
                    } else {
                        $differenza = $valore - $ora['valore'];
                        $riga[$differenza > 0 ? 'aggiunto' : 'rimosso'] += abs($differenza);
                        $riga['ristimato'] += $m['genere'] === 'stima' && $diSempre && $differenza > 0 ? $differenza : 0;
                        $riga['cali_di_stima'] += $m['genere'] === 'stima' && $differenza < 0 ? -$differenza : 0;
                        $riga['aumenti_di_stima'] += $m['genere'] === 'stima' && $differenza > 0 ? $differenza : 0;
                        $diSempre = $diSempre && $dentro;
                    }

                    $ora = ['dentro' => $dentro, 'valore' => $valore, 'stato' => $m['stato']];
                }

                $riga['pianificato'] += $allAvvio;

                if ($ora['dentro']) {
                    $riga['aggiunte_n'] += $diSempre ? 0 : 1;
                    $riga['completato'] += $ora['stato'] === 'fatto' ? $ora['valore'] : 0;
                    $riga[$ora['stato']]++;
                }
            }

            $riga['rimasto'] = $riga['pianificato'] + $riga['aggiunto'] - $riga['rimosso'] - $riga['completato'];
            $serie[] = ['data' => $giorno->toDateString(), ...$riga];
        }

        return $serie;
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraGiornoDiScrum(Request $richiesta, string $progetto, string $sprint): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $uno = self::sprintAttivoDiScrum($suo, $sprint);
        $voci = array_values(array_filter(self::vociDelloSprintDiScrum($suo, $uno['id']), fn (array $v) => $v['padre_id'] === null));
        usort($voci, fn (array $a, array $b) => [$a['ordine'], $a['id']] <=> [$b['ordine'], $b['id']]);
        $ids = array_column($voci, 'id');
        $daIeri = CarbonImmutable::parse(self::oggiAcquistoCrm(), self::CRM_ACQUISTI_FUSO)->subDay();
        $ultimi = [];

        foreach ($suo['movimenti'] ?? [] as $i => $m) {
            if ($m['sprint_id'] === $uno['id'] && $m['genere'] === 'stato' && $m['il']->greaterThanOrEqualTo($daIeri) && in_array($m['voce_id'], $ids, true)) {
                $ultimi[$m['voce_id']] = [$m['il']->getTimestampMs(), $i, ['voce_id' => $m['voce_id'], 'stato' => $m['stato'], 'il' => self::iso($m['il'])]];
            }
        }

        usort($ultimi, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $ferme = [];

        foreach ($voci as $voce) {
            $giorni = self::fermaDaGiorni($suo, $voce);

            if ($giorni !== null) {
                $ferme[] = ['voce_id' => $voce['id'], 'giorni' => $giorni];
            }
        }

        return [200, ['data' => [
            'mossi' => array_column($ultimi, 2),
            'aspettano' => array_column(array_filter($voci, fn (array $v) => $v['aspetta_voce_id'] !== null), 'id'),
            'ferme' => $ferme,
            'entrate' => array_column(array_filter($voci, fn (array $v) => $v['entrata_dopo_avvio_il'] !== null), 'id'),
            'carico' => array_map(function (string $utente) use ($voci): array {
                $sue = array_filter($voci, fn (array $v) => in_array($utente, $v['assegnatari'], true));

                return [
                    'utente_id' => $utente, 'punti' => (int) array_sum(array_column($sue, 'punti')),
                    'fatti' => (int) array_sum(array_column(array_filter($sue, fn (array $v) => $v['stato'] === 'fatto'), 'punti')),
                    'voci' => array_column($sue, 'id'),
                ];
            }, self::developerDelProgettoDiScrum($suo)),
        ]]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraPrevisioneDiScrum(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $query = $this->testi->validaQuery(self::query($richiesta), ['rilascio_id' => ['sometimes', 'string', 'max:64']]);
        $rilascio = isset($query['rilascio_id']) ? $this->rilascioDelProgettoDiScrum($suo, $query['rilascio_id'], true) : null;

        return [200, ['data' => self::previsioneDelBacklogDiScrum($suo, $rilascio)]];
    }

    /**
     * La previsione del Product Backlog (Previsione::di). Con un rilascio la lista degli Sprint si ferma all'ultimo che ha una sua voce e
     * `voci` tiene solo le sue; `carico` resta intero, `senza_stima` conta le sole sue.
     *
     * @param  array<string, mixed>  $suo
     * @param  array<string, mixed>|null  $rilascio
     * @return array<string, mixed>
     */
    private static function previsioneDelBacklogDiScrum(array $suo, ?array $rilascio = null): array
    {
        $media = self::velocitaMediaDelProgettoDiScrum($suo);
        $inVoci = ($media['unita'] ?? null) === 'voci';
        $backlog = self::backlogDelProgetto($suo);
        $stimabili = array_filter($backlog, fn (array $v) => in_array($v['tipo'], ['storia', 'bug'], true));
        // Le voci di primo livello del rilascio, per id.
        $suoi = $rilascio === null ? null : array_filter(self::vociVive($suo), fn (array $v) => $v['padre_id'] === null && ($v['rilascio_id'] ?? null) === $rilascio['id']);
        $risposta = [
            'velocita_media' => $media, 'sprint' => [],
            'senza_stima' => $inVoci ? 0 : count(array_filter($stimabili, fn (array $v) => $v['punti'] === null && ($suoi === null || isset($suoi[$v['id']])))),
            'migliore' => null, 'peggiore' => null,
        ];

        if ($media === null || $media['valore'] === 0) {
            return $risposta;
        }

        $valori = [];

        foreach ($inVoci ? $backlog : $stimabili as $voce) {
            if ($inVoci || $voce['punti'] !== null) {
                $valori[$voce['id']] = $inVoci ? 1 : (int) $voce['punti'];
            }
        }

        $tutti = $suo['sprint'] ?? [];
        $pianificato = array_values(array_filter($tutti, fn (array $s) => $s['stato'] === 'pianificato'))[0] ?? null;
        $durata = ($suo['scrum']['durata_sprint'] ?? null) ?? 2;
        $sprint = [];
        $caricoDelPianificato = 0;

        if ($pianificato !== null) {
            $sue = array_filter(self::vociDelloSprintDiScrum($suo, $pianificato['id']), fn (array $v) => $v['padre_id'] === null);
            $caricoDelPianificato = $inVoci ? count($sue) : (int) array_sum(array_column($sue, 'punti'));
            $sprint[] = [
                'numero' => $pianificato['numero'], 'sprint_id' => $pianificato['id'], 'inizio' => $pianificato['inizio'],
                'fine' => CarbonImmutable::parse($pianificato['inizio'])->addDays($pianificato['durata_settimane'] * 7 - 1)->toDateString(),
                'carico' => $caricoDelPianificato, 'voci' => [],
            ];
        }

        $numero = $tutti === [] ? 0 : max(array_column($tutti, 'numero'));
        $inizio = $pianificato === null ? self::inizioDiPartenzaDelloSprintDiScrum($tutti)
            : CarbonImmutable::parse($sprint[0]['fine'])->addDay()->toDateString();

        foreach ($valori as $id => $valore) {
            $ultimo = count($sprint) - 1;
            $vuoto = $ultimo >= 0 && $sprint[$ultimo]['carico'] === 0 && $sprint[$ultimo]['voci'] === [];

            if ($ultimo < 0 || (! $vuoto && $sprint[$ultimo]['carico'] + $valore > $media['valore'])) {
                $fine = CarbonImmutable::parse($inizio)->addWeeks($durata)->subDay();
                $sprint[] = ['numero' => ++$numero, 'sprint_id' => null, 'inizio' => $inizio, 'fine' => $fine->toDateString(), 'carico' => 0, 'voci' => []];
                $inizio = $fine->addDay()->toDateString();
                $ultimo++;
            }

            $sprint[$ultimo]['carico'] += $valore;
            $sprint[$ultimo]['voci'][] = (string) $id;
        }

        if ($sprint === []) {
            return $risposta;
        }

        $totale = (int) array_sum($valori) + $caricoDelPianificato;

        if ($suoi !== null) {
            // Gli Sprint fino all'ultimo che ha una voce del rilascio, con le sole sue voci; il totale va fino all'ultima voce del rilascio nel
            // Product Backlog, più il carico del pianificato.
            $ids = array_map('strval', array_keys($valori));
            $ultima = null;

            foreach ($ids as $i => $id) {
                if (isset($suoi[$id])) {
                    $ultima = $i;
                }
            }

            $totale = ($ultima === null ? 0 : (int) array_sum(array_slice($valori, 0, $ultima + 1))) + $caricoDelPianificato;
            $nelPianificato = $pianificato !== null && array_filter($suoi, fn (array $v) => $v['sprint_id'] === $pianificato['id']) !== [];
            $fino = -1;

            foreach ($sprint as $k => $uno) {
                if (array_intersect($uno['voci'], array_keys($suoi)) !== [] || ($nelPianificato && $uno['sprint_id'] === $pianificato['id'])) {
                    $fino = $k;
                }
            }

            $sprint = array_map(fn (array $uno) => [...$uno, 'voci' => array_values(array_filter($uno['voci'], fn (string $id) => isset($suoi[$id])))], array_slice($sprint, 0, $fino + 1));

            if ($sprint === []) {
                return $risposta;
            }
        }

        $ultimeVelocita = self::ultimeVelocitaDiScrum($suo)[0];
        $finisce = function (int $velocita) use ($sprint, $totale, $durata): ?array {
            if ($velocita === 0 || $totale === 0) {
                return null;
            }

            $dopo = intdiv($totale + $velocita - 1, $velocita) - 1;

            return ['numero' => $sprint[0]['numero'] + $dopo, 'fine' => CarbonImmutable::parse($sprint[0]['fine'])->addWeeks($dopo * $durata)->toDateString()];
        };

        return [...$risposta, 'sprint' => $sprint, 'migliore' => $finisce((int) max($ultimeVelocita)), 'peggiore' => $finisce((int) min($ultimeVelocita))];
    }
}
