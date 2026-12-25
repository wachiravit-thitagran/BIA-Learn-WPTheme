<?php
/**
 * Primary navigation bar: logo + menu + search + CTA + burger.
 *
 * @package BIA_Learn
 */

defined( 'ABSPATH' ) || exit;

$courses_url = bia_learn_courses_url();
?>
<div class="container-bia flex min-h-[5rem] flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2 lg:flex-nowrap lg:gap-x-4">

	<!-- Brand -->
	<div class="flex min-w-0 flex-1 items-center gap-3">
		<?php if ( has_custom_logo() ) : ?>
			<div class="bia-logo flex items-center [&_img]:h-12 [&_img]:w-auto"><?php the_custom_logo(); ?></div>
		<?php else : ?>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="flex min-w-0 items-center gap-3" rel="home">
				<span class="inline-flex shrink-0 items-center rounded-lg bg-white px-2 py-1 shadow-soft">
					<img src="<?php echo esc_url( BIA_LEARN_URI . '/assets/images/biaxpsu-logo.png' ); ?>" alt="<?php echo esc_attr( 'BIA × PSU — ' . get_bloginfo( 'name' ) ); ?>" width="273" height="142" class="h-10 w-auto" loading="eager" />
				</span>
				<span class="min-w-0 max-w-[24rem] leading-tight">
					<span class="bia-site-title block font-serif text-lg font-bold text-crimson"><?php bloginfo( 'name' ); ?></span>
					<span class="bia-site-description hidden text-xs leading-snug text-ink-light [text-wrap:balance] lg:block"><?php echo esc_html( get_bloginfo( 'description' ) ?: __( 'แพลตฟอร์มการเรียนรู้', 'bia-learn' ) ); ?></span>
				</span>
			</a>
		<?php endif; ?>
	</div>

	<!-- Desktop menu -->
	<nav class="hidden shrink-0 items-center whitespace-nowrap lg:flex" aria-label="<?php esc_attr_e( 'เมนูหลัก', 'bia-learn' ); ?>">
		<?php
		if ( has_nav_menu( 'primary' ) ) {
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'flex items-center gap-5 xl:gap-7 whitespace-nowrap',
					'depth'          => 2,
					'fallback_cb'    => false,
				)
			);
		} else {
			bia_learn_default_menu();
		}
		?>
	</nav>

	<!-- Actions -->
	<div class="flex shrink-0 items-center gap-2 sm:gap-3">
		<button
			type="button"
			class="grid h-10 w-10 place-items-center rounded-full text-ink-soft transition hover:bg-paper-100 hover:text-crimson"
			x-data
			@click="$dispatch('open-search')"
			aria-label="<?php esc_attr_e( 'ค้นหา', 'bia-learn' ); ?>"
		>
			<?php echo bia_learn_icon( 'search', 'h-5 w-5' ); // phpcs:ignore ?>
		</button>

		<?php if ( is_user_logged_in() ) : ?>
			<a href="<?php echo esc_url( bia_learn_tutor_dashboard_url( admin_url() ) ); ?>" class="btn-primary hidden sm:inline-flex">
				<?php echo bia_learn_icon( 'user', 'h-4 w-4' ); // phpcs:ignore ?>
				<?php esc_html_e( 'แดชบอร์ดของฉัน', 'bia-learn' ); ?>
			</a>
		<?php else : ?>
			<a href="<?php echo esc_url( $courses_url ); ?>" class="btn-primary hidden sm:inline-flex">
				<?php esc_html_e( 'เริ่มเรียน', 'bia-learn' ); ?>
				<?php echo bia_learn_icon( 'arrow', 'h-4 w-4' ); // phpcs:ignore ?>
			</a>
		<?php endif; ?>

		<!-- Burger -->
		<button
			type="button"
			class="grid h-10 w-10 place-items-center rounded-full text-ink hover:bg-paper-100 lg:hidden"
			@click="toggleMobile()"
			:aria-expanded="mobileOpen.toString()"
			aria-label="<?php esc_attr_e( 'เปิด/ปิดเมนู', 'bia-learn' ); ?>"
		>
			<template x-if="!mobileOpen"><span><?php echo bia_learn_icon( 'menu', 'h-6 w-6' ); // phpcs:ignore ?></span></template>
			<template x-if="mobileOpen"><span><?php echo bia_learn_icon( 'close', 'h-6 w-6' ); // phpcs:ignore ?></span></template>
		</button>
	</div>

	<?php if ( ! has_custom_logo() ) : ?>
		<span class="bia-site-description basis-full text-center text-[11px] leading-snug text-ink-light [text-wrap:balance] lg:hidden"><?php echo esc_html( get_bloginfo( 'description' ) ?: __( 'แพลตฟอร์มการเรียนรู้', 'bia-learn' ) ); ?></span>
	<?php endif; ?>
</div>

<!-- Slide-down search panel -->
<div
	x-data="{ open: false }"
	@open-search.window="open = true; $nextTick(() => $refs.q && $refs.q.focus())"
	@keydown.escape.window="open = false"
	x-show="open"
	x-cloak
	x-transition.opacity
	class="border-t border-paper-200 bg-white"
	style="display:none"
>
	<div class="container-bia py-4">
		<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="flex items-center gap-3">
			<?php echo bia_learn_icon( 'search', 'h-5 w-5 text-crimson' ); // phpcs:ignore ?>
			<input x-ref="q" type="search" name="s" class="field border-0 bg-transparent text-lg shadow-none focus:ring-0" placeholder="<?php esc_attr_e( 'ค้นหาคอร์ส บทเรียน หรือบทความ…', 'bia-learn' ); ?>">
			<button type="submit" class="btn-primary"><?php esc_html_e( 'ค้นหา', 'bia-learn' ); ?></button>
			<button type="button" class="btn-ghost" @click="open = false" aria-label="<?php esc_attr_e( 'ปิด', 'bia-learn' ); ?>"><?php echo bia_learn_icon( 'close', 'h-5 w-5' ); // phpcs:ignore ?></button>
		</form>
	</div>
</div>
