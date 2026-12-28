<?php
/**
 * Search / answer-engine metadata for the public learning website.
 *
 * WordPress remains the source of truth for titles, descriptions and URLs.
 * Do not emit duplicate head metadata when a dedicated SEO plugin is active.
 *
 * @package BIA_Learn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a visitor is looking at a system/private workflow.
 *
 * Classify by the page's actual template/content rather than URL slugs or
 * fixed IDs, so dynamically created SSO pages remain private to crawlers.
 *
 * @return bool
 */
function bia_learn_seo_is_workflow_page() {
	if ( is_search() || is_404() || is_author() || is_attachment() || is_user_logged_in() && function_exists( 'tutor_utils' ) && is_page() && ! is_front_page() && is_page( (int) get_option( 'tutor_dashboard_page_id' ) ) ) {
		return true;
	}
	if ( ! is_singular( 'page' ) ) {
		return false;
	}
	$page = get_queried_object();
	if ( ! $page instanceof WP_Post ) {
		return false;
	}
	$template = get_page_template_slug( $page->ID );
	if ( in_array( $template, array( 'page-templates/template-auth.php', 'page-templates/template-dashboard.php' ), true ) ) {
		return true;
	}
	$body = (string) $page->post_content;
	foreach ( array( '[authorizenter_', '[biapsu_', '[tutor_dashboard', '[certpsu_my_certificates' ) as $marker ) {
		if ( false !== strpos( $body, $marker ) ) {
			return true;
		}
	}
	// Tutor LMS dashboard page is a system page even for anonymous visitors.
	$options = get_option( 'tutor_option', array() );
	return is_array( $options ) && (int) ( $options['tutor_dashboard_page_id'] ?? 0 ) === (int) $page->ID;
}

/** Preserve core robots directives and noindex site-private routes. */
function bia_learn_seo_robots( $robots ) {
	if ( bia_learn_seo_is_workflow_page() ) {
		unset( $robots['index'], $robots['follow'] );
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		$robots['noarchive'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'bia_learn_seo_robots', 20 );

/**
 * Derive a factual summary from editorial content; never invent outcomes.
 *
 * @return string
 */
function bia_learn_seo_description() {
	if ( is_front_page() ) {
		return (string) get_bloginfo( 'description' );
	}
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return '';
		}
		$summary = has_excerpt( $post ) ? get_the_excerpt( $post ) : $post->post_content;
		$summary = strip_shortcodes( (string) $summary );
		$summary = trim( preg_replace( '/\\s+/u', ' ', wp_strip_all_tags( $summary ) ) );
		return wp_html_excerpt( $summary, 180, '…' );
	}
	if ( is_post_type_archive( 'courses' ) ) {
		return __( 'เลือกเรียนหลักสูตรออนไลน์ด้านพุทธธรรมและทักษะชีวิต พร้อมเรียนรู้ได้ตามจังหวะของตนเอง บน BIAxPSU Learning', 'bia-learn' );
	}
	return (string) get_bloginfo( 'description' );
}

/** Use URL and site settings managed by WordPress, not hardcoded hostnames. */
function bia_learn_seo_head() {
	if ( bia_learn_seo_plugin_active() || bia_learn_seo_is_workflow_page() || is_feed() || is_preview() || is_404() ) {
		return;
	}
	$url = is_singular() ? get_permalink( get_queried_object_id() ) : ( is_front_page() ? home_url( '/' ) : ( is_post_type_archive( 'courses' ) ? get_post_type_archive_link( 'courses' ) : '' ) );
	if ( ! $url || ! wp_http_validate_url( $url ) ) {
		return;
	}
	$title = wp_get_document_title();
	$description = bia_learn_seo_description();
	$image = '';
	if ( is_singular() && has_post_thumbnail( get_queried_object_id() ) ) {
		// The original upload, because some chat apps cannot preview WebP.
		$image = (string) wp_get_original_image_url( get_post_thumbnail_id( get_queried_object_id() ) );
	} elseif ( is_front_page() ) {
		$image = BIA_LEARN_URI . '/assets/images/share-home.jpg';
	}
	// Core already prints rel_canonical on singular pages.
	if ( ! is_singular() ) {
		echo "\n<link rel=\"canonical\" href=\"" . esc_url( $url ) . "\">\n";
	}
	if ( $description ) {
		echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
	}
	echo '<meta property="og:type" content="' . ( is_singular( 'post' ) ? 'article' : 'website' ) . '">' . "\n";
	echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
	echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
	echo '<meta property="og:locale" content="' . esc_attr( get_locale() ) . '">' . "\n";
	if ( $description ) {
		echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n";
	}
	if ( $image ) {
		echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
	}
	echo '<meta name="twitter:card" content="' . ( $image ? 'summary_large_image' : 'summary' ) . '">' . "\n";
}
add_action( 'wp_head', 'bia_learn_seo_head', 5 );

/** Drop Tutor's course share tags: they repeat ours and print raw HTML as the description. */
function bia_learn_seo_remove_tutor_share_tags() {
	global $wp_filter;
	if ( bia_learn_seo_plugin_active() || empty( $wp_filter['wp_head'] ) ) {
		return;
	}
	// Tutor keeps its Course instance private, so find the callback by name.
	foreach ( $wp_filter['wp_head']->callbacks[10] ?? array() as $hook ) {
		if ( is_array( $hook['function'] ) && 'social_share_content' === $hook['function'][1] ) {
			remove_action( 'wp_head', $hook['function'], 10 );
		}
	}
}
add_action( 'wp', 'bia_learn_seo_remove_tutor_share_tags' );

/** Core's Thai translation misspells "ผลลัพธ์" in the search page title. */
function bia_learn_seo_fix_search_title( $parts ) {
	if ( is_search() ) {
		$parts['title'] = str_replace( 'ผลลัพท์', 'ผลลัพธ์', $parts['title'] );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'bia_learn_seo_fix_search_title' );

/** List only pages visitors can open: lessons and quizzes need a login. */
function bia_learn_seo_sitemap_post_types( $post_types ) {
	unset( $post_types['lesson'], $post_types['tutor_quiz'] );
	return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'bia_learn_seo_sitemap_post_types' );

/** Keep account names out of the sitemap. */
function bia_learn_seo_sitemap_provider( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'bia_learn_seo_sitemap_provider', 10, 2 );

/** Keep system workflow endpoints out of the WordPress XML sitemap. */
function bia_learn_seo_sitemap_query_args( $args, $post_type ) {
	if ( 'page' !== $post_type ) {
		return $args;
	}
	$excluded = array_map( 'intval', get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true ) ) );
	$excluded = array_values( array_filter( $excluded, function ( $page_id ) {
		$post = get_post( $page_id );
		if ( ! $post ) {
			return false;
		}
		$template = get_page_template_slug( $page_id );
		if ( in_array( $template, array( 'page-templates/template-auth.php', 'page-templates/template-dashboard.php' ), true ) ) {
			return true;
		}
		foreach ( array( '[authorizenter_', '[biapsu_', '[tutor_dashboard', '[certpsu_my_certificates' ) as $marker ) {
			if ( false !== strpos( (string) $post->post_content, $marker ) ) {
				return true;
			}
		}
		$options = get_option( 'tutor_option', array() );
		return is_array( $options ) && (int) ( $options['tutor_dashboard_page_id'] ?? 0 ) === (int) $page_id;
	} ) );
	if ( $excluded ) {
		$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $excluded ) ) );
	}
	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'bia_learn_seo_sitemap_query_args', 10, 2 );
