<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\GettoneRifiutato;
use Zeiras\Auth\Sessione;

// #5652: «Esci» da un modulo deve chiudere la sessione in tutti i moduli. Due difese: (1) un secondo login nello stesso browser chiude
// l'accesso che la sessione sostituisce (le righe di uat+zr-ux-1 del 24/12: tre login con password, e il gettone di Bookings di A4 vivo
// dopo l'uscita dal CRM, che chiudeva A5); (2) ogni richiesta di pagina ricontrolla il gettone col backoffice, senza cache, e una pagina
// non si rende mai da una sessione il cui accesso è chiuso.

const ALTRO_ACCESSO = 'zr_'.'AltroAltroAltroAltroAltroAltroAltroAltroAltroAltro';

beforeEach(fn () => config(['zr-auth.rivalida' => true]));

/** I `data` di accessi.crea di un secondo login: un altro accesso, un altro gettone. */
function secondoAccesso(): array
{
    $dati = accesso();
    $dati['id'] = '01k6r2v8x4c7n3m9p5q1s6t2w9';
    $dati['gettone']['gettone'] = ALTRO_ACCESSO;

    return $dati;
}

it('un secondo login nella stessa sessione chiude l\'accesso di prima col suo gettone, e apre quello nuovo (S1, deve fallire se il primo resta vivo)', function () {
    Http::fake(['*' => Http::response('', 204)]);
    apriSessione(false);

    Sessione::apri(secondoAccesso());

    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === API.'/v1/accessi/corrente' && $r->hasHeader('Authorization', 'Bearer '.GETTONE_ACCESSO));
    Http::assertSentCount(1);
    expect(Sessione::accesso())->toBe('01k6r2v8x4c7n3m9p5q1s6t2w9');
});

it('un secondo login non fallisce se la chiusura dell\'accesso di prima non riesce (S2)', function () {
    Http::fake(['*' => problema(503, 'non_disponibile')]);
    apriSessione(false);

    Sessione::apri(secondoAccesso());

    expect(Sessione::aperta())->toBeTrue()->and(Sessione::accesso())->toBe('01k6r2v8x4c7n3m9p5q1s6t2w9');
});

it('il primo login di una sessione vuota e il rinnovo dello stesso accesso non chiamano il backoffice (S3)', function () {
    Http::fake(['*' => Http::response('', 204)]);

    Sessione::apri(accesso());
    Sessione::apri(accesso());

    Http::assertNothingSent();
});

it('una pagina con l\'accesso chiuso dal backoffice rimanda all\'ingresso e chiude la sessione, anche se non chiama mai /v1 (S4, deve fallire se la pagina si rende)', function () {
    Http::fake(['*' => problema(401, 'gettone_non_valido')]);
    apriSessione();

    $this->get('/pagina')->assertRedirect(INGRESSO);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === API.'/v1/accessi/corrente');
    expect(session()->has(Sessione::CHIAVE))->toBeFalse();
});

