<?php

// #5607 F3-bis: aiboard.rules.* nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.
// Usa studioConAiBoardNelFinto() di FintoAiBoardProgettiTest.php (gli helper dei test sono globali: nome unico per file).

/** @return array<string, string> */
function articoloDiAiBoardNelFinto(array $sovrascrivi = []): array
{
    return [...['titolo' => 'Tono di voce', 'testo' => 'Si scrive in italiano, con il tu.'], ...$sovrascrivi];
}

it('crea un articolo: 201, Location, numero 1, versione 1 col testo; mostra lo rilegge, l\'elenco non porta il testo', function () {
    [, $gettoni] = studioConAiBoardNelFinto();

    $crea = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna']);
    $id = $crea->json('data.id');
    $mostra = alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['carla']);
    $elenca = alFinto('GET', '/v1/aiboard/rules', null, $gettoni['carla']);

    expect($crea->status())->toBe(201, $crea->body())
        ->and($crea->header('Location'))->toBe("/v1/aiboard/rules/{$id}")
        ->and($crea->json('data.numero'))->toBe(1)->and($crea->json('data.versione'))->toBe(1)->and($crea->json('data.proposte'))->toBe(0)
        ->and($crea->json('data.testo'))->toBe('Si scrive in italiano, con il tu.')->and($crea->json('data.archiviato_il'))->toBeNull()
        ->and($mostra->status())->toBe(200)->and($mostra->json('data'))->toBe($crea->json('data'))
        ->and(array_column($elenca->json('data'), 'id'))->toBe([$id])
        ->and($elenca->json('data.0'))->not->toHaveKey('testo');
});

it('il numero cresce di uno per articolo, archiviati compresi', function () {
    [, $gettoni] = studioConAiBoardNelFinto();

    $primo = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');
    alFinto('DELETE', "/v1/aiboard/rules/{$primo}", null, $gettoni['anna']);
    $secondo = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(['titolo' => 'Firma']), $gettoni['anna']);

    expect($secondo->json('data.numero'))->toBe(2);
});

it('un titolo o un testo mancante, troppo lungo o un campo estraneo sono 422 sul loro pointer', function () {
    [, $gettoni] = studioConAiBoardNelFinto();

    $manca = alFinto('POST', '/v1/aiboard/rules', ['titolo' => 'Solo il titolo'], $gettoni['anna']);
    $lungo = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(['titolo' => str_repeat('a', 121)]), $gettoni['anna']);
    $estraneo = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(['stato' => 'in_vigore']), $gettoni['anna']);

    expect($manca->status())->toBe(422)->and($manca->json('errors.0.pointer'))->toBe('#/testo')
        ->and($lungo->status())->toBe(422)->and($lungo->json('errors.0.pointer'))->toBe('#/titolo')
        ->and($estraneo->status())->toBe(422)->and($estraneo->json('errors.0.pointer'))->toBe('#/stato');
});

it('una versione nuova di una persona nasce in vigore e supera la precedente; la stessa di prima è 422 su `#/testo`', function () {
    [, $gettoni] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');

    $uguale = alFinto('POST', "/v1/aiboard/rules/{$id}/versions", articoloDiAiBoardNelFinto(), $gettoni['bruno']);
    $nuova = alFinto('POST', "/v1/aiboard/rules/{$id}/versions", articoloDiAiBoardNelFinto(['testo' => 'Si scrive con il lei.']), $gettoni['bruno']);
    $elenco = alFinto('GET', "/v1/aiboard/rules/{$id}/versions", null, $gettoni['carla']);

    expect($uguale->status())->toBe(422)->and($uguale->json('errors.0.pointer'))->toBe('#/testo')
        ->and($nuova->status())->toBe(201)->and($nuova->json('data.numero'))->toBe(2)->and($nuova->json('data.stato'))->toBe('in_vigore')->and($nuova->json('data.scritta_da'))->toBe('persona')
        ->and(array_column($elenco->json('data'), 'stato'))->toBe(['in_vigore', 'superata'])
        ->and(alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['anna'])->json('data.testo'))->toBe('Si scrive con il lei.');
});

