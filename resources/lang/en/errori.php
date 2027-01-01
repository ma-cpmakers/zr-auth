<?php

// The texts of the /v1 errors in English, by code: the same keys as lang/it/errori.php (tests/Unit/TraduzioniTest.php).
// Never the message of an exception: a 500 does not show it.

return [
    'richiesta_non_valida' => [
        'title' => 'Bad request',
        'detail' => 'The request is malformed: check the method, path, headers and body.',
    ],
    'gettone_assente' => [
        'title' => 'Missing token',
        'detail' => 'The request carries no token: send it in the Authorization header, as Bearer.',
    ],
    'gettone_non_valido' => [
        'title' => 'Invalid token',
        'detail' => 'The token of the request is not valid.',
    ],
    'cliente_non_riconosciuto' => [
        'title' => 'Client not recognised',
        'detail' => 'The client that signed the request is not recognised: check its name, its secret and the server clock, and sign again.',
    ],
    'permesso_negato' => [
        'title' => 'Permission denied',
        'detail' => 'The token does not allow this operation.',
    ],
    'gettone_senza_workspace' => [
        'title' => 'Token without workspace',
        'detail' => 'This method works on the data of a workspace, and the token is not of a workspace: ask for the workspace token.',
    ],
    'gettone_con_workspace' => [
        'title' => 'Token with workspace',
        'detail' => 'This method wants the token of the access, without workspace, and the token is of a workspace: repeat the request with the token of the access.',
    ],
    'registrazione_non_aperta' => [
        'title' => 'Registration not open',
        'detail' => 'Zeiras registration is not open to everyone yet, and this email is not one of those that can register.',
    ],
    'email_non_verificata' => [
        'title' => 'Email not verified',
        'detail' => 'The email must be verified first: verify it with the code sent by email, then repeat the request.',
    ],
    'app_non_attiva' => [
        'title' => 'App not active',
        'detail' => "This method belongs to an app that is not active in the token's workspace: if it is available, an owner or an administrator can activate it.",
    ],
    'modulo_non_concesso' => [
        'title' => 'Module not granted',
        'detail' => 'This method belongs to a module that has not been granted to you in this workspace: an owner or an administrator can grant it.',
    ],
    'percorso_inesistente' => [
        'title' => 'Path not found',
        'detail' => 'The path is not the path of any /v1 method.',
    ],
    'non_trovato' => [
        'title' => 'Resource not found',
        'detail' => 'The resource in the path does not exist or cannot be seen with the token.',
    ],
    'foto_assente' => [
        'title' => 'Photo missing',
        'detail' => 'The person has no photo: upload one with `io.foto.modifica`. Nothing has changed.',
    ],
    'metodo_non_ammesso' => [
        'title' => 'Method not allowed',
        'detail' => 'The path does not accept this HTTP method: the allowed ones are in the Allow header.',
    ],
    'verifica_non_riuscita' => [
        'title' => 'Verification failed',
        'detail' => 'The code does not verify the request: for the email, check the code, the email and the password, or ask for a new code; for the password, check the code and the email, or ask for a new code; for entering an app, start again from the sign-in; for an invitation, check the code and that you are using the email it was sent to, or ask whoever invited you for a new one.',
        'varianti' => [
            'email' => 'The code does not verify the email: check the code, the email and the password, or ask for a new code.',
            'password' => 'The code does not reset the password: check the code and the email, or ask for a new code.',
            'ingresso' => 'Entering the app failed: the code is no longer valid, start again from the sign-in.',
            'invito' => 'The invitation is not valid: check the code and use the email it was sent to, or ask whoever invited you for a new one.',
            'registrazione' => 'The invitation is not valid for this email: check the code and use the email it was sent to, or ask for a new one.',
            'link' => 'The link is not valid: check that you copied all of it, or ask whoever invited you for a new one.',
            'provider' => 'Signing in with the provider failed: start again from the provider\'s button.',
        ],
    ],
    'email_del_provider_non_verificata' => [
        'title' => 'Email not verified by the provider',
        'detail' => 'The sign-in provider does not vouch that this email is verified: verify it with the provider, or sign in another way.',
    ],
    'turnstile_non_valido' => [
        'title' => 'Turnstile check failed',
        'detail' => 'The Turnstile check did not pass: have the person do it again and retry with the new response.',
    ],
    'sfida_non_valida' => [
        'title' => 'Challenge not passed',
        'detail' => 'The answer to the challenge is wrong: show the question to the person and try again with the same challenge, or ask for a new one. After three wrong answers the challenge is no longer valid.',
    ],
    'sfida_scaduta' => [
        'title' => 'Challenge expired',
        'detail' => 'The challenge has expired, was already used or does not exist: ask for a new one with sfide.crea and try again.',
    ],
    'richiesta_in_corso' => [
        'title' => 'Request in progress',
        'detail' => 'A request with the same Idempotency-Key is still in progress: wait a few seconds and repeat it unchanged.',
    ],
    'app_in_arrivo' => [
        'title' => 'App coming soon',
        'detail' => 'This app cannot be activated or deactivated yet: only some of the apps are available.',
    ],
    'riga_derivata' => [
        'title' => 'Derived row',
        'detail' => 'This row comes from the project’s appointments or resources: change the name and role there, and the row cannot be deleted. Only its own fields can be written. Nothing was written.',
    ],
    'decisione_automatica' => [
        'title' => 'Automatic decision',
        'detail' => 'The server wrote this decision together with what caused it: it cannot be changed or deleted. Nothing was written.',
    ],
    'stima_mancante' => [
        'title' => 'Missing estimate',
        'detail' => 'An item is ready only once it has points. Set the points, even in the same request, and try again.',
    ],
    'voce_non_divisibile' => [
        'title' => 'Item cannot be split',
        'detail' => 'Only a top-level story or bug in the Product Backlog with 3 points or more can be split in two.',
    ],
    'obiettivo_mancante' => [
        'title' => 'Missing Sprint Goal',
        'detail' => 'With the rule on, a Sprint cannot start without a goal: write it with `project.progetti.sprint.modifica` and try again.',
    ],
    'retrospettiva_non_ammessa' => [
        'title' => 'Retrospective not allowed',
        'detail' => 'A Sprint Retrospective is opened and written on an active or closed Sprint, not on a planned or cancelled one. The method wrote nothing.',
    ],
    'revisione_non_ammessa' => [
        'title' => 'No Sprint Review',
        'detail' => 'The Sprint Review belongs to an active or closed Sprint: a planned or cancelled one has none. The method wrote nothing.',
    ],
    'sprint_vuoto' => [
        'title' => 'Empty Sprint',
        'detail' => 'A Sprint starts with at least one item: move one in with `project.progetti.voci.spostamenti.crea` and try again.',
    ],
    'dod_mancante' => [
        'title' => 'Definition of Done not met',
        'detail' => 'An item moves to “done” only with every Definition of Done criterion ticked: send them in `dod_spuntati`, even in the same request. Nothing was written.',
    ],
    'voce_finita' => [
        'title' => 'Finished item',
        'detail' => 'A “done” item cannot be re-estimated or turned into a type without points: move it to another state first. Nothing was written.',
    ],
    'rilascio_uscito' => [
        'title' => 'Release already out',
        'detail' => 'A released release no longer changes its date or takes items: name and notes can still change. Nothing was written.',
    ],
    'voce_rilasciata' => [
        'title' => 'Released item',
        'detail' => 'An item of a released release stays “done” and in its release: it cannot change release, leave “done”, come back from the Review, leave its Sprint or be deleted. Nothing was written.',
    ],
    'senza_voci' => [
        'title' => 'Release without items',
        'detail' => 'A release goes out with at least one item: link one with `project.progetti.voci.modifica` and try again.',
    ],
    'voci_non_finite' => [
        'title' => 'Items not done',
        'detail' => 'A release goes out only with all items “done”: finish them or unlink them and try again. Nothing was written.',
    ],
    'carte_scoperte' => [
        'title' => 'Cards already revealed',
        'detail' => 'The cards of this round are revealed: votes can no longer change. Nothing was written.',
    ],
    'carte_coperte' => [
        'title' => 'Cards still hidden',
        'detail' => 'This step needs the cards revealed: reveal them first. Nothing was written.',
    ],
    'nessun_voto' => [
        'title' => 'No votes',
        'detail' => 'Nobody has voted in this round: there is nothing to reveal.',
    ],
    'voto_gia_aperto' => [
        'title' => 'Vote already open',
        'detail' => 'This item already has an open vote: use it, or close it first.',
    ],
    'voce_non_stimabile' => [
        'title' => 'Item cannot be estimated',
        'detail' => 'Only a Story or a Bug that is not a subtask can be put to an estimate vote.',
    ],
    'responsabilita_richiesta' => [
        'title' => 'Responsibility required',
        'detail' => 'Only someone with a specific responsibility in the Scrum project can do this: `responsabilita` says which ones, any one of them is enough. The method wrote nothing.',
    ],
    'nomina_esistente' => [
        'title' => 'Appointment already exists',
        'detail' => 'The role is already taken, or the person you appoint already has it: `nomina_id` says which appointment. To replace the holder of a single role, repeat with `sostituisci` set to true. The method wrote nothing.',
    ],
    'responsabile_non_eliminabile' => [
        'title' => 'Person in charge cannot be removed',
        'detail' => 'The person in charge of the project cannot be removed, only replaced: the lead project manager (neither the appointment nor the resource) and, in a Scrum project, the Product Owner. To change it, appoint another with `sostituisci` set to true. The method wrote nothing.',
    ],
    'risorsa_esistente' => [
        'title' => 'Resource already there',
        'detail' => 'This person is already one of the project resources: `risorsa_id` says which one. The method wrote nothing.',
    ],
    'risorsa_usata' => [
        'title' => 'Resource in use',
        'detail' => 'The resource is already used in the plan, so its type cannot be changed any more. The method wrote nothing.',
    ],
    'parte_del_progetto' => [
        'title' => 'Project block',
        'detail' => 'A project block is composed from the project’s data: its text and guidance cannot be written. Nothing was written.',
    ],
    'parte_di_base' => [
        'title' => 'Base part',
        'detail' => 'The section comes from the template and cannot be deleted: remove it with tolta set to true. Nothing was written.',
    ],
    'cartella_non_vuota' => [
        'title' => 'Folder not empty',
        'detail' => 'This folder still has boards or projects, so it can’t be deleted or moved to the trash: move them to another folder or remove them. The method wrote nothing.',
    ],
    'settore_con_board' => [
        'title' => 'Sector with boards',
        'detail' => 'This folder still has active or closed boards, so its sector cannot be changed from construction to digital or removed: do not repeat the same request.',
    ],
    'board_senza_metodo' => [
        'title' => 'Board without the right method',
        'detail' => "This board does not have the method this operation needs (planning and flow belong to a scrumban board, sprints to a scrum board): change the board's method with board.board.metodo.modifica. Do not repeat the same request.",
    ],
    'metodo_waterfall_fisso' => [
        'title' => 'Waterfall method is fixed',
        'detail' => 'The waterfall method is chosen only when the board is created: a waterfall board does not move to another method, and a board of another method does not become waterfall. Do not repeat the same request.',
    ],
    'sprint_attivo' => [
        'title' => 'Sprint is active',
        'detail' => 'This board has an active sprint, and while it does no other sprint can be started and its start and length cannot change: close the active sprint first with board.sprint.chiusura.crea. Do not repeat the same request.',
    ],
    'sprint_chiuso' => [
        'title' => 'Sprint is closed',
        'detail' => 'This sprint is closed and no longer changes: do not repeat the request. board.sprint.elenca gives the sprints of the board.',
    ],
    'sprint_non_pianificato' => [
        'title' => 'Sprint is not planned',
        'detail' => 'Only a planned sprint can be started, and this one is already active or closed: do not repeat the same request.',
    ],
    'sprint_non_attivo' => [
        'title' => 'Sprint is not active',
        'detail' => 'Only an active sprint can be closed, and this one is still planned or already closed: do not repeat the same request.',
    ],
    'ruolo_gia_assegnato' => [
        'title' => 'Role already assigned',
        'detail' => 'Another list in this board, not archived, already has this role: take the role off that list first, or archive it. Do not repeat the same request.',
    ],
    'nessuna_pianificazione' => [
        'title' => 'Nothing to plan',
        'detail' => 'There is nothing to move into the ready list: the board has no `backlog` list and `pronte` list (with the role, not archived), or the threshold of the ready list is 0, or the ready list already has the cards of its threshold, or the backlog has no open cards. Do not repeat the same request.',
    ],
    'intervento_scaduto' => [
        'title' => 'Intervention can no longer be edited',
        'detail' => 'The text of an intervention can be edited for 5 minutes after it was created: this one is older. Do not repeat the same request: write a new message with `assistenti.conversazioni.messaggi.crea`.',
    ],
    'sprint_non_chiuso' => [
        'title' => 'Sprint not closed',
        'detail' => 'This request is about a closed sprint (the retrospective, the cards left unfinished): this one is still planned or active. Close it with `board.sprint.chiusura.crea`, then repeat the request.',
    ],
    'eccezione_esistente' => [
        'title' => 'Exception already present',
        'detail' => 'This occurrence of the block already has its exception, only one: remove it with `bookings.blocchi.eccezioni.elimina` and repeat with the new one. Do not repeat the same request.',
    ],
    'movimento_importato' => [
        'title' => 'Movement loaded from a statement',
        'detail' => 'This movement comes from a loaded statement and cannot be removed on its own: to remove it, cancel the upload with `flow.conti.importazioni.annullamento.crea`. Do not repeat the same request.',
    ],
    'retrospettiva_esistente' => [
        'title' => 'Retrospective already open',
        'detail' => 'This sprint already has its retrospective, only one: for a board it is in the sprint\'s `retrospettiva_board_id`, in Project read it with `project.progetti.sprint.retrospettiva.mostra`. Do not repeat the request.',
    ],
    'voto_gia_dato' => [
        'title' => 'Vote already cast',
        'detail' => 'You already voted this card: one vote per person and card. To change your mind take it off: with `board.schede.voti.elimina` on a board, with `project.progetti.sprint.retrospettiva.schede.voti.elimina` in a Project Sprint Retrospective. Do not repeat the same request.',
    ],
    'scheda_non_di_retrospettiva' => [
        'title' => 'Card not in a retrospective',
        'detail' => 'Only a card of a board made by `board.sprint.retrospettiva.crea` can be voted: this one belongs to another board. Do not repeat the request.',
    ],
    'proprietario_intoccabile' => [
        'title' => 'The owner cannot be touched',
        'detail' => 'A workspace has one owner and no method removes them or changes their role: do not repeat the request.',
    ],
    'gia_membro' => [
        'title' => 'Already a member',
        'detail' => 'The person is already a member of this workspace: do not repeat the request. You will find them among the members of the workspace.',
    ],
    'invito_esistente' => [
        'title' => 'Invitation already sent',
        'detail' => 'This email already has a live invitation in this workspace: wait for it to expire, or revoke it from the pending invitations and send a new one.',
    ],
    'posizione_cambiata' => [
        'title' => 'Position changed',
        'detail' => 'The item given as the anchor (a card, a stage, a deal) is no longer where the request expected: read the list again and repeat the move.',
    ],
    'scheda_archiviata' => [
        'title' => 'Card archived',
        'detail' => 'This card is archived: restore it before changing it.',
    ],
    'todo_archiviato' => [
        'title' => 'To-do archived',
        'detail' => 'This to-do is archived: restore it before changing it.',
    ],
    'lista_archiviata' => [
        'title' => 'List archived',
        'detail' => 'This list is archived: restore it before changing it or its cards.',
    ],
    'progetto_archiviato' => [
        'title' => 'Project archived',
        'detail' => 'This project is archived: restore it before changing it or its team and phases.',
    ],
    'team_esistente' => [
        'title' => 'Team already present',
        'detail' => 'The project already has an active team: a project has one team. Archive the active one first. Do not repeat the request.',
    ],
    'lista_non_trasferibile' => [
        'title' => 'List cannot be transferred',
        'detail' => 'The actions list of a retrospective stays in its board: it cannot be moved to another one. Do not repeat the request.',
    ],
    'modificato_dopo' => [
        'title' => 'Changed afterwards',
        'detail' => 'What the undo would put back has changed since: nothing was touched. Read the current state before deciding.',
    ],
    'non_annullabile' => [
        'title' => 'Nothing to undo',
        'detail' => 'The actions in this entry cannot be undone: a comment stays where it is. Do not repeat the request.',
    ],
    'board_chiusa' => [
        'title' => 'Board not active',
        'detail' => 'This board is closed or in the trash: make it active again before changing its lists, cards or labels.',
    ],
    'limite_raggiunto' => [
        'title' => 'Limit reached',
        'detail' => 'The resource already has the maximum allowed for this limit. Free a slot and try again: the value of the limit is in `limite`, when the response carries it.',
        // #3958: il detail di ogni limite, con :tetto al posto del numero (App\Http\Problemi\Limite).
        'varianti' => [
            'board_attive' => 'The workspace already has the maximum of :tetto active boards. Close a board or move it to the bin and try again.',
            'board_totali' => 'The workspace already has the maximum of :tetto boards, active and closed together. Move a board to the bin and try again.',
            'board_con_cestino' => 'The workspace already has the maximum of :tetto boards in all, counting those in the bin. Wait for a board in the bin to be archived and try again.',
            'cartelle_per_workspace' => 'The workspace already has the maximum of :tetto folders. Archive a folder and try again.',
            'progetti_per_workspace' => 'The workspace already has the maximum of :tetto projects. Delete a project and try again.',
            'nomine_per_progetto' => 'The project already has the maximum of :tetto appointments. Delete an appointment and try again.',
            'criteri_della_dod' => 'The Definition of Done already has the maximum of :tetto criteria. Delete one and try again.',
            'schede_per_retrospettiva' => 'The retrospective already has the maximum of :tetto entries. Delete one and try again.',
            'sprint_pianificati_per_progetto' => 'A planned Sprint already exists: there is at most :tetto. Start it before preparing another one.',
            'sprint_per_progetto' => 'The project already has the maximum of :tetto Sprints, cancelled ones included.',
            'giri_per_voto' => 'This vote already has the maximum of :tetto rounds. Set the estimate, or close the vote and open it again.',
            'rilasci_per_progetto' => 'The project already has the maximum of :tetto releases.',
            'voci_per_sprint_di_scrum' => 'A Sprint holds at most :tetto first-level items. Remove one and try again.',
            'voci_per_progetto' => 'The project already has the maximum of :tetto items. Delete one and try again.',
            'criteri_per_voce' => 'The item already has the maximum of :tetto criteria. Delete one and try again.',
            'risorse_per_progetto' => 'The project already has the maximum of :tetto resources. Delete a resource and try again.',
            'parti_per_documento' => 'The document already has the maximum of :tetto sections. Delete an added section and try again.',
            'versioni_per_documento' => 'The document already has the maximum of :tetto versions: no new one can be opened.',
            'parti_per_modello_di_documento' => 'The template already has the maximum of :tetto parts. Delete an added part and try again.',
            'righe_per_progetto' => 'The plan already has the maximum of :tetto rows. Delete a row and try again.',
            'richieste_di_modifica_per_progetto' => 'The project already has the maximum of :tetto change requests. No more can be sent.',
            'righe_per_registro' => 'The log already has the maximum of :tetto rows. Delete a row and try again.',
            'decisioni_per_gate' => 'The gate already has the maximum of :tetto decisions that do not approve it: it can only be approved.',
            'parti_dei_prodotti_per_progetto' => 'The project\'s products already have the maximum of :tetto parts. Remove a part and try again.',
            'righe_per_tabella_del_metodo' => 'The table already has the maximum of :tetto rows. Delete a row and try again.',
            'predecessori_per_riga' => 'A row has at most :tetto predecessors. Remove some and try again.',
            'assegnazioni_per_riga' => 'An activity already has the maximum of :tetto assignments. Remove one and try again.',
            'promemoria_per_riga' => 'You already have :tetto reminders on this row, the maximum. Remove one and try again.',
            'collegamenti_crm_per_riga' => 'This row already has the maximum of :tetto links to CRM records. Remove one and try again.',
            'collegamenti_crm_per_voce' => 'This backlog item already has the maximum of :tetto links to CRM records. Remove one and try again.',
            'liste_per_board' => 'This board already has the maximum of :tetto lists. Archive a list and try again.',
            'schede_per_lista' => 'This list already has the maximum of :tetto cards. Archive or move a card and try again.',
            'schede_per_copia_board' => 'This board has more than :tetto unarchived cards and cannot be copied in one go. Archive some cards and try again.',
            'schede_per_sprint' => 'This sprint already has the maximum of :tetto cards. Archive or move a card and try again.',
            'etichette_per_board' => 'This board already has the maximum of :tetto labels. Remove a label and try again.',
            'etichette_per_scheda' => 'This card already has the maximum of :tetto labels. Remove a label from the card and try again.',
            'voci_checklist_per_scheda' => 'The checklist of this card already has the maximum of :tetto items. Delete an item and try again.',
            'attese_in_uscita_per_scheda' => 'This card already waits for the maximum of :tetto cards, counting completed or archived ones too. Remove a wait and try again.',
            'attese_in_entrata_per_scheda' => 'This card is already waited for by the maximum of :tetto cards, counting completed or archived ones too. Remove a wait and try again.',
            'collegamenti_crm_per_scheda' => 'This card already has the maximum of :tetto links to CRM records. Remove one and try again.',
            'viste_per_board' => 'This board already has the maximum of :tetto views of this scope (`ambito` says which: personal per person, shared per board). Delete a view and try again.',
            'viste_per_pagina' => 'This page already has the maximum of :tetto views of this scope (`ambito` says which: personal per person, shared per page). Delete a view and try again.',
            'sprint_pianificati_per_board' => 'This board already has the maximum of :tetto planned sprint: start it or delete it before planning another.',
            'todo_aperti_per_lista' => 'This to-do list already has the maximum of :tetto open to-dos. Complete or archive a to-do, or use another list, and try again.',
            'todo_liste_personali_per_persona' => 'You already have the maximum of :tetto personal to-do lists. Archive a list and try again.',
            'todo_collegamenti_crm_per_ruolo' => 'This to-do already has the maximum of :tetto CRM links with this role (`con_chi` has 20, `dove` one). Remove a link and try again.',
            'membri_per_workspace' => 'The workspace already has the maximum of :tetto members (counting live invitations). Revoke an invitation or remove a member and try again.',
            'membri_per_workspace_accettando' => 'The workspace already has the maximum of :tetto members, so there is no room for you. Ask whoever manages it to make space and try again.',
            'reinvii_per_invito' => 'This invitation has already been resent the maximum of :tetto times. Revoke it and send a new one.',
            'moduli_interesse_per_persona' => 'You already have the maximum of :tetto requests of interest in modules. Wait for a reply and try again.',
            'aperture_per_calendario' => 'This calendar already has the maximum of :tetto openings. Delete an opening and try again.',
            'blocchi_per_pagina' => 'This page already has the maximum of :tetto blocks (a series counts as one). Delete a block and try again.',
            'blocchi_per_docente' => 'You already have the maximum of :tetto personal blocks on this page (a series counts as one). Delete a block and try again.',
            'calendari_per_pagina' => 'This page already has the maximum of :tetto calendars. Delete a calendar and try again.',
            'inviti_calendario_24h_per_membro' => 'You have already invited the maximum of :tetto recipients in the last 24 hours (`restano` says how many you have left). Wait and try again with fewer recipients.',
            'lista_attesa_per_slot' => 'The waiting list for this time already has the maximum of :tetto people. Choose another time.',
            'lista_attesa_per_persona' => 'You are already on the waiting list for the maximum of :tetto times. Leave a list and try again.',
            'versioni_termini_per_pagina' => 'This page already has the maximum of :tetto versions of the Terms. No more can be written.',
            'persone_per_struttura' => 'This structure already has the maximum of :tetto people. Remove a person and try again.',
            'rimandi_per_persona' => 'You already have the maximum of :tetto active snoozes in this workspace. Wait for one to expire and try again.',
            'vetrine_per_pagina' => 'This page already has the maximum of :tetto showcases. Delete a showcase and try again.',
            'file_per_vetrina' => 'This showcase already has the maximum of :tetto files (the cover counts). Delete a file and try again.',
            'peso_file_per_workspace' => 'The showcase files of the workspace already weigh the maximum of :tetto MB. Delete a file and try again.',
            'peso_scritto_per_workspace' => 'The workspace has already written the maximum of :tetto MB of showcase files, counting archived or discarded ones too. Deleting a file does not free space: write to whoever runs Zeiras.',
            'link_per_vetrina' => 'This showcase already has the maximum of :tetto links. Delete a link and try again.',
            'acquisti_per_workspace' => 'The workspace already has the maximum of :tetto purchases. No more can be recorded.',
            'consumi_per_acquisto' => 'This purchase already has the maximum of :tetto uses. No more can be recorded.',
            'indirizzi_spedizione_per_cliente' => 'This customer already has the maximum of :tetto shipping addresses. Archive an address and try again.',
            'profili_fatturazione_per_cliente' => 'This customer already has the maximum of :tetto billing profiles. Archive a profile and try again.',
            'documenti_per_workspace' => 'The workspace already has the maximum of :tetto signed documents, revoked ones included. No more can be created.',
            'documenti_link_vivi_per_workspace' => 'The workspace already has the maximum of :tetto live signing links. Wait for one to expire or be used, or revoke one, and try again.',
            'elenchi_per_workspace' => 'The workspace already has the maximum of :tetto lists of values, counting archived ones too. No more can be created.',
            'valori_per_elenco' => 'This list of values already has the maximum of :tetto values, counting removed ones too. No more can be added.',
            'motivi_per_workspace' => 'The workspace already has the maximum of :tetto reasons, counting archived ones too. No more can be created.',
            'tipi_scadenza_per_workspace' => 'The workspace already has the maximum of :tetto deadline types, counting archived ones too. No more can be created.',
            'preventivi_per_workspace' => 'The workspace already has the maximum of :tetto quotes, counting archived ones too. No more can be created.',
            'richieste_per_preventivo' => 'This quote already has the maximum of :tetto requests. No more can be sent.',
            'scadenze_aperte_per_workspace' => 'The workspace already has the maximum of :tetto open deadlines. Close a deadline and try again.',
            'attivita_per_workspace' => 'The workspace already has the maximum of :tetto activities, counting done and deleted ones too. No more can be created.',
            'attivita_non_fatte_per_workspace' => 'The workspace already has the maximum of :tetto activities to do. Mark an activity as done and try again.',
            'campi_per_oggetto' => 'This CRM object already has the maximum of :tetto fields (standard ones count, and so do deleted ones that can be restored). No more can be created.',
            'campi_in_elenco_per_oggetto' => 'This object already has the maximum of :tetto fields shown in the list. Turn off `in_elenco` on a field and try again.',
            'opzioni_per_campo' => 'This field already has the maximum of :tetto options. Archive an option and try again.',
            'opzioni_totali_per_campo' => 'This field already has the maximum of :tetto options, counting archived ones too. No more can be added.',
            'stati_per_oggetto' => 'This object already has the maximum of :tetto statuses, counting archived ones too. No more can be created.',
            'mercati_per_workspace' => 'The workspace already has the maximum of :tetto active markets. Archive a market and try again.',
            'prezzi_archiviati_per_voce' => 'The item already has the maximum of :tetto prices in archived markets. Remove a price and try again.',
            'sezioni_per_oggetto' => 'This object already has the maximum of :tetto sections. Delete a section and try again.',
            'voci_catalogo_per_workspace' => 'The catalog of the workspace already has the maximum of :tetto items, counting archived ones too. No more can be created.',
            'esiti_per_tipo' => 'This activity type already has the maximum of :tetto outcomes, counting archived ones too. No more can be created.',
            'note_per_workspace' => 'The workspace already has the maximum of :tetto notes (of contacts, companies and opportunities together). No more can be written.',
            'aziende_per_workspace' => 'The workspace already has the maximum of :tetto companies, counting archived ones too. No more can be created.',
            'gruppi_per_conteggio' => 'The count has more than :tetto groups: filter more or choose another field.',
            'contatti_per_workspace' => 'The workspace already has the maximum of :tetto contacts, counting archived ones too. No more can be created.',
            'fasi_per_pipeline' => 'This pipeline already has the maximum of :tetto stages. Delete a stage and try again.',
            'pipeline_per_workspace' => 'The workspace already has the maximum of :tetto pipelines, counting archived ones too. No more can be created.',
            'pagamenti_per_rata' => 'This instalment already has the maximum of :tetto payments, counting cancelled ones too. No more can be recorded.',
            'trattative_per_workspace' => 'The workspace already has the maximum of :tetto opportunities, counting archived ones too. No more can be created.',
            'trattative_aperte_per_pipeline' => 'This pipeline already has the maximum of :tetto open opportunities. Close an opportunity and try again.',
            'conti_visibili_per_persona' => 'You already have the maximum of :tetto accounts, shared ones and your own together. Archive an account and try again.',
            'fisse_per_vista' => 'This view already has the maximum of :tetto fixed expenses. Delete a fixed expense and try again.',
            'regole_per_vista' => 'This view already has the maximum of :tetto rules. Delete a rule and try again.',
            'movimenti_per_applicazione_regola' => 'This rule would touch more than :tetto transactions at once and is not applied. Narrow the transactions and try again.',
            'movimenti_per_conto' => 'This account already has the maximum of :tetto transactions. Delete some transactions and try again.',
            'movimenti_per_vista' => 'You already have the maximum of :tetto transactions in the accounts of this view. Delete some transactions and try again.',
            'collegamenti_bancari_per_persona' => 'You already have the maximum of :tetto active bank connections (across all workspaces). Disconnect a bank and try again.',
            'allegati_per_scheda' => 'This card already has the maximum of :tetto files. Delete a file and try again.',
            'allegati_per_riga' => 'This plan row already has the maximum of :tetto files. Delete a file and try again.',
            'allegati_per_voce' => 'This backlog item already has the maximum of :tetto files. Delete a file and try again.',
            'registrazioni_per_riga' => 'This plan row already has the maximum of :tetto time entries. Delete one and try again.',
            'allegati_quota_per_workspace' => 'The files on the workspace\'s cards, plan rows and backlog items already take up the maximum of :tetto MB. Deleted files still take up space: to free some or raise the limit, contact Zeiras support.',
            'chiavi_per_workspace' => 'The workspace already has the maximum of :tetto active service keys. Revoke a key you no longer use and try again.',
            'fasi_per_team' => 'This team already has the maximum of :tetto phases. Archive a phase and try again.',
            'agenti_per_team' => 'This team already has the maximum of :tetto agents. Archive an agent and try again.',
            'accessi_per_agente' => 'This agent already has the maximum of :tetto accesses. Remove one and try again.',
            'team_per_agente' => 'This agent is already in :tetto teams, the maximum. Remove it from a team and try again.',
            'proposte_da_approvare' => 'This agent already has the maximum of :tetto proposals waiting for approval. Wait until the person decides on some and try again.',
            'proposte_in_attesa_per_regola' => 'This article already has the maximum of :tetto proposals waiting. Wait until the person decides on some and try again.',
        ],
    ],
    'esportazione_in_corso' => [
        'title' => 'Export in progress',
        'detail' => 'The workspace already has an export being prepared: wait until it is ready (follow it with workspace.esportazioni.mostra) and download it, then ask for another one.',
    ],
    'lista_al_limite' => [
        'title' => 'List at its limit',
        'detail' => 'This list blocks new cards: it already has as many unarchived cards as `limite` says (the value is in the response). Put the card in another list, archive or move a card of this one, or raise the `limite` or turn `blocca` off with board.liste.modifica, and try again.',
    ],
    'passaggio_non_consentito' => [
        'title' => 'Move not allowed',
        'detail' => 'The list the card is in only lets its cards move to some lists, and this is not one of them (the allowed lists are in the response, in `liste_consentite`). Pick one of those, or change the source list\'s `passaggi` with board.liste.modifica, or turn off the board\'s `applica_regole` with board.board.modifica, and retry.',
    ],
    'attese_aperte' => [
        'title' => 'Waits still open',
        'detail' => 'This list only takes cards that are not waiting for other cards that are still open, and this card is (the first ones are in the response, in `schede`). Complete or archive the awaited cards, or remove the waits with board.schede.collegamenti.elimina or the list\'s `senza_attese` requirement, and retry.',
    ],
    'checklist_incompleta' => [
        'title' => 'Checklist incomplete',
        'detail' => 'This list only takes cards whose checklist is complete, and this one still has items to check (how many, in the response, in `voci_aperte`). Check or delete the items, or remove the list\'s `checklist_completa` requirement with board.liste.modifica, and retry.',
    ],
    'email_gia_presente' => [
        'title' => 'Email already in use',
        'detail' => 'This email already belongs to another contact in the workspace, even an archived one: its id is in the response, in `persona_id`. Open it with crm.persone.mostra, or use another email.',
    ],
    'persona_anonimizzata' => [
        'title' => 'Contact anonymised',
        'detail' => 'This contact has been anonymised (right to erasure): it can no longer be changed or linked to notes, activities or deals. Its id stays in the resources that already refer to it.',
    ],
    'annullamento_scaduto' => [
        'title' => 'Undo expired',
        'detail' => 'The time to undo this operation has passed: nothing has changed. The method description says how long it lasts.',
    ],
    'unione_non_valida' => [
        'title' => 'Invalid merge',
        'detail' => 'The contact that stays and the contact being merged are the same one: two different contacts are needed. Nothing has changed.',
    ],
    'contatto_non_unibile' => [
        'title' => 'Contact cannot be merged',
        'detail' => 'One of the two contacts cannot be merged: it is archived, anonymised, is already the merged contact of a merge that can still be undone, or has parts the merge cannot move yet (listed in `blocchi`: bookings, quotes, deadlines, purchases, instalments). Nothing has changed.',
    ],
    'gia_annullata' => [
        'title' => 'Already undone',
        'detail' => 'This merge has already been undone: the merged contact is active again and there is nothing else to do. Nothing has changed.',
    ],
    'contatto_unito' => [
        'title' => 'Merged contact',
        'detail' => 'This contact was merged into another one (`unito_in`): it is the same person, so the erasure is requested on the contact that stays, or the merge is undone first. Nothing has changed.',
    ],
    'pipeline_non_vuota' => [
        'title' => 'Pipeline not empty',
        'detail' => 'This pipeline still has open deals and can only be archived without them: close or move its deals first, then try again.',
    ],
    'codice_in_uso' => [
        'title' => 'Code already in use',
        'detail' => 'This code already belongs to another catalogue item, live or archived: the code of an archived item stays reserved. Choose another code, or use the item that already has it. Nothing has changed.',
    ],
    'elemento_di_estensione' => [
        'title' => 'Element of an extension',
        'detail' => 'This element (a field, an option, a status) is declared by an installed extension and cannot be removed from here: it goes away only with the extension. If you do not need it, hide it. Nothing has changed.',
    ],
    'valore_in_uso' => [
        'title' => 'Value already in use',
        'detail' => 'Another live record of this object already has this value in a field that must be unique. Choose another value: nothing has been written.',
    ],
    'ha_collegamenti' => [
        'title' => 'The record is linked',
        'detail' => 'This record is pointed to by a link field that does not allow it to be archived while a live record uses it. Remove the link first: nothing has been written.',
    ],
    'pipeline_di_percorso' => [
        'title' => 'Pipeline of type path',
        'detail' => 'The summary adds up sales figures and this pipeline is of type path (percorso): a zero would pass for real data. To count its deals use the counts by stage. Nothing has changed.',
    ],
    'fase_non_vuota' => [
        'title' => 'Stage not empty',
        'detail' => 'This stage still has deals (open, won, lost or archived) and can only be deleted without them: move its deals to another stage (a closed or archived deal is first reopened or restored with crm.trattative.modifica), then try again.',
    ],
    'campo_di_sistema' => [
        'title' => 'System field',
        'detail' => 'This field is a standard or system field: it can be hidden and moved, but not deleted. Only a “yours” field, created by the workspace, can be deleted. Nothing was written.',
    ],
    'crediti_esauriti' => [
        'title' => 'Credits used up',
        'detail' => 'This purchase does not have enough credits for the requested quantity, and a package never goes below −1. Nothing was written: read the purchase again with crm.acquisti.mostra and ask for a quantity that leaves the available credits at −1 or more.',
    ],
    'acquisto_scaduto' => [
        'title' => 'Purchase expired',
        'detail' => 'This purchase has expired, and a use cannot be recorded on an expired purchase. Nothing was written.',
    ],
    'acquisto_necessario' => [
        'title' => 'Purchase needed',
        'detail' => 'This calendar is reserved for people who have bought: the contact has no valid purchase of any of the items that open it. The method wrote nothing. Record the purchase in the CRM (crm.acquisti.crea) and try again.',
    ],
    'solo_su_invito' => [
        'title' => 'By invitation only',
        'detail' => 'This calendar can only be booked from a personal link that opens it: the link is missing, has expired, or the invitation it came from does not include this calendar. The method wrote nothing. Ask the professional for a new invitation (bookings.inviti.crea).',
    ],
    'rata_pagata' => [
        'title' => 'Installment already paid',
        'detail' => 'This installment is already paid in full and has nothing left to collect. Nothing was written: read it again with crm.rate.mostra.',
    ],
    'rate_con_pagamenti' => [
        'title' => 'Installments with payments',
        'detail' => 'This purchase already has a payment that is not cancelled, and its plan cannot be replaced. Cancel the payments first with crm.pagamenti.annullamento.crea, then try again. Nothing was written.',
    ],
    'preventivo_non_modificabile' => [
        'title' => 'Quote cannot be changed',
        'detail' => 'This quote is no longer a draft and cannot be changed. To change it, make a revision. Nothing was written.',
    ],
    'preventivo_stato_non_ammesso' => [
        'title' => 'Change not allowed',
        'detail' => 'The quote is not in a state this change can be made from. Read it again with crm.preventivi.mostra to see its state. Nothing was written.',
    ],
    'preventivo_scaduto' => [
        'title' => 'Quote expired',
        'detail' => 'The validity of this quote has passed. To offer it again, make a revision. Nothing was written.',
    ],
    'gia_accettato' => [
        'title' => 'Quote already accepted',
        'detail' => 'This quote has already been accepted: the acceptance is recorded only once. Read it again with crm.preventivi.mostra to see the purchases it created. The method wrote nothing.',
    ],
    'preventivo_sostituito' => [
        'title' => 'Quote superseded',
        'detail' => 'This quote has been replaced by a revision: the link no longer accepts. Ask the sender for the link to the updated version. The method wrote nothing.',
    ],
    'nome_gia_usato' => [
        'title' => 'Name already used',
        'detail' => 'Another active item already has this name (case and accents do not count). Choose another name, or archive the existing one. The method wrote nothing.',
    ],
    'scadenza_chiusa' => [
        'title' => 'Deadline already closed',
        'detail' => 'This deadline has already been renewed or closed and can no longer be changed. Read it again with crm.scadenze.mostra: `rinnovata_da` tells you the next one. The method wrote nothing.',
    ],
    'proprieta_da_trasferire' => [
        'title' => 'Ownership to hand over',
        'detail' => 'You own a workspace, and while you do you cannot leave it (`io.workspace.elimina`) or delete the account (`io.elimina`: the problem carries `workspace_da_trasferire` next to the code, with id and name). If it has other members, hand the ownership to one of them (`workspace.proprietario.modifica`); otherwise delete the workspace (`workspace.elimina`), then repeat the request. Nothing was written.',
    ],
    'unico_amministratore' => [
        'title' => 'Only administrator',
        'detail' => 'You are the only administrator of this workspace and cannot leave it: first appoint another administrator with `workspace.membri.modifica`, then repeat the request. Nothing was written.',
    ],
    'eliminazione_programmata' => [
        'title' => 'Deletion scheduled',
        'detail' => 'All your workspaces in this company are scheduled for deletion: there is nothing to leave. The problem carries `workspace_da_eliminare` next to the code, those workspaces (id and name). To keep them, restore them before the deadline (`io.workspace.eliminazione.elimina`); otherwise they will go on their own. Nothing was written.',
    ],
    'indirizzo_occupato' => [
        'title' => 'Address already in use',
        'detail' => 'The address is already in use: a Bookings page address is unique across all of Zeiras, a calendar address is unique within its page. The problem carries `proposta` next to the code, a free address; pick another and repeat the request. Nothing was written.',
    ],
    'indirizzo_gia_preso' => [
        'title' => 'Address already taken',
        'detail' => 'The address belongs to another workspace, or used to and is never reassigned to anyone else. Pick another and repeat the request. Nothing was written.',
    ],
    'pagina_presente' => [
        'title' => 'Page already exists',
        'detail' => 'You already have a booking page in this workspace: each member has only one. Read it with `bookings.pagine.elenca` (`mie=true`) and change it with `bookings.pagine.modifica`. Nothing was written.',
    ],
    'struttura_presente' => [
        'title' => 'Venue already exists',
        'detail' => 'This workspace already has a venue: it has only one. Read it with `bookings.pagine.elenca` and add people with `bookings.pagine.persone.crea`. Nothing was written.',
    ],
    'piu_persone' => [
        'title' => 'More people in the venue',
        'detail' => 'The venue has other active people besides the page owner, so it cannot go back to a `persona` page. Remove them with `bookings.pagine.persone.elimina` and try again. Nothing was written.',
    ],
    'persona_presente' => [
        'title' => 'Person already added',
        'detail' => 'This member is already an active person of the venue. Read the list with `bookings.pagine.persone.elenca`. Nothing was written.',
    ],
    'orario_non_disponibile' => [
        'title' => 'Time not available',
        'detail' => 'The chosen time is no longer free: the slot is full, the professional has another commitment that touches it (a booking on another calendar, a break). Read the slots again with `bookings.calendari.slot.elenca` and pick another. Nothing was written.',
    ],
    'aperture_non_possibili' => [
        'title' => 'Openings not created',
        'detail' => 'None of the requested openings can be created, or with `solo_possibili: false` at least one cannot: the problem carries `non_creati`, a list of `inizio` and `motivo`. Fix or drop those starts, or drop `solo_possibili: false` to open the possible ones. The method wrote nothing.',
    ],
    'prenotazione_non_modificabile' => [
        'title' => 'Booking cannot be changed',
        'detail' => 'This booking is already cancelled, completed or marked as a no-show, and it no longer changes: a cancelled booking is not reopened, a new one is made. Nothing was written.',
    ],
    'senza_collegamento' => [
        'title' => 'No connected calendar',
        'detail' => 'This booking has no event that Zeiras can put back: none was written, or the calendar was disconnected and the event no longer follows the booking. The method wrote nothing.',
    ],
    'termini_cambiati' => [
        'title' => 'Terms changed',
        'detail' => "The page's Terms have changed since you saw them: the version you sent is no longer the one in force, and no consent has been recorded. Reread the page with `bookings.pubblico.pagine.mostra`, show the new Terms and repeat the request. The method wrote nothing.",
    ],
    'termini_mancanti' => [
        'title' => 'Terms to accept',
        'detail' => "To change or cancel this booking online you must first accept the page's Terms: the professional created it and the Terms are not accepted yet. Accept them with `io.prenotazioni.modifica` sending `termini`. The method wrote nothing.",
    ],
    'termine_superato' => [
        'title' => 'Change deadline passed',
        'detail' => "The deadline to change or cancel this booking online has passed. The problem carries `contatto`, the page's email and phone: write to the professional. The method wrote nothing.",
    ],
    'prenotazioni_al_limite' => [
        'title' => 'Too many active bookings',
        'detail' => 'You already have the maximum number of active bookings with this professional (the problem carries `limite`): cancel one with `io.prenotazioni.modifica` (`stato: annullata`) to book another. The method wrote nothing.',
    ],
    'trasferimento_impossibile' => [
        'title' => 'Transfer not possible',
        'detail' => 'At least one booking cannot move to the other professional: the calendar with the same Catalog item is missing (`calendario_mancante`) or the time is taken (`orario_occupato`). The problem carries `non_spostate`, a list of `prenotazione_id` and `motivo`. The method wrote nothing: move the others by sending `solo_possibili: true`, or fix the calendars and repeat.',
    ],
    'termine_scaduto' => [
        'title' => 'Transfer deadline passed',
        'detail' => 'More than 7 days have passed since the professional left the workspace: their bookings can no longer be moved. The method wrote nothing.',
    ],
    'identita_gia_collegata' => [
        'title' => 'Identity already linked',
        'detail' => 'This provider identity is already linked to another account. The method wrote nothing.',
    ],
    'provider_gia_collegato' => [
        'title' => 'Provider already linked',
        'detail' => 'Your account already has another account of this provider linked. Unlink it and try again. The method wrote nothing.',
    ],
    'secondo_fattore_non_valido' => [
        'title' => 'Second factor not valid',
        'detail' => 'The code is not valid: it is wrong, it was already used, or the challenge has expired or run out of attempts. Start the sign-in again from the password.',
    ],
    'invito_non_valido' => [
        'title' => 'Invitation not valid',
        'detail' => 'This invitation is not valid: it has expired, it was already used, it was cancelled, or the password is wrong. Ask a superadmin for a new invitation.',
    ],
    'staff_gia_presente' => [
        'title' => 'Person already on the staff',
        'detail' => 'This person is already on the Zeiras staff. To change the role use staff.modifica; to send a new invitation, reset the second factor. The method wrote nothing.',
    ],
    'ultimo_superadmin' => [
        'title' => 'Last superadmin',
        'detail' => 'This is the last person with the superadmin role, and the staff always has at least one: give the role to another person first. The method wrote nothing.',
    ],
    'account_sospeso' => [
        'title' => 'Account suspended',
        'detail' => 'This person\'s account is suspended by Zeiras: the credentials are right, but access is not allowed. The method wrote nothing.',
    ],
    'ruolo_insufficiente' => [
        'title' => 'Insufficient role',
        'detail' => 'The assistant does not work for this person: they are not a member of the workspace, or their role is below “member”. The method wrote nothing.',
    ],
    'chiave_fuori_ambito' => [
        'title' => 'Key out of scope',
        'detail' => 'The key does not apply to this workspace: the person who created it is not its owner or an administrator. No token was created.',
    ],
    'workspace_sospeso' => [
        'title' => 'Workspace suspended',
        'detail' => 'This workspace is suspended by Zeiras: no member can enter while it is, and the token you hold is not valid for now. The method wrote nothing.',
    ],
    'gia_sospeso' => [
        'title' => 'Already suspended',
        'detail' => 'This person or this workspace is already suspended, and the request changed nothing.',
    ],
    'aggiunta_gia_fatta' => [
        'title' => 'Addition already made',
        'detail' => 'This summary has already received its late entries and takes only one: the request changed nothing.',
    ],
    'utente_mai_acceduto' => [
        'title' => 'Person never signed in',
        'detail' => 'This person has never signed in to Zeiras, so there is no session for staff to work on. The method wrote nothing.',
    ],
    'impersonificazione_non_consentita' => [
        'title' => 'Assistance not allowed',
        'detail' => 'You cannot sign in as this person: they are suspended or being deleted, they are another staff member, or they are the caller. The method wrote nothing.',
    ],
    'azione_non_consentita_in_assistenza' => [
        'title' => 'Action not allowed during assistance',
        'detail' => 'Someone who signs in as another person for assistance cannot do this: the method is not one that assistance opens, or the assistance is read-only. The method wrote nothing.',
    ],
    'esportazione_non_disponibile' => [
        'title' => 'Export not available',
        'detail' => 'The export cannot be downloaded now: it is still running, it has expired or it failed. The method wrote nothing.',
    ],
    'esportazione_troppo_grande' => [
        'title' => 'Export too large',
        'detail' => 'The export is over the size limit and failed: narrow the filters and start a new one.',
    ],
    'dominio_non_ammesso' => [
        'title' => 'Domain not allowed',
        'detail' => 'The email is not on a domain allowed for the Zeiras staff (or it has a \'+\' in the local part, or it is an excluded mailbox). The method wrote nothing.',
    ],
    'pagamento_annullato' => [
        'title' => 'Payment already cancelled',
        'detail' => 'This payment is already cancelled and cannot be cancelled twice. Nothing was written.',
    ],
    'permessi_mancanti' => [
        'title' => 'Missing permissions',
        'detail' => 'The calendar consent did not grant everything Bookings needs: see `non_concessi` next to the code (`occupato`: the list of calendars, `eventi`: reading and writing events). Nothing was connected: repeat "Connect" and leave every requested permission on.',
    ],
    'account_gia_collegato' => [
        'title' => 'Account already connected',
        'detail' => 'You have already connected another account of this provider: each member has one per provider. Disconnect it with bookings.collegamenti.elimina before connecting the new one. Nothing was written.',
    ],
    'versione_non_corrente' => [
        'title' => 'Version no longer current',
        'detail' => 'The model version you sent is no longer the one in force: Zeiras has published a newer one in the meantime, and no document was signed. Read the model again with crm.modelli.mostra, have the signer read the new text and repeat the signature with the current version. Nothing was written.',
    ],
    'documento_non_revocabile' => [
        'title' => 'Document cannot be revoked',
        'detail' => 'This document belongs to a model that cannot be revoked: a consent is revoked, not an enrolment or a release. Nothing was written.',
    ],
    'documento_gia_revocato' => [
        'title' => 'Document already revoked',
        'detail' => 'This document is already revoked and a revocation cannot be undone: if the client gives consent again, have a new document signed with crm.documenti.crea. Nothing was written.',
    ],
    'gia_firmato' => [
        'title' => 'Document already signed',
        'detail' => 'This document has already been signed with this link: a link is good for one signature and yours went through. The problem carries firmato_il and fuso_orario to show when. Nothing was written.',
    ],
    'impronta_non_corrispondente' => [
        'title' => 'The document has been updated',
        'detail' => 'The document has been updated: read it again before signing. The fingerprint you sent is not the one of the text the server compiles from the same data (template, version, language, contact and signer): the signer may have read a different text, and no document was signed. Read the text again with crm.modelli.testo.crea (or with the link reading), show it again to the signer and repeat the signature with its fingerprint. The method has written nothing.',
    ],
    'ultima_opzione' => [
        'title' => 'Last option',
        'detail' => 'This is the field\'s last live option, and a list or multiple-choice field always has at least one. Add another with crm.campi.opzioni.crea and then remove this one. Nothing was written.',
    ],
    'elenco_in_uso' => [
        'title' => 'List in use',
        'detail' => 'At least one live CRM field uses this shared list of values, and a list in use cannot be archived. The problem carries `campi`, the ids of the fields that use it: delete them with crm.campi.elimina, or archive only the values you no longer need with crm.elenchi.modifica. Nothing was written.',
    ],
    'sezione_di_sistema' => [
        'title' => 'System section',
        'detail' => "“Principali” (Main) is the fixed section of an object's fields: it cannot be renamed, moved or deleted. Nothing was written.",
    ],
    'sezione_non_vuota' => [
        'title' => 'Section not empty',
        'detail' => 'This section still has fields and can only be deleted without them. Move its fields to another section with crm.campi.modifica, then try again.',
    ],
    'ultimo_workspace' => [
        'title' => 'Last workspace',
        'detail' => 'This is the last live workspace of the person calling: it can be neither left nor deleted, because a person always has at least one workspace. Create another with io.workspace.crea, or restore the other one being deleted with io.workspace.eliminazione.elimina. The method wrote nothing.',
    ],
    'workspace_in_eliminazione' => [
        'title' => 'Workspace being deleted',
        'detail' => 'This workspace is being deleted: it is gone for everyone, and whoever uses an invitation code or a link that concerns it gets this 409. Whoever was its owner (proprietario) or an administrator (amministratore) restores it with io.workspace.eliminazione.elimina (with the person\'s token) before the eliminazione_il date, then try again: invitations already sent become valid again until they expire. The method wrote nothing.',
    ],
    'ultima_fase' => [
        'title' => 'Last stage',
        'detail' => 'This is the last active stage and cannot be removed: at least one is always required. Add another one first.',
    ],
    'valuta_in_uso' => [
        'title' => 'Currency in use',
        'detail' => 'There are amounts (of deals, open, won, lost or archived, or per-market catalogue prices) in the current currency. Changing the currency does not convert the amounts: the numbers stay the same. For the workspace CRM currency, to change it anyway send `senza_conversione: true` together with `valuta`; the currency of a market that has amounts or prices cannot be changed.',
    ],
    'prezzo_esistente' => [
        'title' => 'Price already set',
        'detail' => 'This catalogue item already has a price for that market: one price per item and market. The method wrote nothing. The problem carries `prezzo_id`, the id of the existing price: change it with crm.catalogo.prezzi.modifica, or remove it with crm.catalogo.prezzi.elimina to write a new one.',
    ],
    'funzione_vincolata' => [
        'title' => 'Linked function',
        'detail' => 'This CRM function cannot be turned on or off right now: it is either always on, or it needs a function that is off, or another function that is on needs it. Nothing changes in cascade. Check `richiede` and `attivo` in crm.funzioni.elenca, turn the other function on or off first with crm.funzioni.modifica, then try again. The method wrote nothing.',
    ],
    'funzione_spenta' => [
        'title' => 'Function is off',
        'detail' => "The function for this board's sector (construction or digital) is off in the workspace, so the board's function cannot be turned on. The value already written in other boards does not change, but while the function is off their `funzione_attiva` reads false. Turn the function on first with board.funzioni.modifica (owner or administrator role required) and repeat the request. The method has written nothing.",
    ],
    'epica_con_figlie' => [
        'title' => 'Epic with children',
        'detail' => 'The epic still has live child cards, so its type cannot change. First take the epic off its children with board.schede.modifica (`epica_id` set to `null`) or move them to another epic, and repeat the request. The children are listed by board.schede.figlie.elenca. The method has written nothing.',
    ],
    'personalizzazione_con_dati' => [
        'title' => 'Customization with data',
        'detail' => 'This workspace\'s CRM already has data (contacts, deals, activities, catalog, quotes, purchases, payments or deadlines): a customization package is installed only on an empty CRM, because it would change the data that is there. The method wrote nothing. To start from a package, create a new workspace.',
    ],
    'pacchetto_gia_installato' => [
        'title' => 'Package already installed',
        'detail' => 'A customization package has already been installed in this workspace\'s CRM, even «general», and another one is not installed. The method wrote nothing. `crm.personalizzazione.mostra` says which one it is and when it was installed.',
    ],
    'conto_con_caricamenti_di_altri' => [
        'title' => 'Account with data from others',
        'detail' => 'The account is shared and has data that is not certainly yours (uploads from other people, or hand-written transactions, which have no author): if it became personal it would disappear for the people who use it, and their data would stay in an account they can no longer open. The account has not changed. Leave it shared, or create a new personal account for your transactions.',
    ],
    'conto_senza_titolare' => [
        'title' => 'Account without an owner',
        'detail' => 'The account is shared and has no owner (the person who had it asked for their Finance data to be deleted): the workspace owner and admins manage it, but they cannot make it personal, because it would disappear for the people who use it. The account has not changed. Leave it shared.',
    ],
    'saldo_dalla_banca' => [
        'title' => 'Balance written by the bank',
        'detail' => 'The account comes from a bank connection and its balance is written by the bank on every read: it cannot be changed from here. The account has not changed. Do not send `saldo` or `saldo_il` for this account; the other fields can be changed as usual.',
    ],
    'conto_archiviato' => [
        'title' => 'Account archived',
        'detail' => 'This account is archived: restore it before changing it or loading movements into it. The account has not changed.',
    ],
    'regola_archiviata' => [
        'title' => 'Rule archived',
        'detail' => 'This rule article is archived: it can still be read, but it can no longer be written. The article has not changed.',
    ],
    'regola_gia_decisa' => [
        'title' => 'Rule already decided',
        'detail' => 'This version no longer waits for a person\'s yes: it has already been decided. Nothing has changed.',
    ],
    'proposta_aiboard_gia_decisa' => [
        'title' => 'Proposal already decided',
        'detail' => 'This proposal no longer waits for a person\'s yes: it has already been decided. Nothing has changed.',
    ],
    'proposta_non_approvabile' => [
        'title' => 'Proposal cannot be approved yet',
        'detail' => 'This proposal waits for something else before it can be created: the `blocco` field says what is missing. Approve that first and repeat the request. Nothing has changed.',
    ],
    'proposta_non_riaprible' => [
        'title' => 'Proposal not rejected',
        'detail' => 'Only a rejected proposal can be taken up again: this one is in another state. Nothing has changed.',
    ],
    'proposta_non_annullabile' => [
        'title' => 'Proposal not approved',
        'detail' => 'Only an approved proposal can be cancelled: this one is not, or it is already cancelled. Nothing has changed.',
    ],
    'accettazione_richiesta' => [
        'title' => 'Acceptance required',
        'detail' => 'To use Zeiras you must accept the privacy notice and the terms of use in their current version. The problem carries `mancanti` next to the code, the documents still to accept: accept them with legale.accettazioni.crea (legale.documenti.elenca lists them) and repeat the request.',
    ],
    'conferma_richiesta' => [
        'title' => 'Confirmation required',
        'detail' => 'This action needs you to confirm it is you: give your password again with accessi.conferma.crea (it holds for ten minutes on this access) and repeat the request.',
    ],
    'precondizione_fallita' => [
        'title' => 'Precondition failed',
        'detail' => 'The resource is no longer the one you read: someone else changed it after you read it (or the `ETag` in `If-Match` is not its own). Nothing was written. Read it again (its `mostra` method gives the current `ETag`), check what changed and, if you still want your change, repeat the request with the new `ETag`.',
    ],
    'precondizione_richiesta' => [
        'title' => 'Precondition required',
        'detail' => 'This change needs `If-Match`: the request does not carry it, so nothing was written. Read the resource (its `elenca` or `mostra` method gives the `ETag`) and repeat the request with that `ETag` in `If-Match`, or with `*` if you want the change whatever the state.',
    ],
    'collegamento_esistente' => [
        'title' => 'Link already exists',
        'detail' => 'The card already waits for that card: do not repeat the request. You can find the link in board.schede.collegamenti.elenca.',
    ],
    'record_gia_collegato' => [
        'title' => 'Record already linked',
        'detail' => 'That CRM record is already linked here: do not repeat the request. You will find the link with the elenca method of this resource\'s links.',
    ],
    'scheda_non_gate' => [
        'title' => 'The card is not a Gate',
        'detail' => 'This card is not of type `gate`: requests and decisions only apply to a Gate. Use a card of type `gate`, or change the type with board.schede.modifica if it is a Gate.',
    ],
    'gate_gia_richiesto' => [
        'title' => 'Gate already awaiting approval',
        'detail' => 'Approval of this gate has already been requested: do not repeat the request. Wait for the approver to decide; in Board, record the decision with board.schede.gate.decisione.crea.',
    ],
    'gate_precedente_non_approvato' => [
        'title' => 'Previous gate not approved',
        'detail' => 'A gate can be requested and decided only when the gates of the earlier phases are approved: `gate_id` is the first one missing. The method wrote nothing.',
    ],
    'gate_deciso' => [
        'title' => 'Gate already approved',
        'detail' => 'The gate is approved, which is its final state: approval cannot be requested again and the gate cannot be reopened; in Project neither the gate nor its phase can be deleted. For a new check, create another gate.',
    ],
    'file_troppo_grande' => [
        'title' => 'File too large',
        'detail' => 'The file exceeds the size limit (25 MB). Reduce the file and try again.',
    ],
    'scansione_in_corso' => [
        'title' => 'Scan in progress',
        'detail' => 'The file has not been checked yet: it can be downloaded only when the scan is finished and the file is clean. Try again shortly.',
    ],
    'infetto' => [
        'title' => 'Infected file',
        'detail' => 'The scan found a problem with the file: it cannot be downloaded.',
    ],
    'non_scansionabile' => [
        'title' => 'File that cannot be scanned',
        'detail' => 'The scan could not check the file within the allowed time: it cannot be downloaded.',
    ],
    'allegato_non_disponibile' => [
        'title' => 'File not available',
        'detail' => 'The file of this attachment is no longer in the store: it cannot be downloaded and retrying will not help. The service has been notified.',
    ],
    'gate_in_approvazione' => [
        'title' => 'Approval request pending',
        'detail' => 'The Gate is awaiting approval and its approver is available: the approver cannot be changed or removed, nor the card\'s type changed, while the request is open. Record the decision with board.schede.gate.decisione.crea, or cancel the request first.',
    ],
    'gate_senza_approvatore' => [
        'title' => 'Gate without an approver',
        'detail' => 'The gate has nobody to approve it, so the request does not start. In Board, link a contact with the approver role (board.schede.crm.crea), first removing the one that is no longer there; in Project, appoint who decides (project.progetti.nomine.crea). Then send the request again.',
    ],
    'gate_non_richiesto' => [
        'title' => 'Gate not awaiting approval',
        'detail' => 'The Gate is not awaiting approval, so there is no request to decide or to cancel. Request approval with board.schede.gate.richiesta.crea.',
    ],
    'versione_superata' => [
        'title' => 'Plan version outdated',
        'detail' => 'The plan has changed since it was read: you only approve what you have seen. Read the gate again with project.progetti.gate.mostra and send its versione_piano.',
    ],
    'motivo_non_modificabile' => [
        'title' => 'Reason cannot be changed',
        'detail' => 'A reason can be added only once, and only to a change made under delegation that has none. Read the entry again with project.progetti.cronologia.elenca.',
    ],
    'piano_non_approvato' => [
        'title' => 'Plan not approved',
        'detail' => 'The plan is not approved yet: change it directly, without a change request. Requests start after the first baseline (project.progetti.piani-iniziali.elenca).',
    ],
    'richiesta_gia_decisa' => [
        'title' => 'Request already decided',
        'detail' => 'The change request has already been decided or withdrawn: it cannot be decided again. Read it with project.progetti.richieste.mostra.',
    ],
    'richiesta_non_applicabile' => [
        'title' => 'Request no longer applicable',
        'detail' => 'A change in the request can no longer be applied to today\'s plan: nothing was written and the request stays as it is. pointer says which one. Whoever manages the project withdraws it and sends a new one.',
    ],
    'progetto_chiuso' => [
        'title' => 'Project closed',
        'detail' => 'The project is closed: it is read-only. Reopen it with project.progetti.chiusura.conferma.elimina to write to it.',
    ],
    'board_non_portabile' => [
        'title' => 'Board cannot be brought over',
        'detail' => 'This board cannot be brought into Project: it is in a Construction area or in the trash. project.passaggi.board.elenca gives the reason for each board. Do not repeat the same request.',
    ],
    'board_gia_portata' => [
        'title' => 'Board already brought over',
        'detail' => 'This board was already brought into Project and its project still exists: open it, or delete it and reopen the board before bringing it over again.',
    ],
    'board_cambiata' => [
        'title' => 'Board changed',
        'detail' => 'The board changed after the preview: read project.passaggi.anteprima.crea again, check what is brought over and repeat the request with the new versione_board. Nothing was written.',
    ],
    'progetto_modificato' => [
        'title' => 'Project changed',
        'detail' => 'Someone wrote in the project after the hand-over (even a comment, a file or a CRM link): the hand-over can no longer be undone and nothing was written. To remove it, delete the project.',
    ],
    'passaggio_annullato' => [
        'title' => 'Hand-over already undone',
        'detail' => 'This hand-over was already undone: the project is gone and the board is back as it was. Nothing was written.',
    ],
    'documento_gia_creato' => [
        'title' => 'Document already created',
        'detail' => 'This template already has its document in the project: read the list again with project.progetti.documenti.elenca and open the existing one.',
    ],
    'documento_non_in_bozza' => [
        'title' => 'Document not in draft',
        'detail' => 'The document is not a draft or already has an issued version: this write is not allowed. Read it again with project.progetti.documenti.mostra.',
    ],
    'documenti_cambiati' => [
        'title' => 'Documents changed',
        'detail' => 'The documents of the phase are not the ones you read: one has been issued or reopened since. Read the gate again with project.progetti.gate.mostra and decide again.',
    ],
    'versione_non_emessa' => [
        'title' => 'Version not issued',
        'detail' => 'The document has no issued version: a link only shares what is issued. Issue it with project.progetti.documenti.versioni.crea and try again.',
    ],
    'condivisione_non_ammessa' => [
        'title' => 'Sharing not allowed',
        'detail' => 'The workspace settings do not allow this link: read them again with project.impostazioni.mostra, or share the link with members only.',
    ],
    'link_non_valido' => [
        'title' => 'Invalid link',
        'detail' => 'This link is no longer valid: it may have expired or been revoked, or the address is wrong. Ask whoever sent it for a new link.',
    ],
    'codice_errato' => [
        'title' => 'Wrong code',
        'detail' => 'The code is not the right one. Check the six digits you were given separately and try again.',
    ],
    'troppi_tentativi' => [
        'title' => 'Too many attempts',
        'detail' => '{0} Too many wrong codes for this link: try again now.|{1} Too many wrong codes for this link: try again in :secondi second.|[2,*] Too many wrong codes for this link: try again in :secondi seconds.',
    ],
    'documento_gia_in_bozza' => [
        'title' => 'Document already a draft',
        'detail' => 'The document is already a draft: write on that one. Read it again with project.progetti.documenti.mostra.',
    ],
    'chiusura_non_pronta' => [
        'title' => 'Not ready to close',
        'detail' => 'The project cannot be closed yet: manca says which closing items are not done.',
    ],
    'fuori_delega' => [
        'title' => 'Outside the delegation',
        'detail' => 'The plan is approved and this change goes beyond the project manager\'s delegation: nothing was written. motivi, cambi and effetto say why and by how much. Applying it takes a change request to whoever decides.',
    ],
    'piano_senza_date' => [
        'title' => 'Plan without a start date',
        'detail' => 'This gate approves the plan, and the project has no start date: a baseline without dates measures nothing. Set inizio with project.progetti.modifica.',
    ],
    'approvatore_non_disponibile' => [
        'title' => 'Approver not available',
        'detail' => 'The contact that must approve is gone (archived or anonymised) or no longer linked: nobody decides on behalf of someone who is not there. Link another contact with the approver role (board.schede.crm.crea), removing the old one first, and request again.',
    ],
    'approvatore_gia_indicato' => [
        'title' => 'Approver already set',
        'detail' => 'The Gate already has a contact linked with the approver role: only one is allowed. Remove the existing link with board.schede.crm.elimina, then link the new one.',
    ],
    'promemoria_gia_presente' => [
        'title' => 'Reminder already set',
        'detail' => 'There is already a reminder with that lead time on this item for its recipient: a second one is not created. The ones you receive or created are returned by the list method on the same path; to change one, remove it with the delete method. Do not repeat the request.',
    ],
    'lista_gia_esistente' => [
        'title' => 'List already exists',
        'detail' => 'This card already has its to-do list: a second one is not created. The list id is in `lista_id`; you also find it with board.todo.liste.elenca and `scheda_id`.',
    ],
    'collegamento_circolare' => [
        'title' => 'Circular link',
        'detail' => 'This write would close a loop: a card, or a row of a plan, would end up waiting for itself, directly or through others. Choose another link, or first remove the one that closes the loop.',
    ],
    'catena_troppo_lunga' => [
        'title' => 'Chain of links too long',
        'detail' => 'This link would stretch the chain of cards that wait for one another beyond 20 links, or the chain is too large to be checked: shorten the chain by removing a link, and try again.',
    ],
    'transizione_non_valida' => [
        'title' => 'Invalid state transition',
        'detail' => 'The requested state cannot be reached from the state the resource is in now: for a board, active goes to closed, closed goes to active or to trash, and trash goes to closed. A deal moves between stages only while it is open and not archived. A bank connection can be synced only while it is active, and renewed only when its consent needs renewing. A completed to-do is reopened with `board.todo.elementi.completamento.elimina` before you change its state.',
    ],
    'cursore_scaduto' => [
        'title' => 'Cursor expired',
        'detail' => 'The events after this point can no longer be read: read everything again and start over from the last event.',
    ],
    'versione_scaduta' => [
        'title' => 'Version expired',
        'detail' => 'The version is older than 30 days: the cards changed since then are no longer given in pieces. Read the board again from the start and continue from the version it gives you.',
    ],
    'corpo_troppo_grande' => [
        'title' => 'Request body too large',
        'detail' => 'The request body exceeds the maximum accepted size.',
    ],
    'dati_non_validi' => [
        'title' => 'Invalid data',
        'detail' => 'Some values are not valid: you find them in errors, with what is wrong and where they are.',
    ],
    'credenziali_non_valide' => [
        'title' => 'Invalid credentials',
        'detail' => 'The email or the password is not correct.',
    ],
    'chiave_idempotenza_riusata' => [
        'title' => 'Idempotency key reused',
        'detail' => 'This Idempotency-Key was already used with a different body: use a new key for a new request.',
    ],
    'chiave_gia_registrata' => [
        'title' => 'Key already registered',
        'detail' => 'This public key is already registered, in this or an earlier version: versions do not change. Register a new key.',
    ],
    'proposta_non_valida' => [
        'title' => 'Invalid proposal',
        'detail' => 'The proposal was not accepted: the signature or the data do not match. Nothing has changed.',
    ],
    'proposta_scaduta' => [
        'title' => 'Proposal expired',
        'detail' => 'The proposal has expired and can no longer be run: the assistant can make a new one. Nothing has changed.',
    ],
    'proposta_scartata' => [
        'title' => 'Proposal discarded',
        'detail' => 'The proposal was discarded and will not run. If it is still needed, ask the assistant again.',
    ],
    'proposta_gia_decisa' => [
        'title' => 'Proposal already decided',
        'detail' => 'The proposal has already run or failed: it can no longer be discarded. Nothing has changed.',
    ],
    'sospeso_dallo_staff' => [
        'title' => 'Suspended by staff',
        'detail' => 'The assistant was suspended by the Zeiras staff (or by the system): only staff can lift it. Nothing has changed. The Slack settings can still be changed.',
    ],
    'persona_diversa' => [
        'title' => 'Proposal for another person',
        'detail' => 'The proposal is for someone else: only they can say yes. Nothing has changed.',
    ],
    'troppe_richieste' => [
        'title' => 'Too many requests',
        // Una scelta plurale sui secondi di Retry-After, che RendeProblemi riempie (T7.1, D19).
        'detail' => '{0} Too many requests in a short time: try again now.|{1} Too many requests in a short time: try again in :secondi second.|[2,*] Too many requests in a short time: try again in :secondi seconds.',
    ],
    'troppi_codici_invito' => [
        'title' => 'Too many invitation codes',
        // Retry-After in secondi come troppe_richieste (#4166): il blocco dura 15 minuti dal quinto codice sbagliato.
        'detail' => '{0} Too many wrong invitation codes: try again now.|{1} Too many wrong invitation codes for this email or from this network: try again in :secondi second.|[2,*] Too many wrong invitation codes for this email or from this network: try again in :secondi seconds.',
    ],
    'troppi_codici_collegamento' => [
        'title' => 'Too many link codes',
        // Retry-After in secondi come troppi_codici_invito (#4288): il blocco dura 15 minuti dal quinto codice sbagliato.
        'detail' => '{0} Too many wrong link codes: try again now.|{1} Too many wrong link codes: try again in :secondi second.|[2,*] Too many wrong link codes: try again in :secondi seconds.',
    ],
    'errore_interno' => [
        'title' => 'Internal error',
        'detail' => 'An unexpected error occurred and the request was not completed: try again later.',
    ],
    'servizio_non_disponibile' => [
        'title' => 'Service unavailable',
        'detail' => 'The service is temporarily unavailable: try again later.',
    ],
    'turnstile_non_disponibile' => [
        'title' => 'Turnstile check unavailable',
        'detail' => 'The Turnstile check cannot be done right now: do it again and retry shortly.',
    ],
    'fatturazione_non_disponibile' => [
        'title' => 'Invoicing not available',
        'detail' => 'The invoicing linked to the CRM is not available for this workspace: the program does not exist for its company. The method wrote nothing.',
    ],
    'fatturazione_gia_collegata' => [
        'title' => 'Invoicing already linked',
        'detail' => 'This workspace already has an invoicing program linked. Unlink it with crm.integrazioni.fatturazione.collegamento.elimina before linking a new one. The method wrote nothing.',
    ],
    'programma_non_raggiungibile' => [
        'title' => 'Invoicing program unreachable',
        'detail' => 'The invoicing program is not answering or refused the request: try again shortly. The method wrote nothing.',
    ],
    'banca_non_raggiungibile' => [
        'title' => 'Bank connection unreachable',
        'detail' => 'The service that connects the bank is not answering or refused the request: try again shortly. The method wrote nothing.',
    ],
    'fatturazione_non_collegata' => [
        'title' => 'Invoicing not linked',
        'detail' => 'This workspace has no invoicing program linked: link one with crm.integrazioni.fatturazione.autorizzazione.crea and crm.integrazioni.fatturazione.collegamento.crea. The method wrote nothing.',
    ],
    'fattura_gia_emessa' => [
        'title' => 'Invoice already issued',
        'detail' => 'The invoice for this installment or purchase has already been issued, or so has one of the other (a purchase and its installments are not invoiced twice). The number is on the installment or the purchase. The method wrote nothing.',
    ],
    'slot_non_pieno' => [
        'title' => 'The slot is not full',
        'detail' => 'This slot still has free places: the waiting list is not needed, book directly with io.prenotazioni.crea. The method wrote nothing.',
    ],
    'lista_chiusa' => [
        'title' => 'Waiting list closed',
        'detail' => 'The waiting list for this slot is closed: it closes 2 hours before the start. The method wrote nothing.',
    ],
    'gia_in_lista' => [
        'title' => 'Already on the waiting list',
        'detail' => 'The person is already on the waiting list for this slot. The method wrote nothing: read the entry again with io.attese.mostra.',
    ],
    'offerta_scaduta' => [
        'title' => 'Offer expired',
        'detail' => 'The offer for the place has expired, or the place is no longer offered to this entry: it can no longer be confirmed. The method wrote nothing. If the list is still open, the entry keeps waiting for the next free place.',
    ],
    'nessun_destinatario' => [
        'title' => 'No recipients',
        'detail' => 'This slot has no confirmed booking: there is nobody to write to. The method wrote nothing and the send does not count towards the daily limit.',
    ],
    'api_non_attiva' => [
        'title' => 'API not open',
        'detail' => "Zeiras' API is not open in this workspace: service keys cannot be created. Zeiras staff opens it, not the workspace. The method wrote nothing.",
    ],
    'ambito_non_consentito' => [
        'title' => 'Scope not allowed',
        'detail' => 'This service key cannot call this method: it only opens the read methods of the modules in its scopes. The method wrote nothing.',
        'varianti' => [
            'ambito_scrittura' => 'This key does not have the scope this operation needs: it needs :ambito. The method wrote nothing.',
            'ambito_lettura' => 'This key does not have the scope this operation needs: it needs :ambito.',
            'nessun_ambito' => "No scope of a service key opens this operation: it needs a person's access.",
        ],
    ],
    'ambito_non_concesso' => [
        'title' => 'Scope not granted',
        'detail' => "This key does not have the scope of this app: an agent's key only opens the apps in its scopes. The method wrote nothing.",
    ],
    'chiave_gia_in_rotazione' => [
        'title' => 'Key already rotating',
        'detail' => 'This key has already been rotated: the new one is in use and the old one is valid only until it expires. The method wrote nothing.',
    ],
    'chiave_agente_gia_attiva' => [
        'title' => 'This agent already has a key',
        'detail' => 'This agent already has a live key: it has only one, for all its projects. To change it, rotate it (`aiboard.agents.keys.rotation.crea`), or revoke it and create another. The method wrote nothing.',
    ],
    'agente_con_sottoagenti' => [
        'title' => 'This agent has subagents',
        'detail' => 'This agent has subagents that report to it: it cannot be deleted while they exist. Move them first (`aiboard.agents.modifica`, field `risponde_a`) or delete them. The method wrote nothing.',
    ],
    'epic_con_figli_aperti' => [
        'title' => 'This epic has open children',
        'detail' => 'This epic has child assignments that are not finished (to do, in progress, waiting or blocked): it cannot be archived while they exist. Finish or archive them first. Nothing was written.',
    ],
    'accesso_esistente' => [
        'title' => 'Access already granted',
        'detail' => 'This agent already has an access to this project (or this board): change the existing one with `aiboard.agents.accesses.modifica`. The method wrote nothing.',
    ],
    'team_dell_agente_esistente' => [
        'title' => "Team already the agent's",
        'detail' => 'The agent is already in this team: there is nothing to add. The method wrote nothing.',
    ],
    'team_principale_dell_agente' => [
        'title' => "The agent's main team",
        'detail' => "This is the agent's main team: it can't be removed, because the agent can't be left without a team. The main team is the one the agent was created with and it does not change; only a team added later can be removed. The method wrote nothing.",
    ],
    'team_incompleto' => [
        'title' => 'Team not ready',
        'detail' => 'To assign the goal the team must be active and have at least one phase and one director. The method wrote nothing.',
    ],
    'incarico_esistente' => [
        'title' => 'Assignment already open',
        'detail' => 'This project already has an unfinished assignment (neither `fatto` nor `passato`): finish that one before assigning another. The method wrote nothing.',
    ],
    'riferimento_esterno_diverso' => [
        'title' => 'External reference already used with a different body',
        'detail' => 'This external reference already belongs to a resource of the workspace, created with a different body than this one: its id is in the response, in `persona_id`, `acquisto_id` or `pagamento_id` depending on the resource. Nothing was written. For the same reference send the same body as before (and get the resource as it is now), or use another reference.',
    ],
    'riferimento_esterno_chiuso' => [
        'title' => 'External reference closed',
        'detail' => 'This external reference stays taken by an archived or anonymised resource: it is not reused and the response does not say which one. Nothing was written. Use another reference.',
    ],
    'abbonamento_sconosciuto' => [
        'title' => 'Unknown subscription',
        'detail' => 'No sale in this workspace carries the given external subscription (or none was running on the event date). Nothing was written. Check `sistema` and `id`, or record the sale first with `abbonamento_esterno`.',
    ],
    'bozza_gia_aperta' => [
        'title' => 'Draft already open',
        'detail' => 'This workspace already has an open draft of this type: its id is in `bozza_id`, an extra field of the problem. Carry on with that one (rows and header) instead of opening another. The method wrote nothing.',
    ],
];
