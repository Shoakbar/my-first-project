# PHP Monitoring: Loki + Grafana + Telegram

## 0-dan Tushuntirish

### Loyiha nima qiladi?

Bu loyiha 4 ta servisdan iborat:

```
PHP Ilova  -->  Promtail  -->  Loki  -->  Grafana  -->  Telegram
(log yozadi)   (logni o'qiydi) (saqlaydi)  (ko'rsatadi)  (alert yuboradi)
```

**Hayotiy misol:**
- **PHP Ilova** = do'kon (mijozlar kiradi-chiqadi, hamma narsa yoziladi)
- **Promtail** = pochtalyon (yozilgan ma'lumotlarni olib ketadi)
- **Loki** = arxiv/ombor (barcha ma'lumotlar tartibli saqlanadi)
- **Grafana** = monitor ekran (arxivdagi ma'lumotlarni chiroyli ko'rsatadi)
- **Telegram** = telefon (muammo bo'lsa, sizga qo'ng'iroq qiladi)

---

## Arxitektura

```
┌──────────────────────────────────────────────────┐
│                   DOCKER                          │
│                                                   │
│  ┌─────────┐     ┌──────────┐     ┌──────┐       │
│  │ PHP App │────▶│ Promtail │────▶│ Loki │       │
│  │ :8080   │     │          │     │:3100 │       │
│  └─────────┘     └──────────┘     └──┬───┘       │
│       │              ▲                │           │
│       │              │                ▼           │
│       ▼              │          ┌─────────┐       │
│  /var/log/app/    log faylni   │ Grafana │       │
│   app.log         o'qiydi      │ :3000   │       │
│                                └────┬────┘       │
│                                     │             │
└─────────────────────────────────────┼─────────────┘
                                      │
                                      ▼
                                 ┌──────────┐
                                 │ Telegram  │
                                 │   Bot     │
                                 └──────────┘
```

---

## Ishga tushirish

### 1-qadam: Docker o'rnating

Docker va Docker Compose o'rnatilgan bo'lishi kerak:
```bash
docker --version
docker compose version
```

### 2-qadam: Loyihani ishga tushiring

```bash
# Barcha servislarni ishga tushirish
docker compose up -d

# Statusni tekshirish
docker compose ps

# Loglarni ko'rish
docker compose logs -f
```

### 3-qadam: Ilovani tekshiring

Brauzerda quyidagi manzillarga kiring:

| Manzil | Nima qiladi |
|--------|-------------|
| http://localhost:8080 | PHP ilova (bosh sahifa - INFO log) |
| http://localhost:8080/products | Mahsulotlar (INFO log) |
| http://localhost:8080/error | Xato sahifa (ERROR log) |
| http://localhost:8080/slow | Sekin sahifa (WARNING log, 3 sek) |
| http://localhost:8080/critical | Kritik xato (CRITICAL log) |
| http://localhost:8080/metrics | Metrikalar (Prometheus format) |
| http://localhost:3000 | Grafana dashboard |
| http://localhost:3100/ready | Loki status |

### 4-qadam: Grafanaga kiring

1. Brauzerda `http://localhost:3000` ni oching
2. Login: `admin` / Parol: `admin123`
3. Chap menuda **Dashboards** -> **PHP Monitoring** -> **PHP Application Monitoring**
4. Loglar avtomatik ko'rinadi!

---

## Telegram Bot Sozlash (Qadam-baqadam)

### A. Telegram Bot yaratish

1. Telegramda `@BotFather` ni oching
2. `/newbot` buyrug'ini yuboring
3. Bot uchun nom bering (masalan: `My PHP Monitor Bot`)
4. Bot uchun username bering (masalan: `my_php_monitor_bot`)
5. BotFather sizga **Bot Token** beradi, masalan:
   ```
   7123456789:AAHfiqksKZ8WmR2zCm8x_example_token
   ```
6. Bu tokenni saqlang!

### B. Chat ID olish

1. Telegramda yangi guruh yarating (masalan: "PHP Alerts")
2. Botingizni guruhga qo'shing
3. Guruhda biror xabar yozing
4. Brauzerda quyidagi manzilga kiring (TOKEN ni o'zingiznikiga almashtiring):
   ```
   https://api.telegram.org/botYOUR_TOKEN/getUpdates
   ```
5. JSON javobda `"chat":{"id":-123456789}` ni toping
6. Bu raqam sizning **Chat ID** ingiz

### C. Grafanaga token va chat ID ni kiritish

**Variant 1: Fayl orqali (tavsiya etiladi)**

`grafana/provisioning/alerting/alerts.yml` faylini oching va quyidagi qatorlarni o'zgartiring:

```yaml
bottoken: "7123456789:AAHfiqksKZ8WmR2zCm8x..."    # Bot tokeningiz
chatid: "-123456789"                                 # Chat ID ingiz
```

Keyin qayta ishga tushiring:
```bash
docker compose restart grafana
```

**Variant 2: Grafana UI orqali**

1. Grafana -> Alerting -> Contact points
2. "telegram-notifications" ni bosing
3. Bot Token va Chat ID ni kiriting
4. "Test" tugmasini bosing - Telegramga test xabar kelishi kerak!
5. "Save" ni bosing

---

## Qanday ishlaydi? (Qadam-baqadam tushuntirish)

### 1. PHP ilova log yozadi

Foydalanuvchi `http://localhost:8080/error` ga kirsa, PHP ilova quyidagi JSON ni `/var/log/app/app.log` fayliga yozadi:

```json
{
  "timestamp": "2026-04-03T12:00:00+00:00",
  "level": "ERROR",
  "message": "Database ulanish xatosi!",
  "context": {"error_code": 500, "db_host": "mysql:3306"},
  "request": {"method": "GET", "uri": "/error", "ip": "172.18.0.1"}
}
```

### 2. Promtail logni o'qiydi

Promtail `/var/log/app/app.log` faylini kuzatib turadi. Yangi qator paydo bo'lishi bilanoq:
- JSON ni parse qiladi (ajratadi)
- `level`, `message` maydonlarini oladi
- Label (yorliq) qo'shadi: `{job="php-app", level="ERROR"}`
- Lokiga HTTP orqali yuboradi

### 3. Loki saqlaydi

Loki logni qabul qilib:
- Labellar bo'yicha indekslaydi (tez qidirish uchun)
- Log matnini siqib saqlaydi
- Grafana so'rovi kelganda topib beradi

### 4. Grafana ko'rsatadi

Grafana har 5 soniyada Lokidan so'raydi:
- `{job="php-app"}` - barcha loglar
- `{job="php-app", level="ERROR"}` - faqat xatolar
- `count_over_time({job="php-app"} [5m])` - 5 daqiqadagi loglar soni

### 5. Alert ishlaydi

Grafana har 1 daqiqada tekshiradi:
- "5 daqiqada 5 tadan ko'p ERROR/CRITICAL bor mi?" -> Ha -> Telegram alert!
- "1 daqiqada CRITICAL log bor mi?" -> Ha -> Darhol Telegram alert!

---

## Log darajalari

| Daraja | Ma'nosi | Misol |
|--------|---------|-------|
| INFO | Oddiy ma'lumot | "Foydalanuvchi tizimga kirdi" |
| WARNING | Ogohlantirish | "Sahifa 3 soniyada yuklandi (sekin)" |
| ERROR | Xato | "Database ga ulanib bo'lmadi" |
| CRITICAL | Kritik xato | "Server ishdan chiqdi!" |

---

## Foydali buyruqlar

```bash
# Barcha servislarni ishga tushirish
docker compose up -d

# Barcha servislarni to'xtatish
docker compose down

# Loglarni real-time ko'rish
docker compose logs -f

# Faqat bitta servis logini ko'rish
docker compose logs -f php-app
docker compose logs -f loki
docker compose logs -f promtail
docker compose logs -f grafana

# PHP app loglarini to'g'ridan-to'g'ri ko'rish
docker exec php-app cat /var/log/app/app.log

# Servislarni qayta ishga tushirish
docker compose restart

# Hamma narsani o'chirib qaytadan boshlash
docker compose down -v
docker compose up -d --build

# Loki tayyor mi tekshirish
curl http://localhost:3100/ready

# Lokidan loglarni so'rash
curl -G http://localhost:3100/loki/api/v1/query --data-urlencode 'query={job="php-app"}'
```

---

## Muammolar va yechimlari

### Grafanada log ko'rinmayapti
1. PHP ilovaga bir necha marta kiring: `http://localhost:8080`
2. Loglar borligini tekshiring: `docker exec php-app cat /var/log/app/app.log`
3. Promtail ishlamoqdami: `docker compose logs promtail`
4. Loki tayyor mi: `curl http://localhost:3100/ready`

### Telegram alert kelmayapti
1. Bot token va Chat ID to'g'ri kiritilganini tekshiring
2. Bot guruhga qo'shilganini tekshiring
3. Grafana -> Alerting -> Contact points -> "Test" tugmasini bosing
4. Grafana loglarni tekshiring: `docker compose logs grafana`

### Docker xatosi
```bash
# Barcha containerlani to'xtatib, qaytadan boshlang
docker compose down -v
docker compose up -d --build
```

---

## Fayl tuzilishi

```
my-first-project/
├── docker-compose.yml          # Barcha servislar konfiguratsiyasi
├── .gitignore
├── README.md                   # Shu fayl
├── php-app/
│   ├── Dockerfile              # PHP image yaratish
│   └── index.php               # Asosiy PHP ilova (log generatsiya)
├── loki/
│   └── loki-config.yml         # Loki konfiguratsiyasi
├── promtail/
│   └── promtail-config.yml     # Promtail konfiguratsiyasi
└── grafana/
    ├── grafana.ini              # Grafana asosiy sozlamalari
    └── provisioning/
        ├── datasources/
        │   └── datasources.yml  # Loki datasource
        ├── dashboards/
        │   ├── dashboards.yml   # Dashboard provisioning
        │   └── json/
        │       └── php-monitoring.json  # Dashboard JSON
        └── alerting/
            └── alerts.yml       # Alert qoidalari + Telegram
```
