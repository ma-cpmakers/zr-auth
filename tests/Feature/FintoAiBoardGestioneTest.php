<?php

// #5550 F1b: i nove metodi di gestione di AI Board nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.
// Gli aiuti studioConAiBoardNelFinto() e progettoDiAiBoardNelFinto() stanno in FintoAiBoardProgettiTest.php.

/**
 * Un progetto con un team di tre fasi (Idea, Disegno, Fine) nello studio con AI Board acceso.
 *
 * @return array{gettoni: array<string, string>, finto: \Zeiras\Auth\Testing\BackofficeFinto, progetto: string, team: string, fasi: list<string>}
 */
function progettoConFasiNelFinto(): array
{
    [$finto, $gettoni] = studioConAiBoardNelFinto();
    $crea = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['team' => ['nome' => 'Contenuti', 'fasi' => [['nome' => 'Idea'], ['nome' => 'Disegno'], ['nome' => 'Fine']]]]), $gettoni['anna']);

    return ['finto' => $finto, 'gettoni' => $gettoni, 'progetto' => $crea->json('data.id'), 'team' => $crea->json('data.team.id'), 'fasi' => array_column($crea->json('data.team.fasi'), 'id')];
}

/** @return list<string> */
function nomiDelleFasiNelFinto(string $gettone, string $progetto): array
{
    return array_column(alFinto('GET', "/v1/aiboard/projects/{$progetto}", null, $gettone)->json('data.team.fasi') ?? [], 'nome');
}

it('modifica i soli campi mandati, toglie la scadenza con null e risponde col progetto intero; nessun campo, null su un campo che non si toglie e un campo estraneo sono 422', function () {
    $s = progettoConFasiNelFinto();
    $url = "/v1/aiboard/projects/{$s['progetto']}";

    $primo = alFinto('PATCH', $url, ['scadenza' => '2027-04-30', 'nome' => 'Lancio primavera'], $s['gettoni']['anna']);

    expect($primo->status())->toBe(200, $primo->body())
        ->and($primo->json('data.nome'))->toBe('Lancio primavera')->and($primo->json('data.scadenza'))->toBe('2027-04-30')
        ->and($primo->json('data.obiettivo'))->toBe('Portare il prodotto sul mercato')->and($primo->json('data.archiviato_il'))->toBeNull()
        ->and($primo->json('data.team.fasi.0.posizione'))->toBe(1)
        ->and(alFinto('PATCH', $url, ['scadenza' => null], $s['gettoni']['anna'])->json('data.scadenza'))->toBeNull();

    $vuoto = alFinto('PATCH', $url, [], $s['gettoni']['anna']);
    $nullo = alFinto('PATCH', $url, ['nome' => null], $s['gettoni']['anna']);
    $stato = alFinto('PATCH', $url, ['stato' => 'attivo'], $s['gettoni']['anna']);

    expect($vuoto->status())->toBe(422)->and($vuoto->json('errors.0.pointer'))->toBe('#')
        ->and($nullo->status())->toBe(422)->and($nullo->json('errors.0.pointer'))->toBe('#/nome')
        ->and($stato->status())->toBe(422)
        ->and(alFinto('GET', $url, null, $s['gettoni']['anna'])->json('data.nome'))->toBe('Lancio primavera');
});

