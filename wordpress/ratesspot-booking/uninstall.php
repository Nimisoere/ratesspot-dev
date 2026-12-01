<?php
// Removes the plugin's only setting. Cached listings expire on their own.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'ratesspot_booking_page' );
