<?php
/**
 * Object cache + bust for expensive queries (24-hour TTL, slug-prefixed keys).
 *
 * Bust counters use the external object cache when active (Redis/Memcached) to avoid
 * `update_option()` on every save under load. Without a persistent object cache, bust
 * values fall back to options (same as legacy behavior).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Cache
 */
class KennelFlow_Vet_Cache {

	/**
	 * Object cache group for availability + per-location unit lists (shared namespace with KennelFlow / KennelPress).
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_AVAILABILITY = 'kennelflow_availability';

	/**
	 * Object cache group for locations REST payload.
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_LOCATIONS = 'kennelflow_locations';

	/**
	 * Object cache group for bust integers (separate from data groups so flush_group does not drop bust).
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_BUST = 'kennelflow_vet_bust';

	/**
	 * Cache key: query / availability bust counter (when external object cache is on).
	 *
	 * @var string
	 */
	const CACHE_KEY_QUERY_BUST = 'query_cache_bust';

	/**
	 * Cache key: locations list bust counter (when external object cache is on).
	 *
	 * @var string
	 */
	const CACHE_KEY_LOCATIONS_BUST = 'locations_list_bust';

	/**
	 * Option fallback when external object cache is off (or to seed Redis after cold start).
	 *
	 * @var string
	 */
	const OPTION_QUERY_BUST = 'kennelflow_vet_query_cache_bust';

	/**
	 * Option fallback when external object cache is off (or to seed Redis after cold start).
	 *
	 * @var string
	 */
	const OPTION_LOCATIONS_BUST = 'kennelflow_vet_locations_list_bust';

	/**
	 * Transient lifetime in seconds (24 hours).
	 *
	 * @var int
	 */
	const TRANSIENT_TTL = DAY_IN_SECONDS;

	/**
	 * Whether bust counters should live in object cache only (no per-bump option writes).
	 *
	 * @return bool
	 */
	private static function use_object_cache_for_bust() {
		return function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	}

	/**
	 * Flush availability-related object cache entries (Redis/Memcached); no-op if unsupported.
	 *
	 * @return void
	 */
	public static function flush_availability_cache() {
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( self::OBJECT_CACHE_GROUP_AVAILABILITY );
		}
		wp_cache_delete( 'ltkf_occ_pct_' . gmdate( 'Y-m-d' ), self::OBJECT_CACHE_GROUP_AVAILABILITY );
	}

	/**
	 * Flush locations REST object cache entries.
	 *
	 * @return void
	 */
	public static function flush_locations_cache() {
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( self::OBJECT_CACHE_GROUP_LOCATIONS );
		}
	}

	/**
	 * Bust value for locations list cache keys.
	 *
	 * @return int
	 */
	public static function get_locations_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = wp_cache_get( self::CACHE_KEY_LOCATIONS_BUST, self::OBJECT_CACHE_GROUP_BUST );
			if ( false === $v ) {
				$v = (int) get_option( self::OPTION_LOCATIONS_BUST, 1 );
				if ( $v < 1 ) {
					$v = 1;
				}
				wp_cache_set( self::CACHE_KEY_LOCATIONS_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
			}
			return max( 1, (int) $v );
		}

		return max( 1, (int) get_option( self::OPTION_LOCATIONS_BUST, 1 ) );
	}

	/**
	 * Bust value for availability / room list cache keys.
	 *
	 * @return int
	 */
	public static function get_query_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = wp_cache_get( self::CACHE_KEY_QUERY_BUST, self::OBJECT_CACHE_GROUP_BUST );
			if ( false === $v ) {
				$v = (int) get_option( self::OPTION_QUERY_BUST, 1 );
				if ( $v < 1 ) {
					$v = 1;
				}
				wp_cache_set( self::CACHE_KEY_QUERY_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
			}
			return max( 1, (int) $v );
		}

		return max( 1, (int) get_option( self::OPTION_QUERY_BUST, 1 ) );
	}

	/**
	 * Invalidate locations REST cache.
	 *
	 * @return void
	 */
	public static function bump_locations_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = self::get_locations_bust();
			++$v;
			wp_cache_set( self::CACHE_KEY_LOCATIONS_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
		} else {
			update_option( self::OPTION_LOCATIONS_BUST, self::get_locations_bust() + 1 );
		}

		self::flush_locations_cache();
	}

	/**
	 * Invalidate availability and unit-in-location caches.
	 *
	 * @return void
	 */
	public static function bump_query_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = self::get_query_bust();
			++$v;
			wp_cache_set( self::CACHE_KEY_QUERY_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
		} else {
			update_option( self::OPTION_QUERY_BUST, self::get_query_bust() + 1 );
		}

		self::flush_availability_cache();
	}

	/**
	 * Register invalidation hooks.
	 *
	 * @return void
	 */
	public static function register_invalidation_hooks() {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;

		add_action( 'save_post_' . kennelflow_vet_get_booking_post_type(), array( __CLASS__, 'bump_query_bust' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'maybe_bump_on_booking_delete' ), 10, 1 );
		add_action( 'save_post_kennelflow_vet_room', array( __CLASS__, 'bump_query_bust' ) );
		add_action( 'created_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'edited_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_term_delete' ), 10, 5 );
	}

	/**
	 * Invalidate query caches when a booking post is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function maybe_bump_on_booking_delete( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( ! kennelflow_vet_is_booking_post( $post->ID ) ) {
			return;
		}
		self::bump_query_bust();
	}

	/**
	 * When a location term changes, invalidate both caches.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @return void
	 */
	public static function on_term_change( $term_id, $tt_id, $taxonomy ) {
		unset( $term_id, $tt_id );
		if ( 'kennelflow_vet_location' !== $taxonomy ) {
			return;
		}
		self::bump_locations_bust();
		self::bump_query_bust();
	}

	/**
	 * When a location term is deleted, invalidate both caches.
	 *
	 * @param int    $term_id       Term ID.
	 * @param int    $tt_id         Term taxonomy ID.
	 * @param string $taxonomy      Taxonomy slug.
	 * @param mixed  $deleted_term  Deleted term data.
	 * @param array  $meta_ids      Meta IDs.
	 * @return void
	 */
	public static function on_term_delete( $term_id, $tt_id, $taxonomy, $deleted_term, $meta_ids ) {
		unset( $term_id, $tt_id, $deleted_term, $meta_ids );
		if ( 'kennelflow_vet_location' !== $taxonomy ) {
			return;
		}
		self::bump_locations_bust();
		self::bump_query_bust();
	}
}
