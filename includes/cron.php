<?php
/**
 * Zeitgesteuert: Zusammenfassung verschicken und alte Kontakte löschen.
 * Läuft stündlich über WP-Cron (wird beim Besuch der Website ausgelöst).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'sc_stuendlich', 'sc_stuendlich' );

function sc_stuendlich() {
	sc_zusammenfassung_pruefen();
	sc_aufraeumen();
}

/** Ist es Zeit für die Zusammenfassung? Wochentag, Stunde und Intervall aus den Einstellungen. */
function sc_zusammenfassung_pruefen( $jetzt = null ) {
	$e     = sc_einstellung();
	$jetzt = $jetzt ?: current_datetime();
	if ( (int) $jetzt->format( 'N' ) !== (int) $e['zusammenfassung_tag'] ) {
		return;
	}
	if ( (int) $jetzt->format( 'G' ) < (int) $e['zusammenfassung_stunde'] ) {
		return;
	}
	$letzte = get_option( 'sc_zusammenfassung_letzte' ); // Y-m-d H:i:s, Ortszeit
	$heute  = $jetzt->format( 'Y-m-d' );
	if ( $letzte ) {
		if ( substr( $letzte, 0, 10 ) === $heute ) {
			return; // heute schon erledigt
		}
		$tage = ( strtotime( $heute ) - strtotime( substr( $letzte, 0, 10 ) ) ) / DAY_IN_SECONDS;
		if ( $tage < 7 * max( 1, (int) $e['zusammenfassung_intervall'] ) - 1 ) {
			return;
		}
	}
	$seit = $letzte ?: gmdate( 'Y-m-d H:i:s', strtotime( '-' . ( 7 * max( 1, (int) $e['zusammenfassung_intervall'] ) ) . ' days', strtotime( $jetzt->format( 'Y-m-d H:i:s' ) ) ) );
	$res  = sc_zusammenfassung_senden( $seit );
	if ( false !== $res ) {
		// gesendet oder nichts Neues: Zeitpunkt merken, damit der Rhythmus stimmt
		update_option( 'sc_zusammenfassung_letzte', $jetzt->format( 'Y-m-d H:i:s' ), false );
	}
}

/** Kontaktangaben nach der eingestellten Anzahl Monate löschen. Die anonymen Teilnahmen bleiben. */
function sc_aufraeumen() {
	global $wpdb;
	$monate = max( 1, (int) sc_einstellung( 'aufbewahrung_monate' ) );
	$grenze = wp_date( 'Y-m-d H:i:s', strtotime( "-$monate months" ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sc_kontakte WHERE erstellt < %s", $grenze ) );
}
