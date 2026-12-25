<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// #5715 (zr-home-3f): `dispositivo_id` (#5652) facoltativo sui cinque ingressi che aprono un accesso. Che le risposte siano quelle del
// backoffice lo prova il FintoTest del backoffice; qui solo che il finto non lo rifiuti come campo estraneo e ne guardi la forma.

/** I cinque ingressi con un corpo che, a parte `dispositivo_id`, è valido (o fallisce per altro, mai per il campo). */
dataset('ingressi con dispositivo_id', [
    'accessi.crea' => ['/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]],
    'accessi.codici.verifica.crea' => ['/v1/accessi/codici/verifica', ['email' => 'anna@example.com', 'codice' => '123456']],
    'accessi.link.crea' => ['/v1/accessi/link', ['codice' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa']],
    'accessi.provider.crea' => ['/v1/accessi/provider/google', ['codice' => 'x', 'stato' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa']],
    'accessi.provider.conferme.crea' => ['/v1/accessi/provider/google/conferme', ['sospeso' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'codice' => '123456']],
]);

/** I pointer degli errori di una risposta 422, [] se non lo è. */
function puntatoriDi($risposta): array
{
    return $risposta->status() === 422 ? array_column($risposta->json('errors') ?? [], 'pointer') : [];
}

it('dispositivo_id ben formato non è mai la causa di un errore sui cinque ingressi (#5715)', function (string $percorso, array $corpo) {
    $finto = BackofficeFinto::attiva()->provider('google');
    $finto->persona('anna@example.com', PASSWORD);

    foreach ([str_repeat('a', 22), str_repeat('Z9_-', 16)] as $id) {
        expect(puntatoriDi(alFinto('POST', $percorso, $corpo + ['dispositivo_id' => $id])))->not->toContain('#/dispositivo_id');
    }
})->with('ingressi con dispositivo_id');

it('dispositivo_id fuori formato è 422 dati_non_validi su #/dispositivo_id, sui cinque ingressi (#5715)', function (string $percorso, array $corpo, mixed $id) {
    $finto = BackofficeFinto::attiva()->provider('google');
    $finto->persona('anna@example.com', PASSWORD);

    $risposta = alFinto('POST', $percorso, $corpo + ['dispositivo_id' => $id]);

    expect(esito($risposta))->toBe([422, 'dati_non_validi'])
        ->and(puntatoriDi($risposta))->toContain('#/dispositivo_id');
})->with('ingressi con dispositivo_id')->with([
    'corto' => str_repeat('a', 21),
    'lungo' => str_repeat('a', 65),
    'carattere fuori alfabeto' => str_repeat('a', 21).'!',
    'non è un testo' => 12345,
]);
