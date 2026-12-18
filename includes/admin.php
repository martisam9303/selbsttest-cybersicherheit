<?php
/**
 * Backend: Statistik, Kontakte, Einstellungen, Export.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_menu_page( 'Selbsttest', 'Selbsttest', 'manage_options', 'sc-statistik', 'sc_seite_statistik', 'dashicons-shield', 58 );
	add_submenu_page( 'sc-statistik', 'Statistik', 'Statistik', 'manage_options', 'sc-statistik', 'sc_seite_statistik' );
	add_submenu_page( 'sc-statistik', 'Kontakte', 'Kontakte', 'manage_options', 'sc-kontakte', 'sc_seite_kontakte' );
	add_submenu_page( 'sc-statistik', 'Einstellungen', 'Einstellungen', 'manage_options', 'sc-einstellungen', 'sc_seite_einstellungen' );
} );

add_action( 'admin_init', function () {
	register_setting( 'sc_einstellungen', 'sc_einstellungen', array( 'sanitize_callback' => 'sc_einstellungen_bereinigen' ) );
	if ( get_option( 'sc_db_version' ) !== SC_VERSION ) {
		sc_tabellen_anlegen();
		// Alte Standard-Akzentfarbe durch das Orange von martisam.ch ersetzen (nur wenn nie geändert)
		$e = get_option( 'sc_einstellungen' );
		// Alte Standardfarben auf das ruhigere Design umstellen (nur Werte, die nie geändert wurden)
		$neu = array(
			'akzent'      => array( '#c8371e', '#e8742a' ),
			'hintergrund' => array( '#e7e4df', '#f2f3f3' ),
			'text'        => array( '#141210', '#1d2124' ),
			'text_leise'  => array( '#5d5750', '#5d6266' ),
			'linie'       => array( '#d3cec6', '#dfe2e3' ),
		);
		if ( is_array( $e ) ) {
			foreach ( $neu as $k => $w ) {
				if ( ( $e[ $k ] ?? '' ) === $w[0] ) {
					$e[ $k ] = $w[1];
				}
			}
			update_option( 'sc_einstellungen', $e );
		}
	}
} );

add_action( 'admin_notices', function () {
	$d = sc_texte();
	if ( is_wp_error( $d ) && current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-error"><p><strong>Selbsttest:</strong> ' . esc_html( $d->get_error_message() ) . '</p></div>';
	}
} );

function sc_einstellungen_bereinigen( $in ) {
	$s   = sc_standard_einstellungen();
	$out = array();
	foreach ( array( 'telefon', 'absender_name', 'schrift' ) as $k ) {
		$out[ $k ] = sanitize_text_field( $in[ $k ] ?? $s[ $k ] );
	}
	foreach ( array( 'kontakt_mail', 'antwort_adresse', 'zusammenfassung_an' ) as $k ) {
		$out[ $k ] = sanitize_email( $in[ $k ] ?? '' );
	}
	$out['adresse'] = sanitize_textarea_field( $in['adresse'] ?? '' );
	foreach ( array( 'kontakt_link', 'datenschutz_link', 'foto_url', 'logo_url' ) as $k ) {
		$out[ $k ] = esc_url_raw( $in[ $k ] ?? '' );
	}
	foreach ( array( 'akzent', 'rot', 'gelb', 'gruen', 'hintergrund', 'karte', 'text', 'text_leise', 'linie', 'hilfe_hintergrund', 'hilfe_text' ) as $k ) {
		$out[ $k ] = sanitize_hex_color( $in[ $k ] ?? '' ) ?: $s[ $k ];
	}
	$out['zusammenfassung_tag']       = min( 7, max( 1, (int) ( $in['zusammenfassung_tag'] ?? 1 ) ) );
	$out['zusammenfassung_stunde']    = min( 23, max( 0, (int) ( $in['zusammenfassung_stunde'] ?? 8 ) ) );
	$out['zusammenfassung_intervall'] = in_array( (int) ( $in['zusammenfassung_intervall'] ?? 1 ), array( 1, 2, 4 ), true ) ? (int) $in['zusammenfassung_intervall'] : 1;
	$out['aufbewahrung_monate']       = min( 60, max( 1, (int) ( $in['aufbewahrung_monate'] ?? 12 ) ) );
	$out['rundung']                   = min( 40, max( 0, (int) ( $in['rundung'] ?? 18 ) ) );
	$out['knopf_rundung']             = min( 999, max( 0, (int) ( $in['knopf_rundung'] ?? 999 ) ) );
	$out['daten_loeschen']            = empty( $in['daten_loeschen'] ) ? 0 : 1;
	$out['einleitung']                = empty( $in['einleitung'] ) ? 0 : 1;
	return $out;
}

/* ---------------------------------------------------------------
 * Einstellungen
 * ------------------------------------------------------------- */
