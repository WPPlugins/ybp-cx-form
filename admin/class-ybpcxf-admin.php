<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Admin {
	const NONCE_ACTION      = 'ybpcxf_save_form';
	const NONCE_NAME        = 'ybpcxf_form_nonce';
	const FORM_ORDER_OPTION = 'ybpcxf_form_order';

	private static $redirect_after_trash = false;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'load-edit.php', array( __CLASS__, 'redirect_legacy_form_list' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_action( 'wp_ajax_ybpcxf_reorder_forms', array( __CLASS__, 'ajax_reorder_forms' ) );
		add_action( 'wp_ajax_ybpcxf_trash_form', array( __CLASS__, 'ajax_trash_form' ) );
		add_action( 'wp_ajax_ybpcxf_restore_forms', array( __CLASS__, 'ajax_restore_forms' ) );
		add_action( 'wp_ajax_ybpcxf_delete_forms_permanently', array( __CLASS__, 'ajax_delete_forms_permanently' ) );
		add_action( 'wp_ajax_ybpcxf_empty_trash', array( __CLASS__, 'ajax_empty_trash' ) );
		add_action( 'admin_post_ybpcxf_trash_form', array( __CLASS__, 'trash_form_action' ) );
		add_action( 'admin_post_ybpcxf_restore_form', array( __CLASS__, 'restore_form_action' ) );
		add_action( 'admin_post_ybpcxf_delete_form_permanently', array( __CLASS__, 'delete_form_permanently_action' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_form_trashed' ) );
		add_filter( 'redirect_post_location', array( __CLASS__, 'redirect_after_trash' ), 10, 2 );
		add_filter( 'wp_redirect', array( __CLASS__, 'redirect_wp_location' ), 10, 2 );
		add_action( 'add_meta_boxes_ybpcxf_form', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'edit_form_top', array( __CLASS__, 'render_form_editor_navigation' ) );
		add_action( 'save_post_ybpcxf_form', array( __CLASS__, 'save_form' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'manage_ybpcxf_form_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_ybpcxf_form_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_ybpcxf_duplicate_form', array( __CLASS__, 'duplicate_form' ) );
		add_action( 'admin_post_ybpcxf_save_library_field', array( __CLASS__, 'save_library_field' ) );
		add_action( 'admin_post_ybpcxf_delete_library_field', array( __CLASS__, 'delete_library_field' ) );
		add_action( 'admin_post_ybpcxf_save_mail_defaults', array( __CLASS__, 'save_mail_defaults' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	public static function register_menu() {
		$capability      = 'edit_posts';
		$settings_capability = 'manage_options';
		$show_top_level = (bool) apply_filters( 'ybpcxf_show_top_level_menu', true );

		if ( $show_top_level ) {
			add_menu_page(
				__( 'Contact X Form', 'ybp-cx-form' ),
				__( 'Contact X Form', 'ybp-cx-form' ),
				$capability,
				'ybpcxf-dashboard',
				array( __CLASS__, 'render_dashboard' ),
				'dashicons-feedback',
				26
			);
		} else {
			// Keep the Form dashboard route available when another Contact X plugin owns the top-level menu.
			add_submenu_page(
				null,
				__( 'Contact X Form', 'ybp-cx-form' ),
				__( 'Contact X Form', 'ybp-cx-form' ),
				$capability,
				'ybpcxf-dashboard',
				array( __CLASS__, 'render_dashboard' )
			);
		}

		// These pages are intentionally hidden from the WordPress sidebar.
		// Contact X Form uses its dashboard as the single in-app navigation hub.
		add_submenu_page(
			null,
			__( 'Field Library', 'ybp-cx-form' ),
			__( 'Field Library', 'ybp-cx-form' ),
			$settings_capability,
			'ybpcxf-field-library',
			array( __CLASS__, 'render_field_library' )
		);
		add_submenu_page(
			null,
			__( 'Mail defaults', 'ybp-cx-form' ),
			__( 'Mail Settings', 'ybp-cx-form' ),
			$settings_capability,
			'ybpcxf-mail-settings',
			array( __CLASS__, 'render_mail_defaults' )
		);
	}

	public static function redirect_legacy_form_list() {
		$screen = get_current_screen();
		if ( $screen && 'ybpcxf_form' === $screen->post_type ) {
			wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-dashboard' ) );
			exit;
		}
	}

	public static function parent_file( $parent_file ) {
		$screen = get_current_screen();
		if ( $screen && ( 'ybpcxf_form' === $screen->post_type || false !== strpos( (string) $screen->id, 'ybpcxf-' ) ) ) {
			return (string) apply_filters( 'ybpcxf_admin_parent_file', 'ybpcxf-dashboard', $screen );
		}
		return $parent_file;
	}

	public static function render_dashboard() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ybp-cx-form' ) );
		}

		$view       = isset( $_GET['ybpcxf_view'] ) ? sanitize_key( wp_unslash( $_GET['ybpcxf_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard view selector.
		$is_trash   = 'trash' === $view;
		$trash_count = wp_count_posts( 'ybpcxf_form' );
		$trash_count = isset( $trash_count->trash ) ? absint( $trash_count->trash ) : 0;

		if ( $is_trash ) {
			$forms = get_posts(
				array(
					'post_type'      => 'ybpcxf_form',
					'post_status'    => 'trash',
					'posts_per_page' => -1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
				)
			);
			$forms = array_values(
				array_filter(
					$forms,
					static function ( $form_post ) {
						return $form_post instanceof WP_Post && current_user_can( 'delete_post', $form_post->ID );
					}
				)
			);
		} else {
			$forms = self::get_ordered_forms();
		}
		?>
		<div class="wrap ybpcxf-dashboard-wrap">
			<div class="ybpcxf-dashboard-header">
				<div>
					<h1><?php esc_html_e( 'Contact X Form', 'ybp-cx-form' ); ?></h1>
					<p class="description"><?php esc_html_e( 'Create and manage forms from this dashboard.', 'ybp-cx-form' ); ?></p>
				</div>
			</div>

			<?php if ( ! $is_trash ) : ?>
			<section class="ybpcxf-dashboard-section">
				<h2><?php esc_html_e( 'Common settings', 'ybp-cx-form' ); ?></h2>
				<div class="ybpcxf-dashboard-grid ybpcxf-settings-grid">
					<a class="ybpcxf-form-card ybpcxf-settings-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-field-library' ) ); ?>">
						<span class="dashicons dashicons-editor-table" aria-hidden="true"></span>
						<strong><?php esc_html_e( 'Field Library', 'ybp-cx-form' ); ?></strong>
						<span><?php esc_html_e( 'Add, edit, and manage reusable fields.', 'ybp-cx-form' ); ?></span>
					</a>
					<a class="ybpcxf-form-card ybpcxf-settings-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-mail-settings' ) ); ?>">
						<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
						<strong><?php esc_html_e( 'Mail Settings', 'ybp-cx-form' ); ?></strong>
						<span><?php esc_html_e( 'Set the default administrator and sender addresses.', 'ybp-cx-form' ); ?></span>
					</a>
				</div>
			</section>
			<?php endif; ?>

			<section class="ybpcxf-dashboard-section ybpcxf-management-section">
				<h2><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></h2>
				<div class="ybpcxf-management-grid">
					<?php if ( $is_trash ) : ?>
						<a class="ybpcxf-management-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>">
							<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
							<strong><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></strong>
							<span><?php esc_html_e( 'Create, edit, and manage forms.', 'ybp-cx-form' ); ?></span>
						</a>
					<?php else : ?>
						<a class="ybpcxf-management-card" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=ybpcxf_form' ) ); ?>">
							<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
							<strong><?php esc_html_e( 'Create a new form', 'ybp-cx-form' ); ?></strong>
							<span><?php esc_html_e( 'Start blank or choose a template.', 'ybp-cx-form' ); ?></span>
						</a>
					<?php endif; ?>
					<?php if ( ! $is_trash ) : ?>
						<div class="ybpcxf-management-spacer" aria-hidden="true"></div>
						<a class="ybpcxf-management-card ybpcxf-trash-drop" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard&ybpcxf_view=trash' ) ); ?>" data-trash-count="<?php echo esc_attr( $trash_count ); ?>">
							<span class="dashicons dashicons-trash" aria-hidden="true"></span>
							<?php /* translators: %d: Number of forms in the Trash. */ ?>
							<strong><?php printf( esc_html__( 'Trash (%d)', 'ybp-cx-form' ), absint( $trash_count ) ); ?></strong>
							<span><?php esc_html_e( 'Restore forms or delete them permanently.', 'ybp-cx-form' ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</section>

			<section class="ybpcxf-dashboard-section">
				<div class="ybpcxf-section-heading">
					<h2><?php echo esc_html( $is_trash ? __( 'Trash', 'ybp-cx-form' ) : __( 'Forms', 'ybp-cx-form' ) ); ?></h2>
					<?php if ( ! $is_trash && count( $forms ) > 1 ) : ?><span class="description"><?php esc_html_e( 'Drag cards to arrange them in the order you prefer.', 'ybp-cx-form' ); ?></span><?php endif; ?>
				</div>

				<?php if ( $is_trash ) : ?>
					<div class="ybpcxf-trash-selection-toolbar" hidden aria-live="polite">
						<strong class="ybpcxf-trash-selection-count"><?php esc_html_e( '0 selected', 'ybp-cx-form' ); ?></strong>
						<div class="ybpcxf-trash-selection-actions">
							<button type="button" class="button button-primary ybpcxf-bulk-restore"><?php esc_html_e( 'Restore selected', 'ybp-cx-form' ); ?></button>
							<button type="button" class="button ybpcxf-bulk-delete"><?php esc_html_e( 'Delete selected permanently', 'ybp-cx-form' ); ?></button>
							<button type="button" class="button-link ybpcxf-clear-trash-selection"><?php esc_html_e( 'Clear selection', 'ybp-cx-form' ); ?></button>
						</div>
					</div>
				<?php endif; ?>

				<div class="ybpcxf-dashboard-grid ybpcxf-forms-grid<?php echo $is_trash ? ' ybpcxf-trash-grid' : ''; ?>" data-view="<?php echo esc_attr( $is_trash ? 'trash' : 'active' ); ?>">
				<?php if ( $is_trash && ! empty( $forms ) ) : ?>
					<button type="button" class="ybpcxf-form-card ybpcxf-empty-trash-card">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
						<strong><?php esc_html_e( 'Empty Trash', 'ybp-cx-form' ); ?></strong>
						<span><?php esc_html_e( 'Permanently delete every form currently in the Trash.', 'ybp-cx-form' ); ?></span>
					</button>
				<?php endif; ?>
				<?php if ( empty( $forms ) ) : ?>
					<div class="ybpcxf-empty-card">
						<strong><?php echo esc_html( $is_trash ? __( 'Trash is empty.', 'ybp-cx-form' ) : __( 'No forms yet.', 'ybp-cx-form' ) ); ?></strong>
						<?php if ( ! $is_trash ) : ?><span><?php esc_html_e( 'Create your first form from Form management above.', 'ybp-cx-form' ); ?></span><?php endif; ?>
					</div>
				<?php endif; ?>

				<?php $trash_card_index = 0; ?>
				<?php foreach ( $forms as $post ) : ?>
					<?php
					if ( ! current_user_can( 'edit_post', $post->ID ) ) {
						continue;
					}
					$form         = new YBPCXF_Form( $post->ID );
					$settings     = $form->get_settings();
					$dedicated    = ! empty( $settings['dedicated_page'] );
					$status_object = get_post_status_object( $post->post_status );
					$status_label  = $status_object ? $status_object->label : $post->post_status;
					$edit_url      = get_edit_post_link( $post->ID, 'raw' );
					$duplicate_url = wp_nonce_url(
						admin_url( 'admin.php?action=ybpcxf_duplicate_form&post=' . absint( $post->ID ) ),
						'ybpcxf_duplicate_form'
					);
					$trash_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=ybpcxf_trash_form&post=' . absint( $post->ID ) ),
						'ybpcxf_trash_form'
					);
					$restore_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=ybpcxf_restore_form&post=' . absint( $post->ID ) ),
						'ybpcxf_restore_form'
					);
					$delete_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=ybpcxf_delete_form_permanently&post=' . absint( $post->ID ) ),
						'ybpcxf_delete_form_permanently'
					);
					$shortcode         = '[ybpcxf_form id="' . absint( $post->ID ) . '"]';
					$title             = '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'ybp-cx-form' );
					$public_page_ready = $dedicated && 'publish' === $post->post_status;
					?>
					<article class="ybpcxf-form-card<?php echo $is_trash ? ' ybpcxf-trash-card' : ' ybpcxf-sortable-card'; ?>" data-form-id="<?php echo esc_attr( $post->ID ); ?>"<?php if ( $is_trash ) : ?> data-trash-index="<?php echo esc_attr( $trash_card_index++ ); ?>" tabindex="0"<?php endif; ?>>
						<div class="ybpcxf-form-card-head">
							<h2 title="<?php echo esc_attr( $title ); ?>"><?php if ( $is_trash ) : ?><span class="ybpcxf-card-title-text"><?php echo esc_html( $title ); ?></span><?php else : ?><a href="<?php echo esc_url( $edit_url ); ?>" title="<?php echo esc_attr( $title ); ?>"><?php echo esc_html( $title ); ?></a><?php endif; ?></h2>
							<?php if ( ! $is_trash ) : ?><span class="ybpcxf-card-drag-hint dashicons dashicons-move" aria-hidden="true" title="<?php esc_attr_e( 'Drag to reorder', 'ybp-cx-form' ); ?>"></span><?php endif; ?>
							<span class="ybpcxf-status ybpcxf-status-<?php echo esc_attr( sanitize_html_class( $post->post_status ) ); ?>"><?php echo esc_html( $status_label ); ?></span>
						</div>

						<?php if ( ! $is_trash ) : ?>
							<div class="ybpcxf-form-card-meta">
								<div><span class="ybpcxf-meta-label"><?php esc_html_e( 'Use', 'ybp-cx-form' ); ?></span><strong><?php echo esc_html( $dedicated ? __( 'Form page + shortcode', 'ybp-cx-form' ) : __( 'Shortcode', 'ybp-cx-form' ) ); ?></strong></div>
								<?php if ( $dedicated ) : ?><?php $display_slug = $post->post_name ? '/' . $post->post_name . '/' : '—'; ?><div><span class="ybpcxf-meta-label"><?php esc_html_e( 'Slug', 'ybp-cx-form' ); ?></span><strong class="ybpcxf-card-slug" title="<?php echo esc_attr( $display_slug ); ?>"><?php echo esc_html( $display_slug ); ?></strong></div><?php endif; ?>
							</div>
							<div class="ybpcxf-card-shortcode"><code><?php echo esc_html( $shortcode ); ?></code><button type="button" class="button-link ybpcxf-copy-shortcode" data-shortcode="<?php echo esc_attr( $shortcode ); ?>" data-copied-label="<?php esc_attr_e( 'Copied', 'ybp-cx-form' ); ?>"><?php esc_html_e( 'Copy', 'ybp-cx-form' ); ?></button></div>
							<div class="ybpcxf-form-card-actions">
								<a class="button button-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'ybp-cx-form' ); ?></a>
								<a class="button" href="<?php echo esc_url( $duplicate_url ); ?>"><?php esc_html_e( 'Duplicate', 'ybp-cx-form' ); ?></a>
								<?php if ( $public_page_ready ) : ?><a class="button" href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'ybp-cx-form' ); ?></a><?php endif; ?>
							</div>
							<div class="ybpcxf-form-card-footer"><a class="submitdelete ybpcxf-trash-link" href="<?php echo esc_url( $trash_url ); ?>"><?php esc_html_e( 'Move to Trash', 'ybp-cx-form' ); ?></a></div>
						<?php else : ?>
							<p class="description ybpcxf-trash-card-description"><?php esc_html_e( 'This form is in the Trash.', 'ybp-cx-form' ); ?></p>
							<div class="ybpcxf-form-card-actions">
								<a class="button button-primary" href="<?php echo esc_url( $restore_url ); ?>"><?php esc_html_e( 'Restore', 'ybp-cx-form' ); ?></a>
								<a class="button ybpcxf-delete-permanently" href="<?php echo esc_url( $delete_url ); ?>"><?php esc_html_e( 'Delete permanently', 'ybp-cx-form' ); ?></a>
							</div>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
				</div>
			</section>

			<?php if ( $is_trash ) : ?>
				<div class="ybpcxf-delete-dialog-backdrop" hidden>
					<div class="ybpcxf-delete-dialog" role="dialog" aria-modal="true" aria-labelledby="ybpcxf-delete-dialog-title" aria-describedby="ybpcxf-delete-dialog-description">
						<h2 id="ybpcxf-delete-dialog-title"><?php esc_html_e( 'Really delete permanently?', 'ybp-cx-form' ); ?></h2>
						<p id="ybpcxf-delete-dialog-description"><?php esc_html_e( 'This action cannot be undone. Deleted forms cannot be restored.', 'ybp-cx-form' ); ?></p>
						<p class="ybpcxf-delete-dialog-regret"><strong><?php esc_html_e( '...You really will not regret this, right?', 'ybp-cx-form' ); ?></strong></p>
						<p class="ybpcxf-delete-dialog-detail"></p>
						<p class="ybpcxf-delete-dialog-joke" hidden></p>
						<div class="ybpcxf-delete-dialog-actions">
							<button type="button" class="button ybpcxf-delete-dialog-cancel"><?php esc_html_e( 'Cancel', 'ybp-cx-form' ); ?></button>
							<button type="button" class="button ybpcxf-delete-dialog-confirm"><?php esc_html_e( 'Delete permanently', 'ybp-cx-form' ); ?></button>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}


	private static function get_ordered_forms() {
		$posts = get_posts(
			array(
				'post_type'      => 'ybpcxf_form',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		if ( empty( $posts ) ) {
			return array();
		}

		$posts_by_id = array();
		$current_ids = array();
		foreach ( $posts as $post ) {
			$posts_by_id[ $post->ID ] = $post;
			$current_ids[]             = absint( $post->ID );
		}

		$stored = get_option( self::FORM_ORDER_OPTION, null );
		if ( ! is_array( $stored ) ) {
			update_option( self::FORM_ORDER_OPTION, $current_ids, false );
			return $posts;
		}

		$order = array();
		foreach ( array_map( 'absint', $stored ) as $post_id ) {
			if ( $post_id && isset( $posts_by_id[ $post_id ] ) && ! in_array( $post_id, $order, true ) ) {
				$order[] = $post_id;
			}
		}
		foreach ( $current_ids as $post_id ) {
			if ( ! in_array( $post_id, $order, true ) ) {
				$order[] = $post_id;
			}
		}
		if ( $order !== array_values( array_map( 'absint', $stored ) ) ) {
			update_option( self::FORM_ORDER_OPTION, $order, false );
		}

		$ordered_posts = array();
		foreach ( $order as $post_id ) {
			if ( isset( $posts_by_id[ $post_id ] ) ) {
				$ordered_posts[] = $posts_by_id[ $post_id ];
			}
		}
		return $ordered_posts;
	}

	private static function append_to_form_order( $post_ids ) {
		$post_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) ) );
		if ( empty( $post_ids ) ) {
			return;
		}
		$order = get_option( self::FORM_ORDER_OPTION, array() );
		$order = is_array( $order ) ? array_values( array_filter( array_map( 'absint', $order ) ) ) : array();
		foreach ( $post_ids as $post_id ) {
			if ( ! in_array( $post_id, $order, true ) ) {
				$order[] = $post_id;
			}
		}
		update_option( self::FORM_ORDER_OPTION, $order, false );
	}

	private static function remove_from_form_order( $post_id ) {
		$post_id = absint( $post_id );
		$order   = get_option( self::FORM_ORDER_OPTION, array() );
		if ( ! is_array( $order ) || ! $post_id ) {
			return;
		}
		$order = array_values(
			array_filter(
				array_map( 'absint', $order ),
				static function ( $id ) use ( $post_id ) {
					return $id && $id !== $post_id;
				}
			)
		);
		update_option( self::FORM_ORDER_OPTION, $order, false );
	}

	public static function ajax_reorder_forms() {
		check_ajax_referer( 'ybpcxf_dashboard', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to reorder forms.', 'ybp-cx-form' ) ), 403 );
		}
		$order = isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? array_map( 'absint', wp_unslash( $_POST['order'] ) ) : array();
		$order = array_values( array_unique( array_filter( $order ) ) );
		$valid = array();
		foreach ( $order as $post_id ) {
			if ( 'ybpcxf_form' === get_post_type( $post_id ) && 'trash' !== get_post_status( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
				$valid[] = $post_id;
			}
		}
		update_option( self::FORM_ORDER_OPTION, $valid, false );
		wp_send_json_success();
	}

	public static function ajax_trash_form() {
		check_ajax_referer( 'ybpcxf_dashboard', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || 'ybpcxf_form' !== get_post_type( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to move this form to the Trash.', 'ybp-cx-form' ) ), 403 );
		}
		if ( ! wp_trash_post( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The form could not be moved to the Trash.', 'ybp-cx-form' ) ), 500 );
		}
		$count = wp_count_posts( 'ybpcxf_form' );
		wp_send_json_success( array( 'trashCount' => isset( $count->trash ) ? absint( $count->trash ) : 0 ) );
	}

	public static function ajax_restore_forms() {
		check_ajax_referer( 'ybpcxf_dashboard', 'nonce' );
		$post_ids = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) : array();
		$post_ids = array_values( array_unique( array_filter( $post_ids ) ) );
		$restored = array();
		foreach ( $post_ids as $post_id ) {
			if ( 'ybpcxf_form' !== get_post_type( $post_id ) || 'trash' !== get_post_status( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
				continue;
			}
			if ( wp_untrash_post( $post_id ) ) {
				$restored[] = $post_id;
			}
		}
		if ( empty( $restored ) ) {
			wp_send_json_error( array( 'message' => __( 'No forms could be restored.', 'ybp-cx-form' ) ), 400 );
		}
		self::append_to_form_order( $restored );
		$count = wp_count_posts( 'ybpcxf_form' );
		wp_send_json_success( array( 'restored' => count( $restored ), 'trashCount' => isset( $count->trash ) ? absint( $count->trash ) : 0 ) );
	}

	public static function ajax_delete_forms_permanently() {
		check_ajax_referer( 'ybpcxf_dashboard', 'nonce' );
		$post_ids = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) : array();
		$post_ids = array_values( array_unique( array_filter( $post_ids ) ) );
		$deleted  = 0;
		foreach ( $post_ids as $post_id ) {
			if ( 'ybpcxf_form' !== get_post_type( $post_id ) || 'trash' !== get_post_status( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
				continue;
			}
			if ( wp_delete_post( $post_id, true ) ) {
				self::remove_from_form_order( $post_id );
				$deleted++;
			}
		}
		if ( ! $deleted ) {
			wp_send_json_error( array( 'message' => __( 'No forms could be deleted.', 'ybp-cx-form' ) ), 400 );
		}
		$count = wp_count_posts( 'ybpcxf_form' );
		wp_send_json_success( array( 'deleted' => $deleted, 'trashCount' => isset( $count->trash ) ? absint( $count->trash ) : 0 ) );
	}

	public static function ajax_empty_trash() {
		check_ajax_referer( 'ybpcxf_dashboard', 'nonce' );
		$post_ids = get_posts(
			array(
				'post_type'      => 'ybpcxf_form',
				'post_status'    => 'trash',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$deleted = 0;
		foreach ( array_map( 'absint', $post_ids ) as $post_id ) {
			if ( ! current_user_can( 'delete_post', $post_id ) ) {
				continue;
			}
			if ( wp_delete_post( $post_id, true ) ) {
				self::remove_from_form_order( $post_id );
				$deleted++;
			}
		}
		$count = wp_count_posts( 'ybpcxf_form' );
		wp_send_json_success( array( 'deleted' => $deleted, 'trashCount' => isset( $count->trash ) ? absint( $count->trash ) : 0 ) );
	}

	public static function trash_form_action() {
		check_admin_referer( 'ybpcxf_trash_form' );
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( ! $post_id || 'ybpcxf_form' !== get_post_type( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to move this form to the Trash.', 'ybp-cx-form' ) );
		}
		wp_trash_post( $post_id );
		wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-dashboard' ) );
		exit;
	}

	public static function restore_form_action() {
		check_admin_referer( 'ybpcxf_restore_form' );
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( ! $post_id || 'ybpcxf_form' !== get_post_type( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to restore this form.', 'ybp-cx-form' ) );
		}
		if ( wp_untrash_post( $post_id ) ) {
			self::append_to_form_order( array( $post_id ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-dashboard&ybpcxf_view=trash' ) );
		exit;
	}

	public static function delete_form_permanently_action() {
		check_admin_referer( 'ybpcxf_delete_form_permanently' );
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( ! $post_id || 'ybpcxf_form' !== get_post_type( $post_id ) || 'trash' !== get_post_status( $post_id ) || ! current_user_can( 'delete_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to delete this form.', 'ybp-cx-form' ) );
		}
		wp_delete_post( $post_id, true );
		self::remove_from_form_order( $post_id );
		wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-dashboard&ybpcxf_view=trash' ) );
		exit;
	}

	public static function on_form_trashed( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || 'ybpcxf_form' !== get_post_type( $post_id ) ) {
			return;
		}
		self::remove_from_form_order( $post_id );
		self::$redirect_after_trash = true;
	}

	public static function redirect_after_trash( $location, $post_id ) {
		if ( self::$redirect_after_trash && 'ybpcxf_form' === get_post_type( $post_id ) ) {
			self::$redirect_after_trash = false;
			return admin_url( 'admin.php?page=ybpcxf-dashboard' );
		}
		return $location;
	}

	public static function redirect_wp_location( $location, $status ) {
		unset( $status );
		if ( self::$redirect_after_trash ) {
			self::$redirect_after_trash = false;
			return admin_url( 'admin.php?page=ybpcxf-dashboard' );
		}
		return $location;
	}


	public static function render_field_library() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ybp-cx-form' ) );
		}

		$action   = isset( $_GET['library_action'] ) ? sanitize_key( wp_unslash( $_GET['library_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$field_id = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing  = in_array( $action, array( 'new', 'edit' ), true );
		$items    = YBPCXF_Field_Library::get_all();
		$types    = YBPCXF_Field_Types::get_all();
		$email    = YBPCXF_Form::get_standard_field_definitions();
		$email    = isset( $email['email'] ) && is_array( $email['email'] ) ? $email['email'] : array();

		if ( $editing ) {
			$is_email = 'email' === $field_id;
			$field    = array();
			if ( 'edit' === $action ) {
				$field = $is_email ? $email : ( $items[ $field_id ] ?? array() );
				if ( ! $field ) {
					wp_die( esc_html__( 'The field could not be found.', 'ybp-cx-form' ) );
				}
			}
			$is_standard = $is_email || ( $field_id && YBPCXF_Field_Library::is_standard( $field_id ) );
			$usage       = $is_email ? self::all_form_ids() : ( $field_id ? YBPCXF_Field_Library::usage_forms( $field_id ) : array() );
			$field       = wp_parse_args(
				$field,
				array(
					'label'          => '',
					'type'           => 'text',
					'placeholder'    => '',
					'description'    => '',
					'choices'        => '',
					'width'          => '100',
					'label_position' => 'top',
					'required'       => 0,
				)
			);
			?>
			<div class="wrap ybpcxf-library-wrap ybpcxf-app-page">
				<nav class="ybpcxf-app-nav" aria-label="<?php esc_attr_e( 'Navigation', 'ybp-cx-form' ); ?>">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>"><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></a><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span><a href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-field-library' ) ); ?>"><?php esc_html_e( 'Field Library', 'ybp-cx-form' ); ?></a>
				</nav>
				<div class="ybpcxf-app-heading ybpcxf-app-heading-with-actions"><div class="ybpcxf-app-heading-copy"><span class="ybpcxf-app-kicker"><?php esc_html_e( 'Field Library', 'ybp-cx-form' ); ?></span><h1><?php echo esc_html( 'new' === $action ? __( 'Add Field', 'ybp-cx-form' ) : __( 'Edit Field', 'ybp-cx-form' ) ); ?></h1></div><div class="ybpcxf-heading-action-cards"><a class="ybpcxf-heading-action-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-field-library' ) ); ?>"><span class="dashicons dashicons-editor-table" aria-hidden="true"></span><strong><?php esc_html_e( 'Field Library', 'ybp-cx-form' ); ?></strong></a><a class="ybpcxf-heading-action-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><strong><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></strong></a></div></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ybpcxf-library-editor">
					<input type="hidden" name="action" value="ybpcxf_save_library_field">
					<input type="hidden" name="field_id" value="<?php echo esc_attr( $field_id ); ?>">
					<input type="hidden" name="is_email" value="<?php echo $is_email ? '1' : '0'; ?>">
					<?php wp_nonce_field( 'ybpcxf_save_library_field', 'ybpcxf_library_nonce' ); ?>
					<table class="form-table" role="presentation">
						<tr><th scope="row"><label for="ybpcxf-library-label"><?php esc_html_e( 'Field name', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-library-label" class="regular-text" type="text" name="field[label]" value="<?php echo esc_attr( $field['label'] ); ?>" required></td></tr>
						<tr><th scope="row"><label for="ybpcxf-library-type"><?php esc_html_e( 'Field type', 'ybp-cx-form' ); ?></label></th><td>
							<?php if ( $is_standard || $usage ) : ?>
								<strong><?php echo esc_html( $types[ $field['type'] ]['label'] ?? $field['type'] ); ?></strong><input type="hidden" name="field[type]" value="<?php echo esc_attr( $field['type'] ); ?>">
							<?php else : ?>
								<select id="ybpcxf-library-type" name="field[type]">
									<?php foreach ( $types as $type => $args ) : ?><?php if ( ! empty( $args['input'] ) ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $field['type'], $type ); ?>><?php echo esc_html( $args['label'] ); ?></option><?php endif; ?><?php endforeach; ?>
								</select>
							<?php endif; ?>
						</td></tr>
						<tr><th scope="row"><label for="ybpcxf-library-placeholder"><?php esc_html_e( 'Placeholder', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-library-placeholder" class="regular-text" type="text" name="field[placeholder]" value="<?php echo esc_attr( $field['placeholder'] ); ?>"></td></tr>
						<tr><th scope="row"><label for="ybpcxf-library-description"><?php esc_html_e( 'Field description', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-library-description" class="large-text" type="text" name="field[description]" value="<?php echo esc_attr( $field['description'] ); ?>"></td></tr>
						<tr><th scope="row"><label for="ybpcxf-library-choices"><?php esc_html_e( 'Choices (one per line)', 'ybp-cx-form' ); ?></label></th><td><textarea id="ybpcxf-library-choices" class="large-text" rows="6" name="field[choices]"><?php echo esc_textarea( $field['choices'] ); ?></textarea><p class="description"><?php esc_html_e( 'Used by select, radio button, and checkbox fields.', 'ybp-cx-form' ); ?></p></td></tr>
						<tr><th scope="row"><label for="ybpcxf-library-label-position"><?php esc_html_e( 'Default label position', 'ybp-cx-form' ); ?></label></th><td><select id="ybpcxf-library-label-position" name="field[label_position]"><option value="top" <?php selected( $field['label_position'], 'top' ); ?>><?php esc_html_e( 'Above field', 'ybp-cx-form' ); ?></option><option value="left" <?php selected( $field['label_position'], 'left' ); ?>><?php esc_html_e( 'Left of field', 'ybp-cx-form' ); ?></option><option value="hidden" <?php selected( $field['label_position'], 'hidden' ); ?>><?php esc_html_e( 'Do not display', 'ybp-cx-form' ); ?></option></select></td></tr>
						<tr><th scope="row"><label for="ybpcxf-library-width"><?php esc_html_e( 'Default width', 'ybp-cx-form' ); ?></label></th><td><?php self::width_select( 'field[width]', $field['width'], 'ybpcxf-library-width' ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Default requirement', 'ybp-cx-form' ); ?></th><td><label><input type="checkbox" name="field[required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?>> <?php esc_html_e( 'Required', 'ybp-cx-form' ); ?></label></td></tr>
					</table>
					<?php if ( $usage ) : ?>
						<?php /* translators: %d: Number of forms using this field. */ ?>
						<p class="description"><?php echo esc_html( sprintf( __( 'Used in %d forms. Existing forms keep their own display settings.', 'ybp-cx-form' ), count( $usage ) ) ); ?></p>
					<?php endif; ?>
					<?php submit_button( 'new' === $action ? __( 'Add Field', 'ybp-cx-form' ) : __( 'Save Field', 'ybp-cx-form' ) ); ?>
				</form>
			</div>
			<?php
			return;
		}

		?>
		<div class="wrap ybpcxf-library-wrap ybpcxf-app-page">
			<nav class="ybpcxf-app-nav" aria-label="<?php esc_attr_e( 'Navigation', 'ybp-cx-form' ); ?>"><a href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>"><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></a><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span><span><?php esc_html_e( 'Field Library', 'ybp-cx-form' ); ?></span></nav>
			<div class="ybpcxf-app-heading ybpcxf-app-heading-with-actions">
				<div class="ybpcxf-app-heading-copy"><span class="ybpcxf-app-kicker"><?php esc_html_e( 'Common settings', 'ybp-cx-form' ); ?></span><h1><?php esc_html_e( 'Field Library', 'ybp-cx-form' ); ?></h1><p><?php esc_html_e( 'Fields created here or from a form can be reused in every form.', 'ybp-cx-form' ); ?></p></div>
				<div class="ybpcxf-heading-action-cards">
					<a class="ybpcxf-heading-action-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-field-library&library_action=new' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><strong><?php esc_html_e( 'Add Field', 'ybp-cx-form' ); ?></strong></a>
					<a class="ybpcxf-heading-action-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><strong><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></strong></a>
				</div>
			</div>
			<div class="ybpcxf-data-panel"><table class="ybpcxf-library-table">
				<thead><tr><th><?php esc_html_e( 'Field', 'ybp-cx-form' ); ?></th><th><?php esc_html_e( 'Type', 'ybp-cx-form' ); ?></th><th><?php esc_html_e( 'Usage', 'ybp-cx-form' ); ?></th><th><?php esc_html_e( 'Actions', 'ybp-cx-form' ); ?></th></tr></thead>
				<tbody>
					<?php self::render_library_row( 'email', $email, true, self::all_form_ids(), $types ); ?>
					<?php foreach ( $items as $id => $definition ) : ?>
						<?php self::render_library_row( $id, $definition, YBPCXF_Field_Library::is_standard( $id ), YBPCXF_Field_Library::usage_forms( $id ), $types ); ?>
					<?php endforeach; ?>
				</tbody>
			</table></div>
		</div>
		<?php
	}

	private static function render_library_row( $id, $definition, $is_standard, $usage, $types ) {
		$label = sanitize_text_field( $definition['label'] ?? $id );
		$type  = sanitize_key( $definition['type'] ?? 'text' );
		$edit  = admin_url( 'admin.php?page=ybpcxf-field-library&library_action=edit&field=' . rawurlencode( $id ) );
		?>
		<tr>
			<td><strong><?php echo esc_html( $label ); ?></strong><?php if ( $is_standard ) : ?> <span class="ybpcxf-field-badge"><?php esc_html_e( 'Basic field', 'ybp-cx-form' ); ?></span><?php endif; ?></td>
			<td><?php echo esc_html( $types[ $type ]['label'] ?? $type ); ?></td>
			<td>
				<?php if ( $usage ) : ?>
					<?php /* translators: %d: Number of forms using this field. */ ?>
					<details><summary><?php echo esc_html( sprintf( __( 'Used in %d forms', 'ybp-cx-form' ), count( $usage ) ) ); ?></summary><ul class="ybpcxf-usage-list"><?php foreach ( $usage as $form_id ) : ?><li><a href="<?php echo esc_url( get_edit_post_link( $form_id, 'raw' ) ); ?>"><?php echo esc_html( get_the_title( $form_id ) ?: __( '(no title)', 'ybp-cx-form' ) ); ?></a></li><?php endforeach; ?></ul></details>
				<?php else : ?>
					<?php esc_html_e( 'Unused', 'ybp-cx-form' ); ?>
				<?php endif; ?>
			</td>
			<td class="ybpcxf-library-actions"><a class="ybpcxf-row-action" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'ybp-cx-form' ); ?></a>
				<?php if ( ! $is_standard && ! $usage ) : ?><?php $delete = wp_nonce_url( admin_url( 'admin-post.php?action=ybpcxf_delete_library_field&field=' . rawurlencode( $id ) ), 'ybpcxf_delete_library_field' ); ?><a class="ybpcxf-row-action ybpcxf-row-action-danger ybpcxf-delete-button" href="<?php echo esc_url( $delete ); ?>" data-confirm="<?php esc_attr_e( 'Delete this field?', 'ybp-cx-form' ); ?>"><?php esc_html_e( 'Delete', 'ybp-cx-form' ); ?></a><?php elseif ( ! $is_standard ) : ?><span class="ybpcxf-disabled-action" title="<?php esc_attr_e( 'Remove this field from every form before deleting it.', 'ybp-cx-form' ); ?>"><?php esc_html_e( 'Delete unavailable', 'ybp-cx-form' ); ?></span><?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function save_library_field() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit fields.', 'ybp-cx-form' ) );
		}
		check_admin_referer( 'ybpcxf_save_library_field', 'ybpcxf_library_nonce' );
		$field_id = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : '';
		$is_email = ! empty( $_POST['is_email'] );
		$field    = isset( $_POST['field'] ) && is_array( $_POST['field'] ) ? wp_unslash( $_POST['field'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( $is_email ) {
			$clean = self::sanitize_library_form_values( $field );
			update_option( 'ybpcxf_email_field_defaults', $clean, false );
		} elseif ( $field_id ) {
			YBPCXF_Field_Library::update_item( $field_id, $field );
		} else {
			YBPCXF_Field_Library::create_custom( $field );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-field-library&updated=1' ) );
		exit;
	}

	public static function delete_library_field() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to delete fields.', 'ybp-cx-form' ) );
		}
		check_admin_referer( 'ybpcxf_delete_library_field' );
		$field_id = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';
		YBPCXF_Field_Library::delete_custom( $field_id );
		wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-field-library' ) );
		exit;
	}

	private static function sanitize_library_form_values( $field ) {
		$field = is_array( $field ) ? $field : array();
		$width = (string) ( $field['width'] ?? '100' );
		if ( ! in_array( $width, array( '100', '75', '66', '50', '33', '25' ), true ) ) {
			$width = '100';
		}
		$position = (string) ( $field['label_position'] ?? 'top' );
		if ( ! in_array( $position, array( 'top', 'left', 'hidden' ), true ) ) {
			$position = 'top';
		}
		return array(
			'label'          => sanitize_text_field( $field['label'] ?? '' ),
			'placeholder'    => sanitize_text_field( $field['placeholder'] ?? '' ),
			'description'    => sanitize_text_field( $field['description'] ?? '' ),
			'choices'        => sanitize_textarea_field( $field['choices'] ?? '' ),
			'width'          => $width,
			'label_position' => $position,
			'required'       => ! empty( $field['required'] ) ? 1 : 0,
		);
	}

	private static function all_form_ids() {
		return array_map(
			'absint',
			get_posts(
				array(
					'post_type'      => 'ybpcxf_form',
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);
	}

	public static function render_mail_defaults() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ybp-cx-form' ) );
		}
		$settings = YBPCXF_Mail_Settings::get();
		?>
		<div class="wrap ybpcxf-mail-defaults-wrap ybpcxf-app-page">
			<nav class="ybpcxf-app-nav" aria-label="<?php esc_attr_e( 'Navigation', 'ybp-cx-form' ); ?>"><a href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>"><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></a><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span><span><?php esc_html_e( 'Mail Settings', 'ybp-cx-form' ); ?></span></nav>
			<div class="ybpcxf-app-heading ybpcxf-app-heading-with-actions"><div class="ybpcxf-app-heading-copy"><span class="ybpcxf-app-kicker"><?php esc_html_e( 'Common settings', 'ybp-cx-form' ); ?></span><h1><?php esc_html_e( 'Mail Settings', 'ybp-cx-form' ); ?></h1><p><?php esc_html_e( 'These values are used as the initial mail settings when a new form or template is created. Each form can still be changed individually.', 'ybp-cx-form' ); ?></p></div><div class="ybpcxf-heading-action-cards ybpcxf-heading-action-cards-single"><a class="ybpcxf-heading-action-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><strong><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></strong></a></div></div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ybpcxf-settings-panel">
				<input type="hidden" name="action" value="ybpcxf_save_mail_defaults">
				<?php wp_nonce_field( 'ybpcxf_save_mail_defaults', 'ybpcxf_mail_defaults_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="ybpcxf-default-admin-to"><?php esc_html_e( 'Administrator notification address', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-default-admin-to" class="regular-text" type="text" name="mail_defaults[admin_to]" value="<?php echo esc_attr( $settings['admin_to'] ); ?>"><p class="description"><?php esc_html_e( 'Multiple addresses can be separated by commas.', 'ybp-cx-form' ); ?></p></td></tr>
					<tr><th scope="row"><label for="ybpcxf-default-from-name"><?php esc_html_e( 'Default sender name', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-default-from-name" class="regular-text" type="text" name="mail_defaults[from_name]" value="<?php echo esc_attr( $settings['from_name'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="ybpcxf-default-from-email"><?php esc_html_e( 'Default sender email', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-default-from-email" class="regular-text" type="email" name="mail_defaults[from_email]" value="<?php echo esc_attr( $settings['from_email'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="ybpcxf-default-reply-to"><?php esc_html_e( 'Default reply-to email', 'ybp-cx-form' ); ?></label></th><td><input id="ybpcxf-default-reply-to" class="regular-text" type="email" name="mail_defaults[reply_to_email]" value="<?php echo esc_attr( $settings['reply_to_email'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="ybpcxf-test-sender-email">テスト用 フォーム送信者メールアドレス</label></th><td><input id="ybpcxf-test-sender-email" class="regular-text" type="email" name="mail_defaults[test_sender_email]" value="<?php echo esc_attr( $settings['test_sender_email'] ?? '' ); ?>"><p class="description">自動返信のテスト時に、フォームを送信した利用者役として受信確認するメールアドレスです。</p></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function save_mail_defaults() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change mail settings.', 'ybp-cx-form' ) );
		}
		check_admin_referer( 'ybpcxf_save_mail_defaults', 'ybpcxf_mail_defaults_nonce' );
		$raw = isset( $_POST['mail_defaults'] ) && is_array( $_POST['mail_defaults'] ) ? wp_unslash( $_POST['mail_defaults'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_option( YBPCXF_Mail_Settings::OPTION_NAME, YBPCXF_Mail_Settings::sanitize( $raw ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=ybpcxf-mail-settings&updated=1' ) );
		exit;
	}

	private static function width_select( $name, $selected, $id = '' ) {
		$options = array(
			'100' => __( 'Full width', 'ybp-cx-form' ),
			'75'  => __( '3/4 width', 'ybp-cx-form' ),
			'66'  => __( '2/3 width', 'ybp-cx-form' ),
			'50'  => __( '1/2 width', 'ybp-cx-form' ),
			'33'  => __( '1/3 width', 'ybp-cx-form' ),
			'25'  => __( '1/4 width', 'ybp-cx-form' ),
		);
		?><select<?php echo $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?> name="<?php echo esc_attr( $name ); ?>"><?php foreach ( $options as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $selected, $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select><?php
	}

	public static function render_form_editor_navigation( $post ) {
		if ( ! $post instanceof WP_Post || 'ybpcxf_form' !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
	}

	public static function add_meta_boxes() {
		add_meta_box(
			'ybpcxf_editor',
			__( 'Contact X Form', 'ybp-cx-form' ),
			array( __CLASS__, 'render_editor' ),
			'ybpcxf_form',
			'normal',
			'high'
		);
		add_meta_box(
			'ybpcxf_form_actions',
			__( 'Form actions', 'ybp-cx-form' ),
			array( __CLASS__, 'render_form_actions_meta_box' ),
			'ybpcxf_form',
			'side',
			'high'
		);
		add_meta_box(
			'ybpcxf_usage',
			__( 'Usage', 'ybp-cx-form' ),
			array( __CLASS__, 'render_usage' ),
			'ybpcxf_form',
			'side',
			'default'
		);

		do_action( 'ybpcxf_admin_metaboxes' );
	}

	public static function render_form_actions_meta_box() {
		?>
		<div class="ybpcxf-side-action-list">
			<a class="ybpcxf-side-action-card" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=ybpcxf_form' ) ); ?>">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'Create a new form', 'ybp-cx-form' ); ?></strong>
			</a>
			<a class="ybpcxf-side-action-card" href="<?php echo esc_url( admin_url( 'admin.php?page=ybpcxf-dashboard' ) ); ?>">
				<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'Form management', 'ybp-cx-form' ); ?></strong>
			</a>
		</div>
		<?php
	}

	public static function title_placeholder( $title, $post ) {
		if ( $post instanceof WP_Post && 'ybpcxf_form' === $post->post_type ) {
			return __( 'Form name', 'ybp-cx-form' );
		}
		return $title;
	}

	public static function enqueue_assets( $hook ) {
		$screen       = get_current_screen();
		$is_form      = $screen && 'ybpcxf_form' === $screen->post_type;
		$is_dashboard = $screen && 'toplevel_page_ybpcxf-dashboard' === $screen->id;
		$is_plugin_page = $screen && false !== strpos( (string) $screen->id, 'ybpcxf-' );
		if ( ! $is_form && ! $is_dashboard && ! $is_plugin_page ) {
			return;
		}

		wp_enqueue_style(
			'ybpcxf-admin',
			YBPCXF_URL . 'admin/assets/admin.css',
			array(),
			YBPCXF_VERSION
		);

		if ( $is_dashboard ) {
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'jquery-ui-droppable' );
			wp_enqueue_script(
				'ybpcxf-dashboard',
				YBPCXF_URL . 'admin/assets/dashboard.js',
				array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-droppable' ),
				YBPCXF_VERSION,
				true
			);
			wp_localize_script(
				'ybpcxf-dashboard',
				'YBPCXF_DASHBOARD',
				array(
					'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
					'nonce'               => wp_create_nonce( 'ybpcxf_dashboard' ),
					'confirmTrash'        => __( 'Move this form to the Trash?', 'ybp-cx-form' ),
					/* translators: %d: Number of forms in the Trash. */
					'trashLabel'          => __( 'Trash (%d)', 'ybp-cx-form' ),
					'reorderError'        => __( 'The form order could not be saved.', 'ybp-cx-form' ),
					/* translators: %d: Number of selected forms. */
					'selectedLabel'       => __( '%d selected', 'ybp-cx-form' ),
					'deleteOneDetail'     => __( 'This form will be permanently deleted.', 'ybp-cx-form' ),
					/* translators: %d: Number of selected forms to delete permanently. */
					'deleteManyDetail'    => __( '%d selected forms will be permanently deleted.', 'ybp-cx-form' ),
					/* translators: %d: Number of forms in the Trash to delete permanently. */
					'emptyTrashDetail'    => __( 'All %d forms in the Trash will be permanently deleted.', 'ybp-cx-form' ),
					'bulkActionError'     => __( 'The requested Trash operation could not be completed.', 'ybp-cx-form' ),
					'jokes'               => array(
						__( 'Someone has regretted this before. Well, it was the developer.', 'ybp-cx-form' ),
						__( 'The developer has learned the meaning of “permanent” the hard way before.', 'ybp-cx-form' ),
						__( 'If you change your mind after this, the form will not be able to come back with you.', 'ybp-cx-form' ),
						__( 'The Trash can still save it. The next click cannot.', 'ybp-cx-form' ),
					),
				)
			);
			return;
		}
		wp_enqueue_script( 'jquery-ui-draggable' );
		wp_enqueue_script( 'jquery-ui-droppable' );
		if ( $is_form ) {
			wp_enqueue_script( 'jquery-ui-resizable' );
		}
		wp_enqueue_script(
			'ybpcxf-admin',
			YBPCXF_URL . ( $is_form ? 'admin/assets/admin-v2.js' : 'admin/assets/admin.js' ),
			$is_form ? array( 'jquery', 'jquery-ui-draggable', 'jquery-ui-droppable', 'jquery-ui-resizable' ) : array( 'jquery', 'jquery-ui-draggable', 'jquery-ui-droppable' ),
			YBPCXF_VERSION,
			true
		);

		$field_types = array();
		foreach ( YBPCXF_Field_Types::get_all() as $type => $args ) {
			$designer = isset( $args['designer'] ) && is_array( $args['designer'] ) ? $args['designer'] : array();
			$field_types[ $type ] = array(
				'label'    => sanitize_text_field( $args['label'] ?? $type ),
				'input'    => ! empty( $args['input'] ),
				'choices'  => ! empty( $args['choices'] ),
				'content'  => ! empty( $args['content'] ),
				'designer' => array(
					'w'       => max( 1, absint( $designer['w'] ?? 18 ) ),
					'h'       => max( 1, absint( $designer['h'] ?? 4 ) ),
					'min_w'   => max( 1, absint( $designer['min_w'] ?? 8 ) ),
					'min_h'   => max( 1, absint( $designer['min_h'] ?? 3 ) ),
					'label_w' => max( 0, absint( $designer['label_w'] ?? 8 ) ),
					'label_h' => max( 0, absint( $designer['label_h'] ?? 2 ) ),
				),
			);
		}

		$field_library = array();
		foreach ( YBPCXF_Field_Library::get_all() as $library_id => $definition ) {
			if ( ! is_array( $definition ) ) {
				continue;
			}
			$field_library[ sanitize_key( $library_id ) ] = self::client_field_definition( $definition );
			$field_library[ sanitize_key( $library_id ) ]['group'] = 'custom' === ( $definition['group'] ?? '' ) ? 'custom' : 'standard';
		}

		$templates = array();
		foreach ( YBPCXF_Form_Templates::get_all() as $template_id => $template ) {
			if ( ! is_array( $template ) ) {
				continue;
			}
			$client_fields = array();
			foreach ( $template['fields'] ?? array() as $field ) {
				if ( is_array( $field ) ) {
					$client_fields[] = self::client_field_definition( $field );
				}
			}
			$templates[ sanitize_key( $template_id ) ] = array(
				'label'        => sanitize_text_field( $template['label'] ?? $template_id ),
				'slug'         => sanitize_title( $template['slug'] ?? '' ),
				'description'  => sanitize_text_field( $template['description'] ?? '' ),
				'fields'       => $client_fields,
				'layout'       => YBPCXF_Layout_Migrator::normalize_layout( $template['layout'] ?? array() ),
				'page_content' => wp_kses_post( $template['page_content'] ?? '' ),
				'settings'     => YBPCXF_Form_Templates::template_settings( $template ),
			);
		}

		$standard_email = YBPCXF_Form::get_standard_field_definitions();
		$standard_email = isset( $standard_email['email'] ) && is_array( $standard_email['email'] ) ? self::client_field_definition( $standard_email['email'] ) : array();

		wp_localize_script(
			'ybpcxf-admin',
			'YBPCXF_ADMIN',
			array(
				'remove'          => __( 'Remove', 'ybp-cx-form' ),
				'confirm'         => __( 'Remove this item?', 'ybp-cx-form' ),
				'applyTemplate'   => __( 'Replace the current form with this template?', 'ybp-cx-form' ),
				'propertiesEmpty' => __( 'Select an item in the layout to edit its properties.', 'ybp-cx-form' ),
				'fieldTypes'      => $field_types,
				'fieldLibrary'    => $field_library,
				'formTemplates'   => $templates,
				'standardEmail'   => $standard_email,
				'coreTags'        => self::core_tag_definitions(),
				'dropHere'        => __( 'Drop a field here', 'ybp-cx-form' ),
				'insertHere'      => __( 'Insert here', 'ybp-cx-form' ),
				'dropNewRow'      => __( 'Drop here as a new row', 'ybp-cx-form' ),
				'dropSameRow'     => __( 'Drop here to add to the same row', 'ybp-cx-form' ),
				'dropVertical'    => __( 'Place vertically', 'ybp-cx-form' ),
				'dropHorizontal'  => __( 'Place horizontally', 'ybp-cx-form' ),
				'paletteHint'     => __( 'Drag to place this field. Double-click to add it quickly.', 'ybp-cx-form' ),
				'designerTemplates' => self::designer_templates(),
				'designer'        => array(
					'overlap'      => __( 'Parts cannot overlap. The previous position has been restored.', 'ybp-cx-form' ),
					'layoutWarning'=> __( 'The display width is narrower than the layout width, so the design may break.', 'ybp-cx-form' ),
					'copied'       => __( 'Copied.', 'ybp-cx-form' ),
					'noSpace'      => __( 'There is not enough free space at that position.', 'ybp-cx-form' ),
					/* translators: %d: Number of selected designer parts. */
					'selectedCount'=> __( '%d selected', 'ybp-cx-form' ),
				),
			)
		);
	}

	private static function client_field_definition( $definition ) {
		$label_position_value = (string) ( $definition['label_position'] ?? 'top' );
		$width_value          = (string) ( $definition['width'] ?? '100' );
		$label_position       = in_array( $label_position_value, array( 'top', 'left', 'hidden' ), true ) ? $label_position_value : 'top';
		$width                = in_array( $width_value, array( '100', '75', '66', '50', '33', '25' ), true ) ? $width_value : '100';
		$type           = sanitize_key( $definition['type'] ?? 'text' );
		$type_args      = YBPCXF_Field_Types::get( $type );
		$designer       = is_array( $type_args['designer'] ?? null ) ? $type_args['designer'] : array();
		$default_w      = absint( $definition['default_w'] ?? 0 ) ?: absint( $designer['w'] ?? 18 );
		$default_h      = absint( $definition['default_h'] ?? 0 ) ?: absint( $designer['h'] ?? 4 );
		$min_w          = absint( $definition['min_w'] ?? 0 ) ?: absint( $designer['min_w'] ?? 8 );
		$min_h          = absint( $definition['min_h'] ?? 0 ) ?: absint( $designer['min_h'] ?? 3 );
		return array(
			'standard'       => sanitize_key( $definition['standard'] ?? '' ),
			'library_id'     => sanitize_key( $definition['library_id'] ?? '' ),
			'label'          => sanitize_text_field( $definition['label'] ?? '' ),
			'type'           => $type,
			'key'            => sanitize_key( $definition['key'] ?? '' ),
			'label_position' => $label_position,
			'placeholder'    => sanitize_text_field( $definition['placeholder'] ?? '' ),
			'description'    => sanitize_text_field( $definition['description'] ?? '' ),
			'choices'        => sanitize_textarea_field( $definition['choices'] ?? '' ),
			'content'        => wp_kses_post( $definition['content'] ?? '' ),
			'width'          => $width,
			'required'       => ! empty( $definition['required'] ) ? 1 : 0,
			'layout_x'       => max( 0, absint( $definition['layout_x'] ?? 0 ) ),
			'layout_y'       => max( 0, absint( $definition['layout_y'] ?? 0 ) ),
			'layout_w'       => max( 1, absint( $definition['layout_w'] ?? $default_w ) ),
			'layout_h'       => max( 1, absint( $definition['layout_h'] ?? $default_h ) ),
			'label_x'        => max( 0, absint( $definition['label_x'] ?? 0 ) ),
			'label_y'        => max( 0, absint( $definition['label_y'] ?? 0 ) ),
			'label_w'        => max( 0, absint( $definition['label_w'] ?? ( $designer['label_w'] ?? 8 ) ) ),
			'label_h'        => max( 0, absint( $definition['label_h'] ?? ( $designer['label_h'] ?? 2 ) ) ),
			'tab_order'      => max( 0, absint( $definition['tab_order'] ?? 0 ) ),
			'tab_manual'     => ! empty( $definition['tab_manual'] ) ? 1 : 0,
			'group_id'       => sanitize_key( $definition['group_id'] ?? '' ),
			'group_type'     => sanitize_key( $definition['group_type'] ?? '' ),
			'group_role'     => sanitize_key( $definition['group_role'] ?? '' ),
			'default_w'      => max( 1, absint( $definition['layout_w'] ?? 0 ) ?: $default_w ),
			'default_h'      => max( 1, $default_h ),
			'min_w'          => max( 1, $min_w ),
			'min_h'          => max( 1, $min_h ),
		);
	}

	private static function designer_templates() {
		$library = YBPCXF_Field_Library::get_all();
		$get = static function ( $id, $fallback ) use ( $library ) {
			if ( isset( $library[ $id ] ) && is_array( $library[ $id ] ) ) {
				$field = self::client_field_definition( $library[ $id ] );
				$field['library_id'] = sanitize_key( $id );
				return $field;
			}
			return self::client_field_definition( $fallback );
		};

		return array(
			'phone_three' => array(
				'label'  => __( 'Telephone (3 boxes)', 'ybp-cx-form' ),
				'fields' => array(
					array_merge( self::client_field_definition( array( 'type' => 'tel', 'key' => 'phone_1', 'label' => __( 'Telephone', 'ybp-cx-form' ), 'default_w' => 7, 'min_w' => 4 ) ), array( 'dx' => 0, 'dy' => 0, 'group_role' => 'start' ) ),
					array_merge( self::client_field_definition( array( 'type' => 'label', 'label' => '-', 'default_w' => 1, 'default_h' => 2, 'min_w' => 1, 'min_h' => 1 ) ), array( 'dx' => 7, 'dy' => 2 ) ),
					array_merge( self::client_field_definition( array( 'type' => 'tel', 'key' => 'phone_2', 'label' => '', 'default_w' => 8, 'min_w' => 4 ) ), array( 'dx' => 8, 'dy' => 2, 'hide_label' => 1, 'group_role' => 'middle' ) ),
					array_merge( self::client_field_definition( array( 'type' => 'label', 'label' => '-', 'default_w' => 1, 'default_h' => 2, 'min_w' => 1, 'min_h' => 1 ) ), array( 'dx' => 16, 'dy' => 2 ) ),
					array_merge( self::client_field_definition( array( 'type' => 'tel', 'key' => 'phone_3', 'label' => '', 'default_w' => 8, 'min_w' => 4 ) ), array( 'dx' => 17, 'dy' => 2, 'hide_label' => 1, 'group_role' => 'end' ) ),
				),
			),
			'postal_two' => array(
				'label'  => __( 'Postal code (2 boxes)', 'ybp-cx-form' ),
				'fields' => array(
					array_merge( self::client_field_definition( array( 'type' => 'text', 'key' => 'postal_code_1', 'label' => __( 'Postal code', 'ybp-cx-form' ), 'default_w' => 6, 'min_w' => 3 ) ), array( 'dx' => 0, 'dy' => 0, 'group_role' => 'start' ) ),
					array_merge( self::client_field_definition( array( 'type' => 'label', 'label' => '-', 'default_w' => 1, 'default_h' => 2, 'min_w' => 1, 'min_h' => 1 ) ), array( 'dx' => 6, 'dy' => 2 ) ),
					array_merge( self::client_field_definition( array( 'type' => 'text', 'key' => 'postal_code_2', 'label' => '', 'default_w' => 8, 'min_w' => 4 ) ), array( 'dx' => 7, 'dy' => 2, 'hide_label' => 1, 'group_role' => 'end' ) ),
				),
			),
			'address_split' => array(
				'label'  => __( 'Address (split)', 'ybp-cx-form' ),
				'fields' => array(
					array_merge( $get( 'prefecture', array( 'type' => 'text', 'key' => 'prefecture', 'label' => __( 'Prefecture / State', 'ybp-cx-form' ) ) ), array( 'dx' => 0, 'dy' => 0 ) ),
					array_merge( $get( 'city', array( 'type' => 'text', 'key' => 'city', 'label' => __( 'City', 'ybp-cx-form' ) ) ), array( 'dx' => 0, 'dy' => 7 ) ),
					array_merge( $get( 'address_1', array( 'type' => 'text', 'key' => 'address_1', 'label' => __( 'Street address', 'ybp-cx-form' ) ) ), array( 'dx' => 0, 'dy' => 14 ) ),
					array_merge( $get( 'address_2', array( 'type' => 'text', 'key' => 'address_2', 'label' => __( 'Building / Room', 'ybp-cx-form' ) ) ), array( 'dx' => 0, 'dy' => 21 ) ),
				),
			),
		);
	}

	public static function render_editor( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$form     = new YBPCXF_Form( $post->ID );
		$settings = $form->get_settings();
		$is_new   = ! metadata_exists( 'post', $post->ID, '_ybpcxf_fields' );
		?>
		<div class="ybpcxf-editor-shell">
			<nav class="ybpcxf-editor-tabs" aria-label="<?php esc_attr_e( 'Form settings', 'ybp-cx-form' ); ?>">
				<button type="button" class="ybpcxf-tab is-active" data-ybpcxf-tab="builder"><?php esc_html_e( 'Form layout', 'ybp-cx-form' ); ?></button>
				<button type="button" class="ybpcxf-tab" data-ybpcxf-tab="page"><?php esc_html_e( 'Form page', 'ybp-cx-form' ); ?></button>
				<button type="button" class="ybpcxf-tab" data-ybpcxf-tab="confirmation"><?php esc_html_e( 'Confirmation', 'ybp-cx-form' ); ?></button>
				<button type="button" class="ybpcxf-tab" data-ybpcxf-tab="thanks"><?php esc_html_e( 'Thanks', 'ybp-cx-form' ); ?></button>
				<button type="button" class="ybpcxf-tab" data-ybpcxf-tab="mail"><?php esc_html_e( 'Mail', 'ybp-cx-form' ); ?></button>
			</nav>

			<div class="ybpcxf-tab-panel is-active" data-ybpcxf-panel="builder">
				<?php self::render_builder( $post, $is_new ); ?>
			</div>
			<div class="ybpcxf-tab-panel" data-ybpcxf-panel="page" hidden>
				<?php self::render_page_tab( $post, $settings ); ?>
			</div>
			<div class="ybpcxf-tab-panel" data-ybpcxf-panel="confirmation" hidden>
				<?php self::render_confirmation_tab( $post, $settings ); ?>
			</div>
			<div class="ybpcxf-tab-panel" data-ybpcxf-panel="thanks" hidden>
				<?php self::render_thanks_tab( $post, $settings ); ?>
			</div>
			<div class="ybpcxf-tab-panel" data-ybpcxf-panel="mail" hidden>
				<?php self::render_mail_settings( $post ); ?>
			</div>
		</div>
		<?php
	}

	public static function render_builder( $post, $is_new = false ) {
		$form             = new YBPCXF_Form( $post->ID );
		$fields           = $form->get_fields();
		$layout           = $form->get_layout();
		$types            = YBPCXF_Field_Types::get_all();
		$field_library    = YBPCXF_Field_Library::get_all();
		$standard_library = array();
		$custom_library   = array();

		foreach ( $field_library as $library_id => $definition ) {
			if ( ! is_array( $definition ) ) {
				continue;
			}
			if ( 'custom' === ( $definition['group'] ?? '' ) ) {
				$custom_library[ $library_id ] = $definition;
			} else {
				$standard_library[ $library_id ] = $definition;
			}
		}
		$blank_template         = YBPCXF_Form_Templates::get( 'blank' );
		$initial_template_slug = $is_new ? sanitize_title( $blank_template['slug'] ?? 'form' ) : '';
		$canvas_width          = max( 24, absint( $layout['width'] ?? 48 ) );
		$canvas_height         = max( 8, absint( $layout['height'] ?? 40 ) );
		$recommended_width     = max( 24, absint( $layout['recommended_width'] ?? 48 ) );
		?>
		<div class="ybpcxf-builder ybpcxf-designer-v2-shell">
			<input type="hidden" id="ybpcxf-template-slug" name="ybpcxf_template_slug" value="<?php echo esc_attr( $initial_template_slug ); ?>">
			<input type="hidden" name="ybpcxf_is_new_form" value="<?php echo $is_new ? '1' : '0'; ?>">
			<input type="hidden" id="ybpcxf-layout-version" name="ybpcxf_layout[version]" value="2">
			<input type="hidden" id="ybpcxf-layout-revision" name="ybpcxf_layout[revision]" value="<?php echo esc_attr( absint( $layout['revision'] ?? 0 ) ); ?>">
			<input type="hidden" id="ybpcxf-layout-width" name="ybpcxf_layout[width]" value="<?php echo esc_attr( $canvas_width ); ?>">
			<input type="hidden" id="ybpcxf-layout-height" name="ybpcxf_layout[height]" value="<?php echo esc_attr( $canvas_height ); ?>">
			<input type="hidden" id="ybpcxf-layout-recommended-width" name="ybpcxf_layout[recommended_width]" value="<?php echo esc_attr( $recommended_width ); ?>">

			<div class="notice notice-info inline ybpcxf-pc-only-notice"><p><strong><?php esc_html_e( 'The form builder is designed for use on a PC.', 'ybp-cx-form' ); ?></strong> <?php esc_html_e( 'Editing on smartphones and tablets is not supported.', 'ybp-cx-form' ); ?></p></div>

			<?php if ( $is_new ) : ?>
				<div class="ybpcxf-template-start">
					<div>
						<strong><?php esc_html_e( 'Start from a template', 'ybp-cx-form' ); ?></strong>
						<p class="description"><?php esc_html_e( 'Choose a ready-made form or continue with the blank form. You can change everything afterward.', 'ybp-cx-form' ); ?></p>
					</div>
					<select id="ybpcxf-template-select">
						<?php foreach ( YBPCXF_Form_Templates::get_all() as $template_id => $template ) : ?>
							<option value="<?php echo esc_attr( sanitize_key( $template_id ) ); ?>"><?php echo esc_html( $template['label'] ?? $template_id ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button button-secondary" id="ybpcxf-apply-template"><?php esc_html_e( 'Use template', 'ybp-cx-form' ); ?></button>
				</div>
			<?php endif; ?>

			<div class="ybpcxf-builder-workspace ybpcxf-builder-workspace-v2">
				<aside class="ybpcxf-builder-palette">
					<h3><?php esc_html_e( 'Available fields', 'ybp-cx-form' ); ?></h3>
					<input type="search" id="ybpcxf-palette-search" class="widefat" placeholder="<?php esc_attr_e( 'Search fields', 'ybp-cx-form' ); ?>">

					<div class="ybpcxf-palette-group">
						<h4><?php esc_html_e( 'Standard fields', 'ybp-cx-form' ); ?></h4>
						<?php foreach ( $standard_library as $library_id => $definition ) : ?>
							<button type="button" class="ybpcxf-palette-item" data-kind="library" data-library-id="<?php echo esc_attr( sanitize_key( $library_id ) ); ?>" data-description="<?php echo esc_attr( ! empty( $definition['description'] ) ? $definition['description'] : ( $types[ $definition['type'] ?? 'text' ]['description'] ?? '' ) ); ?>"><?php echo esc_html( $definition['label'] ?? $library_id ); ?></button>
						<?php endforeach; ?>
					</div>
					<?php if ( $custom_library ) : ?>
						<div class="ybpcxf-palette-group">
							<h4><?php esc_html_e( 'Created fields', 'ybp-cx-form' ); ?></h4>
							<?php foreach ( $custom_library as $library_id => $definition ) : ?>
								<button type="button" class="ybpcxf-palette-item" data-kind="library" data-library-id="<?php echo esc_attr( sanitize_key( $library_id ) ); ?>" data-description="<?php echo esc_attr( ! empty( $definition['description'] ) ? $definition['description'] : ( $types[ $definition['type'] ?? 'text' ]['description'] ?? '' ) ); ?>"><?php echo esc_html( $definition['label'] ?? $library_id ); ?></button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<div class="ybpcxf-palette-group">
						<h4><?php esc_html_e( 'Field templates', 'ybp-cx-form' ); ?></h4>
						<?php foreach ( self::designer_templates() as $template_id => $template ) : ?>
							<button type="button" class="ybpcxf-palette-item" data-kind="template" data-template-id="<?php echo esc_attr( sanitize_key( $template_id ) ); ?>"><?php echo esc_html( $template['label'] ?? $template_id ); ?></button>
						<?php endforeach; ?>
					</div>
					<div class="ybpcxf-palette-group">
						<h4><?php esc_html_e( 'Layout parts', 'ybp-cx-form' ); ?></h4>
						<?php foreach ( array( 'label', 'heading', 'paragraph', 'divider', 'spacer' ) as $layout_type ) : ?>
							<?php if ( isset( $types[ $layout_type ] ) ) : ?>
								<button type="button" class="ybpcxf-palette-item" data-kind="type" data-field-type="<?php echo esc_attr( $layout_type ); ?>" data-description="<?php echo esc_attr( $types[ $layout_type ]['description'] ?? '' ); ?>"><?php echo esc_html( $types[ $layout_type ]['label'] ); ?></button>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<div class="ybpcxf-palette-group">
						<h4><?php esc_html_e( 'New field', 'ybp-cx-form' ); ?></h4>
						<select id="ybpcxf-new-field-type" class="widefat">
							<?php foreach ( $types as $type => $args ) : ?>
								<?php if ( ! empty( $args['input'] ) ) : ?><option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $args['label'] ); ?></option><?php endif; ?>
							<?php endforeach; ?>
						</select>
						<div class="ybpcxf-new-field-size-grid">
							<label><?php esc_html_e( 'Width', 'ybp-cx-form' ); ?><input type="number" id="ybpcxf-new-field-w" min="1" max="160" step="1"></label>
							<label><?php esc_html_e( 'Height', 'ybp-cx-form' ); ?><input type="number" id="ybpcxf-new-field-h" min="1" max="120" step="1"></label>
							<label><?php esc_html_e( 'Minimum width', 'ybp-cx-form' ); ?><input type="number" id="ybpcxf-new-field-min-w" min="1" max="160" step="1"></label>
							<label><?php esc_html_e( 'Minimum height', 'ybp-cx-form' ); ?><input type="number" id="ybpcxf-new-field-min-h" min="1" max="120" step="1"></label>
						</div>
						<button type="button" class="button button-secondary ybpcxf-full-button" id="ybpcxf-add-field"><?php esc_html_e( 'Create new field', 'ybp-cx-form' ); ?></button>
					</div>
				</aside>

				<section class="ybpcxf-builder-canvas-wrap ybpcxf-builder-canvas-wrap-v2">
					<div class="ybpcxf-canvas-heading ybpcxf-canvas-heading-v2">
						<div>
							<h3><?php esc_html_e( 'Form layout', 'ybp-cx-form' ); ?></h3>
							<span class="description"><?php esc_html_e( 'Drag parts freely. They snap to the nearest grid when you release them.', 'ybp-cx-form' ); ?></span>
						</div>
						<div class="ybpcxf-canvas-size-status"><strong><span id="ybpcxf-layout-width-display"><?php echo esc_html( $canvas_width ); ?></span> × <span id="ybpcxf-layout-height-display"><?php echo esc_html( $canvas_height ); ?></span></strong><span><?php esc_html_e( 'grid', 'ybp-cx-form' ); ?></span></div>
					</div>

					<div class="ybpcxf-designer-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Layout tools', 'ybp-cx-form' ); ?>">
						<button type="button" class="button" data-designer-action="undo" title="Ctrl/Cmd + Z"><?php esc_html_e( 'Undo', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="redo" title="Ctrl/Cmd + Y"><?php esc_html_e( 'Redo', 'ybp-cx-form' ); ?></button>
						<span class="ybpcxf-toolbar-separator" aria-hidden="true"></span>
						<button type="button" class="button" data-designer-action="align-left"><?php esc_html_e( 'Align left', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="align-right"><?php esc_html_e( 'Align right', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="align-top"><?php esc_html_e( 'Align top', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="align-bottom"><?php esc_html_e( 'Align bottom', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="same-width"><?php esc_html_e( 'Same width', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="same-height"><?php esc_html_e( 'Same height', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="distribute-h"><?php esc_html_e( 'Distribute horizontally', 'ybp-cx-form' ); ?></button>
						<button type="button" class="button" data-designer-action="distribute-v"><?php esc_html_e( 'Distribute vertically', 'ybp-cx-form' ); ?></button>
						<span id="ybpcxf-selection-status" class="ybpcxf-selection-status" aria-live="polite"></span>
					</div>

					<div id="ybpcxf-layout-warning" class="notice notice-warning inline ybpcxf-layout-warning" hidden><p><?php esc_html_e( 'The display width is narrower than the layout width, so the design may break.', 'ybp-cx-form' ); ?></p></div>
					<div class="ybpcxf-designer-viewport">
						<div id="ybpcxf-fields" class="ybpcxf-fields ybpcxf-layout-canvas ybpcxf-designer-v2" data-layout-width="<?php echo esc_attr( $canvas_width ); ?>" data-layout-height="<?php echo esc_attr( $canvas_height ); ?>" data-recommended-width="<?php echo esc_attr( $recommended_width ); ?>">
							<div class="ybpcxf-max-width-line" aria-hidden="true"><span><?php esc_html_e( 'Recommended maximum width', 'ybp-cx-form' ); ?></span></div>
							<?php foreach ( $fields as $index => $field ) : ?><?php self::render_field_item( $index, $field, $types ); ?><?php endforeach; ?>
						</div>
					</div>
					<p class="description ybpcxf-layout-note"><?php esc_html_e( 'The maximum width can change depending on the theme and the area where the form is displayed. Contact X Form adjusts the layout automatically to some extent, but the result may differ from the intended design. Always check the published form on a PC, tablet, and smartphone.', 'ybp-cx-form' ); ?></p>
				</section>

				<aside class="ybpcxf-properties ybpcxf-properties-v2">
					<h3><?php esc_html_e( 'Properties', 'ybp-cx-form' ); ?></h3>
					<div id="ybpcxf-properties-empty" class="ybpcxf-properties-empty"><?php esc_html_e( 'Select a part in the layout to edit its properties.', 'ybp-cx-form' ); ?></div>
					<div id="ybpcxf-properties-form" hidden>
						<p class="ybpcxf-prop-type-wrap"><label><?php esc_html_e( 'Type', 'ybp-cx-form' ); ?><br><select id="ybpcxf-prop-type" class="widefat"><?php foreach ( $types as $type => $args ) : ?><option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $args['label'] ); ?></option><?php endforeach; ?></select></label></p>
						<p class="ybpcxf-prop-label-wrap"><label><?php esc_html_e( 'Label / heading', 'ybp-cx-form' ); ?><br><input type="text" id="ybpcxf-prop-label" class="widefat"></label></p>
						<p class="ybpcxf-prop-label-visible-wrap"><label><input type="checkbox" id="ybpcxf-prop-label-visible"> <?php esc_html_e( 'Show label', 'ybp-cx-form' ); ?></label></p>
						<p class="ybpcxf-prop-required-wrap"><label><input type="checkbox" id="ybpcxf-prop-required"> <?php esc_html_e( 'Required', 'ybp-cx-form' ); ?></label></p>
						<p class="ybpcxf-prop-placeholder-wrap"><label><?php esc_html_e( 'Placeholder', 'ybp-cx-form' ); ?><br><input type="text" id="ybpcxf-prop-placeholder" class="widefat"></label></p>
						<p class="ybpcxf-prop-description-wrap"><label><?php esc_html_e( 'Field description', 'ybp-cx-form' ); ?><br><input type="text" id="ybpcxf-prop-description" class="widefat"></label></p>
						<p class="ybpcxf-prop-choices-wrap"><label><?php esc_html_e( 'Choices (one per line)', 'ybp-cx-form' ); ?><br><textarea id="ybpcxf-prop-choices" class="widefat" rows="6"></textarea></label></p>
						<p class="ybpcxf-prop-content-wrap"><label><?php esc_html_e( 'Text block', 'ybp-cx-form' ); ?><br><textarea id="ybpcxf-prop-content" class="widefat" rows="6"></textarea></label></p>
						<fieldset class="ybpcxf-geometry-fields"><legend><?php esc_html_e( 'Position / size', 'ybp-cx-form' ); ?></legend><div class="ybpcxf-geometry-grid"><label>X<input type="number" id="ybpcxf-prop-x" min="0" step="1"></label><label>Y<input type="number" id="ybpcxf-prop-y" min="0" step="1"></label><label>W<input type="number" id="ybpcxf-prop-w" min="1" step="1"></label><label>H<input type="number" id="ybpcxf-prop-h" min="1" step="1"></label></div></fieldset>
						<p class="ybpcxf-prop-tab-order-wrap"><label><?php esc_html_e( 'Tab order', 'ybp-cx-form' ); ?><br><input type="number" id="ybpcxf-prop-tab-order" min="1" step="1" class="small-text"></label> <button type="button" class="button-link" id="ybpcxf-tab-order-auto"><?php esc_html_e( 'Automatic', 'ybp-cx-form' ); ?></button></p>
						<p><button type="button" class="button-link-delete" id="ybpcxf-prop-remove"><?php esc_html_e( 'Remove this item', 'ybp-cx-form' ); ?></button></p>
					</div>
				</aside>
			</div>

			<script type="text/html" id="ybpcxf-field-template">
				<?php self::render_field_item( '__INDEX__', array( 'standard' => '', 'library_id' => '', 'type' => 'text', 'key' => '', 'label' => '', 'label_position' => 'top', 'placeholder' => '', 'description' => '', 'choices' => '', 'content' => '', 'width' => '100', 'required' => 0 ), $types ); ?>
			</script>
		</div>
		<?php
	}

	private static function render_field_item( $index, $field, $types ) {
		$field = wp_parse_args(
			$field,
			array(
				'standard' => '', 'library_id' => '', 'type' => 'text', 'key' => '', 'label' => '', 'label_position' => 'top', 'placeholder' => '', 'description' => '', 'choices' => '', 'content' => '', 'width' => '100', 'required' => 0,
				'layout_x' => '', 'layout_y' => '', 'layout_w' => '', 'layout_h' => '', 'min_w' => '', 'min_h' => '',
				'label_x' => '', 'label_y' => '', 'label_w' => '', 'label_h' => '', 'tab_order' => '', 'tab_manual' => 0, 'group_id' => '', 'group_type' => '', 'group_role' => '',
			)
		);
		$type           = sanitize_key( $field['type'] );
		$type_args      = isset( $types[ $type ] ) && is_array( $types[ $type ] ) ? $types[ $type ] : array();
		$designer       = isset( $type_args['designer'] ) && is_array( $type_args['designer'] ) ? $type_args['designer'] : array();
		$name           = 'ybpcxf_fields[' . $index . ']';
		$is_type_locked = ! empty( $field['standard'] ) || ! empty( $field['library_id'] );
		$is_removable   = empty( $field['standard'] );
		$is_input       = ! empty( $type_args['input'] );
		$label_visible  = $is_input && 'hidden' !== (string) $field['label_position'];
		$preview_label  = '' !== trim( (string) $field['label'] ) ? (string) $field['label'] : (string) ( $type_args['label'] ?? $type );
		$default_w      = absint( $field['layout_w'] ) ?: absint( $field['default_w'] ?? 0 ) ?: absint( $designer['w'] ?? 18 );
		$default_h      = absint( $field['layout_h'] ) ?: absint( $field['default_h'] ?? 0 ) ?: absint( $designer['h'] ?? 4 );
		$min_w          = absint( $field['min_w'] ) ?: absint( $designer['min_w'] ?? 8 );
		$min_h          = absint( $field['min_h'] ) ?: absint( $designer['min_h'] ?? 3 );
		$label_w        = absint( $field['label_w'] ) ?: absint( $designer['label_w'] ?? 8 );
		$label_h        = absint( $field['label_h'] ) ?: absint( $designer['label_h'] ?? 2 );
		$layout_ready   = '' !== (string) $field['layout_x'] && '' !== (string) $field['layout_y'];
		?>
		<div class="ybpcxf-field-item" data-index="<?php echo esc_attr( $index ); ?>" data-type-locked="<?php echo $is_type_locked ? '1' : '0'; ?>" data-removable="<?php echo $is_removable ? '1' : '0'; ?>" data-layout-ready="<?php echo $layout_ready ? '1' : '0'; ?>">
			<input type="hidden" name="<?php echo esc_attr( $name . '[standard]' ); ?>" value="<?php echo esc_attr( $field['standard'] ); ?>" class="ybpcxf-field-standard">
			<input type="hidden" name="<?php echo esc_attr( $name . '[library_id]' ); ?>" value="<?php echo esc_attr( $field['library_id'] ); ?>" class="ybpcxf-field-library-id">
			<input type="hidden" name="<?php echo esc_attr( $name . '[key]' ); ?>" value="<?php echo esc_attr( $field['key'] ); ?>" class="ybpcxf-field-key">
			<input type="hidden" name="<?php echo esc_attr( $name . '[type]' ); ?>" value="<?php echo esc_attr( $type ); ?>" class="ybpcxf-field-type">
			<input type="hidden" name="<?php echo esc_attr( $name . '[label]' ); ?>" value="<?php echo esc_attr( $field['label'] ); ?>" class="ybpcxf-field-label">
			<input type="hidden" name="<?php echo esc_attr( $name . '[label_position]' ); ?>" value="<?php echo esc_attr( in_array( (string) $field['label_position'], array( 'top', 'left', 'hidden' ), true ) ? (string) $field['label_position'] : 'top' ); ?>" class="ybpcxf-field-label-position">
			<input type="hidden" name="<?php echo esc_attr( $name . '[width]' ); ?>" value="<?php echo esc_attr( $field['width'] ); ?>" class="ybpcxf-field-width">
			<input type="hidden" name="<?php echo esc_attr( $name . '[placeholder]' ); ?>" value="<?php echo esc_attr( $field['placeholder'] ); ?>" class="ybpcxf-field-placeholder">
			<input type="hidden" name="<?php echo esc_attr( $name . '[description]' ); ?>" value="<?php echo esc_attr( $field['description'] ); ?>" class="ybpcxf-field-description">
			<input type="hidden" name="<?php echo esc_attr( $name . '[required]' ); ?>" value="<?php echo ! empty( $field['required'] ) ? '1' : '0'; ?>" class="ybpcxf-field-required">
			<textarea name="<?php echo esc_attr( $name . '[choices]' ); ?>" class="ybpcxf-field-choices" hidden><?php echo esc_textarea( $field['choices'] ); ?></textarea>
			<textarea name="<?php echo esc_attr( $name . '[content]' ); ?>" class="ybpcxf-field-content" hidden><?php echo esc_textarea( $field['content'] ); ?></textarea>
			<input type="hidden" name="<?php echo esc_attr( $name . '[layout_x]' ); ?>" value="<?php echo esc_attr( $field['layout_x'] ); ?>" class="ybpcxf-layout-x">
			<input type="hidden" name="<?php echo esc_attr( $name . '[layout_y]' ); ?>" value="<?php echo esc_attr( $field['layout_y'] ); ?>" class="ybpcxf-layout-y">
			<input type="hidden" name="<?php echo esc_attr( $name . '[layout_w]' ); ?>" value="<?php echo esc_attr( $default_w ); ?>" class="ybpcxf-layout-w">
			<input type="hidden" name="<?php echo esc_attr( $name . '[layout_h]' ); ?>" value="<?php echo esc_attr( $default_h ); ?>" class="ybpcxf-layout-h">
			<input type="hidden" name="<?php echo esc_attr( $name . '[min_w]' ); ?>" value="<?php echo esc_attr( max( 1, $min_w ) ); ?>" class="ybpcxf-min-w">
			<input type="hidden" name="<?php echo esc_attr( $name . '[min_h]' ); ?>" value="<?php echo esc_attr( max( 1, $min_h ) ); ?>" class="ybpcxf-min-h">
			<input type="hidden" name="<?php echo esc_attr( $name . '[label_x]' ); ?>" value="<?php echo esc_attr( $field['label_x'] ); ?>" class="ybpcxf-label-x">
			<input type="hidden" name="<?php echo esc_attr( $name . '[label_y]' ); ?>" value="<?php echo esc_attr( $field['label_y'] ); ?>" class="ybpcxf-label-y">
			<input type="hidden" name="<?php echo esc_attr( $name . '[label_w]' ); ?>" value="<?php echo esc_attr( $label_w ); ?>" class="ybpcxf-label-w">
			<input type="hidden" name="<?php echo esc_attr( $name . '[label_h]' ); ?>" value="<?php echo esc_attr( $label_h ); ?>" class="ybpcxf-label-h">
			<input type="hidden" name="<?php echo esc_attr( $name . '[tab_order]' ); ?>" value="<?php echo esc_attr( $field['tab_order'] ); ?>" class="ybpcxf-tab-order">
			<input type="hidden" name="<?php echo esc_attr( $name . '[tab_manual]' ); ?>" value="<?php echo ! empty( $field['tab_manual'] ) ? '1' : '0'; ?>" class="ybpcxf-tab-manual">
			<input type="hidden" name="<?php echo esc_attr( $name . '[group_id]' ); ?>" value="<?php echo esc_attr( $field['group_id'] ); ?>" class="ybpcxf-group-id">
			<input type="hidden" name="<?php echo esc_attr( $name . '[group_type]' ); ?>" value="<?php echo esc_attr( $field['group_type'] ); ?>" class="ybpcxf-group-type">
			<input type="hidden" name="<?php echo esc_attr( $name . '[group_role]' ); ?>" value="<?php echo esc_attr( $field['group_role'] ); ?>" class="ybpcxf-group-role">

			<?php if ( $is_input ) : ?>
				<div class="ybpcxf-design-node ybpcxf-design-label-node<?php echo $label_visible ? '' : ' is-hidden-label'; ?>" data-node="label"><span class="ybpcxf-design-label-text"><?php echo esc_html( $preview_label ); ?></span><?php if ( ! empty( $field['required'] ) ) : ?><span class="ybpcxf-preview-required"> *</span><?php endif; ?></div>
			<?php endif; ?>
			<div class="ybpcxf-design-node ybpcxf-design-control-node" data-node="control" data-preview-type="<?php echo esc_attr( $type ); ?>"><span class="ybpcxf-design-control-text"><?php echo esc_html( self::preview_text( $type, $field['content'] ) ); ?></span></div>
		</div>
		<?php
	}

	private static function preview_text( $type, $content = '' ) {
		if ( 'heading' === $type ) {
			return __( 'Heading', 'ybp-cx-form' );
		}
		if ( 'paragraph' === $type ) {
			$text = wp_strip_all_tags( (string) $content );
			return $text ? $text : __( 'Text block', 'ybp-cx-form' );
		}
		if ( 'divider' === $type ) {
			return '────────────';
		}
		if ( 'rowbreak' === $type ) {
			return __( 'New row', 'ybp-cx-form' );
		}
		if ( in_array( $type, array( 'radio', 'checkboxes' ), true ) ) {
			return '○  ' . __( 'Choice', 'ybp-cx-form' ) . '　○  ' . __( 'Choice', 'ybp-cx-form' );
		}
		if ( 'select' === $type ) {
			return '▼ ' . __( 'Please select', 'ybp-cx-form' );
		}
		if ( 'textarea' === $type ) {
			return __( 'Textarea', 'ybp-cx-form' );
		}
		if ( 'acceptance' === $type ) {
			return '□ ' . __( 'Acceptance', 'ybp-cx-form' );
		}
		return '────────────';
	}

	private static function render_page_tab( $post, $settings ) {
		?>
		<section class="ybpcxf-settings-section ybpcxf-form-page-settings">
			<h3><?php esc_html_e( 'Form page', 'ybp-cx-form' ); ?></h3>
			<label><input type="checkbox" name="ybpcxf_settings[dedicated_page]" value="1" <?php checked( ! empty( $settings['dedicated_page'] ) ); ?>> <?php esc_html_e( 'Enable a public form page for this form', 'ybp-cx-form' ); ?></label>
			<p class="description"><?php esc_html_e( 'The form is displayed automatically below this page content. The same form can also be used by shortcode.', 'ybp-cx-form' ); ?></p>

			<h4><?php esc_html_e( 'Page content', 'ybp-cx-form' ); ?></h4>
			<?php
			wp_editor(
				$post->post_content,
				'ybpcxf_page_content_editor',
				array(
					'textarea_name' => 'content',
					'textarea_rows' => 24,
					'editor_height' => 480,
					'media_buttons' => true,
					'teeny'         => false,
				)
			);
			?>

			<?php if ( 'publish' === $post->post_status && ! empty( $settings['dedicated_page'] ) ) : ?>
				<p><a class="button" href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open form page', 'ybp-cx-form' ); ?></a></p>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function render_confirmation_tab( $post, $settings ) {
		$form = new YBPCXF_Form( $post->ID );
		?>
		<section class="ybpcxf-settings-section ybpcxf-template-editor-section">
			<label><input type="checkbox" name="ybpcxf_settings[confirmation_enabled]" value="1" <?php checked( ! empty( $settings['confirmation_enabled'] ) ); ?>> <?php esc_html_e( 'Show a confirmation screen before sending', 'ybp-cx-form' ); ?></label>
			<h4><?php esc_html_e( 'Button labels', 'ybp-cx-form' ); ?></h4>
			<div class="ybpcxf-three-inputs">
				<p><label><?php esc_html_e( 'First button label', 'ybp-cx-form' ); ?><br><input class="widefat" type="text" name="ybpcxf_settings[submit_button]" value="<?php echo esc_attr( $settings['submit_button'] ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Send button label', 'ybp-cx-form' ); ?><br><input class="widefat" type="text" name="ybpcxf_settings[confirm_button]" value="<?php echo esc_attr( $settings['confirm_button'] ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Back button label', 'ybp-cx-form' ); ?><br><input class="widefat" type="text" name="ybpcxf_settings[back_button]" value="<?php echo esc_attr( $settings['back_button'] ); ?>"></label></p>
			</div>
			<h4><?php esc_html_e( 'Confirmation screen', 'ybp-cx-form' ); ?></h4>
			<?php self::render_editor_tag_buttons( $form, 'ybpcxf_confirm_html_editor', array(
				array( 'label' => __( 'Entered values', 'ybp-cx-form' ), 'tag' => '{confirmation_fields}' ),
				array( 'label' => __( 'Back button', 'ybp-cx-form' ), 'tag' => '{back_button}' ),
				array( 'label' => __( 'Send button', 'ybp-cx-form' ), 'tag' => '{send_button}' ),
			) ); ?>
			<?php
			wp_editor(
				$settings['confirm_html'],
				'ybpcxf_confirm_html_editor',
				array(
					'textarea_name' => 'ybpcxf_settings[confirm_html]',
					'textarea_rows' => 24,
					'editor_height' => 480,
					'media_buttons' => true,
					'teeny'         => false,
				)
			);
			?>
		</section>
		<?php
	}

	private static function render_thanks_tab( $post, $settings ) {
		$form = new YBPCXF_Form( $post->ID );
		?>
		<section class="ybpcxf-settings-section ybpcxf-template-editor-section">
			<p><label><?php esc_html_e( 'After sending', 'ybp-cx-form' ); ?><br>
				<select name="ybpcxf_settings[thanks_mode]">
					<option value="screen" <?php selected( $settings['thanks_mode'], 'screen' ); ?>><?php esc_html_e( 'Show the Thanks screen', 'ybp-cx-form' ); ?></option>
					<option value="redirect" <?php selected( $settings['thanks_mode'], 'redirect' ); ?>><?php esc_html_e( 'Redirect to a URL', 'ybp-cx-form' ); ?></option>
				</select>
			</label></p>
			<p><label><?php esc_html_e( 'Back to form button label', 'ybp-cx-form' ); ?><br><input class="regular-text" type="text" name="ybpcxf_settings[thanks_back_button]" value="<?php echo esc_attr( $settings['thanks_back_button'] ); ?>"></label></p>
			<h4><?php esc_html_e( 'Thanks screen', 'ybp-cx-form' ); ?></h4>
			<?php self::render_editor_tag_buttons( $form, 'ybpcxf_thanks_html_editor', array(
				array( 'label' => __( 'Back to form button', 'ybp-cx-form' ), 'tag' => '{back_to_form}' ),
			) ); ?>
			<?php
			wp_editor(
				$settings['thanks_html'],
				'ybpcxf_thanks_html_editor',
				array(
					'textarea_name' => 'ybpcxf_settings[thanks_html]',
					'textarea_rows' => 24,
					'editor_height' => 480,
					'media_buttons' => true,
					'teeny'         => false,
				)
			);
			?>
			<p><label><?php esc_html_e( 'Redirect URL', 'ybp-cx-form' ); ?><br><input class="widefat" type="url" name="ybpcxf_settings[thanks_url]" value="<?php echo esc_attr( $settings['thanks_url'] ); ?>" placeholder="https://example.com/thanks/"></label></p>
		</section>
		<?php
	}

	public static function render_mail_settings( $post ) {
		$form         = new YBPCXF_Form( $post->ID );
		$settings     = $form->get_settings();
		$email_fields = $form->get_email_fields();
		?>
		<p class="description"><?php esc_html_e( 'Choose an item below to insert a readable tag. Experienced users can also type the short form such as {email} directly.', 'ybp-cx-form' ); ?></p>
		<?php self::render_mail_tag_buttons( $form ); ?>
		<div class="ybpcxf-mail-columns">
			<section>
				<h3><?php esc_html_e( 'Administrator notification', 'ybp-cx-form' ); ?></h3>
				<label><input type="checkbox" name="ybpcxf_settings[admin_mail_enabled]" value="1" <?php checked( ! empty( $settings['admin_mail_enabled'] ) ); ?>> <?php esc_html_e( 'Send administrator notification', 'ybp-cx-form' ); ?></label>
				<?php self::mail_text_input( 'admin_to', __( 'To', 'ybp-cx-form' ), $settings['admin_to'], 'admin@example.com' ); ?>
				<?php self::mail_text_input( 'admin_cc', __( 'CC', 'ybp-cx-form' ), $settings['admin_cc'], '' ); ?>
				<?php self::mail_text_input( 'admin_bcc', __( 'BCC', 'ybp-cx-form' ), $settings['admin_bcc'], '' ); ?>
				<?php self::mail_text_input( 'admin_from_name', __( 'From name', 'ybp-cx-form' ), $settings['admin_from_name'], '' ); ?>
				<?php self::mail_text_input( 'admin_from_email', __( 'From email', 'ybp-cx-form' ), $settings['admin_from_email'], '' ); ?>
				<p><label><?php esc_html_e( 'Reply-To field', 'ybp-cx-form' ); ?><br><?php self::email_field_select( 'admin_reply_to_field', $settings['admin_reply_to_field'], $email_fields, __( 'None', 'ybp-cx-form' ) ); ?></label></p>
				<?php self::content_type_select( 'admin_content_type', $settings['admin_content_type'] ?? 'text' ); ?>
				<?php self::mail_text_input( 'admin_subject', __( 'Subject', 'ybp-cx-form' ), $settings['admin_subject'], '', true ); ?>
				<p><label><?php esc_html_e( 'Body', 'ybp-cx-form' ); ?><br><textarea class="widefat ybpcxf-mail-template" rows="12" name="ybpcxf_settings[admin_body]"><?php echo esc_textarea( $settings['admin_body'] ); ?></textarea></label></p>
			</section>
			<section>
				<h3><?php esc_html_e( 'Automatic reply to sender', 'ybp-cx-form' ); ?></h3>
				<label><input type="checkbox" name="ybpcxf_settings[autoreply_enabled]" value="1" <?php checked( ! empty( $settings['autoreply_enabled'] ) ); ?>> <?php esc_html_e( 'Send an automatic reply', 'ybp-cx-form' ); ?></label>
				<p><label><?php esc_html_e( 'Send to email field', 'ybp-cx-form' ); ?><br><?php self::email_field_select( 'autoreply_to_field', $settings['autoreply_to_field'], $email_fields, __( 'Select an email field', 'ybp-cx-form' ) ); ?></label></p>
				<?php self::mail_text_input( 'autoreply_from_name', __( 'From name', 'ybp-cx-form' ), $settings['autoreply_from_name'], '' ); ?>
				<?php self::mail_text_input( 'autoreply_from_email', __( 'From email', 'ybp-cx-form' ), $settings['autoreply_from_email'], '' ); ?>
				<?php self::mail_text_input( 'autoreply_reply_to', __( 'Reply-To email', 'ybp-cx-form' ), $settings['autoreply_reply_to'], '' ); ?>
				<?php self::content_type_select( 'autoreply_content_type', $settings['autoreply_content_type'] ?? 'text' ); ?>
				<?php self::mail_text_input( 'autoreply_subject', __( 'Subject', 'ybp-cx-form' ), $settings['autoreply_subject'], '', true ); ?>
				<p><label><?php esc_html_e( 'Body', 'ybp-cx-form' ); ?><br><textarea class="widefat ybpcxf-mail-template" rows="12" name="ybpcxf_settings[autoreply_body]"><?php echo esc_textarea( $settings['autoreply_body'] ); ?></textarea></label></p>
			</section>
		</div>
		<?php
	}

	private static function core_tag_definitions() {
		return array(
			array( 'key' => 'site_name', 'label' => __( 'Site name', 'ybp-cx-form' ) ),
			array( 'key' => 'site_url', 'label' => __( 'Site URL', 'ybp-cx-form' ) ),
			array( 'key' => 'form_title', 'label' => __( 'Form name', 'ybp-cx-form' ) ),
			array( 'key' => 'form_id', 'label' => __( 'Form ID', 'ybp-cx-form' ) ),
			array( 'key' => 'all_fields', 'label' => __( 'All entered fields', 'ybp-cx-form' ) ),
		);
	}

	private static function field_tag_definitions( YBPCXF_Form $form ) {
		$tags = array();
		foreach ( $form->get_input_fields() as $field ) {
			$key = sanitize_key( $field['key'] ?? '' );
			if ( ! $key ) {
				continue;
			}
			$label  = sanitize_text_field( $field['label'] ?? '' );
			$tags[] = array(
				'key'   => $key,
				'label' => $label ? $label : $key,
			);
		}
		return $tags;
	}

	private static function readable_tag( $label, $key ) {
		$label = str_replace( array( '{', '}', '|' ), '', wp_strip_all_tags( (string) $label ) );
		$key   = sanitize_key( $key );
		return '{' . $label . '|' . $key . '}';
	}

	private static function render_mail_tag_buttons( YBPCXF_Form $form ) {
		?>
		<div class="ybpcxf-tag-groups ybpcxf-mail-tags">
			<div class="ybpcxf-tag-group"><strong><?php esc_html_e( 'Common', 'ybp-cx-form' ); ?></strong><div><?php foreach ( self::core_tag_definitions() as $tag ) : ?><button type="button" class="button ybpcxf-insert-tag" data-tag="<?php echo esc_attr( self::readable_tag( $tag['label'], $tag['key'] ) ); ?>" title="<?php echo esc_attr( '{' . $tag['key'] . '}' ); ?>"><?php echo esc_html( $tag['label'] ); ?></button><?php endforeach; ?></div></div>
			<div class="ybpcxf-tag-group"><strong><?php esc_html_e( 'Form fields', 'ybp-cx-form' ); ?></strong><div class="ybpcxf-dynamic-field-tags"><?php foreach ( self::field_tag_definitions( $form ) as $tag ) : ?><button type="button" class="button ybpcxf-insert-tag" data-tag="<?php echo esc_attr( self::readable_tag( $tag['label'], $tag['key'] ) ); ?>" title="<?php echo esc_attr( '{' . $tag['key'] . '}' ); ?>"><?php echo esc_html( $tag['label'] ); ?></button><?php endforeach; ?></div></div>
		</div>
		<?php
	}

	private static function render_editor_tag_buttons( YBPCXF_Form $form, $editor_id, $special = array() ) {
		?>
		<div class="ybpcxf-editor-tags">
			<strong><?php esc_html_e( 'Insert', 'ybp-cx-form' ); ?></strong>
			<?php foreach ( $special as $tag ) : ?><button type="button" class="button button-small ybpcxf-insert-editor-tag" data-editor="<?php echo esc_attr( $editor_id ); ?>" data-tag="<?php echo esc_attr( $tag['tag'] ); ?>"><?php echo esc_html( $tag['label'] ); ?></button><?php endforeach; ?>
			<?php foreach ( self::field_tag_definitions( $form ) as $tag ) : ?><button type="button" class="button button-small ybpcxf-insert-editor-tag" data-editor="<?php echo esc_attr( $editor_id ); ?>" data-tag="<?php echo esc_attr( self::readable_tag( $tag['label'], $tag['key'] ) ); ?>" title="<?php echo esc_attr( '{' . $tag['key'] . '}' ); ?>"><?php echo esc_html( $tag['label'] ); ?></button><?php endforeach; ?>
		</div>
		<?php
	}

	private static function mail_text_input( $key, $label, $value, $placeholder = '', $template = false ) {
		$class = $template ? 'widefat ybpcxf-mail-template' : 'widefat';
		?>
		<p><label><?php echo esc_html( $label ); ?><br><input class="<?php echo esc_attr( $class ); ?>" type="text" name="ybpcxf_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>"></label></p>
		<?php
	}

	private static function email_field_select( $key, $selected, $fields, $empty_label ) {
		?>
		<select class="ybpcxf-email-field-select" data-empty-label="<?php echo esc_attr( $empty_label ); ?>" name="ybpcxf_settings[<?php echo esc_attr( $key ); ?>]">
			<option value=""><?php echo esc_html( $empty_label ); ?></option>
			<?php foreach ( $fields as $field ) : ?>
				<?php $field_key = sanitize_key( $field['key'] ?? '' ); ?>
				<?php if ( $field_key ) : ?>
					<option value="<?php echo esc_attr( $field_key ); ?>" <?php selected( $selected, $field_key ); ?>><?php echo esc_html( $field['label'] ?: $field_key ); ?></option>
				<?php endif; ?>
			<?php endforeach; ?>
		</select>
		<?php
	}

	private static function content_type_select( $key, $selected ) {
		?>
		<p><label><?php esc_html_e( 'Mail format', 'ybp-cx-form' ); ?><br>
			<select name="ybpcxf_settings[<?php echo esc_attr( $key ); ?>]">
				<option value="text" <?php selected( $selected, 'text' ); ?>><?php esc_html_e( 'Plain text', 'ybp-cx-form' ); ?></option>
				<option value="html" <?php selected( $selected, 'html' ); ?>>HTML</option>
			</select>
		</label></p>
		<?php
	}

	public static function render_usage( $post ) {
		$form      = new YBPCXF_Form( $post->ID );
		$settings  = $form->get_settings();
		$shortcode = '[ybpcxf_form id="' . absint( $post->ID ) . '"]';
		?>
		<p><strong><?php esc_html_e( 'Shortcode', 'ybp-cx-form' ); ?></strong></p>
		<input class="widefat" type="text" readonly value="<?php echo esc_attr( $shortcode ); ?>" onclick="this.select();">
		<p class="description"><?php esc_html_e( 'The same form can be used on its form page and by shortcode at the same time.', 'ybp-cx-form' ); ?></p>
		<?php if ( ! empty( $settings['dedicated_page'] ) && 'publish' === $post->post_status ) : ?>
			<p><a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open form page', 'ybp-cx-form' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	public static function save_form( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Field values are sanitized by sanitize_fields() before storage.
		$fields = isset( $_POST['ybpcxf_fields'] ) && is_array( $_POST['ybpcxf_fields'] ) ? wp_unslash( $_POST['ybpcxf_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, '_ybpcxf_fields', self::sanitize_fields( $fields ) );

		$layout = isset( $_POST['ybpcxf_layout'] ) && is_array( $_POST['ybpcxf_layout'] ) ? wp_unslash( $_POST['ybpcxf_layout'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, '_ybpcxf_layout', self::sanitize_layout( $layout ) );

		// Settings are sanitized by sanitize_settings() before storage.
		$settings = isset( $_POST['ybpcxf_settings'] ) && is_array( $_POST['ybpcxf_settings'] ) ? wp_unslash( $_POST['ybpcxf_settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$existing = get_post_meta( $post_id, '_ybpcxf_settings', true );
		$protected = is_array( $existing ) ? array_intersect_key( $existing, array( 'spam_standard_enabled' => true, 'spam_rules' => true ) ) : array();
		update_post_meta( $post_id, '_ybpcxf_settings', self::sanitize_settings( $settings ) + $protected );

		$is_new_form = isset( $_POST['ybpcxf_is_new_form'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['ybpcxf_is_new_form'] ) );
		$template_slug = isset( $_POST['ybpcxf_template_slug'] ) ? sanitize_title( wp_unslash( $_POST['ybpcxf_template_slug'] ) ) : '';
		if ( $is_new_form && $template_slug ) {
			$current = get_post( $post_id );
			if ( $current instanceof WP_Post ) {
				$slug_status = in_array( $current->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ? 'publish' : $current->post_status;
				$unique_slug = wp_unique_post_slug( $template_slug, $post_id, $slug_status, $current->post_type, $current->post_parent );
				if ( $unique_slug && $unique_slug !== $current->post_name ) {
					remove_action( 'save_post_ybpcxf_form', array( __CLASS__, 'save_form' ), 10 );
					wp_update_post( array( 'ID' => $post_id, 'post_name' => $unique_slug ) );
					add_action( 'save_post_ybpcxf_form', array( __CLASS__, 'save_form' ), 10, 2 );
				}
			}
		}

	}

	private static function sanitize_layout( $layout ) {
		$layout = is_array( $layout ) ? $layout : array();
		return array(
			'version'           => 2,
			'revision'          => YBPCXF_Layout_Migrator::LAYOUT_REVISION,
			'width'             => min( 1000, max( 24, absint( $layout['width'] ?? 48 ) ) ),
			'height'            => min( 10000, max( 8, absint( $layout['height'] ?? 40 ) ) ),
			'recommended_width' => min( 1000, max( 24, absint( $layout['recommended_width'] ?? 48 ) ) ),
		);
	}

	private static function sanitize_fields( $fields ) {
		$types          = YBPCXF_Field_Types::get_all();
		$definitions    = YBPCXF_Form::get_standard_field_definitions();
		$library        = YBPCXF_Field_Library::get_all();
		$reserved       = array();
		$library_by_key = array();
		$clean          = array();
		$used_keys      = array();
		$standard_seen  = array();
		$library_seen   = array();

		foreach ( $definitions as $standard_id => $definition ) {
			$standard_id = sanitize_key( $standard_id );
			if ( '' === $standard_id || ! is_array( $definition ) ) {
				continue;
			}
			$key = sanitize_key( $definition['key'] ?? $standard_id );
			if ( '' !== $key ) {
				$reserved[ $key ] = 'standard:' . $standard_id;
			}
		}

		foreach ( $library as $library_id => $definition ) {
			$library_id = sanitize_key( $library_id );
			if ( '' === $library_id || ! is_array( $definition ) ) {
				continue;
			}
			$key = sanitize_key( $definition['key'] ?? '' );
			if ( '' !== $key ) {
				$reserved[ $key ]       = 'library:' . $library_id;
				$library_by_key[ $key ] = $library_id;
			}
		}

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$standard_id = sanitize_key( $field['standard'] ?? '' );
			$library_id  = sanitize_key( $field['library_id'] ?? '' );
			$is_standard = '' !== $standard_id && isset( $definitions[ $standard_id ] ) && is_array( $definitions[ $standard_id ] );
			$is_library  = '' !== $library_id && isset( $library[ $library_id ] ) && is_array( $library[ $library_id ] );
			$group_id    = sanitize_key( $field['group_id'] ?? '' );
			$group_type  = sanitize_key( $field['group_type'] ?? '' );
			$is_compound_part = '' !== $group_id && '' !== $group_type;

			if ( $is_standard ) {
				if ( isset( $standard_seen[ $standard_id ] ) ) {
					continue;
				}
				$definition                    = $definitions[ $standard_id ];
				$type                          = sanitize_key( $definition['type'] ?? 'text' );
				$key                           = sanitize_key( $definition['key'] ?? $standard_id );
				$library_id                    = '';
				$standard_seen[ $standard_id ] = true;
			} else {
				$standard_id = '';
				if ( $is_library ) {
					if ( isset( $library_seen[ $library_id ] ) ) {
						continue;
					}
					$definition                  = $library[ $library_id ];
					$type                        = sanitize_key( $definition['type'] ?? 'text' );
					$key                         = sanitize_key( $definition['key'] ?? '' );
					$library_seen[ $library_id ] = true;
				} else {
					$type = sanitize_key( $field['type'] ?? 'text' );
					$key  = sanitize_key( $field['key'] ?? '' );

					if ( '' !== $key && isset( $library_by_key[ $key ] ) ) {
						$candidate_id = $library_by_key[ $key ];
						$candidate    = $library[ $candidate_id ];
						if ( $type === sanitize_key( $candidate['type'] ?? '' ) && ! isset( $library_seen[ $candidate_id ] ) ) {
							$library_id                  = $candidate_id;
							$is_library                  = true;
							$library_seen[ $library_id ] = true;
						}
					}
				}
			}

			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}

			if ( ! empty( $types[ $type ]['input'] ) ) {
				if ( '' === $key ) {
					$key = 'field_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
				}

				if ( ! $is_standard && ! $is_library && isset( $reserved[ $key ] ) ) {
					$key = 'field_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
				}

				$base = $key;
				$n    = 2;
				while ( in_array( $key, $used_keys, true ) ) {
					$key = $base . '_' . $n;
					$n++;
				}
				$used_keys[] = $key;

				if ( ! $is_standard && ! $is_library && ! $is_compound_part ) {
					$library_id = YBPCXF_Field_Library::make_custom_id( $key );
				}
			} else {
				$key         = '';
				$standard_id = '';
				$library_id  = '';
			}

			$width = (string) ( $field['width'] ?? '100' );
			if ( ! in_array( $width, array( '100', '75', '66', '50', '33', '25' ), true ) ) {
				$width = '100';
			}
			$label_position = (string) ( $field['label_position'] ?? 'top' );
			if ( ! in_array( $label_position, array( 'top', 'left', 'hidden' ), true ) ) {
				$label_position = 'top';
			}

			$type_designer = isset( $types[ $type ]['designer'] ) && is_array( $types[ $type ]['designer'] ) ? $types[ $type ]['designer'] : array();
			$layout_w = min( 1000, max( 1, absint( $field['layout_w'] ?? ( $type_designer['w'] ?? 18 ) ) ) );
			$layout_h = min( 1000, max( 1, absint( $field['layout_h'] ?? ( $type_designer['h'] ?? 4 ) ) ) );
			$min_w    = min( $layout_w, max( 1, absint( $field['min_w'] ?? ( $type_designer['min_w'] ?? 8 ) ) ) );
			$min_h    = min( $layout_h, max( 1, absint( $field['min_h'] ?? ( $type_designer['min_h'] ?? 3 ) ) ) );
			$label_w  = min( 1000, max( 0, absint( $field['label_w'] ?? ( $type_designer['label_w'] ?? 8 ) ) ) );
			$label_h  = min( 1000, max( 0, absint( $field['label_h'] ?? ( $type_designer['label_h'] ?? 2 ) ) ) );
			$clean[] = array(
				'standard'       => $standard_id,
				'library_id'     => $library_id,
				'type'           => $type,
				'key'            => $key,
				'label'          => sanitize_text_field( $field['label'] ?? '' ),
				'label_position' => $label_position,
				'placeholder'    => sanitize_text_field( $field['placeholder'] ?? '' ),
				'description'    => sanitize_text_field( $field['description'] ?? '' ),
				'choices'        => sanitize_textarea_field( $field['choices'] ?? '' ),
				'content'        => wp_kses_post( $field['content'] ?? '' ),
				'required'       => ! empty( $field['required'] ) ? 1 : 0,
				'layout_x'       => min( 10000, absint( $field['layout_x'] ?? 0 ) ),
				'layout_y'       => min( 10000, absint( $field['layout_y'] ?? 0 ) ),
				'layout_w'       => $layout_w,
				'layout_h'       => $layout_h,
				'min_w'          => $min_w,
				'min_h'          => $min_h,
				'label_x'        => min( 10000, absint( $field['label_x'] ?? 0 ) ),
				'label_y'        => min( 10000, absint( $field['label_y'] ?? 0 ) ),
				'label_w'        => $label_w,
				'label_h'        => $label_h,
				'tab_order'      => min( 9999, max( 0, absint( $field['tab_order'] ?? 0 ) ) ),
				'tab_manual'     => ! empty( $field['tab_manual'] ) ? 1 : 0,
				'group_id'       => $group_id,
				'group_type'     => $group_type,
				'group_role'     => sanitize_key( $field['group_role'] ?? '' ),
			);
		}

		$clean = apply_filters( 'ybpcxf_sanitized_fields', $clean, $fields );
		$clean = YBPCXF_Form::ensure_standard_fields( is_array( $clean ) ? $clean : array() );
		YBPCXF_Field_Library::remember_custom_fields( $clean );
		return $clean;
	}

	private static function sanitize_settings( $settings ) {
		$clean = array();
		$clean['dedicated_page']         = ! empty( $settings['dedicated_page'] ) ? 1 : 0;
		$clean['confirmation_enabled']   = ! empty( $settings['confirmation_enabled'] ) ? 1 : 0;
		$clean['confirm_title']          = sanitize_text_field( $settings['confirm_title'] ?? '' );
		$clean['confirm_html']           = wp_kses_post( $settings['confirm_html'] ?? '' );
		$clean['confirm_button']         = sanitize_text_field( $settings['confirm_button'] ?? '' );
		$clean['back_button']            = sanitize_text_field( $settings['back_button'] ?? '' );
		$clean['submit_button']          = sanitize_text_field( $settings['submit_button'] ?? '' );
		$clean['thanks_mode']            = in_array( $settings['thanks_mode'] ?? 'screen', array( 'screen', 'redirect' ), true ) ? $settings['thanks_mode'] : 'screen';
		$clean['thanks_title']           = sanitize_text_field( $settings['thanks_title'] ?? '' );
		$clean['thanks_body']            = wp_kses_post( $settings['thanks_body'] ?? '' );
		$clean['thanks_html']            = wp_kses_post( $settings['thanks_html'] ?? '' );
		$clean['thanks_back_button']     = sanitize_text_field( $settings['thanks_back_button'] ?? '' );
		$clean['thanks_url']             = esc_url_raw( $settings['thanks_url'] ?? '' );
		$clean['admin_mail_enabled']     = ! empty( $settings['admin_mail_enabled'] ) ? 1 : 0;
		$clean['admin_to']               = sanitize_text_field( $settings['admin_to'] ?? '' );
		$clean['admin_cc']               = sanitize_text_field( $settings['admin_cc'] ?? '' );
		$clean['admin_bcc']              = sanitize_text_field( $settings['admin_bcc'] ?? '' );
		$clean['admin_from_name']        = sanitize_text_field( $settings['admin_from_name'] ?? '' );
		$clean['admin_from_email']       = sanitize_email( $settings['admin_from_email'] ?? '' );
		$clean['admin_reply_to_field']   = sanitize_key( $settings['admin_reply_to_field'] ?? '' );
		$clean['admin_content_type']     = 'html' === ( $settings['admin_content_type'] ?? 'text' ) ? 'html' : 'text';
		$clean['admin_subject']          = sanitize_text_field( $settings['admin_subject'] ?? '' );
		$clean['admin_body']             = 'html' === $clean['admin_content_type'] ? wp_kses_post( $settings['admin_body'] ?? '' ) : sanitize_textarea_field( $settings['admin_body'] ?? '' );
		$clean['autoreply_enabled']      = ! empty( $settings['autoreply_enabled'] ) ? 1 : 0;
		$clean['autoreply_to_field']     = sanitize_key( $settings['autoreply_to_field'] ?? '' );
		$clean['autoreply_from_name']    = sanitize_text_field( $settings['autoreply_from_name'] ?? '' );
		$clean['autoreply_from_email']   = sanitize_email( $settings['autoreply_from_email'] ?? '' );
		$clean['autoreply_reply_to']     = sanitize_email( $settings['autoreply_reply_to'] ?? '' );
		$clean['autoreply_content_type'] = 'html' === ( $settings['autoreply_content_type'] ?? 'text' ) ? 'html' : 'text';
		$clean['autoreply_subject']      = sanitize_text_field( $settings['autoreply_subject'] ?? '' );
		$clean['autoreply_body']         = 'html' === $clean['autoreply_content_type'] ? wp_kses_post( $settings['autoreply_body'] ?? '' ) : sanitize_textarea_field( $settings['autoreply_body'] ?? '' );

		return apply_filters( 'ybpcxf_sanitized_settings', $clean, $settings );
	}

	public static function row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'ybpcxf_form' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$url = wp_nonce_url(
			admin_url( 'admin.php?action=ybpcxf_duplicate_form&post=' . absint( $post->ID ) ),
			'ybpcxf_duplicate_form'
		);
		$actions['ybpcxf_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'ybp-cx-form' ) . '</a>';
		return $actions;
	}

	public static function duplicate_form() {
		check_admin_referer( 'ybpcxf_duplicate_form' );
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this form.', 'ybp-cx-form' ) );
		}

		$source = get_post( $post_id );
		if ( ! $source instanceof WP_Post || 'ybpcxf_form' !== $source->post_type ) {
			wp_die( esc_html__( 'The form could not be found.', 'ybp-cx-form' ) );
		}

		$new_id = wp_insert_post(
			array(
				'post_type'    => 'ybpcxf_form',
				'post_status'  => 'draft',
				/* translators: %s: Original form title. */
				'post_title'   => sprintf( __( '%s (Copy)', 'ybp-cx-form' ), $source->post_title ),
				'post_content' => $source->post_content,
				'post_excerpt' => $source->post_excerpt,
			),
			true
		);
		if ( is_wp_error( $new_id ) || ! $new_id ) {
			wp_die( esc_html__( 'The form could not be duplicated.', 'ybp-cx-form' ) );
		}

		foreach ( array( '_ybpcxf_fields', '_ybpcxf_settings', '_thumbnail_id' ) as $meta_key ) {
			$value = get_post_meta( $post_id, $meta_key, true );
			if ( '' !== $value && null !== $value ) {
				update_post_meta( $new_id, $meta_key, $value );
			}
		}

		do_action( 'ybpcxf_form_duplicated', $new_id, $post_id );
		wp_safe_redirect( admin_url( 'post.php?post=' . absint( $new_id ) . '&action=edit' ) );
		exit;
	}

	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['ybpcxf_shortcode'] = __( 'Shortcode', 'ybp-cx-form' );
				$new['ybpcxf_page']      = __( 'Form page', 'ybp-cx-form' );
			}
		}
		return $new;
	}

	public static function column_content( $column, $post_id ) {
		if ( 'ybpcxf_shortcode' === $column ) {
			echo '<code>[ybpcxf_form id=&quot;' . esc_html( (string) absint( $post_id ) ) . '&quot;]</code>';
		}
		if ( 'ybpcxf_page' === $column ) {
			$form     = new YBPCXF_Form( $post_id );
			$settings = $form->get_settings();
			if ( ! empty( $settings['dedicated_page'] ) && 'publish' === get_post_status( $post_id ) ) {
				echo '<a href="' . esc_url( get_permalink( $post_id ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open', 'ybp-cx-form' ) . '</a>';
			} else {
				echo esc_html__( 'Disabled', 'ybp-cx-form' );
			}
		}
	}

	public static function updated_messages( $messages ) {
		$messages['ybpcxf_form'] = array(
			0  => '',
			1  => __( 'Form updated.', 'ybp-cx-form' ),
			2  => __( 'Custom field updated.', 'ybp-cx-form' ),
			3  => __( 'Custom field deleted.', 'ybp-cx-form' ),
			4  => __( 'Form updated.', 'ybp-cx-form' ),
			5  => __( 'Form restored from revision.', 'ybp-cx-form' ),
			6  => __( 'Form published.', 'ybp-cx-form' ),
			7  => __( 'Form saved.', 'ybp-cx-form' ),
			8  => __( 'Form submitted.', 'ybp-cx-form' ),
			9  => __( 'Form scheduled.', 'ybp-cx-form' ),
			10 => __( 'Form draft updated.', 'ybp-cx-form' ),
		);
		return $messages;
	}
}
