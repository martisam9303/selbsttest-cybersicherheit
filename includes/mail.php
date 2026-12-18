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

/** Bericht mit Ampel, Checklisten und Hilfsangebot. */
function sc_bericht_senden( $name, $email, $gruppe, $total, $areas, $listen ) {
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		return false;
	}
	$t  = $d['text'];
	$m  = $t['mail'] ?? array();
	$e  = sc_einstellung();
	$f  = array( 'r' => $e['rot'], 'y' => $e['gelb'], 'g' => $e['gruen'] );
	$r  = function ( $s, $map ) {
		return preg_replace_callback( '/\{(\w+)\}/', function ( $x ) use ( $map ) {
			return $map[ $x[1] ] ?? $x[0];
		}, (string) $s );
	};

	$h  = sc_mail_absatz( $r( $m['anrede'] ?? 'Hallo {name}', array( 'name' => $name ) ) . ',' );
	$h .= sc_mail_absatz( $m['einleitung'] ?? '' );
	$h .= '<p style="margin:18px 0;font-size:22px;font-weight:bold;color:' . esc_attr( $f[ sc_ampel( $total ) ] ) . '">'
		. esc_html( $r( $m['gesamt'] ?? '{punkte} / 100', array( 'punkte' => $total ) ) ) . '</p>';

	// Ampel, sortiert von schwach nach stark
	$liste = array();
	foreach ( $d['bereiche'] as $b ) {
		if ( isset( $areas[ $b['id'] ] ) && null !== $areas[ $b['id'] ] ) {
			$liste[] = $b + array( 'p' => $areas[ $b['id'] ] );
		}
	}
	usort( $liste, function ( $a, $b ) {
		return $a['p'] <=> $b['p'];
	} );
	$h .= '<h2 style="font-size:19px;margin:22px 0 10px">' . esc_html( $m['ampelTitel'] ?? 'Ampel' ) . '</h2>';
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">';
	foreach ( $liste as $b ) {
		$l  = sc_ampel( $b['p'] );
		$h .= '<tr><td width="22" valign="top" style="padding:10px 0"><span style="display:inline-block;width:14px;height:14px;border-radius:7px;background:' . esc_attr( $f[ $l ] ) . '"></span></td>'
			. '<td style="padding:10px 0;border-bottom:1px solid #eee"><strong>' . esc_html( $b['name'] ) . '</strong> · ' . (int) $b['p'] . ' / 100 · ' . esc_html( $t['ampel'][ $l ] ?? '' )
			. '<br><span style="color:#5d5750;font-size:15px">' . esc_html( 'g' === $l ? ( $b['lob'] ?? '' ) : ( $b['schritt'] ?? '' ) ) . '</span></td></tr>';
	}
	$h .= '</table>';

	// Checklisten
	$h .= '<h2 style="font-size:19px;margin:26px 0 6px">' . esc_html( $m['checklistenTitel'] ?? 'Checklisten' ) . '</h2>';
	foreach ( $listen as $id ) {
		$b = sc_bereich( $id );
		if ( ! $b ) {
			continue;
		}
		$h .= '<h3 style="font-size:17px;margin:16px 0 6px">' . esc_html( $b['name'] ) . '</h3><ol style="margin:0 0 10px;padding-left:22px">';
		foreach ( (array) ( $b['checkliste'] ?? array() ) as $punkt ) {
			$h .= '<li style="margin-bottom:6px">' . esc_html( $punkt ) . '</li>';
		}
		$h .= '</ol>';
	}

	// Hilfsangebot
	$h .= '<div style="background:' . esc_attr( $e['text'] ) . ';color:#ffffff;border-radius:10px;padding:20px 22px;margin:26px 0">'
		. '<h2 style="font-size:19px;margin:0 0 8px;color:#ffffff">' . esc_html( $t['hilfeTitel'] ?? '' ) . '</h2>'
		. '<p style="margin:0 0 12px;color:#ffffff">' . esc_html( $t['hilfeText'] ?? '' ) . '</p>';
	if ( $e['telefon'] ) {
		$h .= '<p style="margin:0 0 6px;font-weight:bold;color:#ffffff">' . esc_html( $e['telefon'] ) . '</p>';
	}
	if ( $e['kontakt_mail'] ) {
		$h .= '<p style="margin:0 0 6px;font-weight:bold;color:#ffffff">' . esc_html( $e['kontakt_mail'] ) . '</p>';
	}
	if ( $e['kontakt_link'] ) {
		$h .= '<p style="margin:14px 0 0"><a href="' . esc_url( $e['kontakt_link'] ) . '" style="display:inline-block;background:' . esc_attr( $e['akzent'] ) . ';color:#ffffff;text-decoration:none;font-weight:bold;padding:10px 20px;border-radius:999px">'
			. esc_html( $t['kontaktKnopf'] ?? 'Kontakt' ) . '</a></p>';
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
