<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\BackofficeNonRisponde;
use Zeiras\Auth\Errori\ErroreApi;

// #4552: da una scrittura si leggono lo stato, l'ETag e l'Annullamento, e gli header partono anche su delete.

it('scrivi manda verbo, corpo e header, e torna stato, etag, annullamento e corpo', function (string $verbo) {
    Http::fake(['*' => Http::response(['data' => ['id' => 'r1']], 200, ['ETag' => '"p1.4"', 'Annullamento' => '01JAB3CDEFGHJKMNPQRSTVWXYZ'])]);
    apriSessione();

    expect(Api::workspace()->scrivi($verbo, '/v1/project/progetti/p1/righe/r1', ['nome' => 'Scavo'], ['If-Match' => '"p1.3"']))
        ->toBe(['stato' => 200, 'etag' => '"p1.4"', 'annullamento' => '01JAB3CDEFGHJKMNPQRSTVWXYZ', 'corpo' => ['data' => ['id' => 'r1']]]);

    Http::assertSent(fn (Request $r) => $r->method() === strtoupper($verbo)
        && $r->header('If-Match') === ['"p1.3"']
        && $r->data() === ['nome' => 'Scavo']);
})->with(['post', 'patch']);

it('un delete manda If-Match senza corpo, e di un 204 si leggono etag e annullamento', function () {
    Http::fake(['*' => Http::response('', 204, ['ETag' => '"p1.5"'])]);
    apriSessione();

    expect(Api::workspace()->scrivi('delete', '/v1/project/progetti/p1/righe/r1', header: ['If-Match' => '"p1.4"']))
        ->toBe(['stato' => 204, 'etag' => '"p1.5"', 'annullamento' => null, 'corpo' => null]);

    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->header('If-Match') === ['"p1.4"'] && $r->body() === '');
});

it('un ETag o un Annullamento di forma strana non passano a chi chiama', function () {
    Http::fake(['*' => Http::response(['data' => []], 201, ['ETag' => 'senza-virgolette', 'Annullamento' => 'a b/<c>'])]);
    apriSessione();

    expect(Api::workspace()->scrivi('post', '/v1/project/progetti'))
        ->toBe(['stato' => 201, 'etag' => null, 'annullamento' => null, 'corpo' => ['data' => []]]);
});

it('gli errori sono quelli di ogni chiamata: 412 ErroreApi, 200 senza JSON BackofficeNonRisponde', function () {
    Http::fakeSequence()
        ->push(['codice' => 'precondizione_fallita', 'title' => 't', 'detail' => 'd', 'status' => 412], 412, ['Content-Type' => 'application/problem+json'])
        ->push('<html>', 200);
    apriSessione();

    $errore = null;
    try {
        Api::workspace()->scrivi('patch', '/v1/project/progetti/p1/righe/r1', ['nome' => 'x'], ['If-Match' => '"p1.1"']);
    } catch (ErroreApi $e) {
        $errore = $e;
    }

    expect($errore?->codice)->toBe('precondizione_fallita')
        ->and(fn () => Api::workspace()->scrivi('patch', '/v1/project/progetti/p1/righe/r1'))->toThrow(BackofficeNonRisponde::class);
});

it('non parte un verbo che non scrive, né un delete con un corpo', function (string $verbo, array $corpo) {
    Http::fake();
    apriSessione();

    expect(fn () => Api::workspace()->scrivi($verbo, '/v1/io', $corpo))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    'get' => ['get', []],
    'put' => ['put', []],
    'maiuscolo' => ['DELETE', []],
    'delete con corpo' => ['delete', ['a' => 1]],
]);

// #4548: una ricerca è un POST col termine nel corpo, e limite e cursore stanno nella query.
it('post manda la query accanto al corpo: così si leggono le pagine di una ricerca', function () {
    Http::fake(['*' => Http::response(['data' => [], 'successivo' => null])]);
    apriSessione();

    Api::workspace()->post('/v1/project/progetti/ricerca', ['q' => 'sito'], query: ['limite' => 100, 'cursore' => 'a b+c']);

    Http::assertSent(function (Request $r) {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

        return $r->method() === 'POST' && $query === ['limite' => '100', 'cursore' => 'a b+c'] && $r->data() === ['q' => 'sito']
            && str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/v1/project/progetti/ricerca');
    });
});

it('post senza query non aggiunge niente all\'indirizzo', function () {
    Http::fake(['*' => Http::response(['data' => []])]);
    apriSessione();

    Api::workspace()->post('/v1/crm/persone/ricerca', ['q' => 'x']);

    Http::assertSent(fn (Request $r) => ! str_contains($r->url(), '?'));
});
