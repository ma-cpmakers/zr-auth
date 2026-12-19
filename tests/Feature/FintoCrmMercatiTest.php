<?php

// #5280 (CRM Mercati M1): i mercati e il mercato_id di contatti, aziende e trattative nel finto. Qui ciò che un frontend vede dal suo lato; che le
// risposte e gli errori siano quelli del backoffice lo prova il suo FintoTest.

/** @return array<string, mixed> un mercato del Messico, con il codice dato */
function mercatoDelFinto(string $codice = 'mx', array $campi = []): array
{
    return ['codice' => $codice, 'nome' => ['it' => 'Messico', 'es' => 'México'], 'paesi' => ['MX'], 'valuta' => 'MXN', ...$campi];
}

it('il mercato predefinito c\'è dal primo uso, e un mercato nuovo ha il suo codice unico (M1.1)', function () {
    [, $gettoni] = studioColCrm();

    $elenco = alFinto('GET', '/v1/crm/mercati', null, $gettoni['bruno']);
    $creato = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto(), $gettoni['bruno']);
    $doppio = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto(), $gettoni['bruno']);

    expect($elenco->status())->toBe(200)
        ->and(array_column($elenco->json('data'), 'codice'))->toBe(['predefinito'])
        ->and($creato->status())->toBe(201)
        ->and($creato->json('data.valuta'))->toBe('MXN')
        ->and($doppio->status())->toBe(422)
        ->and($doppio->json('errors.0.pointer'))->toBe('#/codice');
});

it('mercato_id nasce, si legge e si toglie in un contatto, in un\'azienda e in una trattativa (M1.2)', function () {
    [, $gettoni] = studioColCrm();
    $gettone = $gettoni['carla'];
    $mercato = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto(), $gettoni['bruno'])->json('data.id');
    $pipeline = alFinto('POST', '/v1/crm/pipeline', ['nome' => 'Vendite', 'fasi' => [['nome' => 'Contatto', 'probabilita' => 10]]], $gettoni['bruno'])->json('data.id');

    $persona = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'mercato_id' => strtoupper($mercato)], $gettone);
    $azienda = alFinto('POST', '/v1/crm/organizzazioni', ['nome' => 'Rossi Srl', 'mercato_id' => $mercato], $gettone);
    $trattativa = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato], $gettone);
    $senza = alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco'], $gettone);

    expect($persona->status())->toBe(201)
        ->and($persona->json('data.mercato_id'))->toBe($mercato)
        ->and($azienda->json('data.mercato_id'))->toBe($mercato)
        ->and($trattativa->json('data.mercato_id'))->toBe($mercato)
        ->and($senza->json('data.mercato_id'))->toBeNull();

    foreach ([['persone', $persona], ['organizzazioni', $azienda], ['trattative', $trattativa]] as [$tipo, $creata]) {
        $tolto = alFinto('PATCH', "/v1/crm/{$tipo}/".$creata->json('data.id'), ['mercato_id' => null], $gettone);

        expect($tolto->status())->toBe(200)
            ->and($tolto->json('data.mercato_id'))->toBeNull();
    }
});

it('un mercato che non c\'è è 422 non_trovato su #/mercato_id, in creazione e in modifica (M1.2)', function () {
    [, $gettoni] = studioColCrm();
    $gettone = $gettoni['carla'];
    $persona = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $gettone);

    $crea = alFinto('POST', '/v1/crm/organizzazioni', ['nome' => 'Rossi Srl', 'mercato_id' => '01zzzzzzzzzzzzzzzzzzzzzzzz'], $gettone);
    $modifica = alFinto('PATCH', '/v1/crm/persone/'.$persona->json('data.id'), ['mercato_id' => '01zzzzzzzzzzzzzzzzzzzzzzzz'], $gettone);

    expect($crea->status())->toBe(422)
        ->and($crea->json('errors.0.pointer'))->toBe('#/mercato_id')
        ->and($crea->json('errors.0.regola'))->toBe('non_trovato')
        ->and($modifica->status())->toBe(422)
        ->and($modifica->json('errors.0.pointer'))->toBe('#/mercato_id');
});

it('il filtro mercato_id: contatti e aziende ignoti danno un elenco vuoto, le trattative 422 (M1.3)', function () {
    [, $gettoni] = studioColCrm();
    $gettone = $gettoni['carla'];
    $mercato = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto(), $gettoni['bruno'])->json('data.id');
    $pipeline = alFinto('POST', '/v1/crm/pipeline', ['nome' => 'Vendite', 'fasi' => [['nome' => 'Contatto', 'probabilita' => 10]]], $gettoni['bruno'])->json('data.id');
    $giulia = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'mercato_id' => $mercato], $gettone)->json('data.id');
    alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco'], $gettone);
    $rossi = alFinto('POST', '/v1/crm/organizzazioni', ['nome' => 'Rossi Srl', 'mercato_id' => $mercato], $gettone)->json('data.id');
    alFinto('POST', '/v1/crm/organizzazioni', ['nome' => 'Bianchi Srl'], $gettone);
    $fornitura = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato], $gettone)->json('data.id');
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Altra', 'pipeline_id' => $pipeline], $gettone);

    $ids = fn ($risposta) => array_column($risposta->json('data'), 'id');

    expect($ids(alFinto('GET', '/v1/crm/persone?mercato_id='.$mercato, null, $gettone)))->toBe([$giulia])
        ->and($ids(alFinto('GET', '/v1/crm/organizzazioni?mercato_id='.strtoupper($mercato), null, $gettone)))->toBe([$rossi])
        ->and($ids(alFinto('GET', '/v1/crm/trattative?mercato_id='.$mercato, null, $gettone)))->toBe([$fornitura])
        ->and($ids(alFinto('GET', '/v1/crm/persone?mercato_id=01zzzzzzzzzzzzzzzzzzzzzzzz', null, $gettone)))->toBe([])
        ->and($ids(alFinto('GET', '/v1/crm/organizzazioni?mercato_id=01zzzzzzzzzzzzzzzzzzzzzzzz', null, $gettone)))->toBe([]);

    $ignoto = alFinto('GET', '/v1/crm/trattative?mercato_id=01zzzzzzzzzzzzzzzzzzzzzzzz', null, $gettone);

    expect($ignoto->status())->toBe(422)
        ->and($ignoto->json('errors.0.parameter'))->toBe('mercato_id');
});
