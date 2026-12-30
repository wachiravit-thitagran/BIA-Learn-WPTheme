<?php
/**
 * Locale-scoped fallbacks for reviewed integration copy, in PHP and JS.
 *
 * @package BIA_Learn
 */
defined( 'ABSPATH' ) || exit;

/** Shared reviewed strings. */
function bia_learn_thai_ui_strings() {
	static $strings = null;
	if ( null === $strings ) {
		$strings = require BIA_LEARN_DIR . '/languages/th-ui.php';
	}
	return $strings;
}

/** Keep English and other locales, wp-admin and unrelated domains untouched. */
function bia_learn_translate_ui( $translation, $text, $domain ) {
	if ( is_admin() || 0 !== strpos( determine_locale(), 'th' ) || ! in_array( $domain, array( 'tutor', 'tutor-pro', 'tutor-course-bundles', 'authorizenter', 'biapsu-profilesync' ), true ) ) {
		return $translation;
	}
	$strings = bia_learn_thai_ui_strings();
	return $strings[ $text ] ?? $translation;
}
add_filter( 'gettext', 'bia_learn_translate_ui', 30, 3 );

/** Contextual strings include the greeting in Tutor's dashboard header. */
function bia_learn_translate_context_ui( $translation, $text, $context, $domain ) {
	return bia_learn_translate_ui( $translation, $text, $domain );
}
add_filter( 'gettext_with_context', 'bia_learn_translate_context_ui', 30, 4 );

/** Plural strings (_n): Thai has no plural form, so the singular key covers both. */
function bia_learn_translate_plural_ui( $translation, $single, $plural, $number, $domain ) {
	return bia_learn_translate_ui( $translation, $single, $domain );
}
add_filter( 'ngettext', 'bia_learn_translate_plural_ui', 30, 5 );

/** WordPress core's Thai pack misspells แท็บ in the link dialog shown in Q&A. */
function bia_learn_fix_core_thai( $translation, $text, $domain ) {
	return ( 'default' === $domain && 'Open link in a new tab' === $text && 0 === strpos( determine_locale(), 'th' ) ) ? 'เปิดลิงก์ในแท็บใหม่' : $translation;
}
add_filter( 'gettext', 'bia_learn_fix_core_thai', 30, 3 );

/**
 * Tutor prints some dates with a fixed 'F j, Y' (e.g. "Member since"); use the site's format instead.
 * ponytail: only that exact format; add others if they turn up.
 */
function bia_learn_site_date_format( $date, $format, $timestamp, $gmt ) {
	if ( 'F j, Y' !== $format || is_admin() ) {
		return $date;
	}
	return wp_date( get_option( 'date_format' ), $timestamp, $gmt ? null : new DateTimeZone( 'UTC' ) );
}
add_filter( 'date_i18n', 'bia_learn_site_date_format', 10, 4 );

/** Tutor 4 builds some dashboard tab titles from the URL slug ("Settings - …"), outside gettext. */
function bia_learn_translate_dashboard_title( $title ) {
	if ( is_admin() || 0 !== strpos( determine_locale(), 'th' ) || ! is_string( $title ) ) {
		return $title;
	}
	$names = array(
		'My quiz attempts' => 'ประวัติการทำแบบทดสอบ',
		'Wishlist'         => 'คอร์สที่สนใจ',
		'Profile'          => 'โปรไฟล์',
		'Reviews'          => 'รีวิว',
		'Billing'          => 'ข้อมูลการชำระเงิน',
		'Settings'         => 'ตั้งค่า',
	);
	foreach ( $names as $en => $th ) {
		if ( 0 === strpos( $title . ' ', $en . ' ' ) ) {
			return $th . substr( $title, strlen( $en ) );
		}
	}
	return $title;
}
add_filter( 'pre_get_document_title', 'bia_learn_translate_dashboard_title', 1000 );

/** Tutor 4.1's billing controller registers a raw, untranslated label. */
function bia_learn_translate_settings_nav( $items ) {
	foreach ( $items as $key => $item ) {
		if ( isset( $item['label'] ) && is_string( $item['label'] ) ) {
			$items[ $key ]['label'] = bia_learn_translate_ui( $item['label'], $item['label'], 'tutor' );
		}
	}
	return $items;
}
add_filter( 'tutor_dashboard/nav_items/settings/nav_items', 'bia_learn_translate_settings_nav', 99 );