function sc_seite_einstellungen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_media();
	add_action( 'admin_footer', function () {
		?>
		<script>
		document.addEventListener('click', function (e) {
			var b = e.target.closest('.sc-medien'); if (!b || !window.wp || !wp.media) return;
			e.preventDefault();
			var f = wp.media({ title: 'Bild wählen', library: { type: 'image' }, multiple: false });
			f.on('select', function () { var a = f.state().get('selection').first().toJSON(); document.getElementById(b.dataset.ziel).value = a.url; });
			f.open();
		});
		</script>
		<?php
	} );
	$e    = sc_einstellung();
	$n    = 'sc_einstellungen';
	$tage = array( 1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag' );
	$feld = function ( $k, $label, $typ = 'text', $hilfe = '' ) use ( $e, $n ) {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" id="%1$s" name="%4$s[%1$s]" value="%5$s" class="%6$s">%7$s</td></tr>',
			esc_attr( $k ), esc_html( $label ), esc_attr( $typ ), esc_attr( $n ), esc_attr( $e[ $k ] ),
			'color' === $typ ? '' : ( 'number' === $typ ? 'small-text' : 'regular-text' ),
			$hilfe ? '<p class="description">' . esc_html( $hilfe ) . '</p>' : ''
		);
	};
	?>
	<div class="wrap">
		<h1>Selbsttest: Einstellungen</h1>
		<?php sc_aktions_meldung(); ?>
		<p>Den Test bindest du mit dem Shortcode <code>[sicherheitscheck]</code> in eine Seite ein, in Thrive Architect mit dem Element «Shortcode».
		Fragen und Texte bearbeitest du unter <a href="<?php echo esc_url( admin_url( 'admin.php?page=sc-texte' ) ); ?>">Selbsttest &gt; Fragen und Texte</a>.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'sc_einstellungen' ); ?>
			<h2>Kontakt und Hilfsangebot</h2>
			<table class="form-table" role="presentation">
				<?php
				$feld( 'telefon', 'Telefon' );
				$feld( 'kontakt_mail', 'E-Mail für Anfragen', 'email', 'Erscheint im Hilfsangebot. Leer lassen, wenn nur Telefon und Kontaktseite erscheinen sollen.' );
				$feld( 'kontakt_link', 'Link zur Kontaktseite', 'url' );
				$feld( 'datenschutz_link', 'Link zur Datenschutzerklärung', 'url' );
				?>
				<tr><th scope="row"><label for="adresse">Adresse</label></th><td><textarea id="adresse" name="<?php echo esc_attr( $n ); ?>[adresse]" rows="2" class="regular-text"><?php echo esc_textarea( $e['adresse'] ); ?></textarea></td></tr>
				<?php foreach ( array( 'foto_url' => 'Foto (rund angezeigt)', 'logo_url' => 'Logo (oben im Mail und im Bericht)' ) as $k => $l ) : ?>
				<tr><th scope="row"><label for="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></label></th><td>
					<input type="url" id="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $n ); ?>[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $e[ $k ] ); ?>" class="regular-text">
					<button type="button" class="button sc-medien" data-ziel="<?php echo esc_attr( $k ); ?>">Aus Mediathek wählen</button>
					<?php if ( $e[ $k ] ) : ?><br><img src="<?php echo esc_url( $e[ $k ] ); ?>" alt="" style="max-height:70px;margin-top:8px<?php echo 'foto_url' === $k ? ';border-radius:50%' : ''; ?>"><?php endif; ?>
				</td></tr>
				<?php endforeach; ?>
			</table>
			<h2>E-Mails</h2>
			<table class="form-table" role="presentation">
				<?php
				$feld( 'antwort_adresse', 'Antwort-Adresse', 'email', 'Wenn jemand auf den Bericht antwortet, geht die Antwort an diese Adresse.' );
				$feld( 'absender_name', 'Name zur Antwort-Adresse' );
				$feld( 'zusammenfassung_an', 'Zusammenfassung an', 'email', 'An diese Adresse geht die Zusammenfassung mit den neuen Kontakten. Leer lassen, um sie auszuschalten.' );
				?>
				<tr><th scope="row">Zusammenfassung senden</th><td>
					<select name="<?php echo esc_attr( $n ); ?>[zusammenfassung_intervall]">
						<?php foreach ( array( 1 => 'jede Woche', 2 => 'alle zwei Wochen', 4 => 'alle vier Wochen' ) as $v => $l ) : ?>
							<option value="<?php echo (int) $v; ?>" <?php selected( (int) $e['zusammenfassung_intervall'], $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
					am
					<select name="<?php echo esc_attr( $n ); ?>[zusammenfassung_tag]">
						<?php foreach ( $tage as $v => $l ) : ?>
							<option value="<?php echo (int) $v; ?>" <?php selected( (int) $e['zusammenfassung_tag'], $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
					ab
					<select name="<?php echo esc_attr( $n ); ?>[zusammenfassung_stunde]">
						<?php for ( $h = 0; $h < 24; $h++ ) : ?>
							<option value="<?php echo (int) $h; ?>" <?php selected( (int) $e['zusammenfassung_stunde'], $h ); ?>><?php echo esc_html( sprintf( '%02d:00', $h ) ); ?></option>
						<?php endfor; ?>
					</select> Uhr
					<p class="description">Gibt es keine neuen Kontakte, kommt kein Mail. WordPress löst den Versand beim nächsten Besuch der Website nach dieser Zeit aus.</p>
				</td></tr>
			</table>
			<h2>Aussehen</h2>
			<table class="form-table" role="presentation">
				<?php
				$feld( 'akzent', 'Akzentfarbe (Knöpfe, Auswahl)', 'color' );
				$feld( 'hilfe_hintergrund', 'Hilfsangebot: Hintergrund', 'color' );
				$feld( 'hilfe_text', 'Hilfsangebot: Schrift', 'color' );
				$feld( 'rot', 'Ampel rot', 'color' );
				$feld( 'gelb', 'Ampel gelb', 'color' );
				$feld( 'gruen', 'Ampel grün', 'color' );
				$feld( 'hintergrund', 'Hintergrund', 'color' );
				$feld( 'karte', 'Fläche der Karten', 'color' );
				$feld( 'text', 'Schrift', 'color' );
				$feld( 'text_leise', 'Hilfetexte', 'color' );
				$feld( 'linie', 'Rahmen und Linien', 'color' );
				?>
				<tr><th scope="row">Einleitung</th><td><label><input type="hidden" name="<?php echo esc_attr( $n ); ?>[einleitung]" value="0"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[einleitung]" value="1" <?php checked( $e['einleitung'], 1 ); ?>> Titel und Einleitung über dem Test anzeigen</label>
				<p class="description">Ausschalten, wenn du die Einleitung lieber selbst mit Thrive gestaltest. Pro Seite geht es auch mit <code>[sicherheitscheck einleitung="nein"]</code>.</p></td></tr>
				<?php
				$feld( 'schrift', 'Schriftart', 'text', '«inherit» übernimmt die Schrift deiner Website. Sonst z. B. «Open Sans, sans-serif».' );
				$feld( 'rundung', 'Rundung der Karten (px)', 'number' );
				$feld( 'knopf_rundung', 'Rundung der Knöpfe (px)', 'number', '999 = ganz rund' );
				?>
			</table>
			<h2>Daten</h2>
			<table class="form-table" role="presentation">
				<?php $feld( 'aufbewahrung_monate', 'Kontakte löschen nach (Monaten)', 'number', 'Die anonymen Teilnahmen für die Statistik bleiben erhalten.' ); ?>
				<tr><th scope="row">Beim Löschen des Plugins</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[daten_loeschen]" value="1" <?php checked( $e['daten_loeschen'], 1 ); ?>> Alle Teilnahmen und Kontakte ebenfalls löschen</label></td></tr>
			</table>
			<?php submit_button( 'Einstellungen speichern' ); ?>
		</form>
		<hr>
		<h2>Testen</h2>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_test_bericht' ), 'sc_test' ) ); ?>">Testbericht an die Zusammenfassungs-Adresse senden</a>
			<a class="button" target="_blank" href="<?php echo esc_url( add_query_arg( 'bericht', 'vorschau', sc_test_seite() ) ); ?>">Berichtsseite mit Beispieldaten ansehen</a>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_test_zusammenfassung' ), 'sc_test' ) ); ?>">Zusammenfassung der letzten 30 Tage jetzt senden</a>
		</p>
	</div>
	<?php
}

function sc_aktions_meldung() {
	if ( empty( $_GET['sc_msg'] ) ) { // phpcs:ignore
		return;
	}
	$m = array(
		'test_ok'   => array( 'success', 'Das Test-Mail wurde verschickt.' ),
		'test_fehl' => array( 'error', 'Das Test-Mail konnte nicht verschickt werden. Prüfe die Adresse für die Zusammenfassung und FluentSMTP.' ),
		'leer'      => array( 'warning', 'In den letzten 30 Tagen gab es keine neuen Kontakte, deshalb wurde nichts verschickt.' ),
		'geloescht' => array( 'success', 'Der Kontakt wurde gelöscht.' ),
	);
	$k = sanitize_key( $_GET['sc_msg'] ); // phpcs:ignore
	if ( isset( $m[ $k ] ) ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $m[ $k ][0] ), esc_html( $m[ $k ][1] ) );
	}
}

