<?php

// I testi degli errori di /v1, per codice: `title` è quello del catalogo (openapi/v1.yaml, x-catalogo-errori) e un
// test lo confronta; `detail` è il testo dell'occorrenza. Mai il messaggio di un'eccezione: un 500 non lo mostra.

return [
    'richiesta_non_valida' => [
        'title' => 'Richiesta non valida',
        'detail' => 'La richiesta è malformata: controlla metodo, percorso, header e corpo.',
    ],
    'gettone_assente' => [
        'title' => 'Gettone assente',
        'detail' => "La richiesta non porta un gettone: mandalo nell'header Authorization, come Bearer.",
    ],
    'gettone_non_valido' => [
        'title' => 'Gettone non valido',
        'detail' => 'Il gettone della richiesta non vale.',
    ],
    'cliente_non_riconosciuto' => [
        'title' => 'Client non riconosciuto',
        'detail' => "Il client che ha firmato la richiesta non si riconosce: controlla il nome, il segreto e l'ora del server, e firma di nuovo.",
    ],
    'permesso_negato' => [
        'title' => 'Permesso negato',
        'detail' => 'Il gettone non permette questa operazione.',
    ],
    'gettone_senza_workspace' => [
        'title' => 'Gettone senza workspace',
        'detail' => 'Questo metodo lavora sui dati di un workspace, e il gettone non è di un workspace: chiedi il gettone del workspace.',
    ],
    'gettone_con_workspace' => [
        'title' => 'Gettone con workspace',
        'detail' => "Questo metodo vuole il gettone dell'accesso, senza workspace, e il gettone è di un workspace: ripeti la richiesta col gettone dell'accesso.",
    ],
    'registrazione_non_aperta' => [
        'title' => 'Registrazione non aperta',
        'detail' => 'La registrazione di Zeiras non è ancora aperta a tutti, e questa email non è fra quelle che si possono registrare.',
    ],
    'email_non_verificata' => [
        'title' => 'Email non verificata',
        'detail' => "Prima serve l'email verificata: verificala col codice arrivato per posta, poi ripeti la richiesta.",
    ],
    'app_non_attiva' => [
        'title' => 'App non attiva',
        'detail' => "Questo metodo è di un'app che non è attiva nel workspace del gettone: se è disponibile, la attiva un proprietario o un amministratore.",
    ],
    'modulo_non_concesso' => [
        'title' => 'Modulo non concesso',
        'detail' => 'Questo metodo è di un modulo che non ti è stato concesso in questo workspace: lo concede un proprietario o un amministratore.',
    ],
    'percorso_inesistente' => [
        'title' => 'Percorso inesistente',
        'detail' => 'Il percorso non è quello di nessun metodo di /v1.',
    ],
    'non_trovato' => [
        'title' => 'Risorsa non trovata',
        'detail' => 'La risorsa indicata nel percorso non esiste o non si può vedere col gettone.',
    ],
    'foto_assente' => [
        'title' => 'Foto assente',
        'detail' => 'La persona non ha una foto: caricala con `io.foto.modifica`. Niente è cambiato.',
    ],
    'metodo_non_ammesso' => [
        'title' => 'Metodo non ammesso',
        'detail' => "Il percorso non accetta questo metodo HTTP: quelli ammessi sono nell'header Allow.",
    ],
    'verifica_non_riuscita' => [
        'title' => 'Verifica non riuscita',
        'detail' => "Il codice non verifica la richiesta: per l'email controlla il codice, l'email e la password, o chiedi un codice nuovo; per la password controlla il codice e l'email, o chiedi un codice nuovo; per l'ingresso in un'app riparti dall'accesso; per un invito controlla il codice e usa l'email a cui è arrivato, o chiedine uno nuovo a chi ti ha invitato.",
        'varianti' => [
            'email' => 'Il codice non verifica l\'email: controlla il codice, l\'email e la password, o chiedi un codice nuovo.',
            'password' => 'Il codice non reimposta la password: controlla il codice e l\'email, o chiedi un codice nuovo.',
            'ingresso' => 'L\'ingresso nell\'app non riesce: il codice non vale più, riparti dall\'accesso.',
            'invito' => 'L\'invito non vale: controlla il codice e usa l\'email a cui è arrivato, o chiedine uno nuovo a chi ti ha invitato.',
            'registrazione' => 'L\'invito non vale per questa email: controlla il codice e usa l\'email a cui è arrivato, o chiedine uno nuovo.',
            'link' => 'Il link non vale: controlla di averlo copiato intero, o chiedine uno nuovo a chi ti ha invitato.',
            'provider' => 'L\'accesso con il provider non riesce: riparti dal bottone del provider.',
        ],
    ],
    'email_del_provider_non_verificata' => [
        'title' => 'Email non verificata dal provider',
        'detail' => 'Il provider di accesso non garantisce che questa email sia verificata: verificala presso il provider, o accedi con un altro metodo.',
    ],
    'turnstile_non_valido' => [
        'title' => 'Controllo Turnstile non superato',
        'detail' => 'Il controllo Turnstile non è superato: fallo rifare alla persona e riprova con la risposta nuova.',
    ],
    'sfida_non_valida' => [
        'title' => 'Sfida non superata',
        'detail' => 'La risposta alla sfida non è giusta: mostra la domanda alla persona e riprova con la stessa sfida, o chiedine una nuova. Dopo tre risposte sbagliate la sfida non vale più.',
    ],
    'sfida_scaduta' => [
        'title' => 'Sfida scaduta',
        'detail' => 'La sfida è scaduta, è già stata usata o non esiste: chiedine una nuova con sfide.crea e riprova.',
    ],
    'richiesta_in_corso' => [
        'title' => 'Richiesta in corso',
        'detail' => 'Una richiesta con la stessa Idempotency-Key è ancora in corso: aspetta qualche secondo e ripetila uguale.',
    ],
    'app_in_arrivo' => [
        'title' => 'App in arrivo',
        'detail' => 'Questa app non si può ancora attivare né disattivare: solo alcune delle app sono disponibili.',
    ],
    'riga_derivata' => [
        'title' => 'Riga derivata',
        'detail' => 'La riga viene dalle nomine o dalle risorse del progetto: nome e ruolo si cambiano là, e la riga non si elimina. Si scrivono i soli campi propri. Il metodo non ha scritto niente.',
    ],
    'decisione_automatica' => [
        'title' => 'Decisione automatica',
        'detail' => 'La decisione l’ha scritta il server insieme a ciò che l’ha causata: non si cambia e non si elimina. Il metodo non ha scritto niente.',
    ],
    'stima_mancante' => [
        'title' => 'Manca la stima',
        'detail' => 'Una voce è «pronta» solo quando ha i punti. Scrivi i punti, anche nella stessa richiesta, e ripeti.',
    ],
    'voce_non_divisibile' => [
        'title' => 'Voce non divisibile',
        'detail' => 'Si dividono in due solo una storia o un bug del Product Backlog, di primo livello, da 3 punti in su.',
    ],
    'obiettivo_mancante' => [
        'title' => 'Manca lo Sprint Goal',
        'detail' => 'Con la regola accesa lo Sprint non si avvia senza obiettivo: scrivilo con `project.progetti.sprint.modifica` e ripeti.',
    ],
    'retrospettiva_non_ammessa' => [
        'title' => 'Retrospettiva non ammessa',
        'detail' => 'Una Sprint Retrospective si apre e si scrive su uno Sprint attivo o chiuso: di uno pianificato o annullato no. Il metodo non ha scritto niente.',
    ],
    'revisione_non_ammessa' => [
        'title' => 'Niente Sprint Review',
        'detail' => 'La Sprint Review è di uno Sprint attivo o chiuso: di uno pianificato o annullato non c’è. Il metodo non ha scritto niente.',
    ],
    'sprint_vuoto' => [
        'title' => 'Sprint vuoto',
        'detail' => 'Uno Sprint si avvia con almeno una voce: portane una con `project.progetti.voci.spostamenti.crea` e ripeti.',
    ],
    'dod_mancante' => [
        'title' => 'Definition of Done non rispettata',
        'detail' => 'Una voce entra in «fatto» solo con tutti i criteri della Definition of Done spuntati: mandali in `dod_spuntati`, anche nella stessa richiesta. Il metodo non ha scritto niente.',
    ],
    'voce_finita' => [
        'title' => 'Voce finita',
        'detail' => 'Una voce «fatto» non si ristima e non passa a un tipo senza punti: prima rimettila in un altro stato. Il metodo non ha scritto niente.',
    ],
    'rilascio_uscito' => [
        'title' => 'Rilascio già uscito',
        'detail' => 'Un rilascio uscito non cambia data e non riceve voci: nome e note si cambiano ancora. Il metodo non ha scritto niente.',
    ],
    'voce_rilasciata' => [
        'title' => 'Voce rilasciata',
        'detail' => 'Una voce di un rilascio uscito resta «fatto» e nel suo rilascio: non cambia rilascio, non esce da «fatto», non rientra dalla Review, non esce dallo Sprint e non si elimina. Il metodo non ha scritto niente.',
    ],
    'senza_voci' => [
        'title' => 'Rilascio senza voci',
        'detail' => 'Un rilascio esce con almeno una voce: collegane una con `project.progetti.voci.modifica` e ripeti.',
    ],
    'voci_non_finite' => [
        'title' => 'Voci non finite',
        'detail' => 'Un rilascio esce solo con tutte le voci in «fatto»: finiscile o scollegale e ripeti. Il metodo non ha scritto niente.',
    ],
    'carte_scoperte' => [
        'title' => 'Carte già scoperte',
        'detail' => 'Le carte di questo giro sono scoperte: il voto non si cambia più. Il metodo non ha scritto niente.',
    ],
    'carte_coperte' => [
        'title' => 'Carte coperte',
        'detail' => 'Il passo vuole le carte scoperte: scoprile prima. Il metodo non ha scritto niente.',
    ],
    'nessun_voto' => [
        'title' => 'Nessun voto',
        'detail' => 'In questo giro non ha votato nessuno: non c’è niente da scoprire.',
    ],
    'voto_gia_aperto' => [
        'title' => 'Voto già aperto',
        'detail' => 'Su questa voce c’è già un voto aperto: usa quello, o chiudilo prima.',
    ],
    'voce_non_stimabile' => [
        'title' => 'Voce non stimabile',
        'detail' => 'Si vota la stima solo di una Storia o di un Bug che non è una sottoattività.',
    ],
    'responsabilita_richiesta' => [
        'title' => 'Serve una responsabilità',
        'detail' => 'Questa azione la fa solo chi ha una responsabilità precisa nel progetto Scrum: `responsabilita` dice quali, ne basta una. Il metodo non ha scritto niente.',
    ],
    'nomina_esistente' => [
        'title' => 'Nomina esistente',
        'detail' => 'La funzione è già occupata, o chi nomini l’ha già: `nomina_id` dice quale nomina. Per sostituire il titolare di una funzione unica ripeti con `sostituisci` a true. Il metodo non ha scritto niente.',
    ],
    'responsabile_non_eliminabile' => [
        'title' => 'Responsabile non eliminabile',
        'detail' => 'Il responsabile del progetto non si elimina, si sostituisce: il project manager responsabile (né la sua nomina né la sua risorsa) e, in un progetto Scrum, il Product Owner. Per cambiarlo, nominane un altro con `sostituisci` a true. Il metodo non ha scritto niente.',
    ],
    'risorsa_esistente' => [
        'title' => 'Risorsa esistente',
        'detail' => 'Questa persona è già fra le risorse del progetto: `risorsa_id` dice quale risorsa. Il metodo non ha scritto niente.',
    ],
    'risorsa_usata' => [
        'title' => 'Risorsa usata',
        'detail' => 'La risorsa è già usata nel piano, e il suo tipo non si cambia più. Il metodo non ha scritto niente.',
    ],
    'parte_del_progetto' => [
        'title' => 'Parte del progetto',
        'detail' => 'Un blocco del progetto si compone dai dati: testo e indicazione non si scrivono. Il metodo non ha scritto niente.',
    ],
    'parte_di_base' => [
        'title' => 'Parte di base',
        'detail' => 'La parte viene dal modello e non si elimina: si toglie con tolta a true. Il metodo non ha scritto niente.',
    ],
    'cartella_non_vuota' => [
        'title' => 'Cartella non vuota',
        'detail' => 'Questa cartella ha ancora delle board o dei progetti, e così non si elimina e non va nel cestino: spostali in un’altra cartella o toglili. Il metodo non ha scritto niente.',
    ],
    'settore_con_board' => [
        'title' => 'Settore con board',
        'detail' => 'Questa cartella ha ancora delle board attive o chiuse, e il suo settore non si cambia da edilizia a digitale né si toglie: non ripetere la richiesta uguale.',
    ],
    'board_senza_metodo' => [
        'title' => 'Board senza il metodo giusto',
        'detail' => 'Questa board non ha il metodo che serve a questa operazione (la pianificazione e il flusso sono di una board scrumban, gli sprint di una board scrum): cambia il metodo della board con board.board.metodo.modifica. Non ripetere la richiesta uguale.',
    ],
    'metodo_waterfall_fisso' => [
        'title' => 'Metodo waterfall fisso',
        'detail' => 'Il metodo waterfall si sceglie solo quando la board nasce: una board waterfall non passa a un altro metodo, e una board di un altro metodo non diventa waterfall. Non ripetere la richiesta uguale.',
    ],
    'sprint_attivo' => [
        'title' => 'Sprint attivo',
        'detail' => "Questa board ha uno sprint attivo, e finché c'è non si avvia un altro sprint né se ne cambiano l'inizio e la durata: chiudi prima lo sprint attivo con board.sprint.chiusura.crea. Non ripetere la richiesta uguale.",
    ],
    'sprint_chiuso' => [
        'title' => 'Sprint chiuso',
        'detail' => 'Questo sprint è chiuso e non cambia più: non ripetere la richiesta. Gli sprint della board li dà board.sprint.elenca.',
    ],
    'sprint_non_pianificato' => [
        'title' => 'Sprint non pianificato',
        'detail' => 'Si avvia solo uno sprint pianificato, e questo è già attivo o chiuso: non ripetere la richiesta uguale.',
    ],
    'sprint_non_attivo' => [
        'title' => 'Sprint non attivo',
        'detail' => 'Si chiude solo uno sprint attivo, e questo è ancora pianificato o già chiuso: non ripetere la richiesta uguale.',
    ],
    'ruolo_gia_assegnato' => [
        'title' => 'Ruolo già assegnato',
        'detail' => 'In questa board un\'altra lista, non archiviata, ha già questo ruolo: togli prima il ruolo a quella, o archiviala. Non ripetere la richiesta uguale.',
    ],
    'nessuna_pianificazione' => [
        'title' => 'Niente da pianificare',
        'detail' => 'Non c\'è niente da portare nelle pronte: la board non ha una lista `backlog` e una `pronte` (col ruolo, non archiviate), oppure la soglia delle pronte è 0, oppure le pronte hanno già le schede della soglia, oppure il backlog non ha schede aperte. Non ripetere la richiesta uguale.',
    ],
    'intervento_scaduto' => [
        'title' => 'Intervento non più correggibile',
        'detail' => 'Il testo di un intervento si corregge per 5 minuti dalla sua creazione: questo è più vecchio. Non ripetere la richiesta uguale: scrivi un nuovo messaggio con `assistenti.conversazioni.messaggi.crea`.',
    ],
    'sprint_non_chiuso' => [
        'title' => 'Sprint non chiuso',
        'detail' => 'Questa richiesta riguarda uno sprint chiuso (la retrospettiva, le schede non completate): questo è ancora pianificato o attivo. Chiudilo con `board.sprint.chiusura.crea` e poi ripeti la richiesta.',
    ],
    'eccezione_esistente' => [
        'title' => 'Eccezione già presente',
        'detail' => 'Questa occorrenza del blocco ha già la sua eccezione, una sola: toglila con `bookings.blocchi.eccezioni.elimina` e ripeti con la nuova. Non ripetere la richiesta uguale.',
    ],
    'movimento_importato' => [
        'title' => 'Movimento caricato da un estratto',
        'detail' => 'Questo movimento viene da un estratto caricato e non si toglie da solo: per toglierlo annulla il caricamento con `flow.conti.importazioni.annullamento.crea`. Non ripetere la richiesta uguale.',
    ],
    'retrospettiva_esistente' => [
        'title' => 'Retrospettiva già aperta',
        'detail' => 'Questo sprint ha già la sua retrospettiva, una sola: quella di una board è in `retrospettiva_board_id` dello sprint, di Project si legge con `project.progetti.sprint.retrospettiva.mostra`. Non ripetere la richiesta.',
    ],
    'voto_gia_dato' => [
        'title' => 'Voto già dato',
        'detail' => 'Hai già votato questa scheda: un voto per persona e scheda. Per cambiare idea toglilo: con `board.schede.voti.elimina` su una board, con `project.progetti.sprint.retrospettiva.schede.voti.elimina` in una Sprint Retrospective di Project. Non ripetere la richiesta uguale.',
    ],
    'scheda_non_di_retrospettiva' => [
        'title' => 'Scheda non di una retrospettiva',
        'detail' => 'Si vota solo una scheda di una board nata da `board.sprint.retrospettiva.crea`: questa è di un\'altra board. Non ripetere la richiesta.',
    ],
    'proprietario_intoccabile' => [
        'title' => 'Il proprietario non si tocca',
        'detail' => 'Il proprietario del workspace è uno solo e nessun metodo lo toglie né ne cambia il ruolo: non ripetere la richiesta.',
    ],
    'gia_membro' => [
        'title' => 'Già membro',
        'detail' => 'La persona è già membro di questo workspace: non ripetere la richiesta. La trovi fra i membri del workspace.',
    ],
    'invito_esistente' => [
        'title' => 'Invito già inviato',
        'detail' => 'Questa email ha già un invito vivo in questo workspace: aspetta che scada, o revocalo dagli inviti in attesa e inviane uno nuovo.',
    ],
    'posizione_cambiata' => [
        'title' => 'Posizione cambiata',
        'detail' => "L'elemento dato come ancora (una scheda, una fase, una trattativa) non è più dove la richiesta pensava: rileggi la lista e ripeti lo spostamento.",
    ],
    'scheda_archiviata' => [
        'title' => 'Scheda archiviata',
        'detail' => 'Questa scheda è archiviata: ripristinala prima di cambiarla.',
    ],
    'todo_archiviato' => [
        'title' => 'To-do archiviato',
        'detail' => 'Questo to-do è archiviato: ripristinalo prima di cambiarlo.',
    ],
    'lista_archiviata' => [
        'title' => 'Lista archiviata',
        'detail' => 'Questa lista è archiviata: ripristinala prima di cambiarla o di cambiare le sue schede.',
    ],
    'progetto_archiviato' => [
        'title' => 'Progetto archiviato',
        'detail' => 'Questo progetto è archiviato: ripristinalo prima di cambiarlo o di cambiare il suo team e le sue fasi.',
    ],
    'team_esistente' => [
        'title' => 'Team già presente',
        'detail' => 'Il progetto ha già un team attivo: un progetto ha un team solo. Archivia prima quello attivo. Non ripetere la richiesta.',
    ],
    'lista_non_trasferibile' => [
        'title' => 'Lista non trasferibile',
        'detail' => "La lista delle azioni di una retrospettiva resta nella sua board: non si porta in un'altra. Non ripetere la richiesta.",
    ],
    'modificato_dopo' => [
        'title' => 'Modificato dopo',
        'detail' => 'Ciò che l\'Annulla rimetterebbe è cambiato dopo: non ha toccato niente. Rileggi lo stato attuale prima di decidere.',
    ],
    'non_annullabile' => [
        'title' => 'Niente da annullare',
        'detail' => "Le azioni di questa riga non si annullano: un commento resta dov'è. Non ripetere la richiesta.",
    ],
    'board_chiusa' => [
        'title' => 'Board non attiva',
        'detail' => 'Questa board è chiusa o nel cestino: riportala allo stato attivo prima di cambiare le sue liste, le sue schede o le sue etichette.',
    ],
    'limite_raggiunto' => [
        'title' => 'Limite raggiunto',
        'detail' => 'La risorsa ha già il massimo consentito per questo limite. Libera un posto e ripeti: il valore del tetto è in `limite`, quando la risposta lo porta.',
        // #3958: il detail di ogni limite, con :tetto al posto del numero (App\Http\Problemi\Limite).
        'varianti' => [
            'board_attive' => 'Il workspace ha già il massimo di :tetto board attive. Chiudi una board o mandala nel cestino e ripeti.',
            'board_totali' => 'Il workspace ha già il massimo di :tetto board tra attive e chiuse. Manda una board nel cestino e ripeti.',
            'board_con_cestino' => 'Il workspace ha già il massimo di :tetto board in tutto, contando quelle nel cestino. Aspetta che una board del cestino passi all\'archivio e ripeti.',
            'cartelle_per_workspace' => 'Il workspace ha già il massimo di :tetto cartelle. Archivia una cartella e ripeti.',
            'progetti_per_workspace' => 'Il workspace ha già il massimo di :tetto progetti. Elimina un progetto e ripeti.',
            'nomine_per_progetto' => 'Il progetto ha già il massimo di :tetto nomine. Elimina una nomina e ripeti.',
            'criteri_della_dod' => 'La Definition of Done ha già il massimo di :tetto criteri. Eliminane uno e ripeti.',
            'schede_per_retrospettiva' => 'La retrospettiva ha già il massimo di :tetto contributi. Eliminane uno e ripeti.',
            'sprint_pianificati_per_progetto' => 'Lo Sprint pianificato c’è già: ce n’è al più :tetto. Avvialo prima di prepararne un altro.',
            'sprint_per_progetto' => 'Il progetto ha già il massimo di :tetto Sprint, annullati compresi.',
            'giri_per_voto' => 'Il voto ha già il massimo di :tetto giri. Fissa la stima, o chiudi il voto e riaprilo.',
            'rilasci_per_progetto' => 'Il progetto ha già il massimo di :tetto rilasci. Non si eliminano: tienili per la cronologia.',
            'voci_per_sprint_di_scrum' => 'Uno Sprint ha al più :tetto voci di primo livello. Togline una e ripeti.',
            'voci_per_progetto' => 'Il progetto ha già il massimo di :tetto voci. Eliminane una e ripeti.',
            'criteri_per_voce' => 'La voce ha già il massimo di :tetto criteri. Eliminane uno e ripeti.',
            'risorse_per_progetto' => 'Il progetto ha già il massimo di :tetto risorse. Elimina una risorsa e ripeti.',
            'parti_per_documento' => 'Il documento ha già il massimo di :tetto parti. Elimina una parte aggiunta e ripeti.',
            'versioni_per_documento' => 'Il documento ha già il massimo di :tetto versioni: non se ne apre una nuova.',
            'parti_per_modello_di_documento' => 'Il modello ha già il massimo di :tetto parti. Elimina una parte aggiunta e ripeti.',
            'righe_per_progetto' => 'Il piano ha già il massimo di :tetto righe. Elimina una riga e ripeti.',
            'richieste_di_modifica_per_progetto' => 'Il progetto ha già il massimo di :tetto richieste di modifica. Non se ne possono mandare altre.',
            'righe_per_registro' => 'Il registro ha già il massimo di :tetto righe. Elimina una riga e ripeti.',
            'decisioni_per_gate' => 'Il gate ha già il massimo di :tetto decisioni che non lo approvano: si può solo approvarlo.',
            'parti_dei_prodotti_per_progetto' => 'I prodotti del progetto hanno già il massimo di :tetto parti. Togli una parte e ripeti.',
            'righe_per_tabella_del_metodo' => 'La tabella ha già il massimo di :tetto righe. Elimina una riga e ripeti.',
            'predecessori_per_riga' => 'Una riga ha al più :tetto predecessori. Togline qualcuno e ripeti.',
            'assegnazioni_per_riga' => "Un'attività ha già il massimo di :tetto assegnazioni. Togline una e ripeti.",
            'promemoria_per_riga' => 'Su questa riga hai già :tetto promemoria, il massimo. Togline uno e ripeti.',
            'collegamenti_crm_per_riga' => 'Questa riga ha già il massimo di :tetto collegamenti a record del CRM. Togline uno e ripeti.',
            'collegamenti_crm_per_voce' => 'Questa voce ha già il massimo di :tetto collegamenti a record del CRM. Togline uno e ripeti.',
            'liste_per_board' => 'Questa board ha già il massimo di :tetto liste. Archivia una lista e ripeti.',
            'schede_per_lista' => 'Questa lista ha già il massimo di :tetto schede. Archivia o sposta una scheda e ripeti.',
            'schede_per_copia_board' => 'Questa board ha più di :tetto schede non archiviate e non si copia in un colpo solo. Archivia alcune schede e ripeti.',
            'schede_per_sprint' => 'Questo sprint ha già il massimo di :tetto schede. Archivia o sposta una scheda e ripeti.',
            'etichette_per_board' => 'Questa board ha già il massimo di :tetto etichette. Togli un\'etichetta e ripeti.',
            'etichette_per_scheda' => 'Questa scheda ha già il massimo di :tetto etichette. Togli un\'etichetta dalla scheda e ripeti.',
            'voci_checklist_per_scheda' => 'La checklist di questa scheda ha già il massimo di :tetto voci. Elimina una voce e ripeti.',
            'attese_in_uscita_per_scheda' => 'Questa scheda aspetta già il massimo di :tetto schede, contando anche quelle completate o archiviate. Togli un\'attesa e ripeti.',
            'attese_in_entrata_per_scheda' => 'Questa scheda è già aspettata dal massimo di :tetto schede, contando anche quelle completate o archiviate. Togli un\'attesa e ripeti.',
            'collegamenti_crm_per_scheda' => 'Questa scheda ha già il massimo di :tetto collegamenti a record del CRM. Togline uno e ripeti.',
            'viste_per_board' => 'Questa board ha già il massimo di :tetto viste di questo ambito (`ambito` dice quale: personali per persona, condivise per board). Elimina una vista e ripeti.',
            'viste_per_pagina' => 'Questa pagina ha già il massimo di :tetto viste di questo ambito (`ambito` dice quale: personali per persona, condivise per pagina). Elimina una vista e ripeti.',
            'sprint_pianificati_per_board' => 'Questa board ha già il massimo di :tetto sprint pianificato: avvialo o eliminalo prima di pianificarne un altro.',
            'todo_aperti_per_lista' => 'Questa lista di to-do ha già il massimo di :tetto to-do aperti. Completa o archivia un to-do, o usa un\'altra lista, e ripeti.',
            'todo_liste_personali_per_persona' => 'Hai già il massimo di :tetto liste di to-do personali. Archivia una lista e ripeti.',
            'todo_collegamenti_crm_per_ruolo' => 'Questo to-do ha già il massimo di :tetto collegamenti del CRM con questo ruolo (`con_chi` ne ha 20, `dove` uno). Togli un collegamento e ripeti.',
            'membri_per_workspace' => 'Il workspace ha già il massimo di :tetto membri (con gli inviti vivi). Revoca un invito o togli un membro e ripeti.',
            'membri_per_workspace_accettando' => 'Il workspace ha già il massimo di :tetto membri: non c\'è posto per te. Chiedi a chi lo gestisce di fare spazio e riprova.',
            'reinvii_per_invito' => 'Questo invito è già stato rimandato il massimo di :tetto volte. Revocalo e mandane uno nuovo.',
            'moduli_interesse_per_persona' => 'Hai già il massimo di :tetto richieste di interesse per i moduli. Aspetta una risposta e ripeti.',
            'aperture_per_calendario' => 'Questo calendario ha già il massimo di :tetto aperture. Elimina un\'apertura e ripeti.',
            'blocchi_per_pagina' => 'Questa pagina ha già il massimo di :tetto blocchi (una serie conta come uno). Elimina un blocco e ripeti.',
            'blocchi_per_docente' => 'Hai già il massimo di :tetto blocchi personali in questa pagina (una serie conta come uno). Elimina un blocco e ripeti.',
            'calendari_per_pagina' => 'Questa pagina ha già il massimo di :tetto calendari. Elimina un calendario e ripeti.',
            'inviti_calendario_24h_per_membro' => 'Hai già invitato il massimo di :tetto destinatari nelle ultime 24 ore (`restano` dice quanti te ne restano). Aspetta e ripeti con meno destinatari.',
            'lista_attesa_per_slot' => 'La lista d\'attesa di questo orario ha già il massimo di :tetto persone. Scegli un altro orario.',
            'lista_attesa_per_persona' => 'Sei già in lista d\'attesa per il massimo di :tetto orari. Esci da una lista e ripeti.',
            'versioni_termini_per_pagina' => 'Questa pagina ha già il massimo di :tetto versioni dei Termini. Non se ne possono scrivere altre.',
            'persone_per_struttura' => 'Questa struttura ha già il massimo di :tetto persone. Togli una persona e ripeti.',
            'rimandi_per_persona' => 'Hai già il massimo di :tetto rimandi attivi in questo workspace. Aspetta che uno scada e ripeti.',
            'vetrine_per_pagina' => 'Questa pagina ha già il massimo di :tetto vetrine. Elimina una vetrina e ripeti.',
            'file_per_vetrina' => 'Questa vetrina ha già il massimo di :tetto file (la copertina conta). Elimina un file e ripeti.',
            'peso_file_per_workspace' => 'I file delle vetrine del workspace pesano già il massimo di :tetto MB. Elimina un file e ripeti.',
            'peso_scritto_per_workspace' => 'Il workspace ha già scritto il massimo di :tetto MB di file delle vetrine, contando anche quelli archiviati o scartati. Eliminare un file non libera spazio: scrivi a chi gestisce Zeiras.',
            'link_per_vetrina' => 'Questa vetrina ha già il massimo di :tetto link. Elimina un link e ripeti.',
            'acquisti_per_workspace' => 'Il workspace ha già il massimo di :tetto acquisti. Non se ne possono registrare altri.',
            'consumi_per_acquisto' => 'Questo acquisto ha già il massimo di :tetto consumi. Non se ne possono registrare altri.',
            'indirizzi_spedizione_per_cliente' => 'Questo cliente ha già il massimo di :tetto indirizzi di spedizione. Archivia un indirizzo e ripeti.',
            'profili_fatturazione_per_cliente' => 'Questo cliente ha già il massimo di :tetto profili di fatturazione. Archivia un profilo e ripeti.',
            'documenti_per_workspace' => 'Il workspace ha già il massimo di :tetto documenti firmati, contando anche quelli revocati. Non se ne possono creare altri.',
            'documenti_link_vivi_per_workspace' => 'Il workspace ha già il massimo di :tetto link di firma vivi. Aspetta che ne scada o se ne usi uno, oppure revocane uno, e ripeti.',
            'elenchi_per_workspace' => 'Il workspace ha già il massimo di :tetto elenchi, contando anche quelli archiviati. Non se ne possono creare altri.',
            'valori_per_elenco' => 'Questo elenco ha già il massimo di :tetto valori, contando anche quelli tolti. Non se ne possono aggiungere altri.',
            'motivi_per_workspace' => 'Il workspace ha già il massimo di :tetto motivi, contando anche quelli archiviati. Non se ne possono creare altri.',
            'tipi_scadenza_per_workspace' => 'Il workspace ha già il massimo di :tetto tipi di scadenza, contando anche quelli archiviati. Non se ne possono creare altri.',
            'preventivi_per_workspace' => 'Il workspace ha già il massimo di :tetto preventivi, contando anche quelli archiviati. Non se ne possono creare altri.',
            'richieste_per_preventivo' => 'Questo preventivo ha già il massimo di :tetto richieste. Non se ne possono mandare altre.',
            'scadenze_aperte_per_workspace' => 'Il workspace ha già il massimo di :tetto scadenze aperte. Chiudi una scadenza e ripeti.',
            'attivita_per_workspace' => 'Il workspace ha già il massimo di :tetto attività, contando anche quelle fatte ed eliminate. Non se ne possono creare altre.',
            'attivita_non_fatte_per_workspace' => 'Il workspace ha già il massimo di :tetto attività da fare. Segna come fatta un\'attività e ripeti.',
            'campi_per_oggetto' => 'Questo oggetto del CRM ha già il massimo di :tetto campi (quelli standard contano, e anche gli eliminati che si possono ripristinare). Non se ne possono creare altri.',
            'campi_in_elenco_per_oggetto' => 'Questo oggetto ha già il massimo di :tetto campi mostrati nell\'elenco. Togli `in_elenco` a un campo e ripeti.',
            'opzioni_per_campo' => 'Questo campo ha già il massimo di :tetto opzioni. Archivia un\'opzione e ripeti.',
            'opzioni_totali_per_campo' => 'Questo campo ha già il massimo di :tetto opzioni, contando anche quelle archiviate. Non se ne possono aggiungere altre.',
            'stati_per_oggetto' => 'Questo oggetto ha già il massimo di :tetto stati, contando anche quelli archiviati. Non se ne possono creare altri.',
            'mercati_per_workspace' => 'Il workspace ha già il massimo di :tetto mercati vivi. Archivia un mercato e ripeti.',
            'prezzi_archiviati_per_voce' => 'Una voce ha già il massimo di :tetto prezzi nei mercati archiviati. Togli un prezzo e ripeti.',
            'sezioni_per_oggetto' => 'Questo oggetto ha già il massimo di :tetto sezioni. Elimina una sezione e ripeti.',
            'voci_catalogo_per_workspace' => 'Il catalogo del workspace ha già il massimo di :tetto voci, contando anche quelle archiviate. Non se ne possono creare altre.',
            'esiti_per_tipo' => 'Questo tipo di attività ha già il massimo di :tetto esiti, contando anche quelli archiviati. Non se ne possono creare altri.',
            'note_per_workspace' => 'Il workspace ha già il massimo di :tetto note (di contatti, aziende e trattative insieme). Non se ne possono scrivere altre.',
            'aziende_per_workspace' => 'Il workspace ha già il massimo di :tetto aziende, contando anche quelle archiviate. Non se ne possono creare altre.',
            'gruppi_per_conteggio' => 'Il conteggio ha più di :tetto gruppi: filtra di più o scegli un altro campo.',
            'contatti_per_workspace' => 'Il workspace ha già il massimo di :tetto contatti, contando anche quelli archiviati. Non se ne possono creare altri.',
            'fasi_per_pipeline' => 'Questa pipeline ha già il massimo di :tetto fasi. Elimina una fase e ripeti.',
            'pipeline_per_workspace' => 'Il workspace ha già il massimo di :tetto pipeline, contando anche quelle archiviate. Non se ne possono creare altre.',
            'pagamenti_per_rata' => 'Questa rata ha già il massimo di :tetto pagamenti, contando anche quelli annullati. Non se ne possono registrare altri.',
            'trattative_per_workspace' => 'Il workspace ha già il massimo di :tetto trattative, contando anche quelle archiviate. Non se ne possono creare altre.',
            'trattative_aperte_per_pipeline' => 'Questa pipeline ha già il massimo di :tetto trattative aperte. Chiudi una trattativa e ripeti.',
            'conti_visibili_per_persona' => 'Hai già il massimo di :tetto conti tra quelli comuni e i tuoi. Archivia un conto e ripeti.',
            'fisse_per_vista' => 'Questa vista ha già il massimo di :tetto spese fisse. Elimina una spesa fissa e ripeti.',
            'regole_per_vista' => 'Questa vista ha già il massimo di :tetto regole. Elimina una regola e ripeti.',
            'movimenti_per_applicazione_regola' => 'Questa regola toccherebbe più di :tetto movimenti in una volta sola e non si applica. Restringi i movimenti e ripeti.',
            'movimenti_per_conto' => 'Questo conto ha già il massimo di :tetto movimenti. Elimina alcuni movimenti e ripeti.',
            'movimenti_per_vista' => 'Hai già il massimo di :tetto movimenti nei conti di questa vista. Elimina alcuni movimenti e ripeti.',
            'collegamenti_bancari_per_persona' => 'Hai già il massimo di :tetto collegamenti bancari attivi (in tutti i workspace). Scollega una banca e ripeti.',
            'allegati_per_scheda' => 'Questa scheda ha già il massimo di :tetto file. Elimina un file e ripeti.',
            'allegati_per_riga' => 'Questa riga ha già il massimo di :tetto file. Elimina un file e ripeti.',
            'allegati_per_voce' => 'Questa voce ha già il massimo di :tetto file. Elimina un file e ripeti.',
            'registrazioni_per_riga' => 'Questa riga ha già il massimo di :tetto registrazioni di ore. Eliminane una e ripeti.',
            'allegati_quota_per_workspace' => 'I file di schede, righe del piano e voci di Scrum del workspace occupano già il massimo di :tetto MB. Anche i file eliminati occupano ancora spazio: per liberarne o per alzare il limite scrivi all\'assistenza di Zeiras.',
            'chiavi_per_workspace' => 'Il workspace ha già il massimo di :tetto chiavi di servizio attive. Revoca una chiave che non usi più e ripeti.',
            'fasi_per_team' => 'Questo team ha già il massimo di :tetto fasi. Archivia una fase e ripeti.',
            'agenti_per_team' => 'Questo team ha già il massimo di :tetto agenti. Archivia un agente e ripeti.',
            'accessi_per_agente' => 'Questo agente ha già il massimo di :tetto accessi. Togline uno e ripeti.',
            'team_per_agente' => 'Questo agente è già in :tetto team, il massimo. Toglilo da un team e ripeti.',
            'proposte_da_approvare' => 'Questo agente ha già il massimo di :tetto proposte da approvare. Aspetta che la persona ne decida qualcuna e ripeti.',
            'proposte_in_attesa_per_regola' => 'Questo articolo ha già il massimo di :tetto proposte in attesa. Aspetta che la persona ne decida qualcuna e ripeti.',
        ],
    ],
    'esportazione_in_corso' => [
        'title' => 'Esportazione in corso',
        'detail' => "Il workspace ha già un'esportazione in preparazione: aspetta che sia pronta (si segue con workspace.esportazioni.mostra) e scaricala, poi chiedine un'altra.",
    ],
    'lista_al_limite' => [
        'title' => 'Lista al limite',
        'detail' => 'Questa lista blocca le schede nuove: ha già il numero di schede non archiviate che `limite` indica (il valore è nella risposta). Metti la scheda in un\'altra lista, archivia o sposta una scheda di questa, oppure alza il `limite` o spegni `blocca` con board.liste.modifica, e ripeti.',
    ],
    'passaggio_non_consentito' => [
        'title' => 'Passaggio non consentito',
        'detail' => 'La lista di partenza consente di spostare le sue schede solo in alcune liste, e questa non è fra quelle (le liste consentite sono nella risposta, in `liste_consentite`). Scegli una di quelle, oppure cambia i `passaggi` della lista di partenza con board.liste.modifica o spegni `applica_regole` della board con board.board.modifica, e ripeti.',
    ],
    'attese_aperte' => [
        'title' => 'Attese ancora aperte',
        'detail' => 'Questa lista accetta solo schede che non aspettano altre schede ancora aperte, e questa ne aspetta (le prime sono nella risposta, in `schede`). Completa o archivia le schede aspettate, oppure togli le attese con board.schede.collegamenti.elimina o il requisito `senza_attese` dalla lista, e ripeti.',
    ],
    'checklist_incompleta' => [
        'title' => 'Checklist incompleta',
        'detail' => 'Questa lista accetta solo schede con la checklist completa, e questa ha ancora voci da spuntare (quante, nella risposta, in `voci_aperte`). Spunta o elimina le voci, oppure togli il requisito `checklist_completa` dalla lista con board.liste.modifica, e ripeti.',
    ],
    'email_gia_presente' => [
        'title' => 'Email già presente',
        'detail' => 'Questa email appartiene già a un altro contatto del workspace, anche archiviato: il suo id è nella risposta, in `persona_id`. Aprilo con crm.persone.mostra, oppure usa un\'altra email.',
    ],
    'persona_anonimizzata' => [
        'title' => 'Persona anonimizzata',
        'detail' => "Questo contatto è stato anonimizzato (diritto all'oblio): non si modifica e non si collega più a note, attività o trattative. Il suo id resta nelle risorse che già lo citano.",
    ],
    'annullamento_scaduto' => [
        'title' => 'Annullamento scaduto',
        'detail' => 'È passato il tempo in cui questa operazione si poteva annullare: niente è cambiato. La descrizione del metodo dice quanto dura.',
    ],
    'unione_non_valida' => [
        'title' => 'Unione non valida',
        'detail' => 'Il contatto che resta e quello che si unisce sono lo stesso: servono due contatti diversi. Niente è cambiato.',
    ],
    'contatto_non_unibile' => [
        'title' => 'Contatto non unibile',
        'detail' => "Uno dei due contatti non si può unire: è archiviato, anonimizzato, è già l'unito di un'unione che si può ancora annullare, oppure ha parti che l'unione non sa ancora spostare (le dice `blocchi`: prenotazioni, preventivi, scadenze, acquisti, rate). Niente è cambiato.",
    ],
    'gia_annullata' => [
        'title' => 'Già annullata',
        'detail' => "Questa unione è già stata annullata: l'unito è tornato attivo e non c'è altro da fare. Niente è cambiato.",
    ],
    'contatto_unito' => [
        'title' => 'Contatto unito',
        'detail' => "Questo contatto si è unito in un altro (`unito_in`): è la stessa persona, e l'oblio si chiede su chi resta, oppure si annulla prima l'unione. Niente è cambiato.",
    ],
    'pipeline_non_vuota' => [
        'title' => 'Pipeline non vuota',
        'detail' => 'Questa pipeline ha ancora trattative aperte e si archivia solo senza: chiudi o sposta prima le sue trattative, poi ripeti.',
    ],
    'codice_in_uso' => [
        'title' => 'Codice già in uso',
        'detail' => "Questo codice è già di un'altra voce del catalogo, viva o archiviata: un codice di una voce archiviata resta riservato. Scegli un altro codice, oppure usa la voce che lo ha già. Niente è cambiato.",
    ],
    'elemento_di_estensione' => [
        'title' => "Elemento di un'estensione",
        'detail' => "Questo elemento (un campo, un'opzione, uno stato) è dichiarato da un'estensione installata e non si toglie da qui: sparisce solo con l'estensione. Se non ti serve, nascondilo. Niente è cambiato.",
    ],
    'valore_in_uso' => [
        'title' => 'Valore già in uso',
        'detail' => 'Un altro record vivo di questo oggetto ha già questo valore in un campo che deve essere unico. Scegli un altro valore: niente è stato scritto.',
    ],
    'ha_collegamenti' => [
        'title' => 'Il record è collegato',
        'detail' => "Questo record è puntato da un campo di collegamento che non permette di archiviarlo finché c'è un record vivo che lo usa. Togli prima il collegamento: niente è stato scritto.",
    ],
    'pipeline_di_percorso' => [
        'title' => 'Pipeline di percorso',
        'detail' => 'Il riepilogo somma i numeri di vendita e questa pipeline è di tipo percorso: uno zero passerebbe per un dato vero. Per contare le sue trattative usa i conteggi per fase. Niente è cambiato.',
    ],
    'fase_non_vuota' => [
        'title' => 'Fase non vuota',
        'detail' => "Questa fase ha ancora trattative (aperte, vinte, perse o archiviate) e si elimina solo senza: sposta le sue trattative in un'altra fase (una chiusa o archiviata si riapre o si ripristina prima con crm.trattative.modifica), poi ripeti.",
    ],
    'campo_di_sistema' => [
        'title' => 'Campo di sistema',
        'detail' => 'Questo campo è uno standard o di sistema: si nasconde e si sposta, ma non si elimina. Solo un campo «tuo», creato dal workspace, si elimina. Il metodo non ha scritto niente.',
    ],
    'crediti_esauriti' => [
        'title' => 'Crediti esauriti',
        'detail' => "I crediti disponibili di questo acquisto non bastano per la quantità chiesta, e un pacchetto non scende sotto −1. Il metodo non ha scritto niente: rileggi l'acquisto con crm.acquisti.mostra e chiedi una quantità che lasci i disponibili a −1 o più.",
    ],
    'acquisto_scaduto' => [
        'title' => 'Acquisto scaduto',
        'detail' => 'Questo acquisto è scaduto, e un consumo non si registra su un acquisto scaduto. Il metodo non ha scritto niente.',
    ],
    'acquisto_necessario' => [
        'title' => 'Serve un acquisto',
        'detail' => "Questo calendario è riservato a chi ha comprato: il contatto non ha un acquisto valido di una delle voci che lo aprono. Il metodo non ha scritto niente. Registra l'acquisto nel CRM (crm.acquisti.crea) e riprova.",
    ],
    'solo_su_invito' => [
        'title' => 'Solo su invito',
        'detail' => "Questo calendario si prenota solo da un link personale che lo apre: il link manca, è scaduto o l'invito da cui viene non comprende questo calendario. Il metodo non ha scritto niente. Chiedi al professionista un invito nuovo (bookings.inviti.crea).",
    ],
    'rata_pagata' => [
        'title' => 'Rata già pagata',
        'detail' => 'Questa rata è già pagata per intero e non ha niente da incassare. Il metodo non ha scritto niente: rileggila con crm.rate.mostra.',
    ],
    'rate_con_pagamenti' => [
        'title' => 'Rate con pagamenti',
        'detail' => 'Questo acquisto ha già un pagamento non annullato e il suo piano non si sostituisce. Annulla prima i pagamenti con crm.pagamenti.annullamento.crea, poi ripeti. Il metodo non ha scritto niente.',
    ],
    'preventivo_non_modificabile' => [
        'title' => 'Preventivo non modificabile',
        'detail' => 'Questo preventivo non è più una bozza e non si modifica. Per cambiarlo si fa una revisione. Il metodo non ha scritto niente.',
    ],
    'preventivo_stato_non_ammesso' => [
        'title' => 'Passaggio non ammesso',
        'detail' => 'Il preventivo non è in uno stato da cui questo passaggio si può fare. Rileggilo con crm.preventivi.mostra per vedere lo stato. Il metodo non ha scritto niente.',
    ],
    'preventivo_scaduto' => [
        'title' => 'Preventivo scaduto',
        'detail' => 'La validità di questo preventivo è passata. Per riproporlo si fa una revisione. Il metodo non ha scritto niente.',
    ],
    'gia_accettato' => [
        'title' => 'Preventivo già accettato',
        'detail' => 'Questo preventivo è già stato accettato: l\'accettazione si registra una volta sola. Rileggilo con crm.preventivi.mostra per vedere gli acquisti nati. Il metodo non ha scritto niente.',
    ],
    'preventivo_sostituito' => [
        'title' => 'Preventivo sostituito',
        'detail' => 'Questo preventivo è stato sostituito da una revisione: il link non accetta più. Chiedi il link della versione aggiornata a chi te l\'ha inviato. Il metodo non ha scritto niente.',
    ],
    'nome_gia_usato' => [
        'title' => 'Nome già usato',
        'detail' => 'Un altro elemento attivo ha già questo nome (maiuscole e accenti non contano). Scegli un altro nome, o archivia quello che c\'è. Il metodo non ha scritto niente.',
    ],
    'scadenza_chiusa' => [
        'title' => 'Scadenza già chiusa',
        'detail' => 'Questa scadenza è già stata rinnovata o chiusa e non si modifica più. Rileggila con crm.scadenze.mostra: `rinnovata_da` dice la successiva. Il metodo non ha scritto niente.',
    ],
    'proprieta_da_trasferire' => [
        'title' => 'Proprietà da trasferire',
        'detail' => "Sei proprietario di un workspace, e finché lo sei non puoi lasciarlo (`io.workspace.elimina`) né eliminare l'account (`io.elimina`: il problema porta accanto al codice `workspace_da_trasferire`, con id e nome). Se ci sono altri membri passa la proprietà a uno di loro (`workspace.proprietario.modifica`), altrimenti elimina il workspace (`workspace.elimina`), poi ripeti la richiesta. Il metodo non ha scritto niente.",
    ],
    'unico_amministratore' => [
        'title' => 'Unico amministratore',
        'detail' => 'Sei l\'unico amministratore di questo workspace e non puoi lasciarlo: nomina prima un altro amministratore con `workspace.membri.modifica`, poi ripeti la richiesta. Il metodo non ha scritto niente.',
    ],
    'eliminazione_programmata' => [
        'title' => 'Eliminazione programmata',
        'detail' => "Tutti i tuoi workspace di questa azienda hanno l'eliminazione programmata: non c'è niente da lasciare. Il problema porta accanto al codice `workspace_da_eliminare`, quei workspace (id e nome). Per tenerli ripristinali entro la scadenza (`io.workspace.eliminazione.elimina`); altrimenti spariranno da soli. Il metodo non ha scritto niente.",
    ],
    'indirizzo_occupato' => [
        'title' => 'Indirizzo già in uso',
        'detail' => 'L\'indirizzo è già in uso: quello di una pagina di Bookings è unico in tutta Zeiras, quello di un calendario è unico nella sua pagina. Il problema porta accanto al codice `proposta`, un indirizzo libero; scegline un altro e ripeti la richiesta. Il metodo non ha scritto niente.',
    ],
    'indirizzo_gia_preso' => [
        'title' => 'Indirizzo già preso',
        'detail' => "L'indirizzo è già di un altro workspace, o è stato di uno e non si riassegna mai a nessun altro. Scegline un altro e ripeti la richiesta. Il metodo non ha scritto niente.",
    ],
    'pagina_presente' => [
        'title' => 'Pagina già presente',
        'detail' => 'Hai già una pagina delle prenotazioni in questo workspace: ogni membro ne ha una sola. Rileggila con `bookings.pagine.elenca` (`mie=true`) e cambiala con `bookings.pagine.modifica`. Il metodo non ha scritto niente.',
    ],
    'struttura_presente' => [
        'title' => 'Struttura già presente',
        'detail' => 'Questo workspace ha già una struttura: ne ha una sola. Rileggila con `bookings.pagine.elenca` e aggiungi le persone con `bookings.pagine.persone.crea`. Il metodo non ha scritto niente.',
    ],
    'piu_persone' => [
        'title' => 'Più persone nella struttura',
        'detail' => 'La struttura ha altre persone attive oltre al proprietario della pagina, quindi non può tornare a una pagina `persona`. Togli le persone con `bookings.pagine.persone.elimina` e ripeti. Il metodo non ha scritto niente.',
    ],
    'persona_presente' => [
        'title' => 'Persona già presente',
        'detail' => 'Questo membro è già una persona attiva della struttura. Rileggi l\'elenco con `bookings.pagine.persone.elenca`. Il metodo non ha scritto niente.',
    ],
    'orario_non_disponibile' => [
        'title' => 'Orario non disponibile',
        'detail' => "L'orario scelto non è più libero: lo slot è pieno, o il professionista ha un altro impegno che lo tocca (una prenotazione di un altro calendario, una pausa). Rileggi gli slot con `bookings.calendari.slot.elenca` e scegline un altro. Il metodo non ha scritto niente.",
    ],
    'aperture_non_possibili' => [
        'title' => 'Aperture non create',
        'detail' => 'Nessuna delle aperture chiesta si può creare, o con `solo_possibili: false` almeno una non si può: il problema porta `non_creati`, un elenco di `inizio` e `motivo`. Correggi o togli quegli inizi, oppure togli `solo_possibili: false` per aprire quelli possibili. Il metodo non ha scritto niente.',
    ],
    'prenotazione_non_modificabile' => [
        'title' => 'Prenotazione non modificabile',
        'detail' => 'Questa prenotazione è già annullata, svolta o segnata come non presentata, e non cambia più: una annullata non si riapre, si prenota di nuovo. Il metodo non ha scritto niente.',
    ],
    'senza_collegamento' => [
        'title' => 'Senza collegamento',
        'detail' => 'Questa prenotazione non ha un evento che Zeiras possa rimettere: nessun evento è stato scritto, oppure il calendario è stato scollegato e l\'evento non segue più la prenotazione. Il metodo non ha scritto niente.',
    ],
    'termini_cambiati' => [
        'title' => 'Termini cambiati',
        'detail' => 'I Termini della pagina sono cambiati da quando li hai visti: la versione che mandi non è più quella in vigore, e nessun consenso è stato registrato. Rileggi la pagina con `bookings.pubblico.pagine.mostra`, mostra i Termini nuovi e ripeti la richiesta. Il metodo non ha scritto niente.',
    ],
    'termini_mancanti' => [
        'title' => 'Termini da accettare',
        'detail' => "Per cambiare o annullare questa prenotazione online devi prima accettare i Termini della pagina: l'ha creata il professionista e i Termini non risultano accettati. Accettali con `io.prenotazioni.modifica` mandando `termini`. Il metodo non ha scritto niente.",
    ],
    'termine_superato' => [
        'title' => 'Termine per cambiare superato',
        'detail' => "Il termine per cambiare o annullare questa prenotazione online è passato. Il problema porta `contatto`, l'email e il telefono della pagina: scrivi al professionista. Il metodo non ha scritto niente.",
    ],
    'prenotazioni_al_limite' => [
        'title' => 'Troppe prenotazioni attive',
        'detail' => "Hai già il massimo di prenotazioni attive con questo professionista (il problema porta `limite`): annullane una con `io.prenotazioni.modifica` (`stato: annullata`) per prenotarne un'altra. Il metodo non ha scritto niente.",
    ],
    'trasferimento_impossibile' => [
        'title' => 'Trasferimento impossibile',
        'detail' => "Almeno una prenotazione non si può spostare sull'altro professionista: manca il calendario con la stessa voce del Catalogo (`calendario_mancante`) o l'orario è occupato (`orario_occupato`). Il problema porta `non_spostate`, un elenco di `prenotazione_id` e `motivo`. Il metodo non ha scritto niente: sposta le altre mandando `solo_possibili: true`, oppure sistema i calendari e ripeti.",
    ],
    'termine_scaduto' => [
        'title' => 'Termine per il trasferimento scaduto',
        'detail' => 'Sono passati più di 7 giorni da quando il professionista ha lasciato il workspace: le sue prenotazioni non si spostano più. Il metodo non ha scritto niente.',
    ],
    'identita_gia_collegata' => [
        'title' => 'Identità già collegata',
        'detail' => 'Questa identità del provider è già collegata a un altro account. Il metodo non ha scritto niente.',
    ],
    'provider_gia_collegato' => [
        'title' => 'Provider già collegato',
        'detail' => 'Il tuo account ha già un altro account di questo provider collegato. Scollegalo e ripeti. Il metodo non ha scritto niente.',
    ],
    'secondo_fattore_non_valido' => [
        'title' => 'Secondo fattore non valido',
        'detail' => "Il codice non vale: è sbagliato, è già stato usato, la sfida è scaduta o è esaurita. Rifai l'ingresso dalla password.",
    ],
    'invito_non_valido' => [
        'title' => 'Invito non valido',
        'detail' => 'Questo invito non vale: è scaduto, è già stato usato, è stato annullato, o la password non è quella giusta. Chiedi a un superadmin un invito nuovo.',
    ],
    'staff_gia_presente' => [
        'title' => 'Persona già nello staff',
        'detail' => 'Questa persona è già nello staff di Zeiras. Per cambiarle il ruolo usa staff.modifica; per rifarle l\'invito, il reset del secondo fattore. Il metodo non ha scritto niente.',
    ],
    'ultimo_superadmin' => [
        'title' => 'Ultimo superadmin',
        'detail' => 'Questa è l\'ultima persona con il ruolo superadmin, e lo staff ne ha sempre almeno una: dai prima il ruolo a un\'altra persona. Il metodo non ha scritto niente.',
    ],
    'account_sospeso' => [
        'title' => 'Account sospeso',
        'detail' => 'L\'account di questa persona è sospeso da Zeiras: le credenziali sono giuste, ma l\'accesso non è consentito. Il metodo non ha scritto niente.',
    ],
    'ruolo_insufficiente' => [
        'title' => 'Ruolo insufficiente',
        'detail' => 'Per questa persona l\'assistente non lavora: non è membro del workspace, o il suo ruolo è sotto «membro». Il metodo non ha scritto niente.',
    ],
    'chiave_fuori_ambito' => [
        'title' => 'Chiave fuori ambito',
        'detail' => 'La chiave non vale per questo workspace: chi l\'ha creata non ne è proprietario o amministratore. Non è nato nessun gettone.',
    ],
    'workspace_sospeso' => [
        'title' => 'Workspace sospeso',
        'detail' => 'Questo workspace è sospeso da Zeiras: nessun membro può entrare finché lo è, e il gettone che hai in mano non vale per ora. Il metodo non ha scritto niente.',
    ],
    'gia_sospeso' => [
        'title' => 'Già sospeso',
        'detail' => 'Questa persona o questo workspace è già sospeso, e la richiesta non ha cambiato niente.',
    ],
    'aggiunta_gia_fatta' => [
        'title' => 'Aggiunta già fatta',
        'detail' => 'Questo riepilogo ha già ricevuto le sue voci tardive, e ne accetta una sola: la richiesta non ha cambiato niente.',
    ],
    'utente_mai_acceduto' => [
        'title' => 'Persona mai entrata',
        'detail' => 'Questa persona non è mai entrata in Zeiras: non ha un accesso su cui lo staff possa lavorare. Il metodo non ha scritto niente.',
    ],
    'impersonificazione_non_consentita' => [
        'title' => 'Assistenza non consentita',
        'detail' => 'Non si può entrare come questa persona: è sospesa o in eliminazione, è un\'altra persona dello staff, o è chi chiama. Il metodo non ha scritto niente.',
    ],
    'azione_non_consentita_in_assistenza' => [
        'title' => 'Azione non consentita in assistenza',
        'detail' => 'Chi entra come un\'altra persona per assistenza non può fare questo: il metodo non è fra quelli che l\'assistenza apre, o l\'assistenza è di sola lettura. Il metodo non ha scritto niente.',
    ],
    'esportazione_non_disponibile' => [
        'title' => 'Esportazione non disponibile',
        'detail' => 'L\'esportazione non si può scaricare adesso: è ancora in corso, è scaduta o è fallita. Il metodo non ha scritto niente.',
    ],
    'esportazione_troppo_grande' => [
        'title' => 'Esportazione troppo grande',
        'detail' => 'L\'esportazione supera il tetto di dimensione ed è fallita: restringi i filtri e avviane una nuova.',
    ],
    'dominio_non_ammesso' => [
        'title' => 'Dominio non ammesso',
        'detail' => 'L\'email non è di un dominio ammesso per lo staff di Zeiras (o ha un \'+\' nella parte locale, o è una casella esclusa). Il metodo non ha scritto niente.',
    ],
    'pagamento_annullato' => [
        'title' => 'Pagamento già annullato',
        'detail' => 'Questo pagamento è già annullato e non si annulla due volte. Il metodo non ha scritto niente.',
    ],
    'permessi_mancanti' => [
        'title' => 'Permessi mancanti',
        'detail' => 'Il consenso al calendario non ha dato tutto ciò che serve a Bookings: guarda `non_concessi` accanto al codice (`occupato`: l\'elenco dei calendari, `eventi`: leggere e scrivere gli impegni). Non è stato collegato niente: ripeti «Collega» e lascia attivi tutti i permessi richiesti.',
    ],
    'account_gia_collegato' => [
        'title' => 'Account già collegato',
        'detail' => 'Hai già collegato un altro account di questo provider: ogni membro ne ha uno solo per provider. Scollegalo con bookings.collegamenti.elimina prima di collegare quello nuovo. Il metodo non ha scritto niente.',
    ],
    'versione_non_corrente' => [
        'title' => 'Versione non più corrente',
        'detail' => 'La versione del modello che mandi non è più quella in vigore: nel frattempo Zeiras ne ha pubblicata una nuova, e nessun documento è stato firmato. Rileggi il modello con crm.modelli.mostra, fai rileggere il testo nuovo al firmatario e ripeti la firma con la versione corrente. Il metodo non ha scritto niente.',
    ],
    'documento_non_revocabile' => [
        'title' => 'Documento non revocabile',
        'detail' => 'Questo documento è di un modello che non si può revocare: si revoca un consenso, non un\'iscrizione o una liberatoria. Il metodo non ha scritto niente.',
    ],
    'documento_gia_revocato' => [
        'title' => 'Documento già revocato',
        'detail' => 'Questo documento è già revocato e una revoca non si annulla: se il cliente dà di nuovo il consenso, fai firmare un documento nuovo con crm.documenti.crea. Il metodo non ha scritto niente.',
    ],
    'gia_firmato' => [
        'title' => 'Documento già firmato',
        'detail' => 'Questo documento è già stato firmato con questo link: il link vale una firma sola e la tua è arrivata. Il problema porta firmato_il e fuso_orario per mostrare quando. Il metodo non ha scritto niente.',
    ],
    'impronta_non_corrispondente' => [
        'title' => 'Il documento è stato aggiornato',
        'detail' => 'Il documento è stato aggiornato: rileggilo prima di firmare. L\'impronta che mandi non è quella del testo che il server compila dagli stessi dati (modello, versione, lingua, contatto e firmatario): chi firma potrebbe aver letto un testo diverso, e nessun documento è stato firmato. Rileggi il testo con crm.modelli.testo.crea (o con la lettura del link), mostralo di nuovo al firmatario e ripeti la firma con la sua impronta. Il metodo non ha scritto niente.',
    ],
    'ultima_opzione' => [
        'title' => 'Ultima opzione',
        'detail' => 'Questa è l\'ultima opzione viva del campo, e un campo a elenco o a scelta multipla ne ha sempre almeno una. Aggiungine un\'altra con crm.campi.opzioni.crea e poi togli questa. Il metodo non ha scritto niente.',
    ],
    'elenco_in_uso' => [
        'title' => 'Elenco in uso',
        'detail' => 'Almeno un campo vivo del CRM usa questo elenco di valori, e un elenco in uso non si archivia. Il problema porta `campi`, gli id dei campi che lo usano: eliminali con crm.campi.elimina, o archivia solo i valori che non servono più con crm.elenchi.modifica. Il metodo non ha scritto niente.',
    ],
    'sezione_di_sistema' => [
        'title' => 'Sezione di sistema',
        'detail' => '«Principali» è la sezione fissa dei campi di un oggetto: non si rinomina, non si sposta e non si elimina. Il metodo non ha scritto niente.',
    ],
    'sezione_non_vuota' => [
        'title' => 'Sezione non vuota',
        'detail' => "Questa sezione ha ancora campi: si elimina solo senza. Sposta i suoi campi in un'altra sezione con crm.campi.modifica, poi ripeti.",
    ],
    'ultimo_workspace' => [
        'title' => 'Ultimo workspace',
        'detail' => "Questo è l'ultimo workspace vivo della persona che chiama: non lo lasci e non lo elimini, perché una persona ha sempre almeno un workspace. Creane un altro con io.workspace.crea, o ripristina l'altro in eliminazione con io.workspace.eliminazione.elimina. Il metodo non ha scritto niente.",
    ],
    'workspace_in_eliminazione' => [
        'title' => 'Workspace in eliminazione',
        'detail' => "Questo workspace è in eliminazione: per tutti è come se non ci fosse, e chi usa un codice d'invito o un link che lo riguarda riceve questo 409. Chi ne era proprietario o amministratore lo ripristina con io.workspace.eliminazione.elimina (col gettone della persona) entro la data eliminazione_il, poi ripeti la richiesta: gli inviti già spediti tornano validi fino alla loro scadenza. Il metodo non ha scritto niente.",
    ],
    'ultima_fase' => [
        'title' => 'Ultima fase',
        'detail' => 'È l\'ultima fase attiva: non si può togliere, perché ne serve sempre almeno una. Aggiungine un\'altra prima.',
    ],
    'valuta_in_uso' => [
        'title' => 'Valuta in uso',
        'detail' => 'Ci sono importi (di trattative, aperte, vinte, perse o archiviate, o prezzi per mercato del catalogo) nella valuta di adesso. Cambiare la valuta non converte gli importi: restano gli stessi numeri. Per la valuta del CRM del workspace, per cambiarla comunque manda `senza_conversione: true` insieme a `valuta`; la valuta di un mercato che ha importi o prezzi non si cambia.',
    ],
    'prezzo_esistente' => [
        'title' => 'Prezzo già scritto',
        'detail' => "Questa voce del catalogo ha già un prezzo per quel mercato: un solo prezzo per voce e mercato. Il metodo non ha scritto niente. Il problema porta `prezzo_id`, l'id del prezzo che c'è già: cambialo con crm.catalogo.prezzi.modifica, o toglilo con crm.catalogo.prezzi.elimina se ne vuoi scrivere uno nuovo.",
    ],
    'funzione_vincolata' => [
        'title' => 'Funzione vincolata',
        'detail' => "Questa funzione del CRM non si può accendere o spegnere adesso: o è sempre attiva, o richiede una funzione che è spenta, o è richiesta da un'altra funzione accesa. Nessuna funzione cambia a cascata. Guarda `richiede` e `attivo` in crm.funzioni.elenca, accendi o spegni prima l'altra funzione con crm.funzioni.modifica e ripeti la richiesta. Il metodo non ha scritto niente.",
    ],
    'funzione_spenta' => [
        'title' => 'Funzione spenta',
        'detail' => 'La funzione del settore di questa board (edilizia o digitale) è spenta nel workspace, quindi la funzione della board non si accende. Il valore già scritto nelle altre board non cambia, ma finché la funzione è spenta la loro `funzione_attiva` dice false. Accendi prima la funzione con board.funzioni.modifica (serve il ruolo di proprietario o amministratore) e ripeti la richiesta. Il metodo non ha scritto niente.',
    ],
    'epica_con_figlie' => [
        'title' => 'Epica con figlie',
        'detail' => "L'epica ha ancora delle schede figlie vive, quindi il suo tipo non cambia. Togli prima l'epica dalle figlie con board.schede.modifica (`epica_id` a `null`) o spostale in un'altra epica, e ripeti la richiesta. Le figlie si vedono con board.schede.figlie.elenca. Il metodo non ha scritto niente.",
    ],
    'personalizzazione_con_dati' => [
        'title' => 'Personalizzazione con dati',
        'detail' => 'Il CRM di questo workspace ha già dei dati (contatti, trattative, attività, catalogo, preventivi, acquisti, incassi o scadenze): un pacchetto di personalizzazione si installa solo su un CRM vuoto, perché cambierebbe i dati che ci sono. Il metodo non ha scritto niente. Per partire da un pacchetto crea un nuovo workspace.',
    ],
    'pacchetto_gia_installato' => [
        'title' => 'Pacchetto già installato',
        'detail' => 'Nel CRM di questo workspace è già stato installato un pacchetto di personalizzazione, anche «generico», e non se ne installa un altro. Il metodo non ha scritto niente. `crm.personalizzazione.mostra` dice quale è e quando è stato installato.',
    ],
    'conto_con_caricamenti_di_altri' => [
        'title' => 'Conto con dati di altri',
        'detail' => 'Il conto è comune e ha dei dati che non sono tuoi con certezza (caricamenti di altre persone, o movimenti scritti a mano, che non hanno un autore): se diventasse personale sparirebbe alla vista di chi lo usa, e i loro dati resterebbero in un conto che non possono più aprire. Il conto non è cambiato. Lascialo comune, o crea un conto personale nuovo per i tuoi movimenti.',
    ],
    'conto_senza_titolare' => [
        'title' => 'Conto senza titolare',
        'detail' => 'Il conto è comune e non ha un titolare (la persona che lo aveva ha chiesto la cancellazione dei suoi dati di Finanze): proprietario e amministratori lo gestiscono, ma non lo rendono personale, perché sparirebbe alla vista di chi lo usa. Il conto non è cambiato. Lascialo comune.',
    ],
    'saldo_dalla_banca' => [
        'title' => 'Saldo scritto dalla banca',
        'detail' => 'Il conto nasce da un collegamento bancario e il suo saldo lo scrive la banca a ogni lettura: non si cambia da qui. Il conto non è cambiato. Non mandare `saldo` né `saldo_il` per questo conto; gli altri campi si cambiano come sempre.',
    ],
    'conto_archiviato' => [
        'title' => 'Conto archiviato',
        'detail' => 'Questo conto è archiviato: ripristinalo prima di cambiarlo o di caricarci movimenti. Il conto non è cambiato.',
    ],
    'regola_archiviata' => [
        'title' => 'Regola archiviata',
        'detail' => 'Questo articolo delle regole è archiviato: si legge ancora, ma non si scrive più. L\'articolo non è cambiato.',
    ],
    'regola_gia_decisa' => [
        'title' => 'Regola già decisa',
        'detail' => 'Questa versione non aspetta più il sì di una persona: è già stata decisa. Non è cambiato niente.',
    ],
    'proposta_aiboard_gia_decisa' => [
        'title' => 'Proposta già decisa',
        'detail' => 'Questa proposta non aspetta più il sì di una persona: è già stata decisa. Non è cambiato niente.',
    ],
    'proposta_non_approvabile' => [
        'title' => 'Proposta non approvabile adesso',
        'detail' => 'Questa proposta aspetta qualcos\'altro prima di poter nascere: il campo `blocco` dice cosa manca. Approva prima quello e ripeti la richiesta. Non è cambiato niente.',
    ],
    'proposta_non_riaprible' => [
        'title' => 'Proposta non scartata',
        'detail' => 'Si riprende solo una proposta scartata: questa è in un altro stato. Non è cambiato niente.',
    ],
    'proposta_non_annullabile' => [
        'title' => 'Proposta non approvata',
        'detail' => 'Si annulla solo una proposta approvata: questa non lo è, oppure è già annullata. Non è cambiato niente.',
    ],
    'accettazione_richiesta' => [
        'title' => 'Accettazione richiesta',
        'detail' => 'Per usare Zeiras devi accettare l\'informativa sulla privacy e i termini d\'uso nella versione in vigore. Il problema porta accanto al codice `mancanti`, i documenti da accettare: accettali con legale.accettazioni.crea (li elenca legale.documenti.elenca) e ripeti la richiesta.',
    ],
    'conferma_richiesta' => [
        'title' => 'Conferma richiesta',
        'detail' => 'Questa azione vuole che tu confermi di essere tu: dai di nuovo la tua password con accessi.conferma.crea (vale dieci minuti su questo accesso) e ripeti la richiesta.',
    ],
    'precondizione_fallita' => [
        'title' => 'Precondizione fallita',
        'detail' => "La risorsa non è più quella che hai letto: qualcun altro l'ha modificata dopo la tua lettura (o l'`ETag` in `If-Match` non è il suo). Non è stato scritto niente. Rileggila (il suo metodo `mostra` dà l'`ETag` aggiornato), controlla cosa è cambiato e, se vuoi ancora la tua modifica, ripeti la richiesta con il nuovo `ETag`.",
    ],
    'precondizione_richiesta' => [
        'title' => 'Precondizione richiesta',
        'detail' => "Questa modifica vuole `If-Match`: la richiesta non lo porta, quindi non è stato scritto niente. Leggi la risorsa (il suo metodo `elenca` o `mostra` dà l'`ETag`) e ripeti la richiesta con quell'`ETag` in `If-Match`, o con `*` se vuoi la modifica qualunque sia lo stato.",
    ],
    'collegamento_esistente' => [
        'title' => 'Collegamento già presente',
        'detail' => 'La scheda aspetta già quella scheda: non ripetere la richiesta. Il collegamento lo trovi in board.schede.collegamenti.elenca.',
    ],
    'record_gia_collegato' => [
        'title' => 'Record già collegato',
        'detail' => 'Quel record del CRM è già collegato qui: non ripetere la richiesta. Il collegamento lo trovi con il metodo elenca dei collegamenti di questa risorsa.',
    ],
    'scheda_non_gate' => [
        'title' => 'La scheda non è un Gate',
        'detail' => 'Questa scheda non è di tipo `gate`: la richiesta e la decisione valgono solo per un Gate. Usa una scheda di tipo `gate`, o cambia il tipo con board.schede.modifica se è un Gate.',
    ],
    'gate_gia_richiesto' => [
        'title' => 'Gate già in approvazione',
        'detail' => 'L\'approvazione del gate è già richiesta: non ripetere la richiesta. Aspetta la decisione di chi approva; in Board registrala con board.schede.gate.decisione.crea.',
    ],
    'gate_precedente_non_approvato' => [
        'title' => 'Gate precedente non approvato',
        'detail' => 'Un gate si chiede e si decide solo se i gate delle fasi prima sono approvati: `gate_id` dice il primo che manca. Il metodo non ha scritto niente.',
    ],
    'gate_deciso' => [
        'title' => 'Gate già approvato',
        'detail' => 'Il gate è approvato, che è lo stato finale: non si richiede di nuovo e non si riapre; in Project non si eliminano né il gate né la sua fase. Per un nuovo controllo si crea un altro gate.',
    ],
    'file_troppo_grande' => [
        'title' => 'File troppo grande',
        'detail' => 'Il file supera il tetto di dimensione (25 MB). Riduci il file e riprova.',
    ],
    'scansione_in_corso' => [
        'title' => 'Scansione in corso',
        'detail' => 'Il file non è ancora stato controllato: si scarica solo quando la scansione è finita e il file è pulito. Riprova fra poco.',
    ],
    'infetto' => [
        'title' => 'File infetto',
        'detail' => 'La scansione ha trovato un problema nel file: non si scarica.',
    ],
    'non_scansionabile' => [
        'title' => 'File non scansionabile',
        'detail' => 'La scansione non è riuscita a controllare il file entro il tempo previsto: non si scarica.',
    ],
    'allegato_non_disponibile' => [
        'title' => 'File non disponibile',
        'detail' => 'Il file di questo allegato non si trova più nel deposito: non si scarica e riprovare non serve. Il servizio è stato avvisato.',
    ],
    'gate_in_approvazione' => [
        'title' => 'Richiesta di approvazione in corso',
        'detail' => 'Il Gate è in approvazione e il suo approvatore è disponibile: non si cambia né si toglie l\'approvatore, né si cambia il tipo della scheda, finché la richiesta è aperta. Registra la decisione con board.schede.gate.decisione.crea, oppure annulla prima la richiesta.',
    ],
    'gate_senza_approvatore' => [
        'title' => 'Gate senza approvatore',
        'detail' => 'Il gate non ha chi lo approva, quindi la richiesta non parte. In Board collega un contatto con ruolo approvatore (board.schede.crm.crea), togliendo prima quello che non c\'è più; in Project nomina chi decide (project.progetti.nomine.crea). Poi rifai la richiesta.',
    ],
    'gate_non_richiesto' => [
        'title' => 'Gate non in approvazione',
        'detail' => 'Il Gate non è in approvazione, quindi non c\'è una richiesta da decidere né da annullare. Chiedi l\'approvazione con board.schede.gate.richiesta.crea.',
    ],
    'versione_superata' => [
        'title' => 'Versione del piano superata',
        'detail' => 'Il piano è cambiato da quando è stato letto: si approva solo ciò che si è visto. Rileggi il gate con project.progetti.gate.mostra e manda la sua versione_piano.',
    ],
    'motivo_non_modificabile' => [
        'title' => 'Motivo non modificabile',
        'detail' => 'Il motivo si aggiunge una volta sola, e solo a una modifica passata per delega che non ne ha uno. Rileggi la voce con project.progetti.cronologia.elenca.',
    ],
    'piano_non_approvato' => [
        'title' => 'Piano non approvato',
        'detail' => 'Il piano non è ancora approvato: si cambia direttamente, senza una richiesta di modifica. Le richieste nascono dopo il primo piano iniziale (project.progetti.piani-iniziali.elenca).',
    ],
    'richiesta_gia_decisa' => [
        'title' => 'Richiesta già decisa',
        'detail' => 'La richiesta di modifica è già stata decisa o ritirata: non si decide di nuovo. Rileggila con project.progetti.richieste.mostra.',
    ],
    'richiesta_non_applicabile' => [
        'title' => 'Richiesta non più applicabile',
        'detail' => 'Un cambio della richiesta non si può più applicare al piano di oggi: non è stato scritto niente e la richiesta resta com\'è. pointer dice quale. Chi gestisce la ritira e ne manda una nuova.',
    ],
    'progetto_chiuso' => [
        'title' => 'Progetto chiuso',
        'detail' => 'Il progetto è chiuso: si legge e non si modifica. Riaprilo con project.progetti.chiusura.conferma.elimina per scriverci.',
    ],
    'board_non_portabile' => [
        'title' => 'Board non portabile',
        'detail' => "Questa board non si porta in Project: sta in un'area Edilizia o nel cestino. project.passaggi.board.elenca dice il motivo di ogni board. Non ripetere la richiesta uguale.",
    ],
    'board_gia_portata' => [
        'title' => 'Board già portata',
        'detail' => 'Questa board è già stata portata in Project e il suo progetto esiste ancora: aprilo, oppure eliminalo e riapri la board prima di portarla di nuovo.',
    ],
    'board_cambiata' => [
        'title' => 'Board cambiata',
        'detail' => "La board è cambiata dopo l'anteprima: rileggi project.passaggi.anteprima.crea, controlla cosa si porta e ripeti la richiesta con la nuova versione_board. Non è stato scritto niente.",
    ],
    'progetto_modificato' => [
        'title' => 'Progetto modificato',
        'detail' => 'Dopo il passaggio qualcuno ha scritto nel progetto (anche un commento, un file o un collegamento al CRM): il passaggio non si annulla più e non è stato scritto niente. Per toglierlo, elimina il progetto.',
    ],
    'passaggio_annullato' => [
        'title' => 'Passaggio già annullato',
        'detail' => "Questo passaggio è già stato annullato: il progetto non c'è più e la board è tornata com'era. Non è stato scritto niente.",
    ],
    'documento_gia_creato' => [
        'title' => 'Documento già creato',
        'detail' => 'Questo modello ha già il suo documento nel progetto: rileggi l\'elenco con project.progetti.documenti.elenca e apri quello che c\'è.',
    ],
    'documento_non_in_bozza' => [
        'title' => 'Documento non in bozza',
        'detail' => 'Il documento non è in bozza o ha già una versione emessa: questa scrittura non si fa. Rileggilo con project.progetti.documenti.mostra.',
    ],
    'documenti_cambiati' => [
        'title' => 'Documenti cambiati',
        'detail' => 'I documenti della fase non sono quelli che hai letto: ne è stato emesso o riaperto qualcuno. Rileggi il gate con project.progetti.gate.mostra e decidi di nuovo.',
    ],
    'versione_non_emessa' => [
        'title' => 'Versione non emessa',
        'detail' => 'Il documento non ha una versione emessa: un link condivide solo ciò che è emesso. Emettilo con project.progetti.documenti.versioni.crea e riprova.',
    ],
    'condivisione_non_ammessa' => [
        'title' => 'Condivisione non ammessa',
        'detail' => 'Le scelte del workspace non ammettono questo link: rileggile con project.impostazioni.mostra, o dai il link ai soli membri.',
    ],
    'link_non_valido' => [
        'title' => 'Link non valido',
        'detail' => 'Questo link non è più valido: potrebbe essere scaduto o revocato, oppure l\'indirizzo non è giusto. Chiedi a chi te lo ha mandato un link nuovo.',
    ],
    'codice_errato' => [
        'title' => 'Codice errato',
        'detail' => 'Il codice non è quello giusto. Controlla le sei cifre che ti hanno comunicato a parte e riprova.',
    ],
    'troppi_tentativi' => [
        'title' => 'Troppi tentativi',
        'detail' => '{0} Troppi codici sbagliati per questo link: riprova adesso.|{1} Troppi codici sbagliati per questo link: riprova fra :secondi secondo.|[2,*] Troppi codici sbagliati per questo link: riprova fra :secondi secondi.',
    ],
    'documento_gia_in_bozza' => [
        'title' => 'Documento già in bozza',
        'detail' => 'Il documento è già in bozza: si scrive su quella. Rileggilo con project.progetti.documenti.mostra.',
    ],
    'chiusura_non_pronta' => [
        'title' => 'Chiusura non pronta',
        'detail' => 'Il progetto non si può ancora chiudere: manca dice quali voci della chiusura non sono a posto.',
    ],
    'fuori_delega' => [
        'title' => 'Fuori dalla delega',
        'detail' => 'Il piano è approvato e questa modifica va oltre la delega del project manager: non è stato scritto niente. motivi, cambi ed effetto dicono perché e di quanto. Per applicarla serve una richiesta di modifica a chi decide.',
    ],
    'piano_senza_date' => [
        'title' => 'Piano senza data di inizio',
        'detail' => 'Questo gate approva il piano, e il progetto non ha la data di inizio: un piano iniziale senza date non misura niente. Scrivi inizio con project.progetti.modifica.',
    ],
    'approvatore_non_disponibile' => [
        'title' => 'Approvatore non disponibile',
        'detail' => 'Il contatto che deve approvare non c\'è più (archiviato o anonimizzato) o non è più collegato: non si decide per conto di chi non c\'è. Collega un altro contatto con ruolo approvatore (board.schede.crm.crea), togliendo prima il vecchio, e rifai la richiesta.',
    ],
    'approvatore_gia_indicato' => [
        'title' => 'Approvatore già indicato',
        'detail' => 'Il Gate ha già un contatto collegato con ruolo approvatore: ne è ammesso uno solo. Togli il collegamento che c\'è con board.schede.crm.elimina, poi collega il nuovo.',
    ],
    'promemoria_gia_presente' => [
        'title' => 'Promemoria già presente',
        'detail' => "C'è già un promemoria con quell'anticipo per questa cosa e per chi lo riceve: non ne nasce un secondo. Quelli che ricevi o hai creato li dà il metodo elenca dello stesso percorso; per cambiarne uno toglilo col metodo elimina. Non ripetere la richiesta.",
    ],
    'lista_gia_esistente' => [
        'title' => 'Lista già presente',
        'detail' => "Questa scheda ha già la sua lista di to-do: non ne nasce una seconda. L'id della lista è in `lista_id`; la trovi anche con board.todo.liste.elenca e `scheda_id`.",
    ],
    'collegamento_circolare' => [
        'title' => 'Collegamento circolare',
        'detail' => 'La scrittura chiuderebbe un giro: una scheda, o una riga di un piano, finirebbe per aspettare sé stessa, direttamente o attraverso altre. Scegli un altro collegamento, o togli prima quello che chiude il giro.',
    ],
    'catena_troppo_lunga' => [
        'title' => 'Catena di attese troppo lunga',
        'detail' => 'Questo collegamento allungherebbe oltre 20 collegamenti la catena di schede che si aspettano una dopo l\'altra, o la catena è troppo grande per essere controllata: accorcia la catena togliendo un collegamento, e ripeti.',
    ],
    'transizione_non_valida' => [
        'title' => 'Transizione di stato non valida',
        'detail' => 'Lo stato chiesto non si raggiunge da quello in cui la risorsa sta ora: per una board, da attiva si passa a chiusa, da chiusa ad attiva o a cestino, dal cestino a chiusa. Una trattativa si sposta fra le fasi solo se è aperta e non archiviata. Un collegamento bancario si sincronizza solo se è attivo, e si rinnova solo se il consenso è da rinnovare. Un to-do fatto si riapre con `board.todo.elementi.completamento.elimina` prima di cambiarne lo stato.',
    ],
    'cursore_scaduto' => [
        'title' => 'Cursore scaduto',
        'detail' => "Gli eventi dopo questo punto non si leggono più: rileggi tutto e riparti dall'ultimo evento.",
    ],
    'versione_scaduta' => [
        'title' => 'Versione scaduta',
        'detail' => 'La versione è più vecchia di 30 giorni: le schede cambiate da allora non si danno più a pezzi. Rileggi la board da capo e riparti dalla versione che ti dà.',
    ],
    'corpo_troppo_grande' => [
        'title' => 'Corpo troppo grande',
        'detail' => 'Il corpo della richiesta supera la dimensione massima accettata.',
    ],
    'dati_non_validi' => [
        'title' => 'Dati non validi',
        'detail' => 'Alcuni valori non vanno bene: li trovi in errors, con cosa non va e dove stanno.',
    ],
    'credenziali_non_valide' => [
        'title' => 'Credenziali non valide',
        'detail' => "L'email o la password non sono giuste.",
    ],
    'chiave_idempotenza_riusata' => [
        'title' => "Chiave d'idempotenza riusata",
        'detail' => 'Questa Idempotency-Key è già stata usata con un corpo diverso: per una richiesta nuova usa una chiave nuova.',
    ],
    'chiave_gia_registrata' => [
        'title' => 'Chiave già registrata',
        'detail' => 'Questa chiave pubblica è già registrata, con questa o con una versione precedente: le versioni non cambiano. Registra una chiave nuova.',
    ],
    'proposta_non_valida' => [
        'title' => 'Proposta non valida',
        'detail' => 'La proposta non è stata accettata: la firma o i dati non tornano. Non è cambiato niente.',
    ],
    'proposta_scaduta' => [
        'title' => 'Proposta scaduta',
        'detail' => "La proposta è scaduta e non si esegue più: l'assistente ne può fare una nuova. Non è cambiato niente.",
    ],
    'proposta_scartata' => [
        'title' => 'Proposta scartata',
        'detail' => "La proposta è stata scartata e non si esegue. Se serve ancora, chiedila di nuovo all'assistente.",
    ],
    'proposta_gia_decisa' => [
        'title' => 'Proposta già decisa',
        'detail' => 'La proposta è già stata eseguita o è fallita: non si può più scartare. Non è cambiato niente.',
    ],
    'sospeso_dallo_staff' => [
        'title' => 'Sospensione dello staff',
        'detail' => "L'assistente è sospeso dallo staff di Zeiras (o dal sistema): solo lo staff può toglierla. Non è cambiato niente. Le impostazioni di Slack si possono cambiare lo stesso.",
    ],
    'persona_diversa' => [
        'title' => "Proposta di un'altra persona",
        'detail' => "La proposta è per un'altra persona: solo lei può dire sì. Non è cambiato niente.",
    ],
    'troppe_richieste' => [
        'title' => 'Troppe richieste',
        // Una scelta plurale sui secondi di Retry-After, che RendeProblemi riempie (T7.1, D19).
        'detail' => '{0} Troppe richieste in poco tempo: riprova adesso.|{1} Troppe richieste in poco tempo: riprova fra :secondi secondo.|[2,*] Troppe richieste in poco tempo: riprova fra :secondi secondi.',
    ],
    'troppi_codici_invito' => [
        'title' => "Troppi codici d'invito",
        // Retry-After in secondi come troppe_richieste (#4166): il blocco dura 15 minuti dal quinto codice sbagliato.
        'detail' => "{0} Troppi codici d'invito sbagliati: riprova adesso.|{1} Troppi codici d'invito sbagliati per questa email o da questa rete: riprova fra :secondi secondo.|[2,*] Troppi codici d'invito sbagliati per questa email o da questa rete: riprova fra :secondi secondi.",
    ],
    'troppi_codici_collegamento' => [
        'title' => 'Troppi codici di collegamento',
        // Retry-After in secondi come troppi_codici_invito (#4288): il blocco dura 15 minuti dal quinto codice sbagliato.
        'detail' => '{0} Troppi codici di collegamento sbagliati: riprova adesso.|{1} Troppi codici di collegamento sbagliati: riprova fra :secondi secondo.|[2,*] Troppi codici di collegamento sbagliati: riprova fra :secondi secondi.',
    ],
    'errore_interno' => [
        'title' => 'Errore interno',
        'detail' => 'Si è verificato un errore inatteso e la richiesta non è stata completata: riprova più tardi.',
    ],
    'servizio_non_disponibile' => [
        'title' => 'Servizio non disponibile',
        'detail' => 'Il servizio è temporaneamente non disponibile: riprova più tardi.',
    ],
    'turnstile_non_disponibile' => [
        'title' => 'Controllo Turnstile non disponibile',
        'detail' => 'Il controllo Turnstile non si può fare adesso: rifallo e riprova fra poco.',
    ],
    'fatturazione_non_disponibile' => [
        'title' => 'Fatturazione non disponibile',
        'detail' => 'La fatturazione collegata al CRM non è disponibile per questo workspace: il programma non esiste per la sua azienda. Il metodo non ha scritto niente.',
    ],
    'fatturazione_gia_collegata' => [
        'title' => 'Fatturazione già collegata',
        'detail' => 'Questo workspace ha già un programma di fatturazione collegato. Scollegalo con crm.integrazioni.fatturazione.collegamento.elimina prima di collegarne uno nuovo. Il metodo non ha scritto niente.',
    ],
    'programma_non_raggiungibile' => [
        'title' => 'Programma di fatturazione non raggiungibile',
        'detail' => 'Il programma di fatturazione non risponde o ha rifiutato la richiesta: riprova fra poco. Il metodo non ha scritto niente.',
    ],
    'banca_non_raggiungibile' => [
        'title' => 'Collegamento bancario non raggiungibile',
        'detail' => 'Il servizio che collega la banca non risponde o ha rifiutato la richiesta: riprova fra poco. Il metodo non ha scritto niente.',
    ],
    'fatturazione_non_collegata' => [
        'title' => 'Fatturazione non collegata',
        'detail' => 'Questo workspace non ha un programma di fatturazione collegato: collegalo con crm.integrazioni.fatturazione.autorizzazione.crea e crm.integrazioni.fatturazione.collegamento.crea. Il metodo non ha scritto niente.',
    ],
    'fattura_gia_emessa' => [
        'title' => 'Fattura già emessa',
        'detail' => "Per questa rata o per questo acquisto la fattura è già stata emessa, o lo è una fattura dell'altro (l'acquisto e le sue rate non si fatturano due volte). Il numero lo dà la rata o l'acquisto. Il metodo non ha scritto niente.",
    ],
    'slot_non_pieno' => [
        'title' => 'Lo slot non è pieno',
        'detail' => "Questo slot ha ancora posti liberi: non serve la lista d'attesa, si prenota direttamente con io.prenotazioni.crea. Il metodo non ha scritto niente.",
    ],
    'lista_chiusa' => [
        'title' => "Lista d'attesa chiusa",
        'detail' => "La lista d'attesa di questo slot è chiusa: si chiude 2 ore prima dell'inizio. Il metodo non ha scritto niente.",
    ],
    'gia_in_lista' => [
        'title' => "Già in lista d'attesa",
        'detail' => "La persona è già in lista d'attesa per questo slot. Il metodo non ha scritto niente: rileggi la voce con io.attese.mostra.",
    ],
    'offerta_scaduta' => [
        'title' => 'Offerta scaduta',
        'detail' => "L'offerta del posto è scaduta, o il posto non è più offerto a questa voce: non si può più confermare. Il metodo non ha scritto niente. Se la lista è ancora aperta, la voce resta in attesa del prossimo posto libero.",
    ],
    'nessun_destinatario' => [
        'title' => 'Nessun destinatario',
        'detail' => "In questo slot non c'è nessuna prenotazione confermata: non c'è nessuno a cui scrivere. Il metodo non ha scritto niente e l'invio non conta nel tetto giornaliero.",
    ],
    'api_non_attiva' => [
        'title' => 'API non aperta',
        'detail' => "L'API di Zeiras non è aperta in questo workspace: non si possono creare chiavi di servizio. L'apertura la dà lo staff di Zeiras, non il workspace. Il metodo non ha scritto niente.",
    ],
    'ambito_non_consentito' => [
        'title' => 'Ambito non consentito',
        'detail' => 'Questa chiave di servizio non può chiamare questo metodo: apre solo le letture dei moduli dei suoi ambiti. Il metodo non ha scritto niente.',
        'varianti' => [
            'ambito_scrittura' => "Questa chiave non ha l'ambito necessario per questa operazione: serve :ambito. Il metodo non ha scritto niente.",
            'ambito_lettura' => "Questa chiave non ha l'ambito necessario per questa operazione: serve :ambito.",
            'nessun_ambito' => "Nessun ambito delle chiavi di servizio apre questa operazione: serve l'accesso di una persona.",
        ],
    ],
    'ambito_non_concesso' => [
        'title' => 'Ambito non concesso',
        'detail' => "Questa chiave non ha l'ambito di questa app: la chiave dell'agente apre solo le app dei suoi ambiti. Il metodo non ha scritto niente.",
    ],
    'chiave_gia_in_rotazione' => [
        'title' => 'Chiave già in rotazione',
        'detail' => 'Questa chiave è già stata ruotata: la nuova è in uso e la vecchia vale solo fino alla sua scadenza. Il metodo non ha scritto niente.',
    ],
    'chiave_agente_gia_attiva' => [
        'title' => 'Questo agente ha già una chiave',
        'detail' => 'Questo agente ha già una chiave viva: ne ha una sola, per tutti i suoi progetti. Per cambiarla si ruota (`aiboard.agents.keys.rotation.crea`), oppure si revoca e se ne crea un\'altra. Il metodo non ha scritto niente.',
    ],
    'agente_con_sottoagenti' => [
        'title' => 'Questo agente ha dei sottoagenti',
        'detail' => 'Questo agente ha dei sottoagenti che rispondono a lui: finché ci sono non si elimina. Si spostano prima (`aiboard.agents.modifica`, campo `risponde_a`) o si eliminano loro. Il metodo non ha scritto niente.',
    ],
    'epic_con_figli_aperti' => [
        'title' => 'Questo epic ha dei figli aperti',
        'detail' => 'Questo epic ha dei lavori figli non conclusi (da fare, in corso, in attesa o bloccati): finché ci sono non si archivia. Si concludono o si archiviano prima loro. Niente è stato scritto.',
    ],
    'accesso_esistente' => [
        'title' => 'Accesso già dato',
        'detail' => 'Questo agente ha già un accesso a questo progetto (o a questa board): si modifica quello esistente con `aiboard.agents.accesses.modifica`. Il metodo non ha scritto niente.',
    ],
    'team_dell_agente_esistente' => [
        'title' => "Team già dell'agente",
        'detail' => "L'agente è già in questo team: non serve aggiungerlo. Il metodo non ha scritto niente.",
    ],
    'team_principale_dell_agente' => [
        'title' => "Team principale dell'agente",
        'detail' => "Questo è il team principale dell'agente: non si toglie, perché l'agente non resta senza team. Il team principale è quello con cui l'agente è nato e non cambia; si toglie solo un team aggiunto dopo. Il metodo non ha scritto niente.",
    ],
    'team_incompleto' => [
        'title' => 'Team non pronto',
        'detail' => "Per affidare l'obiettivo il team deve essere attivo e avere almeno una fase e un direttore. Il metodo non ha scritto niente.",
    ],
    'incarico_esistente' => [
        'title' => 'Incarico già aperto',
        'detail' => 'Questo progetto ha già un incarico che non è finito (né `fatto` né `passato`): si porta a termine quello prima di affidarne un altro. Il metodo non ha scritto niente.',
    ],
    'riferimento_esterno_diverso' => [
        'title' => 'Riferimento esterno già usato con un altro corpo',
        'detail' => 'Questo riferimento esterno è già di una risorsa del workspace, creata con un corpo diverso da questo: il suo id è nella risposta, in `persona_id`, `acquisto_id` o `pagamento_id` secondo la risorsa. Non si è scritto niente. Per lo stesso riferimento rimanda lo stesso corpo di prima (e ottieni la risorsa com\'è adesso), oppure usa un altro riferimento.',
    ],
    'riferimento_esterno_chiuso' => [
        'title' => 'Riferimento esterno chiuso',
        'detail' => 'Questo riferimento esterno resta occupato da una risorsa archiviata o anonimizzata: non si riusa e la risposta non dice quale. Non si è scritto niente. Usa un altro riferimento.',
    ],
    'abbonamento_sconosciuto' => [
        'title' => 'Abbonamento sconosciuto',
        'detail' => 'Nessuna vendita di questo workspace porta l\'abbonamento esterno indicato (o nessuna era in corso alla data dell\'evento). Non si è scritto niente. Controlla `sistema` e `id`, o registra prima la vendita con `abbonamento_esterno`.',
    ],
    'bozza_gia_aperta' => [
        'title' => 'Bozza già aperta',
        'detail' => "C'è già una bozza aperta di questo tipo in questo workspace: il suo id è in `bozza_id`, un campo in più del problema. Si continua quella (righe e testata) e non se ne apre un'altra. Il metodo non ha scritto niente.",
    ],
];
