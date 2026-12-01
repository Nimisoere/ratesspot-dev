<?php
/**
 * Plugin Name:       RatesSpot Booking
 * Plugin URI:        https://www.ratesspot.com/docs/wordpress
 * Description:       Show your RatesSpot rooms, apartments, desks and offices on your WordPress site, with Book buttons that open your RatesSpot booking page.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            RatesSpot
 * Author URI:        https://www.ratesspot.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ratesspot-booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RATESSPOT_BOOKING_VERSION', '0.1.0' );
define( 'RATESSPOT_BOOKING_API', 'https://api.ratesspot.com' );
define( 'RATESSPOT_BOOKING_PAGES', 'https://book.ratesspot.com' );
/** How long listings are kept before asking RatesSpot again (seconds). */
define( 'RATESSPOT_BOOKING_CACHE', 10 * MINUTE_IN_SECONDS );

/**
 * The booking page's slug, from what the owner typed: "palmview-hotel" or
 * "https://book.ratesspot.com/palmview-hotel/…" both give "palmview-hotel".
 */
function ratesspot_booking_slug_from( $value ) {
	$value = trim( (string) $value );
	if ( preg_match( '#^https?://#i', $value ) ) {
		$path  = (string) wp_parse_url( $value, PHP_URL_PATH );
		$parts = array_values( array_filter( explode( '/', $path ) ) );
		$value = isset( $parts[0] ) ? $parts[0] : '';
	}
	$value = strtolower( $value );
	return preg_match( '/^[a-z0-9-]{1,100}$/', $value ) ? $value : '';
}

function ratesspot_booking_slug() {
	return ratesspot_booking_slug_from( get_option( 'ratesspot_booking_page', '' ) );
}

/** A GET to the RatesSpot API, decoded, or a WP_Error. */
function ratesspot_booking_get( $path, $key = null ) {
	$args = array(
		'timeout' => 10,
		'headers' => array( 'Accept' => 'application/json' ),
	);
	if ( $key ) {
		$args['headers']['Authorization'] = 'Bearer ' . $key;
	}
	$response = wp_remote_get( RATESSPOT_BOOKING_API . $path, $args );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== $code || ! is_array( $body ) ) {
		$message = isset( $body['error']['message'] ) ? $body['error']['message'] : 'RatesSpot answered ' . $code . '.';
		return new WP_Error( 'ratesspot_' . $code, $message );
	}
	return $body;
}

/**
 * The business and its listings, cached. Everything here is public: the booking page's own
 * details and its publishable key, which can only read listings and start bookings.
 */
function ratesspot_booking_data( $slug ) {
	$cache_key = 'ratesspot_booking_' . md5( $slug );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$page = ratesspot_booking_get( '/v1/storefronts/' . rawurlencode( $slug ) );
	if ( is_wp_error( $page ) ) {
		return $page;
	}
	$key       = isset( $page['publishableKey'] ) ? $page['publishableKey'] : '';
	$resources = ratesspot_booking_get( '/v1/resources', $key );
	if ( is_wp_error( $resources ) ) {
		return $resources;
	}
	$data = array(
		'merchant' => $page['merchant'],
		'listings' => isset( $resources['data'] ) ? $resources['data'] : array(),
	);
	set_transient( $cache_key, $data, RATESSPOT_BOOKING_CACHE );
	return $data;
}

