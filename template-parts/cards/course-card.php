<?php
/**
 * Course card. Designed for the Tutor LMS `courses` post type but degrades
 * gracefully to a regular post when Tutor data isn't available.
 *
 * Expects to run inside the loop (uses the current global $post).
 *
 * @package BIA_Learn
 */

defined( 'ABSPATH' ) || exit;

$course_id = get_the_ID();
$tutils    = bia_learn_tutor_utils();
$has_tutor = (bool) $tutils;

// --- Gather Tutor metadata (guarded) -------------------------------------
$price_html   = '';
$is_free      = true;
$lesson_count = 0;
$duration     = '';
$rating       = null;
$level        = '';
$enrolled     = 0;

if ( $has_tutor ) {
	if ( method_exists( $tutils, 'is_course_purchasable' ) ) {
		$is_free = ! $tutils->is_course_purchasable( $course_id );
	}

	if ( method_exists( $tutils, 'get_lesson_count_by_course' ) ) {
		$lesson_count = (int) $tutils->get_lesson_count_by_course( $course_id );
	}

	if ( method_exists( $tutils, 'count_enrolled_users_by_course' ) ) {
		$enrolled = (int) $tutils->count_enrolled_users_by_course( $course_id );
	}

	$level        = get_post_meta( $course_id, '_tutor_course_level', true );

	$dur = method_exists( $tutils, 'get_course_duration_context' ) ? $tutils->get_course_duration_context( $course_id ) : '';
	if ( $dur ) {
		$duration = trim( wp_strip_all_tags( $dur ) );
	}

	$rating_obj = method_exists( $tutils, 'get_course_rating' ) ? $tutils->get_course_rating( $course_id ) : null;
	if ( $rating_obj && isset( $rating_obj->rating_avg, $rating_obj->rating_count ) && $rating_obj->rating_count > 0 ) {
		$rating = $rating_obj;
	}

	if ( ! $is_free && method_exists( $tutils, 'get_course_price' ) ) {
		ob_start();
		echo wp_kses_post( $tutils->get_course_price( $course_id ) );
		$price_html = trim( ob_get_clean() );
	}
}

// Theme-level enrichments (instructor falls back to author even without Tutor;
// progress is non-null only for an enrolled, logged-in learner).
$instructor = bia_learn_course_instructor( $course_id );
$progress   = bia_learn_course_progress( $course_id );
$episode_lock = function_exists( 'bia_learn_episode_card_lock' ) ? bia_learn_episode_card_lock( $course_id ) : null;
$cat_terms  = get_the_terms( $course_id, 'course-category' );
$category   = ( $cat_terms && ! is_wp_error( $cat_terms ) ) ? $cat_terms[0] : null;

$level_labels = array(
	'beginner'     => __( 'ระดับต้น', 'bia-learn' ),
	'intermediate' => __( 'ระดับกลาง', 'bia-learn' ),
	'expert'       => __( 'ระดับสูง', 'bia-learn' ),
	'all_levels'   => __( 'ทุกระดับ', 'bia-learn' ),
);
?>
<article <?php post_class( 'card card-hover bia-episode-course-card group flex flex-col h-full' ); ?>>
	<a href="<?php the_permalink(); ?>" class="relative block aspect-[16/10] overflow-hidden bg-paper-100" aria-label="<?php echo esc_attr( sprintf( __( 'ดูคอร์ส %s', 'bia-learn' ), get_the_title() ) ); ?>">
		<?php if ( has_post_thumbnail() ) : ?>
			<?php
			the_post_thumbnail(
				'bia-card',
				array(
					'class'   => 'h-full w-full object-cover transition-opacity duration-200 group-hover:opacity-95',
					'loading' => 'lazy',
					'alt'     => the_title_attribute( array( 'echo' => false ) ),
				)
			);
			?>
		<?php else : ?>
			<span class="flex h-full w-full items-center justify-center bg-paper-100 text-ink-light">
				<?php echo bia_learn_icon( 'book', 'h-12 w-12 opacity-60' ); // phpcs:ignore ?>
			</span>
		<?php endif; ?>

		<?php if ( $category ) : ?>
			<span class="absolute right-4 top-4 truncate badge border border-paper-200 bg-white" style="max-width:45%"><?php echo esc_html( $category->name ); ?></span>
		<?php endif; ?>
	</a>
	<div class="bia-course-top-badges" aria-label="<?php esc_attr_e( 'สถานะหลักสูตร', 'bia-learn' ); ?>">
		<span class="<?php echo $is_free ? 'badge-gold' : 'badge'; ?>">
			<?php echo $is_free ? esc_html__( 'เรียนฟรี', 'bia-learn' ) : wp_kses_post( $price_html ?: __( 'มีค่าใช้จ่าย', 'bia-learn' ) ); ?>
		</span>
		<?php if ( $episode_lock ) : ?>
			<span class="bia-episode-lock" tabindex="0" role="note" aria-label="<?php echo esc_attr( $episode_lock['tooltip'] ); ?>">
				<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
				<span><?php esc_html_e( 'ล็อกอยู่', 'bia-learn' ); ?></span>
				<span class="bia-episode-lock-tooltip" role="tooltip"><?php echo esc_html( $episode_lock['tooltip'] ); ?></span>
			</span>
		<?php endif; ?>
	</div>

	<div class="flex flex-1 flex-col gap-3 p-6">
		<!-- meta row -->
		<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-light">
			<?php if ( $lesson_count ) : ?>
				<span class="inline-flex items-center gap-1.5"><?php echo bia_learn_icon( 'book', 'h-4 w-4 text-ink-light' ); // phpcs:ignore ?><?php printf( esc_html__( '%d บทเรียน', 'bia-learn' ), $lesson_count ); ?></span>
			<?php endif; ?>
			<?php if ( $duration ) : ?>
				<span class="inline-flex items-center gap-1.5"><?php echo bia_learn_icon( 'clock', 'h-4 w-4 text-ink-light' ); // phpcs:ignore ?><?php echo esc_html( $duration ); ?></span>
			<?php endif; ?>
		</div>

		<h3 class="line-clamp-2 font-sans text-lg font-semibold leading-snug text-ink transition-colors group-hover:text-crimson">
			<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
		</h3>

		<p class="line-clamp-2 text-sm leading-relaxed text-ink-light">
			<?php 
			$bia_excerpt = get_post_field( 'post_excerpt', get_the_ID() );
			if ( empty( $bia_excerpt ) ) {
				// Fallback used to dump the entire post content into the card.
				$bia_excerpt = wp_trim_words( wp_strip_all_tags( get_post_field( 'post_content', get_the_ID() ) ), 28, '…' );
			}
			echo esc_html( $bia_excerpt );
			?>
		</p>

		<?php if ( $instructor ) : ?>
			<div class="flex items-center gap-2 text-xs text-ink-light">
				<?php echo get_avatar( $instructor->ID, 24, '', esc_attr( $instructor->display_name ), array( 'class' => 'h-6 w-6 rounded-full' ) ); ?>
				<span class="line-clamp-1"><?php echo esc_html( $instructor->display_name ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( null !== $progress ) : ?>
			<!-- enrolled learner: completion + continue -->
			<div class="mt-auto border-t border-paper-100 pt-4">
				<?php 
				if ( class_exists( 'BIA_Learn_Tutor_UX' ) ) {
					// Include 0% progress for learners who have not yet passed content.
					BIA_Learn_Tutor_UX::render_segmented_progress_bar( $course_id, get_current_user_id(), $progress );
				} else {
					if ( null !== $progress ) {
				?>
				<div class="flex items-center justify-between text-xs text-ink-light mb-1.5">
					<span><?php esc_html_e( 'ความคืบหน้า', 'bia-learn' ); ?></span>
					<span class="font-semibold text-crimson"><?php echo esc_html( $progress ); ?>%</span>
				</div>
				<div class="h-1.5 w-full overflow-hidden rounded-full bg-paper-100 mb-4">
					<span class="block h-full rounded-full bg-crimson transition-all duration-500" style="width:<?php echo (int) $progress; ?>%"></span>
				</div>
				<?php 
					}
				} 
				?>
				<?php
				$continue_url = get_permalink( $course_id );
				$continue_label = ( $progress > 0 ) ? __( 'เรียนต่อ', 'bia-learn' ) : __( 'เริ่มเรียน', 'bia-learn' );
				$continue_message = '';
				if ( $episode_lock ) {
					$continue_label = __( 'ดูเงื่อนไขการปลดล็อก', 'bia-learn' );
				} elseif ( class_exists( 'BIA_Learn_Tutor_UX' ) ) {
					$continue_state = BIA_Learn_Tutor_UX::get_continue_state( $course_id, get_current_user_id() );
					$continue_url = $continue_state['url'];
					if ( 'ready' !== $continue_state['state'] ) {
						$continue_label = $continue_state['label'];
						$continue_message = $continue_state['message'];
					}
				}
				?>
				<?php if ( $continue_message ) : ?>
					<p class="mt-3 text-sm text-ink-light"><?php echo esc_html( $continue_message ); ?></p>
				<?php endif; ?>
				<a href="<?php echo esc_url( $continue_url ); ?>" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-crimson hover:text-crimson-dark">
					<?php echo esc_html( $continue_label ); ?>
					<?php echo bia_learn_icon( 'arrow', 'h-4 w-4' ); // phpcs:ignore ?>
				</a>
			</div>
		<?php else : ?>
			<div class="mt-auto border-t border-paper-100 pt-4">
				<div class="flex items-center justify-between gap-3">
					<?php if ( $level && isset( $level_labels[ $level ] ) ) : ?>
						<span class="badge-muted"><?php echo esc_html( $level_labels[ $level ] ); ?></span>
					<?php elseif ( $enrolled ) : ?>
						<span class="inline-flex items-center gap-1.5 text-xs text-ink-light"><?php echo bia_learn_icon( 'users', 'h-4 w-4 text-crimson' ); // phpcs:ignore ?><?php printf( esc_html__( '%s ผู้เรียน', 'bia-learn' ), esc_html( number_format_i18n( $enrolled ) ) ); ?></span>
					<?php else : ?>
						<span></span>
					<?php endif; ?>

					<?php if ( $rating ) : ?>
						<span class="inline-flex items-center gap-1 text-xs font-semibold text-ink">
							<?php echo bia_learn_icon( 'star', 'h-4 w-4 text-gold' ); // phpcs:ignore ?>
							<?php echo esc_html( number_format( (float) $rating->rating_avg, 1 ) ); ?>
						</span>
					<?php endif; ?>
				</div>

				<a href="<?php the_permalink(); ?>" class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-crimson hover:text-crimson-dark">
					<?php esc_html_e( 'ดูรายละเอียดคอร์ส', 'bia-learn' ); ?>
					<?php echo bia_learn_icon( 'arrow', 'h-4 w-4' ); // phpcs:ignore ?>
				</a>
			</div>
		<?php endif; ?>
	</div>
</article>
