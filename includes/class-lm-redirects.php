<?php
/**
 * Redirects for listings that are no longer for sale (0.33.0, 24-nov-2026).
 *
 * 1. A listing that left the site (draft, pending, private or trash: e.g. deleted in Yard, which turns the
 *    post into a draft) answers 301 to the closest live page instead of a 404: the make x category page when
 *    it is indexable, else the category (or its nearest parent with listings), else /equipment/.
 * 2. A sold listing stays live with its "Sold" badge for SOLD_DAYS days (proof that machines sell here and
 *    it keeps its rankings), then answers 301 the same way. lm_sold_at records when it became sold.
 */
defined( 'ABSPATH' ) || exit;

class LM_Redirects {

	const SOLD_DAYS = 60;

	public static function init() {
		add_action( 'template_redirect', [ __CLASS__, 'route' ], 2 );
		add_action( 'added_post_meta', [ __CLASS__, 'sold_date' ], 10, 4 );
		add_action( 'updated_post_meta', [ __CLASS__, 'sold_date' ], 10, 4 );
	}

	/** Keep lm_sold_at in step with lm_status. */
	public static function sold_date( $meta_id, $post_id, $key, $value ) {
		if ( $key !== 'lm_status' || get_post_type( $post_id ) !== LM_Model::PT ) return;
		if ( $value === 'sold' ) {
			if ( ! get_post_meta( $post_id, 'lm_sold_at', true ) ) update_post_meta( $post_id, 'lm_sold_at', time() );
		} else {
			delete_post_meta( $post_id, 'lm_sold_at' );
		}
	}

	public static function route() {
		if ( is_admin() || is_preview() ) return;

		// 2. Sold long enough ago.
		if ( is_singular( LM_Model::PT ) ) {
			$id = get_queried_object_id();
			if ( get_post_meta( $id, 'lm_status', true ) !== 'sold' ) return;
			$at = (int) get_post_meta( $id, 'lm_sold_at', true ) ?: (int) get_post_modified_time( 'U', true, $id );
			if ( $at && time() - $at > self::SOLD_DAYS * DAY_IN_SECONDS ) self::go( self::target( $id ) );
			return;
		}

		// 1. Listing URL that 404s because the post is no longer published.
		if ( ! is_404() ) return;
		$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
		if ( ! preg_match( '#^equipment/([^/]+)$#', $path, $m ) ) return;
		$slug = sanitize_title( $m[1] );
		$found = get_posts( [ 'post_type' => LM_Model::PT, 'post_status' => [ 'draft', 'pending', 'private', 'trash', 'future' ],
			'post_name__in' => [ $slug, $slug . '__trashed' ], 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ] );
		if ( ! $found ) {
			// Renamed while unpublished: WordPress keeps the old slug.
			$found = get_posts( [ 'post_type' => LM_Model::PT, 'post_status' => 'any', 'meta_key' => '_wp_old_slug', 'meta_value' => $slug,
				'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ] );
		}
		// A URL that never was a listing keeps its 404 (redirecting it would be a soft 404).
		if ( ! $found ) return;
		$id = (int) $found[0];
		// Old slug of a listing that is live again (or still live): go to the listing itself, not to its category.
		if ( get_post_status( $id ) === 'publish' ) self::go( (string) get_permalink( $id ) );
		self::go( self::target( $id ) );
	}

	/** Make x category page if indexable, else the deepest category with listings, else the equipment archive. */
	public static function target( int $id ): string {
		$cats = wp_get_object_terms( $id, LM_Model::CATEGORY );
		$make = wp_get_object_terms( $id, LM_Model::MAKE );
		$make = ( ! is_wp_error( $make ) && $make ) ? $make[0] : null;
		if ( ! is_wp_error( $cats ) && $cats ) {
			// Deepest category first.
			usort( $cats, fn( $a, $b ) => count( get_ancestors( $b->term_id, LM_Model::CATEGORY ) ) <=> count( get_ancestors( $a->term_id, LM_Model::CATEGORY ) ) );
			$cat = $cats[0];
			if ( $make && LM_Combo::indexable( $cat, $make ) ) return LM_Combo::url( $cat, $make );
			while ( $cat ) {
				if ( self::live_count( $cat ) > 0 ) {
					$l = get_term_link( $cat );
					if ( ! is_wp_error( $l ) ) return $l;
				}
				$cat = $cat->parent ? get_term( $cat->parent, LM_Model::CATEGORY ) : null;
				if ( is_wp_error( $cat ) ) $cat = null;
			}
		}
		return get_post_type_archive_link( LM_Model::PT ) ?: home_url( '/' );
	}

	private static function live_count( WP_Term $cat ): int {
		return array_sum( LM_Combo::makes_in( $cat ) );
	}

	private static function go( string $to ) {
		if ( ! $to ) return;
		wp_safe_redirect( $to, 301, 'Heavy Listing' );
		exit;
	}
}