it('una proposta dell\'agente aspetta il sì: non cambia il testo in vigore e `proposte` la conta; il sì la mette in vigore, il no la rifiuta', function () {
    [$finto, $gettoni, $studio] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');

    $prima = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive breve.']);
    $durante = alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['carla'])->json('data');
    $si = alFinto('POST', "/v1/aiboard/rules/{$id}/versions/{$prima['id']}/decision", ['esito' => 'si'], $gettoni['anna']);
    $seconda = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive lungo.']);
    $no = alFinto('POST', "/v1/aiboard/rules/{$id}/versions/{$seconda['id']}/decision", ['esito' => 'no'], $gettoni['bruno']);
    $dopo = alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['carla'])->json('data');

    expect($prima['stato'])->toBe('proposta')->and($prima['scritta_da'])->toBe('agente')
        ->and($durante['testo'])->toBe('Si scrive in italiano, con il tu.')->and($durante['proposte'])->toBe(1)
        ->and($si->status())->toBe(200)->and($si->json('data.stato'))->toBe('in_vigore')->and($si->json('data.deciso_il'))->not->toBeNull()
        ->and($no->status())->toBe(200)->and($no->json('data.stato'))->toBe('rifiutata')
        ->and($dopo['testo'])->toBe('Si scrive breve.')->and($dopo['proposte'])->toBe(0)
        ->and(array_column(alFinto('GET', "/v1/aiboard/rules/{$id}/versions?stato=superata", null, $gettoni['anna'])->json('data'), 'numero'))->toBe([1]);
});

it('autore_id è la persona che scrive la versione, null per una proposta dell\'agente; una versione nuova o un sì superano le altre proposte in attesa (#5645)', function () {
    [$finto, $gettoni, $studio] = studioConAiBoardNelFinto();
    $crea = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna']);
    $id = $crea->json('data.id');

    $proposta = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive breve.']);
    $altra = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive lungo.']);
    $nuova = alFinto('POST', "/v1/aiboard/rules/{$id}/versions", articoloDiAiBoardNelFinto(['testo' => 'Si scrive con il lei.']), $gettoni['bruno']);
    $dopoNuova = alFinto('GET', "/v1/aiboard/rules/{$id}/versions?stato=superata", null, $gettoni['anna'])->json('data');

    $terza = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive tecnico.']);
    $quarta = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive caldo.']);
    $si = alFinto('POST', "/v1/aiboard/rules/{$id}/versions/{$terza['id']}/decision", ['esito' => 'si'], $gettoni['anna']);
    $stati = array_column(alFinto('GET', "/v1/aiboard/rules/{$id}/versions", null, $gettoni['anna'])->json('data'), 'stato', 'id');

    expect($proposta['autore_id'])->toBeNull()
        ->and($nuova->json('data.autore_id'))->toBeString()
        ->and(array_column($dopoNuova, 'id'))->toContain($proposta['id'], $altra['id'])
        ->and($si->status())->toBe(200)->and($si->json('data.autore_id'))->toBeNull()
        ->and($stati[$terza['id']])->toBe('in_vigore')->and($stati[$quarta['id']])->toBe('superata')
        ->and(alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['carla'])->json('data.proposte'))->toBe(0);
});

it('decidere due volte la stessa proposta è 409 regola_gia_decisa; un esito che non è si o no è 422; una versione che non c\'è è 404', function () {
    [$finto, $gettoni, $studio] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');
    $proposta = $finto->proponiRegola($studio, $id, ['titolo' => 'Tono di voce', 'testo' => 'Si scrive breve.']);
    $strada = "/v1/aiboard/rules/{$id}/versions/{$proposta['id']}/decision";

    $male = alFinto('POST', $strada, ['esito' => 'forse'], $gettoni['anna']);
    alFinto('POST', $strada, ['esito' => 'si'], $gettoni['anna']);
    $due = alFinto('POST', $strada, ['esito' => 'no'], $gettoni['anna']);
    $manca = alFinto('POST', "/v1/aiboard/rules/{$id}/versions/01j00000000000000000000000/decision", ['esito' => 'si'], $gettoni['anna']);

    expect($male->status())->toBe(422)->and($male->json('errors.0.pointer'))->toBe('#/esito')
        ->and($due->status())->toBe(409)->and($due->json('codice'))->toBe('regola_gia_decisa')
        ->and($manca->status())->toBe(404);
});

