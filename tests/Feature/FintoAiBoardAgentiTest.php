<?php

use Illuminate\Support\Str;

// #5551 F2a: aiboard.agents.* nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.

/** Uno studio con AI Board acceso, un progetto col team e il direttore. [finto, gettoni, progetto, direttore] */
function agenteDiAiBoardNelFinto(bool $acceso = true): array
{
    [$finto, $gettoni, $studio] = studioConAiBoardNelFinto($acceso);
    $progetto = [];
    $direttore = [];

    if ($acceso) {
        $progetto = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['team' => ['nome' => 'Squadra', 'fasi' => [['nome' => 'Da fare']]]]), $gettoni['anna'])->json('data');
        $direttore = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'Dora', 'ruolo' => 'direttore', 'team_id' => $progetto['team']['id']], $gettoni['anna'])->json('data');
    }

    return [$finto, $gettoni, $progetto, $direttore, $studio];
}

it('crea un direttore e un sottoagente: 201, Location, la forma intera; mostra ed elenca li rileggono', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();

    $sotto = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'Sandro', 'ruolo' => 'sottoagente', 'team_id' => $progetto['team']['id'], 'risponde_a' => $direttore['id']], $gettoni['bruno']);

    expect($direttore['ruolo'])->toBe('direttore')->and($direttore['risponde_a'])->toBeNull()
        ->and($sotto->status())->toBe(201, $sotto->body())
        ->and($sotto->header('Location'))->toBe('/v1/aiboard/agents/'.$sotto->json('data.id'))
        ->and($sotto->json('data.risponde_a'))->toBe($direttore['id'])
        ->and(alFinto('GET', '/v1/aiboard/agents/'.$sotto->json('data.id'), null, $gettoni['anna'])->json('data'))->toBe($sotto->json('data'))
        ->and(array_column(alFinto('GET', '/v1/aiboard/agents', null, $gettoni['anna'])->json('data'), 'id'))->toBe([$direttore['id'], $sotto->json('data.id')]);
});

it('un direttore che risponde a qualcuno, un sottoagente senza chi risponde o di un altro team, un team che non c\'è: 422 sul loro pointer', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $altro = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['nome' => 'Altro', 'team' => ['nome' => 'Altra', 'fasi' => []]]), $gettoni['anna'])->json('data');
    $team = $progetto['team']['id'];

    $direttoreRisponde = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'D2', 'ruolo' => 'direttore', 'team_id' => $team, 'risponde_a' => $direttore['id']], $gettoni['anna']);
    $sottoSenza = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'S1', 'ruolo' => 'sottoagente', 'team_id' => $team], $gettoni['anna']);
    $sottoAltroTeam = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'S2', 'ruolo' => 'sottoagente', 'team_id' => $altro['team']['id'], 'risponde_a' => $direttore['id']], $gettoni['anna']);
    $teamFantasma = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'S3', 'ruolo' => 'direttore', 'team_id' => '01j00000000000000000000000'], $gettoni['anna']);

    expect($direttoreRisponde->status())->toBe(422)->and($direttoreRisponde->json('errors.0.pointer'))->toBe('#/risponde_a')
        ->and($sottoSenza->status())->toBe(422)->and($sottoSenza->json('errors.0.pointer'))->toBe('#/risponde_a')
        ->and($sottoAltroTeam->status())->toBe(422)->and($sottoAltroTeam->json('errors.0.pointer'))->toBe('#/risponde_a')
        ->and($teamFantasma->status())->toBe(422)->and($teamFantasma->json('errors.0.pointer'))->toBe('#/team_id');
});

it('modifica il nome; un corpo vuoto è 422 su `#`', function () {
    [, $gettoni, , $direttore] = agenteDiAiBoardNelFinto();

    $modifica = alFinto('PATCH', "/v1/aiboard/agents/{$direttore['id']}", ['nome' => 'Dora Rossi'], $gettoni['anna']);
    $vuoto = alFinto('PATCH', "/v1/aiboard/agents/{$direttore['id']}", ['x' => 1], $gettoni['anna']);

    expect($modifica->status())->toBe(200)->and($modifica->json('data.nome'))->toBe('Dora Rossi')->and($modifica->json('data.ruolo'))->toBe('direttore')
        ->and($vuoto->status())->toBe(422);
});

