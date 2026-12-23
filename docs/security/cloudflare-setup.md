# Cloudflare និង Server: ការកំណត់មួយជំហានម្តងៗ

ដែន: `kneayerngvipphoneshop.com.kh`។ ផ្លូវចរាចរណ៍: Cloudflare → Cloudflare Tunnel → nginx-ingress → pod (nginx → Octane)។

ធ្វើតាមលំដាប់។ ជំហាននីមួយៗអាចត្រឡប់វិញបាន។

---

## 1. SSL/TLS

Dashboard → **SSL/TLS**

1. **Overview** → encryption mode = **Full (strict)**។ Tunnel ប្រើ certificate របស់ Cloudflare ផ្ទាល់ ដូច្នេះ strict ដំណើរការ។
2. **Edge Certificates**:
   - **Minimum TLS Version** = **TLS 1.2**
   - **TLS 1.3** = On
   - **Always Use HTTPS** = On
   - **Automatic HTTPS Rewrites** = On

ត្រឡប់វិញ: ប្តូរតម្លៃទាំងនោះទៅដើមវិញ។ ការផ្លាស់ប្តូរមានប្រសិទ្ធភាពភ្លាម។

## 2. HSTS (ចាប់ផ្តើមខ្លី រួចបង្កើនបន្តិចម្តងៗ)

**បច្ចុប្បន្ន production ផ្ញើ `max-age=0; preload`**។ សូមលុប preload ចេញជាមុន៖ preload ដែលគ្មាន max-age វែង គ្មានន័យ ហើយប្រសិនបើ submit ទៅ preload list ហើយ វាពិបាកដកចេញវិញ (ច្រើនខែ)។

SSL/TLS → Edge Certificates → **HTTP Strict Transport Security (HSTS)** → Enable:

| សប្តាហ៍ | Max Age | Include subdomains | Preload |
|---|---|---|---|
| 1 | **5 minutes** (300) | Off | **Off** |
| 2 | 1 day | Off | Off |
| 3–4 | 1 week | Off | Off |
| ពេលប្រាកដថា subdomain ទាំងអស់មាន HTTPS | 6 months | On | Off |

ពិនិត្យនៅចន្លោះជំហាននីមួយៗ: login, checkout, payment callback, admin និង mobile app នៅតែដំណើរការ។

ត្រឡប់វិញ: ដាក់ Max Age = 0។ Browser ដែលបានទទួល header រួចហើយ នឹងចងចាំរហូតដល់ max-age ចាស់ផុតកំណត់។ នេះជាមូលហេតុដែលត្រូវចាប់ផ្តើមពី 5 នាទី។

## 3. Rate Limiting (ស្រទាប់ទីមួយ មុនពេលចូលដល់ app)

App មាន firewall ផ្ទាល់ខ្លួនរួចហើយ (10/នាទី → បិទ 1 ម៉ោង)។ Cloudflare គឺជាស្រទាប់បន្ថែម ដែលបិទ attack មុនវាចូលដល់ server។

Security → **WAF** → **Rate limiting rules** → Create rule:

**Rule A: login / OTP / coupon**

- Expression (Edit expression):
  ```
  (http.request.method eq "POST" and (
     http.request.uri.path in {"/login" "/register" "/password/email" "/users/login/cart" "/send-otp" "/validate-otp-code" "/subscribers" "/checkout/apply-coupon-code"}
     or starts_with(http.request.uri.path, "/api/v2/auth/")
     or starts_with(http.request.uri.path, "/admin-2fa/")
  ))
  ```
- Characteristics: **IP**
- Requests: **20** per **1 minute** (ខ្ពស់ជាង app បន្តិច ដើម្បីកុំឱ្យជាន់គ្នា)
- Action: **Block**, Duration: **10 minutes** (Free plan អាចជ្រើសបានត្រឹម 10 វិនាទី ក៏ប្រើបាន)

**Rule B: ទំព័រទូទៅ** (បើ plan អនុញ្ញាតឱ្យមាន rule ទីពីរ)

- Expression: `not http.request.uri.path matches "\\.(css|js|png|jpe?g|webp|gif|svg|ico|woff2?|ttf)$"`
- 300 requests / 1 minute / IP → Managed Challenge

ត្រឡប់វិញ: បិទ rule (toggle)។

## 4. ការពារ /admin

**វិធីល្អបំផុត: Cloudflare Access (Zero Trust, ឥតគិតថ្លៃរហូតដល់ 50 users)**

1. Zero Trust → Access → Applications → Add → **Self-hosted**
2. Domain: `kneayerngvipphoneshop.com.kh`, path: `admin`។ បន្ថែម application ទីពីរសម្រាប់ path `admin-2fa`។
3. Policy: Allow → Emails → អ៊ីមែលរបស់ admin/staff (ឬ "Emails ending in" ប្រសិនបើមាន domain ផ្ទាល់)
4. Session duration: 24h

បន្ទាប់មក admin ត្រូវ login ដោយ OTP តាម email ជាមុនសិន ទើបឃើញទំព័រ login របស់ app។ App មាន 2FA ផ្ទាល់រួចហើយ ដូច្នេះនេះជាស្រទាប់ទីបី។

