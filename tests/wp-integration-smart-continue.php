<?php
/**
 * Exercise resume routing with real Tutor LMS data in a disposable CI site.
 * The filters simulate a release policy; no production data is modified.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'WP-CLI only' );
}
function bia_resume_check( $ok, $message ) {
	if ( ! $ok ) {
		WP_CLI::error( $message );
	}
	WP_CLI::log( 'PASS: ' . $message );
}
$user = wp_create_user( 'bia-resume-fixture', wp_generate_password( 24 ), 'bia-resume@example.test' );
bia_resume_check( ! is_wp_error( $user ), 'learner created' );
$course = wp_insert_post( array( 'post_type' => 'courses', 'post_status' => 'publish', 'post_title' => 'Resume fixture', 'post_author' => 1 ), true );
$topic1 = wp_insert_post( array( 'post_type' => 'topics', 'post_status' => 'publish', 'post_parent' => $course, 'menu_order' => 1, 'post_title' => 'Opened topic' ), true );
$topic2 = wp_insert_post( array( 'post_type' => 'topics', 'post_status' => 'publish', 'post_parent' => $course, 'menu_order' => 2, 'post_title' => 'Scheduled topic' ), true );
$lesson1 = wp_insert_post( array( 'post_type' => 'lesson', 'post_status' => 'publish', 'post_parent' => $topic1, 'menu_order' => 1, 'post_title' => 'Passed lesson' ), true );
$lesson2 = wp_insert_post( array( 'post_type' => 'lesson', 'post_status' => 'publish', 'post_parent' => $topic1, 'menu_order' => 2, 'post_title' => 'Next open lesson' ), true );
$lesson3 = wp_insert_post( array( 'post_type' => 'lesson', 'post_status' => 'publish', 'post_parent' => $topic2, 'menu_order' => 1, 'post_title' => 'Locked next lesson' ), true );
foreach ( array( $course, $topic1, $topic2, $lesson1, $lesson2, $lesson3 ) as $id ) {
	bia_resume_check( ! is_wp_error( $id ) && $id > 0, 'fixture post created' );
}
$enrollment = wp_insert_post( array( 'post_type' => 'tutor_enrolled', 'post_status' => 'completed', 'post_parent' => $course, 'post_author' => $user, 'post_title' => 'Resume enrollment' ), true );
bia_resume_check( ! is_wp_error( $enrollment ) && $enrollment > 0, 'active enrollment seeded' );
$record = wp_insert_comment( array( 'comment_post_ID' => $course, 'user_id' => $user, 'comment_type' => 'course_completed', 'comment_agent' => 'TutorLMSPlugin', 'comment_author' => (string) $user, 'comment_content' => 'fixture-completion-hash', 'comment_approved' => 'approved' ) );
bia_resume_check( $record > 0, 'old native completion seeded' );
wp_set_current_user( $user );
$completion_filter = static function ( $completed, $id, $uid ) use ( $course, $user ) {
	return (int) $id === $course && (int) $uid === $user ? false : $completed;
};
add_filter( 'is_completed_course', $completion_filter, PHP_INT_MAX, 3 );
$locked = true;
add_filter( 'tutor_course/single/content/show_permalink', static function ( $allowed, $id ) use ( &$locked, $lesson3 ) {
	return $locked && (int) $id === $lesson3 ? false : $allowed;
}, PHP_INT_MAX, 2 );
add_filter( 'tlcd_course_completion_allowed', static function ( $allowed, $id ) use ( &$locked, $course ) {
	return $locked && (int) $id === $course ? false : $allowed;
}, PHP_INT_MAX, 2 );
update_user_meta( $user, '_tutor_completed_lesson_id_' . $lesson1, time() );
$state = BIA_Learn_Tutor_UX::get_continue_state( $course, $user );
bia_resume_check( 'ready' === $state['state'] && get_permalink( $lesson2 ) === $state['url'], 'choose first incomplete available activity instead of old lesson' );
$ids = wp_list_pluck( BIA_Learn_Tutor_UX::get_continue_candidates( $user, 1, 6 ), 'ID' );
bia_resume_check( in_array( $course, array_map( 'intval', $ids ), true ), 'policy-hidden completion remains in Continue Learning' );
update_user_meta( $user, '_tutor_completed_lesson_id_' . $lesson2, time() );
$state = BIA_Learn_Tutor_UX::get_continue_state( $course, $user );
bia_resume_check( 'waiting_release' === $state['state'] && get_permalink( $course ) === $state['url'], 'waiting state links to course, never locked activity' );
$locked = false;
$state = BIA_Learn_Tutor_UX::get_continue_state( $course, $user );
bia_resume_check( 'ready' === $state['state'] && get_permalink( $lesson3 ) === $state['url'], 'newly released activity immediately selected' );
remove_filter( 'is_completed_course', $completion_filter, PHP_INT_MAX );
$ids = wp_list_pluck( BIA_Learn_Tutor_UX::get_continue_candidates( $user, 1, 6 ), 'ID' );
bia_resume_check( ! in_array( $course, array_map( 'intval', $ids ), true ), 'effective completed course excluded' );
bia_resume_check( 'course_completed' === get_comment( $record )->comment_type && 'completed' === get_post_status( $enrollment ) && get_user_meta( $user, '_tutor_completed_lesson_id_' . $lesson1, true ), 'read-only navigation preserves original records and progress' );
wp_set_current_user( 1 );


// The standalone theme must not trust a false native aggregate pass at 0%.
// Exercise real attempt rows with a current strict/pre-test configuration.
global $wpdb;
$quiz_course = wp_insert_post( array( 'post_type' => 'courses', 'post_status' => 'publish', 'post_title' => 'Zero threshold resume fixture', 'post_author' => 1 ), true );
$quiz_topic = wp_insert_post( array( 'post_type' => 'topics', 'post_status' => 'publish', 'post_parent' => $quiz_course, 'post_title' => 'Pre-test topic' ), true );
$quiz = wp_insert_post( array( 'post_type' => 'tutor_quiz', 'post_status' => 'publish', 'post_parent' => $quiz_topic, 'menu_order' => 1, 'post_title' => 'Zero threshold quiz' ), true );
$next_lesson = wp_insert_post( array( 'post_type' => 'lesson', 'post_status' => 'publish', 'post_parent' => $quiz_topic, 'menu_order' => 2, 'post_title' => 'Next lesson' ), true );
foreach ( array( $quiz_course, $quiz_topic, $quiz, $next_lesson ) as $post_id ) {
	bia_resume_check( ! is_wp_error( $post_id ) && $post_id > 0, 'quiz fixture post created' );
}
update_post_meta( $quiz, 'tutor_quiz_option', array( 'passing_grade' => 0 ) );
$attempt_table = $wpdb->prefix . 'tutor_quiz_attempts';
bia_resume_check( 1 === $wpdb->insert( $attempt_table, array( 'course_id' => $quiz_course, 'user_id' => $user, 'quiz_id' => $quiz, 'attempt_status' => 'attempt_started', 'attempt_started_at' => '2026-01-01 10:00:00' ) ), 'started attempt inserted' );
$attempt_id = (int) $wpdb->insert_id;
wp_set_current_user( $user );
bia_resume_check( 'quiz_in_progress' === BIA_Learn_Tutor_UX::get_content_status( get_post( $quiz ), $user ), 'started zero-threshold attempt is not passed' );
$state = BIA_Learn_Tutor_UX::get_continue_state( $quiz_course, $user );
bia_resume_check( 'ready' === $state['state'] && get_permalink( $quiz ) === $state['url'], 'Smart Continue resumes unfinished pre-test' );
$wpdb->update( $attempt_table, array( 'attempt_status' => 'attempt_ended', 'result' => 'pass', 'total_marks' => 10, 'earned_marks' => 0, 'total_answered_questions' => 10, 'attempt_ended_at' => '2026-01-01 10:05:00' ), array( 'attempt_id' => $attempt_id ) );
bia_resume_check( 'completed' === BIA_Learn_Tutor_UX::get_content_status( get_post( $quiz ), $user ), 'submitted 0/10 passes zero-percent threshold' );
$state = BIA_Learn_Tutor_UX::get_continue_state( $quiz_course, $user );
bia_resume_check( 'ready' === $state['state'] && get_permalink( $next_lesson ) === $state['url'], 'Smart Continue advances after actual zero-score submission' );
$wpdb->insert( $attempt_table, array( 'course_id' => $quiz_course, 'user_id' => $user, 'quiz_id' => $quiz, 'attempt_status' => 'attempt_started', 'attempt_started_at' => '2026-01-02 10:00:00' ) );
bia_resume_check( 'completed' === BIA_Learn_Tutor_UX::get_content_status( get_post( $quiz ), $user ), 'previous valid pass survives a started retry' );
wp_set_current_user( 1 );
