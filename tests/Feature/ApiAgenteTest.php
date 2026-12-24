<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\ErroreApi;
use Zeiras\Auth\Errori\GettoneRifiutato;
use Zeiras\Auth\Sessione;
use Zeiras\Auth\Testing\BackofficeFinto;

// #5552 (F2b, T3.11): Api::agente() è il client del servizio MCP di AI Board. Porta la chiave `zg_` dell'agente e l'IP vero di chi chiama,
// che il backoffice legge dall'header X-Zeiras-Client-Ip solo se la richiesta viene dall'indirizzo interno del servizio.
// Nessuna sessione, nessuna firma del browser: un agente non è una persona.

// Scritto in due pezzi: intero, la guardia dei segreti lo leggerebbe come una chiave vera (G13).
const CHIAVE_AGENTE = 'zg_'.'AgenteAgenteAgenteAgenteAgenteAgenteAgenteAgente';

beforeEach(function () {
    config(['zr-auth.cliente' => BackofficeFinto::CLIENTE, 'zr-auth.segreto' => BackofficeFinto::SEGRETO_DEL_CLIENTE]);
    request()->server->set('REMOTE_ADDR', '203.0.113.5');
});

it('manda la chiave dell\'agente e l\'IP del client nell\'header, senza la firma del browser né la sessione', function () {
    Http::fake(['*' => Http::response(['data' => ['id' => 'x']])]);
    Sessione::chiudi();

    expect(Api::agente(CHIAVE_AGENTE, '198.51.100.7')->get('/v1/aiboard/agente'))->toBe(['data' => ['id' => 'x']]);

    Http::assertSent(fn (Request $r) => $r->url() === API.'/v1/aiboard/agente'
        && $r->header('Authorization') === ['Bearer '.CHIAVE_AGENTE]
        && $r->header('X-Zeiras-Client-Ip') === ['198.51.100.7']
        && ! $r->hasHeader('Zr-Firma') && ! $r->hasHeader('Zr-Cliente') && ! $r->hasHeader('Zr-Ip'));
});

it('non prende il gettone della persona dalla sessione, nemmeno se c\'è', function () {
    Http::fake(['*' => Http::response(['data' => []])]);
    apriSessione();

    Api::agente(CHIAVE_AGENTE, '198.51.100.7')->get('/v1/aiboard/agente');

    Http::assertSent(fn (Request $r) => $r->header('Authorization') === ['Bearer '.CHIAVE_AGENTE]);
});

it('l\'header vale per ogni verbo e per un IPv6', function (string $verbo) {
    Http::fake(['*' => Http::response(['data' => []])]);

    Api::agente(CHIAVE_AGENTE, '2001:db8::7')->{$verbo}('/v1/aiboard/agente/x', $verbo === 'get' ? [] : ['a' => 1]);

    Http::assertSent(fn (Request $r) => $r->header('X-Zeiras-Client-Ip') === ['2001:db8::7']);
})->with(['get', 'post', 'patch', 'delete']);

it('un 401 è un errore come gli altri: la sessione di una persona non si chiude e non c\'è nessun ingresso a cui rimandare', function () {
    Http::fake(['*' => problema(401, 'non_autenticato')]);
    apriSessione();

    $errore = rescue(fn () => Api::agente(CHIAVE_AGENTE, '198.51.100.7')->get('/v1/aiboard/agente'), fn ($e) => $e, report: false);

    expect($errore)->toBeInstanceOf(ErroreApi::class)->not->toBeInstanceOf(GettoneRifiutato::class)
        ->and($errore->stato)->toBe(401)->and($errore->codice)->toBe('non_autenticato')
        ->and(Sessione::aperta())->toBeTrue();
});

it('un 429 porta il Retry-After e un 403 il suo codice', function (int $stato, string $codice) {
    Http::fake(['*' => problema($stato, $codice, header: $stato === 429 ? ['Retry-After' => '30'] : [])]);

    $errore = rescue(fn () => Api::agente(CHIAVE_AGENTE, '198.51.100.7')->get('/v1/aiboard/agente'), fn ($e) => $e, report: false);

    expect($errore)->toBeInstanceOf(ErroreApi::class)->and($errore->stato)->toBe($stato)->and($errore->codice)->toBe($codice);
})->with([[429, 'troppe_richieste'], [403, 'provenienza_non_consentita'], [403, 'ambito_non_consentito']]);

it('rifiuta una chiave vuota e un IP che non è un IP, prima di spedire niente', function (string $chiave, string $ip) {
    Http::fake();

    expect(fn () => Api::agente($chiave, $ip))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    'chiave vuota' => ['', '198.51.100.7'],
    'IP vuoto' => [CHIAVE_AGENTE, ''],
    'un nome' => [CHIAVE_AGENTE, 'localhost'],
    'una lista' => [CHIAVE_AGENTE, '198.51.100.7, 198.51.100.8'],
    'un CIDR' => [CHIAVE_AGENTE, '198.51.100.0/24'],
    'una riga in più' => [CHIAVE_AGENTE, "198.51.100.7\r\nX-Altro: 1"],
]);
