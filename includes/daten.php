<?php
/**
 * Texte laden und speichern, Daten prüfen, Statistik berechnen.
 *
 * Die Texte liegen in der Datenbank (Option «sc_texte»). Die Datei texte.json im Plugin
 * ist nur die Ausgangsfassung. So bleiben deine Texte bei Plugin-Updates erhalten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SC_GRUPPEN = array( 'firma', 'verein', 'institution', 'privat' );
const SC_TYPEN   = array( 'karten', 'knoepfe', 'wahl', 'regler', 'skala', 'mehrfach', 'matrix' );
const SC_VERLAUF = 10;

/** Ausgangsfassung aus texte.json. */
function sc_texte_standard() {
	$pfad = SC_DIR . 'texte.json';
	if ( ! is_readable( $pfad ) ) {
		return new WP_Error( 'sc_texte', 'Die Datei texte.json fehlt im Plugin.' );
	}
	$d = json_decode( (string) file_get_contents( $pfad ), true );
	if ( ! is_array( $d ) ) {
		return new WP_Error( 'sc_texte', 'Die Datei texte.json im Plugin ist fehlerhaft.' );
	}
	return $d;
}

function sc_texte_standard_version() {
	$d = sc_texte_standard();
	return is_wp_error( $d ) ? 0 : (int) ( $d['version'] ?? 0 );
}

/** Aktuelle Texte. Beim ersten Aufruf werden sie aus texte.json übernommen. */
function sc_texte() {
	if ( isset( $GLOBALS['sc_texte_cache'] ) ) {
		return $GLOBALS['sc_texte_cache'];
	}
	$cache = &$GLOBALS['sc_texte_cache'];
	$d     = get_option( 'sc_texte' );
	if ( ! is_array( $d ) || empty( $d['fragen'] ) ) {
		$std = sc_texte_standard();
		if ( is_wp_error( $std ) ) {
			return $cache = $std;
		}
		$ok = sc_texte_pruefen( $std );
		if ( is_wp_error( $ok ) ) {
			return $cache = $ok;
		}
		update_option( 'sc_texte', $ok, false );
		update_option( 'sc_texte_basis', (int) ( $std['version'] ?? 0 ), false );
		if ( ! get_option( 'sc_texte_version' ) ) {
			update_option( 'sc_texte_version', 1, false );
		}
		$d = $ok;
	}
	return $cache = sc_texte_ergaenzen( $d );
}

/**
 * Speichert neue Texte: prüft sie, legt die alte Fassung im Verlauf ab, erhöht die Fragebogen-Version.
 * Gibt true oder WP_Error zurück.
 */
/**
 * Ergänzt fehlende allgemeine Texte aus der Ausgangsfassung (z. B. nach einem Update).
 * Ändert nichts, was du selbst geschrieben hast. Ausnahme: alte Standardtexte, die ersetzt wurden.
 */
