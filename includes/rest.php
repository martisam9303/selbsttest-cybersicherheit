<?php
/**
 * Schnittstellen für den Test im Browser.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sicherheitscheck/v1', '/teilnahme', array(
		'methods'             => 'POST',
		'callback'            => 'sc_rest_teilnahme',
		'permission_callback' => '__return_true',
	) );
	register_rest_route( 'sicherheitscheck/v1', '/statistik', array(
		'methods'             => 'GET',
		'callback'            => function () {
			return rest_ensure_response( sc_statistik_oeffentlich() );
		},
		'permission_callback' => '__return_true',
	) );
	register_rest_route( 'sicherheitscheck/v1', '/haken', array(
		'methods'             => 'POST',
		'callback'            => 'sc_rest_haken',
		'permission_callback' => '__return_true',
	) );
	register_rest_route( 'sicherheitscheck/v1', '/bericht', array(
		'methods'             => 'POST',
		'callback'            => 'sc_rest_bericht',
		'permission_callback' => '__return_true',
	) );
} );

/** Speichert eine anonyme Teilnahme. */
function sc_rest_teilnahme( WP_REST_Request $req ) {
	if ( ! sc_limit( 'tn', 20, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'sc_limit', 'Zu viele Anfragen.', array( 'status' => 429 ) );
	}
	$p      = (array) $req->get_json_params();
	$gruppe = in_array( $p['gruppe'] ?? '', SC_GRUPPEN, true ) ? $p['gruppe'] : '';
	if ( ! $gruppe ) {
		return new WP_Error( 'sc_daten', 'Ungültige Daten.', array( 'status' => 400 ) );
	}
	$areas     = sc_bereiche_pruefen( $p['areas'] ?? null );
	$geraete   = sc_geraete_pruefen( $p['geraete'] ?? null );
	$antworten = wp_json_encode( sc_antworten_pruefen( $p['antworten'] ?? null ) );
	if ( strlen( $antworten ) > 6000 ) {
		$antworten = '{}';
	}
	$row = array(
		'erstellt'  => current_time( 'mysql' ),
		'gruppe'    => $gruppe,
		'computer'  => $geraete[0],
		'tablets'   => $geraete[1],
		'handys'    => $geraete[2],
		'total'     => (int) sc_punkte( $p['total'] ?? 0 ),
		'version'   => (int) get_option( 'sc_texte_version', 1 ),
		'antworten' => $antworten,
	);
	foreach ( $areas as $id => $v ) {
		$row[ "a_$id" ] = $v;
	}
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'sc_teilnahmen', $row );
	delete_transient( 'sc_statistik' );
	return rest_ensure_response( array( 'ok' => true ) );
}

