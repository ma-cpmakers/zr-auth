<?php

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Zeiras\Auth\Api;
use Zeiras\Auth\Testing\BackofficeFinto;

// #2212: dove e con che cosa si è entrati. Api::firmata manda `Zr-Agente` e `Zr-Luogo` sui POST /v1/accessi… e la firma diventa zr2; il finto la verifica come il backoffice,
// riduce browser e sistema, città e paese, e li dà in accessi.elenca. Mai un header di Cloudflare senza un proxy fidato.

const CHROME_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

beforeEach(function () {
    Carbon::setTestNow('2026-11-17 10:00:00');
    config(['zr-auth.cliente' => BackofficeFinto::CLIENTE, 'zr-auth.segreto' => BackofficeFinto::SEGRETO_DEL_CLIENTE]);
    request()->server->set('REMOTE_ADDR', '203.0.113.5');
    request()->headers->remove('User-Agent');
    request()->headers->remove('CF-IPCountry');
    request()->headers->remove('CF-IPCity');
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

afterEach(function () {
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
    request()->headers->remove('User-Agent');
    request()->headers->remove('CF-IPCountry');
    request()->headers->remove('CF-IPCity');
});

/** Il browser della persona: lo user-agent, e le intestazioni di Cloudflare se il proxy è fidato. */
function dalBrowser(?string $agente, ?string $paese = null, ?string $citta = null, bool $proxyFidato = true): void
{
    $agente === null ? request()->headers->remove('User-Agent') : request()->headers->set('User-Agent', $agente);
    $paese === null ? request()->headers->remove('CF-IPCountry') : request()->headers->set('CF-IPCountry', $paese);
    $citta === null ? request()->headers->remove('CF-IPCity') : request()->headers->set('CF-IPCity', $citta);
    Request::setTrustedProxies($proxyFidato ? ['203.0.113.5'] : [], Request::HEADER_X_FORWARDED_FOR);
}

function intestazioniDellUltima(): array
{
    return Http::recorded()->last()[0]->headers();
}

it('accessi.crea manda lo user-agent e il luogo, la firma è zr2 e il finto la riconosce: l\'elenco dice Chrome 120, macOS e la città (#2212)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    dalBrowser(CHROME_MAC, 'IT', 'San Giorgio a Cremano');

    $dati = Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]);
    $intestazioni = intestazioniDellUltima();
    $istante = Carbon::now()->timestamp;
    $luogo = 'IT;'.rawurlencode('San Giorgio a Cremano');

    expect($intestazioni['Zr-Agente'][0])->toBe(CHROME_MAC)
        ->and($intestazioni['Zr-Luogo'][0])->toBe($luogo)
        ->and($intestazioni['Zr-Firma'][0])->toBe(hash_hmac('sha256', "zr2\nfinto\n{$istante}\nPOST\n/v1/accessi\n203.0.113.5\n".CHROME_MAC."\n{$luogo}", BackofficeFinto::SEGRETO_DEL_CLIENTE));

    $elenco = alFinto('GET', '/v1/accessi', gettone: $dati['data']['gettone']['gettone']);

    expect($elenco->status())->toBe(200)
        ->and($elenco->json('data.0.dispositivo'))->toBe(['browser' => 'Chrome 120', 'sistema' => 'macOS'])
        ->and($elenco->json('data.0.luogo'))->toBe(['citta' => 'San Giorgio a Cremano', 'paese' => 'IT'])
        ->and($elenco->json('data.0.ultimo_uso_il'))->toBe('2026-11-17T10:00:00.000Z');
});

it('senza user-agent né luogo la firma resta zr1 e l\'accesso non ha né dispositivo né luogo (#2212, deve fallire se manda header vuoti)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    dalBrowser(null);

    $dati = Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]);
    $istante = Carbon::now()->timestamp;

    expect(intestazioniDellUltima())->not->toHaveKey('Zr-Agente')->not->toHaveKey('Zr-Luogo')
        ->and(intestazioniDellUltima()['Zr-Firma'][0])->toBe(hash_hmac('sha256', "zr1\nfinto\n{$istante}\nPOST\n/v1/accessi\n203.0.113.5", BackofficeFinto::SEGRETO_DEL_CLIENTE));

    $voce = alFinto('GET', '/v1/accessi', gettone: $dati['data']['gettone']['gettone'])->json('data.0');
    expect($voce['dispositivo'])->toBeNull()->and($voce['luogo'])->toBeNull();
});

it('le intestazioni di Cloudflare non si credono se la richiesta non viene da un proxy fidato (#2212, deve fallire se Zr-Luogo parte senza proxy fidato)', function () {
    BackofficeFinto::attiva()->persona('anna@example.com', PASSWORD);
    dalBrowser(CHROME_MAC, 'IT', 'Roma', proxyFidato: false);

    Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]);

    expect(intestazioniDellUltima())->toHaveKey('Zr-Agente')->not->toHaveKey('Zr-Luogo');
});