function sc_texte_ergaenzen( $d ) {
	$std = sc_texte_standard();
	if ( is_wp_error( $std ) || empty( $std['text'] ) ) {
		return $d;
	}
	$ersetzt = array(
		'mail.einleitung' => 'Danke, dass du den Selbsttest gemacht hast. Hier ist dein Ergebnis mit den Checklisten, die du gewählt hast.',
		'mail.ampelTitel' => 'Deine Ampel pro Bereich',
		'mail.gesamt'     => 'Gesamtscore: {punkte} von 100 Punkten',
		'gesendet'        => 'Danke! Bericht und Checklisten sind unterwegs zu {mail}. Hier sind die Checklisten schon mal:',
		'kicker'          => 'Selbsttest Cybersicherheit',
		'schwachUndLeicht' => 'Am meisten Aufmerksamkeit braucht der Bereich «{schwach}». Am schnellsten selbst verbessern kannst du «{leicht}».',
		'berichtDatum'    => 'Selbsttest vom {datum}',
		'mail.betreff'    => 'Dein Ergebnis: Selbsttest Cybersicherheit',
		'mail.fuss'       => 'Du erhältst dieses E-Mail, weil du auf martisam.ch den Selbsttest gemacht und den Bericht angefordert hast.',
		'mail.gutTitel'   => 'Das machst du schon gut',
		'mail.gruenKeiner' => 'Am weitesten bist du schon bei: {bereich}.',
	);
	foreach ( $ersetzt as $pfad => $alt ) {
		$teile = explode( '.', $pfad );
		if ( 1 === count( $teile ) ) {
			if ( isset( $d['text'][ $pfad ], $std['text'][ $pfad ] ) && $d['text'][ $pfad ] === $alt ) {
				$d['text'][ $pfad ] = $std['text'][ $pfad ];
			}
			continue;
		}
		list( $a, $b ) = $teile;
		if ( isset( $d['text'][ $a ][ $b ], $std['text'][ $a ][ $b ] ) && $d['text'][ $a ][ $b ] === $alt ) {
			$d['text'][ $a ][ $b ] = $std['text'][ $a ][ $b ];
		}
	}
	// Version 1.4: alte, unveränderte Standardtexte und Checklisten durch die neuen ersetzen, Links ergänzen.
	$alt14 = json_decode( (string) @file_get_contents( SC_DIR . 'includes/alte-standards.json' ), true ) ?: array();
	foreach ( (array) ( $alt14['text'] ?? array() ) as $k => $v ) {
		if ( isset( $d['text'][ $k ], $std['text'][ $k ] ) && in_array( $d['text'][ $k ], (array) $v, true ) ) {
			$d['text'][ $k ] = $std['text'][ $k ];
		}
	}
	$std_b = array();
	foreach ( (array) ( $std['bereiche'] ?? array() ) as $b ) {
		$std_b[ $b['id'] ] = $b;
	}
	foreach ( (array) ( $d['bereiche'] ?? array() ) as $i => $b ) {
		$id = $b['id'] ?? '';
		if ( ! isset( $std_b[ $id ] ) ) {
			continue;
		}
		if ( ! isset( $b['links'] ) ) {
			$d['bereiche'][ $i ]['links'] = $std_b[ $id ]['links'] ?? array();
		}
		if ( isset( $alt14['checklisten'][ $id ] ) && ( $b['checkliste'] ?? null ) === $alt14['checklisten'][ $id ] ) {
			$d['bereiche'][ $i ]['checkliste'] = $std_b[ $id ]['checkliste'];
		}
	}
	foreach ( $std['text'] as $k => $v ) {
		if ( ! isset( $d['text'][ $k ] ) ) {
			$d['text'][ $k ] = $v;
		} elseif ( is_array( $v ) && is_array( $d['text'][ $k ] ) ) {
			$d['text'][ $k ] += $v;
		}
	}
	return $d;
}

/** Links eines Bereichs: Titel, https-Adresse, optional Zielgruppen. */
function sc_links_pruefen( $links, $name, &$f ) {
	$out = array();
	foreach ( (array) $links as $l ) {
		if ( ! is_array( $l ) ) {
			continue;
		}
		$titel = trim( wp_kses( (string) ( $l['titel'] ?? '' ), array() ) );
		$url   = trim( (string) ( $l['url'] ?? '' ) );
		if ( '' === $titel && '' === $url ) {
			continue;
		}
		if ( '' === $titel || ! preg_match( '#^https?://[^\s<>"]+$#i', $url ) || esc_url_raw( $url, array( 'http', 'https' ) ) !== $url ) {
			$f[] = 'Im Bereich «' . $name . '» hat ein Link keinen Titel oder keine gültige Adresse (sie muss mit https:// beginnen).';
			continue;
		}
		$x = array( 'titel' => $titel, 'url' => $url );
		$unbekannt = array_diff( (array) ( $l['gruppen'] ?? array() ), SC_GRUPPEN );
		if ( $unbekannt ) {
			$f[] = 'Im Bereich «' . $name . '» nennt der Link «' . $titel . '» eine unbekannte Zielgruppe: ' . implode( ', ', array_map( 'sanitize_text_field', $unbekannt ) ) . '. Möglich sind: ' . implode( ', ', SC_GRUPPEN ) . '.';
		}
		$g = array_values( array_intersect( SC_GRUPPEN, (array) ( $l['gruppen'] ?? array() ) ) );
		if ( $g && count( $g ) < count( SC_GRUPPEN ) ) {
			$x['gruppen'] = $g;
		}
		$out[] = $x;
	}
	return array_slice( $out, 0, 5 );
}

