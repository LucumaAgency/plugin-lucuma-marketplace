<?php
/**
 * Plugin Name: Lucuma Marketplace
 * Description: Heavy equipment marketplace core: equipment listings, categories, makes and models, specs per category, dealers.
 * Version: 0.43.0
 * Author: Lucuma Agency
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: lucuma-marketplace
 */

defined( 'ABSPATH' ) || exit;

define( 'LM_VERSION', '0.43.0' );
define( 'LM_DIR', __DIR__ );

require_once LM_DIR . '/includes/class-lm-model.php';
require_once LM_DIR . '/includes/class-lm-specs.php';
require_once LM_DIR . '/includes/class-lm-admin.php';
require_once LM_DIR . '/includes/class-lm-rest.php';
require_once LM_DIR . '/includes/class-lm-panel.php';
require_once LM_DIR . '/includes/class-lm-panel-api.php';
require_once LM_DIR . '/includes/class-lm-front.php';
require_once LM_DIR . '/includes/class-lm-import.php';
require_once LM_DIR . '/includes/class-lm-seo.php';
require_once LM_DIR . '/includes/class-lm-auctions.php';
require_once LM_DIR . '/includes/class-lm-auctioneers.php';
require_once LM_DIR . '/includes/class-lm-live.php';
require_once LM_DIR . '/includes/class-lm-dealers.php';
require_once LM_DIR . '/includes/class-lm-directory.php';
require_once LM_DIR . '/includes/class-lm-blog.php';
require_once LM_DIR . '/includes/class-lm-stats.php';
require_once LM_DIR . '/includes/class-lm-landing.php';
require_once LM_DIR . '/includes/class-lm-sync.php';
require_once LM_DIR . '/includes/class-lm-inquiry.php';
require_once LM_DIR . '/includes/class-lm-seller.php';
require_once LM_DIR . '/includes/class-lm-combo.php';
require_once LM_DIR . '/includes/class-lm-redirects.php';
require_once LM_DIR . '/includes/class-lm-share.php';
require_once LM_DIR . '/includes/class-lm-outbound.php';

LM_Model::init();
LM_Admin::init();
LM_Rest::init();
LM_Panel::init();
LM_Panel_Api::init();
LM_Front::init();
LM_Import::init();
LM_Seo::init();
LM_Auctions::init();
LM_Auctioneers::init();
LM_Live::init();
LM_Dealers::init();
LM_Directory::init();
LM_Blog::init();
LM_Stats::init();
LM_Landing::init();
LM_Inquiry::init();
LM_Seller::init();
LM_Combo::init();
LM_Redirects::init();
LM_Share::init();
LM_Outbound::init();

register_activation_hook( __FILE__, function () {
	LM_Model::register();
	LM_Model::add_roles();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );
