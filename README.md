# FamilyMeal - KI-gestützte Familien-Ernährungsplattform

Eine intelligente Meal-Planning-Plattform für Familien mit unterschiedlichen Ernährungszielen.

## Features

- **Familien-Profile**: Mehrere Familienmitglieder mit individuellen Kalorienzielen
- **TDEE-Berechnung**: Automatische Berechnung des Kalorienbedarfs basierend auf biometrischen Daten
- **Präferenz-System**: Likes, Dislikes, Allergien pro Person und Zutat
- **AI Meal Planning**: KI-generierte Wochenpläne (OpenAI GPT-4)
- **Portionsberechnung**: "Ein Topf, verschiedene Portionen" - skalierte Mengen pro Person
- **Einkaufslisten**: Automatisch generiert mit Inventar-Abgleich
- **Stripe Payment**: Subscription-basiertes Geschäftsmodell
- **E-Mail-Versand**: Wöchentliche Meal-Plan E-Mails

## Tech Stack

- **Backend**: PHP 8.1+ mit Slim Framework 4
- **Datenbank**: SQLite
- **Frontend**: Alpine.js + Tailwind CSS
- **Payment**: Stripe Checkout
- **AI**: Anthropic Claude API
- **Email**: PHPMailer

## Installation

### 1. Voraussetzungen

- PHP 8.1+
- Composer
- SQLite3
- Apache mit mod_rewrite (oder nginx)

### 2. Installation

```bash
# Projekt klonen oder entpacken
cd nutrition

# Dependencies installieren
composer install

# Konfiguration kopieren
cp config/config.php config/config.local.php

# config.local.php anpassen:
# - JWT Secret (64 Zeichen)
# - Stripe API Keys
# - OpenAI API Key
# - SMTP Einstellungen
```

### 3. Datenbank initialisieren

```bash
# Die Datenbank wird automatisch beim ersten API-Aufruf erstellt
# Oder manuell:
php -r "include 'public/index.php';"

# Sample-Daten laden
php scripts/seed_sample_data.php

# Admin-User erstellen
php scripts/setup_admin.php
```

### 4. Webserver konfigurieren

**Apache (.htaccess ist bereits konfiguriert)**
```apache
DocumentRoot /path/to/nutrition/public
```

**Nginx:**
```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}

location /api {
    try_files $uri /index.php?$query_string;
}
```

### 5. Entwicklungsserver starten

```bash
composer start
# Öffne http://localhost:8000/app.html
```

## Konfiguration

### config/config.local.php

```php
<?php
return [
    'app' => [
        'url' => 'https://yourdomain.com',
        'debug' => false,
    ],
    'jwt' => [
        'secret' => 'YOUR_64_CHAR_SECRET_KEY_HERE...',
    ],
    'stripe' => [
        'public_key' => 'pk_live_xxxxx',
        'secret_key' => 'sk_live_xxxxx',
        'webhook_secret' => 'whsec_xxxxx',
        'prices' => [
            'basic' => 'price_xxxxx',
            'premium' => 'price_xxxxx',
        ],
    ],
    'anthropic' => [
        'api_key' => 'sk-ant-xxxxx',
        'model' => 'claude-sonnet-4-20250514',
    ],
    'mail' => [
        'host' => 'smtp.yourprovider.com',
        'username' => 'your@email.com',
        'password' => 'your_password',
    ],
];
```

## Cron Jobs

```bash
# Wöchentliche Meal-Plan Generierung (Sonntag 18:00)
0 18 * * 0 php /path/to/scripts/cron_weekly_mealplan.php >> /var/log/mealplan.log

# E-Mail Queue verarbeiten (alle 5 Minuten)
*/5 * * * * php /path/to/scripts/process_email_queue.php
```

## API Endpoints

### Auth
- `POST /api/auth/register` - Registrierung
- `POST /api/auth/login` - Login
- `GET /api/auth/me` - Aktueller User
- `POST /api/auth/forgot-password` - Passwort vergessen
- `POST /api/auth/reset-password` - Passwort zurücksetzen

### Profile
- `GET /api/profiles` - Alle Profile
- `POST /api/profiles` - Profil erstellen
- `GET /api/profiles/{id}` - Profil Details
- `PUT /api/profiles/{id}` - Profil aktualisieren
- `POST /api/profiles/{id}/preferences/bulk` - Präferenzen setzen

### Meal Plans
- `POST /api/meal-plans/generate` - Plan generieren (AI)
- `GET /api/meal-plans/current` - Aktueller Plan
- `GET /api/meal-plans/{id}` - Plan Details
- `GET /api/meal-plans/{id}/shopping-list` - Einkaufsliste

### Payments
- `GET /api/plans` - Verfügbare Pläne
- `GET /api/subscription/status` - Abo-Status
- `POST /api/subscription/checkout` - Checkout starten
- `POST /api/webhooks/stripe` - Stripe Webhook

## Projektstruktur

```
nutrition/
├── config/
│   ├── config.php          # Basis-Konfiguration
│   └── config.local.php    # Lokale Überschreibungen (gitignored)
├── database/
│   └── schema.sql          # Datenbankschema
├── public/
│   ├── index.php           # API Entry Point
│   ├── app.html            # Frontend SPA
│   ├── admin/              # Admin Dashboard
│   └── .htaccess
├── scripts/
│   ├── cron_weekly_mealplan.php
│   ├── seed_sample_data.php
│   └── setup_admin.php
├── src/
│   ├── Controllers/
│   ├── Middleware/
│   ├── Models/
│   └── Services/
└── templates/
    └── emails/
```

## Subscription Pläne

| Plan | Preis | Profile | Plans/Monat | Features |
|------|-------|---------|-------------|----------|
| Free Trial | 0€ | 2 | 1 | Basis-Rezepte, Einkaufsliste |
| Basic | 4.99€ | 4 | 4 | Alle Rezepte, Inventar |
| Premium | 9.99€ | 8 | Unlimited | Alles + Kosten-Tracking |

## Lizenz

Proprietär - Alle Rechte vorbehalten