it('l\'agente ha una chiave sola viva: il chiaro esce una volta, il replay non lo rida\', la seconda è 409, e la lettura non lo mostra mai', function () {
    [, $gettoni, , $direttore] = agenteDiAiBoardNelFinto();
    $intestazioni = ['Idempotency-Key' => (string) Str::ulid()];

    $prima = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['anna'], null, $intestazioni);
    $replay = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['anna'], null, $intestazioni);
    $seconda = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['anna']);
    $elenco = alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}/keys", null, $gettoni['anna']);

    expect($prima->status())->toBe(201, $prima->body())->and($prima->json('data.chiave'))->toStartWith('zg_')
        ->and($prima->json('data.stato'))->toBe('attiva')->and($prima->json('data.prefisso'))->toBe(substr($prima->json('data.chiave'), 0, 7))
        ->and($replay->status())->toBe(201)->and($replay->json('data.id'))->toBe($prima->json('data.id'))->and($replay->json('data'))->not->toHaveKey('chiave')
        ->and($seconda->status())->toBe(409)->and($seconda->json('codice'))->toBe('chiave_agente_gia_attiva')
        ->and($elenco->json('data'))->toHaveCount(1)->and($elenco->json('data.0'))->not->toHaveKey('chiave');
});

it('la rotazione dà una chiave nuova e lascia la vecchia in rotazione per 24 ore; una seconda rotazione è 409; la revoca la rende 404, anche nel replay', function () {
    [, $gettoni, , $direttore] = agenteDiAiBoardNelFinto();
    $vecchia = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['anna'])->json('data');
    $intestazioni = ['Idempotency-Key' => (string) Str::ulid()];

    $ruota = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys/{$vecchia['id']}/rotation", [], $gettoni['anna'], null, $intestazioni);
    $elenco = alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}/keys", null, $gettoni['anna'])->json('data');
    $ancora = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys/{$vecchia['id']}/rotation", [], $gettoni['anna']);
    $stati = array_column($elenco, 'stato', 'id');

    expect($ruota->status())->toBe(201, $ruota->body())->and($ruota->json('data.chiave'))->toStartWith('zg_')
        ->and($stati[$vecchia['id']])->toBe('in_rotazione')->and($stati[$ruota->json('data.id')])->toBe('attiva')
        ->and($ancora->status())->toBe(409)->and($ancora->json('codice'))->toBe('chiave_gia_in_rotazione');

    $revoca = alFinto('DELETE', "/v1/aiboard/agents/{$direttore['id']}/keys/{$ruota->json('data.id')}", null, $gettoni['anna']);
    $replay = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys/{$vecchia['id']}/rotation", [], $gettoni['anna'], null, $intestazioni);

    expect($revoca->status())->toBe(204)
        ->and($replay->status())->toBe(404)
        ->and(alFinto('DELETE', "/v1/aiboard/agents/{$direttore['id']}/keys/{$ruota->json('data.id')}", null, $gettoni['anna'])->status())->toBe(404);
});

it('un accesso a un progetto con gli ambiti dalla lista chiusa, nell\'ordine della lista; lo stesso agente e progetto è 409; modifica ed elimina', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $percorso = "/v1/aiboard/agents/{$direttore['id']}/accesses";
    $dipartenza = alFinto('GET', $percorso, null, $gettoni['anna'])->json('data.0.id');
    expect(alFinto('DELETE', "{$percorso}/{$dipartenza}", null, $gettoni['anna'])->status())->toBe(204);

    $crea = alFinto('POST', $percorso, ['progetto_id' => $progetto['id'], 'ambiti' => ['materiali:leggere', 'lavori:leggere']], $gettoni['anna']);
    $doppio = alFinto('POST', $percorso, ['progetto_id' => $progetto['id'], 'ambiti' => ['lavori:leggere']], $gettoni['anna']);
    $estraneo = alFinto('POST', $percorso, ['progetto_id' => $progetto['id'], 'ambiti' => ['tutto:fare']], $gettoni['anna']);
    $senzaAmbiti = alFinto('POST', $percorso, ['progetto_id' => $progetto['id']], $gettoni['anna']);

    expect($crea->status())->toBe(201, $crea->body())->and($crea->json('data.ambiti'))->toBe(['lavori:leggere', 'materiali:leggere'])->and($crea->json('data.board_id'))->toBeNull()
        ->and($doppio->status())->toBe(409)->and($doppio->json('codice'))->toBe('accesso_esistente')
        ->and($estraneo->status())->toBe(422)->and($senzaAmbiti->status())->toBe(422)
        ->and(alFinto('GET', $percorso, null, $gettoni['anna'])->json('data'))->toHaveCount(1);

    $id = $crea->json('data.id');
    $etag = alFinto('GET', $percorso, null, $gettoni['anna'])->header('ETag');
    $modifica = alFinto('PATCH', "{$percorso}/{$id}", ['ambiti' => ['memoria:scrivere']], $gettoni['anna'], null, ['If-Match' => $etag]);
    $vuoto = alFinto('PATCH', "{$percorso}/{$id}", ['x' => 1], $gettoni['anna'], null, ['If-Match' => '*']);

    expect($modifica->status())->toBe(200)->and($modifica->json('data.ambiti'))->toBe(['memoria:scrivere'])
        ->and($vuoto->status())->toBe(422)
        ->and(alFinto('DELETE', "{$percorso}/{$id}", null, $gettoni['anna'])->status())->toBe(204)
        ->and(alFinto('DELETE', "{$percorso}/{$id}", null, $gettoni['anna'])->status())->toBe(404);
});

