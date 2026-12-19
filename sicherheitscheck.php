<?php
/**
 * Plugin Name: Selbsttest zur Cybersicherheit
 * Description: Selbsttest zur Cybersicherheit «Wie sicher sind deine Daten?» mit Ampel, anonymer Statistik, Bericht per E-Mail und interner Auswertung. Einbinden mit dem Shortcode [sicherheitscheck].
 * Version: 1.5.2
 * Author: Sam Marti
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: sicherheitscheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SC_VERSION', '1.5.2' );
define( 'SC_GITHUB', 'https://github.com/martisam9303/selbsttest-cybersicherheit/' );
define( 'SC_FILE', __FILE__ );
define( 'SC_DIR', plugin_dir_path( __FILE__ ) );
define( 'SC_URL', plugin_dir_url( __FILE__ ) );

require_once SC_DIR . 'includes/daten.php';
require_once SC_DIR . 'includes/rest.php';
require_once SC_DIR . 'includes/mail.php';
require_once SC_DIR . 'includes/cron.php';
require_once SC_DIR . 'includes/admin.php';
require_once SC_DIR . 'includes/texte-editor.php';
require_once SC_DIR . 'includes/bericht.php';

/* Updates direkt von GitHub: WordPress zeigt neue Versionen wie bei anderen Plugins an. */
if ( is_admin() || wp_doing_cron() ) {
	require_once SC_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
	$sc_updates = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker( SC_GITHUB, __FILE__, 'sicherheitscheck' );
	$sc_updates->setBranch( 'main' ); // Neue Version: Versionsnummer oben in dieser Datei erhöhen und auf main hochladen. WordPress meldet dann das Update.
}

/* ---------------------------------------------------------------
 * Aktivieren / Deaktivieren
 * ------------------------------------------------------------- */
register_activation_hook( __FILE__, 'sc_aktivieren' );
register_deactivation_hook( __FILE__, 'sc_deaktivieren' );

function sc_aktivieren() {
	sc_tabellen_anlegen();
	sc_texte(); // übernimmt beim ersten Mal die Ausgangsfassung aus texte.json
	if ( ! get_option( 'sc_einstellungen' ) ) {
		add_option( 'sc_einstellungen', sc_standard_einstellungen() );
	}
	if ( ! wp_next_scheduled( 'sc_stuendlich' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'sc_stuendlich' );
	}
}

function sc_deaktivieren() {
	wp_clear_scheduled_hook( 'sc_stuendlich' );
}

function sc_tabellen_anlegen() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c  = $wpdb->get_charset_collate();
	$t1 = $wpdb->prefix . 'sc_teilnahmen';
	$t2 = $wpdb->prefix . 'sc_kontakte';
	$bereiche = '';
	foreach ( sc_bereich_ids() as $id ) {
		$bereiche .= "a_$id tinyint unsigned NULL,\n";
	}
	dbDelta( "CREATE TABLE $t1 (
		id bigint unsigned NOT NULL AUTO_INCREMENT,
		erstellt datetime NOT NULL,
		gruppe varchar(20) NOT NULL DEFAULT '',
		computer tinyint NULL,
		tablets tinyint NULL,
		handys tinyint NULL,
		total tinyint unsigned NOT NULL DEFAULT 0,
		version smallint unsigned NOT NULL DEFAULT 1,
		$bereiche
		antworten text NULL,
		PRIMARY KEY  (id),
		KEY erstellt (erstellt),
		KEY gruppe (gruppe)
	) $c;" );
	dbDelta( "CREATE TABLE $t2 (
		id bigint unsigned NOT NULL AUTO_INCREMENT,
		erstellt datetime NOT NULL,
		name varchar(120) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		organisation varchar(160) NOT NULL DEFAULT '',
		gruppe varchar(20) NOT NULL DEFAULT '',
		geraete varchar(60) NOT NULL DEFAULT '',
		total tinyint unsigned NOT NULL DEFAULT 0,
		bereiche text NULL,
		checklisten varchar(120) NOT NULL DEFAULT '',
		mail_ok tinyint NOT NULL DEFAULT 0,
		token varchar(40) NOT NULL DEFAULT '',
		seite varchar(255) NOT NULL DEFAULT '',
		erledigt text NULL,
		PRIMARY KEY  (id),
		KEY erstellt (erstellt),
		KEY token (token)
	) $c;" );
	update_option( 'sc_db_version', SC_VERSION );
}