function sc_texte_speichern( $neu, $notiz = '' ) {
	$ok = sc_texte_pruefen( $neu );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$alt = get_option( 'sc_texte' );
	if ( is_array( $alt ) ) {
		$verlauf = (array) get_option( 'sc_texte_verlauf', array() );
		array_unshift( $verlauf, array(
			'zeit'    => current_time( 'mysql' ),
			'version' => (int) get_option( 'sc_texte_version', 1 ),
			'person'  => wp_get_current_user()->display_name ?? '',
			'notiz'   => $notiz,
			'daten'   => $alt,
		) );
		update_option( 'sc_texte_verlauf', array_slice( $verlauf, 0, SC_VERLAUF ), false );
	}
	update_option( 'sc_texte', $ok, false );
	update_option( 'sc_texte_version', (int) get_option( 'sc_texte_version', 1 ) + 1, false );
	delete_transient( 'sc_statistik' );
	unset( $GLOBALS['sc_texte_cache'] );
	return true;
}

/* ---------------------------------------------------------------
 * Prüfung der Texte
 * ------------------------------------------------------------- */
function sc_ist_liste( $a ) {
	return is_array( $a ) && array_keys( $a ) === range( 0, count( $a ) - 1 );
}

/** Text oder {alle, privat}: als bereinigter Wert zurück. */
function sc_text_wert( $v ) {
	if ( is_array( $v ) && ! sc_ist_liste( $v ) ) {
		$o = array();
		foreach ( array( 'alle', 'privat', 'firma', 'verein', 'institution' ) as $k ) {
			if ( isset( $v[ $k ] ) && '' !== trim( (string) $v[ $k ] ) ) {
				$o[ $k ] = wp_kses( (string) $v[ $k ], array() );
			}
		}
		if ( ! isset( $o['alle'] ) ) {
			$o['alle'] = (string) reset( $o );
		}
		return count( $o ) === 1 ? $o['alle'] : $o;
	}
	return wp_kses( (string) $v, array() );
}

function sc_id_ok( $id ) {
	return is_string( $id ) && preg_match( '/^[a-z0-9][a-z0-9_-]{0,31}$/', $id );
}

/** Liste von {id, text, punkte?, icon?, archiviert?} prüfen. */
function sc_antwortliste_pruefen( $liste, $wo, &$fehler ) {
	$out = array();
	$ids = array();
	foreach ( (array) $liste as $i => $a ) {
		if ( ! is_array( $a ) || ! sc_id_ok( $a['id'] ?? null ) ) {
			$fehler[] = "$wo: Antwort " . ( $i + 1 ) . ' hat keine gültige Kennung.';
			continue;
		}
		if ( isset( $ids[ $a['id'] ] ) ) {
			$fehler[] = "$wo: Die Kennung «{$a['id']}» kommt zweimal vor.";
		}
		$ids[ $a['id'] ] = true;
		$x = array( 'id' => $a['id'], 'text' => sc_text_wert( $a['text'] ?? '' ) );
		if ( array_key_exists( 'punkte', $a ) && null !== $a['punkte'] && '' !== $a['punkte'] ) {
			if ( ! is_numeric( $a['punkte'] ) || $a['punkte'] < 0 || $a['punkte'] > 1 ) {
				$fehler[] = "$wo: Punkte müssen zwischen 0 und 1 liegen (Antwort «{$a['id']}»).";
			}
			$x['punkte'] = round( (float) $a['punkte'], 3 );
		} elseif ( array_key_exists( 'punkte', $a ) ) {
			$x['punkte'] = null;
		}
		if ( ! empty( $a['icon'] ) ) {
			$x['icon'] = sanitize_key( $a['icon'] );
		}
		if ( ! empty( $a['archiviert'] ) ) {
			$x['archiviert'] = true;
		}
		$out[] = $x;
	}
	return $out;
}