/** Apply the same fallback to wp.i18n calls, without overwriting locale data. */
function bia_learn_enqueue_ui_translations() {
	if ( is_admin() || 0 !== strpos( determine_locale(), 'th' ) ) {
		return;
	}
	wp_enqueue_script( 'wp-hooks' );
	wp_enqueue_script( 'wp-i18n' );
	$script = '(() => { const strings = ' . wp_json_encode( bia_learn_thai_ui_strings(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';'
		. 'const domains = ["tutor", "tutor-pro", "tutor-course-bundles", "authorizenter", "biapsu-profilesync"];'
		. 'wp.hooks.addFilter("i18n.gettext", "bia-learn/th", (value,text,domain) => domains.includes(domain) && Object.prototype.hasOwnProperty.call(strings,text) ? strings[text] : value);'
		. 'wp.hooks.addFilter("i18n.gettext_with_context", "bia-learn/th-context", (value,text,context,domain) => domains.includes(domain) && Object.prototype.hasOwnProperty.call(strings,text) ? strings[text] : value);'
		. 'wp.hooks.addFilter("i18n.ngettext", "bia-learn/th-plural", (value,single,plural,number,domain) => domains.includes(domain) && Object.prototype.hasOwnProperty.call(strings,single) ? strings[single] : value);'
		// Tutor's InputField hardcodes this aria-label.
		. 'document.addEventListener("DOMContentLoaded", () => document.querySelectorAll("[aria-label=\\"Clear input\\"]").forEach(el => el.setAttribute("aria-label", "ล้างข้อความ"))); })();';
	wp_add_inline_script( 'wp-i18n', $script, 'after' );
}
add_action( 'wp_enqueue_scripts', 'bia_learn_enqueue_ui_translations', 200 );


/**
 * Keep status badges localized even when their source text is authored in Thai.
 * Respect the actual WordPress locale, including language-switcher integrations.
 */
function bia_learn_translate_badge_source( $translation, $text, $domain ) {
	if ( 'bia-learn' !== $domain || is_admin() || 0 !== strpos( determine_locale(), 'en' ) ) {
		return $translation;
	}
	$labels = array(
		'เรียนฟรี' => 'Free',
		'ฟรี' => 'Free',
		'ล็อกอยู่' => 'Locked',
		'มีค่าใช้จ่าย' => 'Paid',
		'ระดับต้น' => 'Beginner',
		'ระดับกลาง' => 'Intermediate',
		'ระดับสูง' => 'Advanced',
		'ทุกระดับ' => 'All Levels',
	);
	return isset( $labels[ $text ] ) ? $labels[ $text ] : $translation;
}
add_filter( 'gettext', 'bia_learn_translate_badge_source', 31, 3 );

/**
 * Translate ephemeral Tutor notifications without modifying Tutor LMS core.
 * The DOM observer only touches known badge and notification containers.
 */
function bia_learn_enqueue_status_translations() {
	if ( is_admin() ) {
		return;
	}
	$thai = bia_learn_thai_ui_strings();
	$english = array();
	foreach ( $thai as $source => $translated ) {
		// One-to-one messages only. Never guess for ambiguous reverse mappings.
		if ( ! isset( $english[ $translated ] ) ) {
			$english[ $translated ] = $source;
		}
	}
	// Prefer the explicit English status terminology for ambiguous strings.
	$english['ล็อกอยู่'] = 'Locked';
	$english['เรียนฟรี'] = 'Free';
	$english['มีค่าใช้จ่าย'] = 'Paid';
	$english['กำลังเรียน'] = 'In Progress';
	$english['เรียนจบแล้ว'] = 'Completed';
	$english['คำขอถูกปฏิเสธ'] = 'Forbidden';
	$english['ไม่สามารถดำเนินการได้ เนื่องจากคำขอถูกปฏิเสธ (403)'] = 'Request forbidden (403)';

	wp_enqueue_script(
		'bia-learn-ui-localization',
		BIA_LEARN_URI . '/assets/js/bia-ui-localization.js',
		array(),
		bia_learn_asset_version( 'assets/js/bia-ui-localization.js' ),
		true
	);
	wp_localize_script( 'bia-learn-ui-localization', 'BIALearnUIStrings', array(
		'th' => $thai,
		'en' => $english,
	) );
}
add_action( 'wp_enqueue_scripts', 'bia_learn_enqueue_status_translations', 201 );

/**
 * Correct the Tutor quiz-attempt ordinal, not generic Yes/No answers.
 * Some Thai locale packs translate the heading "No." as "ไม่ใช่".
 */
function bia_learn_translate_tutor_quiz_ordinal( $translation, $text, $domain ) {
	if ( 'No.' !== $text || ! is_admin() || 0 !== strpos( determine_locale(), 'th' ) ) {
		return $translation;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$screen_id = $screen && isset( $screen->id ) ? strtolower( (string) $screen->id ) : '';
	if ( false === strpos( $screen_id, 'tutor' ) || false === strpos( $screen_id, 'quiz' ) ) {
		return $translation;
	}
	return 'ลำดับ';
}
add_filter( 'gettext', 'bia_learn_translate_tutor_quiz_ordinal', 99, 3 );
