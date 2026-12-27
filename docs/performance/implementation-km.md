# KneaYerng VIP Phone Shop — របាយការណ៍ និង Deployment Runbook

កាលបរិច្ឆេទ៖ 2026-12-27។ ការងារនេះកែ source code ក្នុង workspace ប៉ុណ្ណោះ។ មិនទាន់ deploy ឬកែ Cloudflare/production database ទេ។ មិនមាន stress test ទៅ website ផ្ទាល់ទេ។ UI templates មិនបានកែ។

## 1. Diagnosis និងកម្រិតនៃភស្តុតាង

| អ្វីដែលបានពិនិត្យ | លទ្ធផលជាក់ស្តែង |
| --- | --- |
| Framework | `php artisan --version`: Laravel 10.50.5 |
| Runtime ក្នុង Docker | PHP 8.2 FPM image ប៉ុន្តែ startup ប្រើ Octane/RoadRunner 4 workers និង Nginx proxy port 8000; FPM tuning ក្នុង Dockerfile មិនគ្រប់គ្រង Octane workers ទេ |
| Local runtime | PHP 8.2.33 អាចប្រើបាន; default shell PHP 8.5.8 ដូច្នេះ tests ប្រើ path PHP 8.2 ជាក់លាក់ |
| Local configuration | MySQL, file cache, file sessions, sync queue, APP_DEBUG=true; នេះមិនមែនភស្តុតាងថា production ប្រើដូចគ្នាទេ |
| Docker/server access | Local Docker daemon មិនដំណើរការ; មិនមាន production shell/Cloudflare account access |
| Local machine | 10 logical CPUs, 16 GiB RAM; disk available 485 GiB; មិនយកទិន្នន័យនេះទៅ sizing production ទេ |
| Local logs | មាន product draft array conversion errors និង logging request payload; បានដក payload/SQL exception text ចេញពី draft failure log; មូលហេតុ array conversion ត្រូវការតេស្ត business flow បន្ថែម |
| Production CPU/RAM/DB connections/slow SQL | មិនទាន់មានទិន្នន័យ; root cause នៃ overload មិនទាន់បានបញ្ជាក់ |

**ហានិភ័យដែលបានបញ្ជាក់ពី code:**

1. `load_newest_product_section` ទទួល `limit` ដោយគ្មានព្រំដែន ហើយបង្កើត cache key តាម input។ បាន validate limit 1–48 និង page 1–1000 ដើម្បីកាត់បន្ថយ query/result/cache amplification។
2. API មានតែ generic 600/minute; web មាន IP firewall តែមិនបែងចែក resource buckets។
3. Firewall sensitive routes អាច ban IP 1h/24h ទូទាំង site និងប៉ះពាល់ shared NAT។ Automatic bans ឥឡូវ opt-in; manual admin blocks នៅតែមានប្រសិទ្ធភាព។ Existing bans មិនត្រូវបានលុបទេ។
4. Queue worker timeout 900s > retry_after 120s អាចបណ្តាលឱ្យ job ត្រូវ reserve ស្ទួន។ កែ retry_after 960s និង shutdown grace 930s; job-specific timeouts ត្រូវតែតិចជាង 960s ផងដែរ។
5. File cache/session និង sync queue មិនសមស្របសម្រាប់ replicas ច្រើនទេ បើ production ប្រើដូច local។
6. Categories cache ប្រើ rememberForever; បានជំនួសដោយ cache service មាន TTL/lock/version invalidation ដែលអាចបើកក្រោយ staging audit។

មិនសន្និដ្ឋានថា overload ជា DDoS ទេ។ ត្រូវប្រៀបធៀប traffic និង SQL/worker/resource metrics ក្នុង window ដូចគ្នា ដើម្បីបែងចែក bots, legitimate bursts និង inefficient queries។

## 2. Architecture ដែលបានស្នើ

