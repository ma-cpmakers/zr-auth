<?php

use Illuminate\Support\Str;
use Zeiras\Auth\Testing\BackofficeFinto;

// Le chiavi di servizio del workspace nel finto (#1851): chiavi.elenca, .crea, .elimina e .rotazione.crea. Qui ciò che un frontend vede dal suo lato (la pagina «Chiavi API»);
// che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.

/** Uno studio senza chiavi: anna proprietaria, bruno amministratore, carla membro, e i loro gettoni del workspace. [finto, gettoni, studio] */
function studioConChiaviNelFinto(): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio', $anna);
    $finto->membro($studio, $finto->persona('bruno@example.com', PASSWORD, 'Bruno'), 'amministratore');
    $finto->membro($studio, $finto->persona('carla@example.com', PASSWORD, 'Carla'), 'membro');

    $gettoni = [];

    foreach (['anna', 'bruno', 'carla'] as $nome) {
        $gettoni[$nome] = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto("{$nome}@example.com")['gettone']['gettone'])->json('data.gettone');
    }

    return [$finto, $gettoni, $studio];
}

/** @return array<string, mixed> */
function chiaveNuovaDelFinto(array $sovrascrivi = []): array
{
    return [...['nome' => 'Il mio programma', 'ambiti' => ['crm:lettura', 'board:lettura'], 'scade_il' => now()->addDays(30)->utc()->format('Y-m-d\TH:i:s\Z'), 'termini' => true], ...$sovrascrivi];
}

it('crea una chiave: 201, Location, la forma intera con la chiave in chiaro una volta sola; l\'elenco la rilegge senza', function () {
    [, $gettoni] = studioConChiaviNelFinto();

    $crea = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(), $gettoni['anna']);
    $elenco = alFinto('GET', '/v1/chiavi', null, $gettoni['bruno']);

    expect($crea->status())->toBe(201, $crea->body())
        ->and($crea->header('Location'))->toBe('/v1/chiavi/'.$crea->json('data.id'))
        ->and($crea->json('data.chiave'))->toStartWith('zk_')->toHaveLength(51)
        ->and($crea->json('data.prefisso'))->toBe(substr($crea->json('data.chiave'), 0, 7))
        ->and($crea->json('data.nome'))->toBe('Il mio programma')
        ->and($crea->json('data.ambiti'))->toBe(['crm:lettura', 'board:lettura'])
        ->and($crea->json('data.stato'))->toBe('attiva')
        ->and($crea->json('data.ultimo_uso_il'))->toBeNull()->and($crea->json('data.sostituita_il'))->toBeNull()
        ->and($crea->json('data.termini_versione'))->toBeString()->and($crea->json('data.termini_accettati_il'))->toBeString()
        ->and($elenco->status())->toBe(200)->and($elenco->json('successivo'))->toBeNull()
        ->and($elenco->json('data'))->toBe([array_diff_key($crea->json('data'), ['chiave' => true])]);
});

it('l\'elenco va dalla più recente; le chiavi di un altro workspace non ci sono', function () {
    [$finto, $gettoni, $studio] = studioConChiaviNelFinto();
    $prima = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(['nome' => 'Prima']), $gettoni['anna'])->json('data.id');
    $seconda = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(['nome' => 'Seconda']), $gettoni['anna'])->json('data.id');
    $altro = $finto->workspace('Altro', $finto->persona('dora@example.com', PASSWORD));
    $finto->conChiave($altro, 'Di un altro');

    $elenco = alFinto('GET', '/v1/chiavi', null, $gettoni['anna']);
    $pagina = alFinto('GET', '/v1/chiavi?limite=1', null, $gettoni['anna']);

    expect(array_column($elenco->json('data'), 'id'))->toBe([$seconda, $prima])
        ->and($pagina->json('data.0.id'))->toBe($seconda)->and($pagina->json('successivo'))->toBeString()
        ->and(alFinto('GET', '/v1/chiavi?limite=1&cursore='.urlencode($pagina->json('successivo')), null, $gettoni['anna'])->json('data.0.id'))->toBe($prima)
        ->and($studio['id'])->toBeString();
});

it('un membro non vede né crea né revoca né ruota: 403 permesso_negato; il gettone dell\'accesso è 403 gettone_senza_workspace', function () {
    [$finto, $gettoni, $studio] = studioConChiaviNelFinto();
    $chiave = $finto->conChiave($studio, 'Esistente');
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];

    foreach ([['GET', '/v1/chiavi', null], ['POST', '/v1/chiavi', chiaveNuovaDelFinto()], ['DELETE', "/v1/chiavi/{$chiave['id']}", null], ['POST', "/v1/chiavi/{$chiave['id']}/rotazione", []]] as [$metodo, $percorso, $corpo]) {
        $membro = alFinto($metodo, $percorso, $corpo, $gettoni['carla']);
        $senza = alFinto($metodo, $percorso, $corpo, $accesso);

        expect($membro->status())->toBe(403, "{$metodo} {$percorso}")->and($membro->json('codice'))->toBe('permesso_negato')
            ->and($senza->status())->toBe(403)->and($senza->json('codice'))->toBe('gettone_senza_workspace');
    }
});

