<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * La regola del backoffice (App\Rules\TestoScritto), perché il finto risponda come lui (#5773): un testo lungo scritto da un utente, dove l'a capo è legittimo
 * (l'obiettivo di un progetto di AI Board). Rifiuta gli stessi caratteri di `NomeScritto` (controllo, U+2028/2029, direzione, larghezza zero) tranne `\n` e `\r`,
 * e un testo che non è UTF-8 valido. Il messaggio è `regole.carattere_non_ammesso_nel_testo`.
 */
final class TestoScritto implements ValidationRule
{
    private const VIETATI = '\x{0000}-\x{0009}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}\x{2060}\x{FEFF}';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/['.self::VIETATI.']/u', $value) !== 0) {
            $fail('regole.carattere_non_ammesso_nel_testo')->translate();
        }
    }
}