it('archivia un progetto: esce da elenca, resta in mostra con archiviato_il, ogni scrittura è 409 progetto_archiviato; il ripristino lo rimette com\'era', function () {
    $s = progettoConFasiNelFinto();
    $anna = $s['gettoni']['anna'];
    $url = "/v1/aiboard/projects/{$s['progetto']}";

    $archivia = alFinto('POST', "{$url}/archive", null, $anna);
    $istante = $archivia->json('data.archiviato_il');

    expect($archivia->status())->toBe(200)->and($istante)->not->toBeNull()
        ->and(alFinto('GET', '/v1/aiboard/projects', null, $anna)->json('data'))->toBe([])
        ->and(array_column(alFinto('GET', '/v1/aiboard/projects?archiviati=true', null, $anna)->json('data'), 'id'))->toBe([$s['progetto']])
        ->and(alFinto('GET', $url, null, $anna)->json('data.archiviato_il'))->toBe($istante)
        ->and(alFinto('POST', "{$url}/archive", null, $anna)->json('data.archiviato_il'))->toBe($istante)
        ->and(alFinto('GET', '/v1/aiboard/projects?archiviati=forse', null, $anna)->status())->toBe(422);

    foreach ([
        ['PATCH', $url, ['nome' => 'X']],
        ['PATCH', "/v1/aiboard/teams/{$s['team']}", ['nome' => 'X']],
        ['POST', "/v1/aiboard/teams/{$s['team']}/phases", ['nome' => 'X']],
        ['PATCH', "/v1/aiboard/phases/{$s['fasi'][0]}", ['nome' => 'X']],
        ['POST', "/v1/aiboard/phases/{$s['fasi'][0]}/archive", null],
        ['POST', "/v1/aiboard/teams/{$s['team']}/archive", null],
    ] as [$metodo, $percorso, $corpo]) {
        $risposta = alFinto($metodo, $percorso, $corpo, $anna, null, $metodo === 'POST' ? ['Idempotency-Key' => (string) \Illuminate\Support\Str::ulid()] : []);

        expect($risposta->status())->toBe(409, "{$metodo} {$percorso}: ".$risposta->body())->and($risposta->json('codice'))->toBe('progetto_archiviato');
    }

    $ripristina = alFinto('DELETE', "{$url}/archive", null, $anna);

    expect($ripristina->status())->toBe(200)->and($ripristina->json('data.archiviato_il'))->toBeNull()->and($ripristina->json('data.team.nome'))->toBe('Contenuti')
        ->and(alFinto('DELETE', "{$url}/archive", null, $anna)->status())->toBe(200)
        ->and(array_column(alFinto('GET', '/v1/aiboard/projects', null, $anna)->json('data'), 'id'))->toBe([$s['progetto']])
        ->and(alFinto('PATCH', $url, ['nome' => 'Di nuovo'], $anna)->status())->toBe(200)
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Idea', 'Disegno', 'Fine']);
});

it('rinomina il team con le sue fasi in ordine; archiviarlo è 204 (due volte uguale), poi mostra dà team null e il team e le sue fasi sono 404; il ripristino rida le fasi di prima, tranne una archiviata da sola', function () {
    $s = progettoConFasiNelFinto();
    $anna = $s['gettoni']['anna'];
    $url = "/v1/aiboard/teams/{$s['team']}";

    $rinomina = alFinto('PATCH', $url, ['nome' => 'Redazione'], $anna);

    expect($rinomina->status())->toBe(200)->and($rinomina->json('data.nome'))->toBe('Redazione')->and($rinomina->json('data.fasi.2.nome'))->toBe('Fine')
        ->and(alFinto('PATCH', $url, [], $anna)->status())->toBe(422)
        ->and(alFinto('PATCH', $url, ['progetto_id' => 'x'], $anna)->status())->toBe(422);

    expect(alFinto('POST', "/v1/aiboard/phases/{$s['fasi'][1]}/archive", null, $anna)->status())->toBe(204)
        ->and(alFinto('POST', "{$url}/archive", null, $anna)->status())->toBe(204)
        ->and(alFinto('POST', "{$url}/archive", null, $anna)->status())->toBe(204)
        ->and(alFinto('GET', "/v1/aiboard/projects/{$s['progetto']}", null, $anna)->json('data.team'))->toBeNull()
        ->and(alFinto('PATCH', $url, ['nome' => 'X'], $anna)->status())->toBe(404)
        ->and(alFinto('PATCH', "/v1/aiboard/phases/{$s['fasi'][0]}", ['nome' => 'X'], $anna)->status())->toBe(404);

    $ripristina = alFinto('DELETE', "{$url}/archive", null, $anna);

    expect($ripristina->status())->toBe(200)->and($ripristina->json('data.nome'))->toBe('Redazione')
        ->and(alFinto('DELETE', "{$url}/archive", null, $anna)->status())->toBe(200)
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Idea', 'Fine']);
});

