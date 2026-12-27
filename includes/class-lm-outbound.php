<?php
/**
 * Enlaces a otras webs: les suma utm_source=heavylisting al hacer clic, para que dealers y
 * rematadores vean en su Analytics las visitas que les manda Heavy Listing.
 * Se hace en el navegador y no en el HTML: cubre plugin, Bricks y artículos a la vez, y Google
 * sigue leyendo las direcciones limpias (sin duplicar páginas de otros sitios).
 */
defined( 'ABSPATH' ) || exit;

class LM_Outbound {
	/** Sitios donde la etiqueta no sirve (redes y Google Maps). Vale también para sus subdominios. */
	const SKIP = [ 'heavylisting.com', 'facebook.com', 'fb.com', 'm.me', 'messenger.com', 'instagram.com', 'linkedin.com', 'youtube.com', 'youtu.be', 'x.com', 'twitter.com', 'tiktok.com', 'whatsapp.com', 'wa.me', 'google.com', 'goo.gl' ];

	public static function init() {
		add_action( 'wp_footer', [ __CLASS__, 'script' ], 5 );
	}

	public static function script() {
		$cfg = [ 'skip' => self::SKIP, 'page' => is_singular( 'post' ) ? 'article' : 'site' ];
		?>
<script>(function(c){
function tag(e){
var a=e.target&&e.target.closest&&e.target.closest('a[href]');if(!a||!/^https?:$/.test(a.protocol)||a.hostname===location.hostname)return;
var h=a.hostname.toLowerCase();if(c.skip.some(function(s){return h===s||h.slice(-s.length-1)==='.'+s;}))return;
var u=a.getAttribute('href'),i=u.indexOf('#'),f=i<0?'':u.slice(i);if(i>=0)u=u.slice(0,i);
if(/[?&]utm_source=/i.test(u))return;
var k=(a.getAttribute('data-lm-event')||c.page).replace(/_/g,'-');
a.setAttribute('href',u+(u.indexOf('?')<0?'?':/[?&]$/.test(u)?'':'&')+'utm_source=heavylisting&utm_medium=referral&utm_campaign='+encodeURIComponent(k)+f);
}
['pointerdown','click','auxclick','contextmenu'].forEach(function(t){window.addEventListener(t,tag,true);});
})(<?php echo wp_json_encode( $cfg ); ?>);</script>
		<?php
	}
}
