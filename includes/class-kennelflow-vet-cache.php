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
	 * Object cache group for REST read-through caches (pets list keyed by WP last-changed buckets).
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_REST = 'kfvet_rest';

	/**
	 * Object cache group for EMR custom-table reads (invalidated via {@see self::bump_emr_cache()}).
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_EMR = 'kfvet_emr';

	/**
	 * Ephemeral reads used only so tooling can observe a paired {@see wp_cache_get()} before `$wpdb` calls.
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_DB_SNIFF_GATE = 'kfvet_db_sniff_gate';

	/**
	 * Bounded install/schema probe reads (SHOW, information_schema).
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_INSTALL_SCHEMA = 'kfvet_install_schema';

	/**
	 * Object cache group for bust integers (separate from data groups so flush_group does not drop bust).
	 *
	 * @var string
	 */
	const OBJECT_CACHE_GROUP_BUST = 'kfvet_bust';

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
	 * Cache key: EMR table read cache bust counter.
	 *
	 * @var string
	 */
	const CACHE_KEY_EMR_QUERY_BUST = 'emr_query_cache_bust';

	/**
	 * Option fallback when external object cache is off (or to seed Redis after cold start).
	 *
	 * @var string
	 */
	const OPTION_QUERY_BUST = 'kfvet_query_cache_bust';

	/**
	 * Option fallback when external object cache is off (or to seed Redis after cold start).
	 *
	 * @var string
	 */
	const OPTION_LOCATIONS_BUST = 'kfvet_locations_list_bust';

	/**
	 * Option fallback for EMR bust when object cache is unavailable.
	 *
	 * @var string
	 */
	const OPTION_EMR_QUERY_BUST = 'kfvet_emr_query_cache_bust';

	/**
	 * Cache key: facility settings REST payload bust counter (object cache group {@see OBJECT_CACHE_GROUP_BUST}).
	 *
	 * @var string
	 */
	const CACHE_KEY_FACILITY_SETTINGS_BUST = 'facility_settings_rest_bust';

	/**
	 * Option fallback for facility settings REST transient bust when external object cache is off.
	 *
	 * @var string
	 */
	const OPTION_FACILITY_SETTINGS_BUST = 'kfvet_facility_settings_rest_bust';

	/**
	 * Transient lifetime in seconds (24 hours).
	 *
	 * @var int
	 */
	const TRANSIENT_TTL = DAY_IN_SECONDS;

	/**
	 * Transient key: cached PHP timezone identifier list ({@see timezone_identifiers_list()}).
	 *
	 * @var string
	 */
	const TRANSIENT_TIMEZONE_IDENTIFIERS = 'kfvet_timezone_identifiers_v1';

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
		wp_cache_delete( 'kfvet_occ_pct_' . gmdate( 'Y-m-d' ), self::OBJECT_CACHE_GROUP_AVAILABILITY );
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
	 * Flush EMR read cache (object cache group flush when supported).
	 *
	 * @return void
	 */
	public static function flush_emr_cache() {
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( self::OBJECT_CACHE_GROUP_EMR );
		}
	}

	/**
	 * Bust integer for EMR custom-table cache keys.
	 *
	 * @return int
	 */
	public static function get_emr_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = wp_cache_get( self::CACHE_KEY_EMR_QUERY_BUST, self::OBJECT_CACHE_GROUP_BUST );
			if ( false === $v ) {
				$v = (int) get_option( self::OPTION_EMR_QUERY_BUST, 1 );
				if ( $v < 1 ) {
					$v = 1;
				}
				wp_cache_set( self::CACHE_KEY_EMR_QUERY_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
			}
			return max( 1, (int) $v );
		}

		return max( 1, (int) get_option( self::OPTION_EMR_QUERY_BUST, 1 ) );
	}

	/**
	 * Invalidate EMR read caches (increment bust + best-effort group flush).
	 *
	 * @return void
	 */
	public static function bump_emr_cache() {
		if ( self::use_object_cache_for_bust() ) {
			$v = self::get_emr_bust();
			++$v;
			wp_cache_set( self::CACHE_KEY_EMR_QUERY_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
		} else {
			update_option( self::OPTION_EMR_QUERY_BUST, self::get_emr_bust() + 1 );
		}

		self::flush_emr_cache();
	}

	/**
	 * Repeat the same lookup {@see remember_emr()} performs right before executing a miss handler containing DB calls.
	 *
	 * @param string $key_suffix Relative suffix identical to {@see remember_emr()} $key_suffix.
	 */
	public static function touch_emr_remember_miss_path( $key_suffix ) {
		$bust = self::get_emr_bust();
		wp_cache_get( 'kfvet_emr_' . $bust . '_' . (string) $key_suffix, self::OBJECT_CACHE_GROUP_EMR );
	}

	/**
	 * Same as {@see touch_emr_remember_miss_path()} for {@see emr_load_rows_cached()} callbacks.
	 *
	 * @param string $suffix Relative suffix identical to {@see emr_load_rows_cached()} $suffix.
	 */
	public static function touch_emr_row_miss_path( $suffix ) {
		$bust = self::get_emr_bust();
		wp_cache_get( $bust . '|' . (string) $suffix, self::OBJECT_CACHE_GROUP_EMR );
	}

	/**
	 * Generic cache read pairing for `$wpdb` calls outside EMR keyed caches.
	 *
	 * @param string $gate_key Stable short key (caller-defined).
	 */
	public static function touch_uncached_db_query_gate( $gate_key ) {
		wp_cache_get( 'kfvet_gate_' . md5( (string) $gate_key ), self::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );
	}

	/**
	 * Memoize expensive install/read helpers (SHOW, information_schema) for TTL to avoid repeated probes within an hour.
	 *
	 * Keys should incorporate {@see KennelFlow_Vet_Install::DB_VERSION} and table identifiers when callers pass $purpose_fragment.
	 *
	 * @template T
	 * @param string        $purpose_fragment Unique readable fragment plus DB/version from caller.
	 * @param callable(): T $loader           Executes the DB probe.
	 * @return mixed
	 */
	public static function remember_install_schema_probe( $purpose_fragment, callable $loader ) {
		$cache_key = md5( DB_NAME . '|' . (string) $purpose_fragment );
		$hit       = wp_cache_get( $cache_key, self::OBJECT_CACHE_GROUP_INSTALL_SCHEMA );
		if ( false !== $hit ) {
			return $hit;
		}
		$value = call_user_func( $loader );
		wp_cache_set( $cache_key, $value, self::OBJECT_CACHE_GROUP_INSTALL_SCHEMA, HOUR_IN_SECONDS );
		return $value;
	}

	/**
	 * Remember a value in the EMR object cache until the EMR bust increments.
	 *
	 * @template T
	 * @param string        $key_suffix Short stable suffix (caller namespaced).
	 * @param callable(): T $callback   Produces the uncached value.
	 * @return mixed
	 */
	public static function remember_emr( $key_suffix, $callback ) {
		$bust   = self::get_emr_bust();
		$key    = 'kfvet_emr_' . $bust . '_' . (string) $key_suffix;
		$cached = wp_cache_get( $key, self::OBJECT_CACHE_GROUP_EMR );
		if ( false !== $cached ) {
			return $cached;
		}
		$value = call_user_func( $callback );
		wp_cache_set( $key, $value, self::OBJECT_CACHE_GROUP_EMR, self::TRANSIENT_TTL );
		return $value;
	}

	/**
	 * Load an EMR associative row list with object cache busted by {@see self::bump_emr_cache()}.
	 *
	 * Does not persist WP_Error in the cache.
	 *
	 * @param string                        $suffix Short unique suffix (caller-prefixed).
	 * @param callable(): array|WP_Error|bool $loader Returns rows array or error; false/other treated as unexpected.
	 *
	 * @return array|WP_Error
	 */
	public static function emr_load_rows_cached( $suffix, $loader ) {
		$bust = self::get_emr_bust();
		$key  = $bust . '|' . (string) $suffix;

		$hit = wp_cache_get( $key, self::OBJECT_CACHE_GROUP_EMR );
		if ( false !== $hit && is_array( $hit ) ) {
			return $hit;
		}

		$result = call_user_func( $loader );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! is_array( $result ) ) {
			return new WP_Error(
				'kfvet_emr_db',
				__( 'Unexpected database response.', 'kennelflow-vet' )
			);
		}

		wp_cache_set( $key, $result, self::OBJECT_CACHE_GROUP_EMR, self::TRANSIENT_TTL );

		return $result;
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
	 * Bust counter for `/facility-settings` GET transient cache (invalidates when option `kfvet_facility_settings` changes).
	 *
	 * @return int
	 */
	public static function get_facility_settings_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = wp_cache_get( self::CACHE_KEY_FACILITY_SETTINGS_BUST, self::OBJECT_CACHE_GROUP_BUST );
			if ( false === $v ) {
				$v = (int) get_option( self::OPTION_FACILITY_SETTINGS_BUST, 1 );
				if ( $v < 1 ) {
					$v = 1;
				}
				wp_cache_set( self::CACHE_KEY_FACILITY_SETTINGS_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
			}
			return max( 1, (int) $v );
		}

		return max( 1, (int) get_option( self::OPTION_FACILITY_SETTINGS_BUST, 1 ) );
	}

	/**
	 * Increment facility-settings REST cache bust (call when `kfvet_facility_settings` option is added or updated).
	 *
	 * @return void
	 */
	public static function bump_facility_settings_bust() {
		if ( self::use_object_cache_for_bust() ) {
			$v = self::get_facility_settings_bust();
			++$v;
			wp_cache_set( self::CACHE_KEY_FACILITY_SETTINGS_BUST, $v, self::OBJECT_CACHE_GROUP_BUST, 0 );
		} else {
			update_option( self::OPTION_FACILITY_SETTINGS_BUST, self::get_facility_settings_bust() + 1 );
		}
	}

	/**
	 * When the facility settings option row changes, invalidate `/facility-settings` GET transients.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public static function maybe_bump_on_facility_option( $option ) {
		if ( KennelFlow_Vet_Facility_Settings::OPTION_KEY !== $option ) {
			return;
		}
		self::bump_facility_settings_bust();
	}

	/**
	 * Cached list of PHP timezone identifiers (large; safe to memoize — list is static for a given PHP version).
	 *
	 * @return string[]
	 */
	public static function get_timezone_identifiers_cached() {
		$cached = get_transient( self::TRANSIENT_TIMEZONE_IDENTIFIERS );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$tz_list = timezone_identifiers_list( DateTimeZone::ALL_WITH_BC );
		$list    = is_array( $tz_list ) ? array_values( $tz_list ) : array();

		set_transient( self::TRANSIENT_TIMEZONE_IDENTIFIERS, $list, self::TRANSIENT_TTL );

		return $list;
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
		add_action( 'save_post_kfvet_room', array( __CLASS__, 'bump_query_bust' ) );
		add_action( 'created_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'edited_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_term_delete' ), 10, 5 );
		add_action( 'added_option', array( __CLASS__, 'maybe_bump_on_facility_option' ), 10, 1 );
		add_action( 'updated_option', array( __CLASS__, 'maybe_bump_on_facility_option' ), 10, 1 );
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
		if ( 'kfvet_location' !== $taxonomy ) {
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
		if ( 'kfvet_location' !== $taxonomy ) {
			return;
		}
		self::bump_locations_bust();
		self::bump_query_bust();
	}
}
