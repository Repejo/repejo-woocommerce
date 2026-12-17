# Repejo för WooCommerce

WordPress-tillägg som kopplar ihop WooCommerce med Repejo.

Tillägget lägger till tre betalsätt i WooCommerce-kassan: **Kort** (med Apple
Pay och Google Pay när webbläsaren kan), **Swish** och **Faktura** (bara för
företag). Köparen betalar i Repejos betalformulär direkt i kassan, och ordern
markeras som betald när Repejo meddelar det.

> **Status:** Fungerar med den klassiska kassan (kortkoden
> `[woocommerce_checkout]`). Block-kassan stöds inte ännu, och tillägget
> anmäls som inkompatibelt med den så att WooCommerce varnar.

---

## Installation

> **Bra att veta:** Du behöver vara inloggad i WordPress som
> **administratör**, och **WooCommerce måste vara installerat och aktiverat**
> innan du installerar det här tillägget.

1. Öppna sidan med färdiga versioner:
   **<https://github.com/Repejo/repejo-woocommerce/releases>**
2. Klicka på den **översta (senaste) versionen**.
3. Under rubriken **"Assets"**, ladda ner **`repejo-woocommerce.zip`**.

   > ⚠️ Ladda **inte** ner via den gröna **"Code"**-knappen eller
   > **"Source code (zip)"**. Där saknas delar som behövs för automatiska
   > uppdateringar.

4. I WordPress: **Tillägg → Lägg till nytt tillägg → Ladda upp tillägg**.
5. Välj zip-filen, klicka **"Installera nu"** och sedan **"Aktivera tillägg"**.

## Inställningar

Under **WooCommerce → Inställningar → Betalningar** finns tre betalsätt:
**Repejo – kort**, **Repejo – Swish** och **Repejo – faktura**. Kopplingen
till Repejo ställer du in en gång, under **Repejo – kort**. Swish och faktura
har bara Aktivera, Namn i kassan och Beskrivning, och använder kortets
koppling.

Aktivera bara de betalsätt som checkouten i Repejo erbjuder. Tillägget frågar
inte Repejo om det; ett betalsätt som checkouten saknar visar "Betalsättet går
inte att använda här" i kassan.

| Inställning (Repejo – kort) | Vad du fyller i |
| --- | --- |
| Aktivera | Bocka i när resten är ifyllt. |
| Namn i kassan | Namnet på betalsättet, till exempel "Kort". |
| Text på köpknappen | Till exempel "Betala". |
| Miljö | **Produktion** (app.repejo.se) eller **Test** (test.repejo.se). |
| API-nyckel | Skapa nyckeln i Repejo under **Inställningar → API-nycklar**. |
| Checkout-id | Id för engångscheckouten i Repejo som tar emot betalningarna (`chk_…`). |
| Checkoutens kortkod | Koden i checkoutens länk, till exempel `AbC12` i `https://app.repejo.se/s/AbC12`. |
| Webhook-hemlighet | Hemligheten som Repejo visar för webhooken (se nedan). |

API-nyckeln och webhook-hemligheten visas aldrig igen efter att du sparat dem.
Lämna fältet tomt för att behålla det sparade värdet.

Om betalsättet är aktiverat men något saknas visar wp-admin en röd ruta som
säger vad som saknas.

### Webhook

Repejo meddelar butiken när en betalning är klar. Lägg in webhooken i Repejo:

1. I Repejo: **Inställningar → Webhooks → Lägg till webhook**.
2. **URL:** butikens adress följt av `/wp-json/repejo/v1/webhook`, till exempel
   `https://www.example.se/wp-json/repejo/v1/webhook`. Den exakta adressen
   står också på inställningssidan i WooCommerce.
3. Välj händelserna `payment_session.succeeded`,
   `payment_session.awaiting_payment`, `payment_session.expired`,
   `payment_session.cancelled`, `receivable.updated` och
   `receivable.deleted`.
4. Klicka **Skapa**, sedan **Visa** vid **Secret**, och klistra in hemligheten
   i fältet **Webhook-hemlighet** i WooCommerce.

Webhooken gör så här med ordern:

| Händelse i Repejo | Ordern i WooCommerce |
| --- | --- |
| Betalningen lyckades | Betald (Behandlas). Kommer betalningen efter att ordern avbrutits, blir ordern betald igen och lagret räknas ned på nytt. |
| Faktura skapad | Väntar (on-hold) tills fakturan är betald. |
| Fakturan betald | Betald. |
| Fakturan borttagen i Repejo | Avbruten, med en anteckning, om ordern väntar på betalning. Lagret räknas upp igen. |
| Betalningen krediterad i Repejo | Återbetald, med en anteckning. Pengarna betalas tillbaka i Repejo, inte i WooCommerce. |
| Betalsessionen gick ut eller avbröts | Avbruten, om ordern fortfarande väntar på betalning. |

Om beloppet eller valutan i Repejo inte stämmer med ordern sätts ordern på
**Väntar** med en anteckning i stället för att bli betald.

### Apple Pay

Klicka **Registrera domän för Apple Pay** på inställningssidan när API-nyckeln
är sparad. Repejo registrerar då butikens domän så att Apple Pay visas i
kassan.

### Företag

Kassan får en ruta **Jag handlar som företag**. När köparen bockar i den visas
**Företagsnamn** och **Organisationsnummer** (NNNNNN-NNNN, kontrolleras med
kontrollsiffra), och betalsättet **Faktura** visas i listan. Bockar köparen
ur rutan försvinner Faktura igen. En order med faktura väntar (on-hold) tills
fakturan är betald.

### Hämta adress via personnummer

Bocka i **Hämta adress via personnummer** för att låta köparen fylla i sin
adress med personnumret. Det fungerar bara när butiken ligger i Sverige och
Repejo har slagit på adressuppslaget för checkouten. Kontakta Repejo för det.

Kassan får då fältet **Personnummer** med knappen **Hämta adress** överst bland
faktureringsuppgifterna. Fältet är frivilligt. Adressen hämtas bara när köparen
klickar på knappen eller trycker Enter.

- Köparen ser namn och adress delvis dolda, till exempel `A****s S******n`.
  Butiken skickar aldrig de riktiga uppgifterna till webbläsaren.
- Adressfälten döljs. **Ändra adress** tar bort den hämtade adressen och visar
  fälten igen.
- När köparen betalar fyller butiken i den riktiga adressen på ordern. Har
  köparen ändrat personnumret efter hämtningen används inte den hämtade
  adressen.
- Personnumret sparas inte på ordern.
- En köpare kan hämta adresser 5 gånger per besök, och 20 gånger per timme från
  samma IP-adress. Repejo har en egen gräns per organisation.
- Går det inte att hämta adressen visas ett meddelande, och köparen fyller i
  adressen själv.

### WP Rocket

Betalformuläret slutar fungera om WP Rocket fördröjer dess skript. Under
**WP Rocket → Filoptimering → Fördröj JavaScript-körning**, lägg till i listan
över undantag:

```
js.stripe.com
/assets/checkout.js
repejo-woocommerce
```

"Läs in JavaScript uppskjutet" (defer) fungerar och behöver inga undantag.

### Loggar

Tillägget loggar under **WooCommerce → Status → Loggar**, källa `repejo`.
Loggen innehåller order- och sessions-id, aldrig personuppgifter, nycklar
eller hemligheter.

## Uppdateringar

När tillägget är installerat dyker nya versioner upp under **Tillägg** med en
**"Uppdatera nu"**-länk, precis som för andra tillägg.

---

## Hur det fungerar