/** Speichert die Kontaktangaben und verschickt Bericht und Checklisten. */
function sc_rest_bericht( WP_REST_Request $req ) {
	$p = (array) $req->get_json_params();
	// Honigtopf: Bots füllen das versteckte Feld aus. Wir antworten freundlich, tun aber nichts.
	if ( ! empty( $p['website'] ) ) {
		return rest_ensure_response( array( 'ok' => true ) );
	}
	if ( ! sc_limit( 'mail', 5, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'sc_limit', 'Zu viele Anfragen.', array( 'status' => 429 ) );
	}
	$name  = sanitize_text_field( mb_substr( (string) ( $p['name'] ?? '' ), 0, 120 ) );
	$email = sanitize_email( (string) ( $p['email'] ?? '' ) );
	$org   = sanitize_text_field( mb_substr( (string) ( $p['organisation'] ?? '' ), 0, 160 ) );
	if ( '' === $name || ! is_email( $email ) ) {
		return new WP_Error( 'sc_daten', 'Name oder E-Mail fehlt.', array( 'status' => 400 ) );
	}
	// Höchstens drei Berichte pro Adresse und Tag.
	$mkey = 'sc_lim_adr_' . md5( strtolower( $email ) );
	$mn   = (int) get_transient( $mkey );
	if ( $mn >= 3 ) {
		return new WP_Error( 'sc_limit', 'Zu viele Anfragen.', array( 'status' => 429 ) );
	}
	set_transient( $mkey, $mn + 1, DAY_IN_SECONDS );

	$gruppe  = in_array( $p['gruppe'] ?? '', SC_GRUPPEN, true ) ? $p['gruppe'] : '';
	$areas   = sc_bereiche_pruefen( $p['areas'] ?? null );
	$total   = (int) sc_punkte( $p['total'] ?? 0 );
	$geraete = sc_geraete_pruefen( $p['geraete'] ?? null );
	$ids     = sc_bereich_ids();
	$listen  = array_values( array_unique( array_filter( (array) ( $p['checklisten'] ?? array() ), function ( $x ) use ( $ids ) {
		return is_string( $x ) && in_array( $x, $ids, true );
	} ) ) );
	if ( ! $listen ) {
		return new WP_Error( 'sc_daten', 'Keine Checkliste gewählt.', array( 'status' => 400 ) );
	}

	// Persönlicher Link zum Bericht: Seite des Tests (nur eigene Website) + lange Zufallskennung
	$seite = esc_url_raw( (string) ( $p['seite'] ?? '' ) );
	if ( ! $seite || wp_parse_url( $seite, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
		$seite = home_url( '/' );
	}
	$seite = strtok( $seite, '?#' );
	$token = strtolower( wp_generate_password( 32, false, false ) );
	$link  = add_query_arg( 'bericht', $token, $seite );

	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'sc_kontakte', array(
		'erstellt'     => current_time( 'mysql' ),
		'name'         => $name,
		'email'        => $email,
		'organisation' => $org,
		'gruppe'       => $gruppe,
		'geraete'      => mb_substr( sc_geraete_text( $geraete, $gruppe ), 0, 60 ),
		'total'        => $total,
		'bereiche'     => wp_json_encode( $areas ),
		'checklisten'  => implode( ',', $listen ),
		'token'        => $token,
		'seite'        => mb_substr( $seite, 0, 255 ),
	) );
	$kid = (int) $wpdb->insert_id;

	$ok = sc_bericht_senden( $name, $email, $gruppe, $total, $areas, $listen, $link );
	if ( $kid ) {
		$wpdb->update( $wpdb->prefix . 'sc_kontakte', array( 'mail_ok' => $ok ? 1 : 0 ), array( 'id' => $kid ) );
	}
	if ( ! $ok ) {
		return new WP_Error( 'sc_mail', 'Das E-Mail konnte nicht verschickt werden.', array( 'status' => 500 ) );
	}
	return rest_ensure_response( array( 'ok' => true, 'link' => $link ) );
}

/** Kurze Kennung eines Checklisten-Punkts. Bleibt gleich, solange der Text gleich bleibt. */
function sc_punkt_kennung( $text ) {
	return substr( md5( (string) $text ), 0, 10 );
}

/** Speichert einen Haken in der Checkliste des persönlichen Berichts. */
function sc_rest_haken( WP_REST_Request $req ) {
	if ( ! sc_limit( 'haken', 400, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'sc_limit', 'Zu viele Anfragen.', array( 'status' => 429 ) );
	}
	if ( get_option( 'sc_db_version' ) !== SC_VERSION ) {
		sc_tabellen_anlegen();
	}
	$p       = (array) $req->get_json_params();
	$token   = (string) ( $p['token'] ?? '' );
	$bereich = (string) ( $p['bereich'] ?? '' );
	$punkt   = (string) ( $p['punkt'] ?? '' );
	$wert    = ! empty( $p['wert'] );
	if ( ! preg_match( '/^[a-z0-9]{20,40}$/', $token ) || ! preg_match( '/^[a-f0-9]{10}$/', $punkt ) ) {
		return new WP_Error( 'sc_daten', 'Ungültige Daten.', array( 'status' => 400 ) );
	}
	global $wpdb;
	$t = $wpdb->prefix . 'sc_kontakte';
	$k = $wpdb->get_row( $wpdb->prepare( "SELECT id, checklisten, erledigt FROM $t WHERE token = %s LIMIT 1", $token ), ARRAY_A ); // phpcs:ignore
	if ( ! $k ) {
		return new WP_Error( 'sc_daten', 'Bericht nicht gefunden.', array( 'status' => 404 ) );
	}
	$b = sc_bereich( $bereich );
	if ( ! $b || ! in_array( $bereich, explode( ',', $k['checklisten'] ), true ) || ! in_array( $punkt, array_map( 'sc_punkt_kennung', (array) $b['checkliste'] ), true ) ) {
		return new WP_Error( 'sc_daten', 'Ungültige Daten.', array( 'status' => 400 ) );
	}
	$e     = json_decode( (string) $k['erledigt'], true ) ?: array();
	$liste = array_values( array_diff( (array) ( $e[ $bereich ] ?? array() ), array( $punkt ) ) );
	if ( $wert ) {
		$liste[] = $punkt;
	}
	$e[ $bereich ] = array_slice( $liste, 0, 40 );
	$wpdb->update( $t, array( 'erledigt' => wp_json_encode( $e ) ), array( 'id' => (int) $k['id'] ) );
	return rest_ensure_response( array( 'ok' => true ) );
}