it('aggiunge una fase in fondo o nel mezzo (le altre scalano), con Location e Idempotency-Key; posizione fuori da 1..n+1, nome vuoto e campo estraneo sono 422, la ventunesima è 409 limite_raggiunto', function () {
    $s = progettoConFasiNelFinto();
    $anna = $s['gettoni']['anna'];
    $url = "/v1/aiboard/teams/{$s['team']}/phases";
    $chiave = fn () => ['Idempotency-Key' => (string) \Illuminate\Support\Str::ulid()];

    $fondo = alFinto('POST', $url, ['nome' => 'Revisione'], $anna, null, $chiave());

    expect($fondo->status())->toBe(201, $fondo->body())->and($fondo->json('data.posizione'))->toBe(4)
        ->and($fondo->header('Location'))->toBe('/v1/aiboard/phases/'.$fondo->json('data.id'))
        ->and($fondo->json('data'))->not->toHaveKeys(['workspace_id', 'team_id']);

    $stessa = $chiave();
    $primo = alFinto('POST', $url, ['nome' => 'Dopo l\'idea', 'posizione' => 2], $anna, null, $stessa);
    $ripetuto = alFinto('POST', $url, ['nome' => 'Dopo l\'idea', 'posizione' => 2], $anna, null, $stessa);

    expect($primo->json('data.posizione'))->toBe(2)->and($ripetuto->json('data.id'))->toBe($primo->json('data.id'))
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Idea', 'Dopo l\'idea', 'Disegno', 'Fine', 'Revisione']);

    $fuori = alFinto('POST', $url, ['nome' => 'X', 'posizione' => 7], $anna, null, $chiave());
    $vuoto = alFinto('POST', $url, ['nome' => ''], $anna, null, $chiave());

    expect($fuori->status())->toBe(422)->and($fuori->json('errors.0.pointer'))->toBe('#/posizione')
        ->and(alFinto('POST', $url, ['nome' => 'X', 'posizione' => 0], $anna, null, $chiave())->status())->toBe(422)
        ->and($vuoto->status())->toBe(422)->and($vuoto->json('errors.0.pointer'))->toBe('#/nome')
        ->and(alFinto('POST', $url, ['nome' => 'X', 'team_id' => 'y'], $anna, null, $chiave())->status())->toBe(422);

    foreach (range(6, 20) as $n) {
        alFinto('POST', $url, ['nome' => "Fase {$n}"], $anna, null, $chiave());
    }

    $troppe = alFinto('POST', $url, ['nome' => 'Una di troppo'], $anna, null, $chiave());

    expect($troppe->status())->toBe(409)->and($troppe->json('codice'))->toBe('limite_raggiunto')
        ->and(count(nomiDelleFasiNelFinto($anna, $s['progetto'])))->toBe(20);
});

it('sposta e rinomina una fase (le altre scalano e l\'ordine resta 1..n); null, nessun campo e posizione oltre n sono 422; archiviarla è 204 e da lì è 404', function () {
    $s = progettoConFasiNelFinto();
    $anna = $s['gettoni']['anna'];

    $sposta = alFinto('PATCH', "/v1/aiboard/phases/{$s['fasi'][2]}", ['posizione' => 1, 'nome' => 'Chiusura'], $anna);

    expect($sposta->status())->toBe(200, $sposta->body())->and($sposta->json('data.nome'))->toBe('Chiusura')->and($sposta->json('data.posizione'))->toBe(1)->and($sposta->json('data.id'))->toBe($s['fasi'][2])
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Chiusura', 'Idea', 'Disegno'])
        ->and(alFinto('PATCH', "/v1/aiboard/phases/{$s['fasi'][0]}", ['posizione' => 3], $anna)->status())->toBe(200)
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Chiusura', 'Disegno', 'Idea']);

    $url = "/v1/aiboard/phases/{$s['fasi'][0]}";
    $vuoto = alFinto('PATCH', $url, [], $anna);

    expect($vuoto->status())->toBe(422)->and($vuoto->json('errors.0.pointer'))->toBe('#')
        ->and(alFinto('PATCH', $url, ['posizione' => null], $anna)->status())->toBe(422)
        ->and(alFinto('PATCH', $url, ['nome' => null], $anna)->status())->toBe(422)
        ->and(alFinto('PATCH', $url, ['posizione' => 4], $anna)->json('errors.0.pointer'))->toBe('#/posizione')
        ->and(alFinto('PATCH', $url, ['team_id' => 'y'], $anna)->status())->toBe(422);

    expect(alFinto('POST', "{$url}/archive", null, $anna)->status())->toBe(204)
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Chiusura', 'Disegno'])
        ->and(alFinto('POST', "{$url}/archive", null, $anna)->status())->toBe(404)
        ->and(alFinto('PATCH', $url, ['nome' => 'X'], $anna)->status())->toBe(404);
});

