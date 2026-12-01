<?php
/**
 * Tutor LMS Student UX Enhancements (Phase 1)
 *
 * Provides Core Learning UX features like Smart Continue, Section Progress,
 * Next Best Action, and the Continue Learning Dashboard.
 *
 * @package BIA_Learn
 */

defined( 'ABSPATH' ) || exit;

class BIA_Learn_Tutor_UX {

	/**
	 * Per-request memo of whether the analytics tracker table exists.
	 * Public so templates that already ran the check can share the result
	 * (and so tests can reset it).
	 *
	 * @var bool|null
	 */
	public static $analytics_table_exists = null;

	/**
	 * Initialize all hooks.
	 */
	public static function init() {
		add_action( 'tutor_lesson_completed_after', array( __CLASS__, 'confirm_lesson_completion' ), 99, 2 );
		// 1. Smart Continue Button Redirect
		add_filter( 'tutor_course_continue_url', array( __CLASS__, 'smart_continue_url' ), 10, 2 );

		// Keep the cached curriculum status fresh (see get_course_curriculum_status).
		add_action( 'tutor_mark_lesson_complete_after', array( __CLASS__, 'flush_curriculum_cache_for_lesson' ), 10, 2 );
		add_action( 'tutor_quiz/attempt_ended', array( __CLASS__, 'flush_curriculum_cache_for_attempt' ), 10, 3 );
		add_action( 'tutor_quiz/start/after', array( __CLASS__, 'flush_curriculum_cache_for_quiz' ), 10, 2 );
		add_action( 'tutorlms_mcp_course_completion_reopened', array( __CLASS__, 'flush_curriculum_cache' ), 10, 2 );

		// 3. Continue Learning Dashboard Tab
		add_filter( 'tutor_dashboard/nav_items', array( __CLASS__, 'register_dashboard_tab' ), 10, 1 );

		// 4. Change Start Learning button text
		add_filter( 'gettext', array( __CLASS__, 'translate_start_learning' ), 20, 3 );

		// 4. Estimated Time Remaining Badge
		add_action( 'tutor_course/single/before/inner-wrap', array( __CLASS__, 'render_estimated_time' ), 10, 1 );
	}