it('una visita di Inertia e una richiesta JSON con l\'accesso chiuso ricevono 409 e 401, come la guardia (S4)', function () {
    Http::fake(['*' => problema(401, 'gettone_non_valido')]);
    apriSessione();

    $this->get('/pagina', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', INGRESSO);

    apriSessione();
    $this->getJson('/pagina')->assertStatus(401)->assertJsonPath('ingresso', INGRESSO);
});

it('con l\'accesso vivo la pagina si rende, con una chiamata sola per richiesta e ogni volta, senza cache (S5)', function () {
    Http::fake(['*' => Http::response(['data' => ['id' => '01k6r2v8x4c7n3m9p5q1s6t2w8']], 200)]);
    apriSessione();

    $this->get('/pagina')->assertOk();
    $this->get('/pagina')->assertOk();

    Http::assertSentCount(2);
});

it('se il backoffice non risponde la pagina procede: non è una revoca (S6)', function () {
    Http::fake(['*' => problema(503, 'non_disponibile')]);
    apriSessione();

    $this->get('/pagina')->assertOk();

    expect(Sessione::aperta())->toBeTrue();
});

it('l\'ospite, il cliente e lo staff non si rivalidano: il loro gettone ristretto non legge accessi.corrente.mostra (S7)', function () {
    Http::fake(['*' => Http::response('', 500)]);
    $valore = 'zr_'.str_repeat('O', 48);
    Sessione::apriOspite(['id' => '01k6r2v8x4c7n3m9p5q1s6t2wa', 'gettone' => $valore, 'scade_il' => now()->addHours(2)->toJSON(), 'prenotazione_id' => '01k6r2v8x4c7n3m9p5q1s6t2wb']);

    $this->get('/pagina')->assertOk();

    Http::assertNothingSent();
});

it('con zr-auth.rivalida spento (le prove dei moduli) la pagina non chiama il backoffice (S8)', function () {
    config(['zr-auth.rivalida' => false]);
    Http::fake(['*' => problema(401, 'gettone_non_valido')]);
    apriSessione();

    $this->get('/pagina')->assertOk();

    Http::assertNothingSent();
});

it('ZR_AUTH_RIVALIDA: off e 0 spengono la rivalidazione, vuoto e assente la lasciano accesa (S9)', function () {
    $letta = function (?string $valore): bool {
        $valore === null ? putenv('ZR_AUTH_RIVALIDA') : putenv('ZR_AUTH_RIVALIDA='.$valore);

        return (require __DIR__.'/../../config/zr-auth.php')['rivalida'];
    };

    try {
        expect($letta('off'))->toBeFalse()
            ->and($letta('0'))->toBeFalse()
            ->and($letta(''))->toBeTrue()
            ->and($letta(null))->toBeTrue()
            ->and($letta('on'))->toBeTrue();
    } finally {
        putenv('ZR_AUTH_RIVALIDA');
    }
});

it('fuori da testing l\'interruttore è ignorato: la rivalidazione parte comunque e il log ne avvisa una volta (S10, zr-pm-ac 24/12)', function () {
    config(['zr-auth.rivalida' => false]);
    $this->app['env'] = 'production';
    Log::spy();
    Http::fake(['*' => problema(503, 'non_disponibile')]);
    apriSessione();

    $this->get('/pagina')->assertOk();
    $this->get('/pagina')->assertOk();

    Http::assertSentCount(2);
    Log::shouldHaveReceived('warning')->once();
});

it('il cliente e lo staff non si rivalidano, come l\'ospite (S3)', function (string $tipo) {
    Http::fake(['*' => problema(401, 'gettone_non_valido')]);
    apriSessione();
    session([Sessione::CHIAVE.'.'.$tipo => ['id' => 'x']]);

    $this->get('/pagina')->assertOk();

    Http::assertNothingSent();
})->with(['cliente', 'staff']);

it('un secondo login sopra una sessione di ospite, cliente o staff non chiude nessun accesso (S1)', function (string $tipo) {
    Http::fake(['*' => Http::response('', 204)]);
    apriSessione(false);
    session([Sessione::CHIAVE.'.'.$tipo => ['id' => 'x']]);

    Sessione::apri(secondoAccesso());

    Http::assertNothingSent();
})->with(['ospite', 'cliente', 'staff']);

it('un 403 (documenti da accettare) o un 429 non chiudono la sessione e non scrivono nel log; un 503 sì scrive (S11, zr-pm-ac 24/12)', function (int $stato, string $codice, bool $scrive) {
    Exceptions::fake();
    Http::fake(['*' => problema($stato, $codice)]);
    apriSessione();

    $this->get('/pagina')->assertOk();

    expect(Sessione::aperta())->toBeTrue();
    $scrive ? Exceptions::assertReported(RuntimeException::class) : Exceptions::assertNothingReported();
})->with([[403, 'accettazione_richiesta', false], [429, 'troppe_richieste', false], [503, 'non_disponibile', true]]);

it('la rivalidazione ha un tetto di tempo suo, e lo toglie a fine chiamata (S12)', function () {
    $visto = null;
    $prima = [config('zr-auth.timeout'), config('zr-auth.connessione')];
    Http::fake(['*' => function () use (&$visto) {
        $visto = [config('zr-auth.timeout'), config('zr-auth.connessione')];

        return problema(503, 'non_disponibile');
    }]);
    apriSessione();

    $this->get('/pagina')->assertOk();

    expect($visto)->toBe([1, 1])
        ->and([config('zr-auth.timeout'), config('zr-auth.connessione')])->toBe($prima);
});

it('fail-open: con il backoffice in timeout la pagina si rende, e la prima chiamata /v1 con un gettone revocato è 401 e chiude la sessione (S13, zr-pm-ac 24/12)', function () {
    Exceptions::fake();
    Http::fake([
        '*/v1/accessi/corrente' => fn () => throw new ConnectionException('timeout'),
        '*' => problema(401, 'gettone_non_valido'),
    ]);
    apriSessione();

    $this->get('/pagina')->assertOk();

    expect(fn () => Api::persona()->get('/v1/workspace'))->toThrow(GettoneRifiutato::class);
});
