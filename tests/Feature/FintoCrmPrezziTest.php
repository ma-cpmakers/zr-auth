<?php

// #5299 (CRM Mercati M2b): i prezzi per mercato delle voci del catalogo nel finto. Qui ciò che un frontend vede dal suo lato; che le risposte e
// gli errori siano quelli del backoffice lo prova il suo FintoTest.

/** @return array{string, string, array<string, string>} la voce, il mercato del Messico e i gettoni dello studio */
function voceConMercatoNelFinto(): array
{
    [, $gettoni] = studioColCrm();
    $voce = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Corso'], $gettoni['bruno'])->json('data.id');
    $mercato = alFinto('POST', '/v1/crm/mercati', ['codice' => 'mx', 'nome' => ['it' => 'Messico'], 'paesi' => ['MX'], 'valuta' => 'MXN'], $gettoni['bruno'])->json('data.id');

    return [$voce, $mercato, $gettoni];
}

it('una voce nuova ha prezzi vuoti; un prezzo nasce con la valuta del mercato e la voce lo porta (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();

    $prima = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['carla']);
    $crea = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => strtoupper($mercato), 'importo' => 49900, 'imposte_incluse' => true], $gettoni['bruno']);
    $dopo = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['carla']);

    expect($prima->json('data.prezzi'))->toBe([])
        ->and($crea->status())->toBe(201)
        ->and($crea->header('Location'))->toBe("/v1/crm/catalogo/{$voce}/prezzi/".$crea->json('data.id'))
        ->and($crea->json('data'))->toMatchArray(['mercato_id' => $mercato, 'importo' => 49900, 'valuta' => 'MXN', 'imposte_incluse' => true])
        ->and($dopo->json('data.prezzi'))->toHaveCount(1)
        ->and($dopo->json('data.prezzi.0.id'))->toBe($crea->json('data.id'))
        ->and($dopo->header('ETag'))->not->toBe($prima->header('ETag'))
        ->and($dopo->json('data.aggiornata_il'))->not->toBe($prima->json('data.aggiornata_il'));
});

it('un secondo prezzo per lo stesso mercato è 409 prezzo_esistente con prezzo_id, e non scrive niente (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $primo = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 100, 'imposte_incluse' => false], $gettoni['bruno']);

    $doppio = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 200, 'imposte_incluse' => false], $gettoni['bruno']);

    expect($doppio->status())->toBe(409)
        ->and($doppio->json('codice'))->toBe('prezzo_esistente')
        ->and($doppio->json('prezzo_id'))->toBe($primo->json('data.id'))
        ->and(alFinto('GET', "/v1/crm/catalogo/{$voce}/prezzi", null, $gettoni['bruno'])->json('data'))->toHaveCount(1);
});

it('la creazione rifiuta la valuta, un mercato che non c\'è e un importo fuori misura, ciascuno col suo pointer (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $crea = fn (array $corpo) => alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", $corpo, $gettoni['bruno']);
    $buono = ['mercato_id' => $mercato, 'importo' => 100, 'imposte_incluse' => true];

    $valuta = $crea([...$buono, 'valuta' => 'EUR']);
    $ignoto = $crea([...$buono, 'mercato_id' => '01zzzzzzzzzzzzzzzzzzzzzzzz']);
    $negativo = $crea([...$buono, 'importo' => -1]);
    $troppo = $crea([...$buono, 'importo' => 1000000000001]);
    $frazione = $crea([...$buono, 'importo' => 1.5]);
    $manca = $crea(['mercato_id' => $mercato]);

    expect($valuta->status())->toBe(422)
        ->and($valuta->json('errors.0.pointer'))->toBe('#/valuta')
        ->and($ignoto->status())->toBe(422)
        ->and($ignoto->json('errors.0.pointer'))->toBe('#/mercato_id')
        ->and($negativo->json('errors.0.pointer'))->toBe('#/importo')
        ->and($troppo->json('errors.0.pointer'))->toBe('#/importo')
        ->and($frazione->json('errors.0.pointer'))->toBe('#/importo')
        ->and($manca->status())->toBe(422)
        ->and(array_column($manca->json('errors'), 'pointer'))->toContain('#/importo', '#/imposte_incluse');
});

it('la modifica cambia importo e imposte; una modifica che non cambia niente non tocca la voce; mercato e valuta sono 422 (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $prezzo = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 100, 'imposte_incluse' => false], $gettoni['bruno'])->json('data.id');
    $etag = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['bruno'])->header('ETag');

    $uguale = alFinto('PATCH', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", ['importo' => 100], $gettoni['bruno']);
    $stessa = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['bruno'])->header('ETag');
    $cambia = alFinto('PATCH', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", ['importo' => 250, 'imposte_incluse' => true], $gettoni['bruno']);
    $altra = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['bruno'])->header('ETag');
    $mercatoNuovo = alFinto('PATCH', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", ['mercato_id' => $mercato], $gettoni['bruno']);
    $valuta = alFinto('PATCH', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", ['valuta' => 'EUR'], $gettoni['bruno']);

    expect($uguale->status())->toBe(200)
        ->and($stessa)->toBe($etag)
        ->and($cambia->status())->toBe(200)
        ->and($cambia->json('data'))->toMatchArray(['importo' => 250, 'imposte_incluse' => true])
        ->and($altra)->not->toBe($etag)
        ->and($mercatoNuovo->status())->toBe(422)
        ->and($valuta->status())->toBe(422);
});

