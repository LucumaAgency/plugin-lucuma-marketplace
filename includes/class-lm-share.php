<?php
/**
 * Enlaces para compartir con origen medido (0.36.0, 30-nov-2026).
 *
 * Cada lugar donde se comparte (grupo de Facebook, página, Instagram, WhatsApp...) tiene un código corto.
 * Cualquier URL del sitio con ?g=<código> responde 302 a esa misma URL con las UTM completas, así GA4
 * atribuye la visita al grupo sin pegar enlaces largos:
 *   heavylisting.com/auctions/remate-x/?g=pa  ->  /auctions/remate-x/?utm_source=facebook&utm_medium=group&utm_campaign=<grupo>
 * Código desconocido: la página abre normal, sin redirección.
 *
 * Panel en wp-admin -> "Enlaces para compartir": crear, editar y borrar códigos, armar el enlace corto de
 * cualquier página y ver cuántas visitas trajo cada código (contador propio, sin bots).
 * Datos: opción lm_share_codes (código => datos) y lm_share_hits (código => [visitas, última fecha]).
 * 0.40.0: además lm_share_page_hits (ruta => código => [visitas, última fecha]): qué página abrió cada
 * visita (landing). Solo páginas que existen (no 404), máximo MAX_PAGES rutas.
 */
defined( 'ABSPATH' ) || exit;

class LM_Share {

	const OPT   = 'lm_share_codes';
	const HITS  = 'lm_share_hits';
	const PHITS = 'lm_share_page_hits';
	const MAX_PAGES = 300;
	const PARAM = 'g';
	const PAGE  = 'lm-share';
	const CAP   = 'edit_pages';

	/** Canal => [utm_source, utm_medium, etiqueta]. */
	const CHANNELS = [
		'fb-group'  => [ 'facebook', 'group', 'Grupo de Facebook' ],
		'fb-page'   => [ 'facebook', 'page', 'Página de Facebook' ],
		'instagram' => [ 'instagram', 'social', 'Instagram' ],
		'linkedin'  => [ 'linkedin', 'social', 'LinkedIn' ],
		'whatsapp'  => [ 'whatsapp', 'messaging', 'WhatsApp' ],
		'email'     => [ 'email', 'email', 'Correo' ],
		'other'     => [ 'other', 'referral', 'Otro' ],
	];

	public static function init() {
		add_action( 'template_redirect', [ __CLASS__, 'route' ], 1 );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_post_lm_share_save', [ __CLASS__, 'save' ] );
		add_action( 'admin_post_lm_share_delete', [ __CLASS__, 'delete' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'rest' ] );
	}

	public static function codes(): array {
		$c = get_option( self::OPT, [] );
		return is_array( $c ) ? $c : [];
	}

	/* ------------------------------------------------------------------ redirección */

	public static function route() {
		if ( is_admin() || ! isset( $_GET[ self::PARAM ] ) ) return;
		$code  = self::clean_code( wp_unslash( $_GET[ self::PARAM ] ) );
		$codes = self::codes();
		if ( $code === '' || ! isset( $codes[ $code ] ) ) return;
		$row = $codes[ $code ];

		$scheme = is_ssl() ? 'https' : 'http';
		$url    = $scheme . '://' . ( $_SERVER['HTTP_HOST'] ?? wp_parse_url( home_url(), PHP_URL_HOST ) ) . ( $_SERVER['REQUEST_URI'] ?? '/' );
		$url    = remove_query_arg( self::PARAM, $url );
		$utm    = [ 'utm_source' => $row['source'], 'utm_medium' => $row['medium'], 'utm_campaign' => $row['campaign'] ];
		// Si el enlace ya traía UTM, se respetan.
		foreach ( array_keys( $utm ) as $k ) if ( isset( $_GET[ $k ] ) ) unset( $utm[ $k ] );
		$url = add_query_arg( array_map( 'rawurlencode', $utm ), $url );

		// 0.39.2: no cuentan robots ni usuarios con sesión iniciada (equipo, dealers probando sus enlaces).
		if ( ! self::is_bot() && ! is_user_logged_in() ) {
			self::count( $code );
			if ( ! is_404() ) self::count_page( self::path( $_SERVER['REQUEST_URI'] ?? '/' ), $code );
		}
		nocache_headers();
		wp_safe_redirect( $url, 302, 'Lucuma Marketplace share' );
		exit;
	}