```mermaid
flowchart TD
    C[Customers / Mobile App] --> CF[Cloudflare: WAF / DDoS / Rate limits / CDN]
    CF --> LB[Nginx Load Balancer / Origin TLS]
    LB --> A[Laravel Server 1: Nginx + Octane]
    LB --> B[Laravel Server 2: Nginx + Octane]
    A --> R[Shared Redis: Cache / Counters / Sessions]
    B --> R
    A --> DB[(MySQL)]
    B --> DB
    A --> Q[Redis Queue]
    B --> Q
    Q --> W[Dedicated Queue Workers]
    A --> S[Shared uploads / Object storage]
    B --> S
```

ប្រើ APP_KEY, cookie settings និង Redis prefixes ដូចគ្នាលើ replicas; uploads ត្រូវ shared filesystem/object storage។ មិន cache response ដែលមាន customer/cart/session/payment data។ DB មិនគួរបើក public port។ Redis logical databases 0/1/2/3 មិនមែន resource isolation ទេ៖ production គួរបំបែក cache Redis ពី durable queue/session Redis; cache eviction មិនត្រូវលុប queue ឬ sessions។ Single MySQL/Redis/LB នៅតែជា single points of failure; managed failover/replication និង backup restore drill ត្រូវធ្វើមុនហៅថា HA។

`ops/nginx/load-balancer.conf.example` ជា template សម្រាប់ private DNS និង origin certificate ពិត; មិនបាន activate។ Passive upstream failure detection មិនជំនួស active readiness probes ទេ។ `/healthz` ក្នុង app Nginx ពិនិត្យតែ Nginx; TCP port 8000 ពិនិត្យតែ listener។ Orchestrator ត្រូវមាន private application readiness ដែលពិនិត្យ DB/Redis bounded timeout ដោយមិនបង្ហាញ credentials និងមិនបាញ់ទៅ homepage រៀងរាល់ probe។

## 3. Modified files និង Rate limiting

| Files | ការកែប្រែ |
| --- | --- |
| `app/Http/Middleware/CommerceRateLimit.php`, `config/traffic.php`, `app/Http/Kernel.php` | Web/API endpoint buckets មុន route bindings និង controllers |
| `app/Providers/RouteServiceProvider.php` | Generic API 300/minute configurable; normalized user/IP keys |
| `config/cache.php`, `.env.example` | ជ្រើស shared `RATE_LIMIT_STORE` |
| `config/security.php`, `app/Http/Middleware/IpFirewall.php` | បិទ automatic long bans តាម default និង broad IP ceiling 1200/minute |
| `app/Services/Performance/PublicCatalogCache.php`, `app/Observers/PublicCatalogObserver.php`, `app/Providers/AppServiceProvider.php` | Category cache lock/TTL/version invalidation after commit |
| `app/Http/Controllers/HomeController.php` | ប្ដូរ category cache និង bounded listing input |
| `config/queue.php`, `docker-compose.prod.yml` | retry_after 960, backoff 30, worker recycling និង graceful shutdown |
| `docker/php/start.sh` | `OCTANE_WORKERS`, `OCTANE_MAX_REQUESTS` configurable |
| `app/Http/Middleware/SecurityHeaders.php` | HTTPS-only opt-in HSTS |
| `app/Http/Controllers/ProductController.php` | ដក sensitive request payload/SQL exception text ពី draft error log |
| `app/Exceptions/Handler.php` | Cache lock contention ផ្តល់ 503/Retry-After ជំនួស uncontrolled DB fallback |
| `nginx/default.conf` | Bounded connection/body/header timeouts និង JSON timing/status log មិនមាន query/body/cookies |
| `tests/Unit/Security/*`, `tests/Feature/Security/IpFirewallTest.php` | Tests ថ្មី និង explicit legacy-ban configuration |
| `ops/staging/capacity.js`, `ops/monitoring/alerts.yml` | Staging-only test និង alert rule templates |

