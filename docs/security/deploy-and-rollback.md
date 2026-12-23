# Security hardening: deploy និង rollback

Branch: `security-hardening`។ Commit នីមួយៗជាផ្នែកមួយដាច់ដោយឡែក ហើយអាច `git revert` ដាច់ៗពីគ្នាបាន។

| Commit | ផ្នែក | Migration |
|---|---|---|
| Add site-wide IP firewall | 1 | `2026_12_23_000001_create_security_ip_tables` |
| Remove demo credentials, add Turnstile and admin 2FA | 2 | `2026_12_23_000002_add_two_factor_to_users` |
| Security headers, secure session cookie, DB sitemap, self-hosted SweetAlert2 | 4 | – |
| Update vulnerable dependencies within current majors | 5 | – |
| Fix order IDOR, stored XSS, unsafe uploads and demo DB import | 5 | – |

## មុន deploy

1. Backup database: `mysqldump --single-transaction ... | gzip > backup-$(date +%F).sql.gz`
2. Deploy ទៅ staging ជាមុន ប្រសិនបើមាន។
3. ដាក់ env ខាងក្រោមក្នុង k8s Secret/ConfigMap (កុំដាក់ក្នុង git)៖

| Env | តម្លៃ | ចំណាំ |
|---|---|---|
| `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` | ពី Cloudflare Turnstile | បើមិនដាក់ Turnstile នឹងបិទ (login ដំណើរការដូចមុន) |
| `SESSION_SECURE_COOKIE` | `true` | default = true នៅពេល `APP_ENV=production` |
| `SESSION_SAME_SITE` | `lax` | បើ payment gateway POST ត្រឡប់មកវិញ ហើយបាត់ session សូមប្រើ `none` |
| `APP_DEBUG` | `false` | ពិនិត្យរួច: production បិទ |
| `SECURITY_TRUSTED_PROXIES` | (ទទេ) | បន្ថែម CIDR របស់ pod/ingress ប្រសិនបើមិនមែនជា private range |

4. ក្រោយ deploy: `php artisan migrate --force` (បង្កើតតែ table/column ថ្មី មិនលុបទិន្នន័យ)។

## ក្រោយ deploy: admin ត្រូវធ្វើ

- Admin/staff ម្នាក់ៗនឹងត្រូវ scan QR (2FA) នៅពេលចូល `/admin` លើកក្រោយ។ ត្រូវរក្សាទុក recovery codes។
- បាត់ទូរស័ព្ទ: `php artisan security:2fa-reset email@example`
- ដាក់ IP ការិយាល័យក្នុង allowlist: Admin → System → IP Firewall ឬ `php artisan security:unblock --allow 1.2.3.4 --note="office"`

## ពិនិត្យ (smoke test)

```bash
curl -sI https://kneayerngvipphoneshop.com.kh/ | grep -iE "x-frame|referrer|content-security|set-cookie"
curl -s https://kneayerngvipphoneshop.com.kh/sitemap.xml | head -3
```
បន្ទាប់មកសាកល្បងដោយដៃ: login, ស្វែងរក, cart, checkout (COD), payment ពិតមួយ (ចំនួនតូច), admin login + 2FA។

## Rollback (ពីលឿនបំផុត ទៅពេញលេញ)

**ក. បិទតាម env (មិនចាំបាច់ deploy កូដថ្មី គ្រាន់តែ restart pod)**

| បញ្ហា | Env |
|---|---|
| Firewall បិទ IP ខុស | `SECURITY_FIREWALL_ENABLED=false` ឬ `php artisan security:unblock --all` |
| ទាញយក IP ខុស | `SECURITY_TRUSTED_PROXIES=*` (ដូច TrustProxies ចាស់) |
| Admin ចូលមិនបាន ដោយសារ 2FA | `SECURITY_2FA_ENFORCE=false` |
| Turnstile រារាំង login | លុប `TURNSTILE_SECRET_KEY` |
| Header/CSP ធ្វើឱ្យខូចអ្វីមួយ | `SECURITY_HEADERS_ENABLED=false` |
| Payment បាត់ session | `SESSION_SAME_SITE=none` (ជាមួយ `SESSION_SECURE_COOKIE=true`) |

បន្ទាប់ពីប្តូរ env ត្រូវរត់ `php artisan config:cache` (start.sh ធ្វើវារួចហើយនៅពេល pod start)។

**ខ. Revert commit មួយ**

```bash
git revert <commit>      # ឧ. បើ dependency update មានបញ្ហា: revert commit "Update vulnerable dependencies"
```
Commit dependency ប្តូរតែ `composer.lock` និង `Dockerfile` ប៉ុណ្ណោះ។ ការ revert វានឹងត្រឡប់ទៅ version ចាស់ទាំងអស់។

**គ. Revert ទាំងអស់**

```bash
git checkout main        # branch main មិនទាន់មានការផ្លាស់ប្តូរ security ទេ
```
Migration ថ្មីគ្រាន់តែបន្ថែម table/column ប៉ុណ្ណោះ។ កូដចាស់មិនខ្វល់ពីវាទេ ដូច្នេះមិនចាំបាច់ rollback migration ទេ។ ប្រសិនបើចង់លុប៖
`php artisan migrate:rollback --step=2` (នឹងលុប table IP firewall និង column 2FA)។

**ឃ. Database**: restore ពី backup ដែលបានធ្វើមុន deploy។

## ប្តូរ link kneayerng.com → kneayerngvipphoneshop.com.kh (DB production)

បានធ្វើរួចលើ DB local (1 row: `business_settings` id 114 `header_menu_links`)។ នៅលើ production សូម **backup ជាមុន** ហើយមើលបញ្ជីសិន៖

```sql
-- 1) មើលថា row ណាខ្លះនឹងត្រូវកែ (មិនកែអ្វីទេ)
SELECT id, type, LEFT(value, 300) FROM business_settings
 WHERE value LIKE '%kneayerng.com%' AND value NOT LIKE '%kneayerngvipphoneshop%';

-- 2) Backup row ទាំងនោះ
CREATE TABLE business_settings_backup_20261223 AS
  SELECT * FROM business_settings WHERE value LIKE '%kneayerng.com%';

-- 3) កែ ("kneayerngvipphoneshop.com.kh" មិនមាន "kneayerng.com" នៅខាងក្នុង ដូច្នេះមិនកែជាន់គ្នាទេ)
UPDATE business_settings
   SET value = REPLACE(value, 'kneayerng.com', 'kneayerngvipphoneshop.com.kh')
 WHERE id IN (SELECT id FROM business_settings_backup_20261223);
```
បន្ទាប់មករត់ `php artisan cache:clear`។ ត្រឡប់វិញ:
`UPDATE business_settings b JOIN business_settings_backup_20261223 o ON o.id=b.id SET b.value=o.value;`

បើ table ផ្សេងទៀតមាន link (ឧ. `pages.content`, `products.description`) សូមរត់ SELECT ស្រដៀងគ្នាជាមុនសិន។
