<?php

// #5724: aiboard.proposals.* nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.
// Usa agenteDiAiBoardNelFinto() di FintoAiBoardAgentiTest.php (gli helper dei test sono globali: nome unico per file).

/** @return array<string, string> */
function progettoProposto(array $sovrascrivi = []): array
{
    return [...['nome' => 'Nuovo sito', 'obiettivo' => 'Rifare il sito dei corsi.', 'finito' => 'Le pagine sono online.'], ...$sovrascrivi];
}

it('una proposta nasce da_approvare con la forma intera e nessun campo interno; mostra la rilegge con l\'ETag, l\'elenco dalla più recente', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();

    $prima = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto(), 'Letto: brief');
    $seconda = $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => 'Scrivere le pagine', 'fase' => 'Da fare']);
    $mostra = alFinto('GET', "/v1/aiboard/proposals/{$prima['id']}", null, $gettoni['carla']);
    $elenca = alFinto('GET', '/v1/aiboard/proposals', null, $gettoni['carla']);

    expect($prima)->toHaveKeys(['id', 'tipo', 'stato', 'agente_id', 'contenuto', 'fonte', 'blocco', 'creata_il', 'decisa_il', 'decisa_da'])
        ->and(array_keys($prima))->toHaveCount(10)
        ->and($prima['stato'])->toBe('da_approvare')->and($prima['fonte'])->toBe('Letto: brief')->and($prima['blocco'])->toBeNull()->and($prima['decisa_il'])->toBeNull()
        ->and($seconda['blocco'])->toBe('serve_progetto')
        ->and($mostra->status())->toBe(200)->and($mostra->json('data'))->toBe($prima)->and($mostra->header('ETag'))->not->toBeEmpty()
        ->and(array_column($elenca->json('data'), 'id'))->toBe([$seconda['id'], $prima['id']]);
});

it('un contenuto con un campo estraneo, mancante o troppo lungo è 422 sul suo pointer; il nome di un progetto è di 60 caratteri', function () {
    [$finto, , , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $errore = function (array $contenuto, string $tipo = 'project') use ($finto, $direttore, $studio): array {
        try {
            $finto->proponiAiBoard($studio, $direttore['id'], $tipo, $contenuto);
        } catch (Throwable $eccezione) {
            return array_column($eccezione->errori, 'pointer');
        }

        return [];
    };

    expect($errore(progettoProposto(['stato' => 'x'])))->toBe(['#/contenuto/stato'])
        ->and($errore(['nome' => 'Solo il nome']))->toBe(['#/contenuto/obiettivo', '#/contenuto/finito'])
        ->and($errore(progettoProposto(['nome' => str_repeat('a', 61)])))->toBe(['#/contenuto/nome'])
        ->and($errore(['titolo' => 'Titolo'], 'work'))->toBe(['#/contenuto/fase']);
});

it('crea con un gettone di persona è 401 gettone_non_valido: la chiave dell\'agente nel finto non c\'è', function () {
    [, $gettoni] = agenteDiAiBoardNelFinto();

    $crea = alFinto('POST', '/v1/aiboard/proposals', ['tipo' => 'project', 'contenuto' => progettoProposto()], $gettoni['anna']);

    expect($crea->status())->toBe(401)->and($crea->json('codice'))->toBe('gettone_non_valido');
});

it('un agente ha al più 50 proposte da_approvare: la cinquantunesima è 409 limite_raggiunto, e riprenderne una scartata oltre il tetto lo stesso', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $prima = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto());
    alFinto('POST', "/v1/aiboard/proposals/{$prima['id']}/rejection", null, $gettoni['anna']);

    for ($i = 0; $i < 50; $i++) {
        $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => "Lavoro {$i}", 'fase' => 'Da fare']);
    }

    $riapre = alFinto('POST', "/v1/aiboard/proposals/{$prima['id']}/reopening", null, $gettoni['anna']);

    expect(fn () => $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => 'Uno di troppo', 'fase' => 'Da fare']))->toThrow(RuntimeException::class, 'limite_raggiunto');
    expect($riapre->status())->toBe(409)->and($riapre->json('codice'))->toBe('limite_raggiunto');
});

