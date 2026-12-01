<?php
/**
 * Regression tests for course progress placement in Tutor LMS overrides.
 *
 * @package BIA_Learn
 */

use PHPUnit\Framework\TestCase;

class CourseProgressPlacementTest extends TestCase {

	/**
	 * Course details must not repeat the BIA progress widget above its sections.
	 */
	public function test_course_outline_has_no_duplicate_progress_widget() {
		$curriculum = file_get_contents( dirname( __DIR__ ) . '/tutor/single/course/course-topics.php' );

		$this->assertStringNotContainsString( 'render_segmented_progress_bar(', $curriculum );
		$this->assertStringNotContainsString( 'tutor-course-overall-progress', $curriculum );
		$this->assertStringContainsString( 'get_section_progress(', $curriculum );
	}

	/**
	 * Preserve the BIA widget in the course enrollment/action card.
	 */
	public function test_course_enrollment_box_keeps_bia_progress_widget() {
		$entry_box = file_get_contents( dirname( __DIR__ ) . '/tutor/single/course/course-entry-box.php' );

		$this->assertStringContainsString( 'render_segmented_progress_bar(', $entry_box );
	}
	/** Course outline and sidebar must delegate to the same access filter. */
	public function test_locked_outline_items_use_tutor_access_filter() {
		$curriculum = file_get_contents( dirname( __DIR__ ) . '/tutor/single/course/course-topics.php' );
		$sidebar = file_get_contents( dirname( __DIR__ ) . '/tutor/learning-area/components/sidebar.php' );

		$this->assertStringContainsString( "apply_filters( 'tutor_course/single/content/show_permalink', true, (int) \$content->ID )", $curriculum );
		$this->assertStringContainsString( 'aria-disabled="true"', $curriculum );
		$this->assertStringContainsString( "apply_filters( 'tutor_course/single/content/show_permalink', \$can_access, (int) \$topic_item->ID )", $sidebar );
	}
	/** Locked topics show a persistent notice driven by Content Drip, not title suffixes. */
	public function test_locked_sidebar_topic_has_accessible_notice() {
		$sidebar = file_get_contents( dirname( __DIR__ ) . '/tutor/learning-area/components/sidebar.php' );
		$css = file_get_contents( dirname( __DIR__ ) . '/src/css/main.css' );

		$this->assertStringContainsString( 'Plugin::decision(', $sidebar );
		$this->assertStringContainsString( 'Plugin::locked(', $sidebar );
		$this->assertStringContainsString( 'Plugin::denialView(', $sidebar );
		$this->assertStringContainsString( 'bia-learning-nav-lock-notice', $sidebar );
		$this->assertStringContainsString( 'aria-describedby=', $sidebar );
		$this->assertStringContainsString( "get_post_field( 'post_title', \$topic_id, 'raw' )", $sidebar );
		$this->assertStringContainsString( 'บทเรียนถูกล็อกอยู่ รอเปิดให้เรียนต่อ', $sidebar );
		$this->assertStringContainsString( '.bia-learning-nav-locked-copy', $css );
		$this->assertStringContainsString( 'white-space: normal', $css );
	}
}
