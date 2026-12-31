<?php
/**
 * PRC Attachments Inspector
 *
 * @package PRC\Platform\Attachments_Inspector
 */

namespace PRC\Platform\Attachments_Inspector;

use PRC\Platform\User_Accounts\Protected_Files;
use WP_Error;
use WP_REST_Request;

/**
 * The attachment report class.
 */
class Attachment_Report {

	/**
	 * The handle for the attachment report editor asset.
	 *
	 * @var string
	 */
	public static $handle = 'prc-platform-attachment-report';

	/**
	 * Maximum child posts a report covers.
	 *
	 * @var int
	 */
	private const CHILD_LIMIT = 25;

	/**
	 * Child posts to load per query while looking for readable ones.
	 *
	 * @var int
	 */
	private const CHILD_BATCH_SIZE = 100;

	/**
	 * Most queries per status, because the report is a public route.
	 *
	 * @var int
	 */
	private const CHILD_MAX_BATCHES = 5;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $loader       The loader object.
	 */
	public function __construct( $loader ) {
		$this->init( $loader );
	}

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $loader       The loader object.
	 */
	public function init( $loader = null ) {
		if ( null !== $loader ) {
			$loader->add_filter( 'query_vars', $this, 'register_query_vars' );
			$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_frontend_assets' );
			$loader->add_filter( 'the_content', $this, 'add_report_to_content' );
			$loader->add_action( 'admin_enqueue_scripts', $this, 'register_assets' );
			$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_dataviews_assets', 25 );
			$loader->add_action( 'rest_api_init', $this, 'register_endpoint' );
		}
	}

	/**
	 * Load the attachments report UI on shared DataViews admin lists.
	 *
	 * @param string $hook_suffix Admin hook.
	 */
	public function enqueue_dataviews_assets( $hook_suffix ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! wp_script_is( 'prc-wp-admin-dataview', 'enqueued' ) ) {
			return;
		}

		// Priority-10 register_assets usually already registered this handle.
		// wp_register_script() returns false when present, so do not treat that
		// as failure — just ensure the shell dependency and enqueue.
		$registered = $this->register_assets();
		if ( is_wp_error( $registered ) ) {
			return;
		}

		$script = wp_scripts()->query( self::$handle );
		if ( is_object( $script ) && ! in_array( 'prc-wp-admin-dataview', $script->deps, true ) ) {
			$script->deps[] = 'prc-wp-admin-dataview';
		}