/* ---------------------------------------------------------------
 * Einstellungen
 * ------------------------------------------------------------- */
function sc_standard_einstellungen() {
	return array(
		'telefon'          => '+41 76 831 32 28',
		'adresse'          => "Moosackerweg 7\n4934 Madiswil",
		'foto_url'         => '',
		'logo_url'         => '',
		'hilfe_hintergrund' => '#3e4245',
		'hilfe_text'       => '#ffffff',
		'kontakt_mail'     => '',
		'kontakt_link'     => 'https://martisam.ch/kontakt/',
		'datenschutz_link' => 'https://martisam.ch/datenschutzerklaerung/',
		'antwort_adresse'  => '',
		'absender_name'    => 'Sam Marti',
		'zusammenfassung_an' => '',
		'zusammenfassung_tag' => 1,
		'zusammenfassung_stunde' => 8,
		'zusammenfassung_intervall' => 1,
		'aufbewahrung_monate' => 12,
		'akzent'      => '#e8742a',
		'rot'         => '#d23a2a',
		'gelb'        => '#e2a300',
		'gruen'       => '#2f8a4e',
		'hintergrund' => '#f2f3f3',
		'karte'       => '#ffffff',
		'text'        => '#1d2124',
		'text_leise'  => '#5d6266',
		'linie'       => '#dfe2e3',
		'schrift'     => 'inherit',
		'rundung'     => 18,
		'knopf_rundung' => 999,
		'daten_loeschen' => 0,
		'einleitung'     => 1,
	);
}

function sc_einstellung( $key = null ) {
	$e = wp_parse_args( (array) get_option( 'sc_einstellungen', array() ), sc_standard_einstellungen() );
	return null === $key ? $e : ( $e[ $key ] ?? null );
}

/* ---------------------------------------------------------------
 * Shortcode [sicherheitscheck]
 * ------------------------------------------------------------- */
add_shortcode( 'sicherheitscheck', 'sc_shortcode' );

function sc_shortcode( $atts = array() ) {
	$atts    = shortcode_atts( array( 'einleitung' => '' ), $atts, 'sicherheitscheck' );
	$daten   = sc_texte();
	$bericht = isset( $_GET['bericht'] ) ? sanitize_key( wp_unslash( $_GET['bericht'] ) ) : ''; // phpcs:ignore
	if ( is_wp_error( $daten ) ) {
		return current_user_can( 'manage_options' )
			? '<p><strong>Selbsttest:</strong> ' . esc_html( $daten->get_error_message() ) . '</p>'
			: '';
	}
	$e = sc_einstellung();
	sc_druck_stil();

	if ( $bericht ) {
		return sc_bericht_seite( $bericht );
	}

	wp_enqueue_script( 'sicherheitscheck', SC_URL . 'assets/check.js', array(), SC_VERSION, true );
	$cfg = array(
		'rest'    => esc_url_raw( rest_url( 'sicherheitscheck/v1/' ) ),
		'hilfe'   => sc_hilfe_seite( $daten['text']['hilfeTitel'] ?? '', $daten['text']['hilfeText'] ?? '' ),
		'daten'   => $daten,
		'kontakt' => array(
			'telefon'     => $e['telefon'],
			'mail'        => $e['kontakt_mail'],
			'link'        => $e['kontakt_link'],
			'datenschutz' => $e['datenschutz_link'],
		),
	);
	wp_add_inline_script( 'sicherheitscheck', 'window.SC_CFG=' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';', 'before' );

	// Einleitung: [sicherheitscheck einleitung="nein"] blendet sie aus, sonst gilt die Einstellung
	$mit_einleitung = '' !== $atts['einleitung'] ? ! in_array( strtolower( $atts['einleitung'] ), array( 'nein', 'no', '0', 'false', 'aus' ), true ) : ! empty( $e['einleitung'] );

	ob_start();
	?>
<div id="sc">
<section class="wrap stage" id="quiz">
	<?php if ( $mit_einleitung ) : ?>
	<div class="side">
		<span class="tag" id="t-kicker"></span>
		<h2 class="h1" id="t-titel"></h2>
		<p class="sub" id="t-untertitel"></p>
		<p id="t-intro"></p>
		<p class="small" id="t-anonym"></p>
	</div>
	<?php else : ?>
	<p class="small anonym-kurz" id="t-anonym"></p>
	<?php endif; ?>
	<div class="card" id="qcard" aria-live="polite"></div>
</section>
<section class="wrap" id="result"></section>
<section class="wrap" id="stats"></section>
</div>
	<?php
	return sc_abgeschirmt( ob_get_clean() ) . '<noscript><p>Für den Selbsttest muss JavaScript eingeschaltet sein.</p></noscript>';
}

