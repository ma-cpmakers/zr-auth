<?php

use Carbon\CarbonImmutable;
use Zeiras\Auth\Testing\BackofficeFinto;

// #2853 (zr-home, Registro attività): eventi.elenca e eventi.ultimo.mostra nel finto, come EventiController e UltimoEventoController
// del backoffice. Che le risposte e gli errori siano quelli del backoffice lo prova il FintoTest del backoffice.

/**
 * Un workspace di Anna con il suo gettone: [finto, workspace, anna, gettone del workspace, gettone dell'accesso].
 *
 * @return array{BackofficeFinto, array<string, mixed>, array<string, mixed>, string, string}
 */
function conUnWorkspaceDiEventi(string $nome = 'Studio'): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD, 'Anna');
    $studio = $finto->workspace($nome, $anna);
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $accesso)->json('data.gettone');

    return [$finto, $studio, $anna, $gettone, $accesso];
}

test('un workspace nasce con il suo evento, e ultimo lo dà nella forma dello schema Evento (FE.1)', function () {
    $this->freezeTime();
    [, $studio, $anna, $gettone] = conUnWorkspaceDiEventi();

    $ultimo = alFinto('GET', '/v1/eventi/ultimo', null, $gettone);

    expect($ultimo->status())->toBe(200)
        ->and(array_keys($ultimo->json('data')))->toBe(['specversion', 'id', 'source', 'type', 'subject', 'time', 'sequence', 'autore', 'agente', 'causa', 'datacontenttype', 'data'])
        ->and($ultimo->json('data'))->toMatchArray([
            'specversion' => '1.0',
            'source' => 'https://api.zeiras.com/workspace/'.$studio['id'],
            'type' => 'com.zeiras.workspace.creato',
            'subject' => '/v1/workspace',
            'time' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'sequence' => '000000000001',
            'autore' => $anna['id'],
            'causa' => 'io.workspace.crea',
            'datacontenttype' => 'application/json',
        ])
        ->and($ultimo->json('data.data.id'))->toBe($studio['id'])
        ->and($ultimo->json('data.id'))->toMatch('/^[0-9a-z]{26}$/');
});

test('anche un workspace nato da io.workspace.crea ha la sua nascita come primo evento (FE.1)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD, 'Anna');
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $nuovo = alFinto('POST', '/v1/io/workspace', ['nome' => 'Nuovo'], $accesso);
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $nuovo->json('data.id')], $accesso)->json('data.gettone');
    $ultimo = alFinto('GET', '/v1/eventi/ultimo', null, $gettone);

    expect($nuovo->status())->toBe(201)
        ->and($ultimo->json('data.type'))->toBe('com.zeiras.workspace.creato')
        ->and($ultimo->json('data.sequence'))->toBe('000000000001')
        ->and($ultimo->json('data.data.id'))->toBe($nuovo->json('data.id'));
});

test('gli eventi messi dal test crescono di uno per workspace e la lista li dà in ordine, solo quelli del workspace del gettone (FE.2)', function () {
    [$finto, $studio, $anna, $gettone] = conUnWorkspaceDiEventi();
    $altro = $finto->workspace('Altro', $anna);
    $finto->registraEvento($altro, 'com.zeiras.workspace.membro.creato', '/v1/workspace/membri/'.$anna['id']);
    $due = $finto->registraEvento($studio, 'com.zeiras.workspace.membro.creato', '/v1/workspace/membri/'.$anna['id'], ['id' => $anna['id']], autore: $anna['id'], causa: 'workspace.membri.crea');
    $tre = $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace');

    $lista = alFinto('GET', '/v1/eventi', null, $gettone);

    expect($lista->status())->toBe(200)
        ->and(array_column($lista->json('data'), 'sequence'))->toBe(['000000000001', '000000000002', '000000000003'])
        ->and(array_column($lista->json('data'), 'type'))->toBe(['com.zeiras.workspace.creato', 'com.zeiras.workspace.membro.creato', 'com.zeiras.workspace.modificato'])
        ->and($lista->json('data.1'))->toBe($due)
        ->and($lista->json('data.2.data'))->toBe([])
        ->and($lista->json('successivo'))->toBeNull()
        ->and(alFinto('GET', '/v1/eventi/ultimo', null, $gettone)->json('data'))->toBe($tre);
});