/** Prüft und bereinigt die ganze Textsammlung. Gibt das bereinigte Array oder WP_Error zurück. */
function sc_texte_pruefen( $d ) {
	$f = array();
	if ( ! is_array( $d ) ) {
		return new WP_Error( 'sc_pruefen', 'Die Texte konnten nicht gelesen werden.' );
	}
	$out = array( 'version' => (int) ( $d['version'] ?? 0 ) );

	// Allgemeine Texte
	$text = array();
	foreach ( (array) ( $d['text'] ?? array() ) as $k => $v ) {
		if ( ! preg_match( '/^[a-zA-Z0-9_]{1,40}$/', (string) $k ) ) {
			continue;
		}
		if ( is_array( $v ) ) {
			$sub = array();
			foreach ( $v as $k2 => $v2 ) {
				if ( preg_match( '/^[a-zA-Z0-9_]{1,40}$/', (string) $k2 ) ) {
					$sub[ $k2 ] = wp_kses( (string) $v2, array() );
				}
			}
			$text[ $k ] = $sub;
		} else {
			$text[ $k ] = wp_kses( (string) $v, array() );
		}
	}
	foreach ( array( 'titel', 'frage', 'von', 'weiter', 'zurueck', 'auswertung' ) as $pflicht ) {
		if ( empty( $text[ $pflicht ] ) ) {
			$f[] = "Der allgemeine Text «$pflicht» fehlt.";
		}
	}
	$out['text'] = $text;

	// Bereiche
	$bids = array();
	$out['bereiche'] = array();
	foreach ( (array) ( $d['bereiche'] ?? array() ) as $b ) {
		if ( ! is_array( $b ) || ! preg_match( '/^[a-z0-9_]{1,10}$/', $b['id'] ?? '' ) ) {
			$f[] = 'Ein Bereich hat keine gültige Kennung.';
			continue;
		}
		$bids[ $b['id'] ] = true;
		$out['bereiche'][] = array(
			'id'         => $b['id'],
			'name'       => wp_kses( (string) ( $b['name'] ?? $b['id'] ), array() ),
			'gewicht'    => max( 0.1, min( 5, (float) ( $b['gewicht'] ?? 1 ) ) ),
			'leicht'     => (int) ( $b['leicht'] ?? 5 ),
			'schritt'    => wp_kses( (string) ( $b['schritt'] ?? '' ), array() ),
			'lob'        => wp_kses( (string) ( $b['lob'] ?? '' ), array() ),
			'checkliste' => array_values( array_filter( array_map( function ( $x ) {
				return trim( wp_kses( (string) $x, array() ) );
			}, (array) ( $b['checkliste'] ?? array() ) ) ) ),
			'links'      => sc_links_pruefen( $b['links'] ?? array(), $b['name'] ?? $b['id'], $f ),
		);
	}
	if ( ! $out['bereiche'] ) {
		$f[] = 'Es gibt keine Bereiche.';
	}

	// Fragen
	$qids          = array();
	$out['fragen'] = array();
	foreach ( (array) ( $d['fragen'] ?? array() ) as $n => $q ) {
		$nr = $n + 1;
		if ( ! is_array( $q ) || ! sc_id_ok( $q['id'] ?? null ) ) {
			$f[] = "Frage $nr hat keine gültige Kennung.";
			continue;
		}
		$id = $q['id'];
		$wo = "Frage $nr («" . wp_strip_all_tags( is_array( $q['frage'] ?? '' ) ? ( $q['frage']['alle'] ?? '' ) : ( $q['frage'] ?? '' ) ) . '»)';
		if ( isset( $qids[ $id ] ) ) {
			$f[] = "$wo: Die Kennung «$id» kommt zweimal vor.";
		}
		$typ = $q['typ'] ?? '';
		if ( ! in_array( $typ, SC_TYPEN, true ) ) {
			$f[] = "$wo: Unbekannter Fragetyp «$typ».";
		}
		$x = array( 'id' => $id, 'typ' => $typ, 'frage' => sc_text_wert( $q['frage'] ?? '' ) );
		if ( '' === ( is_array( $x['frage'] ) ? $x['frage']['alle'] : $x['frage'] ) ) {
			$f[] = "Frage $nr hat keinen Fragetext.";
		}
		if ( ! empty( $q['bereich'] ) ) {
			if ( ! isset( $bids[ $q['bereich'] ] ) ) {
				$f[] = "$wo: Den Bereich «{$q['bereich']}» gibt es nicht.";
			}
			$x['bereich'] = $q['bereich'];
		}
		foreach ( array( 'hilfe', 'erklaerung', 'tipp', 'keine', 'etikett' ) as $k ) {
			if ( isset( $q[ $k ] ) && '' !== $q[ $k ] && array() !== $q[ $k ] ) {
				$x[ $k ] = sc_text_wert( $q[ $k ] );
			}
		}
		if ( isset( $q['gewicht'] ) && '' !== $q['gewicht'] ) {
			$x['gewicht'] = max( 0.1, min( 5, (float) $q['gewicht'] ) );
		}
		if ( ! empty( $q['ohnePunkte'] ) ) {
			$x['ohnePunkte'] = true;
		}
		if ( ! empty( $q['archiviert'] ) ) {
			$x['archiviert'] = true;
		}
		if ( ! empty( $q['nur'] ) ) {
			$x['nur'] = array_values( array_intersect( SC_GRUPPEN, (array) $q['nur'] ) );
			if ( ! $x['nur'] || count( $x['nur'] ) === count( SC_GRUPPEN ) ) {
				unset( $x['nur'] );
			}
		}
		if ( 'mehrfach' === $typ && ! empty( $q['wertung'] ) && in_array( $q['wertung'], array( 'max', 'mix' ), true ) ) {
			$x['wertung'] = $q['wertung'];
		}
		if ( 'skala' === $typ ) {
			$x['enden'] = array( sc_text_wert( $q['enden'][0] ?? '' ), sc_text_wert( $q['enden'][1] ?? '' ) );
		}
		if ( 'matrix' === $typ ) {
			foreach ( array( 'zeilen', 'spalten' ) as $k ) {
				$v = $q[ $k ] ?? array();
				if ( is_array( $v ) && ! sc_ist_liste( $v ) ) {
					$x[ $k ] = array();
					foreach ( $v as $g => $liste ) {
						if ( in_array( $g, array( 'alle', 'privat', 'firma', 'verein', 'institution' ), true ) ) {
							$x[ $k ][ $g ] = sc_antwortliste_pruefen( $liste, "$wo, $k", $f );
						}
					}
				} else {
					$x[ $k ] = sc_antwortliste_pruefen( $v, "$wo, $k", $f );
				}
				if ( empty( $x[ $k ] ) ) {
					$f[] = "$wo: Die Matrix braucht $k.";
				}
			}
		} elseif ( 'skala' !== $typ ) {
			$x['antworten'] = sc_antwortliste_pruefen( $q['antworten'] ?? array(), $wo, $f );
			$aktiv          = array_filter( $x['antworten'], function ( $a ) {
				return empty( $a['archiviert'] );
			} );
			if ( count( $aktiv ) < 2 ) {
				$f[] = "$wo: Es braucht mindestens zwei Antworten.";
			}
		}
		if ( ! empty( $q['wenn'] ) && is_array( $q['wenn'] ) ) {
			$w = array_intersect_key( $q['wenn'], array_flip( array( 'frage', 'gleich', 'auswahl', 'zeile', 'nicht' ) ) );
			if ( empty( $w['frage'] ) || ! isset( $qids[ $w['frage'] ] ) ) {
				$f[] = "$wo: Die Bedingung bezieht sich auf eine Frage, die vorher nicht vorkommt.";
			}
			$x['wenn'] = $w;
		}
		$qids[ $id ]     = true;
		$out['fragen'][] = $x;
	}
	$erste = $out['fragen'][0] ?? null;
	if ( ! $erste || 'gruppe' !== $erste['id'] ) {
		$f[] = 'Die erste Frage muss die Frage nach der Gruppe sein (Kennung «gruppe»).';
	} else {
		$g = wp_list_pluck( $erste['antworten'] ?? array(), 'id' );
		if ( array_diff( SC_GRUPPEN, $g ) ) {
			$f[] = 'Die Frage nach der Gruppe braucht die Antworten mit den Kennungen firma, verein, institution und privat.';
		}
	}
	if ( $f ) {
		return new WP_Error( 'sc_pruefen', implode( "\n", array_unique( $f ) ) );
	}
	return $out;
}

