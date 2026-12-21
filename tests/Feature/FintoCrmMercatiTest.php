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

/**
 * Lo studio col suo CRM, un mercato in pesos e una pipeline a una fase: ciò che serve per le trattative con una valuta (M1.4).
 *
 * @return array{string, string, string, string} gettone, id del mercato, id della pipeline, id della fase
 */
function crmConMercatoInPesos(): array
{
    [, $gettoni] = studioColCrm();
    $mercato = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto(), $gettoni['bruno'])->json('data.id');
    $pipeline = alFinto('POST', '/v1/crm/pipeline', ['nome' => 'Vendite', 'fasi' => [['nome' => 'Contatto', 'probabilita' => 50]]], $gettoni['bruno']);

    return [$gettoni['carla'], $mercato, $pipeline->json('data.id'), $pipeline->json('data.fasi.0.id')];
}

it('la valuta di una trattativa è quella del suo mercato: scritta con il valore, tolta con lui (M1.4a)', function () {
    [$gettone, $mercato, $pipeline] = crmConMercatoInPesos();

    $giusta = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato, 'valore' => ['importo' => 1000, 'valuta' => 'MXN']], $gettone);
    $dellaCasa = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Altra', 'pipeline_id' => $pipeline, 'valore' => ['importo' => 500, 'valuta' => 'EUR']], $gettone);
    $sbagliata = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Terza', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato, 'valore' => ['importo' => 1000, 'valuta' => 'EUR']], $gettone);
    $senzaMercato = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Quarta', 'pipeline_id' => $pipeline, 'valore' => ['importo' => 1000, 'valuta' => 'MXN']], $gettone);

    expect($giusta->status())->toBe(201)
        ->and($giusta->json('data.valore'))->toBe(['importo' => 1000, 'valuta' => 'MXN'])
        ->and($dellaCasa->json('data.valore'))->toBe(['importo' => 500, 'valuta' => 'EUR'])
        ->and($sbagliata->status())->toBe(422)
        ->and($sbagliata->json('errors.0.pointer'))->toBe('#/valore/valuta')
        ->and($senzaMercato->status())->toBe(422)
        ->and($senzaMercato->json('errors.0.pointer'))->toBe('#/valore/valuta');

    $tolta = alFinto('PATCH', '/v1/crm/trattative/'.$giusta->json('data.id'), ['valore' => null], $gettone);

    expect($tolta->status())->toBe(200)
        ->and($tolta->json('data.valore'))->toBeNull();
});

it('in modifica senza mercato_id nel corpo la valuta è quella del mercato della riga, e 422 su #/valore/valuta (M1.4a)', function () {
    [$gettone, $mercato, $pipeline] = crmConMercatoInPesos();
    $id = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato], $gettone)->json('data.id');

    $rifiutata = alFinto('PATCH', "/v1/crm/trattative/{$id}", ['valore' => ['importo' => 800, 'valuta' => 'EUR']], $gettone);
    $accettata = alFinto('PATCH', "/v1/crm/trattative/{$id}", ['valore' => ['importo' => 800, 'valuta' => 'MXN']], $gettone);

    expect($rifiutata->status())->toBe(422)
        ->and($rifiutata->json('errors.0.pointer'))->toBe('#/valore/valuta')
        ->and($accettata->status())->toBe(200)
        ->and($accettata->json('data.valore'))->toBe(['importo' => 800, 'valuta' => 'MXN']);
});