test('dopo parte dall\'evento dopo, con o senza gli zeri; limite e cursore impaginano (FE.3)', function () {
    [$finto, $studio, , $gettone] = conUnWorkspaceDiEventi();

    foreach (range(2, 5) as $numero) {
        $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace', ['n' => $numero]);
    }

    $sequenze = fn ($risposta) => array_column($risposta->json('data'), 'sequence');

    expect($sequenze(alFinto('GET', '/v1/eventi?dopo=2', null, $gettone)))->toBe(['000000000003', '000000000004', '000000000005'])
        ->and($sequenze(alFinto('GET', '/v1/eventi?dopo=000000000002', null, $gettone)))->toBe(['000000000003', '000000000004', '000000000005'])
        ->and($sequenze(alFinto('GET', '/v1/eventi?dopo=5', null, $gettone)))->toBe([])
        ->and(alFinto('GET', '/v1/eventi?dopo=5', null, $gettone)->json('successivo'))->toBeNull();

    $prima = alFinto('GET', '/v1/eventi?limite=2', null, $gettone);
    $seconda = alFinto('GET', '/v1/eventi?limite=2&cursore='.urlencode($prima->json('successivo')), null, $gettone);
    $terza = alFinto('GET', '/v1/eventi?limite=2&cursore='.urlencode($seconda->json('successivo')), null, $gettone);

    expect($sequenze($prima))->toBe(['000000000001', '000000000002'])
        ->and($sequenze($seconda))->toBe(['000000000003', '000000000004'])
        ->and($sequenze($terza))->toBe(['000000000005'])
        ->and($terza->json('successivo'))->toBeNull();

    // Un `dopo` con la prima pagina e poi il cursore: il cursore porta il punto della pagina dopo.
    $dopoDue = alFinto('GET', '/v1/eventi?dopo=2&limite=1', null, $gettone);
    $dopoTre = alFinto('GET', '/v1/eventi?limite=1&cursore='.urlencode($dopoDue->json('successivo')), null, $gettone);

    expect($sequenze($dopoDue))->toBe(['000000000003'])->and($sequenze($dopoTre))->toBe(['000000000004']);
});

test('dopo che non è un sequence, o insieme al cursore, è 422 sul parametro dopo (FE.3, deve fallire se passa)', function () {
    [$finto, $studio, , $gettone] = conUnWorkspaceDiEventi();
    $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace');
    $cursore = urlencode(alFinto('GET', '/v1/eventi?limite=1', null, $gettone)->json('successivo'));

    foreach (['abc', '-1', '1.5', '1234567890123', '0x1'] as $valore) {
        $risposta = alFinto('GET', '/v1/eventi?dopo='.$valore, null, $gettone);

        expect($risposta->status())->toBe(422, "dopo={$valore}")
            ->and($risposta->json('codice'))->toBe('dati_non_validi')
            ->and($risposta->json('errors.0.parameter'))->toBe('dopo')
            ->and($risposta->json('errors.0.regola'))->toBe('formato');
    }

    $insieme = alFinto('GET', "/v1/eventi?dopo=1&cursore={$cursore}", null, $gettone);

    expect($insieme->status())->toBe(422)
        ->and($insieme->json('errors.0.parameter'))->toBe('dopo')
        ->and($insieme->json('errors.0.regola'))->toBe('campo_vietato');
});