it('l\'eliminazione toglie il prezzo: 204, poi 404, e la voce torna senza; un nuovo prezzo per quel mercato è possibile (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $prezzo = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 100, 'imposte_incluse' => false], $gettoni['bruno'])->json('data.id');

    $elimina = alFinto('DELETE', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", null, $gettoni['bruno']);
    $ancora = alFinto('DELETE', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", null, $gettoni['bruno']);
    $modifica = alFinto('PATCH', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", ['importo' => 1], $gettoni['bruno']);
    $rinasce = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 300, 'imposte_incluse' => true], $gettoni['bruno']);

    expect($elimina->status())->toBe(204)
        ->and($ancora->status())->toBe(404)
        ->and($modifica->status())->toBe(404)
        ->and($rinasce->status())->toBe(201)
        ->and(alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['bruno'])->json('data.prezzi'))->toHaveCount(1);
});

it('un prezzo di un\'altra voce è 404 e un membro non scrive (403), ma legge (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $altra = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Altro'], $gettoni['bruno'])->json('data.id');
    $prezzo = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 100, 'imposte_incluse' => false], $gettoni['bruno'])->json('data.id');

    $estraneo = alFinto('PATCH', "/v1/crm/catalogo/{$altra}/prezzi/{$prezzo}", ['importo' => 1], $gettoni['bruno']);
    $membro = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 1, 'imposte_incluse' => false], $gettoni['carla']);
    $legge = alFinto('GET', "/v1/crm/catalogo/{$voce}/prezzi", null, $gettoni['carla']);

    expect($estraneo->status())->toBe(404)
        ->and($membro->status())->toBe(403)
        ->and($legge->status())->toBe(200)
        ->and($legge->json('data'))->toHaveCount(1);
});

it('mercato_id in mostra e in elenca aggiunge prezzo_mercato: il prezzo in quel mercato o null, mai quello base; un mercato ignoto è 422 (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $altro = alFinto('POST', '/v1/crm/mercati', ['codice' => 'ar', 'nome' => ['it' => 'Argentina'], 'paesi' => ['AR'], 'valuta' => 'ARS'], $gettoni['bruno'])->json('data.id');
    alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 49900, 'imposte_incluse' => true], $gettoni['bruno']);

    $senza = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['bruno']);
    $con = alFinto('GET', "/v1/crm/catalogo/{$voce}?mercato_id={$mercato}", null, $gettoni['bruno']);
    $nullo = alFinto('GET', "/v1/crm/catalogo/{$voce}?mercato_id={$altro}", null, $gettoni['bruno']);
    $elenco = alFinto('GET', "/v1/crm/catalogo?mercato_id={$mercato}", null, $gettoni['bruno']);
    $elencoNullo = alFinto('GET', "/v1/crm/catalogo?mercato_id={$altro}", null, $gettoni['bruno']);
    $ignoto = alFinto('GET', "/v1/crm/catalogo/{$voce}?mercato_id=01zzzzzzzzzzzzzzzzzzzzzzzz", null, $gettoni['bruno']);

    expect(array_key_exists('prezzo_mercato', $senza->json('data')))->toBeFalse()
        ->and($con->json('data.prezzo_mercato'))->toBe(['importo' => 49900, 'valuta' => 'MXN', 'imposte_incluse' => true])
        ->and(array_key_exists('prezzo_mercato', $nullo->json('data')))->toBeTrue()
        ->and($nullo->json('data.prezzo_mercato'))->toBeNull()
        ->and($con->header('ETag'))->not->toBe($nullo->header('ETag'))
        ->and($elenco->json('data.0.prezzo_mercato.importo'))->toBe(49900)
        ->and($elencoNullo->json('data.0.prezzo_mercato'))->toBeNull()
        ->and($ignoto->status())->toBe(422)
        ->and($ignoto->json('errors.0.pointer'))->toBe('#/mercato_id');
});

it('ogni scrittura di un prezzo è una riga modificata, col solo campo prezzi, nella cronologia della voce (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $prezzo = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $mercato, 'importo' => 100, 'imposte_incluse' => false], $gettoni['bruno'])->json('data.id');
    alFinto('PATCH', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", ['importo' => 200], $gettoni['bruno']);
    alFinto('DELETE', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", null, $gettoni['bruno']);

    $cronologia = alFinto('GET', "/v1/crm/catalogo/{$voce}/cronologia", null, $gettoni['bruno']);
    $righe = array_values(array_filter($cronologia->json('data'), fn (array $riga) => $riga['tipo'] === 'modificata'));

    expect($righe)->toHaveCount(3)
        ->and($righe[0]['campi'])->toBe([['campo' => 'prezzi']]);
});

it('l\'ETag di una voce senza mercato_id è quello che If-Match accetta in modifica; con mercato_id è un altro (M2b)', function () {
    [$voce, $mercato, $gettoni] = voceConMercatoNelFinto();
    $etag = alFinto('GET', "/v1/crm/catalogo/{$voce}", null, $gettoni['bruno'])->header('ETag');
    $delMercato = alFinto('GET', "/v1/crm/catalogo/{$voce}?mercato_id={$mercato}", null, $gettoni['bruno'])->header('ETag');
    $vecchio = alFinto('PATCH', "/v1/crm/catalogo/{$voce}", ['descrizione' => 'Con un tag di un altro mercato'], $gettoni['bruno'], null, ['If-Match' => $delMercato]);
    $buono = alFinto('PATCH', "/v1/crm/catalogo/{$voce}", ['descrizione' => 'Con il tag letto'], $gettoni['bruno'], null, ['If-Match' => $etag]);

    expect($delMercato)->not->toBe($etag)
        ->and($vecchio->status())->toBe(412)
        ->and($buono->status())->toBe(200);
});