/* ---------------------------------------------------------------
 * Zugriff auf Bereiche und Fragen
 * ------------------------------------------------------------- */
function sc_bereich_ids() {
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		return array( 'pw', 'upd', 'bak', 'mail', 'ger', 'net', 'web', 'not' );
	}
	return wp_list_pluck( $d['bereiche'], 'id' );
}

function sc_bereich( $id ) {
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		return null;
	}
	foreach ( $d['bereiche'] as $b ) {
		if ( $b['id'] === $id ) {
			return $b;
		}
	}
	return null;
}

function sc_frage( $id ) {
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		return null;
	}
	foreach ( $d['fragen'] as $f ) {
		if ( $f['id'] === $id ) {
			return $f;
		}
	}
	return null;
}

/** Text in der passenden Fassung. Ohne Gruppe: «alle». */
function sc_tx( $v, $gruppe = null ) {
	if ( is_array( $v ) && ! sc_ist_liste( $v ) ) {
		if ( $gruppe && isset( $v[ $gruppe ] ) ) {
			return $v[ $gruppe ];
		}
		if ( 'privat' === $gruppe && isset( $v['privat'] ) ) {
			return $v['privat'];
		}
		return $v['alle'] ?? reset( $v );
	}
	return $v;
}

function sc_ampel( $p ) {
	return $p >= 75 ? 'g' : ( $p >= 45 ? 'y' : 'r' );
}

