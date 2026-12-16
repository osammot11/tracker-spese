# Server MCP del Tracker Spese

Il tracker espone un endpoint **MCP Streamable HTTP** direttamente dal sito Laravel. ChatGPT e Claude lo raggiungono tramite l'URL HTTPS della VPS. Il server usa i modelli e il database del tracker, senza processi aggiuntivi.

## Attivazione sulla VPS

1. Verifica che il sito usi HTTPS e che la VPS abbia già ricevuto l'ultima versione del codice.
2. Genera un token casuale sul server:

   ```sh
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

3. Aggiungi il valore ottenuto nel `.env` **della VPS**:

   ```dotenv
   MCP_ACCESS_TOKEN=IL_TOKEN_CASUALE_DA_64_CARATTERI
   MCP_ALLOWED_ORIGINS=https://chatgpt.com,https://claude.ai
   ```

   Conserva questo token come una password: chi conosce l'URL completo può leggere e modificare i dati del tracker. Non commetterlo in Git, non condividerlo in chat e limita o oscura la registrazione del percorso `/mcp/` nei log del web server.

4. Ricarica la configurazione Laravel:

   ```sh
   php artisan optimize:clear
   php artisan config:cache
   ```

5. L'URL da inserire in ChatGPT e Claude è:

   ```text
   https://TUO-DOMINIO/mcp/IL_TOKEN_CASUALE_DA_64_CARATTERI
   ```

   Il token non appare nella documentazione o nella risposta del server. Un URL errato restituisce 404.

## Collegamento a ChatGPT

Apri [ChatGPT Plugins](https://chatgpt.com/plugins), scegli **Add custom MCP server**, seleziona **Server URL** e incolla l'URL HTTPS completo. Scegli **No authentication**: l'URL casuale è la credenziale del server. Crea e installa il plugin privato. In una nuova chat, selezionalo con `@` e prova una lettura: “Mostrami le categorie del Tracker Spese”.

ChatGPT supporta [server MCP personalizzati tramite Streamable HTTP](https://developers.openai.com/api/docs/guides/custom-mcp-server). L'endpoint restituisce JSON-RPC e non usa la vecchia API REST `/api/v1`.

## Collegamento a Claude

Per un account Free, Pro, Max o Ultra, apri [Customize > Connectors](https://claude.ai/customize/connectors), scegli **Add custom connector** e inserisci il nome “Tracker Spese” e lo stesso URL HTTPS completo usato per ChatGPT. Scegli **No sign-in**; non configurare OAuth o request headers. Aggiungi il connettore, poi abilitalo nella conversazione tramite **+ > Connectors** e prova una lettura, ad esempio “Mostrami le categorie del Tracker Spese”.

Nei piani Team ed Enterprise, un Owner aggiunge il connettore in [Organization settings > Connectors](https://claude.ai/admin-settings/connectors); i membri lo abilitano dal proprio account. Claude raggiunge l'endpoint dalla propria infrastruttura, quindi il dominio deve essere raggiungibile pubblicamente via HTTPS. Consulta la [guida ufficiale ai connettori personalizzati](https://claude.com/docs/connectors/custom/add-unlisted).

**Sicurezza:** con **No sign-in**, il token nel percorso dell'URL è la credenziale. Non condividere l'URL completo e oscura `/mcp/…` nei log di accesso. Questa configurazione è per un tracker personale; per dare accesso a più utenti con permessi separati occorre aggiungere OAuth. I request headers di Claude sono [disponibili solo in beta per alcune organizzazioni](https://claude.com/docs/connectors/custom/add-unlisted#authenticate-with-request-headers), quindi non sono richiesti qui.

## Strumenti disponibili

| Lettura | Scrittura |
| --- | --- |
| `get_monthly_overview`, `get_annual_report` | `create_transaction`, `update_transaction`, `delete_transaction` |
| `list_transactions`, `list_categories` | `create_category`, `update_category`, `delete_category`, `create_subcategory`, `delete_subcategory` |

Gli importi sono in euro e le date sono `YYYY-MM-DD`. Prima di creare una transazione usa `list_categories` per ottenere `category_id`. Prima di modificare o eliminare una transazione usa `list_transactions` per verificare l'ID. `delete_category` elimina anche le transazioni della categoria per effetto della cascata del database e richiede `confirm_delete: true`.

## Verifica locale

I test non modificano i dati personali:

```sh
php artisan test tests/Feature/TrackerMcpTest.php tests/Feature/TrackerMcpHttpTest.php
```

Il comando `php artisan mcp:serve` e lo script `mcp/start.sh` restano disponibili per client MCP **locali** che usano stdio; ChatGPT e Claude usano l'endpoint HTTPS sopra.

## Fondo vacanze

Nel tracker, apri **Fondo vacanze** per consultare lo storico, accantonare denaro o prelevarlo. I movimenti del fondo sono trasferimenti interni e non entrano nei totali di spese ed entrate. Quando paghi un biglietto o un hotel, registra il pagamento come spesa. Se lo copri con il fondo, registra anche il prelievo per aggiornare il saldo accantonato.

| Strumento MCP | Uso |
| --- | --- |
| `get_vacation_fund` | Saldo in euro e storico paginato con `limit` e `offset`. |
| `record_vacation_fund_movement` | Accantonamento (`deposit`) o prelievo (`release`). Richiede importo positivo e data. Il prelievo non può superare il saldo. |
| `update_vacation_fund_deposit` | Modifica importo, data, descrizione o note di un accantonamento. |
| `delete_vacation_fund_deposit` | Elimina un accantonamento usando l'ID del movimento e `confirm_delete: true`. |
| `reclassify_expense_as_vacation_saving` | Sposta una spesa già registrata nel fondo usando il suo ID e una conferma esplicita. |

Dallo storico del fondo, scegli **Modifica o elimina** sulla riga dell'accantonamento. Una riduzione o eliminazione è possibile se il saldo rimane almeno a zero. Eliminare un accantonamento riclassificato rimuove il movimento dal fondo senza ripristinare la spesa originaria.

Per sistemare uno storico, apri **Transazioni**, individua una voce che rappresentava un accantonamento e scegli **Al fondo**. Solo dopo la conferma la voce esce dai totali storici delle spese. La migrazione crea un fondo vuoto e lascia le transazioni esistenti al loro posto.

Per distribuire questa versione, esegui `php artisan migrate --force` e rigenera gli asset con `npm run build` nella procedura di deploy. Dopo l'aggiornamento, aggiorna l'elenco degli strumenti nel client MCP.