add_action( 'admin_post_sc_test_bericht', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_test' ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
	$an = sc_einstellung( 'zusammenfassung_an' );
	$ok = false;
	if ( $an ) {
		$areas = array();
		$bsp = sc_bericht_beispiel();
		$ok  = sc_bericht_senden( $bsp['name'], $an, 'firma', $bsp['total'], json_decode( $bsp['bereiche'], true ), explode( ',', $bsp['checklisten'] ), add_query_arg( 'bericht', 'vorschau', sc_test_seite() ) );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=sc-einstellungen&sc_msg=' . ( $ok ? 'test_ok' : 'test_fehl' ) ) );
	exit;
} );

add_action( 'admin_post_sc_test_zusammenfassung', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_test' ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
	$r = sc_zusammenfassung_senden( wp_date( 'Y-m-d H:i:s', strtotime( '-30 days' ) ) );
	$k = null === $r ? 'leer' : ( $r ? 'test_ok' : 'test_fehl' );
	wp_safe_redirect( admin_url( 'admin.php?page=sc-einstellungen&sc_msg=' . $k ) );
	exit;
} );

/* ---------------------------------------------------------------
 * Interne Statistik
 * ------------------------------------------------------------- */
function sc_filter() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$f = array(
		'gruppe' => isset( $_GET['gruppe'] ) && in_array( $_GET['gruppe'], SC_GRUPPEN, true ) ? sanitize_key( $_GET['gruppe'] ) : '',
		'von'    => isset( $_GET['von'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_GET['von'] ) ? $_GET['von'] : '',
		'bis'    => isset( $_GET['bis'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_GET['bis'] ) ? $_GET['bis'] : '',
		'groesse' => isset( $_GET['groesse'] ) && is_numeric( $_GET['groesse'] ) ? max( 0, min( 4, (int) $_GET['groesse'] ) ) : '',
		'version' => isset( $_GET['version'] ) && is_numeric( $_GET['version'] ) ? (int) $_GET['version'] : '',
		'ampel'  => isset( $_GET['ampel'] ) && in_array( $_GET['ampel'], array( 'r', 'y', 'g' ), true ) ? $_GET['ampel'] : '',
	);
	// phpcs:enable
	return $f;
}

function sc_filter_sql( $f ) {
	global $wpdb;
	$w = array( '1=1' );
	if ( $f['gruppe'] ) {
		$w[] = $wpdb->prepare( 'gruppe = %s', $f['gruppe'] );
	}
	if ( $f['von'] ) {
		$w[] = $wpdb->prepare( 'erstellt >= %s', $f['von'] . ' 00:00:00' );
	}
	if ( $f['bis'] ) {
		$w[] = $wpdb->prepare( 'erstellt <= %s', $f['bis'] . ' 23:59:59' );
	}
	if ( '' !== $f['groesse'] ) {
		$w[] = $wpdb->prepare( 'computer = %d', $f['groesse'] );
	}
	if ( '' !== $f['version'] ) {
		$w[] = $wpdb->prepare( 'version = %d', $f['version'] );
	}
	if ( 'r' === $f['ampel'] ) {
		$w[] = 'total < 45';
	} elseif ( 'y' === $f['ampel'] ) {
		$w[] = 'total >= 45 AND total < 75';
	} elseif ( 'g' === $f['ampel'] ) {
		$w[] = 'total >= 75';
	}
	return implode( ' AND ', $w );
}

function sc_farbe( $p ) {
	if ( null === $p || '' === $p ) {
		return '#ccc';
	}
	return array( 'r' => '#d23a2a', 'y' => '#e2a300', 'g' => '#2f8a4e' )[ sc_ampel( (int) $p ) ];
}

function sc_balken( $p ) {
	if ( null === $p || '' === $p ) {
		return '<span style="color:#999">–</span>';
	}
	$p = (int) round( $p );
	return '<span style="display:inline-flex;align-items:center;gap:8px;min-width:150px"><span style="flex:1;height:10px;background:#eee;border-radius:5px;overflow:hidden;min-width:90px"><span style="display:block;height:100%;width:' . $p . '%;background:' . sc_farbe( $p ) . '"></span></span><strong>' . $p . '</strong></span>';
}

function sc_seite_statistik() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$t     = $wpdb->prefix . 'sc_teilnahmen';
	$f     = sc_filter();
	$where = sc_filter_sql( $f );
	$d     = sc_texte();
	$ids   = sc_bereich_ids();
	$namen = array();
	if ( ! is_wp_error( $d ) ) {
		foreach ( $d['bereiche'] as $b ) {
			$namen[ $b['id'] ] = $b['name'];
		}
	}
	$gn = is_wp_error( $d ) ? array() : $d['text']['gruppen'];

	// Übersicht
	$sel = 'COUNT(*) n, AVG(total) total, SUM(total<45) rot, SUM(total>=45 AND total<75) gelb, SUM(total>=75) gruen';
	foreach ( $ids as $id ) {
		$sel .= ", AVG(a_$id) a_$id";
	}
	$s = $wpdb->get_row( "SELECT $sel FROM $t WHERE $where", ARRAY_A ); // phpcs:ignore
	$n = (int) $s['n'];

	// Sortierung
	$spalten = array_merge( array( 'erstellt', 'gruppe', 'computer', 'version', 'total' ), array_map( function ( $id ) {
		return "a_$id";
	}, $ids ) );
	$orderby = isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], $spalten, true ) ? $_GET['orderby'] : 'erstellt'; // phpcs:ignore
	$order   = isset( $_GET['order'] ) && 'asc' === $_GET['order'] ? 'ASC' : 'DESC'; // phpcs:ignore
	$seite   = max( 1, (int) ( $_GET['paged'] ?? 1 ) ); // phpcs:ignore
	$pro     = 50;
	$rows    = $wpdb->get_results( "SELECT * FROM $t WHERE $where ORDER BY $orderby $order, id DESC LIMIT " . ( ( $seite - 1 ) * $pro ) . ", $pro", ARRAY_A ); // phpcs:ignore

	$basis = array_filter( array_merge( array( 'page' => 'sc-statistik' ), $f ), function ( $v ) {
		return '' !== $v;
	} );
	$sortlink = function ( $col, $label ) use ( $basis, $orderby, $order ) {
		$neu  = ( $orderby === $col && 'DESC' === $order ) ? 'asc' : 'desc';
		$pfeil = $orderby === $col ? ( 'DESC' === $order ? ' ▼' : ' ▲' ) : '';
		return '<a href="' . esc_url( add_query_arg( array_merge( $basis, array( 'orderby' => $col, 'order' => $neu ) ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $label ) . $pfeil . '</a>';
	};
	$groessen = array( 'keine Computer', '1 Computer', '2–5 / 2–3', '6–20 / 4–5', 'mehr als 20 / 5' );
	?>
	<div class="wrap">
		<h1>Selbsttest: Statistik</h1>
		<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin:16px 0">
			<input type="hidden" name="page" value="sc-statistik">
			<label>Gruppe<br><select name="gruppe"><option value="">alle</option>
				<?php foreach ( SC_GRUPPEN as $g ) : ?><option value="<?php echo esc_attr( $g ); ?>" <?php selected( $f['gruppe'], $g ); ?>><?php echo esc_html( $gn[ $g ] ?? $g ); ?></option><?php endforeach; ?>
			</select></label>
			<label>Computer und Laptops<br><select name="groesse"><option value="">alle</option>
				<?php foreach ( $groessen as $i => $l ) : ?><option value="<?php echo (int) $i; ?>" <?php selected( (string) $f['groesse'], (string) $i ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
			</select></label>
			<label>Gesamt-Ampel<br><select name="ampel"><option value="">alle</option>
				<?php foreach ( array( 'r' => 'rot (unter 45)', 'y' => 'gelb (45–74)', 'g' => 'grün (ab 75)' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['ampel'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
			</select></label>
			<label>Fragebogen-Version<br><select name="version"><option value="">alle</option>
				<?php foreach ( $wpdb->get_col( "SELECT DISTINCT version FROM $t ORDER BY version DESC" ) as $v ) : // phpcs:ignore ?><option value="<?php echo (int) $v; ?>" <?php selected( (string) $f['version'], (string) $v ); ?>><?php echo (int) $v; ?></option><?php endforeach; ?>
			</select></label>
			<label>von<br><input type="date" name="von" value="<?php echo esc_attr( $f['von'] ); ?>"></label>
			<label>bis<br><input type="date" name="bis" value="<?php echo esc_attr( $f['bis'] ); ?>"></label>
			<button class="button button-primary">Filtern</button>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=sc-statistik' ) ); ?>">Zurücksetzen</a>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $f, array( 'action' => 'sc_export', 'was' => 'teilnahmen' ) ), admin_url( 'admin-post.php' ) ), 'sc_export' ) ); ?>">Als CSV herunterladen</a>
		</form>

		<?php if ( ! $n ) : ?>
			<p>Für diese Auswahl gibt es noch keine Teilnahmen.</p></div>
			<?php return; ?>
		<?php endif; ?>

		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:12px 0 24px">
			<?php
			$kachel = function ( $zahl, $text, $farbe = '#1d2327' ) {
				echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px"><div style="font-size:30px;font-weight:700;color:' . esc_attr( $farbe ) . '">' . esc_html( $zahl ) . '</div>' . esc_html( $text ) . '</div>';
			};
			$kachel( $n, 'Teilnahmen' );
			$kachel( (int) round( $s['total'] ), 'Punkte im Schnitt', sc_farbe( $s['total'] ) );
			$kachel( (int) $s['rot'], 'Gesamt rot', '#d23a2a' );
			$kachel( (int) $s['gelb'], 'Gesamt gelb', '#e2a300' );
			$kachel( (int) $s['gruen'], 'Gesamt grün', '#2f8a4e' );
			?>
		</div>

		<h2>Durchschnitt pro Bereich</h2>
		<table class="widefat striped" style="max-width:700px"><tbody>
			<?php
			$avg = array();
			foreach ( $ids as $id ) {
				$avg[ $id ] = null === $s[ "a_$id" ] ? null : (float) $s[ "a_$id" ];
			}
			uasort( $avg, function ( $a, $b ) {
				return ( $a ?? 999 ) <=> ( $b ?? 999 );
			} );
			foreach ( $avg as $id => $v ) {
				echo '<tr><td>' . esc_html( $namen[ $id ] ?? $id ) . '</td><td>' . sc_balken( $v ) . '</td></tr>'; // phpcs:ignore
			}
			?>
		</tbody></table>

		<h2 style="margin-top:28px">Teilnahmen</h2>
		<div style="overflow-x:auto">
		<table class="widefat striped">
			<thead><tr>
				<th><?php echo $sortlink( 'erstellt', 'Datum' ); // phpcs:ignore ?></th>
				<th><?php echo $sortlink( 'gruppe', 'Gruppe' ); // phpcs:ignore ?></th>
				<th><?php echo $sortlink( 'computer', 'Computer' ); // phpcs:ignore ?></th>
				<th><?php echo $sortlink( 'version', 'Version' ); // phpcs:ignore ?></th>
				<th><?php echo $sortlink( 'total', 'Gesamt' ); // phpcs:ignore ?></th>
				<?php foreach ( $ids as $id ) : ?><th><?php echo $sortlink( "a_$id", $namen[ $id ] ?? $id ); // phpcs:ignore ?></th><?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php
			$gf = sc_frage( 'geraete' );
			foreach ( $rows as $r ) {
				$sp = $gf ? array_values( (array) sc_tx( $gf['spalten'], $r['gruppe'] ) ) : array();
				echo '<tr><td>' . esc_html( mysql2date( 'j.n.Y H:i', $r['erstellt'] ) ) . '</td><td>' . esc_html( $gn[ $r['gruppe'] ] ?? $r['gruppe'] ) . '</td><td>'
					. esc_html( null === $r['computer'] ? '–' : sc_tx( $sp[ (int) $r['computer'] ]['text'] ?? '', $r['gruppe'] ) ) . '</td><td>' . (int) $r['version'] . '</td><td style="font-weight:700;color:' . esc_attr( sc_farbe( $r['total'] ) ) . '">' . (int) $r['total'] . '</td>';
				foreach ( $ids as $id ) {
					$v = $r[ "a_$id" ];
					echo '<td style="color:' . esc_attr( sc_farbe( $v ) ) . '">' . ( null === $v ? '–' : (int) $v ) . '</td>';
				}
				echo '</tr>';
			}
			?>
			</tbody>
		</table>
		</div>
		<?php
		$seiten = (int) ceil( $n / $pro );
		if ( $seiten > 1 ) {
			echo '<p>' . wp_kses_post( paginate_links( array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $seite,
				'total'   => $seiten,
			) ) ) . '</p>';
		}
		?>

		<h2 style="margin-top:28px">Antworten pro Frage</h2>
		<p class="description">Wie oft welche Antwort gewählt wurde, für die aktuelle Auswahl. Gezählt wird nach fester Kennung: Wenn du Antworten umstellst oder umbenennst, bleibt die Zählung richtig. Ohne Gruppenfilter steht bei zwei Fassungen «Firmen / Privat».</p>
		<?php sc_antworten_verteilung( $where, $f['gruppe'] ); ?>
	</div>
	<?php
}

/** Häufigkeit jeder Antwort, pro Frage. */
/** Beschriftung einer Antwort (auch archivierter) anhand ihrer Kennung. */
function sc_label_index( $v, $gruppe ) {
	$map = array();
	if ( empty( $v ) ) {
		return $map;
	}
	$listen = sc_ist_liste( $v ) ? array( 'alle' => $v ) : $v;
	foreach ( $listen as $g => $liste ) {
		foreach ( (array) $liste as $a ) {
			$t = sc_tx( $a['text'] ?? '', $gruppe ?: 'firma' );
			if ( ! $gruppe && 'privat' === $g ) {
				continue;
			}
			if ( $gruppe && 'alle' === $g && isset( $listen[ $gruppe ] ) ) {
				continue;
			}
			if ( ! $gruppe ) {
				$p = sc_tx( $a['text'] ?? '', 'privat' );
				if ( $p && $p !== $t ) {
					$t .= ' / ' . $p;
				}
			}
			$map[ $a['id'] ] = array( 'text' => $t, 'archiviert' => ! empty( $a['archiviert'] ) );
		}
	}
	if ( ! $gruppe && isset( $listen['privat'] ) ) {
		foreach ( $listen['privat'] as $a ) {
			if ( ! isset( $map[ $a['id'] ] ) ) {
				$map[ $a['id'] ] = array( 'text' => sc_tx( $a['text'], 'privat' ) . ' (privat)', 'archiviert' => ! empty( $a['archiviert'] ) );
			}
		}
	}
	return $map;
}

/** Häufigkeit jeder Antwort, pro Frage. Gezählt wird nach fester Kennung, nicht nach Position. */
function sc_antworten_verteilung( $where, $gruppe = '' ) {
	global $wpdb;
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		return;
	}
	$typen = array();
	foreach ( $d['fragen'] as $q ) {
		$typen[ $q['id'] ] = $q['typ'];
	}
	$alle = $wpdb->get_col( "SELECT antworten FROM {$wpdb->prefix}sc_teilnahmen WHERE $where ORDER BY id DESC LIMIT 5000" ); // phpcs:ignore
	$zahl = array();
	foreach ( $alle as $json ) {
		$a = json_decode( (string) $json, true );
		if ( ! is_array( $a ) ) {
			continue;
		}
		foreach ( $a as $qid => $v ) {
			$zahl[ $qid ]['_n'] = ( $zahl[ $qid ]['_n'] ?? 0 ) + 1;
			if ( 'skip' === $v ) {
				$zahl[ $qid ]['skip'] = ( $zahl[ $qid ]['skip'] ?? 0 ) + 1;
			} elseif ( 'matrix' === ( $typen[ $qid ] ?? '' ) && is_array( $v ) ) {
				foreach ( $v as $z => $s ) {
					$zahl[ $qid ][ $z . ':' . $s ] = ( $zahl[ $qid ][ $z . ':' . $s ] ?? 0 ) + 1;
				}
			} elseif ( is_array( $v ) ) {
				foreach ( $v as $x ) {
					$zahl[ $qid ][ (string) $x ] = ( $zahl[ $qid ][ (string) $x ] ?? 0 ) + 1;
				}
			} else {
				$zahl[ $qid ][ (string) $v ] = ( $zahl[ $qid ][ (string) $v ] ?? 0 ) + 1;
			}
		}
	}
	$alt = ' <em style="color:#a7aaad">(nicht mehr verwendet)</em>';
	echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:14px">';
	foreach ( $d['fragen'] as $q ) {
		$z = $zahl[ $q['id'] ] ?? array();
		$n = $z['_n'] ?? 0;
		if ( ! $n ) {
			continue;
		}
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px"><strong>' . esc_html( sc_tx( $q['frage'], $gruppe ?: null ) ) . '</strong>'
			. ( ! empty( $q['archiviert'] ) ? $alt : '' ) // phpcs:ignore
			. '<p style="color:#646970;margin:4px 0 8px">' . (int) $n . ' Antworten</p><table style="width:100%;border-collapse:collapse">';
		$zeile = function ( $label, $c, $archiviert = false ) use ( $n, $alt ) {
			$p = $n ? round( $c / $n * 100 ) : 0;
			echo '<tr><td style="padding:3px 8px 3px 0;width:55%">' . esc_html( $label ) . ( $archiviert ? $alt : '' ) . '</td><td style="padding:3px 0"><span style="display:inline-block;height:8px;width:' . (int) $p . '%;max-width:100%;background:#2271b1;border-radius:4px;vertical-align:middle"></span> ' . (int) $c . ' (' . (int) $p . ' %)</td></tr>'; // phpcs:ignore
		};
		$typ = $q['typ'];
		if ( 'matrix' === $typ ) {
			$zeilen  = sc_label_index( $q['zeilen'], $gruppe );
			$spalten = sc_label_index( $q['spalten'], $gruppe );
			foreach ( $zeilen as $zid => $zl ) {
				echo '<tr><td colspan="2" style="padding-top:8px;font-weight:600">' . esc_html( $zl['text'] ) . ( $zl['archiviert'] ? $alt : '' ) . '</td></tr>'; // phpcs:ignore
				foreach ( $spalten as $sid => $sl ) {
					$zeile( $sl['text'], $z[ $zid . ':' . $sid ] ?? 0, $sl['archiviert'] );
				}
			}
		} elseif ( 'skala' === $typ ) {
			for ( $k = 1; $k <= 5; $k++ ) {
				$zeile( (string) $k, $z[ (string) $k ] ?? 0 );
			}
		} else {
			foreach ( sc_label_index( $q['antworten'], $gruppe ) as $aid => $al ) {
				$zeile( $al['text'], $z[ $aid ] ?? 0, $al['archiviert'] );
			}
			if ( 'mehrfach' === $typ && ! empty( $q['keine'] ) ) {
				$zeile( sc_tx( $q['keine'] ), $z['keine'] ?? 0 );
			}
		}
		if ( ! empty( $z['skip'] ) ) {
			$zeile( 'Übersprungen', $z['skip'] );
		}
		echo '</table></div>';
	}
	echo '</div>';
}

/* ---------------------------------------------------------------
 * Kontakte
 * ------------------------------------------------------------- */
function sc_seite_kontakte() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sc_kontakte ORDER BY erstellt DESC LIMIT 500", ARRAY_A ); // phpcs:ignore
	$d    = sc_texte();
	$gn   = is_wp_error( $d ) ? array() : $d['text']['gruppen'];
	?>
	<div class="wrap">
		<h1>Selbsttest: Kontakte</h1>
		<?php sc_aktions_meldung(); ?>
		<p>Personen, die den Bericht angefordert haben. Kontakte werden nach <?php echo (int) sc_einstellung( 'aufbewahrung_monate' ); ?> Monaten automatisch gelöscht.
		<a class="button" style="margin-left:8px" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_export&was=kontakte' ), 'sc_export' ) ); ?>">Als CSV herunterladen</a></p>
		<?php if ( ! $rows ) : ?>
			<p>Noch keine Kontakte.</p>
		<?php else : ?>
		<div style="overflow-x:auto">
		<table class="widefat striped">
			<thead><tr><th>Datum</th><th>Name</th><th>E-Mail</th><th>Organisation</th><th>Gruppe</th><th>Geräte</th><th>Gesamt</th><th>Checklisten</th><th>Mail</th><th>Bericht</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $r ) : ?>
				<?php
				$listen = array();
				foreach ( explode( ',', $r['checklisten'] ) as $id ) {
					$b = sc_bereich( $id );
					if ( $b ) {
						$listen[] = $b['name'];
					}
				}
				?>
				<tr>
					<td><?php echo esc_html( mysql2date( 'j.n.Y H:i', $r['erstellt'] ) ); ?></td>
					<td><?php echo esc_html( $r['name'] ); ?></td>
					<td><a href="mailto:<?php echo esc_attr( $r['email'] ); ?>"><?php echo esc_html( $r['email'] ); ?></a></td>
					<td><?php echo esc_html( $r['organisation'] ); ?></td>
					<td><?php echo esc_html( $gn[ $r['gruppe'] ] ?? $r['gruppe'] ); ?></td>
					<td><?php echo esc_html( $r['geraete'] ); ?></td>
					<td style="font-weight:700;color:<?php echo esc_attr( sc_farbe( $r['total'] ) ); ?>"><?php echo (int) $r['total']; ?></td>
					<td><?php echo esc_html( implode( ', ', $listen ) ); ?></td>
					<td><?php echo $r['mail_ok'] ? '✓' : '<span style="color:#d23a2a">nicht zugestellt</span>'; ?></td>
					<td><?php if ( ! empty( $r['token'] ) ) : ?><a target="_blank" href="<?php echo esc_url( add_query_arg( 'bericht', $r['token'], $r['seite'] ?: sc_test_seite() ) ); ?>">ansehen</a><?php endif; ?></td>
					<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_kontakt_loeschen&id=' . (int) $r['id'] ), 'sc_loeschen_' . (int) $r['id'] ) ); ?>" onclick="return confirm('Diesen Kontakt löschen?')">Löschen</a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_sc_kontakt_loeschen', function () {
	$id = (int) ( $_GET['id'] ?? 0 ); // phpcs:ignore
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_loeschen_' . $id ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
	global $wpdb;
	$wpdb->delete( $wpdb->prefix . 'sc_kontakte', array( 'id' => $id ) );
	wp_safe_redirect( admin_url( 'admin.php?page=sc-kontakte&sc_msg=geloescht' ) );
	exit;
} );

/* ---------------------------------------------------------------
 * CSV-Export (Semikolon, UTF-8 mit BOM, damit Excel Umlaute richtig zeigt)
 * ------------------------------------------------------------- */
add_action( 'admin_post_sc_export', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_export' ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
	global $wpdb;
	$was = ( $_GET['was'] ?? '' ) === 'kontakte' ? 'kontakte' : 'teilnahmen'; // phpcs:ignore
	$ids = sc_bereich_ids();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=selbsttest-' . $was . '-' . wp_date( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	$zelle = function ( $v ) {
		$v = (string) $v;
		return preg_match( '/^[=+\-@]/', $v ) ? "'" . $v : $v; // keine Formeln in Excel
	};
	if ( 'kontakte' === $was ) {
		fputcsv( $out, array( 'Datum', 'Name', 'E-Mail', 'Organisation', 'Gruppe', 'Geräte', 'Gesamt', 'Checklisten', 'Mail zugestellt' ), ';' );
		foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sc_kontakte ORDER BY erstellt DESC", ARRAY_A ) as $r ) { // phpcs:ignore
			fputcsv( $out, array_map( $zelle, array( $r['erstellt'], $r['name'], $r['email'], $r['organisation'], $r['gruppe'], $r['geraete'], $r['total'], $r['checklisten'], $r['mail_ok'] ? 'ja' : 'nein' ) ), ';' );
		}
	} else {
		$where = sc_filter_sql( sc_filter() );
		$kopf  = array_merge( array( 'Datum', 'Gruppe', 'Computer', 'Tablets', 'Handys', 'Version', 'Gesamt' ), $ids, array( 'Antworten (JSON)' ) );
		fputcsv( $out, $kopf, ';' );
		foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sc_teilnahmen WHERE $where ORDER BY erstellt DESC", ARRAY_A ) as $r ) { // phpcs:ignore
			$z = array( $r['erstellt'], $r['gruppe'], $r['computer'], $r['tablets'], $r['handys'], $r['version'], $r['total'] );
			foreach ( $ids as $id ) {
				$z[] = $r[ "a_$id" ];
			}
			$z[] = $r['antworten'];
			fputcsv( $out, array_map( $zelle, $z ), ';' );
		}
	}
	fclose( $out );
	exit;
} );
