<?php
/**
 * Template for review loop
 *
 * BIA Learn override of Tutor LMS 4.2.1: masks reviewer names and drops photos
 * and profile links. Also used by the "load more" AJAX response.
 *
 * @package Tutor\Templates
 * @subpackage Single\Course
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

foreach ( $reviews as $review ) : ?>
	<?php $reviewer = bia_learn_mask_learner_name( $review->display_name ); ?>
	<div class="tutor-review-list-item tutor-card-list-item tutor-p-24 tutor-p-lg-40">
		<div class="tutor-row">
			<div class="tutor-col-lg-3 tutor-mb-16 tutor-mb-lg-0">
				<div class="tutor-mb-12">
					<div class="tutor-avatar tutor-avatar-md"><div class="tutor-ratio tutor-ratio-1x1"><span class="tutor-avatar-text"><?php echo esc_html( mb_substr( $reviewer, 0, 1 ) ); ?></span></div></div>
				</div>

				<div class="tutor-reviewer-name tutor-fs-6 tutor-mb-4">
					<span class="tutor-color-black"><?php echo esc_html( $reviewer ); ?></span>
				</div>

				<div class="tutor-reviewed-on tutor-fs-7 tutor-color-muted">
					<?php
					/* translators: %s human-readable time difference. */
					echo esc_html( sprintf( __( '%s ago', 'tutor' ), human_time_diff( strtotime( $review->comment_date_gmt ) ) ) );
					?>
				</div>
			</div>

			<div class="tutor-col-lg-9">
				<?php if ( 'hold' == $review->comment_status ) : ?>
					<div style="position:absolute; right:15px">
						<span class="tutor-badge-label label-warning">
							<?php esc_html_e( 'Pending', 'tutor' ); ?>
						</span>
					</div>
				<?php endif; ?>

				<?php tutor_utils()->star_rating_generator_v2( $review->rating, null, true, 'tutor-is-sm' ); ?>

				<div class="tutor-fs-7 tutor-color-secondary tutor-mt-12 tutor-review-comment">
					<?php
					//phpcs:ignore
					echo tutor_utils()->clean_html_content(
						nl2br( stripslashes( $review->comment_content ) ),
						array( 'br' => array() )
					);
					?>
				</div>
			</div>
		</div>
	</div>
<?php endforeach; ?>