/** Minor units to a price: 12900 USD is $129, 2500000 NGN is ₦25,000. */
function ratesspot_booking_money( $minor, $currency ) {
	$zero = array( 'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
	$digits = in_array( $currency, $zero, true ) ? 0 : 2;
	$major  = $minor / pow( 10, $digits );
	$shown  = ( floor( $major ) == $major ) ? number_format_i18n( $major ) : number_format_i18n( $major, $digits );
	$symbols = array( 'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'NGN' => '₦', 'GHS' => 'GH₵', 'KES' => 'KSh ', 'ZAR' => 'R', 'CAD' => 'CA$', 'AUD' => 'A$', 'INR' => '₹', 'JPY' => '¥' );
	return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $shown : $shown . ' ' . $currency;
}

function ratesspot_booking_per( $unit ) {
	$per = array(
		'NIGHT' => __( 'a night', 'ratesspot-booking' ),
		'HOUR'  => __( 'an hour', 'ratesspot-booking' ),
		'DAY'   => __( 'a day', 'ratesspot-booking' ),
		'MONTH' => __( 'a month', 'ratesspot-booking' ),
		'YEAR'  => __( 'a year', 'ratesspot-booking' ),
		'SEAT'  => __( 'a seat', 'ratesspot-booking' ),
	);
	return isset( $per[ $unit ] ) ? $per[ $unit ] : '';
}

/** The default rate (or the cheapest) as "From $129 a night". */
function ratesspot_booking_from_price( $listing, $currency ) {
	if ( empty( $listing['rates'] ) ) {
		return '';
	}
	$rate = null;
	foreach ( $listing['rates'] as $r ) {
		if ( ! empty( $r['isDefault'] ) ) {
			$rate = $r;
			break;
		}
		if ( null === $rate || $r['amount'] < $rate['amount'] ) {
			$rate = $r;
		}
	}
	/* translators: 1: a price, 2: "a night", "an hour"… */
	return trim( sprintf( __( 'From %1$s %2$s', 'ratesspot-booking' ), ratesspot_booking_money( $rate['amount'], $currency ), ratesspot_booking_per( $rate['unit'] ) ) );
}

function ratesspot_booking_url( $slug, $listing_slug = '' ) {
	return RATESSPOT_BOOKING_PAGES . '/' . rawurlencode( $slug ) . ( $listing_slug ? '/l/' . rawurlencode( $listing_slug ) : '' );
}

/** What visitors see when the plugin isn't set up or RatesSpot can't be reached: nothing, except to people who can fix it. */
function ratesspot_booking_problem( $message ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return '<p class="ratesspot-problem">' . esc_html( 'RatesSpot: ' . $message ) . '</p>';
}

/**
 * [ratesspot_listings]: every listing as a card with its photo, price and a Book button.
 * Attributes: columns (1–4, default 3), button (the button's text), listings (slugs to show, comma separated).
 */
function ratesspot_booking_listings_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'columns'  => 3,
			'button'   => __( 'Book', 'ratesspot-booking' ),
			'listings' => '',
		),
		$atts,
		'ratesspot_listings'
	);
	$slug = ratesspot_booking_slug();
	if ( ! $slug ) {
		return ratesspot_booking_problem( __( 'add your booking page in Settings → RatesSpot.', 'ratesspot-booking' ) );
	}
	$data = ratesspot_booking_data( $slug );
	if ( is_wp_error( $data ) ) {
		return ratesspot_booking_problem( $data->get_error_message() );
	}
	wp_enqueue_style( 'ratesspot-booking' );
	$only     = array_filter( array_map( 'trim', explode( ',', (string) $atts['listings'] ) ) );
	$columns  = max( 1, min( 4, (int) $atts['columns'] ) );
	$currency = $data['merchant']['currency'];
	$cards    = '';
	foreach ( $data['listings'] as $listing ) {
		if ( $only && ! in_array( $listing['slug'], $only, true ) ) {
			continue;
		}
		$url   = ratesspot_booking_url( $slug, $listing['slug'] );
		$image = '';
		if ( ! empty( $listing['images'][0]['url'] ) ) {
			$img   = $listing['images'][0];
			$image = sprintf(
				'<img src="%s" alt="%s" width="%d" height="%d" loading="lazy">',
				esc_url( $img['url'] ),
				esc_attr( $img['alt'] ? $img['alt'] : $listing['name'] ),
				(int) $img['width'],
				(int) $img['height']
			);
		}
		$cards .= '<article class="ratesspot-card">'
			. ( $image ? '<a class="ratesspot-photo" href="' . esc_url( $url ) . '">' . $image . '</a>' : '' )
			. '<div class="ratesspot-body">'
			. '<h3 class="ratesspot-name"><a href="' . esc_url( $url ) . '">' . esc_html( $listing['name'] ) . '</a></h3>'
			. ( ! empty( $listing['tagline'] ) ? '<p class="ratesspot-tagline">' . esc_html( $listing['tagline'] ) . '</p>' : '' )
			. '<p class="ratesspot-price">' . esc_html( ratesspot_booking_from_price( $listing, $currency ) ) . '</p>'
			. '<a class="ratesspot-button wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( $atts['button'] ) . '</a>'
			. '</div></article>';
	}
	if ( '' === $cards ) {
		return ratesspot_booking_problem( __( 'no listings to show yet.', 'ratesspot-booking' ) );
	}
	return '<div class="ratesspot-listings ratesspot-cols-' . $columns . '">' . $cards . '</div>';
}
add_shortcode( 'ratesspot_listings', 'ratesspot_booking_listings_shortcode' );

/**
 * [ratesspot_button]: a Book button to the booking page, or one listing's page.
 * Attributes: listing (a listing's slug), label (the button's text).
 */
