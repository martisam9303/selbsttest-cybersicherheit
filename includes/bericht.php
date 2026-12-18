<?php
/**
 * Persönliche Berichtsseite: erreichbar über den Link im Mail (?bericht=…), druckbar und als PDF speicherbar.
 * Der Bericht verschwindet automatisch, wenn der Kontakt nach der eingestellten Zeit gelöscht wird.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Berichtsseiten sollen nicht in Suchmaschinen landen. */
add_filter( 'wp_robots', function ( $robots ) {
	if ( isset( $_GET['bericht'] ) ) { // phpcs:ignore
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
} );
add_action( 'send_headers', function () {
	if ( isset( $_GET['bericht'] ) ) { // phpcs:ignore
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}
} );

/** Gemeinsame Auswertung für Mail und Berichtsseite. */
function sc_bericht_daten( $areas, $listen ) {
	$d     = sc_texte();
	$liste = array();
	foreach ( is_wp_error( $d ) ? array() : $d['bereiche'] as $b ) {
		if ( isset( $areas[ $b['id'] ] ) && null !== $areas[ $b['id'] ] ) {
			$liste[ $b['id'] ] = $b + array( 'p' => (int) $areas[ $b['id'] ] );
		}
	}
	uasort( $liste, function ( $a, $b ) {
		return $b['p'] <=> $a['p'];
	} );
	$gruen = array_filter( $liste, function ( $b ) {
		return 'g' === sc_ampel( $b['p'] );
	} );
	$schritte = array();
	foreach ( array_merge( (array) $listen, array_keys( array_reverse( $liste, true ) ) ) as $id ) {
		if ( isset( $liste[ $id ] ) && 'g' !== sc_ampel( $liste[ $id ]['p'] ) && ! isset( $schritte[ $id ] ) ) {
			$schritte[ $id ] = $liste[ $id ];
		}
	}
	return array(
		'liste'    => $liste,
		'gruen'    => $gruen,
		'gut'      => $gruen ?: array_slice( $liste, 0, 1, true ),
		'schritte' => array_slice( $schritte, 0, 3, true ),
	);
}

/** «3 von 8 Bereichen sind grün» oder, wenn noch keiner grün ist, der stärkste Bereich. */
function sc_gruen_satz( $m, $b ) {
	if ( $b['gruen'] ) {
		return sc_ersetzen( $m['gruenAnteil'] ?? '', array( 'g' => count( $b['gruen'] ), 'n' => count( $b['liste'] ) ) );
	}
	$erster = reset( $b['liste'] );
	return $erster ? sc_ersetzen( $m['gruenKeiner'] ?? '', array( 'bereich' => $erster['name'] ) ) : '';
}

function sc_ersetzen( $s, $map ) {
	return preg_replace_callback( '/\{(\w+)\}/', function ( $x ) use ( $map ) {
		return $map[ $x[1] ] ?? $x[0];
	}, (string) $s );
}

/** HTML der Berichtsseite (im Shortcode). */
function sc_bericht_seite( $token ) {
	global $wpdb;
	$d = sc_texte();
	$t = is_wp_error( $d ) ? array() : $d['text'];
	$k = strlen( $token ) >= 20 ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}sc_kontakte WHERE token = %s LIMIT 1", $token ), ARRAY_A ) : null;
	if ( 'vorschau' === $token && current_user_can( 'manage_options' ) ) {
		$k = sc_bericht_beispiel();
	}
	$zum_test = esc_url( remove_query_arg( 'bericht' ) );

	if ( ! $k ) {
		return '<div id="sc" data-ready="1"><section class="wrap" style="padding:40px 0"><div class="card"><p>' . esc_html( $t['berichtFehlt'] ?? '' ) . '</p><p><a class="btn acc" href="' . $zum_test . '">' . esc_html( $t['berichtNochmals'] ?? 'Zum Test' ) . '</a></p></div></section></div>';
	}

	$e      = sc_einstellung();
	$areas  = json_decode( (string) $k['bereiche'], true ) ?: array();
	$listen = array_filter( explode( ',', $k['checklisten'] ) );
	$b      = sc_bericht_daten( $areas, $listen );
	$total  = (int) $k['total'];
	$m      = $t['mail'] ?? array();
	$ampel  = $t['ampel'] ?? array();

	ob_start();
	?>
<div id="sc" data-ready="1" class="sc-bericht" lang="de-CH">
<section class="wrap" style="padding:clamp(24px,5vw,56px) 0">
	<div class="b-kopf">
		<div>
			<span class="tag"><?php echo esc_html( $t['berichtTag'] ?? '' ); ?></span>
			<h2 class="h1"><?php echo esc_html( sc_ersetzen( $t['berichtTitel'] ?? '', array( 'name' => $k['name'] ) ) ); ?></h2>
			<p class="small"><?php echo esc_html( sc_ersetzen( $t['berichtDatum'] ?? '', array( 'datum' => mysql2date( 'j.n.Y', $k['erstellt'] ) ) ) ); ?><?php echo $k['organisation'] ? ' · ' . esc_html( $k['organisation'] ) : ''; ?></p>
		</div>
		<p class="b-aktion"><button type="button" class="btn ghost" onclick="window.print()"><?php echo esc_html( $t['berichtDrucken'] ?? 'Drucken' ); ?></button></p>
	</div>

	<div class="b-score b-<?php echo esc_attr( sc_ampel( $total ) ); ?>">
		<b><?php echo (int) $total; ?></b>
		<div><strong><?php echo esc_html( sc_ersetzen( $m['gesamt'] ?? '{punkte} von 100 Punkten', array( 'punkte' => $total ) ) ); ?></strong><br>
		<?php echo esc_html( sc_gruen_satz( $m, $b ) ); ?></div>
	</div>

	<div class="two b-zwei">
		<div>
			<h2><?php echo esc_html( $b['gruen'] ? ( $m['gutTitel'] ?? '' ) : ( $m['gutTitelKeiner'] ?? '' ) ); ?></h2>
			<ul class="b-gut"><?php foreach ( $b['gut'] as $x ) : ?><li><?php echo esc_html( $x['name'] ); ?></li><?php endforeach; ?></ul>
		</div>
		<?php if ( $b['schritte'] ) : ?>
		<div>
			<h2><?php echo esc_html( $m['schritteTitel'] ?? '' ); ?></h2>
			<p class="small"><?php echo esc_html( $m['schritteHinweis'] ?? '' ); ?></p>
			<ol class="b-schritte"><?php foreach ( $b['schritte'] as $x ) : ?><li><strong><?php echo esc_html( $x['name'] ); ?></strong><br><?php echo esc_html( $x['schritt'] ); ?></li><?php endforeach; ?></ol>
		</div>
		<?php endif; ?>
	</div>

	<?php if ( $listen ) : ?>
	<h2><?php echo esc_html( $t['berichtChecklisten'] ?? '' ); ?></h2>
	<p class="small"><?php echo esc_html( $t['berichtChecklistenHinweis'] ?? '' ); ?></p>
	<div class="b-listen">
		<?php foreach ( $listen as $id ) : $x = sc_bereich( $id ); if ( ! $x ) { continue; } ?>
		<div class="card b-liste">
			<h3><?php echo esc_html( $x['name'] ); ?></h3>
			<ul><?php foreach ( (array) $x['checkliste'] as $punkt ) : ?><li><label><input type="checkbox"> <span><?php echo esc_html( $punkt ); ?></span></label></li><?php endforeach; ?></ul>
		</div>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

	<h2><?php echo esc_html( $t['berichtAlleBereiche'] ?? '' ); ?></h2>
	<div class="rows">
		<?php foreach ( $b['liste'] as $x ) : $l = sc_ampel( $x['p'] ); ?>
		<div class="row b-row"><div class="dot <?php echo esc_attr( $l ); ?>"></div><div><h3><?php echo esc_html( $x['name'] ); ?></h3><p><b><?php echo esc_html( $ampel[ $l ] ?? '' ); ?>.</b> <?php echo esc_html( 'g' === $l ? $x['lob'] : $x['schritt'] ); ?></p></div><div class="pts"><?php echo (int) $x['p']; ?></div></div>
		<?php endforeach; ?>
	</div>

	<div class="helpcard b-hilfe">
		<h2><?php echo esc_html( $m['hilfeTitel'] ?? ( $t['hilfeTitel'] ?? '' ) ); ?></h2>
		<p><?php echo esc_html( $m['hilfeText'] ?? ( $t['hilfeText'] ?? '' ) ); ?></p>
		<div class="contact">
			<?php if ( $e['telefon'] ) : ?><a href="tel:<?php echo esc_attr( preg_replace( '/\s/', '', $e['telefon'] ) ); ?>"><?php echo esc_html( $e['telefon'] ); ?></a><?php endif; ?>
			<?php if ( $e['kontakt_mail'] ) : ?><a href="mailto:<?php echo esc_attr( $e['kontakt_mail'] ); ?>"><?php echo esc_html( $e['kontakt_mail'] ); ?></a><?php endif; ?>
		</div>
		<?php if ( $e['kontakt_link'] ) : ?><p class="b-aktion"><a class="btn acc" href="<?php echo esc_url( $e['kontakt_link'] ); ?>"><?php echo esc_html( $t['kontaktKnopf'] ?? 'Kontakt' ); ?></a></p><?php endif; ?>
	</div>

	<p class="b-aktion" style="margin-top:28px"><a class="btn ghost" href="<?php echo $zum_test; // phpcs:ignore ?>"><?php echo esc_html( $t['berichtNochmals'] ?? '' ); ?></a></p>
</section>
</div>
	<?php
	return ob_get_clean();
}

/** Beispieldaten für die Vorschau und das Test-Mail (nur für dich sichtbar, wenn du eingeloggt bist). */
function sc_bericht_beispiel() {
	$ids   = sc_bereich_ids();
	$werte = array( 52, 75, 38, 30, 66, 80, 84, 40 );
	$areas = array();
	foreach ( $ids as $i => $id ) {
		$areas[ $id ] = $werte[ $i % 8 ];
	}
	return array(
		'name'         => 'Erika',
		'organisation' => 'Muster AG',
		'erstellt'     => current_time( 'mysql' ),
		'total'        => 58,
		'bereiche'     => wp_json_encode( $areas ),
		'checklisten'  => implode( ',', array_slice( array_keys( array_filter( $areas, function ( $p ) {
			return $p < 45;
		} ) ), 0, 2 ) ),
	);
}

/** Seite, auf der der Shortcode steht (für Links aus dem Backend). */
function sc_test_seite() {
	global $wpdb;
	$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE '%[sicherheitscheck%' ORDER BY ID LIMIT 1" ); // phpcs:ignore
	return $id ? get_permalink( $id ) : home_url( '/' );
}
