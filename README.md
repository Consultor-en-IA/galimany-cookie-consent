# Galimany Cookie Consent

![WordPress](https://img.shields.io/badge/WordPress-6.2%20--%206.8-21759b?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-7.4%20--%208.4-777bb4?logo=php&logoColor=white)
![Version](https://img.shields.io/badge/Version-1.1.0-success)
![License](https://img.shields.io/badge/License-GPL--2.0--or--later-blue)
![Website](https://img.shields.io/badge/Website-meridianset.com-0f172a)

[English](#english) · [Español](#español)

![Galimany Cookie Consent — Admin Dashboard & Banner Preview](docs/cookie-consent-panel.png)
*Settings dashboard ("Galimany Cookies") — granular GDPR consent categories, server & browser cookie scanner, script/iframe auto-blocking patterns, and frontend banner preview.*

---

## English

**Galimany Cookie Consent** is a lightweight, zero-SaaS GDPR cookie consent plugin (CMP) for WordPress. It gives visitors granular control over **Necessary**, **Preferences**, **Analytics**, and **Marketing** cookies, scans cookies from both server headers and admin browsing sessions, and auto-blocks third-party scripts and iframes until consent is granted — all directly on your own WordPress site with zero monthly fees or external dependencies.

> **Important:** No cookie scanner is 100% exhaustive without a full headless browser crawling every interactive flow. Review discovered cookies, verify providers and purposes, and test in an incognito window before going live.

### Key Features

- **Clean GDPR Consent Banner**
  - Equal-access **Accept All**, **Reject**, and **Configure** controls.
  - Configurable position (bottom / top), policy URL (default `/politica-de-cookies/`), consent validity (`1–24` months, default `12`), optional floating manage button, and **Do Not Track (`DNT`)** respect.
  - CSP-friendly configuration fallback embedded in HTML.
- **Dual Cookie Scanner (Server & Browser)**
  - **Server-side:** inspects HTTP `Set-Cookie` headers across up to `25` URLs (manual redirect tracking so intermediate cookies are not missed), including automatic WooCommerce shop/cart/checkout/fragment URLs when active.
  - **Browser-side (optional, admin-only):** collects `document.cookie` entries over a timed window (`15` min default) as the administrator browses key pages.
- **Script & Iframe Auto-Blocking**
  - Rewrites matching `<script src="...">` and `<iframe src="...">` tags until the visitor grants consent for the corresponding category.
  - Ships with editable default patterns for common analytics and advertising tools.
- **Privacy & Clean Uninstall**
  - Runs 100% locally with no SaaS tracking, nonce/capability checks on every admin action and REST write route, and clean removal via `uninstall.php`.

### Default Auto-Blocking Patterns

| Category | Included Default Patterns |
| :--- | :--- |
| **Analytics** | `googletagmanager.com/gtag/js`, `googletagmanager.com/gtm.js`, `google-analytics.com/analytics.js`, `google-analytics.com/g/collect`, `cdn.segment.com/analytics.js`, `plausible.io/js/script`, `static.hotjar.com`, `script.hotjar.com` |
| **Marketing** | `connect.facebook.net`, `static.ads-twitter.com`, `snap.licdn.com`, `bat.bing.com`, `tiktok.com`, `doubleclick.net` |
| **Preferences** | Empty by default — add custom substring patterns in **Settings > Galimany Cookies**. |

### Shortcodes & REST Endpoints

| Item | Usage |
| :--- | :--- |
| `[mcc_cookie_settings text="Configurar cookies"]` | Primary shortcode to render a preferences trigger link. |
| `[galimany_cookie_settings text="Configurar cookies"]` | Alias shortcode. |
| `POST /wp-json/mcc/v1/collect-client-cookies` | Admin-only (`manage_options`) endpoint used by browser scan mode. |
| `GET /wp-json/mcc/v1/ping` | Health check returning `{ "ok": true, "version": "1.1.0" }`. |

### Installation

1. Upload the `galimany-cookie-consent` folder to `wp-content/plugins/` (or install the release ZIP via **Plugins > Add New > Upload Plugin**).
2. Activate **Galimany Cookie Consent**.
3. Open **Settings > Galimany Cookies**, run **Escanear ahora**, and optionally enable browser scan mode while visiting your main pages.
4. Classify each discovered cookie (category, provider, purpose, duration) and review your auto-blocking patterns.
5. Verify in an incognito window that blocked scripts do not load prior to consent.

### Requirements

- **WordPress:** 6.2 or higher (tested up to 6.8)
- **PHP:** 7.4 or higher (compatible with PHP 8.1 – 8.4)

### Official Website & Support

For documentation, updates, and WordPress / AI consulting, visit **[meridianset.com](https://meridianset.com)**.

### License

This project is licensed under the **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)** — see [`LICENSE`](LICENSE) for details.

---

## Español

**Galimany Cookie Consent** es un plugin RGPD ligero y sin dependencias SaaS para WordPress. Permite gestionar el consentimiento granular por categorías (**Necesarias**, **Preferencias**, **Analíticas** y **Marketing**), escanear cookies desde servidor y navegador, y bloquear automáticamente scripts e iframes de terceros hasta que el usuario otorgue su consentimiento — todo en tu propio WordPress y sin cuotas mensuales.

> **Importante:** ningún escáner de cookies es 100 % perfecto sin un navegador headless recorriendo cada interacción. Revisa manualmente las cookies detectadas, completa proveedor/finalidad y prueba en ventana de incógnito antes de publicar.

### Características principales

- **Banner RGPD equilibrado:** botones **Aceptar todas**, **Rechazar** y **Configurar**, posición inferior o superior, enlace configurable a la política de cookies (`/politica-de-cookies/`), validez configurable (`1–24` meses, por defecto `12`), botón flotante opcional y respeto a la señal **DNT (`Do Not Track`)**.
- **Escáner dual (servidor y navegador):** analiza cabeceras HTTP `Set-Cookie` siguiendo redirecciones (incluye URLs de WooCommerce cuando está activo) y ofrece un modo temporal de escaneo en navegador (solo admin) para recoger `document.cookie`.
- **Auto-bloqueo de scripts e iframes:** reescribe etiquetas `<script src="...">` e `<iframe src="...">` que coincidan con tus patrones hasta que se acepte su categoría, con lista precargada para GTM, GA4, Segment, Plausible, Hotjar, Meta, X, LinkedIn, Bing, TikTok y DoubleClick.
- **Compatibilidad y desinstalación limpia:** mantiene total compatibilidad con las claves `mcc_*`, incluye `wp_unslash()` en formularios de administración, comprobación de permisos/nonces y `uninstall.php`.

### Shortcodes y REST

| Elemento | Uso |
| :--- | :--- |
| `[mcc_cookie_settings text="Configurar cookies"]` | Shortcode principal para abrir el panel de preferencias. |
| `[galimany_cookie_settings text="Configurar cookies"]` | Shortcode alias. |
| `POST /wp-json/mcc/v1/collect-client-cookies` | Endpoint solo para administradores (`manage_options`) durante el escaneo en navegador. |
| `GET /wp-json/mcc/v1/ping` | Comprobación rápida de estado y versión. |

### Instalación

1. Sube la carpeta `galimany-cookie-consent` a `wp-content/plugins/` (o instala el ZIP desde **Plugins > Añadir nuevo > Subir plugin**).
2. Activa **Galimany Cookie Consent**.
3. Abre **Ajustes > Galimany Cookies**, pulsa **Escanear ahora** y, si lo deseas, activa el escaneo en navegador mientras visitas las páginas clave.
4. Clasifica las cookies detectadas (categoría, proveedor, finalidad y duración) y revisa los patrones de auto-bloqueo.
5. Verifica en modo incógnito que no se cargan scripts bloqueados antes de aceptar.

### Web oficial y soporte

Para soporte, actualizaciones y consultoría WordPress / IA, visita **[meridianset.com](https://meridianset.com)**.

### Licencia

Este proyecto se distribuye bajo la licencia **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)**. Consulta [`LICENSE`](LICENSE) para más detalles.

---

**Francesc Galimany** · [meridianset.com](https://meridianset.com) · 657 833 081