it('una chiave che non va è 422 sul suo pointer: nome, ambiti, scadenza, termini', function () {
    [, $gettoni] = studioConChiaviNelFinto();
    $prova = fn (array $corpo) => alFinto('POST', '/v1/chiavi', $corpo, $gettoni['anna']);

    $senzaNome = $prova(array_diff_key(chiaveNuovaDelFinto(), ['nome' => true]));
    $ambitoSconosciuto = $prova(chiaveNuovaDelFinto(['ambiti' => ['crm:lettura', 'tutto:scrittura']]));
    $ambitiVuoti = $prova(chiaveNuovaDelFinto(['ambiti' => []]));
    $doppioni = $prova(chiaveNuovaDelFinto(['ambiti' => ['crm:lettura', 'crm:lettura']]));
    $passata = $prova(chiaveNuovaDelFinto(['scade_il' => now()->subDay()->utc()->format('Y-m-d\TH:i:s\Z')]));
    $troppoLontana = $prova(chiaveNuovaDelFinto(['scade_il' => now()->addDays(366)->utc()->format('Y-m-d\TH:i:s\Z')]));
    $senzaZ = $prova(chiaveNuovaDelFinto(['scade_il' => now()->addDays(2)->format('Y-m-d H:i:s')]));
    $senzaTermini = $prova(chiaveNuovaDelFinto(['termini' => false]));
    $estraneo = $prova(chiaveNuovaDelFinto(['colore' => 'rosso']));

    expect(array_map(fn ($risposta) => [$risposta->status(), $risposta->json('errors.0.pointer')], [$senzaNome, $ambitoSconosciuto, $ambitiVuoti, $doppioni, $passata, $troppoLontana, $senzaZ, $senzaTermini, $estraneo]))
        ->toBe([[422, '#/nome'], [422, '#/ambiti/1'], [422, '#/ambiti'], [422, '#/ambiti/0'], [422, '#/scade_il'], [422, '#/scade_il'], [422, '#/scade_il'], [422, '#/termini'], [422, '#/colore']]);
});

it('oltre cinque chiavi vive è 409 limite_raggiunto col tetto', function () {
    [$finto, $gettoni, $studio] = studioConChiaviNelFinto();

    foreach (range(1, 5) as $n) {
        $finto->conChiave($studio, "Chiave {$n}");
    }

    $sesta = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(), $gettoni['anna']);

    expect($sesta->status())->toBe(409)->and($sesta->json('codice'))->toBe('limite_raggiunto')->and($sesta->json('limite'))->toBe(5);
});

it('cinque chiavi nuove al minuto per persona, poi il freno: 429 troppe_richieste con Retry-After, prima ancora del tetto', function () {
    [, $gettoni2] = studioConChiaviNelFinto();
    $esiti = array_map(fn (int $n) => alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(['nome' => "Nuova {$n}"]), $gettoni2['anna'])->status(), range(1, 5));
    $freno = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(), $gettoni2['anna']);

    expect($esiti)->toBe([201, 201, 201, 201, 201])->and($freno->status())->toBe(429)->and($freno->json('codice'))->toBe('troppe_richieste')->and($freno->header('Retry-After'))->not->toBeEmpty();
});

it('revoca una chiave: 204, poi è 404 dappertutto e non è più nell\'elenco; quella di un altro workspace è 404', function () {
    [$finto, $gettoni] = studioConChiaviNelFinto();
    $id = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(), $gettoni['anna'])->json('data.id');
    $altro = $finto->workspace('Altro', $finto->persona('dora@example.com', PASSWORD));
    $diUnAltro = $finto->conChiave($altro, 'Di un altro');

    $revoca = alFinto('DELETE', "/v1/chiavi/{$id}", null, $gettoni['bruno']);

    expect($revoca->status())->toBe(204)
        ->and(alFinto('DELETE', "/v1/chiavi/{$id}", null, $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('POST', "/v1/chiavi/{$id}/rotazione", [], $gettoni['anna'])->status())->toBe(404)
        ->and(alFinto('GET', '/v1/chiavi', null, $gettoni['anna'])->json('data'))->toBe([])
        ->and(alFinto('DELETE', "/v1/chiavi/{$diUnAltro['id']}", null, $gettoni['anna'])->status())->toBe(404);
});