function sc_punkte( $v ) {
	if ( null === $v || '' === $v || ! is_numeric( $v ) ) {
		return null;
	}
	return max( 0, min( 100, (int) round( $v ) ) );
}

function sc_bereiche_pruefen( $areas ) {
	$out = array();
	foreach ( sc_bereich_ids() as $id ) {
		$out[ $id ] = is_array( $areas ) && array_key_exists( $id, $areas ) ? sc_punkte( $areas[ $id ] ) : null;
	}
	return $out;
}

/** Geräte-Matrix {computer: s2, ...} in Stufen 0 bis 4 umwandeln (Position der Spalte). */
function sc_geraete_pruefen( $g ) {
	$out = array( null, null, null );
	$f   = sc_frage( 'geraete' );
	if ( ! $f || ! is_array( $g ) ) {
		return $out;
	}
	$spalten = wp_list_pluck( (array) sc_tx( $f['spalten'] ), 'id' );
	foreach ( array( 'computer', 'tablets', 'handys' ) as $i => $zeile ) {
		$v = $g[ $zeile ] ?? null;
		if ( is_string( $v ) ) {
			$pos = array_search( $v, $spalten, true );
			$out[ $i ] = false === $pos ? null : min( 4, (int) $pos );
		}
	}
	return $out;
}

function sc_geraete_text( $g, $gruppe ) {
	$f = sc_frage( 'geraete' );
	if ( ! $f ) {
		return '';
	}
	$zeilen  = (array) sc_tx( $f['zeilen'], $gruppe );
	$spalten = (array) sc_tx( $f['spalten'], $gruppe );
	$teile   = array();
	foreach ( array_values( $zeilen ) as $i => $z ) {
		if ( isset( $g[ $i ] ) && null !== $g[ $i ] && isset( $spalten[ $g[ $i ] ] ) ) {
			$teile[] = sc_tx( $z['text'], $gruppe ) . ': ' . sc_tx( $spalten[ $g[ $i ] ]['text'], $gruppe );
		}
	}
	return implode( ', ', $teile );
}

/** Alle Kennungen, die als Antwort auf eine Frage vorkommen dürfen (auch archivierte). */
function sc_erlaubte_ids( $q ) {
	$ids = array();
	foreach ( array( 'antworten', 'zeilen', 'spalten' ) as $k ) {
		if ( empty( $q[ $k ] ) ) {
			continue;
		}
		$v      = $q[ $k ];
		$listen = sc_ist_liste( $v ) ? array( $v ) : array_values( $v );
		foreach ( $listen as $l ) {
			foreach ( (array) $l as $a ) {
				$ids[ $k ][ $a['id'] ] = true;
			}
		}
	}
	return $ids;
}

