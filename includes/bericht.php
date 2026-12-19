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
		nocache_headers(); // Haken sollen nach dem Neuladen stimmen
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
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
		// Was wirklich gut läuft: grüne Bereiche, sonst die oberen gelben (ab 55 Punkten)
		'gut'      => $gruen ?: array_filter( $liste, function ( $b ) {
			return $b['p'] >= 55;
		} ),
		'schritte' => array_slice( $schritte, 0, 3, true ),
	);
}

/** Links eines Bereichs, die zur Zielgruppe passen. */
function sc_links_fuer( $bereich, $gruppe ) {
	return array_values( array_filter( (array) ( $bereich['links'] ?? array() ), function ( $l ) use ( $gruppe ) {
		return empty( $l['gruppen'] ) || ! $gruppe || in_array( $gruppe, (array) $l['gruppen'], true );
	} ) );
}

/** «3 von 8 Bereichen sind grün» oder, wenn noch keiner grün ist, der stärkste Bereich. */
function sc_gruen_satz( $m, $b ) {
	if ( $b['gruen'] ) {
		return sc_ersetzen( $m['gruenAnteil'] ?? '', array( 'g' => count( $b['gruen'] ), 'n' => count( $b['liste'] ) ) );
	}
	return (string) ( $m['gruenKeiner'] ?? '' );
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
		return sc_abgeschirmt( '<div id="sc" data-ready="1"><section class="wrap"><div class="card"><p>' . esc_html( $t['berichtFehlt'] ?? '' ) . '</p><p><a class="btn acc" href="' . $zum_test . '">' . esc_html( $t['berichtNochmals'] ?? 'Zum Test' ) . '</a></p></div></section></div>' );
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
			<?php if ( $e['logo_url'] ) : ?><img class="b-logo" src="<?php echo esc_url( $e['logo_url'] ); ?>" alt=""><?php endif; ?>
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
			<h2><?php echo esc_html( $m['gutTitel'] ?? '' ); ?></h2>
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

	<?php
	// Gewählte Checklisten, der grösste Handlungsbedarf zuerst. Haken sind beim Bericht gespeichert.
	$alle_listen = array_values( array_filter( array_keys( array_reverse( $b['liste'], true ) ), function ( $id ) use ( $listen ) {
		return in_array( $id, $listen, true );
	} ) );
	$erledigt = json_decode( (string) ( $k['erledigt'] ?? '' ), true ) ?: array();
	$echt     = 'vorschau' !== $token;
	?>
	<?php if ( $alle_listen ) : ?>
	<h2><?php echo esc_html( $t['berichtChecklisten'] ?? '' ); ?></h2>
	<p class="small"><?php echo esc_html( $t['berichtChecklistenHinweis'] ?? '' ); ?></p>
	<div class="b-listen"<?php echo $echt ? ' data-token="' . esc_attr( $token ) . '" data-rest="' . esc_url( rest_url( 'sicherheitscheck/v1/haken' ) ) . '"' : ''; ?>>
		<?php foreach ( $alle_listen as $id ) : $x = sc_bereich( $id ); if ( ! $x || empty( $x['checkliste'] ) ) { continue; } $lk = sc_links_fuer( $x, $k['gruppe'] ?? '' ); $p = $b['liste'][ $id ]['p'] ?? null; $da = (array) ( $erledigt[ $id ] ?? array() ); $n_da = 0; ?>
		<div class="card b-liste" data-b="<?php echo esc_attr( $id ); ?>">
			<h3><?php if ( null !== $p ) : ?><span class="dot <?php echo esc_attr( sc_ampel( $p ) ); ?>"></span><?php endif; ?><?php echo esc_html( $x['name'] ); ?></h3>
			<ul><?php foreach ( (array) $x['checkliste'] as $punkt ) : $h = sc_punkt_kennung( $punkt ); $an = in_array( $h, $da, true ); $n_da += $an ? 1 : 0; ?><li><label><input type="checkbox" data-h="<?php echo esc_attr( $h ); ?>"<?php checked( $an ); ?>> <span><?php echo esc_html( $punkt ); ?></span></label></li><?php endforeach; ?></ul>
			<p class="b-stand"><span class="b-zahl"><?php echo esc_html( sc_ersetzen( $t['berichtErledigt'] ?? '{n} von {m} erledigt', array( 'n' => $n_da, 'm' => count( (array) $x['checkliste'] ) ) ) ); ?></span> <span class="b-ok" aria-live="polite"></span></p>
			<?php if ( $lk ) : ?><p class="b-links"><?php echo esc_html( $t['linksTitel'] ?? 'Mehr dazu' ); ?>: <?php echo implode( ' · ', array_map( function ( $l ) {
				return '<a href="' . esc_url( $l['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $l['titel'] ) . '</a><span class="b-url"> (' . esc_html( preg_replace( '#^https?://(www\.)?#', '', rtrim( $l['url'], '/' ) ) ) . ')</span>';
			}, $lk ) ); // phpcs:ignore -- escaped ?></p><?php endif; ?>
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

	<div class="b-hilfe" style="margin-top:36px"><?php echo sc_hilfe_seite( $m['hilfeTitel'] ?? ( $t['hilfeTitel'] ?? '' ), $m['hilfeText'] ?? ( $t['hilfeText'] ?? '' ) ); // phpcs:ignore -- intern escaped ?></div>

	<p class="b-aktion" style="margin-top:28px"><a class="btn ghost" href="<?php echo $zum_test; // phpcs:ignore ?>"><?php echo esc_html( $t['berichtNochmals'] ?? '' ); ?></a></p>
</section>
</div>

	<?php
	$druck = "<script>(function(){var h=document.querySelector('.sc-host.sc-bericht-host');if(!h)return;var platz=document.createComment('sc');"
		. "addEventListener('beforeprint',function(){if(h.parentNode!==document.body){h.parentNode.insertBefore(platz,h);document.body.insertBefore(h,document.body.firstChild)}document.documentElement.classList.add('sc-druck')});"
		. "addEventListener('afterprint',function(){document.documentElement.classList.remove('sc-druck');if(platz.parentNode){platz.parentNode.insertBefore(h,platz);platz.remove()}});})();</script>";
	$vorlage = wp_json_encode( $t['berichtErledigt'] ?? '{n} von {m} erledigt' );
	$gesp    = wp_json_encode( $t['berichtGespeichert'] ?? 'Gespeichert' );
	$fehler  = wp_json_encode( $t['berichtNichtGespeichert'] ?? 'Konnte nicht gespeichert werden.' );
	$haken   = "<script>(function(){var h=document.querySelector('.sc-host.sc-bericht-host'),t=0;function los(){var r=h&&h.shadowRoot;if(!r){if(t++<50)setTimeout(los,100);return}var L=r.querySelector('.b-listen[data-token]');if(!L)return;"
		. "L.addEventListener('change',function(e){var c=e.target;if(!c.matches('input[data-h]'))return;var k=c.closest('.b-liste'),alle=k.querySelectorAll('input[data-h]'),n=0;for(var i=0;i<alle.length;i++)if(alle[i].checked)n++;"
		. "k.querySelector('.b-zahl').textContent=$vorlage.replace('{n}',n).replace('{m}',alle.length);var ok=k.querySelector('.b-ok');ok.textContent='';"
		. "fetch(L.dataset.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({token:L.dataset.token,bereich:k.dataset.b,punkt:c.dataset.h,wert:c.checked})})"
		. ".then(function(x){ok.textContent=x.ok?'\u2713 '+$gesp:$fehler;ok.className='b-ok'+(x.ok?'':' b-fehler')}).catch(function(){ok.textContent=$fehler;ok.className='b-ok b-fehler'})})}"
		. "if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',los);else los()})();</script>";
	return str_replace( '<div class="sc-host">', '<div class="sc-host sc-bericht-host">', sc_abgeschirmt( ob_get_clean() ) ) . $druck . $haken;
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

/* ---------------------------------------------------------------
 * Hilfsangebot im Stil der Fusszeile von martisam.ch: Foto, Text, Kontaktangaben mit Symbolen.
 * ------------------------------------------------------------- */
const SC_ICON_PFADE = array(
	'telefon' => 'M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z',
	'mail'    => 'M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z',
	'adresse' => 'M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z',
);

/** Kontaktzeilen: [Symbol, Text, Link]. */
function sc_kontakt_zeilen() {
	$e = sc_einstellung();
	$z = array();
	if ( $e['telefon'] ) {
		$z[] = array( 'telefon', $e['telefon'], 'tel:' . preg_replace( '/[^0-9+]/', '', $e['telefon'] ) );
	}
	if ( $e['kontakt_mail'] ) {
		$z[] = array( 'mail', $e['kontakt_mail'], 'mailto:' . $e['kontakt_mail'] );
	}
	if ( trim( $e['adresse'] ) ) {
		$z[] = array( 'adresse', trim( $e['adresse'] ), '' );
	}
	return $z;
}

/** Hilfsangebot für Webseiten (Ergebnis und Bericht). */
function sc_hilfe_seite( $titel, $text ) {
	$e   = sc_einstellung();
	$t   = sc_texte();
	$kn  = is_wp_error( $t ) ? 'Kontakt aufnehmen' : ( $t['text']['kontaktKnopf'] ?? 'Kontakt aufnehmen' );
	$h   = '<div class="hf">';
	if ( $e['foto_url'] ) {
		$h .= '<img class="hf-foto" src="' . esc_url( $e['foto_url'] ) . '" alt="' . esc_attr( $e['absender_name'] ) . '">';
	}
	$h .= '<div class="hf-text"><h2>' . esc_html( $titel ) . '</h2><p>' . esc_html( $text ) . '</p>';
	if ( $e['kontakt_link'] ) {
		$h .= '<p class="b-aktion"><a class="btn acc" href="' . esc_url( $e['kontakt_link'] ) . '">' . esc_html( $kn ) . '</a></p>';
	}
	$h .= '</div><ul class="hf-kontakt">';
	foreach ( sc_kontakt_zeilen() as $k ) {
		$inhalt = nl2br( esc_html( $k[1] ) );
		$h     .= '<li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . SC_ICON_PFADE[ $k[0] ] . '"/></svg><span>' . ( $k[2] ? '<a href="' . esc_attr( $k[2] ) . '">' . $inhalt . '</a>' : $inhalt ) . '</span></li>';
	}
	return $h . '</ul></div>';
}

/** Hilfsangebot fürs Mail (Tabellen, damit es in allen Mailprogrammen hält). */
function sc_hilfe_mail( $titel, $text ) {
	$e   = sc_einstellung();
	$t   = sc_texte();
	$kn  = is_wp_error( $t ) ? 'Kontakt aufnehmen' : ( $t['text']['kontaktKnopf'] ?? 'Kontakt aufnehmen' );
	$bg  = $e['hilfe_hintergrund'];
	$fg  = $e['hilfe_text'];
	$h   = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';border-radius:12px;margin:30px 0 24px"><tr><td style="padding:24px">';
	$h  .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>';
	if ( $e['foto_url'] ) {
		$h .= '<td valign="top" style="width:96px;padding-right:18px"><img src="' . esc_url( $e['foto_url'] ) . '" width="88" height="88" alt="' . esc_attr( $e['absender_name'] ) . '" style="display:block;width:88px;height:88px;border-radius:44px;object-fit:cover"></td>';
	}
	$h .= '<td valign="top"><p style="margin:0 0 8px;font-size:20px;font-weight:bold;color:' . esc_attr( $fg ) . '">' . esc_html( $titel ) . '</p>'
		. '<p style="margin:0 0 14px;color:' . esc_attr( $fg ) . '">' . esc_html( $text ) . '</p>';
	if ( $e['kontakt_link'] ) {
		$h .= '<p style="margin:0"><a href="' . esc_url( $e['kontakt_link'] ) . '" style="display:inline-block;background:' . esc_attr( $e['akzent'] ) . ';color:#ffffff;text-decoration:none;font-weight:bold;padding:11px 22px;border-radius:999px">' . esc_html( $kn ) . '</a></p>';
	}
	$h .= '</td></tr></table>';
	$zeilen = sc_kontakt_zeilen();
	if ( $zeilen ) {
		$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px">';
		foreach ( $zeilen as $k ) {
			$inhalt = nl2br( esc_html( $k[1] ) );
			if ( $k[2] ) {
				$inhalt = '<a href="' . esc_attr( $k[2] ) . '" style="color:' . esc_attr( $fg ) . ';text-decoration:none">' . $inhalt . '</a>';
			}
			$h .= '<tr><td valign="top" style="width:40px;padding:10px 0;border-top:1px solid rgba(255,255,255,.35)"><img src="' . esc_url( SC_URL . 'assets/icons/' . $k[0] . '.png' ) . '" width="24" height="24" alt="" style="display:block"></td>'
				. '<td style="padding:10px 0;border-top:1px solid rgba(255,255,255,.35);font-size:16px;color:' . esc_attr( $fg ) . '">' . $inhalt . '</td></tr>';
		}
		$h .= '</table>';
	}
	return $h . '</td></tr></table>';
}
