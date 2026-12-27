# Lucuma Marketplace (plugin WordPress)

Núcleo del marketplace de maquinaria (fase 1, equivalente a Machinery Trader). Outline del proyecto:
Proyectos → Ecosistema Heavy Machinery → Archivos → «Outline del proyecto».

Despliegue: Deployer for Git (archivo principal en la raíz del repo). Tras actualizar, el plugin
refresca solo el rol Dealer y las reglas de URL una vez por versión (`lm_version`).

## Modelo
- `lm_equipment` (REST `/wp/v2/equipment`, URL `/equipment/<slug>/`): un equipo; el autor es el dealer.
- `lm_category` jerárquica (`/for-sale/construction/excavators/`); cada categoría lleva en `lm_specs`
  la lista de especificaciones. Un equipo usa las de su categoría y sus ancestros.
- `lm_make` (`/make/caterpillar/`), `lm_model` (`/model/caterpillar-320/`, meta `lm_make`). Al guardar,
  la marca se alinea con la del modelo.
- Meta: `lm_year`, `lm_hours`, `lm_mileage`, `lm_price`, `lm_call_for_price`, `lm_condition`
  (new/used/refurbished), `lm_status` (available/pending/sold), `lm_stock_number`, `lm_city`,
  `lm_state` (2 letras), `lm_zip` (5 dígitos), `lm_country` (US), `lm_video_url`, `lm_gallery` (ids),
  `lm_specs` (objeto). `lm_serial` es privado: solo lo lee/escribe quien puede editar el equipo.
- Rol `lm_dealer`: crea, publica, edita y borra solo lo suyo; asigna términos pero no edita el catálogo.

## API `lucuma-mkt/v1`
- `GET /catalog`: categorías con sus specs y marcas (público).
- `POST /seed`: carga `data/catalogo.json` (admin; idempotente por slug, pisa las specs).
- `POST /models` `{make, model}`: busca o crea el modelo bajo una marca existente (dealers y admin; la marca acepta alias, p. ej. "Deere").
- `GET /resolve?category=…&make=…`: traduce un nombre (de Sandhills u otro origen) a la categoría o marca del catálogo, por nombre, slug o alias (`lm_aliases`).

## Panel del dealer (0.3.0)
- Página `/dealer/` (shortcode `[lm_dealer_panel]`, se crea sola). App sin dependencias en `assets/panel.js`:
  lista con estado rápido, formulario (categoría → specs, marca → modelos, fotos arrastrando, precio,
  ubicación), perfil de empresa con logo. Publica directo (decisión 2a); "Save as draft" opcional.
- Los dealers no entran al wp-admin ni ven la barra; al iniciar sesión van al panel. Solo ven sus fotos.
- Invitación (decisión 1a): `POST /lucuma-mkt/v1/dealers {email, company, name?, phone?, city?, state?}` →
  enlace para crear contraseña (no depende del correo). También vale Usuarios → Añadir con rol Dealer.
- API del panel: `/my/equipment` (GET/POST), `/my/equipment/{id}` (GET/POST/DELETE),
  `/my/equipment/{id}/status`, `/models?make=`, `/my/profile` (GET/POST).

## Piezas públicas para Bricks (0.4.0)
Shortcodes que Bricks coloca con su elemento Shortcode (diseño en Bricks, lógica aquí; estilos en
`assets/front.css`): `[lm_search]`, `[lm_categories]`, `[lm_makes]`, `[lm_grid count="8"]` (y `main="1"`
en el archivo, con filtros `?q=` `?eqcat=` `?make=` `?dealer=` y paginación), `[lm_filters]`,
`[lm_archive_title]`; en la ficha `[lm_breadcrumbs]` `[lm_price]` `[lm_gallery]` `[lm_facts]` `[lm_specs]`
`[lm_dealer]`. Nunca usar `?cat=` (reservado por WordPress). Vendidos al final del listado.

Filtros del archivo (0.29.0, 19-nov-2026). `[lm_filters]` es un solo formulario GET que envía a la URL actual
(archivo, categoría, marca o marca × categoría): palabra clave; categorías en árbol plegable (abierto solo el
grupo activo); precio con atajos (Under $25k … $250k+) y mínimo/máximo; año desde/hasta; horas máximas; marcas
(las 8 con más avisos, buscador y "Show all"); estado y condición solo cuando los avisos difieren (hoy todos PA y
usados). Parámetros: `?min_price` `?max_price` `?year_min` `?year_max` `?hours_max` `?state` `?condition` `?sort`
(`price_asc`, `price_desc`, `year_desc`, `hours_asc`). Los enlaces de categoría y marca conservan los rangos.
Arriba de la grilla: total, chips de filtros activos (cada uno se quita) y orden. En escritorio los select aplican
al cambiar; en móvil, con el botón "Show results". Todo URL con parámetros sigue `noindex, follow`.

