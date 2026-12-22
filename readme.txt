=== Galimany Cookie Consent ===
Contributors: consultorenia
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Banner RGPD ligero con consentimiento granular, escáner de cookies (servidor y navegador) y auto-bloqueo de scripts e iframes sin dependencias SaaS.

== Descripción ==
Galimany Cookie Consent es una CMP ligera para WordPress que funciona 100 % en tu propio servidor, sin cuotas mensuales ni servicios externos.

== Características ==
* Banner con Aceptar todas, Rechazar y Configurar.
* Consentimiento granular en 4 categorías: Necesarias, Preferencias, Analíticas y Marketing.
* Enlace configurable a la política de cookies (por defecto `/politica-de-cookies/`).
* Botón flotante opcional para reabrir las preferencias y soporte para cabecera Do Not Track (`DNT`).
* Escáner de cookies "best-effort":
  - Servidor: detecta cabeceras HTTP `Set-Cookie` siguiendo redirecciones (incluye rutas de WooCommerce cuando está activo).
  - Navegador (opcional, solo admin): recoge `document.cookie` mientras navegas por páginas clave.
* Auto-bloqueo de `<script src="...">` e `<iframe src="...">` según patrones configurables (incluye patrones por defecto para GTM, GA4, Segment, Plausible, Hotjar, Meta Pixel, X, LinkedIn, Bing, TikTok y DoubleClick).

== Shortcodes ==
* [mcc_cookie_settings text="Configurar cookies"]
* [galimany_cookie_settings text="Configurar cookies"]

== Limitaciones ==
No existe un escaneo 100 % perfecto sin un navegador headless que ejecute JavaScript en todas las rutas y escenarios. Este plugin cubre los casos habituales y requiere revisar manualmente las cookies detectadas, su proveedor y su finalidad antes de publicar.

== Instalación ==
1. Instala el ZIP desde Plugins > Añadir nuevo > Subir plugin y actívalo.
2. En Ajustes > Galimany Cookies, ejecuta "Escanear ahora" y, opcionalmente, activa "Modo escaneo en navegador" mientras recorres tus páginas clave.
3. Clasifica cada cookie y completa proveedor, finalidad y duración.
4. Revisa y ajusta los patrones de auto-bloqueo de scripts/iframes.

== Changelog ==

= 1.1.0 =
* Publicación bajo marca Galimany Cookie Consent (`GPL-2.0-or-later`) manteniendo compatibilidad total con las opciones y claves `mcc_*`.
* Añadido `uninstall.php` para desinstalación limpia (opciones, transientes y tarea programada).
* Añadido shortcode alias `[galimany_cookie_settings]` manteniendo `[mcc_cookie_settings]`.
* Añadido `wp_unslash()` antes de sanitizar campos de texto enviados desde el panel de administración.

= 1.0.9 =
* Versión base con banner granular, escáner servidor/navegador, soporte WooCommerce y auto-bloqueo de scripts e iframes.