it('con ZR_AUTH_LUOGO_DA_CLOUDFLARE acceso il luogo parte anche senza trustProxies (il frontend che prende l\'IP da nginx), spento no (#2212, deve fallire se parte con l\'interruttore spento)', function (bool $acceso, bool $parte) {
    BackofficeFinto::attiva()->persona('anna@example.com', PASSWORD);
    config(['zr-auth.luogo_da_cloudflare' => $acceso]);
    dalBrowser(CHROME_MAC, 'IT', 'Roma', proxyFidato: false);

    Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]);

    $parte ? expect(intestazioniDellUltima()['Zr-Luogo'][0])->toBe('IT;Roma') : expect(intestazioniDellUltima())->not->toHaveKey('Zr-Luogo');
})->with([
    'acceso' => [true, true],
    'spento' => [false, false],
]);

it('il luogo: solo il paese se manca la città o non è un testo valido, nessun luogo per XX e T1 o per un paese che non è di due lettere (#2212)', function (?string $paese, ?string $citta, ?string $atteso) {
    BackofficeFinto::attiva()->persona('anna@example.com', PASSWORD);
    dalBrowser(null, $paese, $citta);

    Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]);

    $atteso === null
        ? expect(intestazioniDellUltima())->not->toHaveKey('Zr-Luogo')
        : expect(intestazioniDellUltima()['Zr-Luogo'][0])->toBe($atteso);
})->with([
    'paese e città' => ['FR', 'Orléans', 'FR;'.'Orl%C3%A9ans'],
    'solo il paese' => ['DE', null, 'DE'],
    'città troppo lunga' => ['DE', str_repeat('a', 101), 'DE'],
    'sconosciuto' => ['XX', 'Roma', null],
    'Tor' => ['T1', null, null],
    'minuscolo' => ['it', 'Roma', null],
    'tre lettere' => ['ITA', null, null],
]);

it('i header si mandano solo sui POST di /v1/accessi: le altre rotte senza gettone restano zr1 (#2212)', function () {
    BackofficeFinto::attiva();
    dalBrowser(CHROME_MAC, 'IT', 'Roma');

    Api::senzaGettone()->post('/v1/password/recupero', ['email' => 'anna@example.com']);

    expect(intestazioniDellUltima())->not->toHaveKey('Zr-Agente')->not->toHaveKey('Zr-Luogo');
});

it('il finto è fedele al backoffice: un header non coperto dalla firma, o tolto da una zr2, è 401 cliente_non_riconosciuto (#2212, deve fallire se il finto accetta un header in più)', function () {
    BackofficeFinto::attiva();
    $firma = fn (string $prima, string $agente = '', string $luogo = '') => hash_hmac('sha256', "{$prima}\nfinto\n".now()->timestamp."\nPOST\n/v1/accessi\n203.0.113.5".($prima === 'zr2' ? "\n{$agente}\n{$luogo}" : ''), BackofficeFinto::SEGRETO_DEL_CLIENTE);
    $base = ['Zr-Cliente' => 'finto', 'Zr-Ip' => '203.0.113.5', 'Zr-Istante' => (string) now()->timestamp];
    $casi = [
        'agente aggiunto a una zr1' => $base + ['Zr-Firma' => $firma('zr1'), 'Zr-Agente' => CHROME_MAC],
        'luogo aggiunto a una zr1' => $base + ['Zr-Firma' => $firma('zr1'), 'Zr-Luogo' => 'IT'],
        'agente tolto da una zr2' => $base + ['Zr-Firma' => $firma('zr2', CHROME_MAC, 'IT'), 'Zr-Luogo' => 'IT'],
        'agente cambiato' => $base + ['Zr-Firma' => $firma('zr2', CHROME_MAC), 'Zr-Agente' => 'Firefox/1'],
    ];

    foreach ($casi as $nome => $intestazioni) {
        $risposta = alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD], intestazioni: $intestazioni);
        expect($risposta->status())->toBe(401, $nome)->and($risposta->json('codice'))->toBe('cliente_non_riconosciuto');
    }

    // E una zr2 con un solo header, il secondo vuoto, torna.
    $ok = alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD], intestazioni: $base + ['Zr-Firma' => $firma('zr2', CHROME_MAC), 'Zr-Agente' => CHROME_MAC]);
    expect($ok->json('codice'))->not->toBe('cliente_non_riconosciuto');
});

it('lo user-agent troppo lungo o con caratteri di controllo non parte: l\'accesso riesce senza dispositivo (#2212)', function (string $agente) {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    dalBrowser($agente);

    $dati = Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD]);

    expect(intestazioniDellUltima())->not->toHaveKey('Zr-Agente')
        ->and(alFinto('GET', '/v1/accessi', gettone: $dati['data']['gettone']['gettone'])->json('data.0.dispositivo'))->toBeNull();
})->with([
    'più di 512 caratteri' => [str_repeat('x', 513)],
    'con un tab' => ["Chrome/120\tx"],
]);

it('ultimo_uso_il si muove al più una volta all\'ora (#2212, deve fallire se segue ogni chiamata)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $entrato = entraNelFinto('anna@example.com');
    $gettone = $entrato['gettone']['gettone'];

    $this->travel(30)->minutes();
    expect(alFinto('GET', '/v1/accessi', gettone: $gettone)->json('data.0.ultimo_uso_il'))->toBe('2026-11-17T10:00:00.000Z');

    $this->travel(40)->minutes();
    expect(alFinto('GET', '/v1/accessi', gettone: $gettone)->json('data.0.ultimo_uso_il'))->toBe('2026-11-17T11:10:00.000Z');
});