test('si leggono gli eventi dei 30 giorni dal loro istante; oltre l\'ultimo, o con l\'evento dopo scaduto, è 410 (FE.4)', function () {
    $this->freezeTime();
    [$finto, $studio] = conUnWorkspaceDiEventi();
    $inizio = CarbonImmutable::now();

    // I numeri seguono il tempo come nel backoffice: il 1 è nato adesso, il 2 un giorno dopo, il 3 a 30 giorni.
    $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace', istante: $inizio->addDay());
    $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace', istante: $inizio->addDays(30));

    // Dopo 31 giorni e mezzo il 1 e il 2 hanno più di 30 giorni, il 3 no.
    $this->travel(31)->days();
    $this->travel(12)->hours();
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $accesso)->json('data.gettone');
    $sequenze = fn ($risposta) => array_column($risposta->json('data') ?? throw new RuntimeException($risposta->status().' '.$risposta->body()), 'sequence');

    // Senza dopo la lista parte dal più vecchio evento dei 30 giorni; l'ultimo è il 3.
    expect($sequenze(alFinto('GET', '/v1/eventi', null, $gettone)))->toBe(['000000000003'])
        ->and(alFinto('GET', '/v1/eventi/ultimo', null, $gettone)->json('data.sequence'))->toBe('000000000003');

    // dopo=1: l'evento subito dopo (il 2) ha più di 30 giorni → 410; dopo=2: il 3 vale.
    $scaduto = alFinto('GET', '/v1/eventi?dopo=1', null, $gettone);

    expect($scaduto->status())->toBe(410)->and($scaduto->json('codice'))->toBe('cursore_scaduto')
        ->and($sequenze(alFinto('GET', '/v1/eventi?dopo=2', null, $gettone)))->toBe(['000000000003'])
        // dopo = l'ultimo: lista vuota; oltre l'ultimo: 410.
        ->and(alFinto('GET', '/v1/eventi?dopo=3', null, $gettone)->status())->toBe(200)
        ->and($sequenze(alFinto('GET', '/v1/eventi?dopo=3', null, $gettone)))->toBe([])
        ->and(alFinto('GET', '/v1/eventi?dopo=4', null, $gettone)->status())->toBe(410)
        // Un `dopo` vuoto è 422 sul parametro, mai un 410.
        ->and(alFinto('GET', '/v1/eventi?dopo=', null, $gettone)->status())->toBe(422);
});

test('ultimo dà l\'ultimo evento anche se ha più di 30 giorni, e quell\'evento non è nella lista (FE.4)', function () {
    $this->freezeTime();
    [, $studio] = conUnWorkspaceDiEventi();
    $this->travel(31)->days();
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $accesso)->json('data.gettone');

    $ultimo = alFinto('GET', '/v1/eventi/ultimo', null, $gettone);

    expect($ultimo->status())->toBe(200)->and($ultimo->json('data.sequence'))->toBe('000000000001')
        ->and(alFinto('GET', '/v1/eventi', null, $gettone)->json('data'))->toBe([])
        ->and(alFinto('GET', '/v1/eventi?dopo=0', null, $gettone)->status())->toBe(410);
});

test('senza gettone 401, col gettone dell\'accesso 403 gettone_senza_workspace, e tutti i ruoli leggono (FE.5, deve fallire se l\'accesso legge)', function () {
    [$finto, $studio, , , $accesso] = conUnWorkspaceDiEventi();
    $bruno = $finto->persona('bruno@example.com', PASSWORD, 'Bruno');
    $finto->membro($studio, $bruno, 'membro');
    $gettoneDiBruno = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('bruno@example.com')['gettone']['gettone'])->json('data.gettone');

    foreach (['/v1/eventi', '/v1/eventi/ultimo'] as $percorso) {
        expect(alFinto('GET', $percorso)->status())->toBe(401)
            ->and(alFinto('GET', $percorso, null, $accesso)->status())->toBe(403)
            ->and(alFinto('GET', $percorso, null, $accesso)->json('codice'))->toBe('gettone_senza_workspace')
            ->and(alFinto('GET', $percorso, null, $gettoneDiBruno)->status())->toBe(200);
    }
});