## Importador (0.5.0)
Panel → Import (`#/import`): plantilla CSV, subir archivo, vista previa por fila (categoría y marca
resueltas con alias; errores marcados) e importación en tandas con barra de avance. Columnas:
`stock_number, category, make, model, year, hours, mileage, price, call_for_price, condition, status,
serial, city, state, zip, title, description, video_url, photos` (+ `spec:<clave>`); acepta alias
(`stock`, `manufacturer`, `vin`, `images`…) y separador `,` o `;`. `photos`: URLs separadas por `|`.
Reimportar actualiza por número de stock (por dealer); las fotos se bajan una vez (`_lm_source_url`).
El admin importa a nombre de un dealer. API: `GET /import/template`, `POST /import` (multipart `file`
o JSON `rows`, `dealer`), `POST /import/{job}/run {limit}`. No lee Sandhills directamente (Cloudflare):
el inventario de un dealer de Sandhills entra como CSV o feed oficial.

## SEO (0.8.0)
`includes/class-lm-seo.php`, encima de SEOPress (sus ajustes generales siguen en SEOPress):
- Títulos y descripciones desde los datos: ficha "2001 Case 1845C Skid Steer for Sale in Carbondale, PA | Heavy Listing"
  (+ precio, horas y dealer en la descripción); categoría "Used Skid Steers for Sale" (raíces: "Construction Equipment",
  "Farm Equipment"…); marca "Used Bobcat Equipment for Sale"; modelo "Used John Deere 1050K for Sale"; archivo
  "Used Heavy Equipment for Sale From Dealers". Filtros `seopress_titles_title` / `seopress_titles_desc`.
- `noindex, follow` (filtro `seopress_titles_robots`) y fuera del sitemap: listados con parámetros (`?q=`, `?eqcat=`…;
  se ignoran `utm_*`, `gclid`, `fbclid`, `msclkid`), marcas y modelos con menos de 2 equipos, categorías vacías, `/dealer/`.
- JSON-LD: Product + Offer (precio USD, disponibilidad según estado, vendedor con dirección) + BreadcrumbList en la
  ficha; Organization + WebSite con SearchAction en la portada. Sin precio ("call for price") no se publica Offer.
- URL de ficha `<título>-<id>` al guardar (única y estable); WordPress redirige el slug viejo. Los equipos existentes
  la reciben al volver a guardarse (un POST REST vacío alcanza).

## Remates (0.9.0)
`includes/class-lm-auctions.php`: calendario de remates (fase A, sin pujas: cada remate enlaza a su catálogo).
- Tipo `lm_auction` (REST `/wp/v2/auctions`, URL `/auctions/<slug>/`, archivo `/auctions/` solo próximos, por fecha;
  filtro `?state=PA`). Meta: `lm_start`/`lm_end` (hora local ET, `YYYY-MM-DDTHH:MM`), `lm_type` (live, online, timed,
  live-online, live-online-phone), `lm_auctioneer` (si el rematador no es dealer; si no, el autor), `lm_address`, `lm_city`, `lm_state`,
  `lm_zip`, `lm_url` (catálogo), `lm_featured` (pagado: Auction plan). Caja "Auction details" en el wp-admin.
- Shortcodes: `[lm_auctions count="6"]` (y `main="1"` en el archivo), `[lm_auctions_featured count="3" min="6" title="…"]` (tarjeta destacada a todo el ancho; las listas siguientes no los repiten; solo con 6+ remates próximos,
  de las próximas 3 semanas, orden al azar en cada visita), `[lm_auction_facts]` (ficha; botón con `data-lm-event="auction_catalog"`).
- SEO (en class-lm-seo.php): título con fecha y lugar, JSON-LD Event (modo presencial/online/mixto), noindex de
  remates terminados y del archivo filtrado.
- Medición (0.9.5): enlaces de remates con `data-lm-event` (`auction_open` en tarjetas, `auction_catalog` en el botón del
  catálogo) y `data-lm-placement` (featured, list, auction_page) + datos del remate; en la ficha, `dataLayer.push` del
  evento `hl_auction_view` (en el footer, después del consentimiento). GTM los convierte en select_auction,
  click_auction_catalog y view_auction.
- Bricks: plantillas "LHM · Auctions archive" y "LHM · Auction single" (`bricks/gen.py`: subastas, subasta).

## Dealers y remates por mes (0.10.0)
- `includes/class-lm-dealers.php`: el archivo de autor pasa a `/dealers/<empresa>/` (author base "dealers"; slug =
  nombre de la empresa, se actualiza solo al cambiar `lm_company`). Solo los dealers tienen perfil (otros autores: 404).
  Shortcodes `[lm_dealers]` (directorio en la página /dealers/) y `[lm_dealer_profile]` (logo, contacto, "Visit website"
  con `data-lm-event="dealer_website"`, remates próximos). En la ficha, "More equipment from this dealer" va al perfil.