| Bucket | Requests/minute លំនាំដើម |
| --- | ---: |
| Login/Register/Password/OTP និង sensitive routes | 10 |
| Search | 40 |
| Public catalog/home sections | 120 |
| Cart | 60 |
| Checkout/order submission | 20 |
| Contact/subscription/pre-order | 5; sensitive subscribers ក៏មាន auth bucket ដោយសារ rule order |
| Generic API | 300 |
| Early global IP ceiling | 1200 |

Authenticated users ប្រើ user ID; guests ប្រើ verified client IP។ Session ID មិនប្រើជា limiter identity ព្រោះ bot អាចប្ដូរ cookie បាន។ Guests ដែល share IP នៅតែ share guest bucket; ត្រូវ tune តាម real NAT traffic។ Broad global IP ceiling ក៏អាចប៉ះ shared networks; ចាប់ផ្ដើម staging និងពិនិត្យ 429 rate។ Limits ទាំងនេះជាចំណុចចាប់ផ្ដើម មិនមែនបាន sizing ពី production measurements ទេ។

429 មាន friendly Khmer/English message, Retry-After និង no-store។ បើ resource bucket ពេញ browsing bucket ផ្សេងនៅតែប្រើបាន លុះត្រាតែ global ceiling/manual block បានឆ្លង។ Existing firewall exemptions មិនមាន blanket gateway exemption; callbacks ថ្មីមិនត្រូវបន្ថែម exemption មុន verify signature/replay protection។ Commerce profiles មិន match Payhere notify និង gateway callback URLs ទូទៅ; legacy global firewall នៅតែមានសុពលភាព។ API generic cap អាចនៅតែប៉ះ gateway endpoints ក្នុង API group។ ត្រូវធ្វើ sandbox callback regression test មុន rollout។

## 4. Redis និង Public cache

Staging/production environment ដែលត្រូវរៀបចំដោយ secret manager:

```dotenv
APP_ENV=production
APP_DEBUG=false
CACHE_DRIVER=redis
RATE_LIMIT_STORE=redis
SESSION_DRIVER=redis
SESSION_CONNECTION=sessions
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=960
SECURITY_AUTOMATIC_IP_BLOCKS=false
SECURITY_GENERAL_MAX=1200
COMMERCE_RATE_LIMIT_ENABLED=true
PUBLIC_CATALOG_CACHE_ENABLED=false
SECURITY_HSTS_MAX_AGE=0
```

កំណត់ REDIS_HOST/PASSWORD និង database numbers តាម secret store; កុំ commit secret។ `RATE_LIMIT_STORE` អាចជា store ដាច់ដោយឡែកក្នុង config/cache.php។ កុំប្រើ `cache:clear`/FLUSHDB ពេល Redis មាន counters និង sessions ដែលត្រូវការរក្សាទុក។ Redis failure មិនមាន file fallback ដោយស្វ័យប្រវត្តិទេ ព្រោះវាធ្វើឱ្យ counters ខុសគ្នាតាម replicas; ត្រូវ alert និងរៀបចំ failover។

Cache service ថ្មី cache តែ featured/hot category query results; TTL 300–360s, distributed lock 30s, wait 2s និង double-check។ Lock timeout ផ្តល់ friendly 503 ដើម្បីការពារ DB; lock lease ត្រូវវែងជាង measured loader runtime។ Version keys បំបែក namespace ពេល invalidate ដើម្បីការពារ stale fill។ Eloquent Category/CategoryTranslation/Upload save/delete invalidate after commit។ Bulk Query Builder updates/import/raw SQL មិនបញ្ជូន model events ទេ; ត្រូវហៅ `app(PublicCatalogCache::class)->invalidate()` ក្រោយ transaction commit ក្នុង write path ទាំងនោះ។ កុំបើក feature មុន audit write paths។ បិទ cache flag នឹង query live category data។

