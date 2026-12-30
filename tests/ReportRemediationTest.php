<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ReportRemediationTest extends TestCase {
	public function test_raw_tutor_settings_labels_use_the_locale_fallback_without_changing_tab_identity() {
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'determine_locale' )->justReturn( 'th' );
		$tabs = bia_learn_translate_settings_nav( array( 'billing' => array( 'id' => 'billing', 'label' => 'Billing Address', 'role' => false ) ) );
		self::assertSame( 'billing', $tabs['billing']['id'] );
		self::assertSame( 'ที่อยู่สำหรับใบเสร็จ', $tabs['billing']['label'] );
		self::assertFalse( $tabs['billing']['role'] );
	}
	public function test_only_dedicated_certificate_aliases_redirect() {
		self::assertSame( '/dashboard/my-certificates/', bia_learn_certificate_alias_target( ' [certpsu_my_certificates] ', '/dashboard/my-certificates/', '/my-certificate/' ) );
		self::assertSame( '', bia_learn_certificate_alias_target( '<p>Information</p>[certpsu_my_certificates]', '/dashboard/my-certificates/', '/information/' ) );
		self::assertSame( '', bia_learn_certificate_alias_target( '[certpsu_my_certificates]', '/dashboard/my-certificates/', '/dashboard/my-certificates/' ) );
	}


	public function test_quiz_attempt_ordinal_only_in_thai_tutor_admin() {
		Functions\when( 'is_admin' )->justReturn( true );
		Functions\when( 'determine_locale' )->justReturn( 'th_TH' );
		Functions\when( 'get_current_screen' )->justReturn( (object) array( 'id' => 'tutor_page_quiz_attempts' ) );
		self::assertSame( 'ลำดับ', bia_learn_translate_tutor_quiz_ordinal( 'ไม่ใช่', 'No.', 'tutor' ) );
		self::assertSame( 'ไม่ใช่', bia_learn_translate_tutor_quiz_ordinal( 'ไม่ใช่', 'No', 'tutor' ) );
	}

	public function test_course_topic_presents_video_and_progress_labels() {
		$markup = file_get_contents( dirname( __DIR__ ) . '/tutor/single/course/course-topics.php' );
		self::assertStringContainsString( 'bia-topic-inline-progress', $markup );
		self::assertStringContainsString( "'วิดีโอบทเรียน'", $markup );
		self::assertStringContainsString( 'source_video_url', $markup );
	}

	public function test_learning_ui_preserves_drip_and_exposes_accessible_status() {
		$sidebar = file_get_contents( dirname( __DIR__ ) . '/tutor/learning-area/components/sidebar.php' );
		$curriculum = file_get_contents( dirname( __DIR__ ) . '/tutor/single/course/course-topics.php' );
		$css = file_get_contents( dirname( __DIR__ ) . '/src/css/main.css' );
		$labels = require dirname( __DIR__ ) . '/languages/th-ui.php';
		self::assertStringContainsString( 'bia-learning-topic-status', $sidebar );
		self::assertStringContainsString( 'aria-describedby', $sidebar );
		self::assertStringContainsString( 'denialView', $sidebar );
		self::assertStringContainsString( 'tutor_course/single/content/show_permalink', $curriculum );
		self::assertStringContainsString( 'bia-content-state', $curriculum );
		self::assertStringContainsString( ':focus-visible', $css );
		self::assertStringContainsString( 'prefers-reduced-motion: reduce', $css );
		self::assertStringContainsString( 'max-width: 640px', $css );
		self::assertSame( 'ข้ามแบบทดสอบ (ยังไม่ผ่าน)', $labels['Skip Quiz'] );
		self::assertSame( 'เรียนต่อ', $labels['Continue Learning'] );
	}

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_security_headers_preserve_existing_policy() {
		Functions\when( 'is_ssl' )->justReturn( false );
		$headers = bia_learn_public_headers( array( 'Content-Security-Policy' => 'existing-policy' ) );
		self::assertSame( 'existing-policy', $headers['Content-Security-Policy'] );
		self::assertSame( 'nosniff', $headers['X-Content-Type-Options'] );
		self::assertSame( 'SAMEORIGIN', $headers['X-Frame-Options'] );
		self::assertSame( 'strict-origin-when-cross-origin', $headers['Referrer-Policy'] );
		self::assertArrayNotHasKey( 'Strict-Transport-Security', $headers );
		Functions\when( 'is_ssl' )->justReturn( true );
		self::assertSame( 'max-age=31536000', bia_learn_public_headers( array() )['Strict-Transport-Security'] );
		$lower = bia_learn_public_headers( array( 'content-security-policy' => 'lowercase-policy' ) );
		self::assertArrayNotHasKey( 'Content-Security-Policy', $lower );
		self::assertSame( 'lowercase-policy', $lower['content-security-policy'] );
	}

	public function test_learner_names_are_masked_in_public() {
		self::assertSame( 'S***', bia_learn_mask_learner_name( ' SYNTHETIC LEARNER' ) );
		self::assertSame( 'ผ***', bia_learn_mask_learner_name( 'ผู้เรียนตัวอย่าง' ) );
		self::assertSame( 'ผู้เรียน', bia_learn_mask_learner_name( '0000000000' ) );
		self::assertSame( 'ผู้เรียน', bia_learn_mask_learner_name( '' ) );
		$loop = file_get_contents( dirname( __DIR__ ) . '/tutor/single/course/reviews-loop.php' );
		self::assertSame( 1, substr_count( $loop, 'display_name' ) );
		self::assertStringNotContainsString( 'avatar( $review', $loop );
	}

	/**
	 * Own process: mocking tutor_utils() defines it, which other tests rely on being absent.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_qna_masks_other_learners_but_not_self_or_staff() {
		$utils = new class() {
			public function display_name( $id ) { return 'SYNTHETIC USER ' . $id; }
			public function is_instructor( $id, $approved ) { return 30 === $id ? '1' : ''; }
		};
		Functions\when( 'tutor_utils' )->justReturn( $utils );
		Functions\when( 'get_current_user_id' )->justReturn( 10 );
		Functions\when( 'user_can' )->alias( fn( $id ) => 40 === $id );
		self::assertSame( array( 'S***', false ), bia_learn_qna_author( 20 ) );
		self::assertSame( array( 'SYNTHETIC USER 10', true ), bia_learn_qna_author( 10 ) );
		self::assertSame( array( 'SYNTHETIC USER 30', true ), bia_learn_qna_author( '30' ) );
		self::assertSame( array( 'SYNTHETIC USER 40', true ), bia_learn_qna_author( 40 ) );
		foreach ( array( 'card', 'single', 'replies' ) as $file ) {
			$tpl = file_get_contents( dirname( __DIR__ ) . "/tutor/learning-area/subpages/qna/{$file}.php" );
			self::assertStringNotContainsString( 'display_name', $tpl, $file );
			self::assertSame( substr_count( $tpl, 'Avatar::make()' ), substr_count( $tpl, '_photo ) : ?>' ), $file );
		}
		$single = file_get_contents( dirname( __DIR__ ) . '/tutor/learning-area/subpages/qna/single.php' );
		self::assertStringContainsString( '(int) $question->course_id !== (int) $tutor_course_id', $single );
	}

	public function test_anonymous_user_routes_are_removed_without_removing_other_routes() {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		$routes = array( '/wp/v2/users' => array(), '/wp/v2/users/(?P<id>[\\d]+)' => array(), '/wp/v2/posts' => array() );
		self::assertSame( array( '/wp/v2/posts' => array() ), bia_learn_private_user_endpoints( $routes ) );
	}

	public function test_authenticated_user_routes_remain_available() {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$routes = array( '/wp/v2/users/me' => array(), '/wp/v2/users' => array() );
		self::assertSame( $routes, bia_learn_private_user_endpoints( $routes ) );
	}

	public function test_empty_search_cannot_return_every_post() {
		Functions\when( 'is_admin' )->justReturn( false );
		$query = new class {
			public $vars = array( 's' => '   ' );
			public function is_main_query() { return true; }
			public function is_search() { return true; }
			public function get( $key ) { return $this->vars[ $key ] ?? ''; }
			public function set( $key, $value ) { $this->vars[ $key ] = $value; }
		};
		bia_learn_public_search( $query );
		self::assertSame( array( 0 ), $query->get( 'post__in' ) );
	}

	public function test_search_preserves_course_only_selection_and_existing_exclusions() {
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'get_posts' )->justReturn( array( 4, 5 ) );
		$query = new class {
			public $vars = array( 's' => 'ธรรม', 'post_type' => 'courses', 'post__not_in' => array( 9 ) );
			public function is_main_query() { return true; }
			public function is_search() { return true; }
			public function get( $key ) { return $this->vars[ $key ] ?? ''; }
			public function set( $key, $value ) { $this->vars[ $key ] = $value; }
		};
		bia_learn_public_search( $query );
		self::assertSame( array( 'courses' ), $query->get( 'post_type' ) );
		self::assertSame( array( 9, 4, 5 ), $query->get( 'post__not_in' ) );
	}
}