it('modifica un accesso solo con If-Match (#5979): 428 senza, 412 con la lista se lo stato è superato, * vale; elenca dà l\'ETag e il 304', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $percorso = "/v1/aiboard/agents/{$direttore['id']}/accesses";
    $id = alFinto('GET', $percorso, null, $gettoni['anna'])->json('data.0.id');
    $letto = alFinto('GET', $percorso, null, $gettoni['anna']);
    $etag = $letto->header('ETag');

    $senza = alFinto('PATCH', "{$percorso}/{$id}", ['ambiti' => ['lavori:leggere']], $gettoni['anna']);
    $malformato = alFinto('PATCH', "{$percorso}/{$id}", ['ambiti' => ['lavori:leggere']], $gettoni['anna'], null, ['If-Match' => 'non-un-tag']);

    expect($etag)->toStartWith('"')
        ->and(alFinto('GET', $percorso, null, $gettoni['anna'], null, ['If-None-Match' => $etag])->status())->toBe(304)
        ->and($senza->status())->toBe(428)->and($senza->json('codice'))->toBe('precondizione_richiesta')
        ->and($malformato->status())->toBe(422);

    $giusta = alFinto('PATCH', "{$percorso}/{$id}", ['ambiti' => ['lavori:leggere']], $gettoni['anna'], null, ['If-Match' => $etag]);
    $dopo = alFinto('GET', $percorso, null, $gettoni['anna'])->header('ETag');
    $vecchia = alFinto('PATCH', "{$percorso}/{$id}", ['ambiti' => ['materiali:leggere']], $gettoni['anna'], null, ['If-Match' => $etag]);
    $conTutti = alFinto('PATCH', "{$percorso}/{$id}", ['ambiti' => ['materiali:leggere']], $gettoni['anna'], null, ['If-Match' => '*']);

    expect($giusta->status())->toBe(200)->and($giusta->header('ETag'))->not->toBe($etag)
        ->and($giusta->header('ETag'))->toBe($dopo)
        ->and($vecchia->status())->toBe(412)->and($vecchia->json('codice'))->toBe('precondizione_fallita')
        ->and($vecchia->json('accessi.0.id'))->toBe($id)->and($vecchia->json('accessi.0.ambiti'))->toBe(['lavori:leggere'])
        ->and($vecchia->header('ETag'))->toBe($giusta->header('ETag'))
        ->and($conTutti->status())->toBe(200)->and($conTutti->json('data.ambiti'))->toBe(['materiali:leggere']);

    // Un accesso di un altro agente è 404 prima di ogni confronto.
    expect(alFinto('PATCH', "{$percorso}/01j00000000000000000000000", ['ambiti' => ['lavori:leggere']], $gettoni['anna'])->status())->toBe(404);
});

it('tutti i metodi sono del proprietario e dell\'amministratore: il membro è 403 permesso_negato', function () {
    [, $gettoni, , $direttore] = agenteDiAiBoardNelFinto();

    expect(alFinto('GET', '/v1/aiboard/agents', null, $gettoni['carla'])->status())->toBe(403)
        ->and(alFinto('GET', '/v1/aiboard/agents', null, $gettoni['carla'])->json('codice'))->toBe('permesso_negato')
        ->and(alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoni['carla'])->status())->toBe(403)
        ->and(alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['carla'])->status())->toBe(403);
});

