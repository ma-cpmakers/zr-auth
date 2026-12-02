<?php

namespace Zeiras\Auth\Errori;

use RuntimeException;
use Throwable;

/**
 * Il backoffice non ha dato una risposta da usare: non risponde entro il timeout, la connessione cade, un 5xx, una
 * risposta senza JSON o senza la forma attesa. Non è mai una lista vuota: chi chiama decide cosa mostrare.
 */
final class BackofficeNonRisponde extends RuntimeException
{
    /**
     * @param  int|null  $riprovaFra  i secondi di `Retry-After` di un 5xx senza JSON (come `ErroreApi::riprovaFra`), null se
     *                                manca, non è un intero o la causa non è un 5xx
     */
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null, public readonly ?int $riprovaFra = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
