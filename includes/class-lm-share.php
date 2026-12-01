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
 */
defined( 'ABSPATH' ) || exit;

class LM_Share {

	const OPT   = 'lm_share_codes';
	const HITS  = 'lm_share_hits';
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

		if ( ! self::is_bot() ) self::count( $code );
		nocache_headers();
		wp_safe_redirect( $url, 302, 'Lucuma Marketplace share' );
		exit;
	}

	private static function is_bot(): bool {
		$ua = strtolower( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		return $ua === '' || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|facebookcatalog|preview|whatsapp|linkedinbot|embedly|curl|wget|python/', $ua );
	}

	private static function count( string $code ) {
		$hits = get_option( self::HITS, [] );
		if ( ! is_array( $hits ) ) $hits = [];
		$h = $hits[ $code ] ?? [ 0, 0 ];
		$hits[ $code ] = [ (int) $h[0] + 1, time() ];
		update_option( self::HITS, $hits, false );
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

		if ( $name === '' ) self::back( 'Falta el nombre.', 'err' );
		if ( $code === '' ) self::back( 'El código solo admite letras y números (máx. 8).', 'err' );
		if ( ! isset( self::CHANNELS[ $channel ] ) ) self::back( 'Elige el canal.', 'err' );

		$codes = self::codes();
		if ( $editing === '' && isset( $codes[ $code ] ) ) self::back( "El código «{$code}» ya existe (es de {$codes[$code]['name']}).", 'err' );
		if ( $editing !== '' && $editing !== $code ) self::back( 'El código no se puede cambiar: los enlaces ya publicados dejarían de medir. Crea uno nuevo.', 'err' );

		[ $source, $medium ] = self::CHANNELS[ $channel ];
		$codes[ $code ] = [
			'name'     => $name,
			'channel'  => $channel,
			'source'   => $source,
			'medium'   => $medium,
			'campaign' => sanitize_title( $name ),
			'url'      => $url,
			'note'     => $note,
			'created'  => $codes[ $code ]['created'] ?? time(),
		];
		ksort( $codes );
		update_option( self::OPT, $codes, true );
		self::back( $editing ? "Código «{$code}» actualizado." : "Código «{$code}» creado." );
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
							<input type="text" name="name" id="lm-name" class="regular-text" required value="<?php echo esc_attr( $e['name'] ?? '' ); ?>" placeholder="Heavy Equipment For Sale PA"></label></p>
						<p><label><strong>Canal</strong><br>
							<select name="channel">
								<?php foreach ( self::CHANNELS as $k => $c ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $e['channel'] ?? 'fb-group', $k ); ?>><?php echo esc_html( $c[2] ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label><strong>Código</strong> <span class="description">letras y números, corto (2 a 4 es ideal)</span><br>
							<input type="text" name="code" id="lm-code" maxlength="8" required value="<?php echo esc_attr( $e ? $edit : '' ); ?>" <?php echo $e ? 'readonly' : ''; ?> placeholder="pa" style="width:120px"></label></p>
						<p><label><strong>Enlace del grupo</strong> <span class="description">opcional, para entrar rápido</span><br>
							<input type="url" name="group_url" class="regular-text" value="<?php echo esc_attr( $e['url'] ?? '' ); ?>" placeholder="https://www.facebook.com/groups/..."></label></p>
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
			<p class="description" style="margin-top:10px">«Visitas» cuenta personas que entraron con el código (no cuenta robots ni la vista previa de Facebook o WhatsApp). El detalle de lo que hicieron en el sitio está en GA4: Adquisición → Adquisición de tráfico → Campaña de la sesión.</p>
		</div>
		<style>
			.lm-cols{display:flex;gap:20px;flex-wrap:wrap}
			.lm-card{max-width:none;flex:1;min-width:340px;padding:4px 20px 12px}
			.lm-share td{vertical-align:top}
			.lm-link{font-size:12px}
		</style>
		<script>
		(function(){
			const name=document.getElementById('lm-name'), code=document.getElementById('lm-code');
			if(name&&code&&!code.readOnly){
				let touched=false; code.addEventListener('input',()=>{touched=true});
				name.addEventListener('input',()=>{ if(touched) return;
					const w=name.value.toLowerCase().normalize('NFD').replace(/[^a-z0-9 ]/g,'').split(/\s+/).filter(x=>x&&!['for','the','and','of','de','la','el','y','sale','group','grupo'].includes(x));
					code.value=w.map(x=>x[0]).join('').slice(0,4); });
			}
			const u=document.getElementById('lm-b-url'), c=document.getElementById('lm-b-code'), o=document.getElementById('lm-b-out');
			function build(){ if(!u.value||!c.value){o.value='';return;}
				try{ const x=new URL(u.value.trim()); x.searchParams.delete('g'); x.searchParams.set('g',c.value); o.value=x.toString(); }
				catch(e){ o.value='Pega una dirección completa (https://...)'; } }
			u&&u.addEventListener('input',build); c&&c.addEventListener('change',build);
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