function ratesspot_booking_button_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'listing' => '',
			'label'   => __( 'Book now', 'ratesspot-booking' ),
		),
		$atts,
		'ratesspot_button'
	);
	$slug = ratesspot_booking_slug();
	if ( ! $slug ) {
		return ratesspot_booking_problem( __( 'add your booking page in Settings → RatesSpot.', 'ratesspot-booking' ) );
	}
	$listing = preg_match( '/^[a-z0-9-]{1,100}$/', (string) $atts['listing'] ) ? $atts['listing'] : '';
	wp_enqueue_style( 'ratesspot-booking' );
	return '<a class="ratesspot-button wp-element-button" href="' . esc_url( ratesspot_booking_url( $slug, $listing ) ) . '">' . esc_html( $atts['label'] ) . '</a>';
}
add_shortcode( 'ratesspot_button', 'ratesspot_booking_button_shortcode' );

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_register_style( 'ratesspot-booking', plugins_url( 'assets/ratesspot-booking.css', __FILE__ ), array(), RATESSPOT_BOOKING_VERSION );
	}
);

// ─── Settings → RatesSpot ──────────────────────────────────────────────────

add_action(
	'admin_init',
	function () {
		register_setting(
			'ratesspot_booking',
			'ratesspot_booking_page',
			array(
				'type'              => 'string',
				'sanitize_callback' => function ( $value ) {
					$slug = ratesspot_booking_slug_from( $value );
					if ( '' !== trim( (string) $value ) && ! $slug ) {
						add_settings_error( 'ratesspot_booking_page', 'invalid', __( 'That isn\'t a RatesSpot booking page address. It looks like https://book.ratesspot.com/your-business.', 'ratesspot-booking' ) );
						return get_option( 'ratesspot_booking_page', '' );
					}
					if ( $slug ) {
						delete_transient( 'ratesspot_booking_' . md5( $slug ) );
					}
					return $slug;
				},
				'default'           => '',
			)
		);
	}
);

add_action(
	'admin_menu',
	function () {
		add_options_page( 'RatesSpot', 'RatesSpot', 'manage_options', 'ratesspot-booking', 'ratesspot_booking_settings_page' );
	}
);

function ratesspot_booking_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$slug   = ratesspot_booking_slug();
	$status = '';
	if ( $slug ) {
		$data   = ratesspot_booking_data( $slug );
		$status = is_wp_error( $data )
			? '<div class="notice notice-error inline"><p>' . esc_html( $data->get_error_message() ) . '</p></div>'
			/* translators: 1: business name, 2: number of listings */
			: '<div class="notice notice-success inline"><p>' . esc_html( sprintf( _n( 'Connected to %1$s: %2$d listing.', 'Connected to %1$s: %2$d listings.', count( $data['listings'] ), 'ratesspot-booking' ), $data['merchant']['name'], count( $data['listings'] ) ) ) . '</p></div>';
	}
	?>
	<div class="wrap">
		<h1>RatesSpot</h1>
		<p><?php esc_html_e( 'Show your listings on this site, with Book buttons that open your RatesSpot booking page. Bookings, payments and availability stay in RatesSpot.', 'ratesspot-booking' ); ?></p>
		<?php echo wp_kses_post( $status ); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'ratesspot_booking' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ratesspot_booking_page"><?php esc_html_e( 'Your booking page', 'ratesspot-booking' ); ?></label></th>
					<td>
						<input name="ratesspot_booking_page" id="ratesspot_booking_page" type="text" class="regular-text" value="<?php echo esc_attr( $slug ? ratesspot_booking_url( $slug ) : '' ); ?>" placeholder="https://book.ratesspot.com/your-business">
						<p class="description"><?php esc_html_e( 'Its address, from the RatesSpot dashboard (Booking page). It must be published.', 'ratesspot-booking' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<h2><?php esc_html_e( 'Add it to a page', 'ratesspot-booking' ); ?></h2>
		<p><?php esc_html_e( 'Paste a shortcode into any page or post (in the block editor, use a Shortcode block):', 'ratesspot-booking' ); ?></p>
		<ul>
			<li><code>[ratesspot_listings]</code>: <?php esc_html_e( 'every listing, with photo, price and a Book button. Options: columns="2", button="Reserve", listings="studio,suite".', 'ratesspot-booking' ); ?></li>
			<li><code>[ratesspot_button]</code>: <?php esc_html_e( 'a Book button. Options: listing="studio", label="Book your stay".', 'ratesspot-booking' ); ?></li>
		</ul>
		<p><?php esc_html_e( 'No RatesSpot account yet?', 'ratesspot-booking' ); ?> <a href="https://app.ratesspot.com/start" target="_blank" rel="noopener"><?php esc_html_e( 'Create one free', 'ratesspot-booking' ); ?></a></p>
	</div>
	<?php
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=ratesspot-booking' ) ) . '">' . esc_html__( 'Settings', 'ratesspot-booking' ) . '</a>' );
		return $links;
	}
);
