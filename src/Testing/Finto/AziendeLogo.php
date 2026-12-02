<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * Il logo di un'azienda (#4589): `aziende.logo.mostra`, `.modifica` ed `.elimina`, come AziendeController del backoffice. Il finto non ridisegna
 * l'immagine: controlla il peso (2 MB), il formato (JPEG, PNG o WebP dai primi byte) e, per un PNG, il lato (6000 px) e i pixel totali (25 milioni),
 * tiene l'impronta del file e in lettura dà un WebP minimo, lo stesso per tutti.
 */
trait AziendeLogo
{
    /** @var array<string, string> l'impronta del logo vivo, per azienda */
    private array $loghiDelleAziende = [];

    /** @return array{0: int, 1: ?string, 2: array<string, string>} */
    private function mostraLogoDellAzienda(Request $richiesta, string $azienda): array
    {
        $this->ruoliNellAzienda($this->autentica($richiesta)['persona'], $azienda);
        $etag = '"'.($this->loghiDelleAziende[$azienda] ?? throw new Problema('non_trovato')).'"';
        $header = ['ETag' => $etag, 'Cache-Control' => 'no-cache, private', 'X-Content-Type-Options' => 'nosniff'];
        $chiesti = array_map(fn (string $voce) => preg_replace('#^W/#', '', trim($voce)), explode(',', self::header($richiesta, 'If-None-Match') ?? ''));

        if (in_array($etag, $chiesti, true) || in_array('*', $chiesti, true)) {
            return [304, null, $header];
        }

        return [200, base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==', true) ?: '', $header + ['Content-Type' => 'image/webp']];
    }

    /** @return array{int, array<string, mixed>} */
    private function modificaLogoDellAzienda(Request $richiesta, string $azienda): array
    {
        $persona = $this->chiAmministraLAzienda($richiesta, $azienda);
        $this->frena('freni:persona:aziende.logo.modifica:'.$persona, self::FRENI['azienda_logo'], self::ORA);

        $file = $this->fileDelForm($richiesta, 'regole.immagine_peso_azienda');
        $errore = $this->erroreDelLogo($file);

        if ($errore !== null) {
            throw new Problema('dati_non_validi', [$errore]);
        }

        $ora = now()->toImmutable()->startOfMillisecond();
        $prima = $this->voceAzienda($azienda)['logo_aggiornato_il'];
        $prima = $prima === null ? null : $ora->parse($prima);
        $istante = self::iso($prima !== null && $ora->lte($prima) ? $prima->addMillisecond() : $ora);

        $this->loghiDelleAziende[$azienda] = hash('sha256', $file);
        $this->istanteDelLogo($azienda, $istante);

        return [200, ['data' => ['aggiornata_il' => $istante]]];
    }

    /** @return array{int, null} */
    private function eliminaLogoDellAzienda(Request $richiesta, string $azienda): array
    {
        $persona = $this->chiAmministraLAzienda($richiesta, $azienda);
        $this->frena('freni:persona:aziende.logo.elimina:'.$persona, self::FRENI['azienda_logo'], self::ORA);

        if (! isset($this->loghiDelleAziende[$azienda])) {
            throw new Problema('non_trovato');
        }

        unset($this->loghiDelleAziende[$azienda]);
        $this->istanteDelLogo($azienda, null);

        return [204, null];
    }

    /** La persona del gettone, se è proprietario o amministratore di almeno un workspace dell'azienda (404 se non è sua, poi 403). */
    private function chiAmministraLAzienda(Request $richiesta, string $azienda): string
    {
        $persona = $this->autentica($richiesta)['persona'];

        if (array_intersect(['proprietario', 'amministratore'], $this->ruoliNellAzienda($persona, $azienda)) === []) {
            throw new Problema('permesso_negato');
        }

        return $persona;
    }

    private function istanteDelLogo(string $azienda, ?string $istante): void
    {
        $dati = [...$this->voceAzienda($azienda), 'logo_aggiornato_il' => $istante];
        unset($dati['id'], $dati['nome']);
        $this->datiAziende[$azienda] = $dati;
    }

    /** @return array{detail: string, regola: string, pointer: string}|null */
    private function erroreDelLogo(string $file): ?array
    {
        $errore = fn (string $regola, string $chiave, array $parametri = []) => ['detail' => $this->testi->testo($chiave, $parametri), 'regola' => $regola, 'pointer' => '#/file'];
        $png = str_starts_with($file, "\x89PNG\r\n\x1a\n");

        if (strlen($file) > 2 * 1024 * 1024) {
            return $errore('troppo_lungo', 'regole.immagine_peso_azienda');
        }

        if (! (str_starts_with($file, "\xFF\xD8\xFF") || $png || (str_starts_with($file, 'RIFF') && substr($file, 8, 4) === 'WEBP'))) {
            return $errore('formato', 'regole.immagine_formato');
        }

        if ($png && strlen($file) >= 24) {
            /** @var array{larghezza: int, altezza: int} $lati */
            $lati = unpack('Nlarghezza/Naltezza', substr($file, 16, 8));

            if ($lati['larghezza'] > 6000 || $lati['altezza'] > 6000) {
                return $errore('fuori_intervallo', 'regole.immagine_lato', ['lato' => 6000]);
            }

            if ($lati['larghezza'] * $lati['altezza'] > 25_000_000) {
                return $errore('fuori_intervallo', 'regole.immagine_pixel', ['megapixel' => 25.0]);
            }
        }

        return null;
    }
}
