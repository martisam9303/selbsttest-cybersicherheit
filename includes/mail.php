<?php
/**
 * E-Mails: Bericht an die Teilnehmenden und Zusammenfassung an dich.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function sc_mail_kopf() {
	$h        = array( 'Content-Type: text/html; charset=UTF-8' );
	$antwort  = sc_einstellung( 'antwort_adresse' );
	if ( $antwort && is_email( $antwort ) ) {
		$h[] = 'Reply-To: ' . sc_einstellung( 'absender_name' ) . ' <' . $antwort . '>';
	}
	return $h;
}

/** Rahmen für ein schlichtes HTML-Mail, das in allen Programmen gut aussieht. */
function sc_mail_rahmen( $inhalt ) {
	$e = sc_einstellung();
	return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f3f1ee">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f1ee"><tr><td align="center" style="padding:24px 12px">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border-radius:12px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.55;color:' . esc_attr( $e['text'] ) . '">'
		. '<tr><td style="padding:28px 28px 8px">' . $inhalt . '</td></tr></table></td></tr></table></body></html>';
}

function sc_mail_absatz( $t, $stil = '' ) {
	return '<p style="margin:0 0 14px;' . $stil . '">' . nl2br( esc_html( $t ) ) . '</p>';
}

/** Mischt eine Farbe mit Weiss (0 = Farbe, 1 = Weiss). Für sanfte Hintergründe im Mail. */
function sc_hell( $hex, $weiss = 0.9 ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
		return '#f6f4f1';
	}
	$c = array_map( 'hexdec', str_split( $hex, 2 ) );
	return sprintf( '#%02x%02x%02x', ...array_map( function ( $x ) use ( $weiss ) {
		return (int) round( $x + ( 255 - $x ) * $weiss );
	}, $c ) );
}

/** Kurzes Mail: das Positive, die nächsten Schritte, ein Knopf zum ganzen Bericht und ein herzliches Hilfsangebot. */
function sc_bericht_senden( $name, $email, $gruppe, $total, $areas, $listen, $link = '' ) {
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		return false;
	}
	$t   = $d['text'];
	$m   = $t['mail'] ?? array();
	$e   = sc_einstellung();
	$f   = array( 'r' => $e['rot'], 'y' => $e['gelb'], 'g' => $e['gruen'] );
	$akz = $e['akzent'];
	$b   = sc_bericht_daten( $areas, $listen );
	$h2  = function ( $txt ) {
		return '<h2 style="font-size:18px;margin:28px 0 8px;font-weight:bold">' . esc_html( $txt ) . '</h2>';
	};
	$knopf = function ( $url, $txt ) use ( $akz ) {
		return '<a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( $akz ) . ';color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:999px">' . esc_html( $txt ) . '</a>';
	};

	$h  = sc_mail_absatz( sc_ersetzen( $m['anrede'] ?? 'Hallo {name}', array( 'name' => $name ) ) . ',' );
	$h .= sc_mail_absatz( $m['einleitung'] ?? '' );

	// Ergebnis
	$l  = sc_ampel( $total );
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0 6px;background:' . esc_attr( sc_hell( $f[ $l ], 0.88 ) ) . ';border-radius:12px"><tr>'
		. '<td style="padding:18px 6px 18px 20px;width:70px;font-size:40px;font-weight:bold;line-height:1">' . (int) $total . '</td>'
		. '<td style="padding:18px 20px 18px 10px"><strong>' . esc_html( sc_ersetzen( $m['gesamt'] ?? '{punkte} von 100 Punkten', array( 'punkte' => $total ) ) ) . '</strong><br>'
		. '<span style="color:#5d5750">' . esc_html( sc_gruen_satz( $m, $b ) ) . '</span></td></tr></table>';

	// Das Positive
	if ( $b['gut'] ) {
		$h .= $h2( $b['gruen'] ? ( $m['gutTitel'] ?? 'Das machst du schon gut' ) : ( $m['gutTitelKeiner'] ?? 'Hier bist du schon am weitesten' ) );
		foreach ( $b['gut'] as $x ) {
			$h .= '<p style="margin:0 0 6px"><span style="color:' . esc_attr( $f['g'] ) . ';font-weight:bold">✓</span> ' . esc_html( $x['name'] ) . '</p>';
		}
	}

	// Nächste Schritte
	if ( $b['schritte'] ) {
		$h .= $h2( $m['schritteTitel'] ?? 'Deine nächsten Schritte' );
		$h .= '<p style="margin:0 0 12px;color:#5d5750">' . esc_html( $m['schritteHinweis'] ?? '' ) . '</p>';
		$n  = 0;
		foreach ( $b['schritte'] as $x ) {
			$n++;
			$h .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 12px"><tr>'
				. '<td valign="top" style="width:34px"><span style="display:inline-block;width:26px;height:26px;line-height:26px;border-radius:13px;text-align:center;background:' . esc_attr( sc_hell( $akz, 0.85 ) ) . ';color:' . esc_attr( $akz ) . ';font-weight:bold;font-size:14px">' . $n . '</span></td>'
				. '<td valign="top"><strong>' . esc_html( $x['name'] ) . '</strong><br>' . esc_html( $x['schritt'] ?? '' ) . '</td></tr></table>';
		}
	}

	// Knopf zum ganzen Bericht
	if ( $link ) {
		$h .= '<p style="margin:26px 0 8px">' . $knopf( $link, $m['berichtKnopf'] ?? 'Bericht ansehen' ) . '</p>';
		$h .= '<p style="margin:0 0 6px;font-size:14px;color:#5d5750">' . esc_html( $m['berichtHinweis'] ?? '' ) . '</p>';
	}

	// Hilfsangebot: hell und herzlich
	$h .= '<div style="background:' . esc_attr( sc_hell( $akz, 0.92 ) ) . ';border-radius:12px;padding:22px 24px;margin:30px 0 24px">'
		. '<p style="margin:0 0 8px;font-size:18px;font-weight:bold">' . esc_html( $m['hilfeTitel'] ?? ( $t['hilfeTitel'] ?? '' ) ) . '</p>'
		. '<p style="margin:0 0 12px">' . esc_html( $m['hilfeText'] ?? ( $t['hilfeText'] ?? '' ) ) . '</p>';
	$kontakt = array_filter( array( $e['telefon'], $e['kontakt_mail'] ) );
	if ( $kontakt ) {
		$h .= '<p style="margin:0 0 12px;font-weight:bold">' . esc_html( implode( ' · ', $kontakt ) ) . '</p>';
	}
	if ( $e['kontakt_link'] ) {
		$h .= '<p style="margin:0"><a href="' . esc_url( $e['kontakt_link'] ) . '" style="color:' . esc_attr( $akz ) . ';font-weight:bold">' . esc_html( $t['kontaktKnopf'] ?? 'Kontakt' ) . ' →</a></p>';
	}
	$h .= '</div>';
	$h .= sc_mail_absatz( $m['gruss'] ?? '' );
	$h .= sc_mail_absatz( $m['fuss'] ?? '', 'font-size:13px;color:#8a837b' );

	return wp_mail( $email, $m['betreff'] ?? 'Dein Ergebnis', sc_mail_rahmen( $h ), sc_mail_kopf() );
}

