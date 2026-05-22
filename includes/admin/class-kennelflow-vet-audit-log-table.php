<?php
/**
 * Read-only WP_List_Table for KennelFlow Vet EMR audit log (custom table).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class KennelFlow_Vet_Audit_Log_Table
 */
class KennelFlow_Vet_Audit_Log_Table extends WP_List_Table {

	/**
	 * Filter to one patient (pet post ID), or 0 for all.
	 *
	 * @var int
	 */
	protected $pet_post_id = 0;

	/**
	 * Compact layout (meta box): fewer rows, minimal chrome.
	 *
	 * @var bool
	 */
	protected $compact = false;

	/** Nonce URL arg for kfvet_audit_mb_paged links (compact meta box). */
	const QUERY_AUDIT_MB_NONCE = '_kfvet_amb';

	/** Nonce action for audit meta box pagination. */
	const ACTION_AUDIT_MB_PAGED = 'kfvet_audit_metabox_pg';

	/**
	 * Entity type filter (optional).
	 *
	 * @var string
	 */
	protected $entity_type = '';

	/**
	 * Rows per page for queries.
	 *
	 * @var int
	 */
	protected $per_page_limit = 50;

	/**
	 * @param array $args {
	 *     @type int    $pet_post_id  Limit to this pet (0 = all).
	 *     @type bool   $compact      Miniaturized table for meta boxes.
	 *     @type string $entity_type  Filter by entity_type (optional).
	 *     @type int    $per_page     Rows per page (default 50, compact 5).
	 * }
	 */
	public function __construct( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'pet_post_id' => 0,
				'compact'     => false,
				'entity_type' => '',
				'per_page'    => 0,
			)
		);

		$this->pet_post_id = absint( $args['pet_post_id'] );
		$this->compact     = ! empty( $args['compact'] );
		$this->entity_type = sanitize_key( (string) $args['entity_type'] );

		$per_page = absint( $args['per_page'] );
		if ( $per_page < 1 ) {
			$per_page = $this->compact ? 5 : 50;
		}
		$this->per_page_limit = max( 1, min( 100, $per_page ) );

		parent::__construct(
			array(
				'singular' => 'kfvet_audit_entry',
				'plural'   => 'kfvet_audit_entries',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Human-readable action bucket for compliance columns.
	 *
	 * @param string $action Raw action slug.
	 * @return string
	 */
	public static function action_type_label( $action ) {
		$action = sanitize_key( (string) $action );
		$create = array( 'create', 'status_set' );
		$edit   = array( 'update', 'amend', 'status_change', 'finalize' );
		$delete = array( 'delete' );

		if ( in_array( $action, $create, true ) ) {
			return __( 'Created', 'kennelflow-vet' );
		}
		if ( in_array( $action, $edit, true ) ) {
			return __( 'Edited', 'kennelflow-vet' );
		}
		if ( in_array( $action, $delete, true ) ) {
			return __( 'Deleted', 'kennelflow-vet' );
		}

		return sprintf(
			/* translators: %s: technical audit action key (letters, numbers, underscores). */
			__( 'Other (%s)', 'kennelflow-vet' ),
			$action
		);
	}

	/**
	 * Avoid WP_List_Table dependency on a registered screen (meta box / standalone page).
	 *
	 * @return array{0: array<string, string>, 1: string[], 2: array<string, array<int, mixed>>, 3: string}
	 */
	protected function get_column_info() {
		if ( isset( $this->_column_headers ) && is_array( $this->_column_headers ) && 4 === count( $this->_column_headers ) ) {
			return $this->_column_headers;
		}
		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
			'datetime',
		);
		return $this->_column_headers;
	}

	/**
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'datetime'       => __( 'Date/Time', 'kennelflow-vet' ),
			'user'           => __( 'User (Staff Member)', 'kennelflow-vet' ),
			'patient_id'     => __( 'Patient ID', 'kennelflow-vet' ),
			'action_type'    => __( 'Action Type', 'kennelflow-vet' ),
			'previous_value' => __( 'Previous Value', 'kennelflow-vet' ),
		);
	}

	/**
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_sortable_columns() {
		return array();
	}

	/**
	 * Read-only: no bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions() {
		return array();
	}

	/**
	 * Read-only: no row actions (no Edit/Delete links).
	 *
	 * @param array<string,mixed> $item          Row.
	 * @param string              $column_name   Column.
	 * @param string              $primary       Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		unset( $item, $column_name, $primary );
		return '';
	}

	/**
	 * @return void
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only paging/filter args.
		if ( $this->compact ) {
			$paged = isset( $_GET['kfvet_audit_mb_paged'] ) ? absint( wp_unslash( $_GET['kfvet_audit_mb_paged'] ) ) : 1;
		} else {
			$paged = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $paged < 1 ) {
			$paged = 1;
		}

		$data = KennelFlow_Vet_EMR_Audit::query_entries(
			array(
				'entity_type' => $this->entity_type,
				'pet_post_id' => $this->pet_post_id,
				'per_page'    => $this->per_page_limit,
				'paged'       => $paged,
			)
		);

		$this->items = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
		$total       = isset( $data['total'] ) ? (int) $data['total'] : 0;

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $this->per_page_limit,
				'total_pages' => $this->per_page_limit > 0 ? (int) ceil( $total / $this->per_page_limit ) : 1,
			)
		);
	}

	/**
	 * @param array<string,mixed> $item Row.
	 * @return string
	 */
	protected function column_datetime( $item ) {
		$gmt = isset( $item['created_gmt'] ) ? (string) $item['created_gmt'] : '';
		if ( '' === $gmt ) {
			return '—';
		}
		$ts = strtotime( $gmt . ' UTC' );
		if ( false === $ts ) {
			return esc_html( $gmt );
		}
		return esc_html(
			wp_date(
				get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
				$ts
			)
		);
	}

	/**
	 * @param array<string,mixed> $item Row.
	 * @return string
	 */
	protected function column_user( $item ) {
		$uid = isset( $item['user_id'] ) ? absint( $item['user_id'] ) : 0;
		if ( $uid < 1 ) {
			return '—';
		}
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return '—';
		}
		return esc_html( $u->display_name ? $u->display_name : $u->user_login );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 * @return string
	 */
	protected function column_patient_id( $item ) {
		$pid = isset( $item['pet_post_id'] ) ? absint( $item['pet_post_id'] ) : 0;
		if ( $pid < 1 ) {
			return '—';
		}
		return esc_html( (string) $pid );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 * @return string
	 */
	protected function column_action_type( $item ) {
		$action = isset( $item['action'] ) ? (string) $item['action'] : '';
		$etype  = isset( $item['entity_type'] ) ? (string) $item['entity_type'] : '';
		$label  = self::action_type_label( $action );
		$line   = $etype ? sprintf( '%s · %s', $etype, $label ) : $label;
		return esc_html( $line );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 * @return string
	 */
	protected function column_previous_value( $item ) {
		$action = isset( $item['action'] ) ? sanitize_key( (string) $item['action'] ) : '';
		if ( in_array( $action, array( 'create', 'status_set' ), true ) ) {
			return '<span class="kfvet-audit-log-na">—</span>';
		}
		$raw = isset( $item['old_value'] ) ? (string) $item['old_value'] : '';
		return '<pre class="kfvet-audit-log-cell">' . esc_html( self::clip_cell( $raw ) ) . '</pre>';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 * @param string              $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		unset( $item, $column_name );
		return '';
	}

	/**
	 * @param string $text Long JSON/text.
	 * @return string
	 */
	protected static function clip_cell( $text ) {
		$text = (string) $text;
		if ( strlen( $text ) > 4000 ) {
			return substr( $text, 0, 4000 ) . '…';
		}
		return $text;
	}

	/**
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No audit rows found.', 'kennelflow-vet' );
	}

	/**
	 * Primary column for list table accessibility.
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'datetime';
	}

	/**
	 * Meta box callback: read-only mini table for one pet.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_meta_box( $post ) {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_VIEW_AUDIT_LOG ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to view the audit trail.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		$pid = isset( $post->ID ) ? absint( $post->ID ) : 0;
		if ( $pid < 1 ) {
			return;
		}

		echo '<p class="description">' . esc_html__( 'Append-only history of medical record changes for this patient (read-only).', 'kennelflow-vet' ) . '</p>';
		echo '<div class="kfvet-audit-trail-metabox">';
		$table = new self(
			array(
				'pet_post_id' => $pid,
				'compact'     => true,
				'per_page'    => 5,
			)
		);
		$table->prepare_items();
		$table->display();
		echo '</div>';
	}

	/**
	 * Pagination links for compact meta box (uses kfvet_audit_mb_paged).
	 *
	 * @param string $which Top or bottom nav.
	 * @return void
	 */
	protected function pagination( $which ) {
		if ( ! $this->compact ) {
			parent::pagination( $which );
			return;
		}
		if ( 'bottom' !== $which ) {
			return;
		}
		$args = $this->_pagination_args;
		if ( empty( $args['total_pages'] ) || $args['total_pages'] <= 1 ) {
			return;
		}
		$mb_nonce = wp_create_nonce( self::ACTION_AUDIT_MB_PAGED );
		$paged    = 1;
		$nonce_g  = filter_input( INPUT_GET, self::QUERY_AUDIT_MB_NONCE, FILTER_UNSAFE_RAW );
		if ( is_string( $nonce_g ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce_g ) ), self::ACTION_AUDIT_MB_PAGED ) ) {
			$page_num = filter_input( INPUT_GET, 'kfvet_audit_mb_paged', FILTER_VALIDATE_INT );
			if ( is_int( $page_num ) && $page_num >= 1 ) {
				$paged = min( max( 1, $page_num ), max( 1, (int) $args['total_pages'] ) );
			}
		}
		$post_id = filter_input( INPUT_GET, 'post', FILTER_VALIDATE_INT );
		$post_id = ( is_int( $post_id ) && $post_id > 0 ) ? $post_id : 0;
		$base    = add_query_arg(
			array(
				'post'                     => $post_id,
				'action'                   => 'edit',
				self::QUERY_AUDIT_MB_NONCE => $mb_nonce,
				'kfvet_audit_mb_paged'     => '%#%',
			),
			admin_url( 'post.php' )
		);
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => $base,
					'format'    => '',
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
					'total'     => (int) $args['total_pages'],
					'current'   => $paged,
				)
			)
		);
		echo '</div></div>';
	}
}