	/** Reply only after Tutor authorized, saved and confirmed this exact lesson. */
	public static function confirm_lesson_completion( $lesson_id, $user_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Tutor verifies its nonce before firing tutor_lesson_completed_after.
		if ( empty( $_POST['bia_complete_and_next'] ) || (int) $user_id !== get_current_user_id()
			|| (int) $lesson_id !== absint( $_POST['lesson_id'] ?? 0 ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( tutor_utils()->is_completed_lesson( $lesson_id, $user_id ) !== false ) {
			wp_send_json_success( array( 'lesson_completed' => true ) );
		}
	}

	/**
	 * Return a page of effectively incomplete enrolled courses.
	 *
	 * A raw course_completed comment can predate a curriculum expansion.
	 * Tutor's filtered is_completed_course() is the authoritative read.
	 * Scan ordered enrollment candidates in bounded batches and paginate
	 * the filtered result, not the obsolete completion rows.
	 */
	public static function get_continue_candidates( $user_id, $page = 1, $limit = 6 ) {
		global $wpdb;
		if ( ! $user_id || ! function_exists( 'tutor_utils' ) ) {
			return array();
		}
		$limit = min( 24, max( 1, (int) $limit ) );
		$page = max( 1, (int) $page );
		$table = $wpdb->prefix . 'tutorlms_analytics_events';
		$has_tracker = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
		self::$analytics_table_exists = $has_tracker;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted WP table names and closed join/order literals; learner ID and bounds use prepare().
		$join = '';
		$order = 'course.post_modified';
		if ( $has_tracker ) {
			$join = $wpdb->prepare( "LEFT JOIN (SELECT course_id, MAX(created_at) AS last_access FROM {$table} WHERE user_id = %d GROUP BY course_id) activity ON activity.course_id = course.ID", $user_id );
			$order = 'COALESCE(activity.last_access, course.post_modified)';
		}
		$skip = ( $page - 1 ) * $limit;
		$batch_size = max( 24, $limit + 1 );
		$candidates = array();
		for ( $offset = 0; ; $offset += $batch_size ) {
			$batch = $wpdb->get_results( $wpdb->prepare(
				"SELECT course.* FROM {$wpdb->posts} course {$join}
				WHERE course.post_type = 'courses' AND course.post_status IN ('publish', 'private')
				AND EXISTS (SELECT 1 FROM {$wpdb->posts} enrollment WHERE enrollment.post_type = 'tutor_enrolled' AND enrollment.post_status = 'completed' AND enrollment.post_parent = course.ID AND enrollment.post_author = %d)
				ORDER BY {$order} DESC, course.ID DESC LIMIT %d OFFSET %d",
				$user_id, $batch_size, $offset
			) );
			if ( ! is_array( $batch ) || ! $batch ) {
				break;
			}
			foreach ( $batch as $course ) {
				if ( tutor_utils()->is_completed_course( (int) $course->ID, $user_id ) ) {
					continue;
				}
				if ( $skip > 0 ) {
					--$skip;
					continue;
				}
				$candidates[] = $course;
				if ( count( $candidates ) > $limit ) {
					return $candidates;
				}
			}
			if ( count( $batch ) < $batch_size ) {
				break;
			}
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $candidates;
	}

	/**
	 * Get estimated time remaining (in minutes) for a course based on native Tutor LMS duration.
	 */
	public static function get_estimated_time_remaining( $course_id, $user_id ) {
		if ( ! function_exists( 'tutor_utils' ) ) {
			return 0;
		}

		// Get total course duration set by instructor (hours, minutes, seconds)
		$duration = get_post_meta( $course_id, '_tutor_course_duration', true );
		if ( empty( $duration ) || ! is_array( $duration ) ) {
			return 0; // If instructor didn't set a duration, we can't reliably estimate.
		}

		$hours   = isset( $duration['hours'] ) ? (int) $duration['hours'] : 0;
		$minutes = isset( $duration['minutes'] ) ? (int) $duration['minutes'] : 0;
		$total_minutes = ( $hours * 60 ) + $minutes;

		if ( $total_minutes === 0 ) {
			return 0;
		}

		// Get current completion percentage
		$progress = tutor_utils()->get_course_completed_percent( $course_id, $user_id, true );
		$percent_completed = isset( $progress['completed_percent'] ) ? (float) $progress['completed_percent'] : 0;

		if ( $percent_completed >= 100 ) {
			return 0;
		}

		// Calculate remaining minutes based on the percentage left
		$percent_left = 100 - $percent_completed;
		$remaining_minutes = round( $total_minutes * ( $percent_left / 100 ) );

		return (int) $remaining_minutes;
	}

	/**
	 * Render the estimated time badge on the course page.
	 */
	public static function render_estimated_time( $course_id = 0 ) {
		if ( ! $course_id ) {
			$course_id = get_the_ID();
		}
		$user_id = get_current_user_id();
		if ( ! $user_id ) return;
		
		if ( ! tutor_utils()->is_enrolled( $course_id, $user_id ) ) return;

		$minutes = self::get_estimated_time_remaining( $course_id, $user_id );
		if ( $minutes <= 0 ) return;

		$hours = floor( $minutes / 60 );
		$mins  = $minutes % 60;
		
		$time_str = '';
		if ( $hours > 0 ) {
			$time_str .= sprintf( __( '%d ชม. ', 'bia-learn' ), $hours );
		}
		if ( $mins > 0 || $hours === 0 ) {
			$time_str .= sprintf( __( '%d นาที', 'bia-learn' ), $mins );
		}
		?>
		<div class="mt-4 flex items-center gap-2 text-sm text-ink-light bg-paper-50 px-3 py-2 rounded-lg border border-paper-100 inline-flex w-auto">
			<?php echo bia_learn_icon( 'clock', 'h-5 w-5 text-primary-500' ); ?>
			<span><?php printf( esc_html__( 'ใช้เวลาเรียนต่อประมาณ %s', 'bia-learn' ), esc_html( $time_str ) ); ?></span>
		</div>
		<?php
	}

	/**
	 * Get the exact last lesson URL for the user based on analytics tracker.
	 * Returns null if no record is found or tracker table doesn't exist.
	 */
	public static function get_last_viewed_lesson_url( $course_id, $user_id ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'tutorlms_analytics_events';

		// Check if table exists — memoized per request (this used to run a
		// SHOW TABLES query for every card on archive pages).
		if ( null === self::$analytics_table_exists ) {
			self::$analytics_table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) )
			) === $table_name;
		}
		if ( ! self::$analytics_table_exists ) {
			return null;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is the trusted WP prefix plus a fixed plugin suffix; values are placeholders.
		$lesson_id = (int) $wpdb->get_var( $wpdb->prepare( "
			SELECT lesson_id 
			FROM {$table_name} 
			WHERE course_id = %d 
			  AND user_id = %d 
			  AND lesson_id > 0
			  AND (
			      event_type = 'video_watch_heartbeat' 
			      OR (event_type = 'page_exit' AND CAST(event_value AS UNSIGNED) >= 15)
			  )
			ORDER BY created_at DESC 
			LIMIT 1
		", $course_id, $user_id ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $lesson_id > 0 ) {
			return get_permalink( $lesson_id );
		}

		return null;
	}

	/**
	 * Status of a single curriculum content item.
	 *
	 * Quizzes/assignments are judged by their attempt/submission state (see
	 * get_quiz_assignment_status); everything else by lesson completion.
	 *
	 * @param object $content Curriculum content post.
	 * @param int    $user_id Learner.
	 * @return string 'completed' | 'quiz_pending' | 'quiz_failed' | 'unattempted'
	 */
	public static function get_content_status( $content, $user_id ) {
		$type = $content->post_type;
		if ( 'tutor_quiz' === $type || 'tutor_assignments' === $type ) {
			return self::get_quiz_assignment_status( $content->ID, $user_id, $type );
		}
		return tutor_utils()->is_completed_lesson( $content->ID, $user_id ) ? 'completed' : 'unattempted';
	}

	/**
	 * Get progress percentage for a specific topic/section.
	 *
	 * Passed quizzes/assignments now count as completed (they used to be judged
	 * by is_completed_lesson(), so a section containing a quiz could never
	 * reach 100%). The returned 'statuses' map (content_id => status) lets
	 * templates render per-item icons without re-querying.
	 *
	 * @param int        $topic_id Topic ID.
	 * @param int        $user_id  Learner.
	 * @param mixed|null $contents Optional pre-fetched result of
	 *                             get_course_contents_by_topic() to avoid a
	 *                             duplicate query.
	 */
	public static function get_section_progress( $topic_id, $user_id, $contents = null ) {
		if ( ! function_exists( 'tutor_utils' ) ) {
			return array( 'completed' => 0, 'total' => 0, 'percent' => 0, 'statuses' => array() );
		}

		if ( null === $contents ) {
			$contents = tutor_utils()->get_course_contents_by_topic( $topic_id, -1 );
		}
		$lesson_posts = is_object( $contents ) && isset( $contents->posts ) ? $contents->posts : ( is_array( $contents ) ? $contents : array() );

		$statuses  = array();
		$completed = 0;
		foreach ( $lesson_posts as $content ) {
			$status = self::get_content_status( $content, $user_id );
			$statuses[ (int) $content->ID ] = $status;
			if ( 'completed' === $status ) {
				$completed++;
			}
		}

		$total = count( $lesson_posts );

		return array(
			'completed' => $completed,
			'total'     => $total,
			'percent'   => $total > 0 ? round( ( $completed / $total ) * 100 ) : 0,
			'statuses'  => $statuses,
		);
	}

	private static function get_quiz_assignment_status( $content_id, $user_id, $type ) {
		global $wpdb;

		if ( 'tutor_quiz' === $type ) {
			// Content Drip owns the shared submission/assessment decision.
			// Do not use Tutor's aggregate result: an unsubmitted attempt with
			// missing marks can otherwise satisfy a zero-percent threshold.
			if ( is_callable( array( '\TutorLMS\ContentDrip\Plugin', 'quizState' ) ) ) {
				$state = \TutorLMS\ContentDrip\Plugin::quizState( (int) $content_id, (int) $user_id );
				return $state['state'];
			}

			// Standalone fallback for sites without Content Drip. Read only
			// finalized attempts, excluding started and ungraded abandoned rows.
			$attempts = $wpdb->get_results( $wpdb->prepare( "
				SELECT result, earned_marks, total_marks, attempt_status
				FROM {$wpdb->prefix}tutor_quiz_attempts
				WHERE user_id = %d AND quiz_id = %d
				AND attempt_ended_at IS NOT NULL AND attempt_ended_at <> '0000-00-00 00:00:00'
				AND (
					attempt_status = 'review_required'
					OR (attempt_status = 'attempt_ended' AND (result IN ('pass','fail','pending') OR ((result IS NULL OR result = '') AND total_answered_questions > 0)))
					OR (attempt_status = 'attempt_timeout' AND result IN ('pass','fail'))
				)
			", $user_id, $content_id ) );

			$has_pending   = false;
			$passing_grade = (float) tutor_utils()->get_quiz_option( $content_id, 'passing_grade', 0 );
			foreach ( $attempts ?: array() as $attempt ) {
				if ( 'review_required' === ( $attempt->attempt_status ?? '' ) || 'pending' === $attempt->result ) {
					$has_pending = true;
					continue;
				}
				if ( ! is_numeric( $attempt->total_marks ) || ! is_numeric( $attempt->earned_marks ) || (float) $attempt->total_marks <= 0 || (float) $attempt->earned_marks < 0 ) {
					$has_pending = true;
					continue;
				}
				$percent = round( (float) $attempt->earned_marks * 100 / (float) $attempt->total_marks );
				if ( $percent >= $passing_grade ) {
					return 'completed';
				}
			}

			// A started retry is actionable, unless an earlier valid pass
			// already satisfied the quiz. It is never "awaiting grading".
			if ( class_exists( '\Tutor\Models\QuizModel' ) ) {
				$latest = ( new \Tutor\Models\QuizModel() )->get_first_or_last_attempt( (int) $content_id, (int) $user_id );
				if ( $latest && 'attempt_started' === $latest->attempt_status ) {
					return 'quiz_in_progress';
				}
				if ( $latest && empty( $attempts ) ) {
					return 'quiz_failed';
				}
			}
			if ( $has_pending ) {
				return 'quiz_pending';
			}
			return empty( $attempts ) ? 'unattempted' : 'quiz_failed';
		}

		if ( 'tutor_assignments' === $type ) {
			$submissions = tutor_utils()->is_assignment_submitted( $content_id, $user_id );
			if ( empty( $submissions ) ) {
				return 'unattempted';
			}

			$pass_mark   = tutor_utils()->get_assignment_option( $content_id, 'pass_mark' );
			$has_pending = false;

			foreach ( $submissions as $submission ) {
				$mark = get_comment_meta( $submission->comment_ID, 'assignment_mark', true );
				if ( ! is_numeric( $mark ) ) {
					$has_pending = true; // Submitted but not evaluated yet.
					continue;
				}
				if ( (int) $mark >= $pass_mark ) {
					return 'completed';
				}
			}

			return $has_pending ? 'quiz_pending' : 'quiz_failed';
		}

		return 'unattempted';
	}

	/**
	 * Get status of every lesson and quiz in the course for segmented progress bar.
	 *
	 * Returns an array of items with their status: 'completed' (green),
	 * 'quiz_pending' (yellow — submitted, awaiting review), 'quiz_failed'
	 * (red — submitted but not passed), 'unattempted' (gray).
	 */
	public static function get_course_curriculum_status( $course_id, $user_id ) {
		if ( ! function_exists( 'tutor_utils' ) ) {
			return array();
		}

		// Archive pages render many cards per request — cache per learner+course.
		// Without a persistent object cache this is a per-request memo; with one
		// (Redis etc.) the short TTL + the flush hooks in init() keep it fresh.
		$cache_key = 'bia_curr_status_v2_' . (int) $course_id . '_' . (int) $user_id;
		$cached    = wp_cache_get( $cache_key, 'bia-learn' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$status_list = array();
		$topics      = tutor_utils()->get_topics( $course_id );
		$topic_posts = ( $topics && ! empty( $topics->posts ) ) ? $topics->posts : array();

		// Iterate the raw posts array — the_post()/wp_reset_postdata() would
		// clobber the global $post of enclosing custom loops (front page,
		// dashboard grids), pointing later template tags at the wrong post.
		foreach ( $topic_posts as $topic ) {
			$contents = tutor_utils()->get_course_contents_by_topic( $topic->ID, -1 );
			$items    = is_object( $contents ) && isset( $contents->posts ) ? $contents->posts : ( is_array( $contents ) ? $contents : array() );

			$section_title = get_the_title( $topic->ID );
			foreach ( $items as $content ) {
				$status_list[] = array(
					'title'         => get_the_title( $content->ID ),
					'section_id'    => (int) $topic->ID,
					'section_title' => $section_title,
					'status'        => self::get_content_status( $content, $user_id ),
				);
			}
		}

		wp_cache_set( $cache_key, $status_list, 'bia-learn', 5 * MINUTE_IN_SECONDS );

		return $status_list;
	}

	/**
	 * Display-only progress: Tutor lesson completion and Tutor quiz/assignment
	 * pass results. Failed or pending submissions do not count as passed.
	 *
	 * Tutor LMS keeps its own submission-based completion percentage for
	 * enrollment, retakes and certificates; never overwrite that data here.
	 *
	 * @return array{completed:int,total:int,percent:int}
	 */
	public static function get_course_passed_progress( $course_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$segments = self::get_course_curriculum_status( (int) $course_id, $user_id );
		$total = count( $segments );
		$completed = 0;
		foreach ( $segments as $segment ) {
			if ( 'completed' === $segment['status'] ) {
				++$completed;
			}
		}

		return array(
			'completed' => $completed,
			'total'     => $total,
			'percent'   => $total ? (int) round( ( $completed / $total ) * 100 ) : 0,
		);
	}

	/**
	 * Drop the cached curriculum status for one learner+course.
	 */
	public static function flush_curriculum_cache( $course_id, $user_id ) {
		wp_cache_delete( 'bia_curr_status_v2_' . (int) $course_id . '_' . (int) $user_id, 'bia-learn' );
	}

	/**
	 * Cache invalidation: lesson completed (tutor_mark_lesson_complete_after).
	 */
	public static function flush_curriculum_cache_for_lesson( $lesson_id, $user_id = 0 ) {
		$user_id   = $user_id ? (int) $user_id : get_current_user_id();
		$course_id = (int) tutor_utils()->get_course_id_by( 'lesson', (int) $lesson_id );
		if ( $course_id ) {
			self::flush_curriculum_cache( $course_id, $user_id );
		}
	}

	/**
	 * Cache invalidation: quiz attempt submitted (tutor_quiz/attempt_ended).
	 */
	public static function flush_curriculum_cache_for_attempt( $attempt_id, $course_id = 0, $user_id = 0 ) {
		if ( $course_id ) {
			self::flush_curriculum_cache( (int) $course_id, $user_id ? (int) $user_id : get_current_user_id() );
		}
	}

	/** Invalidate when an attempt is started, not only after submission. */
	public static function flush_curriculum_cache_for_quiz( $quiz_id, $user_id ) {
		$course_id = (int) tutor_utils()->get_course_id_by( 'quiz', (int) $quiz_id );
		if ( $course_id ) {
			self::flush_curriculum_cache( $course_id, $user_id );
		}
	}

	public static function render_segmented_progress_bar( $course_id, $user_id = 0, $percent = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$segments = self::get_course_curriculum_status( $course_id, $user_id );
		$total    = count( $segments );
		if ( 0 === $total ) {
			return; // No lessons, don't show progress
		}

		// The optional third argument is retained for backwards compatibility.
		// Always calculate the displayed percentage from Tutor's pass statuses,
		// never from its submission-based course completion percentage.
		$progress = self::get_course_passed_progress( $course_id, $user_id );
		$percent = $progress['percent'];

		// A single viewport-positioned tooltip escapes clipped course cards.
		static $tooltip_assets_printed = false;
		if ( ! $tooltip_assets_printed ) {
			$tooltip_assets_printed = true;
			?>
			<style id="bia-course-progress-tooltips">
			.bia-course-progress-segments { height: 28px; align-items: center; }
			.bia-progress-segment { display: block; height: 28px; min-width: 0; cursor: help; outline-offset: 2px; }
			.bia-progress-segment-color { display: block; width: 100%; height: 6px; margin-top: 11px; border-radius: 999px; }
			.bia-progress-segment:focus-visible { outline: 2px solid #861d38; border-radius: 3px; }
			#bia-progress-floating-tooltip { position: fixed; z-index: 2147483647; width: max-content; max-width: min(280px, calc(100vw - 16px)); padding: 8px 12px; background: #25262b; color: #fff; border-radius: 6px; font-size: 12px; font-weight: 500; line-height: 1.5; text-align: center; overflow-wrap: anywhere; box-shadow: 0 5px 18px rgba(0,0,0,.22); pointer-events: none; opacity: 0; visibility: hidden; transition: opacity .1s ease; }
			#bia-progress-floating-tooltip.bia-is-visible { opacity: 1; visibility: visible; }
			#bia-progress-floating-tooltip::after { content: ""; position: absolute; left: var(--bia-tooltip-arrow-x,50%); transform: translateX(-50%); bottom: -6px; border-left: 6px solid transparent; border-right: 6px solid transparent; border-top: 6px solid #25262b; }
			#bia-progress-floating-tooltip.bia-placement-bottom::after { bottom: auto; top: -6px; border-top: 0; border-bottom: 6px solid #25262b; }
			</style>
			<script>
			(function () {
			  if (window.biaProgressTooltipReady) return;
			  window.biaProgressTooltipReady = true;
			  var active = null, popup = null;
			  function getPopup() {
			    if (!popup) {
			      popup = document.createElement('div');
			      popup.id = 'bia-progress-floating-tooltip';
			      popup.setAttribute('role', 'tooltip');
			      document.body.appendChild(popup);
			    }
			    return popup;
			  }
			  function position() {
			    if (!active || !document.body.contains(active)) return hide();
			    var tip = getPopup(), rect = active.getBoundingClientRect(), gap = 9;
			    var width = tip.offsetWidth, height = tip.offsetHeight;
			    var left = Math.max(8, Math.min(rect.left + rect.width / 2 - width / 2, innerWidth - width - 8));
			    var below = rect.top - gap - height < 8 && rect.bottom + gap + height <= innerHeight - 8;
			    var top = below ? rect.bottom + gap : Math.max(8, rect.top - gap - height);
			    tip.classList.toggle('bia-placement-bottom', below);
			    tip.style.left = left + 'px';
			    tip.style.top = top + 'px';
			    tip.style.setProperty('--bia-tooltip-arrow-x', Math.max(8, Math.min(width - 8, rect.left + rect.width / 2 - left)) + 'px');
			  }
			  function show(el) {
			    active = el;
			    var tip = getPopup();
			    tip.textContent = el.getAttribute('data-tooltip') || '';
			    tip.classList.add('bia-is-visible');
			    el.setAttribute('aria-describedby', tip.id);
			    position();
			  }
			  function hide() {
			    if (active) active.removeAttribute('aria-describedby');
			    active = null;
			    if (popup) popup.classList.remove('bia-is-visible');
			  }
			  function segment(target) { return target && target.closest ? target.closest('.bia-progress-segment') : null; }
			  document.addEventListener('pointerover', function (e) { var el = segment(e.target); if (el && el !== active) show(el); });
			  document.addEventListener('pointerout', function (e) { if (active && active.contains(e.target) && !active.contains(e.relatedTarget)) hide(); });
			  document.addEventListener('focusin', function (e) { var el = segment(e.target); if (el) show(el); });
			  document.addEventListener('focusout', function (e) { if (active && active.contains(e.target)) hide(); });
			  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
			  window.addEventListener('scroll', function () { if (active) position(); }, true);
			  window.addEventListener('resize', function () { if (active) position(); });
			})();
			</script>
			<?php
		}
		?>
		<div class="mb-4">
			<div class="flex items-center justify-between text-xs text-ink-light mb-1.5">
				<span><?php esc_html_e( 'ความคืบหน้า', 'bia-learn' ); ?></span>
				<span class="font-semibold text-crimson"><?php echo esc_html( $percent ); ?>%</span>
			</div>
			
			<div class="bia-course-progress-segments flex gap-0.5 w-full" role="group" aria-label="<?php esc_attr_e( 'สถานะความคืบหน้าของบทเรียน', 'bia-learn' ); ?>">
				<?php
				$status_meta = array(
					'completed'    => array( 'bg-success', __( 'ผ่านแล้ว', 'bia-learn' ) ),
					'quiz_pending' => array( 'bg-warning', __( 'ส่งแล้ว รอตรวจ', 'bia-learn' ) ),
					'quiz_in_progress' => array( 'bg-paper-100', __( 'กำลังทำ ยังไม่ส่ง', 'bia-learn' ) ),
					'quiz_failed'  => array( 'bg-danger', __( 'ยังไม่ผ่าน', 'bia-learn' ) ),
					'unattempted'  => array( 'bg-paper-100', __( 'ยังไม่ได้เริ่ม', 'bia-learn' ) ),
				);
				foreach ( $segments as $segment ) :
					$bg_class = isset( $status_meta[ $segment['status'] ] )
						? $status_meta[ $segment['status'] ][0]
						: $status_meta['unattempted'][0];
					// Tooltip identifies the individual Tutor LMS content item only.
					$tooltip = $segment['title'];
				?>
					<span class="bia-progress-segment flex-1" tabindex="0" role="img" aria-label="<?php echo esc_attr( $tooltip ); ?>" data-tooltip="<?php echo esc_attr( $tooltip ); ?>"><span aria-hidden="true" class="bia-progress-segment-color <?php echo esc_attr( $bg_class ); ?>"></span></span>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Shared resume state for the current learner's course cards and entry box.
	 * Never choose a cached last-viewed URL or a completed/locked activity.
	 * Use Tutor's ordered curriculum and the same permalink filter as the
	 * outline/sidebar; Content Drip remains the owner of release decisions.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   Current learner ID.
	 * @return array{state:string,url:string,label:string,message:string}
	 */
	public static function get_continue_state( $course_id, $user_id = 0 ) {
		$course_id = (int) $course_id;
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$base = array(
			'state'   => 'unavailable',
			'url'     => (string) get_permalink( $course_id ),
			'label'   => __( 'ดูรายละเอียดคอร์ส', 'bia-learn' ),
			'message' => __( 'ยังไม่มีกิจกรรมที่เปิดให้เรียน', 'bia-learn' ),
		);
		if ( ! $user_id || ! $course_id || ! function_exists( 'tutor_utils' ) ) {
			return $base;
		}
		$utils = tutor_utils();
		if ( $utils->is_completed_course( $course_id, $user_id ) ) {
			return array_replace( $base, array( 'state' => 'completed', 'message' => '' ) );
		}

		$has_locked = false;
		$has_pending = false;
		$has_content = false;
		foreach ( $utils->get_course_contents_by_id( $course_id ) ?: array() as $content ) {
			if ( 'publish' !== get_post_status( (int) $content->post_parent ) || 'publish' !== $content->post_status ) {
				continue;
			}
			$has_content = true;
			$id = (int) $content->ID;
			// Use the existing Tutor access hook, not a second release schedule.
			if ( true !== apply_filters( 'tutor_course/single/content/show_permalink', true, $id ) ) {
				$has_locked = true;
				continue;
			}
			$status = self::get_content_status( $content, $user_id );
			if ( 'completed' === $status ) {
				continue;
			}
			if ( 'quiz_pending' === $status ) {
				$has_pending = true;
				continue;
			}
			// quiz_in_progress remains actionable and resumes its own quiz URL.

			$url = get_permalink( $id );
			if ( $url ) {
				return array(
					'state'   => 'ready',
					'url'     => (string) $url,
					'label'   => __( 'เรียนต่อ', 'bia-learn' ),
					'message' => '',
				);
			}
		}

		if ( $has_locked || true !== apply_filters( 'tlcd_course_completion_allowed', true, $course_id, $user_id ) ) {
			return array_replace(
				$base,
				array(
					'state'   => 'waiting_release',
					'message' => __( 'รอเปิดบทเรียนถัดไป', 'bia-learn' ),
				)
			);
		}
		if ( $has_pending ) {
			return array_replace(
				$base,
				array(
					'state'   => 'waiting_review',
					'message' => __( 'รอผลการตรวจแบบทดสอบหรือกิจกรรม', 'bia-learn' ),
				)
			);
		}
		if ( $has_content ) {
			return array_replace(
				$base,
				array(
					'state'   => 'finished_activities',
					'message' => __( 'ทำกิจกรรมที่เปิดให้เรียนครบแล้ว', 'bia-learn' ),
				)
			);
		}
		return $base;
	}

	/**
	 * Intercept native Tutor Continue URLs for enrolled learners only.
	 * Unenrolled privileged previews and public access retain native routing.
	 */
	public static function smart_continue_url( $url, $course_id ) {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! function_exists( 'tutor_utils' ) || ! tutor_utils()->is_enrolled( $course_id, $user_id ) ) {
			return $url;
		}
		$state = self::get_continue_state( $course_id, $user_id );
		return $state['url'] ?: $url;
	}

	/**
	 * Change "Start Learning" to "Continue Learning" (เรียนต่อ)
	 */
	public static function translate_start_learning( $translated_text, $text, $domain ) {
		if ( 'tutor' === $domain ) {
			if ( 'Start Learning' === $text || 'Start learning!' === $text || 'Continue to lesson' === $text ) {
				return __( 'เรียนต่อ', 'bia-learn' );
			}
		}
		return $translated_text;
	}

	/**
	 * Register the Continue Learning tab in Student Dashboard.
	 */
	public static function register_dashboard_tab( $tabs ) {
		$new_tabs = array();

		foreach ( $tabs as $key => $tab ) {
			if ( 'dashboard' === $key || 'index' === $key ) {
				$tab['title'] = __( 'ภาพรวม', 'bia-learn' );
			}

			if ( 'enrolled-courses' === $key ) {
				$tab['title'] = __( 'คอร์สของฉัน', 'bia-learn' );
			}

			$new_tabs[ $key ] = $tab;

			if ( 'dashboard' === $key || 'index' === $key ) {
				$new_tabs['continue-learning'] = array(
					'title' => __( 'เรียนต่อ', 'bia-learn' ),
					'icon'  => 'play-line',
				);
			}
		}

		return $new_tabs;
	}
}

// Initialize
if ( function_exists( 'tutor_utils' ) ) {
	BIA_Learn_Tutor_UX::init();
}
