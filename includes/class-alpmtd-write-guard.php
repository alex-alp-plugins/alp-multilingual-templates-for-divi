<?php
/**
 * Coordinates manager writes with native Theme Builder saves.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Protects the published collection from overlapping manager and native saves. */
final class ALPMTD_Write_Guard {
	/** Non-autoloaded site option, updated only after a verified manager copy. */
	const OPTION = 'alpmtd_collection_revision';

	/**
	 * Non-autoloaded mutex row. Never automatically expires while a writer may still run.
	 */
	const LOCK_OPTION = 'alpmtd_collection_write_lock';

	/** Durable copy intent; never cleared by a shutdown handler. */
	const JOURNAL_OPTION = 'alpmtd_collection_copy_journal';

	/**
	 * Exact journal value owned by this request.
	 *
	 * @var string
	 */
	private static $journal = '';

	/**
	 * Unique owner token of this request.
	 *
	 * @var string
	 */
	private static $held = '';

	/**
	 * Options table captured at acquisition, including the multisite blog prefix.
	 *
	 * @var string
	 */
	private static $lock_table = '';

	/** Register only on administrative requests. */
	public static function register(): void {
		add_action( 'wp_ajax_et_theme_builder_api_save', array( __CLASS__, 'guard_native_save' ), 0 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'stamp_builder_view' ), 100 );
	}

	/**
	 * Atomically reserve the site's collection across database reconnects.
	 *
	 * The unique option_name index is the arbiter. A connection-scoped advisory
	 * lock disappears on reconnect; a committed row does not. Do not use an
	 * upsert, a transient, cached option reads, or automatic expiry/takeover.
	 *
	 * @return bool Whether this request owns the durable reservation.
	 */
	public static function acquire(): bool {
		global $wpdb;
		if ( '' !== self::$held || ! is_object( $wpdb ) || empty( $wpdb->options ) ) {
			return false;
		}

		self::$held       = wp_generate_uuid4();
		self::$lock_table = $wpdb->options;
		register_shutdown_function( array( __CLASS__, 'release' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert must use the unique database index; add_option can upsert.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', self::$lock_table, self::LOCK_OPTION, self::$held, 'no' ) );

		// Verify the token even if wpdb retried an already committed INSERT.
		if ( ! self::owns() || false !== self::pending_copy() ) {
			self::release();
			return false;
		}
		return true;
	}

	/**
	 * Read the reservation from the database, never from an object cache.
	 *
	 * @return bool Whether the stored owner token belongs to this request.
	 */
	public static function owns(): bool {
		global $wpdb;
		if ( '' === self::$held || '' === self::$lock_table || ! is_object( $wpdb ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Ownership must be checked against the primary database, including after reconnect.
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', self::$lock_table, self::LOCK_OPTION ) );
		return empty( $wpdb->last_error ) && is_string( $owner ) && hash_equals( self::$held, $owner );
	}

	/**
	 * Release only this request's reservation with an atomic token comparison.
	 * A failed delete leaves the reservation in place and shutdown can retry.
	 */
	public static function release(): void {
		global $wpdb;
		if ( '' === self::$held || '' === self::$lock_table || ! is_object( $wpdb ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete protects the reservation of another writer.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', self::$lock_table, self::LOCK_OPTION, self::$held ) );
		if ( false !== $deleted ) {
			self::$held       = '';
			self::$lock_table = '';
			self::$journal    = '';
		}
	}

	/**
	 * Read a pending copy directly from the primary database.
	 *
	 * @return array|false|null Journal, false for absent, null for unreadable.
	 */
	public static function pending_copy() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A stale cache cannot authorize collection writes.
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::JOURNAL_OPTION ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		if ( null === $value ) {
			return false;
		}
		$data = json_decode( (string) $value, true );
		if ( ! is_array( $data ) || empty( $data['token'] ) || ! is_string( $data['token'] ) || ! preg_match( '/^[a-f0-9-]{32,36}$/D', $data['token'] ) || empty( $data['builder'] ) || ! isset( $data['baseline'] ) || ! is_array( $data['baseline'] ) || array_filter( $data['baseline'], static fn( $id ) => ! is_int( $id ) || $id < 1 ) ) {
			return null;
		}
		if ( array_key_exists( 'rollback_ids', $data ) && ( ! is_array( $data['rollback_ids'] ) || array_filter( $data['rollback_ids'], static fn( $id ) => ! is_int( $id ) || $id < 1 ) || array_intersect( $data['baseline'], $data['rollback_ids'] ) ) ) {
			return null;
		}
		return $data;
	}

	/**
	 * Persist the intent before any new layout or template can be inserted.
	 *
	 * @param int    $builder  Active builder post ID.
	 * @param string $scope    Scope key.
	 * @param string $language Target language.
	 * @return bool
	 */
	public static function begin_copy( int $builder, string $scope, string $language ): bool {
		global $wpdb;
		if ( $builder < 1 || self::$lock_table !== $wpdb->options || ! self::owns() || false !== self::pending_copy() || self::builder_id( true ) !== $builder ) {
			return false;
		}
		$data = array(
			'token'    => self::$held,
			'builder'  => $builder,
			'baseline' => self::read_live_ids(),
			'scope'    => $scope,
			'language' => $language,
		);
		if ( empty( $data['baseline'] ) ) {
			return false;
		}
		$value = wp_json_encode( $data );
		if ( ! is_string( $value ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Durable intent must be inserted without upsert and verified before mutation.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', self::$lock_table, self::JOURNAL_OPTION, $value, 'no' ) );
		if ( self::pending_copy() !== $data || ! self::owns() ) {
			return false;
		}
		self::$journal = $value;
		return true;
	}

	/**
	 * Verify that this request still owns the exact copy intent and reservation.
	 *
	 * @return bool
	 */
	public static function owns_copy(): bool {
		global $wpdb;
		$data = self::pending_copy();
		if ( '' === self::$journal || self::$lock_table !== $wpdb->options || ! self::owns() || ! is_array( $data ) || self::$held !== $data['token'] ) {
			return false;
		}
		$value   = wp_json_encode( $data );
		$builder = self::builder_id( true );
		return self::$journal === $value && null !== $builder && $builder === (int) $data['builder'];
	}

	/**
	 * Mark new posts in the INSERT itself, rather than in a later meta write.
	 *
	 * @param array $data Slashed post data.
	 * @param array $postarr Sanitized post input.
	 * @return array
	 */
	public static function mark_copy_post( array $data, array $postarr ): array {
		if ( '' !== self::$journal && empty( $postarr['ID'] ) && in_array( $data['post_type'] ?? '', array( 'et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout' ), true ) ) {
			$data['post_name'] = 'alpmtd-copy-' . str_replace( '-', '', self::$held ) . '-' . str_replace( '-', '', wp_generate_uuid4() );
		}
		return $data;
	}

	/**
	 * Find posts marked by an operation, including posts left before helper return.
	 *
	 * @param string $token Journal token.
	 * @return array|null IDs or null on database error.
	 */
	public static function marked_ids( string $token ): ?array {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9-]{32,36}$/D', $token ) ) {
			return null;
		}
		$prefix = $wpdb->esc_like( 'alpmtd-copy-' . str_replace( '-', '', $token ) . '-' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read all operation-owned markers, including unpublished and unlinked records.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_name LIKE %s AND post_type IN ('et_template','et_header_layout','et_body_layout','et_footer_layout') ORDER BY ID", $wpdb->posts, $prefix ) );
		return empty( $wpdb->last_error ) && is_array( $ids ) ? array_map( 'absint', $ids ) : null;
	}

	/**
	 * Record every deletion target before the first destructive rollback step.
	 * The post slug alone cannot identify metadata after its parent is deleted.
	 *
	 * @param array $ids Operation-owned post IDs.
	 * @return bool
	 */
	public static function prepare_rollback( array $ids ): bool {
		global $wpdb;
		if ( ! self::owns_copy() ) {
			return false;
		}
		$data   = self::pending_copy();
		$marked = self::marked_ids( self::$held );
		$ids    = array_values( array_unique( array_map( 'absint', $ids ) ) );
		if ( ! is_array( $data ) || null === $marked || array_diff( $ids, $marked ) || array_diff( $marked, $ids ) || array_intersect( $ids, $data['baseline'] ) ) {
			return false;
		}
		$data['rollback_ids'] = $ids;
		$value                = wp_json_encode( $data );
		if ( ! is_string( $value ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the deletion manifest by exact compare-and-swap before deleting any post.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', self::$lock_table, $value, self::JOURNAL_OPTION, self::$journal ) );
		if ( self::pending_copy() !== $data || ! self::owns() ) {
			return false;
		}
		self::$journal = $value;
		return true;
	}

	/**
	 * Check child posts and comments before permanent deletion. They may have
	 * been created by another consumer; never cascade-delete unknown records.
	 *
	 * @param int $id Post ID.
	 * @return bool|null True for dependents, null on read failure.
	 */
	public static function has_copy_dependents( int $id ): ?bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check for child records before destructive rollback.
		$child = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_parent = %d LIMIT 1', $wpdb->posts, $id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not cascade-delete comments created outside the copy operation.
		$comment = $wpdb->get_var( $wpdb->prepare( 'SELECT comment_ID FROM %i WHERE comment_post_ID = %d LIMIT 1', $wpdb->comments, $id ) );
		return empty( $wpdb->last_error ) ? ( null !== $child || null !== $comment ) : null;
	}

	/**
	 * Check remaining data for a deleted operation-owned post. WordPress may
	 * ignore errors deleting individual metadata or taxonomy relationships.
	 *
	 * @param int $id Post ID.
	 * @return bool|null True when residual data exists, null on read failure.
	 */
	public static function has_residual_data( int $id ): ?bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify storage after permanent deletion.
		$meta = $wpdb->get_var( $wpdb->prepare( 'SELECT meta_id FROM %i WHERE post_id = %d LIMIT 1', $wpdb->postmeta, $id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Divi layouts have native taxonomy associations.
		$term = $wpdb->get_var( $wpdb->prepare( 'SELECT object_id FROM %i WHERE object_id = %d LIMIT 1', $wpdb->term_relationships, $id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$dependents = self::has_copy_dependents( $id );
		return null === $dependents ? null : ( null !== $meta || null !== $term || $dependents );
	}

	/**
	 * Find deletion targets whose parent disappeared but related records remain.
	 *
	 * @param array $data Verified journal.
	 * @return array|null Residual IDs or null on read failure.
	 */
	private static function rollback_residuals( array $data ): ?array {
		global $wpdb;
		$residuals = array();
		foreach ( $data['rollback_ids'] ?? array() as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect recorded deletion targets even when their slug marker is gone.
			$post = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d', $wpdb->posts, $id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return null;
			}
			if ( null !== $post ) {
				continue;
			}
			$remaining = self::has_residual_data( $id );
			if ( null === $remaining ) {
				return null;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Detect a dangling Divi reference even after a parent disappears.
			$references = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE meta_key IN ('_et_template','_et_header_layout_id','_et_body_layout_id','_et_footer_layout_id') AND meta_value = %s LIMIT 1", $wpdb->postmeta, (string) $id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $references ) ) {
				return null;
			}
			if ( $remaining || $references ) {
				$residuals[] = $id;
			}
		}
		return $residuals;
	}

	/**
	 * End a completed copy or an entirely verified rollback. No cleanup on exit.
	 *
	 * @param bool $committed Whether the copy has a durable revision.
	 * @return bool
	 */
	public static function finish_copy( bool $committed ): bool {
		global $wpdb;
		if ( '' === self::$journal ) {
			return false === self::pending_copy();
		}
		$data = self::pending_copy();
		if ( ! self::owns_copy() || ! is_array( $data ) || array() !== self::rollback_residuals( $data ) ) {
			return false;
		}
		$live = self::read_live_ids();
		if ( null === $live || array_diff( $data['baseline'], $live ) ) {
			return false;
		}
		$added = array_diff( $live, $data['baseline'] );
		if ( $committed ) {
			$state = self::read_state();
			if ( null === $state || empty( $added ) || array_diff( $added, $state['ids'] ) ) {
				return false;
			}
		} elseif ( $added || array() !== self::marked_ids( self::$held ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clear only the exact durable intent owned by this request.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', self::$lock_table, self::JOURNAL_OPTION, self::$journal ) );
		if ( false !== self::pending_copy() ) {
			return false;
		}
		self::$journal = '';
		return true;
	}

	/**
	 * Inspect an interrupted copy without modifying any records.
	 *
	 * @return array|null Report or null if the collection cannot be verified.
	 */
	public static function recovery_report(): ?array {
		$data = self::pending_copy();
		if ( ! is_array( $data ) || ! function_exists( 'et_theme_builder_get_theme_builder_post_id' ) || self::builder_id( true ) !== (int) $data['builder'] ) {
			return null;
		}
		$live   = self::read_live_ids();
		$marked = self::marked_ids( $data['token'] );
		if ( null === $live || null === $marked || array_diff( $data['baseline'], $live ) ) {
			return null;
		}
		$added = array_values( array_diff( $live, $data['baseline'] ) );
		if ( array_diff( $added, $marked ) ) {
			return null;
		}
		if ( $added && ! function_exists( 'et_theme_builder_get_theme_builder_templates' ) ) {
			return null;
		}
		foreach ( $added as $id ) {
			if ( 'et_template' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
				return null;
			}
			wp_cache_delete( $id, 'post_meta' );
		}
		if ( $added ) {
			$templates = et_theme_builder_get_theme_builder_templates( true );
			if ( ! is_array( $templates ) ) {
				return null;
			}
			$verified = array();
			foreach ( $templates as $template ) {
				$id = absint( $template['id'] ?? 0 );
				if ( ! in_array( $id, $added, true ) ) {
					continue;
				}
				foreach ( array( 'header', 'body', 'footer' ) as $area ) {
					if ( ! isset( $template['layouts'][ $area ]['id'] ) ) {
						return null;
					}
					$layout        = absint( $template['layouts'][ $area ]['id'] );
					$expected_type = 'et_' . $area . '_layout';
					$actual_type   = $layout ? get_post_type( $layout ) : false;
					if ( $layout && ( $expected_type !== $actual_type || 'publish' !== get_post_status( $layout ) ) ) {
						return null;
					}
				}
				$verified[] = $id;
			}
			if ( array_diff( $added, $verified ) ) {
				return null;
			}
		}
		$residuals = self::rollback_residuals( $data );
		if ( null === $residuals ) {
			return null;
		}
		return array(
			'rollback_residuals' => $residuals,
			'journal'            => $data,
			'live_additions'     => $added,
			'marked_posts'       => $marked,
		);
	}

	/**
	 * Reconcile a manually reviewed copy in a quiescent site using WP-CLI only.
	 * Preserve every post; a marked layout may already have a valid reference.
	 *
	 * @param string $token Exact token reviewed by the operator.
	 * @return bool
	 */
	public static function recover_copy( string $token ): bool {
		global $wpdb;
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '' !== self::$held || ! function_exists( 'et_theme_builder_get_theme_builder_post_id' ) || 0 !== self::builder_id( false ) ) {
			return false;
		}
		$report = self::recovery_report();
		if ( null === $report || ! empty( $report['rollback_residuals'] ) || ! hash_equals( $report['journal']['token'], $token ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the abandoned reservation against the primary database.
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::LOCK_OPTION ) );
		if ( ! empty( $wpdb->last_error ) || ( null !== $owner && $token !== $owner ) ) {
			return false;
		}
		// Invalidate older views before lifting the journal fence. No live additions means there is nothing new to protect.
		if ( $report['live_additions'] && ! self::record_copy( $report['live_additions'] ) ) {
			return false;
		}
		if ( self::recovery_report() !== $report ) {
			return false;
		}
		$value = wp_json_encode( $report['journal'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clear only the reviewed journal, after publication protection is durable.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::JOURNAL_OPTION, $value ) );
		if ( false !== self::pending_copy() ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Never delete a different writer's reservation.
		$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::LOCK_OPTION, $token ) );
		return false !== $result;
	}

	/**
	 * Refresh collection membership after acquiring the lock.
	 *
	 * @return array Current published collection IDs.
	 */
	public static function live_ids(): array {
		return self::read_live_ids() ?? array();
	}

	/**
	 * Resolve the native builder without converting failed SQL into absence.
	 * The independent existence check catches a zero cached by WP_Query after
	 * a failed lookup. Do not select an alternative builder ourselves.
	 *
	 * @param bool $live Published builder rather than the native auto-draft.
	 * @return int|null Zero only for verified absence; null on uncertainty.
	 */
	public static function builder_id( bool $live ): ?int {
		global $wpdb;
		if ( ! function_exists( 'et_theme_builder_get_theme_builder_post_id' ) ) {
			return null;
		}
		// Read the SQL error immediately, before another query can reset it.
		$native = et_theme_builder_get_theme_builder_post_id( $live, false );
		if ( ! empty( $wpdb->last_error ) || ! ( is_int( $native ) || is_string( $native ) ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', (string) $native ) ) {
			return null;
		}
		$id     = absint( $native );
		$status = $live ? 'publish' : 'auto-draft';
		$type   = defined( 'ET_THEME_BUILDER_THEME_BUILDER_POST_TYPE' ) ? ET_THEME_BUILDER_THEME_BUILDER_POST_TYPE : 'et_theme_builder';
		if ( 0 === $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A cached empty result cannot prove that no native collection exists.
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s AND post_status = %s LIMIT 1', $wpdb->posts, $type, $status ) );
			return empty( $wpdb->last_error ) && null === $existing ? 0 : null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the resolved native builder is still persisted with the expected status.
		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d AND post_type = %s AND post_status = %s', $wpdb->posts, $id, $type, $status ) );
		return empty( $wpdb->last_error ) && absint( $existing ) === $id ? $id : null;
	}

	/**
	 * Read membership for administrative mutation; null must reject the write.
	 *
	 * @return array|null
	 */
	public static function verified_live_ids(): ?array {
		return self::read_live_ids();
	}

	/**
	 * Read membership directly; null is a database failure, not an empty collection.
	 *
	 * @return array|null
	 */
	private static function read_live_ids(): ?array {
		global $wpdb;
		$id = self::builder_id( true );
		if ( null === $id ) {
			return null;
		}
		if ( 0 === $id ) {
			return array();
		}
		wp_cache_delete( $id, 'post_meta' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A failed or cached membership read must not authorize writes.
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE post_id = %d AND meta_key = %s ORDER BY meta_id', $wpdb->postmeta, $id, '_et_template' ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return null;
		}
		foreach ( $rows as $row ) {
			if ( ! ( is_int( $row ) || is_string( $row ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $row ) ) {
				return null;
			}
		}
		return array_values( array_unique( array_map( 'absint', $rows ) ) );
	}

	/**
	 * Return the revision for diagnostic consumers. Write gates use the nullable read.
	 *
	 * @return array
	 */
	public static function state(): array {
		return self::read_state() ?? array(
			'revision' => '0',
			'ids'      => array(),
		);
	}

	/**
	 * Read the plugin-owned revision option from storage, never from an option filter.
	 *
	 * @return array|null Null means unreadable or invalid data.
	 */
	private static function read_state(): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the durable revision and distinguish failed reads from missing rows.
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		if ( null === $raw ) {
			return array(
				'revision' => '0',
				'ids'      => array(),
			);
		}
		if ( ! is_string( $raw ) || ! is_serialized( $raw ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Decode this internal array only; never instantiate classes or emit warnings for corrupt persisted state.
		$state = @unserialize( $raw, array( 'allowed_classes' => false ) );
		if ( ! is_array( $state ) || ! isset( $state['revision'], $state['ids'] ) || ! is_string( $state['revision'] ) || ! preg_match( '/^[a-f0-9]{32}$/D', $state['revision'] ) || ! is_array( $state['ids'] ) || array_filter( $state['ids'], static fn( $id ) => ! is_int( $id ) || $id < 1 ) ) {
			return null;
		}
		return array(
			'revision' => $state['revision'],
			'ids'      => $state['ids'],
		);
	}

	/**
	 * Publish a new generation only after the manager verifies the saved copy.
	 *
	 * @param array $ids New verified template IDs.
	 * @return bool Whether the revision was saved.
	 */
	public static function record_copy( array $ids ): bool {
		$state    = self::read_state();
		$live_ids = self::read_live_ids();
		if ( null === $state || null === $live_ids || empty( $ids ) || array_diff( $ids, $live_ids ) ) {
			return false;
		}
		if ( '' !== self::$journal ) {
			$data = self::pending_copy();
			if ( ! self::owns_copy() || ! is_array( $data ) || array_diff( $data['baseline'], $live_ids ) || array_diff( array_diff( $live_ids, $data['baseline'] ), $ids ) || array_intersect( $ids, $data['baseline'] ) ) {
				return false;
			}
		}
		// Refresh the normal option API cache before updating the existing value.
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$next = array(
			'revision' => str_replace( '-', '', wp_generate_uuid4() ),
			'ids'      => array_values( array_intersect( array_unique( array_merge( $state['ids'], $ids ) ), $live_ids ) ),
		);
		update_option( self::OPTION, $next, false );
		// A write may have committed even if WordPress reported failure.
		return self::read_state() === $next;
	}

	/**
	 * Mark the native save nonce with the manager generation of this exact view.
	 * Native nonce authorization is unchanged; the suffix is removed server-side.
	 * The snapshot check prevents stamping a view loaded during a concurrent copy.
	 */
	public static function stamp_builder_view(): void {
		if ( ! wp_script_is( 'et-theme-builder', 'enqueued' ) || false !== self::pending_copy() ) {
			return;
		}
		$state = self::read_state();
		$live  = self::read_live_ids();
		if ( null === $state || null === $live ) {
			return;
		}
		$ids  = array_values( array_intersect( $state['ids'], $live ) );
		$data = wp_json_encode(
			array(
				'revision' => $state['revision'],
				'ids'      => $ids,
			)
		);
		if ( ! $data ) {
			return;
		}
		$script = '(function(s){var b=window.et_theme_builder_bundle,c=b&&b.config,n=c&&c.nonces,t=c&&c.templates&&c.templates.live,k="et_theme_builder_api_save";if(!n||typeof n[k]!=="string"||n[k].indexOf(".")!==-1||!t)return;var ids=Object.keys(t).map(function(i){return Number(t[i].id);});if(s.ids.every(function(id){return ids.indexOf(id)!==-1;})){n[k]+="."+s.revision;}})(' . $data . ');';
		wp_add_inline_script( 'et-theme-builder', $script, 'before' );
	}

	/**
	 * Test a native save against the manager generation. Untagged clients may
	 * still save, but cannot silently omit a live manager-created template.
	 *
	 * @param string|null $revision Revision suffix, or null for legacy clients.
	 * @param array       $submitted_ids IDs in the native payload.
	 * @param array       $state Current manager generation and protected IDs.
	 * @param array       $live_ids Current live collection IDs.
	 * @return bool
	 */
	public static function allows_save( ?string $revision, array $submitted_ids, array $state, array $live_ids ): bool {
		if ( null !== $revision ) {
			return hash_equals( $state['revision'], $revision );
		}
		return ! array_diff( array_intersect( $state['ids'], $live_ids ), $submitted_ids );
	}

	/**
	 * Guard the native Divi save before its priority-10 callback deletes links.
	 * Both published saves and autosaves use the same endpoint. Divi still owns
	 * its actual save and performs its original nonce and capability validation.
	 */
	public static function guard_native_save(): void {
		// The native nonce is verified below before any lock or state change.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read nonce to verify it.
		$raw = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! preg_match( '/^([a-zA-Z0-9]+)(?:\.(0|[a-f0-9]{32}))?$/D', $raw, $parts ) ) {
			return;
		}
		$nonce = $parts[1];
		if ( ! wp_verify_nonce( $nonce, 'et_theme_builder_api_save' ) || ! current_user_can( 'edit_others_posts' ) || ! function_exists( 'et_pb_is_allowed' ) || ! et_pb_is_allowed( 'theme_builder' ) ) {
			return;
		}
		if ( ! self::acquire() ) {
			self::reject( 'alpmtd_collection_busy', __( 'Theme Builder is being updated. Your changes have not been saved. Please try again after the other operation finishes. If an interrupted copy requires recovery, contact the site administrator.', 'alp-multilingual-templates-for-divi' ) );
			return;
		}
		$state    = self::read_state();
		$live_ids = self::read_live_ids();
		if ( null === $state || null === $live_ids ) {
			self::reject( 'alpmtd_collection_busy', __( 'Theme Builder write ownership could not be verified. Your changes have not been saved. Please contact the site administrator if this persists.', 'alp-multilingual-templates-for-divi' ) );
			return;
		}
		$ids = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only scalar numeric IDs are read below, without modifying the native payload.
		$templates = isset( $_POST['templates'] ) && is_array( $_POST['templates'] ) ? wp_unslash( $_POST['templates'] ) : array();
		foreach ( $templates as $template ) {
			if ( is_array( $template ) && isset( $template['id'] ) && ( is_int( $template['id'] ) || is_string( $template['id'] ) ) && preg_match( '/^[1-9][0-9]*$/D', (string) $template['id'] ) ) {
				$ids[] = absint( $template['id'] );
			}
		}
		if ( ! self::allows_save( $parts[2] ?? null, $ids, $state, $live_ids ) ) {
			self::reject( 'alpmtd_stale_theme_builder', __( 'A language variant was created after this Theme Builder view was opened. Your save was blocked to protect it. Copy any unsaved edits you need to keep, reload Theme Builder and try again.', 'alp-multilingual-templates-for-divi' ) );
			return;
		}
		if ( ! self::owns() ) {
			self::reject( 'alpmtd_collection_busy', __( 'Theme Builder write ownership could not be verified. Your changes have not been saved. Please contact the site administrator if this persists.', 'alp-multilingual-templates-for-divi' ) );
			return;
		}
		// Restore the already verified native nonce for Divi's unmodified authorization.
		$_POST['nonce']    = $nonce;
		$_REQUEST['nonce'] = $nonce;
		// The native callback terminates via wp_send_json_*; the shutdown handler releases the lock.
	}

	/**
	 * Return an error before Divi mutates the collection.
	 *
	 * @param string $code Error identifier.
	 * @param string $message Localized explanation.
	 */
	private static function reject( string $code, string $message ): void {
		wp_send_json_error(
			array(
				'code'    => $code,
				'message' => $message,
				'error'   => $message,
			)
		);
	}
}
