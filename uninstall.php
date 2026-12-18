<?php
/**
 * Wird ausgeführt, wenn das Plugin in WordPress gelöscht wird.
 * Daten werden nur entfernt, wenn das in den Einstellungen so gewählt ist.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
$e = (array) get_option( 'sc_einstellungen', array() );
if ( ! empty( $e['daten_loeschen'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sc_teilnahmen" ); // phpcs:ignore
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sc_kontakte" ); // phpcs:ignore
	delete_option( 'sc_einstellungen' );
	delete_option( 'sc_db_version' );
	delete_option( 'sc_zusammenfassung_letzte' );
	delete_transient( 'sc_statistik' );
}