it('valori_aperti: un totale per valuta in fase, contatto e azienda, senza le valute a somma zero; valore_aperto è la sola valuta del workspace (M1.4c)', function () {
    [$gettone, $mercato, $pipeline, $fase] = crmConMercatoInPesos();
    $persona = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $gettone)->json('data.id');
    $azienda = alFinto('POST', '/v1/crm/organizzazioni', ['nome' => 'Rossi Srl'], $gettone)->json('data.id');
    $legame = ['pipeline_id' => $pipeline, 'persona_id' => $persona, 'organizzazione_id' => $azienda];

    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Euro', 'valore' => ['importo' => 300, 'valuta' => 'EUR'], ...$legame], $gettone);
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Pesos', 'mercato_id' => $mercato, 'valore' => ['importo' => 5000, 'valuta' => 'MXN'], ...$legame], $gettone);
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Pesos due', 'mercato_id' => $mercato, 'valore' => ['importo' => 2000, 'valuta' => 'MXN'], ...$legame], $gettone);
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Zero', 'mercato_id' => $mercato, 'valore' => ['importo' => 0, 'valuta' => 'MXN'], ...$legame], $gettone);

    $attesi = [['importo' => 300, 'valuta' => 'EUR'], ['importo' => 7000, 'valuta' => 'MXN']];
    $contatto = alFinto('GET', "/v1/crm/persone/{$persona}", null, $gettone);
    $impresa = alFinto('GET', "/v1/crm/organizzazioni/{$azienda}", null, $gettone);
    $fasi = alFinto('GET', "/v1/crm/pipeline/{$pipeline}", null, $gettone)->json('data.fasi');

    expect($contatto->json('data.valori_aperti'))->toBe($attesi)
        ->and($contatto->json('data.valore_aperto'))->toBe(['importo' => 300, 'valuta' => 'EUR'])
        ->and($impresa->json('data.valori_aperti'))->toBe($attesi)
        ->and($impresa->json('data.valore_aperto'))->toBe(['importo' => 300, 'valuta' => 'EUR'])
        ->and($fasi[0]['id'])->toBe($fase)
        ->and($fasi[0]['valori_aperti'])->toBe($attesi)
        ->and($fasi[0]['valore_aperto'])->toBe(['importo' => 300, 'valuta' => 'EUR']);

    $vuota = alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco'], $gettone)->json('data.id');

    expect(alFinto('GET', "/v1/crm/persone/{$vuota}", null, $gettone)->json('data.valori_aperti'))->toBe([]);
});

it('il riepilogo delle trattative ha per_valuta, in totale e in ogni fase; valore_aperto e ponderato contano la sola valuta del workspace (M1.4c)', function () {
    [$gettone, $mercato, $pipeline, $fase] = crmConMercatoInPesos();

    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Euro', 'pipeline_id' => $pipeline, 'valore' => ['importo' => 300, 'valuta' => 'EUR']], $gettone);
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Pesos', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato, 'valore' => ['importo' => 5000, 'valuta' => 'MXN']], $gettone);
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Senza valore', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato], $gettone);

    $riepilogo = alFinto('GET', '/v1/crm/trattative/riepilogo?pipeline_id='.$pipeline, null, $gettone)->json('data');
    $attesa = [['valuta' => 'EUR', 'valore_aperto' => 300, 'ponderato' => 150], ['valuta' => 'MXN', 'valore_aperto' => 5000, 'ponderato' => 2500]];

    expect($riepilogo['per_valuta'])->toBe($attesa)
        ->and($riepilogo['per_fase'][0]['fase_id'])->toBe($fase)
        ->and($riepilogo['per_fase'][0]['per_valuta'])->toBe($attesa)
        ->and($riepilogo['per_fase'][0]['valore_aperto'])->toBe(300)
        ->and($riepilogo['per_fase'][0]['ponderato'])->toBe(150)
        ->and($riepilogo['per_fase'][0]['aperte'])->toBe(3)
        ->and($riepilogo['per_fase'][0]['senza_valore'])->toBe(1);
});

it('il riepilogo delle vinte ha per_valuta e accetta il filtro mercato_id; valore è la sola valuta del workspace (M1.4c)', function () {
    [$gettone, $mercato, $pipeline] = crmConMercatoInPesos();
    $euro = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Euro', 'pipeline_id' => $pipeline, 'valore' => ['importo' => 300, 'valuta' => 'EUR']], $gettone)->json('data.id');
    $pesos = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Pesos', 'pipeline_id' => $pipeline, 'mercato_id' => $mercato, 'valore' => ['importo' => 5000, 'valuta' => 'MXN']], $gettone)->json('data.id');

    foreach ([$euro, $pesos] as $id) {
        alFinto('PATCH', "/v1/crm/trattative/{$id}", ['stato' => 'vinta'], $gettone);
    }

    $tutte = alFinto('GET', '/v1/crm/trattative/vinte/riepilogo', null, $gettone);
    $delMercato = alFinto('GET', '/v1/crm/trattative/vinte/riepilogo?mercato_id='.$mercato, null, $gettone);

    expect($tutte->status())->toBe(200)
        ->and($tutte->json('data.numero'))->toBe(2)
        ->and($tutte->json('data.valore'))->toBe(['importo' => 300, 'valuta' => 'EUR'])
        ->and($tutte->json('data.per_valuta'))->toBe([['importo' => 300, 'valuta' => 'EUR'], ['importo' => 5000, 'valuta' => 'MXN']])
        ->and($delMercato->status())->toBe(200)
        ->and($delMercato->json('data.numero'))->toBe(1)
        ->and($delMercato->json('data.per_valuta'))->toBe([['importo' => 5000, 'valuta' => 'MXN']])
        ->and($delMercato->json('data.valore'))->toBe(['importo' => 0, 'valuta' => 'EUR']);
});