- Remates: `/auctions/AAAA-MM/` (query var `lm_month`, incluye pasados del mes), `[lm_auctions_title]` (h1 + intro según
  calendario o mes; "in Pennsylvania" mientras todos sean de PA) y `[lm_auction_months]` (chips de meses).
- SEO: títulos y descripciones para perfiles y meses, JSON-LD Organization del dealer, el vendedor del Product enlaza al
  perfil, noindex de meses sin remates.
- Bricks: plantilla "LHM · Dealer profile" (archiveType author) y página "Dealers" (`bricks/gen.py`: perfil_dealer, distribuidores).

## Blog (0.11.0)
`includes/class-lm-blog.php`: estilo editorial propio (no las tarjetas de equipos). `[lm_blog count="12"]` (en la página
/blog/ el más nuevo va grande; `main="1"` en categorías), `[lm_blog_cats]`, `[lm_blog_title]`, `[lm_post_meta]`
(categoría, fecha, minutos de lectura, autor "Heavy Listing Team"), `[lm_related_posts]`. Cuerpo con clase `lmf-prose`
(tip-box, cta-box, tablas; acepta `[lm_grid]` y `[lm_auctions]` dentro). JSON-LD BlogPosting. Colores de categoría por slug:
auctions, prices, buying-guides, selling.

## Landings regionales (0.14.0)

- `[lm_grid cities="Littlestown, Hanover" count="12"]` y `[lm_auctions cities="..." count="6"]` filtran por el campo `lm_city`
  (lista separada por comas, coincidencia exacta). Sin remates en la zona, `lm_auctions` muestra un aviso con enlace al calendario.
- `[lm_count cities="..." category="..."]` devuelve el número de equipos, para textos como "98 machines near Harrisburg".
- Las ciudades de cada región viven en el shortcode de la página (Bricks, `bricks/gen.py`), no en el plugin.

## Resultados por dealer (0.15.0)

- `LM_Stats` (tabla `{prefix}lm_stats`: día, ítem, dealer, tipo, conteo; sin datos personales). Tipos: `view`, `call`, `email`, `website`, `catalog`.
- Conteo en el navegador con `sendBeacon` a `POST lucuma-mkt/v1/hit` (los bots sin JS no cuentan; filtro de user-agent de bots).
  Vista: 1 por visitante, ítem y día (localStorage). No se imprime el script para dealers ni admins logueados.
  Clics: reutiliza los `data-lm-event` de GTM (`call`, `email`, `dealer_website`/`source` → website, `auction_catalog` → catalog).
- El dueño del ítem sale siempre del post (`post_author`), nunca del navegador. Remates creados por un admin quedan a nombre de ese admin.
- Panel: `#/results` (KPIs + los 10 más vistos, 7/30/90 días). Admin: tabla de todos los dealers y `#/results/ID`.
- REST: `GET my/stats?days=30` (dealer) y `GET stats?days=30[&dealer=ID]` (admin).

## Siguiente (outline, orden de trabajo)
Importador CSV/Sandhills · tabla propia de búsqueda + buscador ·
contactos y medición · páginas SEO de categoría/marca/modelo · widget para la web de Kurtz.

## 0.20.0: remates en vivo de Heavy Listing Live (15-nov-2026)

- Los remates que un dealer arma en Yard llegan solos al calendario: `POST lucuma-mkt/v1/sync/auction` (firmado como el resto
  de la sincronización) crea o actualiza la ficha `lm_auction` a nombre del dealer, por `lm_live_id`. Sin fecha queda en
  borrador; borrado en Yard pasa a borrador. Metas nuevas: `lm_live` (slug en Live), `lm_live_id`, `lm_image` (foto de Yard
  cuando no hay destacada).
- En la ficha, `[lm_auction_facts]` muestra el remate en vivo para mirar y pujar sin salir del sitio (`LM_Live`, shortcode
  `[lm_live]`): iframe de `live.heavylisting.com/a/<slug>?embed=1` (mismo sitio, así la sesión del comprador funciona sin
  cookies de terceros), con altura automática. El botón de las tarjetas pasa a "Watch & bid live" (a la misma ficha).
- "Live now": las tarjetas con `data-lm-live` se marcan solas con la lista pública de Live.
- GTM: `live_view`, `bidder_register` y `bid_placed` (con `value` en USD), con `auction_id` y `auction_name` de la ficha.
- 0.20.1: en la ficha de un remate en vivo (`body.lm-live-auction`) la plantilla de dos columnas pasa a una: título,
  datos en una fila, descripción y el remate a todo el ancho (video a la izquierda, puja a la derecha). Sin tocar Bricks.