| Del | Ansvar |
| --- | --- |
| `Plugin` | Startar komponenterna på `plugins_loaded`. WooCommerce-beroende delar registreras bara om WooCommerce är aktivt. |
| `Dependencies` | Visar en felruta i wp-admin om WooCommerce saknas. |
| `Compatibility` | Deklarerar stöd för HPOS (`custom_order_tables`) och att block-kassan (`cart_checkout_blocks`) inte stöds. |
| `Updater` | Ett-klicks-uppdatering i wp-admin via GitHub Releases. |
| `Gateway` | Det som de tre betalsätten delar: `is_available()`, `payment_fields()` och `process_payment()`. |
| `Gateways\CardGateway`, `Gateways\SwishGateway`, `Gateways\InvoiceGateway` | Betalsätten `repejo` (kort, med kopplingens inställningar), `repejo_swish` och `repejo_invoice` (bara när köparen handlar som företag). |
| `Settings` | Läser inställningarna för de delar som körs utanför `Gateway`, och vilket betalsätts-id som hör till vilken metod (`card`, `swish`, `invoice`). |
| `Admin` | Rutan om saknade inställningar och "Registrera domän för Apple Pay". |
| `Checkout\ClassicCheckout` | Lägger `<repejo-payment>` i kassan och på sidan "Betala för order", beloppet som checkout-fragment och AJAX-anropet för "Betala för order". |
| `Company\CompanyFields`, `Company\OrganisationNumber` | "Jag handlar som företag" och kontrollen av organisationsnumret. |
| `Address\AddressLookup` | Fältet Personnummer, AJAX-anropen för att hämta och ta bort adressen och att fylla i den riktiga adressen när köparen betalar. |
| `Address\FetchedAddress`, `Address\Mask`, `Address\LookupLimits`, `Address\LookupMessage` | Den hämtade adressen, de dolda tecknen, gränserna per besök och IP-adress och felmeddelandena (rena funktioner). |
| `Order\SessionPayloadBuilder` | Ordern som anrop till `POST /api/v1/payment_session` (ren funktion). |
| `Order\PaymentSessions` | Skapar betalsessionen, avbryter föregående försök och läser sessionens status. |
| `Webhook\SignatureVerifier`, `Webhook\EventMapper` | Kontrollerar `Repejo-Signature` och bestämmer vad en händelse gör med ordern (rena funktioner). |
| `Webhook\WebhookController` | `POST /wp-json/repejo/v1/webhook`. |
| `ThankYou` | Visar betalningens status på tacksidan om ordern inte är betald ännu. |
| `assets/js/element.js` | Den enda filen som känner till `<repejo-payment>`s gränssnitt. |
| `assets/js/checkout.js` | Placerar betalformuläret och kör betalningen i kassan och på "Betala för order". |

### Så fungerar kassan

WooCommerce byter ut betalsätten (`#payment`) varje gång kassan uppdateras,
till exempel när köparen ändrar adress. Betalformuläret skulle då laddas om.
Därför ritas `<repejo-payment>` en gång utanför `#payment`
(`woocommerce_review_order_after_payment`) och läggs med CSS ovanpå en tom
plats (`.repejo-slot[data-repejo-gateway="<id>"]`) i det valda betalsättet.
Elementets attribut `method` (`card`, `swish` eller `invoice`) följer det
valda betalsättet, så elementet visar bara den metoden. Beloppet kommer som
ett checkout-fragment (`#repejo-amount`). På sidan "Betala för order" har
varje betalsätt ett eget element i sin plats.

Att flytta elementet in i platsen skulle ladda om Stripes iframes. I
stället styr osynliga fokusstopp (`.repejo-focus-guard`) tabbordningen så att
den följer skärmen: Tab från Repejo-valet går in i betalformuläret, Tab ut ur
formuläret går till det som står under det i `#payment`, och Shift-Tab går
samma väg tillbaka. När ett annat betalsätt är valt är formuläret `inert`.

När köparen klickar på köpknappen kontrollerar skriptet formuläret
(`validate()`), skickar kassan, och servern skapar ordern och en betalsession i
Repejo. Svaret pekar på `#repejo-pay`, så sidan ligger kvar medan skriptet
anropar `pay()`. Medan `pay()` pågår är kassan låst så att den inte kan
skickas två gånger, men betalformuläret ligger ovanpå låsningen: köparen kan
avbryta Swish, skriva in ett mobilnummer eller byta betalsätt. Lyckas
betalningen går köparen till tacksidan; annars visas ett fel och köparen kan
försöka igen. Ett nytt försök avbryter föregående session i Repejo.

Anropet som skapar sessionen har en `Idempotency-Key` (`<order_key>-<försök>`).
Fick anropet inget svar och skickas samma innehåll igen, används samma nyckel,
så att Repejo inte skapar en andra session. Ett nytt försök, efter en skapad
session eller med ändrat innehåll, får en ny nyckel.

## Utveckling

- PHP ≥ 7.4, WordPress ≥ 6.5, WooCommerce ≥ 8.2. Inget byggsteg.
- Läs och skriv alltid ordrar via `wc_get_order()` / `WC_Order`, aldrig via
  post meta. Annars bryts HPOS-stödet som `Compatibility` deklarerar.