**ចំណាំ:** កុំបិទ `/admin` ទាំងស្រុងនៅលើ path ដែល app ផ្ទាល់ប្រើពី frontend (ឧ. `/aiz-uploader`)។ សូមការពារតែ `/admin*` និង `/admin-2fa*` ប៉ុណ្ណោះ។

**វិធីសាមញ្ញជាង (បើមិនប្រើ Access):** WAF → Custom rules:
```
(starts_with(http.request.uri.path, "/admin") and not ip.src in {YOUR.OFFICE.IP})
```
Action: **Managed Challenge** (មិនមែន Block ទេ ព្រោះ IP ទូរស័ព្ទប្រែប្រួល)។

ត្រឡប់វិញ: លុប application ឬ rule។

## 5. Bot / Security settings ផ្សេងៗ

- Security → Settings → **Security Level** = Medium
- Security → **Bots** → Bot Fight Mode = On
  - ប្រយ័ត្ន: វាអាចរារាំង webhook របស់ធនាគារ/payment។ បើ payment callback បរាជ័យ សូមបិទវា ឬបង្កើត WAF Skip rule សម្រាប់ path callback។
- **Turnstile**: Dashboard → Turnstile → Add site → domain → Widget mode **Managed**។ យក Site key និង Secret key ដាក់ក្នុង env (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`)។

## 6. Firewall នៅលើ server: ទទួល web តែពី Cloudflare ហើយមិនបាត់ SSH

### ប្រសិនបើប្រើ Cloudflare Tunnel (ដូចបច្ចុប្បន្ន)

Tunnel ភ្ជាប់**ចេញ**ពី server ទៅ Cloudflare ដូច្នេះ server **មិនចាំបាច់បើក port 80/443 ឱ្យ internet ទាល់តែសោះ**។

**បញ្ហាដែលបានរកឃើញ:** `docker-compose.prod.yml` បើក `"8083:80"` លើគ្រប់ interface។ បើ server មាន IP សាធារណៈ អ្នកណាក៏អាចចូល `http://IP:8083` ដោយរំលង Cloudflare (WAF, rate limit, Access) បាន។ ដំណោះស្រាយ: ប្តូរទៅ `"127.0.0.1:8083:80"` ឬបិទ port នោះដោយ firewall។

### ជំហាន ufw (Ubuntu) ដោយមិនបាត់ SSH

**ធ្វើក្នុង SSH session ដែលបើកពីរ (ទុកមួយបើកជាប់ ក្នុងករណីមានបញ្ហា)។** បើមាន console របស់ provider (VNC/Serial) សូមត្រៀមវាទុក។

```bash
# 0) មើល port SSH ពិតប្រាកដ (ប្រហែលមិនមែន 22)
sudo ss -tlnp | grep sshd

# 1) អនុញ្ញាត SSH មុនគេបង្អស់ (ប្តូរ 22 បើ port ផ្សេង)
sudo ufw allow 22/tcp comment 'SSH'
#    ល្អជាងនេះ: អនុញ្ញាតតែ IP របស់អ្នក
#    sudo ufw allow from YOUR.IP.ADDR to any port 22 proto tcp

# 2) default policy
sudo ufw default deny incoming
sudo ufw default allow outgoing

# 3) Tunnel: មិនចាំបាច់បើក 80/443 ទេ។
#    បើមិនប្រើ Tunnel ទេ (DNS proxied ចង្អុលទៅ IP server) សូមអនុញ្ញាតតែ IP របស់ Cloudflare:
#    for ip in $(curl -s https://www.cloudflare.com/ips-v4) $(curl -s https://www.cloudflare.com/ips-v6); do
#      sudo ufw allow proto tcp from $ip to any port 80,443 comment 'Cloudflare'
#    done

# 4) ពិនិត្យមុនបើក
sudo ufw show added

# 5) បើក។ ប្រសិនបើ SSH ដាច់ សូមប្រើ console របស់ provider ដើម្បីរត់ `ufw disable`។
sudo ufw enable
sudo ufw status numbered
```

**ចំណាំអំពី Docker:** Docker បើក port ដោយរំលង ufw (វាសរសេរ iptables ផ្ទាល់)។ ដូច្នេះ `ufw deny 8083` **មិនការពារ** port របស់ container ទេ។ ត្រូវប្តូរ compose ទៅ `127.0.0.1:8083:80` ឬបន្ថែម rule ក្នុង chain `DOCKER-USER`៖
```bash
sudo iptables -I DOCKER-USER -p tcp --dport 80 ! -s 127.0.0.1 -j DROP   # port ខាងក្នុងរបស់ container
```

**Kubernetes:** បើ nginx-ingress មាន Service type `LoadBalancer`/`NodePort` ដែលមាន IP សាធារណៈ សូមប្តូរទៅ `ClusterIP` (Tunnel ចូលដល់វាពីខាងក្នុង cluster)។ ឬកំណត់ `loadBalancerSourceRanges` ឱ្យទទួលតែ IP របស់ Cloudflare។

ត្រឡប់វិញ: `sudo ufw disable`។

## 7. ពិនិត្យបន្ទាប់ពីកំណត់រួច

```bash
curl -sI https://kneayerngvipphoneshop.com.kh/ | grep -iE "strict-transport|x-frame|referrer|content-security"
curl -s -o /dev/null -w "%{http_code}\n" http://SERVER_PUBLIC_IP:8083/   # គួរតែ timeout/refused
```