it('ruota una chiave: 201 con la chiave nuova in chiaro, la vecchia vale ancora al più 24 ore; una già ruotata è 409 chiave_gia_in_rotazione', function () {
    [, $gettoni] = studioConChiaviNelFinto();
    $vecchia = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(['scade_il' => now()->addDays(90)->utc()->format('Y-m-d\TH:i:s\Z')]), $gettoni['anna'])->json('data');

    $ruota = alFinto('POST', "/v1/chiavi/{$vecchia['id']}/rotazione", [], $gettoni['bruno']);
    $elenco = alFinto('GET', '/v1/chiavi', null, $gettoni['anna'])->json('data');
    $dinuovo = alFinto('POST', "/v1/chiavi/{$vecchia['id']}/rotazione", null, $gettoni['anna']);
    $conCampo = alFinto('POST', "/v1/chiavi/{$elenco[0]['id']}/rotazione", ['nome' => 'Altro'], $gettoni['anna']);

    expect($ruota->status())->toBe(201, $ruota->body())->and($ruota->header('Location'))->toBe('/v1/chiavi/'.$ruota->json('data.id'))
        ->and($ruota->json('data.id'))->not->toBe($vecchia['id'])->and($ruota->json('data.chiave'))->toStartWith('zk_')->not->toBe($vecchia['prefisso'])
        ->and($ruota->json('data.nome'))->toBe($vecchia['nome'])->and($ruota->json('data.ambiti'))->toBe($vecchia['ambiti'])
        ->and(array_column($elenco, 'id'))->toBe([$ruota->json('data.id'), $vecchia['id']])
        ->and($elenco[1]['sostituita_il'])->toBeString()
        ->and(strtotime($elenco[1]['scade_il']))->toBeLessThanOrEqual(time() + 24 * 3600 + 2)
        ->and($elenco[0]['sostituita_il'])->toBeNull()
        ->and($dinuovo->status())->toBe(409)->and($dinuovo->json('codice'))->toBe('chiave_gia_in_rotazione')
        ->and($conCampo->status())->toBe(422);
});

it('la chiave di una persona (board.todo:scrittura) la ruota solo chi l\'ha creata: un altro amministratore è 403', function () {
    [, $gettoni] = studioConChiaviNelFinto();
    $id = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(['ambiti' => ['board.todo:scrittura']]), $gettoni['anna'])->json('data.id');

    $altro = alFinto('POST', "/v1/chiavi/{$id}/rotazione", [], $gettoni['bruno']);
    $lei = alFinto('POST', "/v1/chiavi/{$id}/rotazione", [], $gettoni['anna']);

    expect($altro->status())->toBe(403)->and($altro->json('codice'))->toBe('permesso_negato')
        ->and($lei->status())->toBe(201)
        ->and(array_column(alFinto('GET', '/v1/chiavi', null, $gettoni['anna'])->json('data'), 'sostituita_il'))->toHaveCount(2);
});

it('la ripetizione con la stessa Idempotency-Key non crea un\'altra chiave e risponde senza il segreto; con un altro corpo è 422; revocata nel frattempo è 404', function () {
    [, $gettoni] = studioConChiaviNelFinto();
    $intestazioni = ['Idempotency-Key' => (string) Str::ulid()];
    $corpo = chiaveNuovaDelFinto();

    $prima = alFinto('POST', '/v1/chiavi', $corpo, $gettoni['anna'], null, $intestazioni);
    $seconda = alFinto('POST', '/v1/chiavi', $corpo, $gettoni['anna'], null, $intestazioni);
    $altroCorpo = alFinto('POST', '/v1/chiavi', chiaveNuovaDelFinto(['nome' => 'Un altro']), $gettoni['anna'], null, $intestazioni);

    expect($prima->status())->toBe(201)->and($prima->json('data.chiave'))->toBeString()
        ->and($seconda->status())->toBe(201)->and($seconda->json('data'))->toBe(array_diff_key($prima->json('data'), ['chiave' => true]))
        ->and($altroCorpo->status())->toBe(422)->and($altroCorpo->json('codice'))->toBe('chiave_idempotenza_riusata')
        ->and(alFinto('GET', '/v1/chiavi', null, $gettoni['anna'])->json('data'))->toHaveCount(1);

    alFinto('DELETE', '/v1/chiavi/'.$prima->json('data.id'), null, $gettoni['anna']);

    expect(alFinto('POST', '/v1/chiavi', $corpo, $gettoni['anna'], null, $intestazioni)->status())->toBe(404);
});
