# Player name lookup by ID — Free Fire and PUBG Mobile

A PHP package ready to drop into a Laravel project, with a fallback provider chain, caching and error handling.

**The summary before anything else:** no free source works reliably from an ordinary server. The two official sources (Garena shop2game and Midasbuy) work only in a real browser, and the free APIs that scrape them return empty names or fall over. The measurements are below, and the code covers both cases: it works when the source allows it, and it says "unverified" instead of "account not found" when the source refuses.

---

## 1. Files

```
player-verify/
├── bootstrap.php                 loading without Composer
├── composer.json                 PSR-4 + Laravel auto-discovery
├── config/player-verify.php      Laravel configuration
├── src/
│   ├── Contracts/PlayerIdVerifier.php   the required interface: verify(string $game, string $playerId): array
│   ├── Contracts/GameProvider.php
│   ├── Contracts/CacheStore.php
│   ├── PlayerVerifyManager.php   the chain + cache + try/catch
│   ├── Factory.php               builds the manager from a config array
│   ├── Providers/
│   │   ├── Shop2GameProvider.php     Garena official (Free Fire)
│   │   ├── CodashopProvider.php      Codashop (Free Fire, per country)
│   │   ├── MidasbuyProvider.php      Midasbuy (PUBG Mobile)
│   │   ├── EvogamestoreProvider.php  GameCheck, with a key
│   │   └── GameIdCheckerProvider.php GameIDChecker, with a key
│   ├── Support/Http.php          cURL + cookies + timeout
│   ├── Support/ArrayCache.php
│   └── Laravel/                  ServiceProvider + Laravel cache
├── examples/PlayerVerifyController.php
└── tests/
    ├── unit.php                  offline checks
    └── run.php                   a real check against the live source
```

## 2. Installing into Laravel

```bash
# copy the player-verify folder into the project, or wire it as a path repository
composer dump-autoload
php artisan vendor:publish --tag=player-verify-config
```

`.env`:

```dotenv
PLAYER_VERIFY_DRIVER=shop2game,codashop
PLAYER_VERIFY_TIMEOUT=6
PLAYER_VERIFY_CACHE_TTL=600

# if you use a provider that needs a key
PLAYER_VERIFY_KEY=
PLAYER_VERIFY_URL=

# optional: cookie + client id for the shop2game provider (both must come from the server's own IP)
PLAYER_VERIFY_SHOP2GAME_COOKIE=
PLAYER_VERIFY_SHOP2GAME_CLIENTID=

# optional: Midasbuy session values, if you want to try the direct PUBG path
PLAYER_VERIFY_MIDASBUY_KEY=
PLAYER_VERIFY_MIDASBUY_IV=
PLAYER_VERIFY_MIDASBUY_CTOKEN=
```

In a controller:

```php
use PlayerVerify\Contracts\PlayerIdVerifier;

public function check(Request $request, PlayerIdVerifier $verifier)
{
    $result = $verifier->verify('freefire', $request->input('player_id'));

    // $result = [
    //   'found' => true, 'nickname' => '...', 'region' => 'EG', 'provider' => 'shop2game',
    //   'code' => 'SUCCESS', 'message' => '...', 'cached' => false, 'attempts' => [...]
    // ]
}
```

Without Laravel (plain hosting):

```php
require 'player-verify/bootstrap.php';

$verifier = PlayerVerify\Factory::make([
    'driver' => 'shop2game,codashop',
    'timeout' => 6,
]);

$result = $verifier->verify('freefire', '608823917');
```

## 3. Rules the interface has to follow

| code | Meaning | What the customer is told |
|---|---|---|
| `SUCCESS` | the name was found | show the name and ask for confirmation before payment |
| `NOT_FOUND` | a trusted source said the account does not exist | "check the ID" |
| `UNVERIFIED` | our sources cannot answer right now | "we cannot confirm right now, we will check before fulfilling" |
| `RATE_LIMITED` | the source's limit was reached | same as UNVERIFIED |
| `INVALID_INPUT` | the ID is the wrong shape | "the ID is digits only, 6 to 15 of them" |

`UNVERIFIED` is not a failure and not "the account does not exist". Turning it into "not found" loses a real customer because of a third party's outage. The code does this automatically.

## 4. Measurements (25 December 2025)

| Source | Key? | Actual result | Fit for a server? |
|---|---|---|---|
| shop2game.com (Garena official) | no | works in a browser, returned a real name | no: DataDome 403 |
| Midasbuy getCharac (PUBG) | no | the encryption is accepted, but ret 1101 "risk verify" | no |
| Codashop initPayment | no | answers 200, but "Topup region blocked" for Egypt | depends on the country |
| GoPay Games | no | "Unknown User" for known Free Fire IDs | no (Indonesia only) |
| GameCheck (evogamestore) | free key | a key is required, 10 checks/day, and the source was down with 503 | narrow limits |
| GameIDChecker (web) | no | returned valid:false for real IDs, and 502 for PUBG | no |
| GameIDChecker (RapidAPI) | key | 300 free per month, Pro $4.99 = 300k/month | yes |
| Volsever | key | sells a paid "Shop2Game MENA Automation" | yes |

### Evidence of the names returned

- **Free Fire** `608823917` → the store's own shop name — from shop2game.com (the official top-up centre, Egypt); screenshot attached in the original report.
- **PUBG Mobile** `5920831844` → `Khalid1100` — from midasbuy.com (Egypt page); screenshot attached.

Both worked in a real browser. The same requests from a server (PHP/cURL) were refused.

## 5. The limitations, plainly

**shop2game**: protected by DataDome. The `datadome` cookie is bound to the IP, so taking it from another machine will not work. The only stable route: run a browser (headless Chrome) on the same server, or take a cookie from the server's own IP. Terms: ordinary top-up use, not bulk querying.

**Midasbuy**: the page runs a Tencent risk SDK (Aegis) and sends a device fingerprint. Any request from outside a browser returns `ret 1101`. The values in the code (key/IV/ctoken) are accepted, but the gateway refuses. A clean Egyptian server IP might get through, and might stay refused.

**Codashop**: there is no Egypt or Middle East branch for Free Fire, so it returns "region blocked" for Egyptian accounts. Useful if your customers are in Indonesia, Malaysia or the Philippines.

**GameCheck**: 10 checks per key per day, and 5 per minute. Not suitable for a store with visitors.

**GameIDChecker (no key)**: 5 requests per minute per IP, and it returned `valid:false` for IDs that do exist. Its negative answer is not evidence.

**Free public sources in general**: any endpoint built on querying a third party's shop can be closed or changed without notice. That is what makes people sell paid "automation".

## 6. The cheapest paid option

| Offer | Price | Limit |
|---|---|---|
| GameIDChecker via RapidAPI | $0 | 300 requests/month |
| GameIDChecker Pro | $4.99/month | 300,000 requests/month |
| PUBG Global CheckID Pro | $4.99/month | 1,500 requests/day |
| PUBG Global CheckID Ultra | $9.99/month | 5,000 requests/day |
| GameCheck | $0 | 10 requests/day |

If the store sells in Egypt, the best fit: a paid source for PUBG ($4.99) plus a managed browser for Free Fire on your own server, or a paid source for both and one less thing to worry about.

## 7. Testing

```bash
php tests/unit.php                                   # chain and cache logic, offline
php tests/run.php freefire 608823917                 # live
php tests/run.php pubgmobile 5920831844 midasbuy     # live
```

`run.php` prints every provider it tried and why it failed, which is what shows you exactly what works on your own server.