/** Zusammenfassung an dich: neue Kontakte und Teilnahmen seit dem letzten Mal. */
function sc_zusammenfassung_senden( $seit ) {
	global $wpdb;
	$an = sc_einstellung( 'zusammenfassung_an' );
	if ( ! $an || ! is_email( $an ) ) {
		return false;
	}
	$kontakte = $wpdb->get_results( $wpdb->prepare(
		"SELECT * FROM {$wpdb->prefix}sc_kontakte WHERE erstellt > %s ORDER BY erstellt ASC", $seit
	), ARRAY_A );
	if ( ! $kontakte ) {
		return null; // nichts Neues, kein Mail
	}
	$tn = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}sc_teilnahmen WHERE erstellt > %s", $seit
	) );
	$d  = sc_texte();
	$gn = is_wp_error( $d ) ? array() : ( $d['text']['gruppen'] ?? array() );

	$h  = '<h2 style="font-size:20px;margin:0 0 10px">Selbsttest: ' . count( $kontakte ) . ' neue Kontakte</h2>';
	$h .= sc_mail_absatz( 'Seit ' . mysql2date( 'j.n.Y', $seit ) . ' haben ' . $tn . ' Personen den Test gemacht, ' . count( $kontakte ) . ' davon haben den Bericht angefordert.' );
	$h .= '<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:14px">'
		. '<tr style="background:#f3f1ee;text-align:left"><th>Datum</th><th>Name</th><th>Organisation</th><th>Gruppe</th><th>Score</th><th>Checklisten</th></tr>';
	foreach ( $kontakte as $k ) {
		$listen = array();
		foreach ( explode( ',', $k['checklisten'] ) as $id ) {
			$b = sc_bereich( $id );
			if ( $b ) {
				$listen[] = $b['name'];
			}
		}
		$h .= '<tr style="border-bottom:1px solid #eee"><td>' . esc_html( mysql2date( 'j.n.', $k['erstellt'] ) ) . '</td>'
			. '<td>' . esc_html( $k['name'] ) . '<br><a href="mailto:' . esc_attr( $k['email'] ) . '">' . esc_html( $k['email'] ) . '</a></td>'
			. '<td>' . esc_html( $k['organisation'] ) . ( $k['geraete'] ? '<br><span style="color:#8a837b">' . esc_html( $k['geraete'] ) . '</span>' : '' ) . '</td>'
			. '<td>' . esc_html( $gn[ $k['gruppe'] ] ?? $k['gruppe'] ) . '</td>'
			. '<td><strong>' . (int) $k['total'] . '</strong></td>'
			. '<td>' . esc_html( implode( ', ', $listen ) ) . ( $k['mail_ok'] ? '' : '<br><span style="color:#d23a2a">Mail nicht zugestellt</span>' ) . '</td></tr>';
	}
	$h .= '</table>';
	$h .= '<p style="margin:20px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=sc-kontakte' ) ) . '">Alle Kontakte im WordPress ansehen</a></p>';

	return wp_mail( $an, 'Selbsttest: ' . count( $kontakte ) . ' neue Kontakte', sc_mail_rahmen( $h ), array( 'Content-Type: text/html; charset=UTF-8' ) );
}