it('con l\'app spenta è 403 app_non_attiva, anche per chi può gestire gli agenti', function () {
    [, $spenti] = studioConAiBoardNelFinto(false);

    expect(alFinto('GET', '/v1/aiboard/agents', null, $spenti['anna'])->json('codice'))->toBe('app_non_attiva')
        ->and(alFinto('POST', '/v1/aiboard/agents', ['nome' => 'Dora', 'ruolo' => 'direttore', 'team_id' => '01j00000000000000000000000'], $spenti['anna'])->status())->toBe(403);
});

it('l\'agente di un altro workspace o inesistente è 404; eliminare l\'agente toglie le sue chiavi e i suoi accessi (404)', function () {
    [$finto, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $chiave = alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['anna'])->json('data');
    $accesso = alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}/accesses", null, $gettoni['anna'])->json('data.0');

    $zeno = $finto->persona('zeno@example.com', PASSWORD, 'Zeno');
    $altroStudio = $finto->workspace('Altro', $zeno);
    $finto->conAiBoard($altroStudio);
    $gettoneAltro = alFinto('POST', '/v1/gettoni', ['workspace_id' => $altroStudio['id']], entraNelFinto('zeno@example.com')['gettone']['gettone'])->json('data.gettone');

    expect(alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoneAltro)->status())->toBe(404)
        ->and(alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}/keys", null, $gettoneAltro)->status())->toBe(404)
        ->and(alFinto('GET', '/v1/aiboard/agents', null, $gettoneAltro)->json('data'))->toBe([])
        ->and(alFinto('GET', '/v1/aiboard/agents/01j00000000000000000000000', null, $gettoni['anna'])->status())->toBe(404);

    expect(alFinto('DELETE', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoni['anna'])->status())->toBe(204)
        ->and(alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}/keys", null, $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('DELETE', "/v1/aiboard/agents/{$direttore['id']}/accesses/{$accesso['id']}", null, $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('DELETE', "/v1/aiboard/agents/{$direttore['id']}/keys/{$chiave['id']}", null, $gettoni['anna'])->status())->toBe(404);
});

it('teams.elenca dà il team con i conteggi, il nome del suo progetto e i filtri; teams.mostra aggiunge le fasi; rejections.elenca è vuota per l\'agente del workspace e 404 per uno che non c\'è; la riga agente porta team_nome e la chiave', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();

    $team = alFinto('GET', '/v1/aiboard/teams', null, $gettoni['anna']);
    $riga = $team->json('data.0');
    expect($team->status())->toBe(200)
        ->and($team->json('data'))->toHaveCount(1)
        ->and(array_keys($riga))->toBe(['id', 'nome', 'board_id', 'progetto_id', 'progetto_nome', 'n_membri', 'n_progetti', 'archiviato', 'creato_il'])
        ->and($riga['id'])->toBe($progetto['team']['id'])->and($riga['nome'])->toBe('Squadra')->and($riga['progetto_id'])->toBe($progetto['id'])
        ->and($riga['n_membri'])->toBeGreaterThanOrEqual(1)->and($riga['n_progetti'])->toBe(1)->and($riga['archiviato'])->toBeFalse()
        ->and($team->json('successivo'))->toBeNull()->and($team->json('totale'))->toBeNull()
        ->and(alFinto('GET', '/v1/aiboard/teams?totale=true', null, $gettoni['anna'])->json('totale'))->toBe(1)
        ->and(alFinto('GET', '/v1/aiboard/teams?q=SQUADRA', null, $gettoni['anna'])->json('data'))->toHaveCount(1)
        ->and(alFinto('GET', '/v1/aiboard/teams?q=altro', null, $gettoni['anna'])->json('data'))->toBe([])
        ->and(alFinto('GET', '/v1/aiboard/teams?archiviati=si', null, $gettoni['anna'])->json('data'))->toBe([])
        ->and(alFinto('GET', '/v1/aiboard/teams?archiviati=boh', null, $gettoni['anna'])->status())->toBe(422)
        ->and(alFinto('GET', '/v1/aiboard/teams?limite=100', null, $gettoni['anna'])->status())->toBe(200)
        ->and(alFinto('GET', '/v1/aiboard/teams?limite=101', null, $gettoni['anna'])->status())->toBe(422)
        ->and(alFinto('GET', '/v1/aiboard/teams', null, $gettoni['carla'])->status())->toBe(200);

    $uno = alFinto('GET', "/v1/aiboard/teams/{$progetto['team']['id']}", null, $gettoni['anna']);
    expect($uno->status())->toBe(200)->and($uno->json('data.id'))->toBe($progetto['team']['id'])->and($uno->json('data.fasi'))->toBeArray()->and($uno->json('data.n_membri'))->toBe($riga['n_membri'])
        ->and(alFinto('GET', '/v1/aiboard/teams/'.Str::lower((string) Str::ulid()), null, $gettoni['anna'])->status())->toBe(404);

    $rifiuti = alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}/rejections", null, $gettoni['anna']);
    expect($rifiuti->status())->toBe(200)->and($rifiuti->json('data'))->toBe([])->and($rifiuti->json('successivo'))->toBeNull()
        ->and(alFinto('GET', '/v1/aiboard/agents/'.Str::lower((string) Str::ulid()).'/rejections', null, $gettoni['anna'])->status())->toBe(404);

    $riga = alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoni['anna'])->json('data');
    expect($riga['team_nome'])->toBe('Squadra')->and($riga['chiave_attiva'])->toBeFalse()->and($riga['chiave_ultimo_uso_il'])->toBeNull();

    alFinto('POST', "/v1/aiboard/agents/{$direttore['id']}/keys", [], $gettoni['anna']);
    expect(alFinto('GET', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoni['anna'])->json('data.chiave_attiva'))->toBeTrue();
});