it('l\'ultima fase attiva di un team non si archivia: 409 ultima_fase e nulla cambia; con una fase nuova si può; un progetto archiviato resta 409 progetto_archiviato (#5552 T3.0)', function () {
    $s = progettoConFasiNelFinto();
    $anna = $s['gettoni']['anna'];
    $archivia = fn (string $fase) => alFinto('POST', "/v1/aiboard/phases/{$fase}/archive", null, $anna);

    expect($archivia($s['fasi'][0])->status())->toBe(204)
        ->and($archivia($s['fasi'][1])->status())->toBe(204);

    $ultima = $archivia($s['fasi'][2]);

    expect($ultima->status())->toBe(409)->and($ultima->json('codice'))->toBe('ultima_fase')
        ->and(nomiDelleFasiNelFinto($anna, $s['progetto']))->toBe(['Fine']);

    $nuova = alFinto('POST', "/v1/aiboard/teams/{$s['team']}/phases", ['nome' => 'Nuova'], $anna, null, ['Idempotency-Key' => (string) \Illuminate\Support\Str::ulid()]);

    expect($nuova->status())->toBe(201, $nuova->body())
        ->and($archivia($s['fasi'][2])->status())->toBe(204)
        ->and($archivia($nuova->json('data.id'))->json('codice'))->toBe('ultima_fase');

    expect(alFinto('POST', "/v1/aiboard/projects/{$s['progetto']}/archive", null, $anna)->status())->toBe(200)
        ->and($archivia($nuova->json('data.id'))->json('codice'))->toBe('progetto_archiviato');
});

it('scrive solo il proprietario o l\'amministratore (403 al membro); l\'id di un altro workspace è 404 su ogni metodo; con l\'app spenta è 403 app_non_attiva', function () {
    $s = progettoConFasiNelFinto();
    $chiave = fn () => ['Idempotency-Key' => (string) \Illuminate\Support\Str::ulid()];
    $carla = $s['gettoni']['carla'];
    $zeno = $s['finto']->persona('zeno@example.com', PASSWORD, 'Zeno');
    $altroStudio = $s['finto']->workspace('Altro', $zeno);
    $s['finto']->conAiBoard($altroStudio);
    $fuori = alFinto('POST', '/v1/gettoni', ['workspace_id' => $altroStudio['id']], entraNelFinto('zeno@example.com')['gettone']['gettone'])->json('data.gettone');

    $percorsi = [
        ['PATCH', "/v1/aiboard/projects/{$s['progetto']}", ['nome' => 'X']],
        ['POST', "/v1/aiboard/projects/{$s['progetto']}/archive", null],
        ['DELETE', "/v1/aiboard/projects/{$s['progetto']}/archive", null],
        ['PATCH', "/v1/aiboard/teams/{$s['team']}", ['nome' => 'X']],
        ['POST', "/v1/aiboard/teams/{$s['team']}/archive", null],
        ['DELETE', "/v1/aiboard/teams/{$s['team']}/archive", null],
        ['POST', "/v1/aiboard/teams/{$s['team']}/phases", ['nome' => 'X']],
        ['PATCH', "/v1/aiboard/phases/{$s['fasi'][0]}", ['nome' => 'X']],
        ['POST', "/v1/aiboard/phases/{$s['fasi'][0]}/archive", null],
    ];

    foreach ($percorsi as [$metodo, $percorso, $corpo]) {
        $membro = alFinto($metodo, $percorso, $corpo, $carla, null, $chiave());
        $estraneo = alFinto($metodo, $percorso, $corpo, $fuori, null, $chiave());

        expect($membro->status())->toBe(403, "{$metodo} {$percorso}")->and($membro->json('codice'))->toBe('permesso_negato')
            ->and($estraneo->status())->toBe(404, "{$metodo} {$percorso}");
    }

    $spento = $s['finto']->workspace('Spento', $zeno);
    $gettoneSpento = alFinto('POST', '/v1/gettoni', ['workspace_id' => $spento['id']], entraNelFinto('zeno@example.com')['gettone']['gettone'])->json('data.gettone');

    expect(alFinto('PATCH', '/v1/aiboard/projects/01j00000000000000000000000', ['nome' => 'X'], $gettoneSpento)->json('codice'))->toBe('app_non_attiva')
        ->and(alFinto('POST', '/v1/aiboard/teams/01j00000000000000000000000/phases', ['nome' => 'X'], $gettoneSpento, null, $chiave())->json('codice'))->toBe('app_non_attiva');
});