it('la valuta di un mercato con una trattativa con un importo o con un prezzo vivo è 409 valuta_in_uso e non scrive niente (M1.7, M2b)', function () {
    [, $gettoni] = studioColCrm();
    $admin = $gettoni['bruno'];
    $pipeline = alFinto('POST', '/v1/crm/pipeline', ['nome' => 'Vendite', 'fasi' => [['nome' => 'Contatto', 'probabilita' => 50]]], $admin)->json('data.id');
    $conTrattativa = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto('mx'), $admin)->json('data.id');
    $conPrezzo = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto('cl', ['valuta' => 'CLP', 'paesi' => ['CL']]), $admin)->json('data.id');
    $libero = alFinto('POST', '/v1/crm/mercati', mercatoDelFinto('co', ['valuta' => 'COP', 'paesi' => ['CO']]), $admin)->json('data.id');
    alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'mercato_id' => $conTrattativa, 'valore' => ['importo' => 1000, 'valuta' => 'MXN']], $admin);
    $voce = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Corso'], $admin)->json('data.id');
    $prezzo = alFinto('POST', "/v1/crm/catalogo/{$voce}/prezzi", ['mercato_id' => $conPrezzo, 'importo' => 49900, 'imposte_incluse' => true], $admin)->json('data.id');

    $trattativa = alFinto('PATCH', "/v1/crm/mercati/{$conTrattativa}", ['valuta' => 'USD'], $admin);
    $prezzoVivo = alFinto('PATCH', "/v1/crm/mercati/{$conPrezzo}", ['valuta' => 'USD'], $admin);
    $stessa = alFinto('PATCH', "/v1/crm/mercati/{$conPrezzo}", ['valuta' => 'CLP'], $admin);
    $nonCambiata = alFinto('GET', "/v1/crm/mercati/{$conPrezzo}", null, $admin);
    $senzaValori = alFinto('PATCH', "/v1/crm/mercati/{$libero}", ['valuta' => 'USD'], $admin);

    alFinto('DELETE', "/v1/crm/catalogo/{$voce}/prezzi/{$prezzo}", null, $admin);
    $dopoElimina = alFinto('PATCH', "/v1/crm/mercati/{$conPrezzo}", ['valuta' => 'USD'], $admin);

    expect($trattativa->status())->toBe(409)
        ->and($trattativa->json('codice'))->toBe('valuta_in_uso')
        ->and($prezzoVivo->status())->toBe(409)
        ->and($stessa->status())->toBe(200)
        ->and($nonCambiata->json('data.valuta'))->toBe('CLP')
        ->and($senzaValori->status())->toBe(200)
        ->and($senzaValori->json('data.valuta'))->toBe('USD')
        ->and($dopoElimina->status())->toBe(200);
});

it('il mercato verso un\'altra valuta vuole il valore: 422 su #/valore senza, e la cronologia dice le due valute con (M1.4d)', function () {
    [$gettone, $mercato, $pipeline] = crmConMercatoInPesos();
    $id = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'valore' => ['importo' => 1000, 'valuta' => 'EUR']], $gettone)->json('data.id');

    $senza = alFinto('PATCH', "/v1/crm/trattative/{$id}", ['mercato_id' => $mercato], $gettone);
    $intatta = alFinto('GET', "/v1/crm/trattative/{$id}", null, $gettone);
    $con = alFinto('PATCH', "/v1/crm/trattative/{$id}", ['mercato_id' => $mercato, 'valore' => ['importo' => 1000, 'valuta' => 'MXN']], $gettone);
    $voci = collect(alFinto('GET', "/v1/crm/trattative/{$id}/cronologia", null, $gettone)->json('data.0.campi'));

    expect($senza->status())->toBe(422)
        ->and($senza->json('errors.0.pointer'))->toBe('#/valore')
        ->and($intatta->json('data.valore'))->toBe(['importo' => 1000, 'valuta' => 'EUR'])
        ->and($intatta->json('data.mercato_id'))->toBeNull()
        ->and($con->status())->toBe(200)
        ->and($con->json('data.valore'))->toBe(['importo' => 1000, 'valuta' => 'MXN'])
        ->and($voci->firstWhere('campo', 'valore'))->toBe(['campo' => 'valore', 'prima' => 1000, 'dopo' => 1000, 'prima_valuta' => 'EUR', 'dopo_valuta' => 'MXN']);

    $togliendolo = alFinto('PATCH', "/v1/crm/trattative/{$id}", ['mercato_id' => null, 'valore' => null], $gettone);

    expect($togliendolo->status())->toBe(200)
        ->and($togliendolo->json('data.valore'))->toBeNull();
});
