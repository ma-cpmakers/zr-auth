<?php

use Illuminate\Http\Client\Response;
use Zeiras\Auth\Testing\BackofficeFinto;

// #5530: il finto della conferma recente di chi è entrato con un provider. Che le risposte e gli errori siano quelli del backoffice lo prova
// il FintoTest del backoffice.

/** Lo stato e il codice dell'errore di una risposta del finto. */
function esitoConfermaProvider(Response $risposta): array
{
    return [$risposta->status(), $risposta->json('codice')];
}

/** Il finto con Google acceso e Anna entrata con Google (e Bruno con la password): [finto, gettone di Anna, gettone di Bruno]. */
function fintoConAnnaDaGoogle(): array
{
    $finto = BackofficeFinto::attiva()->provider('google', 'linkedin-openid');
    $finto->persona('bruno@example.com', PASSWORD, nome: 'Bruno');
    $finto->identitaDelProvider('google', 'codice-ingresso', 'anna@example.com', id: 'id-di-anna');
    $stato = alFinto('POST', '/v1/accessi/provider/google/autorizzazioni')->json('data.stato');
    $arrivo = alFinto('POST', '/v1/accessi/provider/google', ['codice' => 'codice-ingresso', 'stato' => $stato, 'termini_accettati' => true]);
    expect($arrivo->status())->toBe(201);

    return [$finto, $arrivo->json('data.gettone.gettone'), entraNelFinto('bruno@example.com')['gettone']['gettone']];
}

it('accessi.conferma.provider: parte, il provider risponde con la stessa identità, 200 con confermato_fino a dieci minuti (#5530)', function () {
    [$finto, $anna] = fintoConAnnaDaGoogle();
    $finto->identitaDelProvider('google', 'codice-conferma', 'anna@example.com', id: 'id-di-anna');

    $partenza = alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $anna);
    expect($partenza->status())->toBe(201)->and(array_keys($partenza->json('data')))->toBe(['url', 'stato', 'scade_il']);

    $conferma = alFinto('POST', '/v1/accessi/conferma/provider/google', ['codice' => 'codice-conferma', 'stato' => $partenza->json('data.stato')], $anna);

    expect($conferma->status())->toBe(200)
        ->and(array_keys($conferma->json('data')))->toBe(['confermato_fino'])
        ->and($conferma->json('data.confermato_fino'))->toEndWith('Z')
        ->and(esitoConfermaProvider(alFinto('POST', '/v1/accessi/conferma/provider/google', ['codice' => 'codice-conferma', 'stato' => $partenza->json('data.stato')], $anna)))->toBe([422, 'verifica_non_riuscita']);
});

it('accessi.conferma.provider.authorizations.crea: un accesso nato da un\'altra via è 422, un provider sconosciuto 404, senza gettone 401 (#5530)', function () {
    [, , $bruno] = fintoConAnnaDaGoogle();

    expect(esitoConfermaProvider(alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $bruno)))->toBe([422, 'verifica_non_riuscita'])
        ->and(esitoConfermaProvider(alFinto('POST', '/v1/accessi/conferma/provider/nessuno/authorizations', gettone: $bruno)))->toBe([404, 'non_trovato'])
        ->and(esitoConfermaProvider(alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations')))->toBe([401, 'gettone_assente'])
        ->and(esitoConfermaProvider(alFinto('POST', '/v1/accessi/conferma/provider/google', ['codice' => 'x', 'stato' => str_repeat('a', 43)])))->toBe([401, 'gettone_assente']);
});

it('accessi.conferma.provider.crea: un\'identità di un\'altra persona, lo stato di un\'altra via o già usato, e il provider sbagliato sono la stessa 422 (#5530)', function () {
    [$finto, $anna] = fintoConAnnaDaGoogle();
    $finto->identitaDelProvider('google', 'codice-di-altri', 'altri@example.com', id: 'id-di-altri');
    $finto->identitaDelProvider('google', 'codice-conferma', 'anna@example.com', id: 'id-di-anna');
    $finto->identitaDelProvider('linkedin-openid', 'codice-linkedin', 'anna@example.com', id: 'id-linkedin');

    $collegamento = alFinto('POST', '/v1/io/provider/google/autorizzazioni', gettone: $anna)->json('data.stato');
    $accesso = alFinto('POST', '/v1/accessi/provider/google/autorizzazioni')->json('data.stato');
    $usato = alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $anna)->json('data.stato');
    $altrui = alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $anna)->json('data.stato');

    $chiama = fn (string $codice, string $stato, string $provider = 'google') => esitoConfermaProvider(alFinto('POST', "/v1/accessi/conferma/provider/{$provider}", ['codice' => $codice, 'stato' => $stato], $anna));

    expect($chiama('codice-conferma', $collegamento))->toBe([422, 'verifica_non_riuscita'])
        ->and($chiama('codice-conferma', $accesso))->toBe([422, 'verifica_non_riuscita'])
        ->and($chiama('codice-conferma', $altrui, 'linkedin-openid'))->toBe([422, 'verifica_non_riuscita'])
        ->and($chiama('codice-conferma', str_repeat('z', 43)))->toBe([422, 'verifica_non_riuscita'])
        ->and($chiama('codice-di-altri', $usato))->toBe([422, 'verifica_non_riuscita']);
});

it('accessi.conferma.provider.crea: lo stato di conferma non fa entrare né collegare nessuno (#5530)', function () {
    [$finto, $anna] = fintoConAnnaDaGoogle();
    $finto->identitaDelProvider('google', 'codice-conferma', 'anna@example.com', id: 'id-di-anna');
    $stato = alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $anna)->json('data.stato');

    expect(esitoConfermaProvider(alFinto('POST', '/v1/accessi/provider/google', ['codice' => 'codice-conferma', 'stato' => $stato])))->toBe([422, 'verifica_non_riuscita']);

    $stato = alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $anna)->json('data.stato');

    expect(esitoConfermaProvider(alFinto('POST', '/v1/io/provider/google', ['codice' => 'codice-conferma', 'stato' => $stato], $anna)))->toBe([422, 'verifica_non_riuscita']);
});

it('accessi.conferma.provider.crea: oltre cinque tentativi in dieci minuti per gettone è 429 troppe_richieste, anche con lo stato giusto (#5530)', function () {
    [$finto, $anna] = fintoConAnnaDaGoogle();
    $finto->identitaDelProvider('google', 'codice-conferma', 'anna@example.com', id: 'id-di-anna');

    foreach (range(1, 5) as $_) {
        alFinto('POST', '/v1/accessi/conferma/provider/google', ['codice' => 'x', 'stato' => str_repeat('a', 43)], $anna);
    }

    $stato = alFinto('POST', '/v1/accessi/conferma/provider/google/authorizations', gettone: $anna)->json('data.stato');

    expect(esitoConfermaProvider(alFinto('POST', '/v1/accessi/conferma/provider/google', ['codice' => 'codice-conferma', 'stato' => $stato], $anna)))->toBe([429, 'troppe_richieste']);
});
