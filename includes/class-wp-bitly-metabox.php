<?php
/**
 * Manage options for the plugin
 *
 * @since      2.6.0
 *
 * @package    Wp_Bitly
 * @subpackage Wp_Bitly/includes
 */

/**
 * Plugin metabox display and management.
 *
 * @since      2.6.0
 * @package    Wp_Bitly
 * @subpackage Wp_Bitly/includes
 */
class Wp_Bitly_Metabox {

	/**
	 * The api class.
	 *
	 * @since    2.6.0
	 * @access   protected
	 * @var      class $wp_bitly_options
	 */
	protected $wp_bitly_api;

	/**
	 * The options class.
	 *
	 * @since    2.6.0
	 * @access   protected
	 * @var      class $wp_bitly_options
	 */
	protected $wp_bitly_options;

	/**
	 * Initialize
	 *
	 * @since    2.6.0
	 */
	public function __construct() {
		$this->wp_bitly_options = new Wp_Bitly_Options();
		$this->wp_bitly_api     = new Wp_Bitly_Api();
	}


	/**
	 * Register the metaboxes.
	 *
	 * @since    2.6.0
	 */
	public function register_metaboxes() {

		$post_types = apply_filters( 'wpbitly_allowed_post_types', get_post_types( array( 'public' => true ) ) );
		foreach ( $post_types as $type ) {
			add_action( 'add_meta_boxes_' . $type, array( $this, 'add_metaboxes' ) );
		}
	}


	/**
	 * Add the Link Administration and Statistics metabox to any post with a shortlink.
	 *
	 * @since   2.0
	 * @param   object $post WordPress $post object.
	 */
	public function add_metaboxes( $post ) {

		$shortlink = get_post_meta( $post->ID, '_wpbitly', true );

		add_meta_box(
			'wpbitly-meta',
			__( 'WP Bitly', 'wp-bitly' ),
			array(
				$this,
				'display_metabox',
			),
			$post->post_type,
			'side',
			'default',
			array( $shortlink )
		);
	}


	/**
	 * Handles the display of the metabox. Currently uses the Chartist library for displaying the past 7 days of
	 * link activity. Other potential information includes referrers and encoders. Eventually this information
	 * might open in a larger modal to display more accurately.
	 *
	 * @since   2.0
	 * @param   object $post WordPress $post object.
	 * @param   array  $args The post shortlink.
	 */
	public function display_metabox( $post, $args ) {

		$shortlink   = $args['args'][0];
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // Used in the display partial.
		// Remove leading https:// for urls.
		if ( $shortlink ) {
			$shortlink_for_url = preg_replace( '#^https?://#', '', $shortlink );

			echo '<input type="hidden" id="shortlink" value="' . esc_url( $shortlink ) . '" />';

			$totalclicks = null;
			$clicks      = array();

			// Retrieve lifetime total.
			$url      = sprintf( $this->wp_bitly_api->wpbitly_api( 'link/clicks' ) . '/summary?unit=month&units=-1', $shortlink_for_url );
			$response = $this->wp_bitly_api->wpbitly_get( $url, $this->wp_bitly_options->get_option( 'oauth_token' ) );
			if ( is_array( $response ) && isset( $response['total_clicks'] ) && is_numeric( $response['total_clicks'] ) ) {
				$totalclicks = (int) $response['total_clicks'];
			}

			// Retrieve last 7 days of click information (starts at current date and runs back).
			$url      = sprintf( $this->wp_bitly_api->wpbitly_api( 'link/clicks' ) . '?units=7&unit=day', $shortlink_for_url );
			$response = $this->wp_bitly_api->wpbitly_get( $url, $this->wp_bitly_options->get_option( 'oauth_token' ) );
			if ( is_array( $response ) && isset( $response['link_clicks'] ) && is_array( $response['link_clicks'] ) ) {
				$clicks = $response['link_clicks'];
			}

			echo '<label class="screen-reader-text">' . esc_attr__( 'WP Bitly Statistics &amp; Administration', 'wp-bitly' ) . '</label>';

			// Only render chart/stats when we have usable click series data.
			if ( null !== $totalclicks && ! empty( $clicks ) ) {
				// Build strings for use in Chartist.
				$labels_arr = array();
				$data_arr   = array();

				foreach ( array_reverse( $clicks ) as $click ) {
					if ( ! is_array( $click ) || ! isset( $click['date'], $click['clicks'] ) ) {
						continue;
					}
					$labels_arr[] = gmdate( 'm/d', strtotime( $click['date'] ) );
					$data_arr[]   = (int) $click['clicks'];
				}

				if ( empty( $data_arr ) ) {
					echo '<p class="error">' . esc_html__( 'Click statistics are unavailable for this shortlink right now.', 'wp-bitly' ) . '</p>';
					require WPBITLY_DIR . '/admin/partials/wp-bitly-admin-metabox-regenerate.php';
				} else {
					$highest_clicks = max( $data_arr );
					$data_js        = implode( ',', $data_arr );

					if ( $highest_clicks < 10 ) {
						$max = 10;
					} else {
						$max = $this->ceiling( $highest_clicks, str_pad( '100', strlen( (string) $highest_clicks ), '0' ) );
					}

					// If the current highest clicks is less than 50, ceiling() will round up to 100. Better to not exceed 50.
					// TODO: Should this round 2020 to 2500 instead of 3000? 110 to 150 instead of 200? Etc.
					if ( $max > 0 ) {
						$p = ( $highest_clicks / $max ) * 100;
						if ( $p < 50 ) {
							$max = $max / 2;
						}
					} else {
						$max = 10;
					}

					$clicks_today = isset( $clicks[0]['clicks'] ) ? (int) $clicks[0]['clicks'] : 0;

					echo '<div class="wpbitly-clicks">';
					echo '<p>' . esc_html__( 'Clicks Today', 'wp-bitly' ) . ' <span>' . esc_html( number_format( $clicks_today ) ) . '</span></p>';
					echo '<p>' . esc_html__( 'Clicks Over Time', 'wp-bitly' ) . ' <span>' . esc_html( number_format( $totalclicks ) ) . '</span></p>';
					echo '</div>';

					require WPBITLY_DIR . '/admin/partials/wp-bitly-admin-metabox.php';
				}
			} else {
				echo '<p class="error">' . esc_html__( 'Click statistics are unavailable for this shortlink right now. There may be no statistics yet, or Bitly did not return click data.', 'wp-bitly' ) . '</p>';
				require WPBITLY_DIR . '/admin/partials/wp-bitly-admin-metabox-regenerate.php';
			}
		} elseif ( 'publish' === $post->post_status ) {
				require WPBITLY_DIR . '/admin/partials/wp-bitly-admin-metabox-regenerate.php';
		} else {
			echo '<label class="screen-reader-text">WP Bitly Statistics &amp; Administration</label>';
			echo '<div class="wpbitly-clicks" style="margin:1em;"><p>Once this post is published, you will see click performance.</p></div>';
		}
	}

	/**
	 * Rounds a number up to the nearest multiple of significance.
	 *
	 * @since  2.8.2
	 * @param  int|float $number       The number to round up.
	 * @param  int|float $significance The multiple to round up to.
	 * @return int|float|false         The rounded value, or false on invalid input.
	 */
	private function ceiling( $number, $significance = 1 ) {
		if ( ! is_numeric( $number ) || ! is_numeric( $significance ) || 0.0 === (float) $significance ) {
			return false;
		}
		return ceil( $number / $significance ) * $significance;
	}
}
