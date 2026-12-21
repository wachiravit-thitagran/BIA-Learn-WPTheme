<?php
/**
 * Template for displaying course topics/sections with Progress Bars.
 * Overrides Tutor LMS core template.
 * 
 * @package BIA_Learn
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$topics      = tutor_utils()->get_topics();
$course_id   = get_the_ID();
$user_id     = get_current_user_id();
$is_enrolled = tutor_utils()->is_enrolled( $course_id, $user_id );

if ( $topics->have_posts() ) {
	?>
	<div class="tutor-course-topics-wrap mb-8 pb-8">
		
		<!-- One course progress widget lives in the enrollment/action sidebar. -->
		<h3 class="tutor-segment-title font-sans text-lg font-bold text-ink mb-4"><?php esc_html_e( 'เนื้อหาคอร์สเรียน', 'bia-learn' ); ?></h3>

		<div class="tutor-accordion space-y-2">
			<?php
			$topic_index = 0;
			while ( $topics->have_posts() ) {
				$topics->the_post();
				$topic_id = get_the_ID();
				$contents = tutor_utils()->get_course_contents_by_topic( $topic_id, -1 );
				$lesson_posts = is_object( $contents ) && isset( $contents->posts ) ? $contents->posts : ( is_array( $contents ) ? $contents : array() );

				// Calculate Section Progress — pass the contents we already
				// fetched so it isn't queried twice, and reuse the returned
				// per-item statuses for the icons below (this also lets passed
				// quizzes/assignments count toward section completion).
				$progress = BIA_Learn_Tutor_UX::get_section_progress( $topic_id, $user_id, $contents );
				$content_statuses = isset( $progress['statuses'] ) ? $progress['statuses'] : array();
				$is_section_completed = ( (int) $progress['percent'] === 100 && $progress['total'] > 0 );
				$topic_index++;
				$is_first = ( $topic_index === 1 ); // open the first one by default if we were using JS, but Tutor handles it via its own classes

				?>
				<div class="tutor-accordion-item bg-white border border-paper-100 rounded-xl overflow-hidden shadow-sm transition-all">
					<button type="button" aria-expanded="false" aria-controls="bia-topic-<?php echo esc_attr( get_the_ID() ); ?>" class="tutor-accordion-item-header w-full text-left focus-visible:outline focus-visible:outline-2 flex justify-between items-center p-4 bg-white cursor-pointer hover:bg-paper-50 transition group">
						<span class="flex items-center gap-3 flex-1">
							<!-- Status Icon -->
							<span class="flex-shrink-0">
								<?php if ( $is_enrolled && $is_section_completed ) : ?>
									<span class="w-6 h-6 rounded-full bg-success text-white flex items-center justify-center">
										<i class="ti ti-check text-sm"></i>
									</span>
								<?php else : ?>
									<span class="w-6 h-6 rounded-full border-2 border-paper-300 group-hover:border-primary-400 transition-colors"></span>
								<?php endif; ?>
							</span>
							<span class="tutor-accordion-item-title font-sans text-base font-medium text-ink m-0"><?php the_title(); ?></span>
							<?php if ( $is_enrolled && $progress['total'] > 0 ) : ?>
								<span class="bia-topic-inline-progress"><?php
									echo esc_html( sprintf(
										__( '%1$d จาก %2$d กิจกรรม', 'bia-learn' ),
										(int) $progress['completed'],
										(int) $progress['total']
									) );
								?></span>
							<?php endif; ?>
						</span>
						<span class="flex items-center gap-2 text-ink-light">
							<!-- Info Icon (optional, could show section duration) -->
							<?php if ( ! $is_section_completed ) : ?>
								<i class="ti ti-info-circle text-lg opacity-0 group-hover:opacity-100 transition-opacity"></i>
							<?php endif; ?>
							<i class="ti ti-chevron-down tutor-accordion-indicator text-lg transition-transform duration-300"></i>
						</span>
					</button>

					<div id="bia-topic-<?php echo esc_attr( get_the_ID() ); ?>" class="tutor-accordion-item-body p-2 border-t border-paper-100 bg-white">
						<ul class="tutor-course-topic-contents m-0 p-0 list-none space-y-1">
							<?php
							foreach ( $lesson_posts as $content ) {
								$type = $content->post_type;
								// Use Tutor's access filter; Content Drip and prerequisite plugins own their rules.
								$can_access = false !== apply_filters( 'tutor_course/single/content/show_permalink', true, (int) $content->ID );
								// Reuse the status computed by get_section_progress()
								// instead of re-querying per item.
								$content_status = isset( $content_statuses[ (int) $content->ID ] ) ? $content_statuses[ (int) $content->ID ] : 'unattempted';
								$is_completed   = ( 'completed' === $content_status );
								
								// Determine specific icon and subtext
								if ( 'tutor_quiz' === $type ) {
									$subtext = __( 'แบบทดสอบ', 'bia-learn' );
									$content_icon = 'ti ti-help-circle';
								} elseif ( 'tutor_assignments' === $type ) {
									$subtext = __( 'งานที่ได้รับมอบหมาย', 'bia-learn' );
									$content_icon = 'ti ti-clipboard-text';
								} else {
									// It's a lesson. Check if it has a video.
									$video = tutor_utils()->get_video_info( $content->ID );
									if ( $video && ( ! empty( $video->source_video_id ) || ! empty( $video->source_video_url ) || ( ! empty( $video->source ) && 'none' !== $video->source ) ) ) {
										// Has video
										$duration = get_post_meta( $content->ID, '_video_runtime', true );
										if ( $duration ) {
											// format duration from H:i:s
											$time_parts = explode(':', $duration);
											$mins = 0;
											if ( count($time_parts) === 3 ) {
												$mins = ((int)$time_parts[0] * 60) + (int)$time_parts[1];
											} elseif ( count($time_parts) === 2 ) {
												$mins = (int)$time_parts[0];
											}
											$subtext = $mins > 0 ? sprintf( __( 'วิดีโอบทเรียน · %d นาที', 'bia-learn' ), $mins ) : __( 'วิดีโอบทเรียน', 'bia-learn' );
										} else {
											$subtext = __( 'วิดีโอบทเรียน', 'bia-learn' );
										}
										$content_icon = 'ti ti-player-play-filled';
									} else {
										$subtext = __( 'เนื้อหาอ่าน', 'bia-learn' );
										$content_icon = 'ti ti-file-description';
									}
								}

								// Check if active (assuming this is rendered on the single lesson page as sidebar, we check get_the_ID())
								// But this is course single page, so no lesson is "active" yet.
								$is_active = false;
								
								$active_class = $is_active ? 'bg-paper-100 border-l-4 border-primary-500 rounded-r-lg' : 'hover:bg-paper-50 rounded-lg border-l-4 border-transparent';
								?>
								<li class="tutor-course-lesson <?php echo esc_attr( $active_class ); ?> transition-all">
									<?php if ( $can_access ) : ?>
									<a href="<?php echo esc_url( get_permalink( $content->ID ) ); ?>" class="flex items-start gap-3 py-3 px-3 no-underline w-full">
									<?php else : ?>
									<div aria-disabled="true" class="flex items-start gap-3 py-3 px-3 w-full cursor-not-allowed">
									<?php endif; ?>
										<div class="flex-shrink-0 mt-0.5">
											<?php if ( ! $can_access ) : ?>
												<span class="w-5 h-5 flex items-center justify-center" title="<?php esc_attr_e( 'ยังไม่เปิดให้เรียน', 'bia-learn' ); ?>">
													<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
													<span class="sr-only"><?php esc_html_e( 'ยังไม่เปิดให้เรียน', 'bia-learn' ); ?></span>
												</span>
											<?php elseif ( $is_enrolled ) : ?>
												<?php if ( $is_completed ) : ?>
													<div class="w-5 h-5 rounded-full bg-success text-white flex items-center justify-center shadow-sm">
														<i class="ti ti-check text-xs"></i>
													</div>
												<?php elseif ( 'quiz_failed' === $content_status ) : ?>
													<div class="w-5 h-5 rounded-full bg-danger text-white flex items-center justify-center shadow-sm" title="<?php esc_attr_e( 'ยังไม่ผ่าน', 'bia-learn' ); ?>">
														<i class="ti ti-exclamation-mark text-xs"></i>
													</div>
												<?php elseif ( 'quiz_in_progress' === $content_status ) : ?>
													<div class="w-5 h-5 rounded-full border-2 border-primary-300" title="<?php esc_attr_e( 'กำลังทำ ยังไม่ส่ง', 'bia-learn' ); ?>">
														<span class="sr-only"><?php esc_html_e( 'กำลังทำ ยังไม่ส่ง', 'bia-learn' ); ?></span>
													</div>
												<?php elseif ( 'quiz_pending' === $content_status ) : ?>
													<div class="w-5 h-5 rounded-full bg-warning text-white flex items-center justify-center shadow-sm" title="<?php esc_attr_e( 'ส่งแล้ว รอตรวจ', 'bia-learn' ); ?>">
														<i class="ti ti-exclamation-mark text-xs"></i>
													</div>
												<?php else : ?>
													<div class="w-5 h-5 rounded-full border-2 border-primary-300"></div>
												<?php endif; ?>
											<?php else: ?>
												<i class="ti ti-lock text-paper-400"></i>
											<?php endif; ?>
										</div>
										<div class="flex-1 min-w-0">
											<div class="text-sm font-semibold <?php echo $is_active ? 'text-primary-700' : 'text-ink'; ?> break-words">
												<?php echo esc_html( $content->post_title ); ?>
											</div>
											<div class="text-xs text-ink-light mt-0.5 flex items-center gap-1">
												<i class="<?php echo esc_attr( $content_icon ); ?> text-sm opacity-70"></i>
												<?php echo esc_html( $subtext ); ?>
												<?php if ( ! $can_access ) : ?>
													<span class="bia-content-state"><?php esc_html_e( 'ยังไม่สามารถเข้าเรียนได้', 'bia-learn' ); ?></span>
												<?php elseif ( $is_enrolled && $is_completed ) : ?>
													<span class="bia-content-state"><?php esc_html_e( 'ผ่านแล้ว', 'bia-learn' ); ?></span>
												<?php endif; ?>
											</div>
										</div>
									<?php if ( $can_access ) : ?>
									</a>
									<?php else : ?>
									</div>
									<?php endif; ?>
								</li>
								<?php
							}
							?>
						</ul>
					</div>
				</div>
				<?php
			}
			wp_reset_postdata();
			?>
		</div>
	</div>
	<?php
}
