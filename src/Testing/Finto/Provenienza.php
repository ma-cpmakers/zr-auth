<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;

/**
 * Da dove una persona ha fatto un accesso (#2212), come App\Provenienza del backoffice: dai due header firmati del client (`Zr-Agente`, `Zr-Luogo`) il browser e il sistema ridotti,
 * la città e il paese. Mai lo user-agent intero né l'IP; un valore che non torna dà null e l'accesso riesce lo stesso.
 */
trait Provenienza
{
    /** Lo user-agent firmato della richiesta in corso (`Zr-Agente`), null se il client non l'ha mandato. */
    private ?string $agenteFirmato = null;

    /** Il luogo firmato della richiesta in corso (`Zr-Luogo`), null se il client non l'ha mandato. */
    private ?string $luogoFirmato = null;

    /**
     * Le chiavi di un accesso nuovo: browser e sistema, città e paese, e l'ultimo uso, che alla nascita è adesso.
     *
     * @return array{browser: ?string, sistema: ?string, luogo_citta: ?string, luogo_paese: ?string, ultimo_uso_il: CarbonImmutable}
     */
    private function provenienzaDellaRichiesta(): array
    {
        [$browser, $sistema] = $this->agenteFirmato === null ? [null, null] : self::dispositivoDi($this->agenteFirmato);
        [$citta, $paese] = $this->luogoFirmato === null ? [null, null] : self::luogoDi($this->luogoFirmato);

        return [
            'browser' => $browser,
            'sistema' => $sistema,
            'luogo_citta' => $citta,
            'luogo_paese' => $paese,
            'ultimo_uso_il' => now()->toImmutable()->startOfMillisecond(),
        ];
    }

    /**
     * L'accesso come lo vede `accessi.elenca` per `dispositivo` e `luogo`: l'oggetto o null.
     *
     * @param  array<string, mixed>  $accesso
     * @return array{dispositivo: ?array{browser: ?string, sistema: ?string}, luogo: ?array{citta: ?string, paese: string}, ultimo_uso_il: ?string}
     */
    private static function provenienzaInElenco(array $accesso): array
    {
        $browser = $accesso['browser'] ?? null;
        $sistema = $accesso['sistema'] ?? null;
        $paese = $accesso['luogo_paese'] ?? null;
        $ultimo = $accesso['ultimo_uso_il'] ?? null;

        return [
            'dispositivo' => $browser === null && $sistema === null ? null : ['browser' => $browser, 'sistema' => $sistema],
            'luogo' => $paese === null ? null : ['citta' => $accesso['luogo_citta'] ?? null, 'paese' => $paese],
            'ultimo_uso_il' => $ultimo === null ? null : self::iso($ultimo),
        ];
    }

    /**
     * Il browser e il sistema di uno user-agent, ridotti: `Chrome 120` e `macOS`. Un valore troppo lungo o con caratteri di controllo non si legge.
     *
     * @return array{?string, ?string}
     */
    private static function dispositivoDi(string $agente): array
    {
        if ($agente === '' || strlen($agente) > 512 || preg_match('/[\x00-\x1f\x7f]/', $agente) === 1) {
            return [null, null];
        }

        // L'ordine conta: Edge, Opera e Samsung Browser dicono anche Chrome, e Chrome dice anche Safari.
        $browser = null;

        foreach ([
            'Edge' => '/\b(?:Edg|EdgA|EdgiOS|Edge)\/(\d+)/',
            'Opera' => '/\b(?:OPR|Opera)\/(\d+)/',
            'Samsung Internet' => '/\bSamsungBrowser\/(\d+)/',
            'Firefox' => '/\b(?:Firefox|FxiOS)\/(\d+)/',
            'Chrome' => '/\b(?:Chrome|CriOS)\/(\d+)/',
            'Safari' => '/\bVersion\/(\d+)[\d.]*\s+(?:Mobile\/\S+\s+)?Safari\//',
        ] as $nome => $modello) {
            if (preg_match($modello, $agente, $trovato) === 1) {
                $browser = $nome.' '.$trovato[1];
                break;
            }
        }

        // iOS prima di macOS (un iPhone dice «like Mac OS X»), Android prima di Linux.
        $sistema = match (true) {
            preg_match('/\b(?:iPhone|iPad|iPod)\b/', $agente) === 1 => 'iOS',
            preg_match('/\bAndroid\b/', $agente) === 1 => 'Android',
            preg_match('/\bCrOS\b/', $agente) === 1 => 'ChromeOS',
            preg_match('/\bWindows\b/', $agente) === 1 => 'Windows',
            preg_match('/\bMacintosh\b|\bMac OS X\b/', $agente) === 1 => 'macOS',
            preg_match('/\bLinux\b|\bX11\b/', $agente) === 1 => 'Linux',
            default => null,
        };

        return [$browser, $sistema];
    }

    /**
     * La città e il paese di `Zr-Luogo`: `PAESE` o `PAESE;città`, il paese di due lettere maiuscole e la città con la percent-encoding, da 1 a 100 caratteri fra lettere, spazi,
     * apostrofi, punti, trattini e parentesi. Un valore che non torna, o un paese che non dice niente (`XX`, `T1`), non dà un luogo.
     *
     * @return array{?string, ?string}
     */
    private static function luogoDi(string $luogo): array
    {
        $parti = explode(';', $luogo, 2);

        if (preg_match('/^[A-Z]{2}\z/', $parti[0]) !== 1 || in_array($parti[0], ['XX', 'T1'], true)) {
            return [null, null];
        }

        if (! isset($parti[1])) {
            return [null, $parti[0]];
        }

        $citta = rawurldecode($parti[1]);

        if (! mb_check_encoding($citta, 'UTF-8') || mb_strlen($citta) < 1 || mb_strlen($citta) > 100 || preg_match('/^[\p{L}\p{M}][\p{L}\p{M} \'’.\-()]*\z/u', $citta) !== 1) {
            return [null, $parti[0]];
        }

        return [$citta, $parti[0]];
    }
}
