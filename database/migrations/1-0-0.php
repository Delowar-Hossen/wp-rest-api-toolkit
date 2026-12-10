<?php
/**
 * Migration 1.0.0 (file 1-0-0.php) — initial schema. Tables are created by dbDelta() in
 * Migration::upgrade(); this step seeds default settings.
 *
 * @package WPRAT
 */

defined( 'ABSPATH' ) || exit;

return static function (): void {
	if ( false === get_option( 'wprat_settings', false ) ) {
		add_option( 'wprat_settings', \WPRAT\Modules\Settings::defaults(), '', false );
	}
};