- En vanlig git-checkout fungerar; uppdateringskontrollen (PUC) är avstängd
  tills `vendor/` finns (`composer install`).

### Lokal miljö

```sh
docker compose up -d
docker compose run --rm setup
```

WordPress med WooCommerce körs då på <http://localhost:8081> (admin / admin),
med butiken inställd på Sverige och SEK, den klassiska kassan, tre produkter
(290, 25 och 50 kr), banköverföring som andra betalsätt och Repejos tre betalsätt aktiverade
med utvecklingsvärden (webhook-hemlighet `dev-webhook-secret`). Port 8081 gör att
miljön kan köras samtidigt som `repejo-wp-plugin` (8080). Källkoden är
monterad i containern, så ändringar syns direkt.

`dev/mu-plugins/` monteras bara i den lokala miljön:

- `repejo-dev-defer.php` lägger `defer` på alla skript när kakan
  `repejo_defer=1` finns, som WP Rocket gör.
- `repejo-dev-api-mock.php` svarar på tilläggets anrop till Repejo när
  `wp option update repejo_dev_mock_api yes` är satt. Sessionens status styrs
  med `repejo_dev_mock_session_status`.
- `repejo-dev-local-repejo.php` pekar tillägget mot en lokal Repejo-server när
  `repejo_dev_repejo_port` är satt.
- `repejo-dev-webhook-log.php` skriver varje webhook till
  `wp-content/repejo-webhooks.log` när `repejo_dev_log_webhooks` är `yes`.
- `repejo-dev-keep-unpaid-orders.php` hindrar WooCommerce från att avbryta
  obetalda ordrar när `repejo_dev_keep_unpaid_orders` är `yes`, så att bara
  Repejos `payment_session.expired` kan göra det.

### Tester

```sh
composer install
vendor/bin/phpunit
```

Testerna täcker de rena klasserna: orderns mappning till API-anropet,
signaturkontrollen, vad en webhook-händelse gör med ordern,
organisationsnumret och API-klienten. CI (`.github/workflows/ci.yml`) kör
`php -l` och PHPUnit på PHP 7.4 och 8.2.

### E2E-tester

`e2e/` kör köpen i en riktig WooCommerce (Docker-miljön ovan) mot en lokal
Repejo-utvecklingsserver, med Playwright: de tre betalsätten Kort, Swish och
Faktura, rabatt, adress via personnummer, kreditering, borttagen faktura,
utgången session och felfallen. Stripe.js byts
mot en attrapp, och ett kortköp blir betalt av en signerad
`payment_intent.succeeded` som testet skickar till Repejo.

Starta först Repejos utvecklingsserver (port 4240, merchant-simulatorn på
4241). Sedan, från `e2e/`:

```sh
npm ci
npx playwright install chromium
REPEJO_DIR=~/code/repejo REPEJO_PORT=4240 REPEJO_SIM_PORT=4241 ./setup.sh
npx playwright test
```

`setup.sh` startar butiken, skapar checkouten "E2E WooCommerce" med
adressuppslag och en webhook i Repejo (`repejo-setup.exs` via
`task run-script-attached`), slår på alla tre betalsätten och skriver värdena
till `e2e/.env.local`. Adressuppslaget svarar från Repejos NuSvar-attrapp. Den går att köra igen.
Inga nycklar eller lösenord ligger i det här repot: Stripes webhook-hemlighet
och inloggningen till Repejos back office läses från `REPEJO_DIR`.

Testerna körs ett i taget (en butik). Hela sviten tar ungefär fyra minuter;
Swish på datorn och den utgångna sessionen väntar en minut var. Sviten körs
inte i CI, eftersom den behöver en Repejo-server.

## Release

`Updater` använder [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) mot detta repos **GitHub Releases**.

```sh
# Höj Version-headern i repejo-woocommerce.php och REPEJO_WC_VERSION, commita.
git tag v0.1.0
git push origin v0.1.0
```

`.github/workflows/release.yml` bygger då en zip **med `vendor/`** och bifogar
den som release-asset. Kundernas WordPress upptäcker releasen och erbjuder
ett-klicks-uppdatering.

## Licens

GPL-2.0-or-later. Se [LICENSE](LICENSE).