- Dirección de Live: constante `LM_LIVE_URL` o filtro `lm_live_url` (por defecto `https://live.heavylisting.com`).

## 0.19.0: sincronización desde Heavy Listing Yard (14-nov-2026)
- `includes/class-lm-sync.php`: rutas firmadas `lucuma-mkt/v1/sync/{ping,equipment,dealer}` (HMAC-SHA256 con la opción `lm_yard_secret`) y `sync/secret` (administradores). Yard manda; la ficha se guarda con la lógica del panel del dealer.
- Las fichas existentes se reconocen sin duplicar; conservan su fecha. Borrar en Yard = borrador. Los dealers con `lm_yard_managed` ven el panel `/dealer/` en solo lectura.
- 0.19.1: el id de WordPress que manda Yard solo se usa si la ficha ya es de esa unidad (`lm_yard_id`) o, sin marca, si el stock coincide.
- 0.19.2: una foto que sale de la galería solo se borra si es de Yard, su padre es esa ficha y ninguna otra ficha la usa (destacada o `lm_gallery`). En el paso a producción, los modelos repetidos de Kurtz compartían un adjunto: la segunda ficha de cada par lo borró y dejó sin foto a la primera (71, 9, 79, 172). Se recuperaron reenviando desde Yard.

## 0.18.0: páginas marca × categoría (13-nov-2026)
- URL `/for-sale/<padre>/<categoría>/<marca>/` (p. ej. `/for-sale/construction/skid-steers/bobcat/`), paginación `/page/N/`. Sin regla de reescritura nueva: `LM_Combo::resolve()` (filtro `request`) separa el último tramo cuando es una marca y no una categoría.
- Indexable solo en categorías hoja y con 3 o más avisos no vendidos (`LM_Combo::MIN`). Las demás combinaciones funcionan, pero quedan `noindex, follow`. Canonical propio (filtro `seopress_titles_canonical`).
- Title "Used Bobcat Skid Steers for Sale", description con conteo y mediana, H1 "Bobcat Skid Steers for sale", migas Equipment / Construction / Skid Steers / Bobcat, BreadcrumbList e ItemList. No hay FAQ.
- La intro se genera con cifras en vivo (`LM_Landing::stats( $cat, $make )`) y enlaza la categoría y la marca. No repite el texto de la categoría.
- Enlaces: chips "Shop by make" bajo la intro de cada categoría hoja (solo las combinaciones indexables). En la barra lateral de una categoría, la lista de marcas muestra solo las de esa categoría, con su conteo ahí, y enlaza a la combinación.
- 0.18.1: sitemap propio `/make-category-sitemap.xml` con las combinaciones indexables (lastmod = aviso más reciente), sumado al índice `/sitemaps.xml` de SEOPress con el filtro `seopress_sitemaps_external_link`. Caché hasta que se guarde un aviso.

## 0.17.1: arreglo de indexación (13-nov-2026)
- En 0.16.0 `noindex_reason()` devolvía la descripción SEO personalizada como motivo, así que toda categoría con `lm_seo_desc` salía `noindex, follow` (las 6 landings, del 12 al 13-nov). Quitada esa línea: la descripción solo se usa en `desc_for_current()`.

## 0.17.0: perfil de dealer como sede local (13-nov-2026)
- Meta de usuario nueva: `lm_opening_hours` (texto libre tipo `Mon-Fri 7:30-17:00; Sat 8:00-12:00`, también acepta `Mo-Fr 07:30-17:00` y `8am-5pm`) y `lm_gbp` (enlace a la ficha de Google Business Profile). Editables en el panel (Company profile) y por REST `/wp/v2/users/{id}` (admins).
- `LM_Dealers::hours()` interpreta el horario; los tramos que no se entienden se ignoran (nunca llegan al schema). `LM_Dealers::map_url()`: GBP si existe, si no búsqueda en Google Maps con la dirección.
- Perfil `/dealers/<slug>/`: línea "Open Mon to Fri 7:30 am to 5:00 pm" y botón "Get directions" (evento `directions`).
- JSON-LD del perfil: `LocalBusiness` cuando hay calle y ciudad (si no, sigue `Organization`), con address, telephone, openingHours, hasMap, sameAs (web + GBP), image/logo y description con sus categorías.

## 0.16.0: landings de categoría (12-nov-2026)