Product details/listings, brands, banners និង settings មិនទាន់បានបម្លែងទាំងអស់ទេ៖ មាន existing cache keys និង user/price/stock-dependent helpers។ ត្រូវ audit scope និង invalidate path ទាំងអស់ មុនពង្រីក service។ កុំ cache all BusinessSetting rows ជា public payload ព្រោះអាចមាន integration settings។ Checkout ត្រូវអាន stock/price ពី DB ក្នុង transaction ជានិច្ច។

## 5. Cloudflare និង Client IP — សំណើរង់ចាំ production approval

1. Export settings បច្ចុប្បន្ន និងពិនិត្យ Security Analytics/requests ក្នុង overload window។ ប្រើ plan-supported managed WAF rules; ចាប់ផ្ដើម log mode ហើយពិនិត្យ false positives។
2. Rate rules ដាច់ដោយឡែកលើ login/search/API; ជៀស challenge លើ mobile JSON APIs និង payment webhooks។ Managed Challenge ប្រើសម្រាប់ suspicious browser traffic បន្ទាប់ពី staging verification។ កុំ block តាម User-Agent ប៉ុណ្ណោះ។
3. Verify origin certificate hostname/expiry/chain រួចកំណត់ Full (Strict) និង HTTPS redirect។ កុំបើក HSTS includeSubDomains/preload មុន audit subdomains។ ចាប់ផ្ដើម HSTS max-age 300 ហើយបង្កើនក្រោយ browser/payment tests។
4. Cache immutable versioned assets ប៉ុណ្ណោះ។ Bypass dynamic authenticated pages, cart/checkout/admin/API, POST និង responses ដែលមាន Set-Cookie។ Nginx existing `/public/` static cache ត្រូវ audit uploads ជាពិសេស invoices/downloads មុនអនុញ្ញាត edge caching; កុំប្រើ Cache Everything។
5. Origin firewall/AOP ឬ Cloudflare Tunnel ត្រូវបង្ខំឱ្យ origin ទទួលតែ authorized ingress path; Cloudflare IP allowlist ម្នាក់ឯងមិន authenticate zone ទេ។ Export firewall rules, កំណត់ recovery access និងស្នើ approval មុនអនុវត្ត។
6. `SECURITY_TRUSTED_PROXIES` បច្ចុប្បន្ន trust private ranges ទូលំទូលាយ។ ត្រូវបង្រួម default list ក្នុង config/security.php ឱ្យត្រឹម ingress/LB addresses តាម deployment ពិត។ Env នេះបន្ថែមទៅ default មិនជំនួសវាទេ។ កុំប្រើ `*`។ Proxies ត្រូវ strip/normalize headers ហើយ app port ត្រូវ private។
7. Nginx app ឥឡូវ append TCP peer ទៅ XFF និង forward CF-Connecting-IP ដើម្បីឱ្យ resolver អាចពិនិត្យ trust chain។ Spoofed direct-origin XFF មិនអាចជំនួស TCP peer បាន បើ proxy ranges ត្រឹមត្រូវ។ ត្រូវ validate end-to-end IP resolution ក្នុង staging មុន enforce limits។ LB template forward CF header ប៉ុន្តែសុវត្ថិភាពពឹងលើ authorized origin path។