		wp_enqueue_script( self::$handle );
		wp_enqueue_style( self::$handle );
	}

	/**
	 * Register the query vars.
	 *
	 * @since    1.0.0
	 * @param    array $vars The query vars.
	 * @return   array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'attachmentsReport';
		return $vars;
	}

	/**
	 * Register the assets.
	 *
	 * @since    1.0.0
	 */
	public function register_assets() {
		// Already registered (e.g. priority-10 admin_enqueue + later callers).
		if ( wp_script_is( self::$handle, 'registered' ) && wp_style_is( self::$handle, 'registered' ) ) {
			return true;
		}

		$asset_file = include plugin_dir_path( __FILE__ ) . 'build/index.asset.php';
		$asset_slug = self::$handle;
		$script_src = plugin_dir_url( __FILE__ ) . 'build/index.js';
		$style_src  = plugin_dir_url( __FILE__ ) . 'build/style-index.css';

		$script_dependencies = array_merge(
			$asset_file['dependencies'],
			array( 'media-editor' )
		);

		$script = wp_register_script(
			$asset_slug,
			$script_src,
			$script_dependencies,
			$asset_file['version'],
			true
		);

		$style = wp_register_style(
			$asset_slug,
			$style_src,
			array( 'wp-components' ),
			$asset_file['version']
		);

		if ( ! $script || ! $style ) {
			return new WP_Error( self::$handle, 'Failed to register all assets' );
		}

		return true;
	}

	/**
	 * Enqueue the block plugin assets.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_block_plugin_assets() {
		$registered = $this->register_assets();
		if ( is_admin() && ! is_wp_error( $registered ) ) {
			wp_enqueue_script( self::$handle );
			wp_enqueue_style( self::$handle );
		}
	}

	/**
	 * Enqueue the frontend assets.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_frontend_assets() {
		$registered = $this->register_assets();
		if ( ! is_admin() && ! is_wp_error( $registered ) && get_query_var(
			'attachmentsReport',
			false
		) ) {
			wp_enqueue_script( self::$handle );
			wp_enqueue_style( self::$handle );
		}
	}

	/**
	 * Add the attachment report to the content.
	 *
	 * @since    1.0.0
	 * @param    string $post_content The post content.
	 * @return   string
	 */
	public function add_report_to_content( $post_content ) {
		if ( get_query_var( 'attachmentsReport', false ) ) {
			$post_id      = get_the_ID();
			$post_type    = get_post_type( $post_id );
			$post_content = '<div id="js-prc-attachments-report-frontend" data-postType="' . $post_type . '" data-postId="' . $post_id . '"></div>';
		}
		return $post_content;
	}

	/**
	 * Adds the attachment report endpoint to the REST API
	 *
	 * @hook rest_api_init
	 */
	public function register_endpoint() {
		register_rest_route(
			'prc-api/v3',
			'/attachments-report/get/(?P<post_id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_attachments_restfully' ),
				'args'                => array(
					'mime_type'        => array(
						'validate_callback' => function ( $param, $request, $key ) {
							return is_string( $param );
						},
						'default'           => 'all',
					),
					'include_children' => array(
						'validate_callback' => function ( $param, $request, $key ) {
							return is_bool( $param );
						},
						'default'           => true,
					),
				),
				'permission_callback' => array( $this, 'can_get_report' ),
			)
		);
	}

	/**
	 * Permission check for the report endpoint.
	 *
	 * `get_report_post_id()` moves to the parent only when the user can read
	 * it, so read access to the requested post is enough.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return bool
	 */
	public function can_get_report( WP_REST_Request $request ): bool {
		return self::can_read_attachments( (int) $request->get_param( 'post_id' ) );
	}

	/**
	 * Whether the current visitor can read a post, and so its attachments.
	 *
	 * Published posts stay readable while logged out, because the front-end
	 * report is public. `read_post` alone is not enough: it refuses every
	 * logged-out visitor, and it allows any user on a published post that has a
	 * password or a private post type.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function can_read_attachments( int $post_id ): bool {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return false;
		}

		// WordPress ignores the parent's password, post type and trash status
		// when it resolves `inherit`, so check the parent itself.
		if ( 'attachment' === $post->post_type && 'inherit' === $post->post_status && get_post_status( $post->post_parent ) ) {
			return self::can_read_attachments( $post->post_parent );
		}

		if ( post_password_required( $post ) || ! is_post_type_viewable( $post->post_type ) ) {
			return current_user_can( 'edit_post', $post->ID );
		}

		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * The child posts a report covers: the newest ones the current visitor can
	 * read, up to the limit.
	 *
	 * Unreadable children do not count toward the limit, so they cannot push
	 * readable ones out of the report. Published children and drafts are queried
	 * separately, so many unreadable drafts cannot hide a published child.
	 *
	 * @param int $post_id Parent post ID.
	 * @return \WP_Post[]
	 */
	public static function get_readable_children( int $post_id ): array {
		$children = self::query_readable_children( $post_id, 'publish' );
		if ( is_user_logged_in() ) {
			$children = array_merge( $children, self::query_readable_children( $post_id, 'draft' ) );
			usort( $children, static fn( $a, $b ) => array( $b->post_date, $b->ID ) <=> array( $a->post_date, $a->ID ) );
		}

		return array_slice( $children, 0, self::CHILD_LIMIT );
	}

	/**
	 * The newest readable child posts with one status, up to the limit.
	 *
	 * The search stops after `CHILD_MAX_BATCHES` queries, so a readable child
	 * that is older than that many others is left out.
	 *
	 * @param int    $post_id Parent post ID.
	 * @param string $status  Post status.
	 * @return \WP_Post[]
	 */
	private static function query_readable_children( int $post_id, string $status ): array {
		$post_type = get_post_type( $post_id );
		$readable  = array();
		if ( ! $post_type ) {
			return $readable;
		}

		for ( $batch_index = 0; $batch_index < self::CHILD_MAX_BATCHES; $batch_index++ ) {
			$batch = get_children(
				array(
					'post_parent' => $post_id,
					'post_type'   => $post_type,
					'post_status' => $status,
					'numberposts' => self::CHILD_BATCH_SIZE,
					'offset'      => $batch_index * self::CHILD_BATCH_SIZE,
					// The ID breaks ties, so no child is skipped between batches.
					'orderby'     => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
				)
			);
			foreach ( $batch as $child ) {
				if ( ! self::can_read_attachments( $child->ID ) ) {
					continue;
				}
				$readable[] = $child;
				if ( count( $readable ) >= self::CHILD_LIMIT ) {
					return $readable;
				}
			}
			if ( count( $batch ) < self::CHILD_BATCH_SIZE ) {
				break;
			}
		}

		return $readable;
	}

	/**
	 * The post a report covers: the parent of a child post when the current
	 * visitor can read that parent, or else the requested post.
	 *
	 * @param int $post_id Requested post ID.
	 * @return int
	 */
	private function get_report_post_id( int $post_id ): int {
		$parent_id = (int) wp_get_post_parent_id( $post_id );

		return self::can_read_attachments( $parent_id ) ? $parent_id : $post_id;
	}

	/**
	 * Returns an array of attachments, including their caption, description, and alt text for a given post object.
	 *
	 * @param mixed $post_id   Post ID.
	 * @param mixed $mime_type Mime type filter, or `all`.
	 * @return array
	 */
	public function get_attachments_by_post_id( $post_id, $mime_type = 'image' ) {
		$attachments = get_attached_media( 'all' === $mime_type ? '' : $mime_type, $post_id );
		if ( empty( $attachments ) ) {
			return array();
		}

		$new_attachments = array();
		foreach ( $attachments as $attachment ) {
			if ( ! str_starts_with( $attachment->post_mime_type, 'image/' ) ) {
				continue;
			}

			// An `inherit` attachment follows its post, which the caller checked.
			// `read_post` would hide it from a draft's author when someone else uploaded it.
			if ( 'inherit' !== $attachment->post_status && ! self::can_read_attachments( $attachment->ID ) ) {
				continue;
			}

			$meta   = get_post_meta( $attachment->ID, '_wp_attachment_metadata', true );
			$width  = 0;
			$height = 0;
			if ( ! empty( $meta ) ) {
				$width  = array_key_exists( 'width', $meta ) ? $meta['width'] : null;
				$height = array_key_exists( 'height', $meta ) ? $meta['height'] : null;
			}
			if ( class_exists( Protected_Files::class ) && Protected_Files::hides_url( $attachment->ID ) ) {
				continue;
			}
			$new_attachments[] = array(
				'id'           => $attachment->ID,
				'type'         => 'image',
				'title'        => $attachment->post_title,
				'caption'      => $attachment->post_excerpt,
				'description'  => $attachment->post_content,
				'alt'          => get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
				'mimeType'     => $attachment->post_mime_type,
				'url'          => wp_get_attachment_url( $attachment->ID ),
				'thumbnailUrl' => wp_get_attachment_thumb_url( $attachment->ID ),
				'squareUrl'    => wp_get_attachment_image_url( $attachment->ID, 'square' ),
				'width'        => $width,
				'height'       => $height,
				'owner'        => $post_id,
			);
		}
		return $new_attachments;
	}

	/**
	 * Returns an array of attachments, including their caption, description, and alt text for a given post object.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return array
	 */
	public function get_attachments_restfully( WP_REST_Request $request ) {
		$post_id          = $request->get_param( 'post_id' );
		$mime_type        = $request->get_param( 'mime_type' );
		$include_children = $request->get_param( 'include_children' );

		$post_id = $this->get_report_post_id( (int) $post_id );

		$attachments = $this->get_attachments_by_post_id( $post_id, $mime_type );

		if ( $include_children ) {
			$child_attachments = array();
			foreach ( self::get_readable_children( $post_id ) as $child ) {
				$child_attachments[] = $this->get_attachments_by_post_id( $child->ID, $mime_type );
			}
			$attachments = array_merge( $attachments, ...$child_attachments );
		}

		/**
		 * Allow other plugins to append report items (e.g. chart-builder charts).
		 *
		 * @param array  $attachments Report items for the post.
		 * @param int    $post_id     Post the report covers. The visitor can read it.
		 * @param string $mime_type   Requested mime type filter.
		 */
		$attachments = apply_filters(
			'prc_attachments_report_items',
			$attachments,
			$post_id,
			$mime_type
		);

		return array(
			'postTitle'   => get_the_title( $post_id ),
			'attachments' => $attachments,
		);
	}
}