it('elimina archivia: 204 anche la seconda volta, sparisce dall\'elenco ma si legge ancora, e scriverci è 409 regola_archiviata', function () {
    [, $gettoni] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');

    $primo = alFinto('DELETE', "/v1/aiboard/rules/{$id}", null, $gettoni['anna']);
    $secondo = alFinto('DELETE', "/v1/aiboard/rules/{$id}", null, $gettoni['anna']);
    $attivi = alFinto('GET', '/v1/aiboard/rules', null, $gettoni['anna']);
    $archiviati = alFinto('GET', '/v1/aiboard/rules?archiviati=true', null, $gettoni['anna']);
    $mostra = alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['carla']);
    $scrivi = alFinto('POST', "/v1/aiboard/rules/{$id}/versions", articoloDiAiBoardNelFinto(['testo' => 'Altro.']), $gettoni['anna']);

    expect($primo->status())->toBe(204)->and($secondo->status())->toBe(204)
        ->and($attivi->json('data'))->toBe([])
        ->and(array_column($archiviati->json('data'), 'id'))->toBe([$id])
        ->and($mostra->status())->toBe(200)->and($mostra->json('data.archiviato_il'))->not->toBeNull()
        ->and($scrivi->status())->toBe(409)->and($scrivi->json('codice'))->toBe('regola_archiviata');
});

it('scrive solo il proprietario o l\'amministratore (403 al membro, che legge); con l\'app spenta è 403 app_non_attiva', function () {
    [$finto, $gettoni] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');
    $zeno = $finto->persona('zeno@example.com', PASSWORD, 'Zeno');
    $spento = $finto->workspace('Spento', $zeno);
    $gettoneSpento = alFinto('POST', '/v1/gettoni', ['workspace_id' => $spento['id']], entraNelFinto('zeno@example.com')['gettone']['gettone'])->json('data.gettone');

    $crea = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['carla']);
    $elimina = alFinto('DELETE', "/v1/aiboard/rules/{$id}", null, $gettoni['carla']);

    expect($crea->status())->toBe(403)->and($crea->json('codice'))->toBe('permesso_negato')
        ->and($elimina->status())->toBe(403)
        ->and(alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoni['carla'])->status())->toBe(200)
        ->and(alFinto('GET', '/v1/aiboard/rules', null, $gettoneSpento)->json('codice'))->toBe('app_non_attiva');
});

it('l\'id di un altro workspace o inesistente è 404, e proponiRegola rifiuta un articolo che non è del workspace', function () {
    [$finto, $gettoni, $studio] = studioConAiBoardNelFinto();
    $id = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'])->json('data.id');
    $zeno = $finto->persona('zeno@example.com', PASSWORD, 'Zeno');
    $altroStudio = $finto->workspace('Altro', $zeno);
    $finto->conAiBoard($altroStudio);
    $gettoneAltro = alFinto('POST', '/v1/gettoni', ['workspace_id' => $altroStudio['id']], entraNelFinto('zeno@example.com')['gettone']['gettone'])->json('data.gettone');

    expect(alFinto('GET', "/v1/aiboard/rules/{$id}", null, $gettoneAltro)->status())->toBe(404)
        ->and(alFinto('GET', "/v1/aiboard/rules/{$id}/versions", null, $gettoneAltro)->status())->toBe(404)
        ->and(alFinto('GET', '/v1/aiboard/rules/01j00000000000000000000000', null, $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('GET', '/v1/aiboard/rules', null, $gettoneAltro)->json('data'))->toBe([])
        ->and(fn () => $finto->proponiRegola($altroStudio, $id, ['titolo' => 'X', 'testo' => 'Y']))->toThrow(InvalidArgumentException::class);
});

it('la stessa Idempotency-Key ripete la risposta e non crea un secondo articolo', function () {
    [, $gettoni] = studioConAiBoardNelFinto();
    $chiave = ['Idempotency-Key' => (string) \Illuminate\Support\Str::ulid()];

    $primo = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'], null, $chiave);
    $secondo = alFinto('POST', '/v1/aiboard/rules', articoloDiAiBoardNelFinto(), $gettoni['anna'], null, $chiave);

    expect($primo->status())->toBe(201)->and($secondo->status())->toBe(201)->and($secondo->json('data.id'))->toBe($primo->json('data.id'))
        ->and(alFinto('GET', '/v1/aiboard/rules', null, $gettoni['anna'])->json('data'))->toHaveCount(1);
});
