<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * La stima con il voto del backoffice finto (#4618, zr-project R-37): project.progetti.stime.elenca e voci.stima.*. I voti aperti
 * stanno nel progetto, in `stime`, per voce, coi voti di ogni giro; il registro in `registro_stime`. Chiudere un voto lo toglie.
 */
trait ProjectStime
{
    private const CARTE_DEL_VOTO = ['1', '2', '3', '5', '8', '13', '?'];

    private const RIGHE_DEL_REGISTRO_DELLE_STIME = 20;

    private const GIRI_DI_UN_VOTO = 50;

    /** La voce di cui si stanno scrivendo i punti fissati dal voto: non è un cambio a mano. */
    private ?string $vocePuntiDalVoto = null;

    /** @return array{int, array<string, mixed>} */
    private function elencaStime(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $vive = self::vociVive($suo);
        $sessioni = array_values(array_intersect_key($suo['stime'] ?? [], $vive));
        $registro = array_values(array_filter($suo['registro_stime'] ?? [], fn (array $riga) => isset($vive[$riga['voce_id']])));

        return [200, ['data' => [
            'sessioni' => array_map(fn (array $stima) => [
                'voce_id' => $stima['voce_id'], 'giro' => $stima['giro'], 'scoperta' => $stima['scoperta'],
                'voti_n' => count(self::votiDelGiro($stima, $stima['giro'])), 'aperta_il' => self::iso($stima['aperta_il']),
            ], $sessioni),
            // Le righe nascono in ordine: dalla più recente è al contrario.
            'registro' => array_map(
                fn (array $riga) => array_replace($riga, ['il' => self::iso($riga['il'])]),
                array_slice(array_reverse($registro), 0, self::RIGHE_DEL_REGISTRO_DELLE_STIME),
            ),
        ]]];
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraStima(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);

        return [200, ['data' => self::formaDellaStima(self::votoAperto($suo, self::voceDelProgetto($suo, $voce)['id']), $chi)]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaStima(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        // La creazione non ha corpo: come il backoffice, l'impronta tiene il percorso, o la stessa chiave varrebbe per due voci.
        $perLImpronta = $corpo + ['percorso' => [strtolower($progetto), strtolower($voce)]];
        [$stato, $dati] = $this->conIdempotenza($richiesta, 'project.progetti.voci.stima.crea', $chi, $perLImpronta, function () use ($chi, $corpo, $progetto, $voce) {
            $suo = $this->progettoScrum($chi['workspace'], $progetto);
            $this->soloChiGestisceIlProgetto($suo, $chi);
            $this->testi->validaCorpo($corpo, []);
            $sua = self::voceDelProgetto($suo, $voce);

            if (! self::haIPunti($sua)) {
                throw new Problema('voce_non_stimabile');
            }

            if ($sua['stato'] === 'fatto') {
                throw new Problema('voce_finita');
            }

            self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);

            if (isset($suo['stime'][$sua['id']])) {
                throw new Problema('voto_gia_aperto');
            }

            $suo['stime'][$sua['id']] = [
                'id' => self::id(), 'voce_id' => $sua['id'], 'giro' => 1, 'scoperta' => false, 'voti' => [],
                'aperta_il' => now()->toImmutable()->startOfMillisecond(),
            ];
            $this->salvaProgetto($suo, $chi);

            return [201, ['data' => ['id' => $suo['stime'][$sua['id']]['id']]], []];
        });

        // Chi ripete la creazione rilegge il voto com'è adesso, e 404 se è chiuso.
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $sua = array_column($suo['stime'] ?? [], null, 'id')[$dati['data']['id']] ?? throw new Problema('non_trovato');

        return [$stato, ['data' => self::formaDellaStima($sua, $chi)], ['Location' => "/v1/project/progetti/{$suo['id']}/voci/{$sua['voce_id']}/stima"]];
    }

    /** @return array{int, null} */
    private function eliminaStima(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        $this->soloChiGestisceIlProgetto($suo, $chi);
        $stima = self::votoAperto($suo, self::voceDelProgetto($suo, $voce)['id']);
        unset($suo['stime'][$stima['voce_id']]);
        $this->salvaProgetto($suo, $chi);

        return [204, null];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaVotoDiStima(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        self::pretendiLaResponsabilitaDiScrum($this->progettoScrum($chi['workspace'], $progetto), $chi, ['developer']);
        $campi = $this->testi->validaCorpo($corpo, ['valore' => ['bail', 'required', 'string', Rule::in(self::CARTE_DEL_VOTO)]]);

        return $this->sulVotoDiStima($chi, $progetto, $voce, ['developer'], 200, function (array $suo, array $stima) use ($chi, $campi) {
            self::pretendiCarteCoperte($stima);
            $suoVoto = self::postoDelVoto($stima, $chi['persona']);
            $voto = ['giro' => $stima['giro'], 'utente_id' => $chi['persona'], 'valore' => $campi['valore'], 'scoperto' => false];

            if ($suoVoto === null) {
                $stima['voti'][] = $voto;
            } else {
                $stima['voti'][$suoVoto] = $voto;
            }

            return $stima;
        });
    }

    /** @return array{int, array<string, mixed>} */
    private function eliminaVotoDiStima(Request $richiesta, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);

        return $this->sulVotoDiStima($chi, $progetto, $voce, ['developer'], 200, function (array $suo, array $stima) use ($chi) {
            self::pretendiCarteCoperte($stima);
            $suoVoto = self::postoDelVoto($stima, $chi['persona']) ?? throw new Problema('non_trovato');
            unset($stima['voti'][$suoVoto]);

            return $stima;
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function scopriStima(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoScrum($chi['workspace'], $progetto);
        $this->testi->validaCorpo($corpo, []);

        return $this->sulVotoDiStima($chi, $progetto, $voce, ['developer', 'scrum_master'], 201, function (array $suo, array $stima) {
            self::pretendiCarteCoperte($stima);

            if (self::votiDelGiro($stima, $stima['giro']) === []) {
                throw new Problema('nessun_voto');
            }

            $stima['scoperta'] = true;
            $stima['voti'] = array_map(fn (array $voto) => $voto['giro'] === $stima['giro'] ? ['scoperto' => true] + $voto : $voto, $stima['voti']);

            return $stima;
        });
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function nuovoGiroDiStima(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoScrum($chi['workspace'], $progetto);
        $this->testi->validaCorpo($corpo, []);

        return $this->sulVotoDiStima($chi, $progetto, $voce, ['developer', 'scrum_master'], 201, function (array $suo, array $stima) {
            self::pretendiCarteScoperte($stima);

            if ($stima['giro'] >= self::GIRI_DI_UN_VOTO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::GIRI_DI_UN_VOTO], limite: 'giri_per_voto');
            }

            return array_replace($stima, ['giro' => $stima['giro'] + 1, 'scoperta' => false]);
        });
    }

    /**
     * Scrive i punti sulla voce, la riga nel registro, e chiude il voto. La risposta è la sessione com'era, con `fissata`.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function fissaStima(Request $richiesta, array $corpo, string $progetto, string $voce): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        self::pretendiLaResponsabilitaDiScrum($suo, $chi, ['developer']);
        $punti = (int) $this->testi->validaCorpo($corpo, ['valore' => ['bail', 'required', 'string', Rule::in(array_map('strval', self::PUNTI_DI_UNA_VOCE))]])['valore'];
        $stima = self::votoAperto($suo, self::voceDelProgetto($suo, $voce)['id']);
        self::pretendiCarteScoperte($stima);
        $sua = self::voceDelProgetto($suo, $stima['voce_id']);
        self::pretendiFuoriDagliSprintFiniti($suo, [$sua]);
        $riga = self::rigaDelleStime($sua['id'], 'fissata', $punti, $stima['giro'], $chi);
        $suo['registro_stime'][] = $riga;
        $dati = array_replace(self::formaDellaStima($stima, $chi), ['fissata' => ['valore' => $punti, 'utente_id' => $chi['persona'], 'il' => self::iso($riga['il'])]]);
        unset($suo['stime'][$sua['id']]);

        if ($sua['punti'] !== $punti) {
            $dopo = array_replace($sua, ['punti' => $punti]);
            $suo = self::coiPuntiNelloSprint(self::conLaVoce($suo, $dopo), $dopo);
        }

        $this->vocePuntiDalVoto = $sua['id'];
        $this->salvaProgetto($suo, $chi);
        $this->vocePuntiDalVoto = null;

        return [201, ['data' => $dati]];
    }

    /**
     * Una scrittura sul voto aperto di una voce: la responsabilità prima di tutto.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  list<string>  $bastano
     * @param  Closure(array<string, mixed>, array<string, mixed>): array<string, mixed>  $scrittura
     * @return array{int, array<string, mixed>}
     */
    private function sulVotoDiStima(array $chi, string $progetto, string $voce, array $bastano, int $stato, Closure $scrittura): array
    {
        $suo = $this->progettoScrum($chi['workspace'], $progetto);
        self::pretendiLaResponsabilitaDiScrum($suo, $chi, $bastano);
        $stima = $scrittura($suo, self::votoAperto($suo, self::voceDelProgetto($suo, $voce)['id']));
        $suo['stime'][$stima['voce_id']] = $stima;
        $this->salvaProgetto($suo, $chi);

        return [$stato, ['data' => self::formaDellaStima($stima, $chi)]];
    }

    /**
     * Ciò che le voci scritte fanno ai loro voti, da salvaProgetto: eliminata, stimata a mano, finita o passata a un tipo senza punti,
     * il voto si chiude. La stima cambiata a mano su una voce già fissata dal voto lascia la sua riga nel registro.
     *
     * @param  array<string, mixed>|null  $prima
     * @param  array<string, mixed>  $dopo
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function chiudiIVotiDelleVoci(?array $prima, array $dopo, array $chi): array
    {
        foreach ($prima['voci'] ?? [] as $id => $era) {
            $voce = $dopo['voci'][$id];

            if ($voce['eliminata']) {
                unset($dopo['stime'][$id]);

                continue;
            }

            $aMano = $voce['punti'] !== $era['punti'] && $this->vocePuntiDalVoto !== $id;

            if ($aMano || ($voce['stato'] === 'fatto' && $era['stato'] !== 'fatto') || ($voce['tipo'] !== $era['tipo'] && ! self::haIPunti($voce))) {
                unset($dopo['stime'][$id]);
            }

            $fissate = array_filter($dopo['registro_stime'] ?? [], fn (array $riga) => $riga['voce_id'] === $id && $riga['genere'] === 'fissata');

            if ($aMano && $voce['punti'] !== null && $fissate !== []) {
                $dopo['registro_stime'][] = self::rigaDelleStime($id, 'a_mano', $voce['punti'], null, $chi);
            }
        }

        return $dopo;
    }

    /**
     * Chi smette di essere Developer del progetto perde le carte ancora coperte; quelle scoperte restano.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private static function senzaLeCarteDiChiNonEPiuDeveloper(array $progetto, string $persona): array
    {
        return in_array('developer', self::funzioniNelProgetto($progetto, $persona), true) ? $progetto : self::senzaLeCarteCoperteDi($progetto, $persona);
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed> il progetto senza le carte ancora coperte di una persona
     */
    private static function senzaLeCarteCoperteDi(array $progetto, string $persona): array
    {
        foreach ($progetto['stime'] ?? [] as $voce => $stima) {
            $progetto['stime'][$voce]['voti'] = array_filter($stima['voti'], fn (array $voto) => $voto['scoperto'] || $voto['utente_id'] !== $persona);
        }

        return $progetto;
    }

    /**
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed> una riga del registro, con l'istante non ancora scritto in testo
     */
    private static function rigaDelleStime(string $voce, string $genere, int $valore, ?int $giro, array $chi): array
    {
        return [
            'id' => self::id(), 'voce_id' => $voce, 'genere' => $genere, 'valore' => $valore, 'giro' => $giro,
            'utente_id' => $chi['persona'], 'il' => now()->toImmutable()->startOfMillisecond(),
        ];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private static function votoAperto(array $progetto, string $voce): array
    {
        return $progetto['stime'][$voce] ?? throw new Problema('non_trovato');
    }

    /** @param array<string, mixed> $stima */
    private static function pretendiCarteCoperte(array $stima): void
    {
        if ($stima['scoperta']) {
            throw new Problema('carte_scoperte');
        }
    }

    /** @param array<string, mixed> $stima */
    private static function pretendiCarteScoperte(array $stima): void
    {
        if (! $stima['scoperta']) {
            throw new Problema('carte_coperte');
        }
    }

    /**
     * @param  array<string, mixed>  $stima
     * @return list<array{giro: int, utente_id: string, valore: string, scoperto: bool}>
     */
    private static function votiDelGiro(array $stima, int $giro): array
    {
        return array_values(array_filter($stima['voti'], fn (array $voto) => $voto['giro'] === $giro));
    }

    /** @param array<string, mixed> $stima */
    private static function postoDelVoto(array $stima, string $persona): ?int
    {
        foreach ($stima['voti'] as $posto => $voto) {
            if ($voto['giro'] === $stima['giro'] && $voto['utente_id'] === $persona) {
                return $posto;
            }
        }

        return null;
    }

    /**
     * A carte coperte il `valore` c'è solo nella riga di chi legge. I giri di prima sono tutti scoperti.
     *
     * @param  array<string, mixed>  $stima
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private static function formaDellaStima(array $stima, array $chi): array
    {
        $diAdesso = self::votiDelGiro($stima, $stima['giro']);
        $diPrima = [];

        for ($giro = 1; $giro < $stima['giro']; $giro++) {
            $suoi = array_filter(self::votiDelGiro($stima, $giro), fn (array $voto) => $voto['scoperto']);

            if ($suoi !== []) {
                $diPrima[] = ['giro' => $giro, 'voti' => array_values(array_map(fn (array $voto) => ['utente_id' => $voto['utente_id'], 'valore' => $voto['valore']], $suoi))];
            }
        }

        return [
            'voce_id' => $stima['voce_id'],
            'giro' => $stima['giro'],
            'scoperta' => $stima['scoperta'],
            'voti_n' => count($diAdesso),
            'voti' => array_map(fn (array $voto) => [
                'utente_id' => $voto['utente_id'], 'ha_votato' => true,
                ...($stima['scoperta'] || $voto['utente_id'] === $chi['persona'] ? ['valore' => $voto['valore']] : []),
            ], $diAdesso),
            'giri_precedenti' => $diPrima,
            'fissata' => null,
            'aperta_il' => self::iso($stima['aperta_il']),
        ];
    }
}