test('registraEvento rifiuta un workspace o un autore che non sono del finto (FE.2)', function () {
    [$finto, $studio] = conUnWorkspaceDiEventi();

    expect(fn () => $finto->registraEvento(['id' => 'non-del-finto'], 'com.zeiras.x', '/v1/x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $finto->registraEvento($studio, 'com.zeiras.x', '/v1/x', autore: 'non-del-finto'))->toThrow(InvalidArgumentException::class);
});

// #2731 (zr-home, registro attività): i filtri `tipo`, `autore`, `da`, `a` e `ordine=recenti` di eventi.elenca, come EventiRequest ed EventiController
// del backoffice.

/** Il workspace di Anna con tre eventi in momenti diversi: [finto, gettone, anna, bruno, [gli id dei tre eventi]]. */
function conEventiPerIFiltri(): array
{
    [$finto, $studio, $anna, $gettone] = conUnWorkspaceDiEventi();
    $bruno = $finto->persona('bruno@example.com', PASSWORD, 'Bruno');
    $uno = $finto->registraEvento($studio, 'com.zeiras.workspace.membro.creato', '/v1/workspace/membri/'.$bruno['id'], istante: CarbonImmutable::now()->subHours(3)->startOfMillisecond(), autore: $anna['id']);
    $due = $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace', istante: CarbonImmutable::now()->subHours(2)->startOfMillisecond(), autore: $bruno['id']);
    $tre = $finto->registraEvento($studio, 'com.zeiras.workspace.membro.creato', '/v1/workspace/membri/'.$bruno['id'], istante: CarbonImmutable::now()->subHour()->startOfMillisecond(), autore: $bruno['id']);

    return [$finto, $gettone, $anna, $bruno, [$uno['sequence'], $due['sequence'], $tre['sequence']]];
}

test('tipo, autore, da e a restringono la lista, insieme (FE.3)', function () {
    [, $gettone, $anna, $bruno, [$uno, $due, $tre]] = conEventiPerIFiltri();
    $sequence = fn ($risposta) => array_column($risposta->json('data'), 'sequence');

    $perTipo = alFinto('GET', '/v1/eventi?tipo='.urlencode('com.zeiras.workspace.modificato,com.zeiras.workspace.inesistente'), null, $gettone);
    $perAutore = alFinto('GET', '/v1/eventi?autore='.strtoupper($anna['id']), null, $gettone);
    $perPeriodo = alFinto('GET', '/v1/eventi?da='.urlencode(now()->subMinutes(150)->utc()->format('Y-m-d\TH:i:s\Z')).'&a='.urlencode(now()->subMinutes(90)->utc()->format('Y-m-d\TH:i:s\Z')), null, $gettone);
    $insieme = alFinto('GET', '/v1/eventi?tipo=com.zeiras.workspace.membro.creato&autore='.$bruno['id'], null, $gettone);

    expect($sequence($perTipo))->toBe([$due])
        ->and($sequence($perAutore))->toBe(['000000000001', $uno])
        ->and($sequence($perPeriodo))->toBe([$due])
        ->and($sequence($insieme))->toBe([$tre]);
});

test('un autore che non è nel workspace dà una lista vuota, come uno che non esiste (FE.3)', function () {
    [, $gettone] = conEventiPerIFiltri();

    $risposta = alFinto('GET', '/v1/eventi?autore=01J0000000000000000000000Z', null, $gettone);

    expect($risposta->status())->toBe(200)->and($risposta->json())->toBe(['data' => [], 'successivo' => null]);
});

test('ordine=recenti dà dal più recente e il cursore porta gli stessi filtri e lo stesso ordine (FE.4)', function () {
    [, $gettone, , , [$uno, $due, $tre]] = conEventiPerIFiltri();
    $sequence = fn ($risposta) => array_column($risposta->json('data'), 'sequence');

    $prima = alFinto('GET', '/v1/eventi?ordine=recenti&limite=2', null, $gettone);
    $dopo = alFinto('GET', '/v1/eventi?ordine=recenti&limite=2&cursore='.urlencode($prima->json('successivo')), null, $gettone);
    $senza = alFinto('GET', '/v1/eventi?limite=2', null, $gettone);
    $altroOrdine = alFinto('GET', '/v1/eventi?limite=2&cursore='.urlencode($prima->json('successivo')), null, $gettone);

    expect($sequence($prima))->toBe([$tre, $due])
        ->and($sequence($dopo))->toBe([$uno, '000000000001'])
        ->and($dopo->json('successivo'))->toBeNull()
        ->and($sequence($senza))->toBe(['000000000001', $uno])
        ->and($altroOrdine->status())->toBe(422)
        ->and($altroOrdine->json('errors.0.parameter'))->toBe('cursore');
});

test('un filtro non si cambia a metà: il cursore preso con altri filtri non vale (FE.4)', function () {
    [, $gettone, , , ] = conEventiPerIFiltri();

    $prima = alFinto('GET', '/v1/eventi?tipo=com.zeiras.workspace.membro.creato&limite=1', null, $gettone);
    $altro = alFinto('GET', '/v1/eventi?limite=1&cursore='.urlencode($prima->json('successivo')), null, $gettone);

    expect($prima->json('successivo'))->not->toBeNull()
        ->and($altro->status())->toBe(422)
        ->and($altro->json('errors.0.parameter'))->toBe('cursore');
});

test('i valori che non vanno sono 422 sul loro parametro (FE.5)', function (string $query, string $parametro) {
    [, $gettone] = conEventiPerIFiltri();

    $risposta = alFinto('GET', '/v1/eventi?'.$query, null, $gettone);

    expect($risposta->status())->toBe(422)
        ->and($risposta->json('codice'))->toBe('dati_non_validi')
        ->and($risposta->json('errors.0.parameter'))->toBe($parametro);
})->with([
    'tipo scritto male' => ['tipo=workspace.creato', 'tipo'],
    'tipo con un elemento vuoto' => ['tipo='.'com.zeiras.workspace.creato,', 'tipo'],
    'tipo ripetuto' => ['tipo=com.zeiras.workspace.creato,com.zeiras.workspace.creato', 'tipo'],
    'più di venti tipi' => ['tipo='.'com.zeiras.a1,com.zeiras.a2,com.zeiras.a3,com.zeiras.a4,com.zeiras.a5,com.zeiras.a6,com.zeiras.a7,com.zeiras.a8,com.zeiras.a9,com.zeiras.b1,com.zeiras.b2,com.zeiras.b3,com.zeiras.b4,com.zeiras.b5,com.zeiras.b6,com.zeiras.b7,com.zeiras.b8,com.zeiras.b9,com.zeiras.c1,com.zeiras.c2,com.zeiras.c3', 'tipo'],
    'autore che non è un ULID' => ['autore=anna', 'autore'],
    'da con un giorno che non c\'è' => ['da=2026-02-30T10:00:00Z', 'da'],
    'a senza la Z' => ['a=2026-10-05T10:00:00', 'a'],
    'a prima di da' => ['da=2026-10-05T10:03:00Z&a=2026-10-05T10:02:00Z', 'a'],
    'ordine fuori elenco' => ['ordine=casuale', 'ordine'],
    'dopo con recenti' => ['ordine=recenti&dopo=1', 'dopo'],
]);

test('a senza i millisecondi vale fino alla fine di quel secondo, e con i millisecondi no (FE.3)', function () {
    $this->freezeTime();
    [$finto, $studio, , $gettone] = conUnWorkspaceDiEventi();
    $istante = CarbonImmutable::parse('2026-10-05T10:02:00.500Z');
    $this->travelTo($istante->addMinute());
    $evento = $finto->registraEvento($studio, 'com.zeiras.workspace.modificato', '/v1/workspace', istante: $istante);

    $finoAlSecondo = alFinto('GET', '/v1/eventi?tipo=com.zeiras.workspace.modificato&a=2026-10-05T10:02:00Z', null, $gettone);
    $alMillisecondo = alFinto('GET', '/v1/eventi?tipo=com.zeiras.workspace.modificato&a=2026-10-05T10:02:00.499Z', null, $gettone);

    expect(array_column($finoAlSecondo->json('data'), 'sequence'))->toBe([$evento['sequence']])
        ->and($alMillisecondo->json('data'))->toBe([]);
});
