<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Post_Type {
	private static $hooks_registered = false;

	public static function init() {
		if ( self::$hooks_registered ) {
			return;
		}
		self::$hooks_registered = true;

		add_filter( 'post_type_link', array( __CLASS__, 'filter_permalink' ), 10, 2 );
		add_filter( 'get_sample_permalink', array( __CLASS__, 'filter_sample_permalink' ), 10, 5 );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'disable_block_editor' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'ensure_unique_root_slug' ), 10, 2 );
		add_action( 'parse_request', array( __CLASS__, 'resolve_root_form_request' ), 20 );
	}

	public static function register() {
		$labels = array(
			'name'               => __( 'Contact X Forms', 'ybp-cx-form' ),
			'singular_name'      => __( 'Form', 'ybp-cx-form' ),
			'menu_name'          => __( 'Contact X Form', 'ybp-cx-form' ),
			'add_new'            => __( 'Add New', 'ybp-cx-form' ),
			'add_new_item'       => __( 'Add New Form', 'ybp-cx-form' ),
			'edit_item'          => __( 'Edit Form', 'ybp-cx-form' ),
			'new_item'           => __( 'New Form', 'ybp-cx-form' ),
			'view_item'          => __( 'View Form Page', 'ybp-cx-form' ),
			'search_items'       => __( 'Search Forms', 'ybp-cx-form' ),
			'not_found'          => __( 'No forms found.', 'ybp-cx-form' ),
			'not_found_in_trash' => __( 'No forms found in Trash.', 'ybp-cx-form' ),
		);

		register_post_type(
			'ybpcxf_form',
			array(
				'labels'              => $labels,
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'menu_icon'           => 'dashicons-feedback',
				'supports'            => array( 'title', 'thumbnail', 'revisions' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Keep the Contact X Form editor experience consistent regardless of
	 * whether the site uses the block editor for posts and pages.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        Post type.
	 * @return bool
	 */
	public static function disable_block_editor( $use_block_editor, $post_type ) {
		if ( 'ybpcxf_form' === $post_type ) {
			return false;
		}
		return $use_block_editor;
	}

	/**
	 * Give dedicated form pages root-level URLs such as /contact/.
	 *
	 * @param string  $post_link Generated post link.
	 * @param WP_Post $post      Post object.
	 * @return string
	 */
	public static function filter_permalink( $post_link, $post ) {
		if ( ! $post instanceof WP_Post || 'ybpcxf_form' !== $post->post_type || '' === $post->post_name ) {
			return $post_link;
		}

		// Drafts and pending forms must keep WordPress' query-based preview URL.
		// Root-level public URLs are used only after the page can be queried publicly.
		if ( 'publish' !== $post->post_status ) {
			return $post_link;
		}

		return home_url( user_trailingslashit( $post->post_name ) );
	}

	/**
	 * Make the standard WordPress permalink editor show the root-level form URL.
	 * This keeps slug editing in the same place and with the same controls as
	 * ordinary posts/pages instead of rendering a second plugin-specific editor.
	 *
	 * @param array   $permalink Sample permalink tuple.
	 * @param int     $post_id   Post ID.
	 * @param string  $title     Proposed title.
	 * @param string  $name      Proposed slug.
	 * @param WP_Post $post      Post object.
	 * @return array
	 */
	public static function filter_sample_permalink( $permalink, $post_id, $title, $name, $post ) {
		if ( ! $post instanceof WP_Post || 'ybpcxf_form' !== $post->post_type ) {
			return $permalink;
		}

		$slug = '' !== (string) $name ? sanitize_title( $name ) : sanitize_title( $post->post_name );
		if ( '' === $slug ) {
			$slug = sanitize_title( $title ? $title : $post->post_title );
		}
		if ( '' === $slug ) {
			$slug = 'form-' . absint( $post_id );
		}

		return array( home_url( '/%postname%/' ), $slug );
	}

	/**
	 * Prevent a form's root slug from taking over another public post/page URL.
	 * WordPress normally scopes CPT slug uniqueness to the CPT; root URLs need a
	 * wider uniqueness check.
	 *
	 * @param array $data    Processed post data.
	 * @param array $postarr Original post array.
	 * @return array
	 */
	public static function ensure_unique_root_slug( $data, $postarr ) {
		if ( 'ybpcxf_form' !== ( $data['post_type'] ?? '' ) || empty( $data['post_name'] ) ) {
			return $data;
		}
		if ( in_array( $data['post_status'] ?? '', array( 'auto-draft', 'inherit' ), true ) ) {
			return $data;
		}

		$post_id   = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;
		$base_slug = sanitize_title( $data['post_name'] );
		$candidate = $base_slug;
		$suffix    = 2;

		while ( self::root_slug_exists( $candidate, $post_id ) ) {
			$candidate = $base_slug . '-' . $suffix;
			++$suffix;
		}

		$data['post_name'] = $candidate;
		return $data;
	}

	private static function root_slug_exists( $slug, $exclude_id ) {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		if ( ! in_array( 'ybpcxf_form', $post_types, true ) ) {
			$post_types[] = 'ybpcxf_form';
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'name'                   => sanitize_title( $slug ),
				'post__not_in'           => $exclude_id ? array( $exclude_id ) : array(),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return ! empty( $query->posts );
	}

	/**
	 * Resolve a root-level form URL without introducing a /contact-form/ base.
	 * This avoids rewrite-rule flushing when a form slug changes.
	 *
	 * @param WP $wp WordPress request object.
	 */
	public static function resolve_root_form_request( $wp ) {
		if ( is_admin() || ! $wp instanceof WP ) {
			return;
		}

		$request = trim( (string) $wp->request, '/' );
		if ( '' === $request || false !== strpos( $request, '/' ) ) {
			return;
		}

		$slug = sanitize_title( rawurldecode( $request ) );
		if ( '' === $slug || $slug !== $request ) {
			return;
		}

		$form_post = get_page_by_path( $slug, OBJECT, 'ybpcxf_form' );
		if ( ! $form_post instanceof WP_Post || 'publish' !== $form_post->post_status ) {
			return;
		}

		$form = ybpcxf_get_form( $form_post->ID );
		if ( ! $form ) {
			return;
		}
		$settings = $form->get_settings();
		if ( empty( $settings['dedicated_page'] ) ) {
			return;
		}

		if ( self::root_slug_exists( $slug, $form_post->ID ) ) {
			return;
		}

		$wp->query_vars['post_type'] = 'ybpcxf_form';
		$wp->query_vars['name']      = $slug;
		unset( $wp->query_vars['pagename'], $wp->query_vars['page_id'], $wp->query_vars['attachment'], $wp->query_vars['attachment_id'], $wp->query_vars['error'] );
	}
}