	private static function is_bot(): bool {
		$ua = strtolower( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		return $ua === '' || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|facebookcatalog|meta-externalagent|meta-externalfetcher|preview|whatsapp|linkedinbot|embedly|curl|wget|python/', $ua );
	}

	private static function count( string $code ) {
		$hits = get_option( self::HITS, [] );
		if ( ! is_array( $hits ) ) $hits = [];
		$h = $hits[ $code ] ?? [ 0, 0 ];
		$hits[ $code ] = [ (int) $h[0] + 1, time() ];
		update_option( self::HITS, $hits, false );
	}

	/** Ruta normalizada de la landing: sin dominio ni parámetros, en minúsculas, con barra final. */
	public static function path( string $uri ): string {
		$p = strtolower( (string) wp_parse_url( preg_replace( '#^/+#', '/', $uri ), PHP_URL_PATH ) );
		$p = '/' . trim( preg_replace( '#/+#', '/', $p ), '/' );
		return $p === '/' ? '/' : $p . '/';
	}

	private static function count_page( string $path, string $code ) {
		$ph = get_option( self::PHITS, [] );
		if ( ! is_array( $ph ) ) $ph = [];
		if ( ! isset( $ph[ $path ] ) && count( $ph ) >= self::MAX_PAGES ) return;
		$h = $ph[ $path ][ $code ] ?? [ 0, 0 ];
		$ph[ $path ][ $code ] = [ (int) $h[0] + 1, time() ];
		update_option( self::PHITS, $ph, false );
	}

	/** Visitas por página: [ruta => [total, última, [código => visitas]]], de más a menos visitas. */
	public static function pages(): array {
		$ph = get_option( self::PHITS, [] );
		$r  = [];
		foreach ( is_array( $ph ) ? $ph : [] as $path => $by ) {
			$t = 0; $last = 0; $codes = [];
			foreach ( (array) $by as $c => $h ) { $t += (int) $h[0]; $last = max( $last, (int) $h[1] ); $codes[ $c ] = (int) $h[0]; }
			arsort( $codes );
			$r[ $path ] = [ $t, $last, $codes ];
		}
		uasort( $r, fn( $a, $b ) => $b[0] <=> $a[0] );
		return $r;
	}

	public static function clean_code( $s ): string {
		return substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $s ) ), 0, 8 );
	}

	/* ------------------------------------------------------------------ panel */

	public static function menu() {
		add_menu_page( 'Enlaces para compartir', 'Enlaces para compartir', self::CAP, self::PAGE, [ __CLASS__, 'page' ], 'dashicons-share', 58 );
	}

	private static function back( string $msg, string $type = 'ok' ) {
		wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE, 'lm_msg' => rawurlencode( $msg ), 'lm_t' => $type ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save() {
		if ( ! current_user_can( self::CAP ) ) wp_die( 'Sin permiso.' );
		check_admin_referer( 'lm_share_save' );
		$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$code    = self::clean_code( wp_unslash( $_POST['code'] ?? '' ) );
		$channel = sanitize_key( $_POST['channel'] ?? '' );
		$editing = self::clean_code( wp_unslash( $_POST['editing'] ?? '' ) );
		$url     = esc_url_raw( wp_unslash( $_POST['group_url'] ?? '' ) );
		$note    = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );

		if ( $editing !== '' && $editing !== $code ) self::back( 'El código no se puede cambiar: los enlaces ya publicados dejarían de medir. Crea uno nuevo.', 'err' );
		$r = self::upsert( [ 'code' => $code, 'name' => $name, 'channel' => $channel, 'url' => $url, 'note' => $note ], $editing !== '' );
		if ( is_wp_error( $r ) ) self::back( $r->get_error_message(), 'err' );
		self::back( $editing ? "Código «{$code}» actualizado." : "Código «{$code}» creado." );
	}

	/**
	 * Crea o actualiza un código. $update=false falla si ya existe; true falla si no existe.
	 * Devuelve la fila guardada (con 'code') o WP_Error.
	 */
	public static function upsert( array $in, bool $update ) {
		$code    = self::clean_code( $in['code'] ?? '' );
		$name    = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		$channel = sanitize_key( (string) ( $in['channel'] ?? 'fb-group' ) );
		$codes   = self::codes();
		$prev    = $codes[ $code ] ?? null;
		if ( $code === '' ) return new WP_Error( 'lm_code', 'El código solo admite letras y números (máx. 8).' );
		if ( ! $update && $prev ) return new WP_Error( 'lm_exists', "El código «{$code}» ya existe (es de {$prev['name']})." );
		if ( $update && ! $prev ) return new WP_Error( 'lm_missing', "El código «{$code}» no existe." );
		if ( $name === '' ) $name = $prev['name'] ?? '';
		if ( $name === '' ) return new WP_Error( 'lm_name', 'Falta el nombre.' );
		// 0.40.0: grupos distintos pueden llamarse igual. El enlace del grupo es lo que los distingue:
		// si otro código ya tiene ese mismo enlace, es el mismo grupo.
		$new_url = array_key_exists( 'url', $in ) ? esc_url_raw( (string) $in['url'] ) : ( $prev['url'] ?? '' );
		if ( $new_url !== '' ) {
			foreach ( $codes as $k => $c ) {
				if ( $k !== $code && ! empty( $c['url'] ) && self::same_url( $c['url'], $new_url ) ) {
					return new WP_Error( 'lm_same_group', "Ese grupo ya tiene el código «{$k}» ({$c['name']}). Usa ese código." );
				}
			}
		}
		if ( ! isset( self::CHANNELS[ $channel ] ) ) return new WP_Error( 'lm_channel', 'Canal no válido. Usa: ' . implode( ', ', array_keys( self::CHANNELS ) ) . '.' );
		[ $source, $medium ] = self::CHANNELS[ $channel ];
		$row = [
			'name'     => $name,
			'channel'  => $channel,
			'source'   => $source,
			'medium'   => $medium,
			// El utm_campaign queda fijo desde la creación: renombrar no parte los datos de GA4.
			'campaign' => $prev['campaign'] ?? self::unique_campaign( sanitize_title( $name ), $code, $codes ),
			'url'      => $new_url,
			'note'     => array_key_exists( 'note', $in ) ? sanitize_text_field( (string) $in['note'] ) : ( $prev['note'] ?? '' ),
			'created'  => $prev['created'] ?? time(),
		];
		$codes[ $code ] = $row;
		ksort( $codes );
		update_option( self::OPT, $codes, true );
		return [ 'code' => $code ] + $row;
	}

	/** utm_campaign del nombre; si otro código ya la usa (grupos con el mismo nombre), se le suma el código. */
	private static function unique_campaign( string $base, string $code, array $codes ): string {
		$used = array_column( array_diff_key( $codes, [ $code => 1 ] ), 'campaign' );
		return in_array( $base, $used, true ) ? $base . '-' . $code : $base;
	}

	/**
	 * Identidad del grupo a partir de su enlace. Facebook: lo que va después de /groups/ (sirve con www., m.,
	 * fb.com, /posts/..., ?ref=share...). Otros sitios: host + ruta, sin www./m., parámetros ni barra final.
	 * Límite: el mismo grupo con su número (/groups/123...) y con su nombre corto (/groups/nombre) no se
	 * reconoce como igual, y los enlaces /share/g/... de la app tampoco (Facebook no dice a qué grupo llevan).
	 */
	public static function group_key( string $u ): string {
		if ( $u === '' ) return '';
		if ( ! preg_match( '#^[a-z]+://#i', $u ) ) $u = 'https://' . $u;
		$h = preg_replace( '/^(www|m|web|mbasic|touch)\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		$p = strtolower( (string) wp_parse_url( $u, PHP_URL_PATH ) );
		if ( in_array( $h, [ 'facebook.com', 'fb.com' ], true ) && preg_match( '#^/groups/([^/]+)#', $p, $m ) ) return 'fb-group:' . $m[1];
		return $h . rtrim( $p, '/' );
	}

	private static function same_url( string $a, string $b ): bool {
		return self::group_key( $a ) !== '' && self::group_key( $a ) === self::group_key( $b );
	}

	/** Códigos con el mismo nombre que $code (para avisar en el panel). */
	private static function twins( string $code, array $codes ): array {
		$name = strtolower( trim( $codes[ $code ]['name'] ?? '' ) );
		return array_keys( array_filter( $codes, fn( $c, $k ) => $k !== $code && strtolower( trim( $c['name'] ) ) === $name, ARRAY_FILTER_USE_BOTH ) );
	}

	/* ------------------------------------------------------------------ REST lucuma-mkt/v1/share-codes */

	public static function rest() {
		$perm = fn() => current_user_can( self::CAP );
		register_rest_route( 'lucuma-mkt/v1', '/share-codes', [
			[ 'methods' => 'GET', 'callback' => [ __CLASS__, 'rest_list' ], 'permission_callback' => $perm ],
			[ 'methods' => 'POST', 'callback' => [ __CLASS__, 'rest_create' ], 'permission_callback' => $perm ],
		] );
		register_rest_route( 'lucuma-mkt/v1', '/share-codes/(?P<code>[a-z0-9]{1,8})', [
			[ 'methods' => 'GET', 'callback' => [ __CLASS__, 'rest_get' ], 'permission_callback' => $perm ],
			[ 'methods' => 'PATCH,PUT,POST', 'callback' => [ __CLASS__, 'rest_update' ], 'permission_callback' => $perm ],
			[ 'methods' => 'DELETE', 'callback' => [ __CLASS__, 'rest_delete' ], 'permission_callback' => $perm ],
		] );
	}

	private static function out( string $code, array $row ): array {
		$hits = get_option( self::HITS, [] );
		$h    = $hits[ $code ] ?? [ 0, 0 ];
		$pg   = [];
		foreach ( (array) get_option( self::PHITS, [] ) as $path => $by ) if ( isset( $by[ $code ] ) ) $pg[ $path ] = (int) $by[ $code ][0];
		arsort( $pg );
		unset( $row['code'] );
		return [ 'code' => $code ] + $row + [
			'link'     => add_query_arg( self::PARAM, $code, home_url( '/' ) ),
			'visits'   => (int) $h[0],
			'last'     => $h[1] ? gmdate( 'c', $h[1] ) : null,
			'pages'    => $pg,
		];
	}

	public static function rest_list() {
		$r = [];
		foreach ( self::codes() as $k => $row ) $r[] = self::out( $k, $row );
		$pages = [];
		foreach ( self::pages() as $path => [ $t, $last, $by ] ) $pages[] = [ 'path' => $path, 'visits' => $t, 'last' => $last ? gmdate( 'c', $last ) : null, 'codes' => $by ];
		return [ 'channels' => array_map( fn( $c ) => $c[2], self::CHANNELS ), 'codes' => $r, 'pages' => $pages ];
	}

	public static function rest_get( WP_REST_Request $req ) {
		$codes = self::codes();
		$code  = $req['code'];
		if ( ! isset( $codes[ $code ] ) ) return new WP_Error( 'lm_missing', "El código «{$code}» no existe.", [ 'status' => 404 ] );
		return self::out( $code, $codes[ $code ] );
	}

	/** POST un objeto {code,name,channel,url?,note?} o {codes:[...]} para varios; en lote responde created/errors. */
	public static function rest_create( WP_REST_Request $req ) {
		$body = $req->get_json_params() ?: $req->get_body_params();
		if ( isset( $body['codes'] ) && is_array( $body['codes'] ) ) {
			$ok = []; $err = [];
			foreach ( $body['codes'] as $i => $c ) {
				$r = self::upsert( (array) $c, false );
				if ( is_wp_error( $r ) ) $err[] = [ 'index' => $i, 'code' => $c['code'] ?? null, 'error' => $r->get_error_message() ];
				else $ok[] = self::out( $r['code'], $r );
			}
			return [ 'created' => $ok, 'errors' => $err ];
		}
		$r = self::upsert( (array) $body, false );
		if ( is_wp_error( $r ) ) { $r->add_data( [ 'status' => 400 ] ); return $r; }
		return new WP_REST_Response( self::out( $r['code'], $r ), 201 );
	}

	public static function rest_update( WP_REST_Request $req ) {
		$body = (array) ( $req->get_json_params() ?: $req->get_body_params() );
		$body['code'] = $req['code'];
		$r = self::upsert( $body, true );
		if ( is_wp_error( $r ) ) { $r->add_data( [ 'status' => $r->get_error_code() === 'lm_missing' ? 404 : 400 ] ); return $r; }
		return self::out( $r['code'], $r );
	}

	public static function rest_delete( WP_REST_Request $req ) {
		$codes = self::codes();
		$code  = $req['code'];
		if ( ! isset( $codes[ $code ] ) ) return new WP_Error( 'lm_missing', "El código «{$code}» no existe.", [ 'status' => 404 ] );
		unset( $codes[ $code ] );
		update_option( self::OPT, $codes, true );
		return [ 'deleted' => $code ];
	}

	public static function delete() {
		if ( ! current_user_can( self::CAP ) ) wp_die( 'Sin permiso.' );
		$code = self::clean_code( wp_unslash( $_GET['code'] ?? '' ) );
		check_admin_referer( 'lm_share_delete_' . $code );
		$codes = self::codes();
		unset( $codes[ $code ] );
		update_option( self::OPT, $codes, true );
		self::back( "Código «{$code}» borrado. Los enlaces que ya lo usan abren la página sin medir." );
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) return;
		$codes = self::codes();
		$hits  = get_option( self::HITS, [] );
		$edit  = self::clean_code( wp_unslash( $_GET['edit'] ?? '' ) );
		$e     = $edit && isset( $codes[ $edit ] ) ? $codes[ $edit ] : null;
		$home  = home_url( '/' );
		?>
		<div class="wrap lm-share">
			<h1>Enlaces para compartir</h1>
			<p style="max-width:780px">Cada lugar donde compartes Heavy Listing tiene un <strong>código</strong>. Agrega <code>?g=código</code> al final de cualquier enlace del sitio y Google Analytics sabrá de qué grupo vino la visita. Ejemplo: <code><?php echo esc_html( $home ); ?>auctions/?g=pa</code>.</p>

			<?php if ( ! empty( $_GET['lm_msg'] ) ) : ?>
				<div class="notice notice-<?php echo ( $_GET['lm_t'] ?? '' ) === 'err' ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( wp_unslash( $_GET['lm_msg'] ) ); ?></p></div>
			<?php endif; ?>

			<div class="lm-cols">
				<div class="card lm-card">
					<h2><?php echo $e ? 'Editar «' . esc_html( $edit ) . '»' : 'Nuevo código'; ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'lm_share_save' ); ?>
						<input type="hidden" name="action" value="lm_share_save">
						<input type="hidden" name="editing" value="<?php echo esc_attr( $e ? $edit : '' ); ?>">
						<p><label><strong>Nombre del grupo o lugar</strong><br>
							<input type="text" name="name" id="lm-name" class="regular-text" required value="<?php echo esc_attr( $e['name'] ?? '' ); ?>" placeholder="Heavy Equipment For Sale PA"></label>
							<span class="description" id="lm-twin" style="display:block;color:#996800;max-width:420px"></span></p>
						<p><label><strong>Canal</strong><br>
							<select name="channel">
								<?php foreach ( self::CHANNELS as $k => $c ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $e['channel'] ?? 'fb-group', $k ); ?>><?php echo esc_html( $c[2] ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label><strong>Código</strong> <span class="description">letras y números, corto (2 a 4 es ideal)</span><br>
							<input type="text" name="code" id="lm-code" maxlength="8" required value="<?php echo esc_attr( $e ? $edit : '' ); ?>" <?php echo $e ? 'readonly' : ''; ?> placeholder="pa" style="width:120px"></label></p>
						<p><label><strong>Enlace del grupo</strong> <span class="description" id="lm-url-hint">opcional, para entrar rápido (y para distinguir grupos con el mismo nombre)</span><br>
							<input type="url" name="group_url" id="lm-gurl" class="regular-text" value="<?php echo esc_attr( $e['url'] ?? '' ); ?>" placeholder="https://www.facebook.com/groups/..."></label>
							<span class="description" id="lm-gurl-msg" style="display:block;max-width:420px"></span></p>
						<p><label><strong>Nota</strong> <span class="description">opcional (reglas del grupo, días que permite publicar...)</span><br>
							<input type="text" name="note" class="regular-text" value="<?php echo esc_attr( $e['note'] ?? '' ); ?>"></label></p>
						<p><button class="button button-primary"><?php echo $e ? 'Guardar cambios' : 'Crear código'; ?></button>
							<?php if ( $e ) : ?> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>">Cancelar</a><?php endif; ?></p>
					</form>
				</div>

				<div class="card lm-card">
					<h2>Armar un enlace</h2>
					<p><label><strong>Página que vas a compartir</strong><br>
						<input type="url" id="lm-b-url" class="large-text" placeholder="<?php echo esc_attr( $home ); ?>equipment/..."></label></p>
					<p><label><strong>Dónde lo vas a publicar</strong><br>
						<select id="lm-b-code"><option value="">Elige un código</option>
							<?php foreach ( $codes as $k => $c ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $k . ' · ' . $c['name'] ); ?></option>
							<?php endforeach; ?>
						</select></label></p>
					<p><input type="text" id="lm-b-out" class="large-text code" readonly placeholder="El enlace aparece aquí"></p>
					<p><button type="button" class="button button-primary" data-copy="#lm-b-out">Copiar enlace</button></p>
					<p class="description" id="lm-b-stats"></p>
				</div>
			</div>

			<h2 style="margin-top:28px">Códigos (<?php echo count( $codes ); ?>)</h2>
			<input type="search" id="lm-filter" placeholder="Buscar..." style="margin-bottom:8px;width:260px">
			<table class="widefat striped" id="lm-table">
				<thead><tr><th>Código</th><th>Nombre</th><th>Canal</th><th>Visitas</th><th>Última</th><th>Enlace a la portada</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $codes ) : ?>
					<tr><td colspan="7">Todavía no hay códigos. Crea el primero arriba.</td></tr>
				<?php endif; ?>
				<?php foreach ( $codes as $k => $c ) :
					$h    = $hits[ $k ] ?? [ 0, 0 ];
					$link = add_query_arg( self::PARAM, $k, $home );
					$del  = wp_nonce_url( admin_url( 'admin-post.php?action=lm_share_delete&code=' . $k ), 'lm_share_delete_' . $k ); ?>
					<tr>
						<td><strong><code><?php echo esc_html( $k ); ?></code></strong></td>
						<td><?php echo esc_html( $c['name'] ); ?>
							<?php if ( ! empty( $c['url'] ) ) : ?> <a href="<?php echo esc_url( $c['url'] ); ?>" target="_blank" rel="noopener" title="Abrir el grupo">↗</a><?php endif; ?>
							<?php if ( ! empty( $c['note'] ) ) : ?><br><span class="description"><?php echo esc_html( $c['note'] ); ?></span><?php endif; ?>
							<?php if ( $tw = self::twins( $k, $codes ) ) : ?><br><span class="description" style="color:#996800">Mismo nombre que <?php echo esc_html( implode( ', ', $tw ) ); ?><?php echo empty( $c['url'] ) ? ': agrega el enlace del grupo para distinguirlos' : ''; ?>.</span><?php endif; ?>
							<?php if ( ! empty( $c['url'] ) ) : ?><br><span class="description"><?php echo esc_html( preg_replace( '#^https?://(www\.|m\.)?#', '', untrailingslashit( $c['url'] ) ) ); ?></span><?php endif; ?>
							<br><span class="description">utm_campaign=<?php echo esc_html( $c['campaign'] ); ?></span></td>
						<td><?php echo esc_html( self::CHANNELS[ $c['channel'] ][2] ?? $c['channel'] ); ?></td>
						<td><?php echo (int) $h[0]; ?></td>
						<td><?php echo $h[1] ? esc_html( wp_date( 'j M', $h[1] ) ) : '—'; ?></td>
						<td><code class="lm-link"><?php echo esc_html( $link ); ?></code> <button type="button" class="button button-small" data-copy-text="<?php echo esc_attr( $link ); ?>">Copiar</button></td>
						<td style="white-space:nowrap"><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&edit=' . $k ) ); ?>">Editar</a> ·
							<a href="<?php echo esc_url( $del ); ?>" style="color:#b32d2e" onclick="return confirm('¿Borrar el código <?php echo esc_js( $k ); ?>? Los enlaces ya publicados dejarán de medir.')">Borrar</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php $pages = self::pages(); ?>
			<h2 style="margin-top:28px">Por página (<?php echo count( $pages ); ?>)</h2>
			<p class="description" style="max-width:780px">A qué página llegó cada visita con código, y desde qué código. Cuenta desde la versión 0.40.0 (21-dic-2026): las visitas anteriores están solo en el total de cada código.</p>
			<table class="widefat striped" style="margin-top:8px">
				<thead><tr><th>Página</th><th>Visitas</th><th>Última</th><th>Desde (enlace por código)</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $pages ) : ?>
					<tr><td colspan="5">Todavía no hay visitas registradas por página.</td></tr>
				<?php endif; ?>
				<?php foreach ( $pages as $path => [ $t, $last, $by ] ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( home_url( $path ) ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $path ); ?></code></a></td>
						<td><strong><?php echo (int) $t; ?></strong></td>
						<td><?php echo $last ? esc_html( wp_date( 'j M', $last ) ) : '—'; ?></td>
						<td class="lm-from"><?php foreach ( $by as $c => $n ) :
							$plink = add_query_arg( self::PARAM, $c, home_url( $path ) ); ?>
							<span class="lm-chip" title="<?php echo esc_attr( ( $codes[ $c ]['name'] ?? 'Código borrado' ) . ' · ' . $plink ); ?>"><code><?php echo esc_html( $c ); ?></code> <?php echo (int) $n; ?>
								<?php if ( isset( $codes[ $c ] ) ) : ?><button type="button" class="button button-small" data-copy-text="<?php echo esc_attr( $plink ); ?>">Copiar</button><?php endif; ?></span>
						<?php endforeach; ?></td>
						<td style="white-space:nowrap"><button type="button" class="button button-small" data-copy-text="<?php echo esc_attr( home_url( $path ) ); ?>" title="Copia la dirección sin código">Copiar</button>
							<button type="button" class="button button-small" data-build="<?php echo esc_attr( home_url( $path ) ); ?>" title="Lleva esta página a «Armar un enlace» para elegir otro código">Editar</button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<p class="description" style="margin-top:10px">«Visitas» cuenta personas que entraron con el código (no cuenta robots ni la vista previa de Facebook o WhatsApp). El detalle de lo que hicieron en el sitio está en GA4: Adquisición → Adquisición de tráfico → Campaña de la sesión.</p>
		</div>
		<style>
			.lm-cols{display:flex;gap:20px;flex-wrap:wrap}
			.lm-card{max-width:none;flex:1;min-width:340px;padding:4px 20px 12px}
			.lm-share td{vertical-align:top}
			.lm-link{font-size:12px}
			.lm-chip{display:inline-flex;align-items:center;gap:6px;margin:0 10px 6px 0;white-space:nowrap}
		</style>
		<script>
		(function(){
			const name=document.getElementById('lm-name'), code=document.getElementById('lm-code'), twin=document.getElementById('lm-twin');
			const CODES=<?php echo wp_json_encode( (object) array_map( fn( $c ) => $c['name'], $codes ) ); ?>, EDIT=<?php echo wp_json_encode( $e ? $edit : '' ); ?>;
			function free(base){ base=base||'g'; if(!(base in CODES)) return base;
				for(let i=2;i<100;i++){ const c=base.slice(0,8-String(i).length)+i; if(!(c in CODES)) return c; } return base; }
			function twins(){ if(!twin) return; const n=name.value.trim().toLowerCase();
				const t=Object.keys(CODES).filter(k=>k!==EDIT&&CODES[k].trim().toLowerCase()===n);
				twin.textContent=t.length?'Ya hay un grupo con este nombre ('+t.join(', ')+'). Si es otro grupo, sigue: tendrá su propio código y su propia campaña en GA4. Pega abajo el enlace del grupo para distinguirlos.':''; }
			if(name&&code&&!code.readOnly){
				let touched=false; code.addEventListener('input',()=>{touched=true});
				name.addEventListener('input',()=>{ twins(); if(touched) return;
					const w=name.value.toLowerCase().normalize('NFD').replace(/[^a-z0-9 ]/g,'').split(/\s+/).filter(x=>x&&!['for','the','and','of','de','la','el','y','sale','group','grupo'].includes(x));
					code.value=w.length?free(w.map(x=>x[0]).join('').slice(0,4)):''; });
			}
			name&&name.addEventListener('input',()=>{ if(code&&code.readOnly) twins(); });
			// Mismo grupo por su enlace (misma regla que LM_Share::group_key en el servidor).
			const GK=<?php echo wp_json_encode( (object) array_filter( array_map( fn( $c ) => self::group_key( $c['url'] ?? '' ), $codes ) ) ); ?>;
			function gkey(u){ u=(u||'').trim(); if(!u) return ''; if(!/^[a-z]+:\/\//i.test(u)) u='https://'+u;
				try{ const x=new URL(u); const h=x.hostname.toLowerCase().replace(/^(www|m|web|mbasic|touch)\./,''); const p=x.pathname.toLowerCase();
					const g=p.match(/^\/groups\/([^\/]+)/); if((h==='facebook.com'||h==='fb.com')&&g) return 'fb-group:'+g[1];
					return h+p.replace(/\/+$/,''); }catch(e){ return ''; } }
			const gu=document.getElementById('lm-gurl'), gm=document.getElementById('lm-gurl-msg');
			function gcheck(){ if(!gu||!gm) return; const k=gkey(gu.value); gm.style.color='#996800'; gm.textContent='';
				if(!k) return;
				const hit=Object.keys(GK).filter(c=>c!==EDIT&&GK[c]===k);
				if(hit.length){ gm.style.color='#b32d2e'; gm.textContent='Este grupo ya tiene el código «'+hit[0]+'» ('+CODES[hit[0]]+'). Usa ese código.'; return; }
				if(/facebook\.com\/share\//i.test(gu.value)) gm.textContent='Este es un enlace para compartir de la app: no se puede saber a qué grupo lleva. Mejor abre el grupo y copia la dirección facebook.com/groups/...';
			}
			gu&&gu.addEventListener('input',gcheck); gcheck();
			const u=document.getElementById('lm-b-url'), c=document.getElementById('lm-b-code'), o=document.getElementById('lm-b-out'), st=document.getElementById('lm-b-stats');
			const PH=<?php echo wp_json_encode( array_map( fn( $x ) => [ $x[0], $x[2] ], $pages ) ); ?>;
			function stats(){ if(!st) return; st.textContent='';
				try{ let p=new URL(u.value.trim()).pathname.toLowerCase().replace(/\/+/g,'/').replace(/^\/|\/$/g,''); p=p?'/'+p+'/':'/';
					const h=PH[p]; if(!h){ st.textContent=u.value?'Esta página todavía no tiene visitas con código.':''; return; }
					const n=c.value&&h[1][c.value]?h[1][c.value]:0;
					st.textContent='Esta página lleva '+h[0]+' visitas con código'+(c.value?' ('+n+' desde '+c.value+')':'')+'.';
				}catch(e){} }
			function build(){ stats(); if(!u.value||!c.value){o.value='';return;}
				try{ const x=new URL(u.value.trim()); x.searchParams.delete('g'); x.searchParams.set('g',c.value); o.value=x.toString(); }
				catch(e){ o.value='Pega una dirección completa (https://...)'; } }
			u&&u.addEventListener('input',build); c&&c.addEventListener('change',build);
			document.querySelectorAll('[data-build]').forEach(b=>b.addEventListener('click',()=>{ if(!u) return;
				u.value=b.dataset.build; build(); u.closest('.lm-card').scrollIntoView({behavior:'smooth',block:'center'}); setTimeout(()=>c&&c.focus(),400); }));
			function copy(t,b){ navigator.clipboard.writeText(t).then(()=>{const l=b.textContent;b.textContent='¡Copiado!';setTimeout(()=>b.textContent=l,1200);}); }
			document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',()=>{const t=document.querySelector(b.dataset.copy).value; if(t) copy(t,b);}));
			document.querySelectorAll('[data-copy-text]').forEach(b=>b.addEventListener('click',()=>copy(b.dataset.copyText,b)));
			const f=document.getElementById('lm-filter');
			f&&f.addEventListener('input',()=>{const q=f.value.toLowerCase(); document.querySelectorAll('#lm-table tbody tr').forEach(r=>r.style.display=r.textContent.toLowerCase().includes(q)?'':'none');});
		})();
		</script>
		<?php
	}
}
