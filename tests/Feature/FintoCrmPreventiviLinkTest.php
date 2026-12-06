<?php

// #4801: crm.preventivi.link.crea nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.

/** @return array{string, string, array<string, string>} il preventivo di Carla, il gettone suo e i gettoni dello studio */
function preventivoDelFinto(): array
{
    [, $gettoni] = studioColCrm();
    $persona = alFinto('POST', '/v1/crm/persone', ['nome' => 'Anna'], $gettoni['carla'])->json('data.id');
    $preventivo = alFinto('POST', '/v1/crm/preventivi', [
        'persona_id' => $persona,
        'righe' => [['descrizione' => 'Consulenza', 'quantita' => 1, 'prezzo_unitario' => ['importo' => 10000, 'valuta' => 'EUR']]],
    ], $gettoni['carla']);

    expect($preventivo->status())->toBe(201, $preventivo->body());

    return [$preventivo->json('data.id'), $gettoni['carla'], $gettoni];
}

it('il link nasce senza mandare email: 201 con token, scade_il null e creato_il; il preventivo non cambia e la bozza è 409 preventivo_stato_non_ammesso', function () {
    [$id, $carla] = preventivoDelFinto();

    $bozza = alFinto('POST', "/v1/crm/preventivi/{$id}/link", null, $carla);
    expect($bozza->status())->toBe(409)->and($bozza->json('codice'))->toBe('preventivo_stato_non_ammesso');

    alFinto('POST', "/v1/crm/preventivi/{$id}/invio", ['modo' => 'manuale'], $carla, intestazioni: ['If-Match' => alFinto('GET', "/v1/crm/preventivi/{$id}", null, $carla)->header('ETag')]);
    $prima = alFinto('GET', "/v1/crm/preventivi/{$id}", null, $carla);
    $nato = alFinto('POST', "/v1/crm/preventivi/{$id}/link", null, $carla);
    $dopo = alFinto('GET', "/v1/crm/preventivi/{$id}", null, $carla);

    expect($nato->status())->toBe(201, $nato->body())
        ->and(array_keys($nato->json('data')))->toBe(['token', 'scade_il', 'creato_il'])
        ->and(strlen($nato->json('data.token')))->toBe(43)
        ->and($nato->json('data.scade_il'))->toBeNull()
        ->and($nato->header('Cache-Control'))->toContain('no-store')
        ->and($dopo->header('ETag'))->toBe($prima->header('ETag'))
        ->and($dopo->json('data.stato'))->toBe('inviato');
});

it('il link vivo è uno solo: il token di prima smette di aprire, quello nuovo apre; un campo nel corpo è 422 campo_estraneo', function () {
    [$id, $carla] = preventivoDelFinto();
    alFinto('POST', "/v1/crm/preventivi/{$id}/invio", ['modo' => 'manuale'], $carla, intestazioni: ['If-Match' => alFinto('GET', "/v1/crm/preventivi/{$id}", null, $carla)->header('ETag')]);

    $primo = alFinto('POST', "/v1/crm/preventivi/{$id}/link", null, $carla)->json('data.token');
    $secondo = alFinto('POST', "/v1/crm/preventivi/{$id}/link", [], $carla)->json('data.token');
    $estraneo = alFinto('POST', "/v1/crm/preventivi/{$id}/link", ['scade_il' => '2027-01-01T00:00:00.000Z'], $carla);

    expect($primo)->not->toBe($secondo)
        ->and(alFinto('POST', '/v1/preventivi/pubblici/lettura', ['token' => $primo])->status())->toBe(404)
        ->and(alFinto('POST', '/v1/preventivi/pubblici/lettura', ['token' => $secondo])->status())->toBe(200)
        ->and($estraneo->status())->toBe(422)
        ->and($estraneo->json('errors.0.regola'))->toBe('campo_estraneo');
});
