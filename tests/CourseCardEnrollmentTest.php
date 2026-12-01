<?php
/**
 * Regression coverage for Tutor 4.x enrollment-aware course cards.
 *
 * @package BIA_Learn
 */

use PHPUnit\Framework\TestCase;

final class BiaCourseProgressEnrollmentModelStub {
	public static $enrolled = false;
	public static $calls = array();

	public static function is_enrolled( $course_id, $user_id, $completed_only = true ) {
		self::$calls[] = array( $course_id, $user_id, $completed_only );
		return self::$enrolled ? (object) array( 'ID' => 123 ) : false;
	}
}

final class CourseCardEnrollmentTest extends TestCase {
	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_tutor_four_requires_confirmed_enrollment_before_progress() {
		class_alias( BiaCourseProgressEnrollmentModelStub::class, 'Tutor\Models\EnrollmentModel' );
		if ( ! function_exists( 'tutor_utils' ) ) {
			function tutor_utils() {
				return $GLOBALS['bia_enrollment_test_utils'];
			}
		}
		if ( ! function_exists( 'get_current_user_id' ) ) {
			function get_current_user_id() {
				return 0;
			}
		}
		$GLOBALS['bia_enrollment_test_utils'] = new class {
			public $percent = 0;
			public $progress_calls = 0;
			public function __call( $name, $args ) {
				if ( 'is_enrolled' === $name ) {
					return BiaCourseProgressEnrollmentModelStub::is_enrolled( ...$args );
				}
				throw new \BadMethodCallException( $name );
			}
			public function get_course_completed_percent( $course_id, $user_id ) {
				++$this->progress_calls;
				return $this->percent;
			}
		};
		$utils = tutor_utils();
		$this->assertFalse( method_exists( $utils, 'is_enrolled' ) );
		$this->assertNull( bia_learn_course_progress( 249, 0 ) );
		$this->assertNull( bia_learn_course_progress( 249, 45 ) );
		$this->assertSame( 0, $utils->progress_calls );
		$this->assertSame( array( array( 249, 45, true ) ), BiaCourseProgressEnrollmentModelStub::$calls );

		BiaCourseProgressEnrollmentModelStub::$enrolled = true;
		$this->assertSame( 0, bia_learn_course_progress( 249, 45 ) );
		$utils->percent = 50;
		$this->assertSame( 50, bia_learn_course_progress( 249, 45 ) );
		$this->assertSame( 2, $utils->progress_calls );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_unknown_enrollment_api_fails_closed() {
		if ( ! function_exists( 'tutor_utils' ) ) {
			function tutor_utils() {
				return new class {
					public function get_course_completed_percent( $course_id, $user_id ) {
						throw new \RuntimeException( 'Must not request progress without confirmed enrollment.' );
					}
				};
			}
		}
		$this->assertNull( bia_learn_course_progress( 249, 45 ) );
	}
}