យោង៖ [Laravel rate limiting](https://laravel.com/docs/10.x/routing#rate-limiting), [Queue timeouts](https://laravel.com/docs/10.x/queues#job-expirations-and-timeouts), [Cloudflare headers និង trust boundary](https://developers.cloudflare.com/fundamentals/reference/http-headers/)។ Public HEAD request មួយទៅ homepage មិនជោគជ័យ (HTTPError), ដូច្នេះមិនទាន់មាន verified live header snapshot។ Cloudflare settings និង public security grade មិនទាន់បានពិនិត្យតាម authenticated dashboard ឬ fresh scanner ទេ; មិនអះអាងថាបានឡើង Grade A។

## 6. Database/Order reliability

Production diagnosis ត្រូវប្រមូល SHOW GLOBAL STATUS (Threads_connected, Threads_running, Max_used_connections), SHOW VARIABLES max_connections, slow-query digest និង EXPLAIN ក្នុង read-only session។ កុំ print query bindings/customer inputs ទៅ report។ DB server នៅ local refused connection ដូច្នេះមិនអាចវាស់ connection count/slow queries បាន។

Review candidate composite indexes ជាមួយ actual EXPLAIN: products(published, approved, added_by, id), product_stocks(product_id, variant), product_categories(category_id, product_id), carts(user_id), orders(user_id, created_at)។ កុំ add indexes ព្រោះតែឃើញបញ្ជីនេះ; verify schema/existing indexes, cardinality, write overhead និង metadata locking ជាមុន។ `%keyword%` LIKE មិនទទួលប្រយោជន៍ពី normal B-tree តាមរបៀប prefix search ទេ; វាយតម្លៃ FULLTEXT/Khmer tokenization ដោយ search relevance test ដាច់ដោយឡែក។ គ្មាន migration ត្រូវបានរត់។

Inventory/order concurrency ត្រូវសាកល្បងក្នុង disposable staging DB៖ transaction + lockForUpdate ក្នុង stable SKU order, conditional stock decrement និង rollback បើ insufficient stock។ Order idempotency key ត្រូវ unique លើ customer+key, verify payload fingerprint និងរក្សា completed result; callback ត្រូវ verify signature/event uniqueness មុន change order state។ កុំ retry payment charge ដោយគ្មាន gateway idempotency guarantee។ ការផ្លាស់ប្ដូរ payment/order schema មិនបានធ្វើដោយគ្មាន sandbox fixtures និង migration review ទេ។

## 7. Backend និង Nginx sizing

Octane worker budget = floor((container RAM − Nginx/OS reserve − safety reserve) / measured worker p95 RSS)។ ចាប់ផ្ដើមពី min(CPU budget, memory budget) ហើយវាស់ DB connections ក្រោម load; DB budget ត្រូវរួមគ្រប់ app replicas + queue workers + admin/headroom។ កុំយក local 16GiB ទៅកំណត់ production។ `OCTANE_WORKERS` default 4 និង `OCTANE_MAX_REQUESTS` default 500 អាចកែបាន។ Existing FPM max_children=16 មិនជួយទេ ព្រោះ actual upstream គឺ Octane។

Nginx config បន្ថែម header timeout 10s, body timeout 30s, send timeout 30s, keepalive 15s និង timing JSON logs។ Body size 128M និង upstream timeout 300s នៅតែជាតម្លៃ existing; ត្រូវ profile uploads/report routes មុនបន្ថយតាម location។ កុំប្រើ global Nginx IP rate limit ខណៈ real-IP path មិនទាន់ validate ព្រោះវាអាច count LB IP។ `nginx -t` ត្រូវរត់ក្នុង built image មុន reload។

`config:cache`, optimized Composer autoloader និង OPcache មានរួច; reload/recreate Octane workers ក្រោយ code/config changes ព្រោះ OPcache timestamps disabled។ `route:cache` មិនទាន់សុវត្ថិភាព ដោយ existing duplicate route names; កុំបង្ខំ command នេះ។ `view:cache` ត្រូវ staging test ជាមុន។ Mail/image/report jobs ត្រូវចែកពី critical checkout និង idempotent; បើក Redis queue ក្រោយ jobs audit, មិនគ្រាន់តែប្ដូរ sync→redis រួចសន្មតថាគ្រប់ flow reliable ទេ។

## 8. Security review និង monitoring

CSP នៅតែ Report-Only ព្រោះ existing inline/eval/external scripts និង payment integrations ត្រូវ inventory មុន enforce។ Existing policy មាន https: និង unsafe-inline/eval ដូច្នេះមិនមែន strict CSP ទេ។ Existing security headers នៅដដែល; HSTS opt-in ផ្ញើតែលើ trusted HTTPS request។ Test payment iframe, camera/upload និង redirect flows មុន rollout Permissions-Policy/CSP។

ការងារនេះមិនមែន full penetration test ទេ។ Audit upload MIME/extension/SVG sanitation និង executable files under uploads; test stored XSS ក្នុង descriptions; CSRF exemptions ត្រូវមានតែ signed callbacks; verify role policies និង customer-owned resources។ កុំបង្ហាញ stack traces; APP_DEBUG=false ក្នុង production និងការពារ logs/backups ដោយ restricted permissions។ Old logs ដែលមាន request data ត្រូវ retention/purge ឱ្យសមស្រប តាម operational policy; មិនត្រូវបានលុបដោយការងារនេះទេ។

`ops/monitoring/alerts.yml` ជា Prometheus rule template សម្រាប់ Linux node_exporter និង HTTPS blackbox_exporter (`job=kneayerng-uptime`)។ ត្រូវ install exporters ក្នុង private network, load rule file, `promtool check rules`, កំណត់ Alertmanager receiver និង test notification; មិនទាន់មាន alert delivery បានដំណើរការទេ។

Nginx JSON log អាច aggregate request volume, status 429/5xx និង response/upstream time តាម minute; កុំ infer p95 ពី averages។ Alert 5xx >1% រយៈពេល 5m ជាមួយ minimum 100 requests, p95>2s 10m, unexpected 429 spike, queue oldest age>120s, failed_jobs delta>0, MySQL connections>80% budget, Redis memory>80% និង persistence errors។ Metrics ទាំងនេះត្រូវ log pipeline/DB/Redis/queue exporters បន្ថែម; template មិនអះអាងថាបាន wire ទាំងអស់ទេ។ Configure log rotation និង disk retention។ Probe cart/payment តាម sandbox synthetic account ប៉ុណ្ណោះ។

## 9. Safe testing និង actual measurements

បានរត់ PHP 8.2 PHPUnit targeted suite៖ **10 tests / 25 assertions pass**, 2.128s, 59 MiB។ នេះវាស់ test suite ប៉ុណ្ណោះ មិនមែន website latency។ PHPUnit រាយការណ៍ existing configuration deprecation 1។ Legacy IpFirewall feature suite **14 errors / 0 assertions** ព្រោះ test MySQL connection refused; មិនបាន pass integration/payment tests។ PHP syntax checks និង shell syntax checks pass។ Docker/Nginx build validation និង Redis multi-replica tests មិនទាន់អាចរត់បាន។

| Metric | Before | After |
| --- | --- | --- |
| Website p50/p95/p99 latency | មិនមាន baseline | មិនទាន់វាស់ |
| Throughput / 5xx / DB QPS / CPU / RAM | មិនមាន production metrics | មិនទាន់វាស់ |
| New isolated middleware/cache tests | មិនមាន tests ថ្មីទាំងនេះ | 10 tests, 25 assertions pass |
| Functional limiter check | មិនបានវាស់ live | 2 requests accepted, next=429 ក្នុង isolated test; different IP/user/bucket continues |

Staging test sequence:

1. Restore anonymized DB និង uploads snapshot; verify separate test DB និង gateway sandbox; capture 15-minute idle/normal baseline on previous release។
2. Run browse/search with 1–2 VUs, បន្ទាប់មក 5/10 VUs ក្រោយមើល metrics; ដំណាក់កាលនីមួយៗ 2–5m។ Baseline និង after ត្រូវមាន hardware/data/cache state/traffic mix ដូចគ្នា។
3. Provided script កំណត់ 2 VUs/30s, no writes, redirects disabled, request timeout 5s; បែងចែក 429 ពី 5xx ពេលអាន k6 HTTP failures។ Execute on staging only:

```sh
STAGING_BASE_URL=https://staging.example.test STAGING_ALLOWED_HOST=staging.example.test CONFIRM_STAGING=yes k6 run --summary-export=staging-after.json ops/staging/capacity.js
```

4. Verify exact bucket limits/Retry-After, NAT users, spoofed XFF direct origin, authenticated Sanctum identities និង two app replicas sharing Redis។ ត្រូវ verify callback signature/retry និង admin/login/cart flow ដាច់ដោយឡែក។
5. បន្ទាប់ពី sandbox approval ទើប test concurrent checkout ដោយ stock តិច និង duplicate idempotency keys; assert only one order/debit និង stock មិនអវិជ្ជមាន។
6. Stop បើ CPU>85% 2m, available RAM<15%, DB connections>80%, p95>2s ឬ 5xx>1%; ពិនិត្យ metrics រៀងរាល់ 10s និងធានាមានអ្នកអាចបញ្ឈប់ test។ Verify recovery within 2m; test Redis/worker restart និង queue recovery ដោយ fixtures។

កុំរត់ stress test លើ production ដោយគ្មាន explicit authorization និង agreed limits។

## 10. Deployment / rollback

1. Source backup មុន edits មាននៅ `/tmp/kneayerng-hardening-backup/source-before.tgz`; វាជា temporary local backup មិនមែន durable production backup ទេ។ Source baseline commit `9f1da23`។ Save release artifact និង secret config snapshot ក្នុង restricted backup store; database consistent backup + uploads backup + restore test មុន major deployment។
2. Provision shared Redis និង private DB; audit cache write paths, jobs/idempotency និង proxy chain។ App1/App2 ប្រើ environment/release ដូចគ្នា។ កំណត់ limiter store=redis និង verify cross-instance counters។ Existing production `.env` ត្រូវកែតាម secret manager មិនបង្ហាញក្នុង logs។
3. Run tests នៅ dedicated test DB; run `composer install --no-dev --optimize-autoloader`, image build, `nginx -t`, shell syntax, `php artisan config:cache` និង optional `view:cache` ក្នុង staging។ កុំ run migrations ដោយស្វ័យប្រវត្តិ; change នេះគ្មាន migration ថ្មី។
4. Validate actual worker command retry_after/timeout ព្រោះ Kubernetes/systemd អាច override Compose។ `REDIS_QUEUE_RETRY_AFTER=960` ត្រូវមាននៅ producers និង consumers; Compose កំណត់ទាំង app/queue។ Reload queue workers gracefully និងកុំរត់កំណែពីរដែលមាន job payload incompatible។
5. Canary មួយ app replica; monitor login/admin/search/cart/checkout/signed callbacks និង 429/5xx។ បើជោគជ័យ ទើប rollout replica បន្ទាប់។ LB change និង Cloudflare production firewall ត្រូវបាន review/approve ដាច់ដោយឡែក។
6. Rollback switches: `COMMERCE_RATE_LIMIT_ENABLED=false`, `PUBLIC_CATALOG_CACHE_ENABLED=false`, `SECURITY_HSTS_MAX_AGE=0`; rebuild config cache និង restart Octane workers។ API cap អាចត្រឡប់ `API_RATE_PER_MINUTE=600`; broad firewall ceiling តាម `SECURITY_GENERAL_MAX`។ កុំ re-enable automatic long bans គ្រាន់តែដើម្បី rollback UX issue។ HSTS ដែល browser បានចងចាំមិនអាចដកចេញភ្លាមៗដោយលុប header ទេ; HTTPS max-age=0 ជាវិធី revoke នៅពេលចាំបាច់។
7. បើ regression មិនស្រាល ត្រឡប់ previous image + previous config និង rolling restart។ កុំ rollback queue retry_after ទៅតិចជាង worker timeout។ កុំ flush Redis/លុប customer data។ គ្មាន DB migration ថ្មី ដូច្នេះមិនមាន schema rollback ក្នុង change នេះទេ។

Production overload RCA, completed HA rollout, fresh security grade និង before/after performance gain នៅតែរង់ចាំ real infrastructure access និង staging evidence; source changes នៅទីនេះជាមូលដ្ឋាន review/test មុន production។