El archivo de categoría es la landing (decisión en `marketplace-maquinaria/seo/estructura-urls.md`). Meta de término en `lm_category`, editable por REST (`/wp/v2/equipment-categories/<id>` → `meta`) y en wp-admin (editar categoría):
`lm_intro` (HTML bajo el H1), `lm_body` (HTML bajo la grilla), `lm_faq` (`[{q, a}]`), `lm_seo_title` (sin " | Heavy Listing"), `lm_seo_desc`.
Tokens en vivo: `{count}` `{median_price}` `{price_range}` `{dealers}` (inventario no vendido de la categoría y sus hijas).
Shortcodes: `[lm_archive_crumbs]` (categoría, marca y modelo), `[lm_category_intro]`, `[lm_category_content]` (cuerpo + FAQ). Intro y cuerpo solo en la vista limpia (página 1, sin filtros).
JSON-LD en archivos de categoría: BreadcrumbList siempre; ItemList y FAQPage en la vista limpia.

## Rematadores (0.21.0)
`includes/class-lm-auctioneers.php`. Búsquedas "<rematador> auction" / "auction schedule" (GSC 15-nov: Shetron, Hoover/Fraley).
- Taxonomía oculta `lm_auctioneer_org` sobre `lm_auction` (REST `/wp/v2/auctioneers`). Cada remate recibe su término
  solo, desde `LM_Auctions::auctioneer()` (`lm_auctioneer` o la empresa del dealer autor): al guardar en el admin, al
  crear/editar por REST (Yard, importador) y una vez por versión para todos (`lm_auctioneers_backfill`).
- `/auctioneers/` = página "auctioneers" (Bricks `rematadores`) con `[lm_auctioneers]`: índice ordenado por próximo remate.
  `/auctioneers/<slug>/` = la misma página con `lm_auctioneer_slug`: perfil (h1, datos, texto, próximos remates,
  términos para compradores, remates pasados, FAQ automática + `lm_faq`). Slug desconocido → 404.
- Rematador que es dealer (término con `lm_dealer` = id de usuario; se pone solo cuando el remate no trae `lm_auctioneer`):
  su URL es el perfil del dealer (301).
- Meta del término (admin por REST): `lm_website`, `lm_phone`, `lm_address`, `lm_city`, `lm_state`, `lm_zip`, `lm_about`
  (html), `lm_terms` (html), `lm_faq`, `lm_seo_title`, `lm_seo_desc`, `lm_dealer`.
- SEO: título "<Nombre> Auction Schedule: Upcoming Equipment Auctions", descripción con la próxima fecha, canonical
  propio, Organization + BreadcrumbList + FAQPage, `/auctioneer-sitemap.xml` en el índice de SEOPress. Indexable con
  2 remates o más, o con `lm_about`; si no, noindex, follow.
- En la ficha del remate el dato "Auctioneer" enlaza a su página; el título de `/auctions/` enlaza a `/auctioneers/`.
- `{price_range}` con un solo precio muestra "$28,500" (antes "$28,500 to $28,500").

## Directorio de dealers PA (0.22.0)

- CPT oculto `lm_dir_dealer` (REST `/wp/v2/directory-dealers`): dealers que NO están en Heavy Listing, con datos públicos de su propio sitio. Sin página propia.
- `[lm_dealer_directory]` en /dealers/ (debajo de `[lm_dealers]`): tarjetas por región (Statewide primero), enlaces nofollow, "Claim this listing" → /how-it-works/#dealers. Eventos GTM: directory_website, directory_inventory, directory_call, directory_claim.
- En cada categoría (`LM_Landing::category_content`): "<Categoría> dealers in Pennsylvania" = miembros con stock en esa categoría + dealers del directorio con ese tipo (lm_types, incluye subcategorías).
- JSON-LD ItemList en /dealers/.
- Carga: `seo/dealers/cargar.py [--aplicar]`. Si un dealer se vuelve cliente: `lm_user` = id de su usuario y su tarjeta deja de salir.
- Arreglos de rematadores: título sin "Auction Auction"; slug desconocido de /auctioneers/ ya no pinta el índice en el 404.

## Consultas a Yard (0.23.0, Yard E3)

