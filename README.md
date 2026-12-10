<p align="center">English | <a href="README.ko.md">한국어</a></p>

# Gnuboard7

**The clean open-source CMS for builders and agents.**
Enterprise-grade foundation. Minimal tokens.

<p align="center">
  <a href="#"><img src="https://img.shields.io/badge/version-7.2.2-blue" alt="Version"></a>
  <a href="#"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP"></a>
  <a href="#"><img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white" alt="Laravel"></a>
  <a href="#"><img src="https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black" alt="React"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-green" alt="License"></a>
  <a href="#"><img src="https://img.shields.io/badge/status-Stable-brightgreen" alt="Status"></a>
</p>

<p align="center">
  <a href="https://g7.gnuboard.com"><strong>Live Demo</strong></a> ·
  <a href="https://g7.gnuboard.com/admin"><strong>Admin Demo</strong></a>
</p>

<p align="center">
  <sub>The demo UI language follows your browser (Korean/English); you can switch it in the UI.</sub>
</p>

---

[About](#about-gnuboard7) · [Key Features](#key-features) · [Tech Stack](#tech-stack) · [Architecture](#architecture) · [Quick Start](#quick-start) · [Bundled Extensions](#bundled-extensions) · [Business Models](#business-models) · [Migrating from Gnuboard 5](#migrating-from-gnuboard-5) · [Documentation](#documentation) · [Contributing](#contributing) · [Team](#team) · [Community](#community) · [Changelog](#changelog) · [License](#license)

---

## About Gnuboard7

**Gnuboard7** is an open-source CMS designed so that anyone can build their own web platform quickly, together with AI agents.

Declarative layouts, an extension system that never touches the core, and agent development rules built into the repository let agents read and write only what matters — so you can build community or storefront services with **minimal tokens**, on an enterprise-grade foundation where access control, i18n, identity verification, and payments are built in from day one. It is the next generation of Gnuboard, Korea's most widely used open-source CMS for 23 years, built anew on Laravel and React.

- **Declarative layout engine**: define React-based UI declaratively with HTML-like markup (`.g7.html`) alone, no React knowledge required — the server compiles it into a runtime JSON contract at install time. Modules and plugins inject or extend UI dynamically without a frontend build. When you need something more advanced, you can develop and register custom React components
- **One platform, many business models**: community, storefront — extend it to fit your business
- **Fine-grained access control**: Role + Permission + Scope, a three-tier model that keeps control as your service grows
- **Global-ready**: native i18n support, locale-driven UI, multi-currency handling
- **Extension system**: modules + plugins + templates, a three-layer structure that adds functionality without touching the core

---

## Key Features

Everything a modern web platform needs, built in.

| Area | Description |
|------|-------------|
| **Modular architecture** | Modules + plugins + templates, a three-layer extension structure. Independent modules (boards, commerce, and more) can be developed without modifying the core. Hook-based injection preserves the clear layering of the Service-Repository pattern |
| **Language pack system** | Install a new language from a ZIP file or GitHub URL without touching the core. Official bundled language packs (Japanese and others) are ready to use immediately, and labels an operator has edited are preserved per sub-key so a language pack never overwrites them. Packs apply independently to modules, plugins, and templates |
| **Localization** | A consistent multilingual development experience from backend to frontend. Active language packs automatically enrich notification channel labels, provider/registry payloads, and settings catalogs (payment methods, currencies, shippable countries). Activity log and message surfaces are separated so modules and plugins describe their own domain labels in their own territory |
| **Payment gateways** | A foundation for growing beyond a local business into global commerce. Payment integrations attach through the same extension-point pattern, and international gateways ship as separate plugins |
| **Access control** | Control menus, features, and even data scope per role. Role + Permission + Scope three-tier access control provides flexible management that mirrors your organization |
| **Identity verification (IDV)** | Every verification point — signup, password reset, sensitive operations — is managed centrally through declarative route/hook-level policies. The core ships a mail provider built in, and external providers (Korean identity-verification services such as KG Inicis and NHN KCP, as well as SMS, PortOne, and Stripe Identity-style services) attach through the same provider contract. When the server returns HTTP 428, the frontend interceptor opens a verification modal automatically and replays the original request on success |
| **Social and company-account login** | Social login (Kakao, Naver, Google, and more) and company-account login (SAML, OIDC, LDAP) pass through the same security gates as password login (account lockout, two-factor authentication, dormant-account reactivation). Members who sign in only through an external provider, without a password, are supported |
| **Security** | Automatic input validation, token-based authentication, layered defense (CSRF/XSS/SQL injection), login throttling and account lockout (HTTP 423), and automatic blocking of the installer after setup (HTTP 410) are built in. Turn on two-factor authentication (including authenticator-app OTP), a password policy, admin IP restrictions, and a Content Security Policy (CSP); extension and core packages are installed only after their signature is checked |
| **Flexible screen composition** | Define a screen structure and see it applied immediately. Web-app-grade dynamic screens are achievable with markup authoring (`.g7.html`) alone, no frontend infrastructure required |
| **Layout editor** | A WYSIWYG layout editor lets you place screen blocks directly and see the result right away |
| **Proven foundation** | Built on Laravel + React — a stack adopted by companies worldwide, offering high extensibility and flexible UI implementation |
| **Shared cache system** | `CacheInterface` plus three drivers (core/module/plugin) isolate key prefixes automatically (`g7:core:`, `g7:module.{id}:`, `g7:plugin.{id}:`). Tag-based automatic invalidation and central TTL management via `g7_core_settings('cache.*_ttl')` keep operations free of hardcoded values |
| **Notification system** | A three-tier model — Definition × Template × Recipients — supports independent multi-channel delivery over mail, database, and real-time broadcast (Reverb), and plugins can add SMS and KakaoTalk messages. Targeting by author, role, specific users, or permission holders, plus hook-based dispatch, lets modules register their own notifications freely |
| **SEO** | Powered by `jaybizzle/crawler-detect`, roughly 1,000 bot types (search engines, social unfurlers, AI search) are detected automatically: bots receive static HTML while regular users get the SPA. OG/Twitter card metadata, domain schemas declared by modules (Article/Product/Offer/AggregateRating), automatic and manual sitemap generation, and generator meta tags are all provided by the core |
| **Activity log** | Administrator and user activity is recorded and searchable automatically. The Monolog-based structure is easy to extend, and action labels resolve from a module's or plugin's own translation files first, so each domain describes itself |
| **Search** | Full-text search powered by Laravel Scout, covering key content such as products and posts |
| **Visitor analytics** | Visits, page views, referrers, devices, regions, and search terms are collected on your own site — no external analytics tool — and reviewed on admin screens and in weekly or monthly report emails. Choose the collection level: store IP, consent-linked, or anonymous |
| **Privacy protection** | Destruction or anonymization of personal data past its retention period and dormant-account handling (advance notice → dormant → automatic withdrawal) run automatically. Review target counts and lists before turning them on |
| **Easy install and updates** | Install on shared hosting, FTP-only hosting, or hosting without server shell (SSH) access, and update the core with a button in the admin screen. Updates keep the screens an operator edited and roll back to the backup automatically if something fails |

---

## Tech Stack

| Layer | Technology |
|-------|------------|
| **Backend** | PHP 8.2+, Laravel 12.x, MySQL 8.0+ / MariaDB 10.3+, Redis 6.0+ |
| **Frontend** | React 19, Vite, Tailwind CSS 4 (dark mode supported) |
| **Authentication** | Laravel Sanctum (Bearer tokens) |
| **Testing** | PHPUnit 11.x, Vitest |
| **Code quality** | Laravel Pint (PSR-12) |

---

## Architecture

```
Gnuboard7
├── Core (Laravel 12)
│   ├── Controller → FormRequest → Service → Repository → Model
│   ├── Hook System (Action / Filter)
│   ├── Permission (Role → Permission → Scope)
│   ├── Identity Verification (Policy × Purpose × Provider × Message)
│   ├── Language Pack (virtual protected rows + ZIP/GitHub install + sub-key preservation)
│   ├── Notification (Definition × Template × Recipients)
│   ├── Schedule & Queue (DB-backed scheduled tasks · queue management · web cron)
│   ├── Package Signing (SHA-256 + Ed25519 · trusted keys)
│   └── SEO (Bot Detection → Static HTML → Cache → Sitemap)
│
├── Extensions
│   ├── Modules    — board, commerce, page ...
│   ├── Plugins    — payment, verification, marketing ...
│   ├── Templates  — admin UI, user UI
│   └── LanguagePacks — official and third-party packs (Japanese and more)
│
└── Template Engine
    ├── JSON Layout → React Components
    └── Dynamic Rendering + Data Binding
```

### How the template engine works

In Gnuboard7 you **declare the UI structure in `.g7.html` markup**; the server compiles it into JSON (the runtime contract) at install time, and the engine interprets that JSON and renders React components.

#### What it gives you

- Build React-based UI from markup authoring (`.g7.html`) alone — screen development without React expertise
- Modules and plugins inject or extend UI dynamically, with no frontend build
- Develop and register custom React components when a screen needs something more advanced
- Scroll restoration on back navigation, a leave confirmation for screens with unsaved changes (`leave_guard`), and link-style navigation that opens in a new tab — all by declaration
- Because the UI is defined as data (JSON) rather than code, a **WYSIWYG layout editor** lets non-developers place and edit screen blocks and see the result immediately

```mermaid
flowchart TB
    subgraph Backend ["🔧 Backend — Laravel"]
        A["📄 Layout source .g7.html<br/>compiled to JSON at install"] --> B["⚙️ LayoutService"]
        B --> |"inheritance<br/>extends / partial"| B
        M["📦 Module layout"] -.-> |"layout_extensions<br/>extension_point injection"| B
        P["🔌 Plugin layout"] -.-> |"layout_extensions<br/>extension_point injection"| B
        B --> C["🔒 Permission filtering<br/>drop components per user"]
        C --> D["📨 Merged JSON response<br/>cached · 1 hour TTL"]
    end

    subgraph Frontend ["⚛️ Frontend — React"]
        D --> E["📥 LayoutLoader<br/>receive layout JSON"]
        E --> F["💾 State init<br/>_global · _local · _computed"]
        E --> G["🌐 Data source loading<br/>parallel API calls"]
        F & G --> H["🎨 DynamicRenderer"]

        H --> I{"❓ Condition eval<br/>if expression"}
        I --> |"✅ true"| J["🗂️ ComponentRegistry<br/>name → React component"]
        I --> |"❌ false"| K["⏭️ Skip rendering"]

        J --> L["🔗 Data binding<br/>expression → value"]
        L --> N["🖱️ Event binding<br/>onClick → ActionDispatcher"]
        N --> O["✨ React render"]
    end

    subgraph Actions ["👆 User interaction"]
        O --> |"click · input"| Q["🎯 ActionDispatcher"]
        Q --> R["🧭 navigate — page transition"]
        Q --> S["📡 apiCall — API request"]
        Q --> T["🔄 setState — state change"]
        Q --> U["📋 openModal — open a modal"]
        S --> |"onSuccess · onError"| Q
        T --> |"state change → re-render"| H
    end

    style Backend fill:#dbeafe,stroke:#2563eb,stroke-width:2px,color:#1e3a5f
    style Frontend fill:#d1fae5,stroke:#059669,stroke-width:2px,color:#064e3b
    style Actions fill:#fce7f3,stroke:#db2777,stroke-width:2px,color:#831843

    style A fill:#2563eb,stroke:#1d4ed8,color:#fff
    style B fill:#2563eb,stroke:#1d4ed8,color:#fff
    style M fill:#7c3aed,stroke:#6d28d9,color:#fff
    style P fill:#7c3aed,stroke:#6d28d9,color:#fff
    style C fill:#dc2626,stroke:#b91c1c,color:#fff
    style D fill:#059669,stroke:#047857,color:#fff

    style E fill:#059669,stroke:#047857,color:#fff
    style F fill:#0891b2,stroke:#0e7490,color:#fff
    style G fill:#0891b2,stroke:#0e7490,color:#fff
    style H fill:#d97706,stroke:#b45309,color:#fff
    style I fill:#d97706,stroke:#b45309,color:#fff
    style J fill:#2563eb,stroke:#1d4ed8,color:#fff
    style K fill:#6b7280,stroke:#4b5563,color:#fff
    style L fill:#7c3aed,stroke:#6d28d9,color:#fff
    style N fill:#7c3aed,stroke:#6d28d9,color:#fff
    style O fill:#059669,stroke:#047857,color:#fff

    style Q fill:#e11d48,stroke:#be123c,color:#fff
    style R fill:#be185d,stroke:#9d174d,color:#fff
    style S fill:#be185d,stroke:#9d174d,color:#fff
    style T fill:#be185d,stroke:#9d174d,color:#fff
    style U fill:#be185d,stroke:#9d174d,color:#fff

    linkStyle default stroke:#374151,stroke-width:2px
```

**Layout example** — you author in `.g7.html` markup like the block below; at install time the server compiles it into the runtime contract JSON shown beneath it, which renders as a real React UI:

```html
<layout name="product_list" version="1.0.0">
  <data-source id="products" endpoint="/api/modules/sirsoft-ecommerce/products" method="GET"/>
  <div>
    <h1>$t:product_list</h1>
    <div data-each="item in {{products?.data?.data}}">
      <span>{{item.name}}</span>
    </div>
    <button data-if="{{products?.data?.abilities?.can_create}}">
      <on type="click">
        <navigate path="/products/create"/>
      </on>
      $t:add
    </button>
  </div>
</layout>
```

> Above is the authoring source (`.g7.html`); below is its compiled result, the runtime contract JSON.

```json
{
  "version": "1.0.0",
  "layout_name": "product_list",
  "data_sources": [
    {
      "id": "products",
      "endpoint": "/api/modules/sirsoft-ecommerce/products",
      "method": "GET"
    }
  ],
  "components": [
    {
      "type": "basic",
      "name": "Div",
      "children": [
        {
          "type": "basic",
          "name": "H1",
          "text": "$t:product_list"
        },
        {
          "type": "basic",
          "name": "Div",
          "iteration": {
            "source": "{{products?.data?.data}}",
            "item_var": "item"
          },
          "children": [
            {
              "type": "basic",
              "name": "Span",
              "text": "{{item.name}}"
            }
          ]
        },
        {
          "type": "basic",
          "name": "Button",
          "if": "{{products?.data?.abilities?.can_create}}",
          "actions": [
            {
              "type": "click",
              "handler": "navigate",
              "params": {
                "path": "/products/create"
              }
            }
          ],
          "text": "$t:add"
        }
      ]
    }
  ]
}
```

Activating a module or plugin injects its UI and components automatically.
Developers add or change UI with markup authoring alone — no separate frontend build — and UI elements are shown or hidden automatically according to permissions (abilities).

### Core systems

The systems below work together to hold the platform up.

#### 1. Extension system — three principles

1. **Minimal core modification** — all business logic lives in modules and plugins
2. **Dynamic loading** — discovered automatically by directory scan, with no `composer.json` hardcoding
3. **Hook-based extension** — functionality is injected at the service layer through action and filter hooks

#### 2. Hook system (Action / Filter)

A lightweight hook system that operates separately from Laravel events. Actions handle side effects (logging, notifications); filters transform values (injecting defaults, extending permissions).

```php
// Publish hooks from the service layer
HookManager::doAction('core.user.after_create', $user, $data);
$data = HookManager::applyFilters('core.user.filter_create_data', $data);

// A module listener subscribes to the hook (auto-discovered)
public static function getSubscribedHooks(): array
{
    return [
        'core.user.after_create' => ['method' => 'onUserCreated', 'priority' => 20],
    ];
}
```

Modules and plugins only need to place a class in their `Listeners/` directory and `HookListenerRegistrar` subscribes it automatically. Asynchronous execution through queue serialization is supported as well, and context such as `Auth::user()`, `request()->ip()`, and `App::getLocale()` is restored automatically inside the worker.

#### 3. Shared cache system

Built on `CacheInterface`, the **core, modules, and plugins** each manage their own cache without key collisions.

| Driver | Prefix | Purpose |
| --- | --- | --- |
| `CoreCacheDriver` | `g7:core:{key}` | Core services (layouts, SEO, notifications, settings) |
| `ModuleCacheDriver` | `g7:module.{identifier}:{key}` | Per-module isolated cache (board and product lists, cooldowns) |
| `PluginCacheDriver` | `g7:plugin.{identifier}:{key}` | Per-plugin isolated cache |

```php
// Register a module service in the BaseModuleServiceProvider::$cacheServices array
// and it is injected from the constructor type hint alone (same as the storage pattern)
public function __construct(
    private BoardRepositoryInterface $repository,
    private CacheInterface $cache, // ← g7:module.sirsoft-board: prefix applied automatically
) {}
```

- **Central TTL management** — every cache TTL follows `g7_core_settings('cache.*_ttl')`. No hardcoding
- **Automatic invalidation** — apply the `CacheInvalidatable` trait to a model and related caches are dropped by tag on `saved` / `deleted`
- **Lifecycle integration** — when a module is deactivated or removed, `ModuleManager` flushes that module's isolated cache in bulk
- **Frontend cache busting** — incrementing `ext.cache_version` propagates through the response `config.json` and invalidates browser caches via a `?v=` query parameter

#### 4. Notification system

Multi-channel notifications are managed through a three-tier model: **Definition × Template × Recipients**.

```text
┌─────────────────────┐      ┌───────────────────────┐      ┌─────────────────────┐
│ NotificationDefini- │ 1..N │ NotificationTemplate  │      │ Recipients (JSON)   │
│ tion                ├──────┤ (independent per      ├──────┤ - trigger_user      │
│ type=order.created  │      │  channel)             │      │ - related_user      │
│ variables=[...]     │      │ channel=mail|db|...   │      │ - role              │
│                     │      │ subject, body,        │      │ - specific_users    │
│                     │      │ click_url             │      │                     │
└─────────────────────┘      └───────────────────────┘      └─────────────────────┘
```

- **Definition** — declares the notification type, supported channels, and variable metadata
- **Template** — an independent subject, body, and click URL per channel (`mail` / `database` / `broadcast`). Administrators can customize them in multiple languages
- **Recipients** — recipient rules declared as JSON per template. Because they are per-template, you can branch freely: "mail to the buyer, database notification to role holders"

```php
// A module service only publishes a hook; the delivery pipeline runs automatically
HookManager::doAction('sirsoft-ecommerce.order.after_confirm', $order);

// ↓ NotificationHookListener → NotificationDispatcher:
// 1. Look up the order.confirmed definition
// 2. Iterate active templates (mail/database)
// 3. Resolve each template's recipients JSON → recipient collection
// 4. Deliver per channel to each recipient (GenericNotification)
// 5. Record the delivery in notification_logs
```

- Core notifications: members (`welcome`, `reset_password`, `password_changed`, password expiry notice and expiry, dormant-account pre-notice, conversion, and withdrawal notice), operations (sitemap generated or failed, scheduled task failed, visitor analytics weekly and monthly reports and storage-limit warnings), and identity verification messages per purpose. The source of truth is `notification_definitions` in `config/core.php`
- E-commerce module notifications: seven for orders and inquiries (`order_confirmed`, `order_shipped`, `order_completed`, `order_cancelled`, `new_order_admin`, `inquiry_received`, `inquiry_replied`), plus per-status notifications for claims (exchanges, returns, refunds) and a mileage-expiry notice. The source of truth is `module.php::getNotificationDefinitions()`; claim notifications and their hook names come from `ClaimStatusNotificationListener::notifiableStatuses()` — they are the product of claim type × customer-visible status, so copying the list here would quickly go stale
- Real-time broadcasting runs on Laravel Reverb (WebSocket). Where Reverb is not configured, it skips gracefully without errors
- A single `GenericNotification` class handles every notification — adding a new notification type requires no new notification class

#### 5. Language pack system

An operations tool for adding a new language without touching the core, with the same lifecycle as module, plugin, and template management (install → activate → update → remove, with automatic backup and rollback).

| Area | Behavior |
| --- | --- |
| Install paths | ZIP upload / GitHub URL / the `lang-packs/_bundled` bundled directory (synchronized in bulk on core updates) |
| Scope | Applied separately to the core, modules, plugins, and templates — a module pack activates only while the matching core pack is active |
| Preserving operator edits | Multilingual JSON columns record user overrides per sub-key (`name.ko` / `name.ja`), so editing one language's label preserves only that language while new languages sync automatically |
| Activation effects | On activation or deactivation, the entity seeders of affected modules and plugins re-run, so menus, permissions, roles, manifests, and notification labels reach the database immediately |
| Virtual protected rows | Korean and English are built into the core and bundled extensions and are always exposed as active and protected (editing and removal are blocked) |
| Security | Installation is blocked if a pack contains executable PHP beyond language translations |

Twenty-four official Japanese (ja) bundled packs — the core plus the main modules, plugins, and templates — are ready to use, and step 4 of the installer links language pack cards to your module, plugin, and template selection so they can be installed together.

> Details: [docs/extension/language-packs.md](docs/extension/language-packs.md) (Korean)

#### 6. Identity verification

Every verification point — signup, password reset, sensitive operations, the moment before payment — is managed centrally through declarative route/hook-level policies.

```text
┌────────────────────┐    ┌─────────────────────┐    ┌──────────────────────┐
│ Policy             │    │ Purpose             │    │ Provider             │
│ (enforcement point │    │ (verification goal, │    │ (mail, KCP, Inicis,  │
│  failure mode,     │ ◀▶ │  allowed channels,  │ ◀▶ │  SMS, external IDV)  │
│  step, conditions) │    │  source tracking)   │    │                      │
└────────────────────┘    └─────────────────────┘    └──────────────────────┘
            │                                                  │
            └──────────▶ Notification (policy × purpose) ◀──────┘
                                    │
                              GenericNotification
```

- **Policy as the single source of truth** — toggling a policy takes effect immediately without editing route code. Every API route matches against the policy database automatically
- **428 interceptor** — when the server returns HTTP 428, the frontend opens a verification modal automatically and replays the original request once verification succeeds
- **Declarative registration** — modules and plugins declare `module.php::getIdentityPolicies()` / `getIdentityPurposes()`, plus verification messages as notification definitions (`category => 'identity'`), and those are registered automatically on activation or update while preserving operator edits
- **Message templates** — verification mail is a notification definition managed under Settings > Notifications with multilingual subjects and bodies per purpose/policy, falling back in the order policy → purpose → default and following the notification channel switches
- **External provider slots** — plugins can inject their own SDK UI for services such as KCP, PortOne, Toss verification, or Stripe Identity through the standard G7 extension-point pattern
- **History management** — the admin screen offers tabs per verification method, unified search, multi-filters for status/purpose/channel/IP, and bulk destruction by retention period (180 days)

> Details: [docs/backend/identity-policies.md](docs/backend/identity-policies.md), [docs/backend/identity-providers.md](docs/backend/identity-providers.md), [docs/backend/identity-messages.md](docs/backend/identity-messages.md) (Korean)

#### 7. Privacy retention

Personal data whose retention period has ended is destroyed or anonymized per domain. The core owns the shared procedure — collection, the nightly batch, target counts, target lists and permission checks — and each domain owner (core members, the e-commerce module, the board module, …) implements only what its targets are and how to erase them.

- **Handler contract** — a module or plugin implements `PrivacyRetentionHandlerInterface` and registers it through the `core.privacy.retention_handlers` filter; the nightly `privacy:process-retention` batch, the target count and the target list API pick it up without core changes
- **Off by default** — every handler reads its own setting with a `false` fallback, and the batch re-checks the toggle before any irreversible processing
- **See before you turn it on** — each settings screen shows how many records would be processed even while the feature is off, and "View targets" opens an infinite-scroll list of exactly the records the batch will process (settings read + domain read permission required)
- **Same population everywhere** — the count, the list and the batch share one condition, so the number on screen is what actually gets processed
- **Dormant accounts** — a core-only lifecycle (advance notice → dormant → withdrawal notice → automatic withdrawal) with the same count and list screens

> Details: [docs/backend/privacy-retention.md](docs/backend/privacy-retention.md), [docs/backend/api/privacy.md](docs/backend/api/privacy.md) (Korean)

---

## Quick Start

### System requirements

- PHP 8.2+ with the required extensions (16 in total), including `ctype`, `curl`, `dom`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, and `zip`. Additional extensions (`gd`/`imagick`, `intl`, `redis`, `bcmath`, and others) are optional and only needed for the features that use them — see [docs/requirements.md](docs/requirements.md). Modules and plugins may declare extra PHP extensions in their `composer.json` (`require`/`suggest` `ext-*`), which are checked on install and shown in the admin screens
- MySQL 8.0+ or MariaDB 10.3+ (utf8mb4)
- Composer 2.x
- Node.js 20+ (only needed when building frontend assets)
- A web server (Apache, Nginx, Caddy, or IIS). Pointing the document root at `public/` is the standard layout; hosting where the document root cannot be changed, sub-path installs, and FTP-only hosting are also supported ([INSTALL.md](INSTALL.md) methods 6–8)
- The PHP `sodium` extension (recommended — verifies extension and core package signatures; without it, packages are treated as unsigned)
- Redis 6.0+ (optional — recommended for cache and queue in production)

### Installation

```bash
# 1. Clone the project
git clone https://github.com/gnuboard/g7.git
cd g7

# 2. (Optional) Install PHP dependencies — you can skip this step:
#    the setup wizard installs them automatically with the production
#    configuration when vendor/ is absent. Do not use a plain composer
#    install on a production site; it pulls in development packages.
composer install --no-dev --optimize-autoloader

# 3. Copy the environment file
cp .env.example .env

# 4. Point your web server's document root at the public/ directory,
#    then open /install in a browser and follow the setup wizard
```

The setup wizard creates the application key, configures the database connection, runs the migrations, and lets you choose which modules, plugins, templates, and language packs to install. Once setup completes, the installer endpoints are blocked automatically (HTTP 410).

You can run the same installation from a server terminal without a browser — interactively, or non-interactively with options and environment variables only:

```bash
php g7-install                       # interactive
php g7-install --no-interaction ...  # automation — see "방법 5" in INSTALL.md
```

On hosting without server shell (SSH) access, upload the release ZIP and `g7-setup.php` over FTP and install from the browser; later updates also run from the admin screen.

> Detailed installation guide (Korean): [INSTALL.md](INSTALL.md). To update a running site, see the [upgrade section of INSTALL.md](INSTALL.md#업그레이드) and the [7.1.x → 7.2.0 upgrade notes](docs/upgrade/7.1.x-to-7.2.0.md) (Korean).

---

## Bundled Extensions

### Modules

| Module | Description |
|--------|-------------|
| **sirsoft-board** | Boards — multiple boards, comments, file attachments |
| **sirsoft-ecommerce** | Storefront — products, orders, payments, shipping, cancellations/returns/exchanges/refunds, coupons, mileage, product inquiries |
| **sirsoft-page** | Pages — static content management |

### Plugins

| Plugin | Description |
|--------|-------------|
| **sirsoft-pay_kginicis** | KG Inicis payment integration (Korean payment gateway) |
| **sirsoft-pay_nicepayments** | NICE Payments integration (Korean payment gateway, unified checkout) |
| **sirsoft-pay_nhnkcp** | NHN KCP payment integration (Korean payment gateway, Standard Pay) |
| **sirsoft-tosspayments** | Toss Payments integration (Korean payment gateway) |
| **sirsoft-verification_kginicis** | KG Inicis identity verification (Korean identity verification) |
| **sirsoft-verification_nhnkcp** | NHN KCP mobile identity verification (Korean identity verification) |
| **sirsoft-totp** | Authenticator app two-factor login (RFC 6238 TOTP) |
| **sirsoft-social_login** | Social login (Kakao, Naver, Google, Facebook, generic OIDC) |
| **sirsoft-sso** | Enterprise single sign-on (SAML 2.0, OpenID Connect, LDAP/Active Directory, SCIM 2.0 provisioning) |
| **sirsoft-daum_postcode** | Daum postcode lookup (Korean address search) |
| **sirsoft-marketing** | Marketing tools |
| **sirsoft-koreaexim** | Korea Eximbank exchange rate updates and history |
| **sirsoft-ckeditor5** | CKEditor 5 editor |
| **sirsoft-cdn_cloudfront** | Amazon CloudFront CDN for public image thumbnails and assets, with cache invalidation |
| **sirsoft-gdpr** | Privacy and GDPR support |
| **sirsoft-popup** | Popup layer for notices and promotions |
| **sirsoft-message_bizppurio** | Bizppurio messaging (SMS/LMS and KakaoTalk alimtalk delivery) |
| **sirsoft-hero_section** | Hero section (main banner) management and user screen slider |

### Templates

| Template | Description |
|----------|-------------|
| **sirsoft-admin_basic** | Default admin template |
| **sirsoft-basic** | Default user template |

### Bundled language packs

Official language packs you can install alongside the initial setup, so the core and the main modules, plugins, and templates share one consistent translation from the start.

| Identifier | Description |
| ---------- | ----------- |
| **g7-core-ja** | Core, Japanese |
| **g7-module-sirsoft-board-ja** | Board module, Japanese |
| **g7-module-sirsoft-ecommerce-ja** | E-commerce module, Japanese |
| **g7-module-sirsoft-page-ja** | Page module, Japanese |
| **g7-plugin-sirsoft-cdn_cloudfront-ja** | CloudFront CDN plugin, Japanese |
| **g7-plugin-sirsoft-ckeditor5-ja** | CKEditor 5 plugin, Japanese |
| **g7-plugin-sirsoft-daum_postcode-ja** | Daum postcode plugin, Japanese |
| **g7-plugin-sirsoft-gdpr-ja** | Privacy/GDPR plugin, Japanese |
| **g7-plugin-sirsoft-hero_section-ja** | Hero section plugin, Japanese |
| **g7-plugin-sirsoft-marketing-ja** | Marketing plugin, Japanese |
| **g7-plugin-sirsoft-koreaexim-ja** | Korea Eximbank exchange rates plugin Japanese |
| **g7-plugin-sirsoft-message_bizppurio-ja** | Bizppurio messaging plugin, Japanese |
| **g7-plugin-sirsoft-pay_kginicis-ja** | KG Inicis payment plugin, Japanese |
| **g7-plugin-sirsoft-pay_nicepayments-ja** | NICE Payments plugin, Japanese |
| **g7-plugin-sirsoft-pay_nhnkcp-ja** | NHN KCP payment plugin, Japanese |
| **g7-plugin-sirsoft-popup-ja** | Popup plugin, Japanese |
| **g7-plugin-sirsoft-social_login-ja** | Social login plugin, Japanese |
| **g7-plugin-sirsoft-sso-ja** | Single Sign-On plugin, Japanese |
| **g7-plugin-sirsoft-tosspayments-ja** | Toss Payments plugin, Japanese |
| **g7-plugin-sirsoft-totp-ja** | Authenticator app (TOTP) two-factor plugin, Japanese |
| **g7-plugin-sirsoft-verification_kginicis-ja** | KG Inicis identity verification plugin, Japanese |
| **g7-plugin-sirsoft-verification_nhnkcp-ja** | NHN KCP mobile identity verification plugin, Japanese |
| **g7-template-sirsoft-admin_basic-ja** | Default admin template, Japanese |
| **g7-template-sirsoft-basic-ja** | Default user template, Japanese |

> Korean and English are built into the core and bundled extensions and are always active without installation. Any other language can be added freely from a ZIP file or a GitHub URL.

### Sample extensions for learning

Minimal implementations for learning the extension system. They appear in the admin UI when the "include hidden" toggle is on, and are always visible from the CLI.

| Identifier | Type | Description |
| ---------- | ---- | ----------- |
| **gnuboard7-hello_module** | Module | Memo CRUD plus a hook publishing demo |
| **gnuboard7-hello_plugin** | Plugin | Action/filter hook subscription demo |
| **gnuboard7-hello_admin_template** | Admin template | A minimal set of basic components |
| **gnuboard7-hello_user_template** | User template | Home page plus a memo list integration |

> Each sample extension also ships a bundled Japanese language pack (four in all, such as `g7-module-gnuboard7-hello_module-ja`).

---

## Business Models

One Gnuboard7 installation can run a range of businesses.

| Model | Description | Status |
|-------|-------------|--------|
| **Community** | Boards, comments, member management | Stable |
| **Commerce** | Product registration, orders, payments, shipping, cancellation/return/exchange/refund management | Stable |

---

## Migrating from Gnuboard 5

A migration tool from Gnuboard 5 is planned.

---

## Documentation

> Documentation is currently available in Korean only. English documentation is planned.

| Document | Link |
|----------|------|
| Installation guide | [INSTALL.md](INSTALL.md) |
| Full documentation | [docs/README.md](docs/README.md) |
| System requirements | [docs/requirements.md](docs/requirements.md) |
| Upgrade notes | [docs/upgrade/7.1.x-to-7.2.0.md](docs/upgrade/7.1.x-to-7.2.0.md) |
| Command cheat sheet | [docs/cheatsheet.md](docs/cheatsheet.md) |
| Developer screens (custom) | [docs/custom-development.md](docs/custom-development.md) |
| Backend development | [docs/backend/README.md](docs/backend/README.md) |
| Frontend development | [docs/frontend/README.md](docs/frontend/README.md) |
| Database | [docs/database-guide.md](docs/database-guide.md) |
| Extension system | [docs/extension/README.md](docs/extension/README.md) |
| Module development | [docs/extension/module-basics.md](docs/extension/module-basics.md) |
| Plugin development | [docs/extension/plugin-development.md](docs/extension/plugin-development.md) |
| Template development | [docs/extension/template-basics.md](docs/extension/template-basics.md) |
| Testing | [docs/testing-guide.md](docs/testing-guide.md) |
| API reference | [docs/backend/api/README.md](docs/backend/api/README.md) |
| API documentation policy | [docs/backend/api-documentation.md](docs/backend/api-documentation.md) |

---

## Contributing

Gnuboard7 is an open-source project, and contributions of every kind are welcome.

- Bug reports and feature proposals: [GitHub Issues](https://github.com/gnuboard/g7/issues)
- Code style: Laravel Pint (PSR-12)
- Testing: PHPUnit (backend) + Vitest (frontend)
- AI collaboration: the repository ships a development rule specification for AI agents (AGENTS.md) along with MCP debugging tools, so AI tooling fits naturally into the workflow

---

## Team

Developed by **[SIRSOFT](https://sir.kr)**.

### Core Team

<p>
  <a href="https://github.com/HeuJung"><img src="https://github.com/HeuJung.png" width="60" alt="HeuJung"></a>&nbsp;&nbsp;
  <a href="https://github.com/chym1217"><img src="https://github.com/chym1217.png" width="60" alt="chym1217"></a>&nbsp;&nbsp;
  <a href="https://github.com/thisgun"><img src="https://github.com/thisgun.png" width="60" alt="thisgun"></a>
</p>

### Community Contributors

Thanks to everyone who reported an issue or suggested a feature that shipped — the list below is compiled from the attributions in our changelogs.

<!-- community-contributors:start -->
<p>
  <a href="https://github.com/glitter-gim" title="glitter-gim"><img src="https://github.com/glitter-gim.png" width="48" alt="glitter-gim"></a>
  <a href="https://github.com/jiwonpapa" title="jiwonpapa"><img src="https://github.com/jiwonpapa.png" width="48" alt="jiwonpapa"></a>
  <a href="https://github.com/Tuwasduliebst" title="Tuwasduliebst"><img src="https://github.com/Tuwasduliebst.png" width="48" alt="Tuwasduliebst"></a>
  <a href="https://github.com/lyg-kaban" title="lyg-kaban"><img src="https://github.com/lyg-kaban.png" width="48" alt="lyg-kaban"></a>
  <a href="https://github.com/digitalnomadxxx" title="digitalnomadxxx"><img src="https://github.com/digitalnomadxxx.png" width="48" alt="digitalnomadxxx"></a>
  <a href="https://github.com/jordy-bitree" title="jordy-bitree"><img src="https://github.com/jordy-bitree.png" width="48" alt="jordy-bitree"></a>
  <a href="https://github.com/laelbe" title="laelbe"><img src="https://github.com/laelbe.png" width="48" alt="laelbe"></a>
  <a href="https://github.com/bigmsg" title="bigmsg"><img src="https://github.com/bigmsg.png" width="48" alt="bigmsg"></a>
  <a href="https://github.com/hhkwoong" title="hhkwoong"><img src="https://github.com/hhkwoong.png" width="48" alt="hhkwoong"></a>
  <a href="https://github.com/eondcom" title="eondcom"><img src="https://github.com/eondcom.png" width="48" alt="eondcom"></a>
  <a href="https://github.com/abc101" title="abc101"><img src="https://github.com/abc101.png" width="48" alt="abc101"></a>
  <a href="https://github.com/hwaryeon1234" title="hwaryeon1234"><img src="https://github.com/hwaryeon1234.png" width="48" alt="hwaryeon1234"></a>
  <a href="https://github.com/koojunho" title="koojunho"><img src="https://github.com/koojunho.png" width="48" alt="koojunho"></a>
  <a href="https://github.com/keidichoi-gif" title="keidichoi-gif"><img src="https://github.com/keidichoi-gif.png" width="48" alt="keidichoi-gif"></a>
  <a href="https://github.com/kitrio" title="kitrio"><img src="https://github.com/kitrio.png" width="48" alt="kitrio"></a>
  <a href="https://github.com/yks118" title="yks118"><img src="https://github.com/yks118.png" width="48" alt="yks118"></a>
  <a href="https://github.com/movielee2020" title="movielee2020"><img src="https://github.com/movielee2020.png" width="48" alt="movielee2020"></a>
  <a href="https://github.com/ChoDongHyeon" title="ChoDongHyeon"><img src="https://github.com/ChoDongHyeon.png" width="48" alt="ChoDongHyeon"></a>
  <a href="https://github.com/comtylove-netizen" title="comtylove-netizen"><img src="https://github.com/comtylove-netizen.png" width="48" alt="comtylove-netizen"></a>
  <a href="https://github.com/devrhee16" title="devrhee16"><img src="https://github.com/devrhee16.png" width="48" alt="devrhee16"></a>
  <a href="https://github.com/GyusoonKim" title="GyusoonKim"><img src="https://github.com/GyusoonKim.png" width="48" alt="GyusoonKim"></a>
  <a href="https://github.com/KimTaeMoon" title="KimTaeMoon"><img src="https://github.com/KimTaeMoon.png" width="48" alt="KimTaeMoon"></a>
  <a href="https://github.com/Lastorder-DC" title="Lastorder-DC"><img src="https://github.com/Lastorder-DC.png" width="48" alt="Lastorder-DC"></a>
  <a href="https://github.com/miles44229" title="miles44229"><img src="https://github.com/miles44229.png" width="48" alt="miles44229"></a>
  <a href="https://github.com/minyho" title="minyho"><img src="https://github.com/minyho.png" width="48" alt="minyho"></a>
  <a href="https://github.com/murisu" title="murisu"><img src="https://github.com/murisu.png" width="48" alt="murisu"></a>
</p>
<!-- community-contributors:end -->

The list of code contributors is available on [GitHub Contributors](https://github.com/gnuboard/g7/graphs/contributors).

---

## Community

| Channel | Link |
|---------|------|
| GitHub | [github.com/gnuboard/g7](https://github.com/gnuboard/g7) |
| SIR community (Korean) | [sir.kr](https://sir.kr) |
| Contact | jjh621@sir.kr |

---

## Changelog

For details on recent changes, see the [CHANGELOG](CHANGELOG.md) (Korean).

---

## Security Vulnerabilities

If you discover a security vulnerability, please report it as a private post on the [SIR inquiry board](https://sir.kr/boards/co_qa) (Korean board), or email jjh621@sir.kr.

---

## License

Gnuboard7 is open-source software distributed under the [MIT License](LICENSE).

Copyright (c) 2026 SIRSOFT

---

<p align="center">
  Made by <a href="https://sir.kr">SIRSOFT</a>
</p>