it('un ciclo in risponde_a è 422 su `/risponde_a`; un agente con sottoagenti non si elimina (409 agente_con_sottoagenti) finché ci sono', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $team = $progetto['team']['id'];
    $b = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'B', 'ruolo' => 'sottoagente', 'team_id' => $team, 'risponde_a' => $direttore['id']], $gettoni['anna'])->json('data');
    $c = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'C', 'ruolo' => 'sottoagente', 'team_id' => $team, 'risponde_a' => $b['id']], $gettoni['anna'])->json('data');

    $ciclo = alFinto('PATCH', "/v1/aiboard/agents/{$b['id']}", ['risponde_a' => $c['id']], $gettoni['anna']);
    $conSotto = alFinto('DELETE', "/v1/aiboard/agents/{$b['id']}", null, $gettoni['anna']);

    expect($ciclo->status())->toBe(422)->and($ciclo->json('errors.0.pointer'))->toBe('#/risponde_a')
        ->and(alFinto('GET', "/v1/aiboard/agents/{$b['id']}", null, $gettoni['anna'])->json('data.risponde_a'))->toBe($direttore['id'])
        ->and($conSotto->status())->toBe(409)->and($conSotto->json('codice'))->toBe('agente_con_sottoagenti')
        ->and(alFinto('GET', "/v1/aiboard/agents/{$b['id']}", null, $gettoni['anna'])->status())->toBe(200)
        ->and(alFinto('DELETE', "/v1/aiboard/agents/{$c['id']}", null, $gettoni['anna'])->status())->toBe(204)
        ->and(alFinto('DELETE', "/v1/aiboard/agents/{$b['id']}", null, $gettoni['anna'])->status())->toBe(204);
});

it('l\'agente nasce con l\'accesso al progetto del suo team (#5823): tutto il progetto, senza board, tre ambiti; il sottoagente uguale, e un secondo accesso uguale è 409', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $sotto = alFinto('POST', '/v1/aiboard/agents', ['nome' => 'Sandro', 'ruolo' => 'sottoagente', 'team_id' => $progetto['team']['id'], 'risponde_a' => $direttore['id']], $gettoni['anna'])->json('data');

    foreach ([$direttore['id'], $sotto['id']] as $agente) {
        $accessi = alFinto('GET', "/v1/aiboard/agents/{$agente}/accesses", null, $gettoni['anna'])->json('data');

        expect($accessi)->toHaveCount(1)->and($accessi[0]['progetto_id'])->toBe($progetto['id'])->and($accessi[0]['board_id'])->toBeNull()
            ->and($accessi[0]['ambiti'])->toBe(['lavori:leggere', 'lavori:scrivere', 'conversazioni:scrivere'])
            ->and(alFinto('POST', "/v1/aiboard/agents/{$agente}/accesses", ['progetto_id' => $progetto['id'], 'ambiti' => ['lavori:leggere']], $gettoni['anna'])->json('codice'))->toBe('accesso_esistente');
    }
});