/** Antworten: nur bekannte Fragen und Kennungen. */
function sc_antworten_pruefen( $a ) {
	$out = array();
	$d   = sc_texte();
	if ( ! is_array( $a ) || is_wp_error( $d ) ) {
		return $out;
	}
	foreach ( $d['fragen'] as $q ) {
		$id = $q['id'];
		if ( ! array_key_exists( $id, $a ) ) {
			continue;
		}
		$v   = $a[ $id ];
		$ids = sc_erlaubte_ids( $q );
		if ( 'skip' === $v ) {
			$out[ $id ] = 'skip';
		} elseif ( 'skala' === $q['typ'] ) {
			if ( is_numeric( $v ) && $v >= 1 && $v <= 5 ) {
				$out[ $id ] = (int) $v;
			}
		} elseif ( 'matrix' === $q['typ'] && is_array( $v ) ) {
			$m = array();
			foreach ( $v as $z => $s ) {
				if ( isset( $ids['zeilen'][ $z ], $ids['spalten'][ $s ] ) ) {
					$m[ $z ] = $s;
				}
			}
			$out[ $id ] = (object) $m;
		} elseif ( 'mehrfach' === $q['typ'] && is_array( $v ) ) {
			$out[ $id ] = array_values( array_filter( $v, function ( $x ) use ( $ids ) {
				return is_string( $x ) && ( 'keine' === $x || isset( $ids['antworten'][ $x ] ) );
			} ) );
		} elseif ( is_string( $v ) && isset( $ids['antworten'][ $v ] ) ) {
			$out[ $id ] = $v;
		}
	}
	return $out;
}

/** Einfache Begrenzung pro Besucher (IP wird nur gehasht und kurz zwischengespeichert). */
function sc_limit( $art, $max, $sekunden ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'sc_lim_' . $art . '_' . substr( hash_hmac( 'sha256', $ip, wp_salt() ), 0, 20 );
	$n   = (int) get_transient( $key );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $key, $n + 1, $sekunden );
	return true;
}

/** Öffentliche, zusammengefasste Statistik (ohne Einzeldaten). */
function sc_statistik_oeffentlich() {
	$cached = get_transient( 'sc_statistik' );
	if ( false !== $cached ) {
		return $cached;
	}
	global $wpdb;
	$t   = $wpdb->prefix . 'sc_teilnahmen';
	$ids = sc_bereich_ids();
	$sel = 'COUNT(*) n, AVG(total) total';
	foreach ( $ids as $id ) {
		$sel .= ", AVG(a_$id) a_$id";
	}
	$row = $wpdb->get_row( "SELECT $sel FROM $t", ARRAY_A ); // phpcs:ignore
	$out = array(
		'n'       => (int) ( $row['n'] ?? 0 ),
		'total'   => (int) round( (float) ( $row['total'] ?? 0 ) ),
		'areas'   => new stdClass(),
		'gruppen' => new stdClass(),
		'hist'    => array_fill( 0, 101, 0 ),
	);
	foreach ( $ids as $id ) {
		$out['areas']->$id = isset( $row[ "a_$id" ] ) ? (int) round( (float) $row[ "a_$id" ] ) : null;
	}
	foreach ( $wpdb->get_results( "SELECT gruppe, COUNT(*) n, AVG(total) total FROM $t GROUP BY gruppe", ARRAY_A ) as $g ) { // phpcs:ignore
		$k                  = $g['gruppe'];
		$out['gruppen']->$k = array( 'n' => (int) $g['n'], 'total' => (int) round( (float) $g['total'] ) );
	}
	foreach ( $wpdb->get_results( "SELECT total, COUNT(*) n FROM $t GROUP BY total", ARRAY_A ) as $h ) { // phpcs:ignore
		$out['hist'][ max( 0, min( 100, (int) $h['total'] ) ) ] = (int) $h['n'];
	}
	set_transient( 'sc_statistik', $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}
