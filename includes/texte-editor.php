<?php
/**
 * Backend: Fragen und Texte bearbeiten, Verlauf, Sicherung, neue Standardtexte.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'sc-statistik', 'Fragen und Texte', 'Fragen und Texte', 'manage_options', 'sc-texte', 'sc_seite_texte' );
}, 20 );

/** Hinweis, wenn ein Plugin-Update neue Standardtexte mitbringt. */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! get_option( 'sc_texte' ) ) {
		return;
	}
	$neu = sc_texte_standard_version();
	if ( $neu > (int) get_option( 'sc_texte_basis', 0 ) ) {
		echo '<div class="notice notice-info"><p><strong>Selbsttest:</strong> Mit dem letzten Update sind neue Standardtexte gekommen. Deine eigenen Texte gelten weiter. '
			. '<a href="' . esc_url( admin_url( 'admin.php?page=sc-texte&tab=verlauf' ) ) . '">Ansehen und entscheiden</a></p></div>';
	}
} );

function sc_texte_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'sc-texte' ), $args ), admin_url( 'admin.php' ) );
}

function sc_texte_zurueck( $msg, $tab = '' ) {
	wp_safe_redirect( sc_texte_url( array_filter( array( 'sc_msg' => $msg, 'tab' => $tab ) ) ) );
	exit;
}

function sc_texte_erlaubt( $nonce ) {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( $nonce ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
}

/** Fehler und Entwurf kurz merken, damit nach einem Fehler nichts verloren geht. */
function sc_texte_fehler_merken( WP_Error $e, $entwurf ) {
	set_transient( 'sc_texte_fehler_' . get_current_user_id(), array( 'fehler' => $e->get_error_message(), 'entwurf' => $entwurf ), 10 * MINUTE_IN_SECONDS );
}

add_action( 'admin_post_sc_texte_speichern', function () {
	sc_texte_erlaubt( 'sc_texte_speichern' );
	$json = isset( $_POST['sc_json'] ) ? wp_unslash( $_POST['sc_json'] ) : ''; // phpcs:ignore -- wird vollständig geprüft
	$tab  = sanitize_key( $_POST['tab'] ?? '' );
	$neu  = json_decode( (string) $json, true );
	if ( ! is_array( $neu ) ) {
		$zeile = 0;
		sc_texte_fehler_merken( new WP_Error( 'json', 'Der Text im Expertenmodus ist kein gültiges JSON: ' . json_last_error_msg() . '. Häufigste Ursache: ein fehlendes Komma oder ein Anführungszeichen im Text ohne Backslash davor.' ), (string) $json );
		sc_texte_zurueck( 'fehler', $tab );
	}
	$r = sc_texte_speichern( $neu, sanitize_text_field( wp_unslash( $_POST['notiz'] ?? '' ) ) );
	if ( is_wp_error( $r ) ) {
		sc_texte_fehler_merken( $r, (string) $json );
		sc_texte_zurueck( 'fehler', $tab );
	}
	sc_texte_zurueck( 'gespeichert', $tab );
} );

add_action( 'admin_post_sc_texte_wiederherstellen', function () {
	sc_texte_erlaubt( 'sc_texte_verlauf' );
	$i       = (int) ( $_POST['nr'] ?? -1 );
	$verlauf = (array) get_option( 'sc_texte_verlauf', array() );
	if ( ! isset( $verlauf[ $i ]['daten'] ) ) {
		sc_texte_zurueck( 'fehlt', 'verlauf' );
	}
	$r = sc_texte_speichern( $verlauf[ $i ]['daten'], 'Wiederhergestellt: Fassung vom ' . mysql2date( 'j.n.Y H:i', $verlauf[ $i ]['zeit'] ) );
	sc_texte_zurueck( is_wp_error( $r ) ? 'fehler_alt' : 'wiederhergestellt', 'verlauf' );
} );

add_action( 'admin_post_sc_texte_standard', function () {
	sc_texte_erlaubt( 'sc_texte_verlauf' );
	$std = sc_texte_standard();
	if ( is_wp_error( $std ) ) {
		sc_texte_zurueck( 'fehler_alt', 'verlauf' );
	}
	$art = sanitize_key( $_POST['art'] ?? '' );
	if ( 'ausblenden' === $art ) {
		update_option( 'sc_texte_basis', (int) ( $std['version'] ?? 0 ), false );
		sc_texte_zurueck( 'ausgeblendet', 'verlauf' );
	}
	$r = sc_texte_speichern( $std, 'Standardtexte übernommen (Version ' . (int) ( $std['version'] ?? 0 ) . ')' );
	if ( ! is_wp_error( $r ) ) {
		update_option( 'sc_texte_basis', (int) ( $std['version'] ?? 0 ), false );
	}
	sc_texte_zurueck( is_wp_error( $r ) ? 'fehler_alt' : 'standard', 'verlauf' );
} );

add_action( 'admin_post_sc_texte_export', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_texte_export' ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
	$i = isset( $_GET['nr'] ) ? (int) $_GET['nr'] : -1;
	$d = sc_texte();
	if ( $i >= 0 ) {
		$v = (array) get_option( 'sc_texte_verlauf', array() );
		$d = $v[ $i ]['daten'] ?? $d;
	}
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=selbsttest-texte-' . wp_date( 'Y-m-d' ) . '.json' );
	echo wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	exit;
} );

