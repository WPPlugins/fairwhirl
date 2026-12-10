<?php
/**
 * Database tables: leads and daily stats.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tables, lead records and counters.
 */
class Fairwhirl_DB {

	const CRON = 'fairwhirl_daily';

	/**
	 * The "day" of counters that are not per day (the stock counters).
	 */
	const EVER = '1970-01-01';

	/**
	 * Leads table name.
	 *
	 * @return string
	 */
	public static function leads() {
		global $wpdb;
		return $wpdb->prefix . 'fairwhirl_leads';
	}

	/**
	 * Stats table name.
	 *
	 * @return string
	 */
	public static function stats() {
		global $wpdb;
		return $wpdb->prefix . 'fairwhirl_stats';
	}

	/**
	 * Activation: tables and the daily clean-up.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Create or update the tables on this site.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$leads   = self::leads();
		$stats   = self::stats();
		dbDelta(
			"CREATE TABLE {$leads} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			email varchar(190) NOT NULL DEFAULT '',
			email_key varchar(190) NOT NULL DEFAULT '',
			name varchar(100) NOT NULL DEFAULT '',
			consent tinyint(1) NOT NULL DEFAULT 0,
			consent_text varchar(255) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			device_hash char(64) NOT NULL DEFAULT '',
			slice_id varchar(12) NOT NULL DEFAULT '',
			slice_label varchar(60) NOT NULL DEFAULT '',
			coupon_code varchar(60) NOT NULL DEFAULT '',
			coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
			expires datetime NULL DEFAULT NULL,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			used_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY email_key (email_key),
			KEY device_hash (device_hash),
			KEY slice_id (slice_id),
			KEY coupon_code (coupon_code),
			KEY created (created)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$stats} (
			day date NOT NULL,
			metric varchar(12) NOT NULL,
			slice varchar(12) NOT NULL DEFAULT '',
			n bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (day,metric,slice)
			) {$charset};"
		);
		update_option( 'fairwhirl_db_version', FAIRWHIRL_DB_VERSION, true );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Run install when the stored version is older (also covers missed activation hooks).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'fairwhirl_db_version' ) !== FAIRWHIRL_DB_VERSION ) {
			self::install();
		}
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
	}

	/**
	 * Deactivation: stop the clean-up job.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Daily clean-up: expired unused coupons and old leads (both only when the owner set a period).
	 */
	public static function daily() {
		Fairwhirl_Coupons::cleanup();
		$months = (int) Fairwhirl_Options::get()['limits']['retention'];
		if ( $months > 0 ) {
			global $wpdb;
			$cut = gmdate( 'Y-m-d H:i:s', time() - $months * MONTH_IN_SECONDS );
			// In batches, so a big list cannot time out. Each batch also takes the address out of the lead's coupon.
			for ( $i = 0; $i < 20; $i++ ) {
				$old = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, coupon_id FROM %i WHERE created < %s ORDER BY id ASC LIMIT 200', self::leads(), $cut ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( ! $old ) {
					break;
				}
				Fairwhirl_Privacy::forget( $old );
			}
		}
	}

	/**
	 * Add to a daily counter.
	 *
	 * @param string $metric Metric key: view, spin, issued, used, revenue, discount.
	 * @param string $slice  Slice id or ''.
	 * @param int    $by     Amount.
	 */
	public static function bump( $metric, $slice = '', $by = 1 ) {
		global $wpdb;
		$day = wp_date( 'Y-m-d' );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (day, metric, slice, n) VALUES (%s, %s, %s, %d) ON DUPLICATE KEY UPDATE n = n + VALUES(n)',
				self::stats(),
				$day,
				substr( $metric, 0, 12 ),
				substr( (string) $slice, 0, 12 ),
				(int) $by
			)
		);
	}

	/**
	 * Insert a lead row.
	 *
	 * @param array $row Columns.
	 * @return int Lead id.
	 */
	public static function insert_lead( array $row ) {
		global $wpdb;
		$row['created'] = gmdate( 'Y-m-d H:i:s' );
		$ok             = $wpdb->insert( self::leads(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * The name of this site's spin lock.
	 *
	 * @return string
	 */
	private static function lock_name() {
		global $wpdb;
		return 'fairwhirl_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}

	/**
	 * Wait for the spin lock (a named database lock, held for a few milliseconds per spin).
	 *
	 * @return bool|null True when held, false when another spin kept it too long, null when the database has no named locks.
	 */
	public static function lock() {
		global $wpdb;
		$hide = $wpdb->suppress_errors( true );
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name(), 5 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $hide );
		if ( null === $got ) {
			return null;
		}
		return 1 === (int) $got;
	}

	/**
	 * Let go of the spin lock.
	 */
	public static function unlock() {
		global $wpdb;
		$hide = $wpdb->suppress_errors( true );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $hide );
	}

	/**
	 * Whether a lead row is the only one for an email or device (optionally within N days).
	 * The saved row is the claim. It is checked after saving, so of two requests that race past
	 * the first check at most one can find itself alone: each looks only after its own row is
	 * stored, so the later one always sees the earlier one. If both see each other, neither spins.
	 *
	 * @param string $column  email_key or device_hash.
	 * @param string $value   Value.
	 * @param int    $days    0 = ever.
	 * @param int    $lead_id The row to check.
	 * @return bool
	 */
	public static function is_first( $column, $value, $days, $lead_id ) {
		global $wpdb;
		if ( '' === $value || ! in_array( $column, array( 'email_key', 'device_hash' ), true ) ) {
			return true;
		}
		$since = $days > 0 ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '1970-01-01 00:00:00';
		$others = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %s AND created >= %s AND id <> %d', self::leads(), $column, $value, $since, (int) $lead_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 0 === $others;
	}

	/**
	 * Update a lead row.
	 *
	 * @param int   $id  Lead id.
	 * @param array $row Columns.
	 */
	public static function update_lead( $id, array $row ) {
		global $wpdb;
		$wpdb->update( self::leads(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether a column value was used for a spin, optionally only within N days.
	 *
	 * @param string $column email_key or device_hash.
	 * @param string $value  Value.
	 * @param int    $days   0 = ever.
	 * @return bool
	 */
	public static function seen( $column, $value, $days ) {
		global $wpdb;
		if ( '' === $value || ! in_array( $column, array( 'email_key', 'device_hash' ), true ) ) {
			return false;
		}
		$since = $days > 0 ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '1970-01-01 00:00:00';
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE %i = %s AND created >= %s LIMIT 1', self::leads(), $column, $value, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * How many times each slice has been given since its stock was last set.
	 * Kept as counters (not counted from the leads), so deleting leads never hands stock back.
	 *
	 * @return array slice id => count
	 */
	public static function given_counts() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slice, n FROM %i WHERE day = %s AND metric = %s', self::stats(), self::EVER, 'given' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['slice'] ] = max( 0, (int) $r['n'] );
		}
		return $out;
	}

	/**
	 * Add to (or take from) a slice's "given" counter.
	 *
	 * @param string $slice_id Slice id.
	 * @param int    $by       Amount.
	 */
	private static function given_add( $slice_id, $by ) {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (day, metric, slice, n) VALUES (%s, %s, %s, %d) ON DUPLICATE KEY UPDATE n = n + VALUES(n)',
				self::stats(),
				self::EVER,
				'given',
				substr( (string) $slice_id, 0, 12 ),
				(int) $by
			)
		);
	}

	/**
	 * Take one unit of a slice. Counts first and checks after, so two requests can never share the last unit.
	 *
	 * @param string $slice_id Slice id.
	 * @param int    $stock    Stock limit (0 = no limit).
	 * @return bool False when the stock ran out.
	 */
	public static function claim( $slice_id, $stock ) {
		global $wpdb;
		self::given_add( $slice_id, 1 );
		if ( $stock <= 0 ) {
			return true;
		}
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT n FROM %i WHERE day = %s AND metric = %s AND slice = %s', self::stats(), self::EVER, 'given', substr( (string) $slice_id, 0, 12 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $n > $stock ) {
			self::given_add( $slice_id, -1 );
			return false;
		}
		return true;
	}

	/**
	 * Hand back a unit taken with claim() (the spin did not go through).
	 *
	 * @param string $slice_id Slice id.
	 */
	public static function release( $slice_id ) {
		self::given_add( $slice_id, -1 );
	}

	/**
	 * Start a slice's count again (its stock was changed, or the slice is new).
	 *
	 * @param string $slice_id Slice id.
	 */
	public static function restock( $slice_id ) {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::stats(),
			array(
				'day'    => self::EVER,
				'metric' => 'given',
				'slice'  => substr( (string) $slice_id, 0, 12 ),
			)
		);
	}

	/**
	 * Empty the stats, keeping the stock counters.
	 */
	public static function reset_stats() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE metric <> %s', self::stats(), 'given' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A lead by coupon code.
	 *
	 * @param string $code Coupon code.
	 * @return array|null
	 */
	public static function lead_by_code( $code ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE coupon_code = %s LIMIT 1', self::leads(), strtoupper( $code ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $row : null;
	}

	/**
	 * Leads for the admin list.
	 *
	 * @param string $search Search text.
	 * @param int    $limit  Limit.
	 * @param int    $offset Offset.
	 * @param bool   $consent_only Only leads who agreed to marketing.
	 * @return array{0:array,1:int}
	 */
	public static function list_leads( $search, $limit, $offset, $consent_only = false ) {
		global $wpdb;
		$like  = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		$only  = $consent_only ? 1 : 0;
		$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR email LIKE %s OR coupon_code LIKE %s OR name LIKE %s ) AND ( %d = 0 OR consent = 1 )",
				self::leads(),
				$like,
				$like,
				$like,
				$like,
				$only
			)
		);
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR email LIKE %s OR coupon_code LIKE %s OR name LIKE %s ) AND ( %d = 0 OR consent = 1 ) ORDER BY id DESC LIMIT %d OFFSET %d",
				self::leads(),
				$like,
				$like,
				$like,
				$like,
				$only,
				(int) $limit,
				(int) $offset
			),
			ARRAY_A
		);
		return array( (array) $rows, $total );
	}

	/**
	 * Leads for one email address (privacy tools).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function leads_for_email( $email ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC', self::leads(), $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Lead rows (id and coupon id) for a list of ids.
	 *
	 * @param array $ids Ids.
	 * @return array
	 */
	public static function leads_by_ids( array $ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_map( 'absint', $ids ) as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, coupon_id FROM %i WHERE id = %d', self::leads(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Delete lead rows by id (rows only; Fairwhirl_Privacy::forget() also cleans their coupons).
	 *
	 * @param array $ids Ids.
	 */
	public static function delete_leads( array $ids ) {
		global $wpdb;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			$wpdb->delete( self::leads(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Totals per metric (and per slice) since a date.
	 *
	 * @param string $since Y-m-d or ''.
	 * @return array{totals:array,slices:array,days:array}
	 */
	public static function report( $since ) {
		global $wpdb;
		$since  = '' === $since ? '1970-01-01' : $since;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT day, metric, slice, n FROM %i WHERE day >= %s AND metric <> %s', self::stats(), $since, 'given' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$totals = array();
		$slices = array();
		$days   = array();
		foreach ( (array) $rows as $r ) {
			$m            = $r['metric'];
			$n            = (int) $r['n'];
			$totals[ $m ] = ( isset( $totals[ $m ] ) ? $totals[ $m ] : 0 ) + $n;
			if ( '' !== $r['slice'] ) {
				$slices[ $r['slice'] ][ $m ] = ( isset( $slices[ $r['slice'] ][ $m ] ) ? $slices[ $r['slice'] ][ $m ] : 0 ) + $n;
			}
			$days[ $r['day'] ][ $m ] = ( isset( $days[ $r['day'] ][ $m ] ) ? $days[ $r['day'] ][ $m ] : 0 ) + $n;
		}
		return array(
			'totals' => $totals,
			'slices' => $slices,
			'days'   => $days,
		);
	}
}