- `LM_Inquiry`: formulario "Message the dealer" en la caja del dealer, solo en fichas con `lm_yard_id` y con el secreto de Yard puesto (reemplaza el botón mailto; deja un enlace mailto adentro).
- Tabla `wp_lm_inquiries`; cada consulta suma `inquiry` en `wp_lm_stats` y se manda a Yard (`<lm_yard_url>/api/v1/hooks/wp/inquiry`, HMAC `wp-hook.<ts>.<cuerpo>`). Opción `lm_yard_url` (por defecto https://yard.heavylisting.com).
- Rutas firmadas para Yard: `GET sync/inquiries`, `POST sync/inquiries/ack`, `GET sync/stats?since=`.
- Evento GTM `inquiry_submit` (dataLayer) al enviar; `inquiry_open` al abrir el formulario.
- Borrado diario (wp-cron `lm_inquiries_purge`) de las consultas que Yard ya tiene hace más de 30 días.

Feeds (0.30.0, 19-nov-2026). El sitio no tiene comentarios: los feeds por artículo (`/<post>/feed/`), por término
(`/make/<x>/feed/`, `/category/<x>/feed/`), de autor y de archivos de CPT redirigen con 301 a su página HTML
(`LM_Seo::feeds`), y se quitan del `<head>` (`feed_links_extra` y feed de comentarios). Solo queda `/feed/`
(posts), con `X-Robots-Tag: noindex, follow`. Motivo: GSC marcaba 14 feeds como "Crawled - currently not indexed".


H1 propio por categoría (0.31.0, 20-nov-2026): meta de término `lm_h1` (en REST y en el editor del término) reemplaza el H1 automático "<Categoría> for sale" en la vista de categoría. Se carga con `seo/categorias/cargar.py` (campo `h1` del JSON). Primer uso: /for-sale/construction/.

Guía del calendario (0.32.0, 20-nov-2026): `[lm_auctions_guide]` agrega texto, FAQ y FAQPage JSON-LD bajo el calendario, solo en /auctions/ (no en meses ni página 2+). Lead del calendario con "equipment auctions in Pennsylvania". Se coloca en la plantilla de archivo de remates (bricks/gen.py → subastas).

Redirecciones de fichas (0.33.0, 24-nov-2026, `class-lm-redirects.php`): una ficha que deja de estar publicada (borrador, pendiente, privada o papelera; borrar en Yard la deja en borrador) responde 301 en vez de 404: a la página marca × categoría si es indexable, si no a la categoría más profunda con avisos, si no a /equipment/. Las fichas `sold` siguen vivas con la etiqueta "Sold" durante 60 días (`LM_Redirects::SOLD_DAYS`, cuenta desde la meta `lm_sold_at`, que se pone sola al pasar a sold; sin ella usa la fecha de modificación) y después redirigen igual. Origen: el 23-nov se borraron en Yard las 91 fichas viejas de Kurtz y quedaron en 404.
0.33.1: una URL /equipment/<slug>/ que nunca fue ficha sigue dando 404 (antes iba a /equipment/: soft 404).
0.34.0: remate terminado muestra el próximo remate del mismo rematador (enlace con select_auction, placement ended_next) y el enlace a su perfil; si no hay próximo, enlace al perfil. Ese remate no se repite en "More upcoming auctions".
0.35.0: JSON-LD Organization de la portada con sameAs (Facebook e Instagram de Heavy Listing). Sin dirección: no hay local físico.

0.33.2: un slug viejo (_wp_old_slug, p. ej. las URLs anteriores a la migración del 8-nov) de una ficha publicada va a la ficha, no a su categoría (antes la redirección de 0.33.0 se adelantaba a la de WordPress).

## 0.36.0: enlaces para compartir con origen medido (30-nov-2026)

Para saber de qué grupo de Facebook (o de qué otro lugar) viene cada visita sin pegar enlaces largos con UTM.

- Cada lugar donde se comparte tiene un **código** (letras y números, máx. 8; ideal 2 a 4). Cualquier URL del sitio con
  `?g=<código>` responde **302** a la misma URL con `utm_source`, `utm_medium` y `utm_campaign` (= nombre del grupo en
  slug). Ejemplo: `heavylisting.com/auctions/remate-x/?g=pa` →
  `/auctions/remate-x/?utm_source=facebook&utm_medium=group&utm_campaign=heavy-equipment-for-sale-pa`.
- Canales: grupo de Facebook (facebook/group), página de Facebook (facebook/page), Instagram, LinkedIn (…/social),
  WhatsApp (whatsapp/messaging), correo (email/email), otro (other/referral).
- Código desconocido o mal escrito: la página abre normal, sin redirección ni UTM. Si el enlace ya trae UTM, se respetan.
- 302 y no 301 para que navegadores y Facebook no guarden la redirección. La vista previa de Facebook sigue mostrando la
  foto y el título de la página de destino.
- **Panel:** wp-admin → **Enlaces para compartir** (rol editor o superior). Crear, editar (el código no se cambia: los
  enlaces ya publicados dejarían de medir) y borrar códigos; guardar el enlace del grupo y una nota (reglas, días);
  **Armar un enlace**: pegar la página + elegir el código → enlace listo para copiar; buscador en la tabla.
- **Visitas** por código: contador propio (opción `lm_share_hits`), no cuenta robots ni vistas previas
  (facebookexternalhit, WhatsApp, LinkedInBot, curl…). El detalle de comportamiento está en GA4: Adquisición →
  Adquisición de tráfico → dimensión «Campaña de la sesión» (o «Fuente / medio de la sesión»).
- Datos: opciones `lm_share_codes` (código ⇒ nombre, canal, source, medium, campaign, url, nota, created) y
  `lm_share_hits` (código ⇒ [visitas, última]). Código en `includes/class-lm-share.php`.
- Probar tras instalar: `curl -sI "https://heavylisting.com/?g=<código>"` → 302 con `location` que lleva las UTM;
  `?g=noexiste` → 200.

## 0.37.0: códigos de enlaces por API (30-nov-2026)

- `GET lucuma-mkt/v1/share-codes` → `{channels, codes:[{code,name,channel,source,medium,campaign,url,note,created,link,visits,last}]}`.
- `POST lucuma-mkt/v1/share-codes` con `{code,name,channel?,url?,note?}` (201) o en lote `{codes:[…]}` →
  `{created:[…], errors:[{index,code,error}]}`. `channel` por defecto `fb-group`.
- `GET|PATCH|DELETE lucuma-mkt/v1/share-codes/<code>`: ver, editar (nombre, canal, url, nota) o borrar.
- Permiso: `edit_pages` (la contraseña de aplicación del usuario Developer sirve).
- Desde 0.37.0 el `utm_campaign` queda fijo al crear el código: renombrar el grupo no parte sus datos en GA4.
- Panel y API comparten la validación (`LM_Share::upsert`).
- Cliente local: `marketplace-maquinaria/medicion/enlaces.py` (listar, crear, editar, borrar, lote CSV, enlace).

## 0.38.0: "Before you bid" en remates y rematadores (7-dic-2026)
- Bloque con 4 enlaces (buyer's premium, impuesto PA, transporte, cómo comprar en remate) bajo el botón de cada remate futuro (`[lm_auction_facts]`) y en cada perfil de `/auctioneers/<slug>/`, después de "Buyer terms". `LM_Auctions::bid_guides( $state )`; el de impuesto solo si el estado es PA.
- Por qué: GSC 8-nov a 5-dic, los remates son las páginas mejor posicionadas (posición 4 a 15) y las guías de impuesto (14), buyer's premium (21) y transporte (35) están en la segunda página. Enlaces internos desde las páginas fuertes.
- CSS `.lmf-bidguides` en front.css.
- 0.38.1: enlaces del bloque en color de acento y subrayados (en 0.38.0 salían en negro).
- 0.38.2 (9-dic-2026): dealer agregado sin correo público (cuenta con correo reservado `…@….invalid`, p. ej. Groff): la ficha no muestra "Email dealer" ni el botón Email/Message de la barra móvil; queda Call y el enlace al aviso original.

## 0.39.0: correo de contacto de dealers no reclamados (11-dic-2026)
- Meta de usuario `lm_contact_email` (REST `/wp/v2/users/<id>`, solo admins). Si tiene un correo válido, la ficha lo usa en lugar del correo de la cuenta en "Email dealer", en el botón Email de la barra móvil y en "Write to the dealer" del formulario. Gana sobre el `.invalid` de 0.38.2 (con él, el botón vuelve a salir).
- Uso: dealers agregados que no reclamaron su inventario → `carlosm@heavylisting.com` (decisión del usuario 11-dic). Las cuentas WP conservan su correo propio (WP no deja repetir correo entre cuentas). Al reclamar: borrar el meta (`""`) y la ficha vuelve al correo de la cuenta.
- No entra en la sincronización de perfil desde Yard (`class-lm-sync.php`), así que Yard no lo pisa. El formulario de consulta va por Yard y avisa al `Dealer.email` de Yard, que para los no reclamados también es carlosm.

## 0.40.0: enlaces para compartir, visitas por página (21-dic-2026)
- Además del total por código, cada visita con `?g=` guarda a qué página llegó (opción `lm_share_page_hits`: ruta → código → [visitas, última fecha]). Ruta normalizada: sin dominio ni parámetros, minúsculas, barra final. No cuenta 404; máximo 300 rutas. Mismas reglas que el total: sin robots ni usuarios con sesión.
- Panel «Enlaces para compartir»: tabla nueva «Por página» (visitas, última, desde qué códigos, con «Copiar» el enlace de esa página con cada código; y por fila «Copiar» la dirección sin código y «Editar», que la lleva a «Armar un enlace») y, en «Armar un enlace», cuántas visitas con código lleva la página pegada (y cuántas desde el código elegido).
- REST `GET share-codes`: `pages` (por página, con desglose por código) y cada código trae `pages` (sus visitas por página). Cliente: `medicion/enlaces.py paginas [--codigo X]`.
- Las visitas anteriores a esta versión quedan solo en el total de cada código.
- Grupos con el mismo nombre (son grupos distintos de Facebook): el generador del panel propone un código libre (`hce` ocupado → `hce2`) y avisa «Ya hay un grupo con este nombre»; el `utm_campaign` se vuelve único sumando el código (`nombre-hce2`), así GA4 no los mezcla (las campañas ya creadas no cambian). Lo que distingue a dos grupos es su enlace (`LM_Share::group_key`): en Facebook cuenta solo lo que va después de `/groups/`, así que www./m./web., fb.com, `/posts/...`, `/permalink/...` y `?ref=share` son el mismo grupo. Si otro código ya lo tiene, la creación falla con «Ese grupo ya tiene el código X» y el panel lo avisa en rojo al pegar el enlace. Límites: el número del grupo y su nombre corto (`/groups/123…` vs `/groups/nombre`) no se reconocen como el mismo, y los enlaces `facebook.com/share/g/…` de la app no dicen a qué grupo llevan (el panel pide copiar la dirección /groups/). En la tabla, los nombres repetidos llevan aviso y se ve la dirección del grupo.
- Por qué: con la landing /pa-auctions-this-winter/ el mismo código se comparte hacia varias páginas y el total por código no decía cuál funcionó.

## 0.39.2: contador de enlaces para compartir más limpio (20-dic-2026)
- El contador de visitas por código (`lm_share_hits`) ya no cuenta usuarios con sesión iniciada (equipo, dealers) ni los robots de Meta `meta-externalagent` y `meta-externalfetcher` (antes solo `facebookexternalhit` y `facebookcatalog`).
- La redirección con UTM sigue igual para todos: GA4 recibe la visita aunque no sume en el contador.
- Por qué: el 20-dic cada grupo nuevo sumó 2 visitas en el mismo minuto de crear el código y GA4 no mostraba visitas en todos los grupos.

## 0.45.0: los contadores separan disponibles y vendidas (27-dic-2026)
- Barra de resultados: "10 for sale · 7 sold" (antes "17 listings"), con los filtros aplicados. Filtros, portada, fichas y directorio de dealers, `[lm_count]` y descripciones para Google cuentan solo lo disponible. Las vendidas se siguen mostrando al final.
- Un solo cálculo, `LM_Front::stock()`, en caché hasta que se guarda una máquina.

## 0.44.0: enlace a la web del dealer en la ficha (27-dic-2026)
- La caja "Sold by" suma "Visit dealer website ↗" debajo de llamar y escribir, si el dealer tiene web y la máquina no enlaza ya al aviso original. Cuenta como `website` en las estadísticas y lleva UTM.

## 0.43.0: precios en las páginas de modelo (27-dic-2026)
- `/model/<modelo>/`: título "Used Bobcat T770 for Sale: Prices and Hours" (con 2 precios o más), H1 con la marca y resumen en vivo: unidades disponibles, años, rango y mediana de precios pedidos (`LM_Landing::model_intro`).
- Las vendidas van aparte como "last listed at", nunca como precio de venta ni "auction results".
- Corregido: la descripción contaba también las vendidas ("Browse 17", con 10 disponibles).

## 0.42.0: UTM en los enlaces a otras webs (27-dic-2026)
- `class-lm-outbound.php`: al hacer clic, todo enlace externo suma `utm_source=heavylisting&utm_medium=referral&utm_campaign=<tipo>`. El tipo sale de `data-lm-event` (`dealer-website`, `auction-catalog`, `auctioneer-website`...); si no hay, `article` en el blog y `site` en el resto.
- El HTML conserva la dirección limpia. Respeta `#ancla`, parámetros y `utm_source` existentes. Fuera: redes sociales, Google (Maps) y heavylisting.com con sus subdominios.
- Por qué: en el Analytics de Kurtz (ago a dic) Heavy Listing no aparecía como fuente.

## 0.41.1: LinkedIn en los datos de la empresa (26-dic-2026)

`sameAs` de la portada suma https://www.linkedin.com/company/heavy-listing/.

## 0.41.0: menos páginas sin valor para el rastreo (25-dic-2026)
- `/dealer-sitemap.xml` (en el índice `/sitemaps.xml`): perfiles `/dealers/<slug>/` con avisos o remates próximos. Antes no estaban en ningún sitemap.
- Máquinas vendidas fuera de `lm_equipment-sitemap1.xml`. La página sigue abierta e indexable.
- Remates terminados fuera de `lm_auction-sitemap1.xml`: ya eran `noindex` y seguían listados (27 el 25-dic).
- Filtros rápidos de precio: botones en lugar de enlaces, para que Google no rastree URLs `noindex`. Sin JavaScript queda el rango de precio manual.
- Por qué: GSC 25-dic, "Discovered - currently not indexed" pasó de 134 (19-nov) a 697 e indexadas estancadas en 539.
- Los modelos con 1 aviso no se tocaron: ya eran `noindex`, no están en el sitemap y no se encontraron enlaces a ellos en las páginas revisadas.