add_action( 'admin_post_sc_texte_import', function () {
	sc_texte_erlaubt( 'sc_texte_verlauf' );
	if ( empty( $_FILES['datei']['tmp_name'] ) || ! is_uploaded_file( $_FILES['datei']['tmp_name'] ) ) { // phpcs:ignore
		sc_texte_zurueck( 'keine_datei', 'verlauf' );
	}
	$json = (string) file_get_contents( $_FILES['datei']['tmp_name'] ); // phpcs:ignore
	$neu  = json_decode( $json, true );
	$r    = is_array( $neu ) ? sc_texte_speichern( $neu, 'Aus Datei geladen' ) : new WP_Error( 'json', 'Die Datei ist kein gültiges JSON.' );
	if ( is_wp_error( $r ) ) {
		sc_texte_fehler_merken( $r, $json );
		sc_texte_zurueck( 'fehler', 'experte' );
	}
	sc_texte_zurueck( 'importiert', 'verlauf' );
} );

/* ---------------------------------------------------------------
 * Seite
 * ------------------------------------------------------------- */
function sc_seite_texte() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$d = sc_texte();
	if ( is_wp_error( $d ) ) {
		echo '<div class="wrap"><h1>Fragen und Texte</h1><p>' . esc_html( $d->get_error_message() ) . '</p></div>';
		return;
	}
	$fehler  = get_transient( 'sc_texte_fehler_' . get_current_user_id() );
	$msg     = sanitize_key( $_GET['sc_msg'] ?? '' ); // phpcs:ignore
	$tab     = sanitize_key( $_GET['tab'] ?? 'fragen' ); // phpcs:ignore
	$entwurf = null;
	if ( 'fehler' === $msg && $fehler ) {
		$entwurf = $fehler['entwurf'];
		$tab     = 'experte';
	} else {
		delete_transient( 'sc_texte_fehler_' . get_current_user_id() );
	}

	wp_enqueue_style( 'sc-editor', SC_URL . 'assets/editor.css', array(), SC_VERSION );
	wp_enqueue_script( 'sc-editor', SC_URL . 'assets/editor.js', array(), SC_VERSION, true );
	$code = wp_enqueue_code_editor( array( 'type' => 'application/json' ) );
	wp_add_inline_script( 'sc-editor', 'window.SC_EDIT=' . wp_json_encode( array(
		'daten'   => $d,
		'entwurf' => $entwurf,
		'tab'     => $tab,
		'code'    => $code ?: null,
		'gruppen' => array( 'firma' => 'Firmen', 'verein' => 'Vereine', 'institution' => 'Institutionen', 'privat' => 'Privat' ),
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';', 'before' );

	$meldungen = array(
		'gespeichert'      => array( 'success', 'Gespeichert. Der Test zeigt ab sofort die neuen Texte.' ),
		'wiederhergestellt' => array( 'success', 'Die frühere Fassung ist wiederhergestellt. Die bisherige liegt im Verlauf.' ),
		'standard'         => array( 'success', 'Die Standardtexte sind übernommen. Deine bisherigen Texte liegen im Verlauf.' ),
		'ausgeblendet'     => array( 'success', 'Hinweis ausgeblendet. Deine Texte bleiben unverändert.' ),
		'importiert'       => array( 'success', 'Die Texte aus der Datei sind geladen. Die bisherigen liegen im Verlauf.' ),
		'keine_datei'      => array( 'error', 'Es wurde keine Datei ausgewählt.' ),
		'fehlt'            => array( 'error', 'Diese Fassung gibt es nicht mehr.' ),
		'fehler_alt'       => array( 'error', 'Das ging nicht: Die Fassung passt nicht zur aktuellen Version des Plugins.' ),
	);
	$verlauf = (array) get_option( 'sc_texte_verlauf', array() );
	$std_neu = sc_texte_standard_version() > (int) get_option( 'sc_texte_basis', 0 );
	?>
	<div class="wrap sc-ed">
		<h1>Fragen und Texte <span class="sc-ver">Fragebogen-Version <?php echo (int) get_option( 'sc_texte_version', 1 ); ?></span></h1>
		<?php if ( isset( $meldungen[ $msg ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $meldungen[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $meldungen[ $msg ][1] ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'fehler' === $msg && $fehler ) : ?>
			<div class="notice notice-error"><p><strong>Nicht gespeichert.</strong> Der Test läuft mit den bisherigen Texten weiter. Bitte korrigieren:</p><pre class="sc-fehler"><?php echo esc_html( $fehler['fehler'] ); ?></pre><p>Deine Änderungen stehen unten im Expertenmodus, damit nichts verloren geht.</p></div>
		<?php endif; ?>

		<nav class="nav-tab-wrapper" id="sc-tabs">
			<a href="#fragen" data-tab="fragen" class="nav-tab">Fragen</a>
			<a href="#bereiche" data-tab="bereiche" class="nav-tab">Bereiche und Checklisten</a>
			<a href="#texte" data-tab="texte" class="nav-tab">Allgemeine Texte</a>
			<a href="#experte" data-tab="experte" class="nav-tab">Expertenmodus</a>
			<a href="#verlauf" data-tab="verlauf" class="nav-tab">Verlauf und Sicherung<?php echo $std_neu ? ' <span class="sc-punkt"></span>' : ''; ?></a>
		</nav>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sc-form">
			<input type="hidden" name="action" value="sc_texte_speichern">
			<input type="hidden" name="sc_json" id="sc-json">
			<input type="hidden" name="tab" id="sc-tab">
			<?php wp_nonce_field( 'sc_texte_speichern' ); ?>
			<section data-panel="fragen"><div id="sc-fragen"></div></section>
			<section data-panel="bereiche"><p class="description">Die Bereiche selbst sind fest, weil die Statistik pro Bereich gespeichert wird. Namen, Texte, Gewichtung und Checklisten kannst du ändern.</p><div id="sc-bereiche"></div></section>
			<section data-panel="texte"><p class="description">Texte in geschweiften Klammern wie {n} oder {mail} werden automatisch ersetzt. Lass sie stehen.</p><div id="sc-texte"></div></section>
			<section data-panel="experte">
				<p class="description">Hier siehst du alle Texte als JSON. Das brauchst du nur für Sonderfälle wie die Matrix-Fragen oder spezielle Bedingungen. Beim Speichern wird alles geprüft. Bei einem Fehler bleibt der Test unverändert.</p>
				<textarea id="sc-code" rows="30" class="large-text code"></textarea>
			</section>
			<div class="sc-leiste" id="sc-leiste">
				<input type="text" name="notiz" class="regular-text" placeholder="Notiz zur Änderung (freiwillig)">
				<button type="submit" class="button button-primary button-large">Speichern</button>
				<span id="sc-status" class="description"></span>
			</div>
		</form>

		<section data-panel="verlauf">
			<?php if ( $std_neu ) : ?>
				<div class="sc-box sc-box-info">
					<h2>Neue Standardtexte verfügbar</h2>
					<p>Mit einem Update sind neue Standardtexte gekommen, zum Beispiel neue Fragen oder bessere Formulierungen. Deine eigenen Texte gelten weiter, bis du hier entscheidest.
					Wenn du die Standardtexte übernimmst, ersetzen sie deine Texte. Deine bisherige Fassung landet im Verlauf und lässt sich jederzeit zurückholen.</p>
					<p>
						<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_texte_export_std' ), 'sc_texte_export' ) ); ?>">Standardtexte herunterladen und vergleichen</a>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php wp_nonce_field( 'sc_texte_verlauf' ); ?><input type="hidden" name="action" value="sc_texte_standard">
						<button class="button button-primary" name="art" value="uebernehmen" onclick="return confirm('Standardtexte übernehmen? Deine bisherigen Texte landen im Verlauf.')">Standardtexte übernehmen</button>
						<button class="button" name="art" value="ausblenden">Meine Texte behalten, Hinweis ausblenden</button>
					</form>
				</div>
			<?php endif; ?>

			<h2>Frühere Fassungen</h2>
			<p class="description">Bei jedem Speichern wird die vorherige Fassung hier abgelegt. Es bleiben die letzten <?php echo (int) SC_VERLAUF; ?>.</p>
			<?php if ( ! $verlauf ) : ?>
				<p>Noch keine früheren Fassungen.</p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>Gespeichert</th><th>Version</th><th>Von</th><th>Notiz</th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $verlauf as $i => $v ) : ?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'j.n.Y H:i', $v['zeit'] ) ); ?></td>
							<td><?php echo (int) $v['version']; ?></td>
							<td><?php echo esc_html( $v['person'] ); ?></td>
							<td><?php echo esc_html( $v['notiz'] ); ?></td>
							<td style="white-space:nowrap">
								<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_texte_export&nr=' . $i ), 'sc_texte_export' ) ); ?>">Herunterladen</a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
									<?php wp_nonce_field( 'sc_texte_verlauf' ); ?><input type="hidden" name="action" value="sc_texte_wiederherstellen"><input type="hidden" name="nr" value="<?php echo (int) $i; ?>">
									<button class="button" onclick="return confirm('Diese Fassung wiederherstellen? Die aktuelle landet im Verlauf.')">Wiederherstellen</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2 style="margin-top:28px">Sicherung als Datei</h2>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sc_texte_export' ), 'sc_texte_export' ) ); ?>">Aktuelle Texte herunterladen</a></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'sc_texte_verlauf' ); ?><input type="hidden" name="action" value="sc_texte_import">
				<input type="file" name="datei" accept=".json,application/json">
				<button class="button" onclick="return confirm('Texte aus dieser Datei laden? Die aktuellen landen im Verlauf.')">Texte aus Datei laden</button>
			</form>
			<h2 style="margin-top:28px">Zurücksetzen</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'sc_texte_verlauf' ); ?><input type="hidden" name="action" value="sc_texte_standard">
				<button class="button" name="art" value="uebernehmen" onclick="return confirm('Alle Texte auf die Standardfassung des Plugins zurücksetzen? Deine aktuellen Texte landen im Verlauf.')">Auf Standardtexte zurücksetzen</button>
			</form>
		</section>
	</div>
	<?php
}

add_action( 'admin_post_sc_texte_export_std', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_texte_export' ) ) {
		wp_die( 'Nicht erlaubt.' );
	}
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=selbsttest-standardtexte.json' );
	readfile( SC_DIR . 'texte.json' ); // phpcs:ignore
	exit;
} );