it('i team di un agente (#6044): nasce con quello principale; ne aggiunge uno (201, Location), lo stesso è 409, uno che non c\'è 422; il principale non si toglie (409), un altro sì', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $altro = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['nome' => 'Altro', 'team' => ['nome' => 'Altra', 'fasi' => []]]), $gettoni['anna'])->json('data');
    $percorso = "/v1/aiboard/agents/{$direttore['id']}/teams";
    $principale = $progetto['team']['id'];

    $partenza = alFinto('GET', $percorso, null, $gettoni['anna'])->json();
    $aggiunge = alFinto('POST', $percorso, ['team_id' => $altro['team']['id']], $gettoni['anna']);
    $doppio = alFinto('POST', $percorso, ['team_id' => $altro['team']['id']], $gettoni['anna']);
    $assente = alFinto('POST', $percorso, ['team_id' => Str::lower(Str::ulid())], $gettoni['anna']);
    $elenco = alFinto('GET', $percorso, null, $gettoni['anna'])->json('data');
    $togliePrincipale = alFinto('DELETE', "{$percorso}/{$principale}", null, $gettoni['anna']);

    expect($partenza['data'])->toHaveCount(1)->and($partenza['data'][0]['team_id'])->toBe($principale)->and($partenza['data'][0]['principale'])->toBeTrue()
        ->and($aggiunge->status())->toBe(201, $aggiunge->body())->and($aggiunge->header('Location'))->toBe("{$percorso}/{$altro['team']['id']}")
        ->and($aggiunge->json('data.principale'))->toBeFalse()->and($aggiunge->json('data.agente_id'))->toBe($direttore['id'])
        ->and($doppio->status())->toBe(409)->and($doppio->json('codice'))->toBe('team_dell_agente_esistente')
        ->and($assente->status())->toBe(422)->and($assente->json('errors.0.pointer'))->toBe('#/team_id')
        ->and(array_column($elenco, 'team_id'))->toBe([$principale, $altro['team']['id']])
        ->and($togliePrincipale->status())->toBe(409)->and($togliePrincipale->json('codice'))->toBe('team_principale_dell_agente')
        ->and(alFinto('DELETE', "{$percorso}/{$altro['team']['id']}", null, $gettoni['anna'])->status())->toBe(204)
        ->and(alFinto('DELETE', "{$percorso}/{$altro['team']['id']}", null, $gettoni['anna'])->status())->toBe(404)
        ->and(array_column(alFinto('GET', $percorso, null, $gettoni['anna'])->json('data'), 'team_id'))->toBe([$principale]);
});

it('i team di un agente: la lista è a cursore, il membro è 403, e un agente eliminato non ha più team', function () {
    [, $gettoni, $progetto, $direttore] = agenteDiAiBoardNelFinto();
    $altro = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['nome' => 'Altro', 'team' => ['nome' => 'Altra', 'fasi' => []]]), $gettoni['anna'])->json('data');
    $percorso = "/v1/aiboard/agents/{$direttore['id']}/teams";
    alFinto('POST', $percorso, ['team_id' => $altro['team']['id']], $gettoni['anna']);

    $prima = alFinto('GET', "{$percorso}?limite=1", null, $gettoni['anna'])->json();
    $seconda = alFinto('GET', "{$percorso}?limite=1&cursore=".urlencode($prima['successivo']), null, $gettoni['anna'])->json();

    expect(array_column($prima['data'], 'team_id'))->toBe([$progetto['team']['id']])->and($prima['successivo'])->toBeString()
        ->and(array_column($seconda['data'], 'team_id'))->toBe([$altro['team']['id']])->and($seconda['successivo'])->toBeNull()
        ->and(alFinto('GET', $percorso, null, $gettoni['carla'])->status())->toBe(403)
        ->and(alFinto('DELETE', "/v1/aiboard/agents/{$direttore['id']}", null, $gettoni['anna'])->status())->toBe(204)
        ->and(alFinto('GET', $percorso, null, $gettoni['anna'])->status())->toBe(404);
});
