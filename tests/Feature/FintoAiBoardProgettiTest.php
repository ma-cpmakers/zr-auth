<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// #5550 F1a-0: aiboard.projects.* nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.

/** Uno studio con AI Board acceso: anna proprietaria, bruno amministratore, carla membro, e i loro gettoni del workspace. [finto, gettoni, studio] */
function studioConAiBoardNelFinto(bool $acceso = true): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio', $anna);
    $finto->membro($studio, $finto->persona('bruno@example.com', PASSWORD, 'Bruno'), 'amministratore');
    $finto->membro($studio, $finto->persona('carla@example.com', PASSWORD, 'Carla'), 'membro');

    if ($acceso) {
        $finto->conAiBoard($studio);
    }

    $gettoni = [];

    foreach (['anna', 'bruno', 'carla'] as $nome) {
        $gettoni[$nome] = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto("{$nome}@example.com")['gettone']['gettone'])->json('data.gettone');
    }

    return [$finto, $gettoni, $studio];
}

/** @return array<string, mixed> */
function progettoDiAiBoardNelFinto(array $sovrascrivi = []): array
{
    return [...['nome' => 'Lancio', 'obiettivo' => 'Portare il prodotto sul mercato', 'finito' => 'Il prodotto è online'], ...$sovrascrivi];
}

it('crea un progetto bozza col team e le fasi: 201, Location, la forma intera; mostra e elenca lo rileggono, l\'elenco con il team ridotto a id e nome', function () {
    [, $gettoni] = studioConAiBoardNelFinto();

    $crea = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['scadenza' => '2027-03-01', 'team' => ['nome' => 'Squadra', 'fasi' => [['nome' => 'Da fare'], ['nome' => 'Fatto']]]]), $gettoni['anna']);
    $id = $crea->json('data.id');

    expect($crea->status())->toBe(201, $crea->body())
        ->and($crea->header('Location'))->toBe("/v1/aiboard/projects/{$id}")
        ->and($crea->json('data.stato'))->toBe('bozza')
        ->and($crea->json('data.scadenza'))->toBe('2027-03-01')
        ->and($crea->json('data.team.nome'))->toBe('Squadra')
        ->and($crea->json('data.team.board_id'))->toBeString()
        ->and(array_column($crea->json('data.team.fasi'), 'nome'))->toBe(['Da fare', 'Fatto']);

    $mostra = alFinto('GET', "/v1/aiboard/projects/{$id}", null, $gettoni['carla']);
    $elenca = alFinto('GET', '/v1/aiboard/projects', null, $gettoni['carla']);

    expect($mostra->status())->toBe(200)->and($mostra->json('data'))->toBe($crea->json('data'))
        ->and($elenca->status())->toBe(200)
        ->and(array_column($elenca->json('data'), 'id'))->toBe([$id])
        ->and($elenca->json('data.0.team'))->toBe(['id' => $crea->json('data.team.id'), 'nome' => 'Squadra'])
        ->and($elenca->json('successivo'))->toBeNull();
});

it('un progetto senza team ha `team` null; un team senza nome, uno stato mandato e un campo estraneo sono 422 sul loro pointer', function () {
    [, $gettoni] = studioConAiBoardNelFinto();

    $senza = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $gettoni['anna']);
    $senzaNome = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['team' => ['fasi' => []]]), $gettoni['anna']);
    $stato = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['stato' => 'attivo']), $gettoni['anna']);
    $manca = alFinto('POST', '/v1/aiboard/projects', ['nome' => 'Solo il nome'], $gettoni['anna']);

    expect($senza->status())->toBe(201)->and($senza->json('data'))->toHaveKey('team')->and($senza->json('data.team'))->toBeNull()
        ->and($senzaNome->status())->toBe(422)->and($senzaNome->json('codice'))->toBe('dati_non_validi')
        ->and($stato->status())->toBe(422)->and($stato->json('errors.0.pointer'))->toBe('#/stato')
        ->and($manca->status())->toBe(422)->and(array_column($manca->json('errors'), 'pointer'))->toContain('#/obiettivo', '#/finito');
});

it('crea solo il proprietario o l\'amministratore (403 al membro), e legge ogni membro', function () {
    [, $gettoni] = studioConAiBoardNelFinto();

    $membro = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $gettoni['carla']);
    $amministratore = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $gettoni['bruno']);

    expect($membro->status())->toBe(403)->and($membro->json('codice'))->toBe('permesso_negato')
        ->and($amministratore->status())->toBe(201)
        ->and(alFinto('GET', '/v1/aiboard/projects', null, $gettoni['carla'])->json('data'))->toHaveCount(1);
});

it('con l\'app spenta è 403 app_non_attiva, anche per chi può creare', function () {
    [, $spenti] = studioConAiBoardNelFinto(false);

    expect(alFinto('GET', '/v1/aiboard/projects', null, $spenti['anna'])->json('codice'))->toBe('app_non_attiva')
        ->and(alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $spenti['anna'])->status())->toBe(403);
});

it('l\'id di un altro workspace o inesistente è 404, e l\'elenco di un altro workspace è vuoto', function () {
    [$altro, $gettoni] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');
    $zeno = $altro->persona('zeno@example.com', PASSWORD, 'Zeno');
    $altroStudio = $altro->workspace('Altro', $zeno);
    $altro->conAiBoard($altroStudio);
    $gettoneAltro = alFinto('POST', '/v1/gettoni', ['workspace_id' => $altroStudio['id']], entraNelFinto('zeno@example.com')['gettone']['gettone'])->json('data.gettone');

    expect(alFinto('GET', "/v1/aiboard/projects/{$id}", null, $gettoneAltro)->status())->toBe(404)
        ->and(alFinto('GET', '/v1/aiboard/projects/01j00000000000000000000000', null, $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('GET', '/v1/aiboard/projects', null, $gettoneAltro)->json('data'))->toBe([]);
});

it('la stessa Idempotency-Key ripete la risposta e non crea un secondo progetto', function () {
    [, $gettoni] = studioConAiBoardNelFinto();
    $chiave = ['Idempotency-Key' => (string) \Illuminate\Support\Str::ulid()];

    $primo = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $gettoni['anna'], null, $chiave);
    $secondo = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(), $gettoni['anna'], null, $chiave);

    expect($primo->status())->toBe(201)->and($secondo->status())->toBe(201)->and($secondo->json('data.id'))->toBe($primo->json('data.id'))
        ->and(alFinto('GET', '/v1/aiboard/projects', null, $gettoni['anna'])->json('data'))->toHaveCount(1);
});

it('l\'elenco va dal più recente al più vecchio e ogni riga porta il team, o null se non c\'è (#5769)', function () {
    [, $gettoni] = studioConAiBoardNelFinto();
    $primo = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['nome' => 'Primo']), $gettoni['anna'])->json('data.id');
    $secondo = alFinto('POST', '/v1/aiboard/projects', progettoDiAiBoardNelFinto(['nome' => 'Secondo', 'team' => ['nome' => 'Squadra']]), $gettoni['anna'])->json('data.id');

    $elenca = alFinto('GET', '/v1/aiboard/projects', null, $gettoni['anna']);

    expect(array_column($elenca->json('data'), 'id'))->toBe([$secondo, $primo])
        ->and($elenca->json('data.0.team.nome'))->toBe('Squadra')
        ->and($elenca->json('data.0.team'))->not->toHaveKey('fasi')
        ->and($elenca->json('data.1'))->toHaveKey('team')->and($elenca->json('data.1.team'))->toBeNull();
});