it('approvare un project lo fa nascere bozza col suo team e la proposta passa ad approvata; la seconda volta è 409 proposta_aiboard_gia_decisa', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $proposta = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto());

    $approva = alFinto('POST', "/v1/aiboard/proposals/{$proposta['id']}/approval", null, $gettoni['bruno']);
    $ancora = alFinto('POST', "/v1/aiboard/proposals/{$proposta['id']}/approval", null, $gettoni['bruno']);
    $progetti = alFinto('GET', '/v1/aiboard/projects', null, $gettoni['carla'])->json('data');

    expect($approva->status())->toBe(200)->and($approva->json('data.stato'))->toBe('approvata')->and($approva->json('data.decisa_il'))->not->toBeNull()->and($approva->json('data.decisa_da'))->not->toBeNull()
        ->and($ancora->status())->toBe(409)->and($ancora->json('codice'))->toBe('proposta_aiboard_gia_decisa')
        ->and(array_column($progetti, 'nome'))->toContain('Nuovo sito');
});

it('un work senza il project approvato dello stesso agente è 409 proposta_non_approvabile con blocco; dopo il progetto si approva', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $progetto = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto());
    $lavoro = $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => 'Scrivere le pagine', 'fase' => 'Da fare']);

    $prima = alFinto('POST', "/v1/aiboard/proposals/{$lavoro['id']}/approval", null, $gettoni['anna']);
    alFinto('POST', "/v1/aiboard/proposals/{$progetto['id']}/approval", null, $gettoni['anna']);
    $dopo = alFinto('POST', "/v1/aiboard/proposals/{$lavoro['id']}/approval", null, $gettoni['anna']);

    expect($prima->status())->toBe(409)->and($prima->json('codice'))->toBe('proposta_non_approvabile')->and($prima->json('blocco'))->toBe('serve_progetto')
        ->and($dopo->status())->toBe(200)->and($dopo->json('data.stato'))->toBe('approvata')->and($dopo->json('data.blocco'))->toBeNull();
});

it('modifica cambia il contenuto di una da_approvare con If-Match: 412 sulla versione vecchia, 409 su una decisa, 422 sul campo estraneo', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $proposta = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto());
    $etag = alFinto('GET', "/v1/aiboard/proposals/{$proposta['id']}", null, $gettoni['anna'])->header('ETag');
    $percorso = "/v1/aiboard/proposals/{$proposta['id']}";

    $estraneo = alFinto('PATCH', $percorso, ['contenuto' => progettoProposto(['stato' => 'x'])], $gettoni['anna']);
    $modifica = alFinto('PATCH', $percorso, ['contenuto' => progettoProposto(['nome' => 'Sito nuovo'])], $gettoni['anna'], null, ['If-Match' => $etag]);
    $vecchio = alFinto('PATCH', $percorso, ['contenuto' => progettoProposto(['nome' => 'Altro'])], $gettoni['anna'], null, ['If-Match' => $etag]);
    alFinto('POST', "{$percorso}/rejection", null, $gettoni['anna']);
    $decisa = alFinto('PATCH', $percorso, ['contenuto' => progettoProposto()], $gettoni['anna']);

    expect($estraneo->status())->toBe(422)->and($estraneo->json('errors.0.pointer'))->toBe('#/contenuto/stato')
        ->and($modifica->status())->toBe(200)->and($modifica->json('data.contenuto.nome'))->toBe('Sito nuovo')
        ->and($vecchio->status())->toBe(412)
        ->and($decisa->status())->toBe(409)->and($decisa->json('codice'))->toBe('proposta_aiboard_gia_decisa');
});

it('scartare e riprendere: scartata → da_approvare solo da scartata, da una approvata è 409 proposta_non_riaprible', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $scartata = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto());
    $approvata = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto(['nome' => 'Altro sito']));

    $scarta = alFinto('POST', "/v1/aiboard/proposals/{$scartata['id']}/rejection", null, $gettoni['anna']);
    $riprende = alFinto('POST', "/v1/aiboard/proposals/{$scartata['id']}/reopening", null, $gettoni['anna']);
    alFinto('POST', "/v1/aiboard/proposals/{$approvata['id']}/approval", null, $gettoni['anna']);
    $sbagliata = alFinto('POST', "/v1/aiboard/proposals/{$approvata['id']}/reopening", null, $gettoni['anna']);

    expect($scarta->json('data.stato'))->toBe('scartata')->and($scarta->json('data.decisa_da'))->not->toBeNull()
        ->and($riprende->status())->toBe(200)->and($riprende->json('data.stato'))->toBe('da_approvare')->and($riprende->json('data.decisa_il'))->toBeNull()
        ->and($sbagliata->status())->toBe(409)->and($sbagliata->json('codice'))->toBe('proposta_non_riaprible');
});