it('la fase ha agente, richiede_si e persona_del_si: nascono vuoti, si scrivono alla creazione e al PATCH, null li toglie (tranne richiede_si); un agente di un altro team e un estraneo sono 422 sul campo (#5772, #5742)', function () {
    [$finto, $gettoni, $studio] = studioConAiBoardNelFinto();
    $crea = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['team' => ['nome' => 'Contenuti', 'fasi' => [['nome' => 'Idea'], ['nome' => 'Fine']]]]), $gettoni['anna']);
    $s = ['finto' => $finto, 'gettoni' => $gettoni, 'progetto' => $crea->json('data.id'), 'team' => $crea->json('data.team.id')];
    $dario = $finto->persona('dario@example.com', PASSWORD, 'Dario');
    $finto->membro($studio, $dario, 'membro');
    $estraneo = $finto->persona('elena@example.com', PASSWORD, 'Elena');
    $agente = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'Dora', 'ruolo' => 'direttore', 'team_id' => $s['team']], $s['gettoni']['anna'])->json('data');
    $altro = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['nome' => 'Altro', 'team' => ['nome' => 'Altri', 'fasi' => [['nome' => 'Uno']]]]), $s['gettoni']['anna'])->json('data.team.id');
    $estraneoAgente = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'Edo', 'ruolo' => 'direttore', 'team_id' => $altro], $s['gettoni']['anna'])->json('data');

    $esistente = alFinto('GET', "/v1/aiboard/projects/{$s['progetto']}", null, $s['gettoni']['anna'])->json('data.team.fasi.0');
    expect($esistente['agente'])->toBeNull()->and($esistente['richiede_si'])->toBeFalse()->and($esistente['persona_del_si'])->toBeNull();

    $nata = alFinto('POST', "/v1/aiboard/teams/{$s['team']}/phases", ['nome' => 'Revisione', 'agente_id' => $agente['id'], 'richiede_si' => true, 'persona_del_si' => $dario['id']], $s['gettoni']['anna']);
    expect($nata->status())->toBe(201, $nata->body())
        ->and($nata->json('data.agente'))->toBe(['id' => $agente['id'], 'nome' => 'Dora'])
        ->and($nata->json('data.richiede_si'))->toBeTrue()->and($nata->json('data.persona_del_si'))->toBe($dario['id']);

    $url = '/v1/aiboard/phases/'.$nata->json('data.id');
    $tolta = alFinto('PATCH', $url, ['agente_id' => null, 'persona_del_si' => null], $s['gettoni']['anna']);
    expect($tolta->json('data.agente'))->toBeNull()->and($tolta->json('data.persona_del_si'))->toBeNull()->and($tolta->json('data.richiede_si'))->toBeTrue()
        ->and(alFinto('PATCH', $url, ['richiede_si' => false], $s['gettoni']['anna'])->json('data.richiede_si'))->toBeFalse();

    $altroTeam = alFinto('PATCH', $url, ['agente_id' => $estraneoAgente['id']], $s['gettoni']['anna']);
    $fuori = alFinto('PATCH', $url, ['persona_del_si' => $estraneo['id']], $s['gettoni']['anna']);
    $nullo = alFinto('PATCH', $url, ['richiede_si' => null], $s['gettoni']['anna']);

    expect($altroTeam->status())->toBe(422)->and($altroTeam->json('errors.0.pointer'))->toBe('#/agente_id')
        ->and($fuori->status())->toBe(422)->and($fuori->json('errors.0.pointer'))->toBe('#/persona_del_si')
        ->and($nullo->status())->toBe(422)->and($nullo->json('errors.0.pointer'))->toBe('#/richiede_si');
});