/** Farben und Schrift aus den Einstellungen als CSS-Variablen. */
function sc_css_variablen() {
	$e = sc_einstellung();
	return sprintf(
		'#sc{--sc-hilfe-bg:%13$s;--sc-hilfe-text:%14$s;--sc-akzent:%1$s;--sc-rot:%2$s;--sc-gelb:%3$s;--sc-gruen:%4$s;--sc-hintergrund:%5$s;--sc-karte:%6$s;--sc-text:%7$s;--sc-text-leise:%8$s;--sc-linie:%9$s;--sc-schrift:%10$s;--sc-rundung:%11$dpx;--sc-knopf-rundung:%12$dpx}',
		sanitize_hex_color( $e['akzent'] ), sanitize_hex_color( $e['rot'] ), sanitize_hex_color( $e['gelb'] ), sanitize_hex_color( $e['gruen'] ),
		sanitize_hex_color( $e['hintergrund'] ), sanitize_hex_color( $e['karte'] ), sanitize_hex_color( $e['text'] ), sanitize_hex_color( $e['text_leise'] ),
		sanitize_hex_color( $e['linie'] ), sc_schrift_bereinigen( $e['schrift'] ), (int) $e['rundung'], (int) $e['knopf_rundung'],
		sanitize_hex_color( $e['hilfe_hintergrund'] ), sanitize_hex_color( $e['hilfe_text'] )
	);
}

/**
 * Packt den Test in einen abgeschirmten Bereich (Shadow DOM). So können Theme und Seitenbaukasten
 * (z. B. Thrive) die Gestaltung nicht verändern. Nur die Schrift wird von der Website übernommen.
 */
function sc_abgeschirmt( $html ) {
	return '<div class="sc-host"><template shadowrootmode="open">'
		. '<link rel="stylesheet" href="' . esc_url( SC_URL . 'assets/check.css?ver=' . SC_VERSION ) . '">'
		. '<style>' . sc_css_variablen() . '</style>'
		. $html
		. '</template></div>'
		. '<script>(function(){document.querySelectorAll(".sc-host").forEach(function(h){if(h.shadowRoot)return;var t=h.querySelector("template");if(!t)return;h.attachShadow({mode:"open"}).appendChild(t.content);t.remove();});})();</script>';
}

/** Beim Drucken nur den Test bzw. Bericht zeigen (wirkt ausserhalb des abgeschirmten Bereichs). */
function sc_druck_stil() {
	static $fertig = false;
	if ( $fertig ) {
		return;
	}
	$fertig = true;
	wp_register_style( 'sicherheitscheck-druck', false, array(), SC_VERSION );
	wp_enqueue_style( 'sicherheitscheck-druck' );
	wp_add_inline_style( 'sicherheitscheck-druck', '.sc-host{display:block}@media print{html.sc-druck body>*:not(.sc-host){display:none!important}html.sc-druck .sc-host{display:block!important;visibility:visible!important;opacity:1!important;position:static!important;transform:none!important}html.sc-druck body{margin:0!important;padding:0!important;background:#fff!important}}' );
}

function sc_schrift_bereinigen( $s ) {
	$s = trim( (string) $s );
	if ( '' === $s ) {
		return 'inherit';
	}
	return preg_replace( '/[^a-zA-Z0-9 ,"\'\-]/', '', $s );
}