it('annullare una approvata archivia il progetto nato (non si legge più fra i progetti attivi); da da_approvare o scartata è 409 proposta_non_annullabile', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $proposta = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto(['nome' => 'Da annullare']));
    $attesa = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto(['nome' => 'In attesa']));
    alFinto('POST', "/v1/aiboard/proposals/{$proposta['id']}/approval", null, $gettoni['anna']);

    $annulla = alFinto('POST', "/v1/aiboard/proposals/{$proposta['id']}/cancellation", null, $gettoni['anna']);
    $inAttesa = alFinto('POST', "/v1/aiboard/proposals/{$attesa['id']}/cancellation", null, $gettoni['anna']);
    $attivi = array_column(alFinto('GET', '/v1/aiboard/projects', null, $gettoni['anna'])->json('data'), 'nome');

    expect($annulla->status())->toBe(200)->and($annulla->json('data.stato'))->toBe('annullata')
        ->and($inAttesa->status())->toBe(409)->and($inAttesa->json('codice'))->toBe('proposta_non_annullabile')
        ->and($attivi)->not->toContain('Da annullare');
});

it('elenca filtra per stato, tipo e agente_id; decidono solo il proprietario e l\'amministratore; un id che non c\'è è 404', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $progetto = $finto->proponiAiBoard($studio, $direttore['id'], 'project', progettoProposto());
    $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => 'Scrivere', 'fase' => 'Da fare']);
    alFinto('POST', "/v1/aiboard/proposals/{$progetto['id']}/rejection", null, $gettoni['anna']);

    $scartate = alFinto('GET', '/v1/aiboard/proposals?stato=scartata', null, $gettoni['carla']);
    $lavori = alFinto('GET', '/v1/aiboard/proposals?tipo=work', null, $gettoni['carla']);
    $altro = alFinto('GET', '/v1/aiboard/proposals?agente_id=nonce', null, $gettoni['carla']);
    $membro = alFinto('POST', "/v1/aiboard/proposals/{$progetto['id']}/reopening", null, $gettoni['carla']);
    $manca = alFinto('GET', '/v1/aiboard/proposals/01k0000000000000000000000z', null, $gettoni['anna']);

    expect(array_column($scartate->json('data'), 'id'))->toBe([$progetto['id']])
        ->and(array_column($lavori->json('data'), 'tipo'))->toBe(['work'])
        ->and($altro->json('data'))->toBe([])
        ->and($membro->status())->toBe(403)->and($membro->json('codice'))->toBe('permesso_negato')
        ->and($manca->status())->toBe(404);
});

it('con l\'app AI Board spenta ogni metodo è 403 app_non_attiva', function () {
    [, $gettoni] = studioConAiBoardNelFinto(false);

    $elenca = alFinto('GET', '/v1/aiboard/proposals', null, $gettoni['anna']);

    expect($elenca->status())->toBe(403)->and($elenca->json('codice'))->toBe('app_non_attiva');
});

it('una proposta di lavoro porta fatto_quando (facoltativo, fino a 500 caratteri); troppo lungo o in un progetto è 422 sul suo pointer', function () {
    [$finto, $gettoni, , $direttore, $studio] = agenteDiAiBoardNelFinto();
    $errore = function (array $contenuto, string $tipo = 'work') use ($finto, $direttore, $studio): array {
        try {
            $finto->proponiAiBoard($studio, $direttore['id'], $tipo, $contenuto);
        } catch (Throwable $eccezione) {
            return array_column($eccezione->errori, 'pointer');
        }

        return [];
    };

    $con = $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => 'Tre post', 'fase' => 'Da fare', 'fatto_quando' => 'I tre post sono pubblicati']);
    $nullo = $finto->proponiAiBoard($studio, $direttore['id'], 'work', ['titolo' => 'Due post', 'fase' => 'Da fare', 'fatto_quando' => null]);

    expect($con['contenuto']['fatto_quando'])->toBe('I tre post sono pubblicati')
        ->and(alFinto('GET', "/v1/aiboard/proposals/{$con['id']}", null, $gettoni['carla'])->json('data.contenuto.fatto_quando'))->toBe('I tre post sono pubblicati')
        ->and($nullo['contenuto']['fatto_quando'])->toBeNull()
        ->and($errore(['titolo' => 'Tre post', 'fase' => 'Da fare', 'fatto_quando' => str_repeat('a', 501)]))->toBe(['#/contenuto/fatto_quando'])
        ->and($errore(progettoProposto(['fatto_quando' => 'x']), 'project'))->toBe(['#/contenuto/fatto_quando']);
});
