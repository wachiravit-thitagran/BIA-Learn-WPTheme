<?php
/**
 * Enqueue compiled styles, scripts and webfonts.
 *
 * @package BIA_Learn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache-busting version: file mtime in dev, theme version in production.
 *
 * @param string $relative Path relative to the theme root.
 * @return string
 */
function bia_learn_asset_version( $relative ) {
	$path = BIA_LEARN_DIR . '/' . ltrim( $relative, '/' );
	return file_exists( $path ) ? (string) filemtime( $path ) : BIA_LEARN_VERSION;
}

/**
 * Front-end assets.
 */
function bia_learn_enqueue_assets() {
	// Compiled Tailwind stylesheet. Self-hosted webfonts (Anuphan — the
	// bia.psu.ac.th display/UI face — plus Sarabun fallback) are declared with
	// @font-face inside this file; see src/css/main.css. No external font CDN
	// is used, keeping first paint fast and avoiding cross-origin requests
	// (PDPA-friendly for a .ac.th site).
	wp_enqueue_style(
		'bia-learn-style',
		BIA_LEARN_URI . '/assets/css/main.css',
		array(),
		bia_learn_asset_version( 'assets/css/main.css' )
	);

	// Bundled Alpine.js + interactions.
	wp_enqueue_script(
		'bia-learn-main',
		BIA_LEARN_URI . '/assets/js/main.js',
		array(),
		bia_learn_asset_version( 'assets/js/main.js' ),
		true
	);

	// Quiz presentation only: Tutor LMS retains all timer, grading, attempts,
	// question validation and submission behavior. Scope these assets to Tutor
	// course and learning-area routes (which can use the lesson post type).
	if ( function_exists( 'tutor_utils' ) && is_singular( array( 'tutor_quiz', 'lesson', 'courses' ) ) ) {
		wp_enqueue_style(
			'bia-quiz-ux-style',
			BIA_LEARN_URI . '/assets/css/bia-quiz-ux.css',
			array( 'bia-learn-style' ),
			bia_learn_asset_version( 'assets/css/bia-quiz-ux.css' )
		);
		wp_enqueue_script(
			'bia-quiz-ux-script',
			BIA_LEARN_URI . '/assets/js/bia-quiz-ux.js',
			array( 'bia-learn-main' ),
			bia_learn_asset_version( 'assets/js/bia-quiz-ux.js' ),
			true
		);
	}

	// Tutor LMS UX Enhancements (Phase 3: Celebration).
	// Self-hosted canvas-confetti — no third-party CDN (consistent with the
	// font policy above, and a CDN outage used to block lesson completion).
	// Note the parentheses: `&&` binds tighter than `||`, so without them the
	// script loaded on course/lesson pages even without Tutor active.
	if ( function_exists( 'tutor_utils' ) && ( is_singular( 'tutor_quiz' ) || is_singular( 'tutor_enrolled' ) || is_singular( 'courses' ) || is_singular( 'lesson' ) ) ) {
		wp_enqueue_script( 'canvas-confetti', BIA_LEARN_URI . '/assets/js/vendor/confetti.browser.min.js', array(), '1.9.2', true );
		wp_enqueue_script( 'bia-learn-celebration', BIA_LEARN_URI . '/assets/js/tutor-celebration.js', array( 'canvas-confetti' ), bia_learn_asset_version( 'assets/js/tutor-celebration.js' ), true );
	}

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'bia_learn_enqueue_assets' );

/**
 * Preload the primary Thai webfonts (body + display) to reduce layout shift /
 * flash of unstyled text. Other weights/subsets load on demand via @font-face.
 *
 * @param array $preload_resources Existing preload entries.
 * @return array
 */
function bia_learn_preload_fonts( $preload_resources ) {
	// Primary display/body face (Anuphan) + body fallback (Sarabun), Thai subset.
	foreach ( array( 'anuphan-400-thai', 'anuphan-700-thai', 'sarabun-400-thai' ) as $slug ) {
		$preload_resources[] = array(
			'href'        => BIA_LEARN_URI . '/assets/fonts/' . $slug . '.woff2',
			'as'          => 'font',
			'type'        => 'font/woff2',
			'crossorigin' => 'anonymous',
		);
	}
	return $preload_resources;
}
add_filter( 'wp_preload_resources', 'bia_learn_preload_fonts' );

/**
 * Mark the bundled script as a module (Alpine ships as ESM via esbuild IIFE).
 * We keep it classic by default; filter retained for future use.
 */

/**
 * Default favicon / touch icon (the BIA pagoda mark on a crimson tile).
 *
 * Only emitted when the site owner has NOT set a Site Icon in the Customizer,
 * so an explicit Site Icon always wins.
 */
function bia_learn_default_site_icon() {
	if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
		return;
	}
	$base = BIA_LEARN_URI . '/assets/images/';
	printf( '<link rel="icon" type="image/png" sizes="32x32" href="%s">' . "\n", esc_url( $base . 'favicon-32.png' ) );
	printf( '<link rel="icon" type="image/png" sizes="192x192" href="%s">' . "\n", esc_url( $base . 'favicon-192.png' ) );
	printf( '<link rel="apple-touch-icon" sizes="180x180" href="%s">' . "\n", esc_url( $base . 'favicon-180.png' ) );
}
add_action( 'wp_head', 'bia_learn_default_site_icon' );

/**
 * Editor styles so the block editor roughly matches the front end.
 */
function bia_learn_editor_assets() {
	add_editor_style( 'assets/css/main.css' );
}
add_action( 'after_setup_theme', 'bia_learn_editor_assets' );

/**
 * Crop non-square profile photos to a square in wp-admin too, where main.css is not loaded.
 */
function bia_learn_admin_avatar_style() {
	wp_add_inline_style( 'common', 'img.avatar{aspect-ratio:1/1;object-fit:cover}' );
}
add_action( 'admin_enqueue_scripts', 'bia_learn_admin_avatar_style' );
